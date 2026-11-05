<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/AdmissionServiceTools.php';
require_once __DIR__ . '/AdmissionInterviewService.php';
require_once __DIR__ . '/AdmissionExport.php';

/**
 * Phase 7 merit list + final selection + waiting list (school side).
 *
 * Merit list: a ranked snapshot per session + class (optionally one round)
 * from weighted components (entrance exam %, interview %, previous class
 * marks %). score = sum(weight x %) / sum(weight). Generated as a draft,
 * then published (sets applications.merit_rank; an older published list
 * of the same class/round becomes "superseded").
 *
 * Selection: select (seat limit = sum of the class seats in Admission
 * Settings), waiting list (positions 1..n), promote from the waiting list.
 * Reject / withdraw stay in AdmissionReviewService (status actions).
 */
final class AdmissionSelectionService
{
    use AdmissionServiceTools;

    public const CANDIDATE_STATUSES = ['shortlisted', 'interview_scheduled', 'exam_scheduled', 'waiting_list'];
    public const SELECT_FROM = ['shortlisted', 'interview_scheduled', 'exam_scheduled', 'waiting_list'];
    public const WAITLIST_FROM = ['shortlisted', 'interview_scheduled', 'exam_scheduled', 'selected'];
    /** Statuses that hold a seat. */
    public const SEATED = ['selected', 'admission_fee_pending', 'confirmed'];
    private const SOURCES = ['entrance_exam', 'interview', 'previous_marks'];
    private const TIE_BREAKERS = ['submitted_first', 'older_first', 'younger_first'];

    private CI_Controller $ci;
    private AdmissionApplicationService $apps;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->apps = new AdmissionApplicationService();
    }

    // ----------------------------------------------------------------
    // Merit list
    // ----------------------------------------------------------------

    /**
     * $p: session_id, class_id, round_id?, name?, components: [{source, weight, exam_id?}],
     * exclude_failed? (default true), missing_as_zero? (false),
     * require_documents_verified? (false), include_selected? (false), tie_breaker?
     */
    public function generateMerit(int $branchID, int $actorID, array $p): array
    {
        (new AdmissionInterviewService())->assertInstalled();
        $setting = $this->settingForSession($branchID, (int) ($p['session_id'] ?? 0));
        $classID = (int) ($p['class_id'] ?? 0);
        $class = $classID > 0 ? $this->db()->select('id, class')->from('classes')->where('id', $classID)->limit(1)->get()->row_array() : null;
        if (!$class) {
            throw new AdmissionException(400, 'class_id is required');
        }
        $roundID = (int) ($p['round_id'] ?? 0);
        if ($roundID > 0 && !$this->db()->select('id')->from('admission_rounds')->where('id', $roundID)->where('setting_id', (int) $setting['id'])->limit(1)->get()->row_array()) {
            throw new AdmissionException(400, 'Round not found in this session');
        }
        $components = $this->components((int) $setting['id'], $p['components'] ?? null);
        $flag = static fn (string $k, bool $default) => array_key_exists($k, $p) ? in_array($p[$k], [true, 1, '1', 'true', 'yes'], true) : $default;
        $rules = [
            'components' => $components,
            'exclude_failed' => $flag('exclude_failed', true),
            'missing_as_zero' => $flag('missing_as_zero', false),
            'require_documents_verified' => $flag('require_documents_verified', false),
            'include_selected' => $flag('include_selected', false),
            'tie_breaker' => in_array($p['tie_breaker'] ?? '', self::TIE_BREAKERS, true) ? $p['tie_breaker'] : 'submitted_first',
        ];
        $name = $this->text($p['name'] ?? '', 150, 'Name');
        if ($name === '') {
            $name = 'Merit list ' . $class['class'] . ' - ' . date('d M Y H:i');
        }

        $statuses = $rules['include_selected'] ? array_merge(self::CANDIDATE_STATUSES, self::SEATED) : self::CANDIDATE_STATUSES;
        $db = $this->db();
        $db->select('a.*')->from('admission_applications a')->where('a.setting_id', (int) $setting['id'])->where('a.class_id', $classID)->where_in('a.status', $statuses);
        if ($roundID > 0) {
            $db->where('EXISTS (SELECT 1 FROM admission_shortlist s WHERE s.application_id = a.id AND s.round_id = ' . $roundID . ' AND s.removed_at IS NULL)', null, false);
        }
        $apps = $db->get()->result_array();

        $ranked = [];
        $excluded = [];
        foreach ($apps as $app) {
            [$score, $breakdown, $reason] = $this->score($app, $components, $rules);
            if ($reason !== null) {
                $excluded[] = ['application_id' => (int) $app['id'], 'application_no' => $app['application_no'], 'student_name' => $app['student_name'], 'reason' => $reason];
                continue;
            }
            $ranked[] = ['app' => $app, 'score' => $score, 'breakdown' => $breakdown];
        }
        usort($ranked, function (array $x, array $y) use ($rules) {
            if ($x['score'] !== $y['score']) {
                return $y['score'] <=> $x['score'];
            }
            return match ($rules['tie_breaker']) {
                'older_first' => [(string) $x['app']['dob'], (int) $x['app']['id']] <=> [(string) $y['app']['dob'], (int) $y['app']['id']],
                'younger_first' => [(string) $y['app']['dob'], (int) $x['app']['id']] <=> [(string) $x['app']['dob'], (int) $y['app']['id']],
                default => [(string) $x['app']['submitted_at'], (int) $x['app']['id']] <=> [(string) $y['app']['submitted_at'], (int) $y['app']['id']],
            };
        });

        $listID = $this->transaction(function () use ($branchID, $actorID, $setting, $classID, $roundID, $name, $rules, $ranked, $excluded) {
            $this->db()->insert('admission_merit_lists', [
                'fk_branchID' => $branchID, 'setting_id' => (int) $setting['id'], 'class_id' => $classID, 'round_id' => $roundID,
                'name' => $name, 'rules' => json_encode($rules + ['excluded' => $excluded], JSON_UNESCAPED_UNICODE),
                'total_candidates' => count($ranked), 'status' => 'draft', 'generated_by' => $actorID, 'generated_at' => date('Y-m-d H:i:s'),
            ]);
            $id = (int) $this->db()->insert_id();
            foreach ($ranked as $i => $r) {
                $this->db()->insert('admission_merit_entries', [
                    'merit_list_id' => $id, 'application_id' => (int) $r['app']['id'], 'score' => $r['score'], 'rank_no' => $i + 1,
                    'breakdown' => json_encode($r['breakdown'], JSON_UNESCAPED_UNICODE),
                ]);
            }
            return $id;
        });
        return $this->meritList($branchID, $listID);
    }

    public function meritLists(int $branchID, int $sessionID, int $classID): array
    {
        (new AdmissionInterviewService())->assertInstalled();
        $setting = $this->settingForSession($branchID, $sessionID);
        $db = $this->db();
        $db->select('m.id, m.name, m.class_id, c.class AS class_name, m.round_id, r.name AS round_name, m.total_candidates, m.status, m.generated_at, m.published_at', false)
            ->from('admission_merit_lists m')->join('classes c', 'c.id = m.class_id', 'left')->join('admission_rounds r', 'r.id = m.round_id', 'left')
            ->where('m.fk_branchID', $branchID)->where('m.setting_id', (int) $setting['id']);
        if ($classID > 0) {
            $db->where('m.class_id', $classID);
        }
        return array_map(static fn (array $r) => [
            'id' => (int) $r['id'], 'name' => $r['name'], 'class_id' => (int) $r['class_id'], 'class_name' => $r['class_name'],
            'round_id' => (int) $r['round_id'] ?: null, 'round_name' => $r['round_name'], 'total_candidates' => (int) $r['total_candidates'],
            'status' => $r['status'], 'generated_at' => $r['generated_at'], 'published_at' => $r['published_at'],
        ], $db->order_by('m.id', 'DESC')->get()->result_array());
    }

    public function meritList(int $branchID, int $id): array
    {
        $list = $this->list($branchID, $id);
        $rows = $this->db()->select('e.application_id, e.score, e.rank_no, e.breakdown, a.application_no, a.student_name, a.dob, a.gender, a.father_name, a.mobile,
                a.status, a.document_status, a.payment_status, a.wait_rank, a.decision_at', false)
            ->from('admission_merit_entries e')->join('admission_applications a', 'a.id = e.application_id', 'inner')
            ->where('e.merit_list_id', $id)->order_by('e.rank_no', 'ASC')->get()->result_array();
        $rules = json_decode((string) $list['rules'], true) ?: [];
        $excluded = $rules['excluded'] ?? [];
        unset($rules['excluded']);
        return [
            'id' => (int) $list['id'],
            'name' => $list['name'],
            'session_id' => (int) $list['session_id'],
            'class_id' => (int) $list['class_id'],
            'class_name' => $list['class_name'],
            'round_id' => (int) $list['round_id'] ?: null,
            'round_name' => $list['round_name'],
            'status' => $list['status'],
            'generated_at' => $list['generated_at'],
            'published_at' => $list['published_at'],
            'rules' => $rules,
            'seats' => $this->seats($branchID, (int) $list['session_id'], (int) $list['class_id']),
            'entries' => array_map(fn (array $r) => [
                'rank' => (int) $r['rank_no'],
                'application_id' => (int) $r['application_id'],
                'application_no' => $r['application_no'],
                'student_name' => $r['student_name'],
                'dob' => $r['dob'],
                'gender' => $r['gender'],
                'father_name' => $r['father_name'],
                'mobile' => $r['mobile'],
                'score' => (float) $r['score'],
                'breakdown' => json_decode((string) $r['breakdown'], true) ?: [],
                'status' => $r['status'],
                'status_label' => $this->statusLabel($r['status']),
                'document_status' => $r['document_status'],
                'payment_status' => $r['payment_status'],
                'wait_rank' => $r['wait_rank'] !== null ? (int) $r['wait_rank'] : null,
                'decision_at' => $r['decision_at'],
            ], $rows),
            'excluded' => $excluded,
        ];
    }

    public function publishMerit(int $branchID, int $actorID, int $id): array
    {
        $list = $this->list($branchID, $id);
        if ($list['status'] !== 'draft') {
            throw new AdmissionException(400, 'Only a draft merit list can be published (this one is ' . $list['status'] . ')');
        }
        $this->transaction(function () use ($list, $actorID, $id) {
            $db = $this->db();
            $db->query("UPDATE admission_merit_lists SET status = 'superseded' WHERE setting_id = ? AND class_id = ? AND round_id = ? AND status = 'published'", [(int) $list['setting_id'], (int) $list['class_id'], (int) $list['round_id']]);
            $db->query('UPDATE admission_applications SET merit_rank = NULL WHERE setting_id = ? AND class_id = ?', [(int) $list['setting_id'], (int) $list['class_id']]);
            $db->query('UPDATE admission_applications a JOIN admission_merit_entries e ON e.application_id = a.id AND e.merit_list_id = ? SET a.merit_rank = e.rank_no', [$id]);
            $db->update('admission_merit_lists', ['status' => 'published', 'published_by' => $actorID, 'published_at' => date('Y-m-d H:i:s')], ['id' => $id]);
            return [];
        });
        return $this->meritList($branchID, $id);
    }

    public function deleteMerit(int $branchID, int $id): array
    {
        $list = $this->list($branchID, $id);
        if ($list['status'] === 'published') {
            throw new AdmissionException(400, 'A published merit list cannot be deleted. Generate and publish a new one instead.');
        }
        $this->transaction(function () use ($id) {
            $this->db()->delete('admission_merit_entries', ['merit_list_id' => $id]);
            $this->db()->delete('admission_merit_lists', ['id' => $id]);
            return [];
        });
        return ['deleted' => $id];
    }

    public function exportMerit(int $branchID, int $id, string $format): void
    {
        if (!in_array($format, ['xlsx', 'pdf'], true)) {
            throw new AdmissionException(400, 'format must be xlsx or pdf');
        }
        $m = $this->meritList($branchID, $id);
        $sources = array_column($m['rules']['components'] ?? [], 'source');
        $labels = ['entrance_exam' => 'Exam %', 'interview' => 'Interview %', 'previous_marks' => 'Prev. marks %'];
        $headers = array_merge(['Rank', 'Application no', 'Student', 'Date of birth', 'Father', 'Mobile'], array_map(static fn ($s) => $labels[$s], $sources), ['Score', 'Status', 'Waiting no']);
        $rows = [];
        foreach ($m['entries'] as $e) {
            $parts = array_column($e['breakdown'], 'percentage', 'source');
            $rows[] = array_merge([$e['rank'], $e['application_no'], $e['student_name'], $e['dob'], $e['father_name'], $e['mobile']],
                array_map(static fn ($s) => $parts[$s] ?? '', $sources), [$e['score'], $e['status_label'], $e['wait_rank'] ?? '']);
        }
        AdmissionExport::stream($format, 'merit-list-' . preg_replace('/[^A-Za-z0-9]+/', '-', (string) $m['class_name']) . '-' . date('Ymd'), $this->schoolName($branchID),
            $m['name'] . ' (' . $m['status'] . ')', $headers, $rows);
    }

    // ----------------------------------------------------------------
    // Seats, select, waiting list
    // ----------------------------------------------------------------

    public function seats(int $branchID, int $sessionID, int $classID): array
    {
        $setting = $this->settingForSession($branchID, $sessionID);
        $seat = $this->db()->query('SELECT COUNT(*) AS n, SUM(seats IS NULL) AS unlimited, SUM(seats) AS seats FROM admission_setting_classes WHERE setting_id = ? AND class_id = ?', [(int) $setting['id'], $classID])->row_array();
        $counts = array_column($this->db()->query('SELECT status, COUNT(*) AS c FROM admission_applications WHERE setting_id = ? AND class_id = ? GROUP BY status', [(int) $setting['id'], $classID])->result_array(), 'c', 'status');
        $filled = 0;
        foreach (self::SEATED as $s) {
            $filled += (int) ($counts[$s] ?? 0);
        }
        $seats = ((int) $seat['n'] === 0 || (int) $seat['unlimited'] > 0) ? null : (int) $seat['seats'];
        return [
            'class_id' => $classID,
            'seats' => $seats,
            'filled' => $filled,
            'remaining' => $seats === null ? null : max(0, $seats - $filled),
            'selected' => (int) ($counts['selected'] ?? 0),
            'admission_fee_pending' => (int) ($counts['admission_fee_pending'] ?? 0),
            'confirmed' => (int) ($counts['confirmed'] ?? 0),
            'waiting_list' => (int) ($counts['waiting_list'] ?? 0),
            'rejected' => (int) ($counts['rejected'] ?? 0),
        ];
    }

    /** $p: application_ids[], remark?, public_message?, ignore_seat_limit? */
    public function select(int $branchID, int $actorID, array $p): array
    {
        (new AdmissionInterviewService())->assertInstalled();
        $ids = $this->ids($p['application_ids'] ?? (isset($p['application_id']) ? [$p['application_id']] : null));
        $remark = $this->text($p['remark'] ?? '', 500, 'Selection remark');
        $message = $this->text($p['public_message'] ?? '', 500, 'Message to the parent');
        $ignoreSeats = in_array($p['ignore_seat_limit'] ?? false, [true, 1, '1', 'true'], true);
        $touched = [];
        $result = $this->eachApplication($ids, function (int $id) use ($branchID, $actorID, $remark, $message, $ignoreSeats, &$touched) {
            $app = $this->lockApplication($branchID, $id);
            if (!in_array($app['status'], self::SELECT_FROM, true)) {
                throw new AdmissionException(400, 'This application cannot be selected (status: ' . $this->statusLabel($app['status']) . ')');
            }
            $this->assertSeat($app, $ignoreSeats);
            $this->db()->update('admission_applications', ['status' => 'selected', 'wait_rank' => null, 'decision_at' => date('Y-m-d H:i:s'), 'decision_remark' => $remark !== '' ? $remark : null], ['id' => $id]);
            $this->apps->history($branchID, $id, $app['status'], 'selected', 'select',
                $message !== '' ? $message : 'Congratulations! ' . ($app['student_name'] ?: 'The student') . ' has been selected for admission', 'admin', $actorID,
                array_filter(['remark' => $remark ?: null, 'merit_rank' => $app['merit_rank'] !== null ? (int) $app['merit_rank'] : null, 'seat_limit_ignored' => $ignoreSeats ?: null]));
            $touched[$app['setting_id'] . ':' . $app['class_id']] = [(int) $app['setting_id'], (int) $app['class_id']];
            return ['application_no' => $app['application_no'], 'status' => 'selected', 'sms' => $this->statusSms($branchID, $app, 'selected')];
        });
        $this->renumber($touched);
        return ['selected' => $result['done'], 'failed' => $result['failed'], 'results' => $result['results']];
    }

    /** $p: application_ids[] (in waiting order; added after the current last), remark?, public_message? */
    public function waitlist(int $branchID, int $actorID, array $p): array
    {
        (new AdmissionInterviewService())->assertInstalled();
        $ids = $this->ids($p['application_ids'] ?? (isset($p['application_id']) ? [$p['application_id']] : null));
        $remark = $this->text($p['remark'] ?? '', 500, 'Remark');
        $message = $this->text($p['public_message'] ?? '', 500, 'Message to the parent');
        $touched = [];
        $result = $this->eachApplication($ids, function (int $id) use ($branchID, $actorID, $remark, $message, &$touched) {
            $app = $this->lockApplication($branchID, $id);
            if (!in_array($app['status'], self::WAITLIST_FROM, true)) {
                throw new AdmissionException(400, 'This application cannot be put on the waiting list (status: ' . $this->statusLabel($app['status']) . ')');
            }
            $next = (int) $this->db()->query("SELECT COALESCE(MAX(wait_rank), 0) + 1 AS n FROM admission_applications WHERE setting_id = ? AND class_id = ? AND status = 'waiting_list' FOR UPDATE", [(int) $app['setting_id'], (int) $app['class_id']])->row()->n;
            $this->db()->update('admission_applications', ['status' => 'waiting_list', 'wait_rank' => $next, 'decision_at' => date('Y-m-d H:i:s'), 'decision_remark' => $remark !== '' ? $remark : null], ['id' => $id]);
            $this->apps->history($branchID, $id, $app['status'], 'waiting_list', 'waitlist',
                $message !== '' ? $message : 'Your application is on the waiting list', 'admin', $actorID, array_filter(['remark' => $remark ?: null, 'position' => $next]));
            $touched[$app['setting_id'] . ':' . $app['class_id']] = [(int) $app['setting_id'], (int) $app['class_id']];
            return ['application_no' => $app['application_no'], 'status' => 'waiting_list', 'wait_rank' => $next, 'sms' => $this->statusSms($branchID, $app, 'waiting_list')];
        });
        $this->renumber($touched);
        return ['waitlisted' => $result['done'], 'failed' => $result['failed'], 'results' => $result['results']];
    }

    /** Select the top $count of the class's waiting list while seats are free. */
    public function promote(int $branchID, int $actorID, array $p): array
    {
        (new AdmissionInterviewService())->assertInstalled();
        $setting = $this->settingForSession($branchID, (int) ($p['session_id'] ?? 0));
        $classID = (int) ($p['class_id'] ?? 0);
        $count = max(1, min(50, (int) ($p['count'] ?? 1)));
        $seats = $this->seats($branchID, (int) $setting['session_id'], $classID);
        if ($seats['remaining'] === 0) {
            throw new AdmissionException(400, 'No seats left in this class (' . $seats['filled'] . ' of ' . $seats['seats'] . ' filled)');
        }
        if ($seats['remaining'] !== null) {
            $count = min($count, $seats['remaining']);
        }
        $ids = array_map('intval', array_column($this->db()->query(
            "SELECT id FROM admission_applications WHERE setting_id = ? AND class_id = ? AND status = 'waiting_list' ORDER BY wait_rank, id LIMIT " . $count,
            [(int) $setting['id'], $classID]
        )->result_array(), 'id'));
        if ($ids === []) {
            throw new AdmissionException(400, 'The waiting list of this class is empty');
        }
        return $this->select($branchID, $actorID, [
            'application_ids' => $ids,
            'remark' => $p['remark'] ?? 'Promoted from the waiting list',
            'public_message' => $p['public_message'] ?? '',
        ]);
    }

    // ----------------------------------------------------------------

    private function list(int $branchID, int $id): array
    {
        (new AdmissionInterviewService())->assertInstalled();
        $row = $id > 0 ? $this->db()->select('m.*, s.session_id, c.class AS class_name, r.name AS round_name', false)->from('admission_merit_lists m')
            ->join('admission_settings s', 's.id = m.setting_id', 'inner')->join('classes c', 'c.id = m.class_id', 'left')->join('admission_rounds r', 'r.id = m.round_id', 'left')
            ->where('m.id', $id)->where('m.fk_branchID', $branchID)->limit(1)->get()->row_array() : null;
        if (!$row) {
            throw new AdmissionException(404, 'Merit list not found');
        }
        return $row;
    }

    private function components(int $settingID, $raw): array
    {
        if (!is_array($raw) || $raw === []) {
            throw new AdmissionException(400, 'components is required, e.g. [{"source":"entrance_exam","exam_id":1,"weight":70},{"source":"interview","weight":30}]');
        }
        $out = [];
        $seen = [];
        foreach ($raw as $i => $c) {
            $source = is_array($c) ? (string) ($c['source'] ?? '') : '';
            if (!in_array($source, self::SOURCES, true)) {
                throw new AdmissionException(400, 'Component ' . ($i + 1) . ': source must be one of ' . implode(', ', self::SOURCES));
            }
            $weight = $c['weight'] ?? 1;
            if (!is_numeric($weight) || (float) $weight <= 0 || (float) $weight > 100) {
                throw new AdmissionException(400, 'Component ' . ($i + 1) . ': weight must be between 0 and 100');
            }
            $item = ['source' => $source, 'weight' => round((float) $weight, 2)];
            if ($source === 'entrance_exam') {
                $exam = $this->db()->select('id, name, total_marks')->from('admission_entrance_exams')->where('id', (int) ($c['exam_id'] ?? 0))->where('setting_id', $settingID)->limit(1)->get()->row_array();
                if (!$exam) {
                    throw new AdmissionException(400, 'Component ' . ($i + 1) . ': exam_id is not an exam of this session');
                }
                $item += ['exam_id' => (int) $exam['id'], 'exam_name' => $exam['name']];
            }
            $key = $source . ':' . ($item['exam_id'] ?? '');
            if (isset($seen[$key])) {
                throw new AdmissionException(400, 'Component ' . ($i + 1) . ' is listed twice');
            }
            $seen[$key] = true;
            $out[] = $item;
        }
        return $out;
    }

    /** @return array{0: float, 1: array, 2: ?string} score, breakdown, exclusion reason */
    private function score(array $app, array $components, array $rules): array
    {
        if ($rules['require_documents_verified'] && $app['document_status'] !== 'verified') {
            return [0.0, [], 'Documents not verified'];
        }
        $sum = 0.0;
        $weights = 0.0;
        $breakdown = [];
        foreach ($components as $c) {
            $pct = null;
            $note = null;
            if ($c['source'] === 'entrance_exam') {
                $m = $this->db()->select('m.total, m.result, e.total_marks')->from('admission_entrance_marks m')->join('admission_entrance_exams e', 'e.id = m.exam_id', 'inner')
                    ->where('m.exam_id', $c['exam_id'])->where('m.application_id', (int) $app['id'])->limit(1)->get()->row_array();
                if (!$m || $m['result'] === 'pending') {
                    $note = 'No result for ' . $c['exam_name'];
                } elseif ($m['result'] === 'absent' || ($m['result'] === 'fail' && $rules['exclude_failed'])) {
                    if ($rules['exclude_failed']) {
                        return [0.0, [], ucfirst($m['result']) . ' in ' . $c['exam_name']];
                    }
                    $pct = 0.0;
                } else {
                    $pct = (float) $m['total_marks'] > 0 ? (float) $m['total'] * 100 / (float) $m['total_marks'] : 0.0;
                }
            } elseif ($c['source'] === 'interview') {
                $iv = $this->db()->query("SELECT status, marks, max_marks FROM admission_interviews WHERE application_id = ? AND status IN ('completed','absent') ORDER BY completed_at DESC, id DESC LIMIT 1", [(int) $app['id']])->row_array();
                if (!$iv || ($iv['status'] === 'completed' && ($iv['marks'] === null || (float) $iv['max_marks'] <= 0))) {
                    $note = 'No interview marks';
                } elseif ($iv['status'] === 'absent') {
                    if ($rules['exclude_failed']) {
                        return [0.0, [], 'Absent for the interview'];
                    }
                    $pct = 0.0;
                } else {
                    $pct = (float) $iv['marks'] * 100 / (float) $iv['max_marks'];
                }
            } else {
                $v = (json_decode((string) $app['form_data'], true) ?: [])['previous_marks'] ?? null;
                if (is_numeric($v)) {
                    $pct = (float) $v;
                } else {
                    $note = 'No previous class marks';
                }
            }
            if ($pct === null) {
                if (!$rules['missing_as_zero']) {
                    return [0.0, [], $note];
                }
                $pct = 0.0;
            }
            $breakdown[] = ['source' => $c['source'], 'weight' => $c['weight'], 'percentage' => round($pct, 2)] + ($note !== null ? ['note' => $note . ' (counted as 0)'] : []);
            $sum += $c['weight'] * $pct;
            $weights += $c['weight'];
        }
        return [round($sum / $weights, 3), $breakdown, null];
    }

    private function assertSeat(array $app, bool $ignore): void
    {
        // Lock the session's settings row: serialises concurrent selections.
        $this->db()->query('SELECT id FROM admission_settings WHERE id = ? FOR UPDATE', [(int) $app['setting_id']]);
        $seat = $this->db()->query('SELECT COUNT(*) AS n, SUM(seats IS NULL) AS unlimited, SUM(seats) AS seats FROM admission_setting_classes WHERE setting_id = ? AND class_id = ?', [(int) $app['setting_id'], (int) $app['class_id']])->row_array();
        if ($ignore || (int) $seat['n'] === 0 || (int) $seat['unlimited'] > 0) {
            return;
        }
        $filled = (int) $this->db()->query("SELECT COUNT(*) AS c FROM admission_applications WHERE setting_id = ? AND class_id = ? AND status IN ('selected','admission_fee_pending','confirmed')", [(int) $app['setting_id'], (int) $app['class_id']])->row()->c;
        if ($filled >= (int) $seat['seats']) {
            throw new AdmissionException(400, 'No seats left in this class (' . $filled . ' of ' . (int) $seat['seats'] . ' filled). Use the waiting list, or ignore_seat_limit.');
        }
    }

    private function renumber(array $touched): void
    {
        foreach ($touched as [$settingID, $classID]) {
            $this->apps->renumberWaitingList($settingID, $classID);
        }
    }
}
