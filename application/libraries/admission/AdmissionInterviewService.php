<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/AdmissionServiceTools.php';
require_once __DIR__ . '/AdmissionReviewService.php';

/**
 * Phase 7 interviews (school side): schedule (single / bulk with time
 * slots), reschedule, result (marks / absent), cancel, list.
 * Only when the session's interview_enabled is on.
 *
 * A shortlisted application moves to interview_scheduled; one that is
 * already interview_scheduled / exam_scheduled keeps its status. Marks and
 * remarks are internal; the parent sees date, time, mode, venue, note.
 */
final class AdmissionInterviewService
{
    use AdmissionServiceTools;

    public const SCHEDULE_FROM = ['shortlisted', 'interview_scheduled', 'exam_scheduled'];
    public const ACTIVE = ['scheduled', 'rescheduled'];
    public const MODES = ['in_person', 'online', 'phone'];

    private CI_Controller $ci;
    private AdmissionApplicationService $apps;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->apps = new AdmissionApplicationService();
    }

    public function assertInstalled(): void
    {
        (new AdmissionReviewService())->assertInstalled();
        $count = (int) $this->db()->query("SELECT COUNT(*) AS c FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('admission_interviews','admission_entrance_exams','admission_entrance_marks','admission_merit_lists','admission_merit_entries','admission_rounds','admission_shortlist')")->row()->c;
        if ($count !== 7) {
            throw new AdmissionException(503, 'Online admission Phase 6/7 tables are not installed. Run docs/Online Admssion/school-online-admission.sql on this school database.');
        }
    }

    /**
     * $p: application_ids[], scheduled_at "YYYY-MM-DD HH:MM", slot_minutes? (bulk:
     * each next application this many minutes later), duration_minutes?, mode,
     * venue?, panel[] (staff ids), round_id?, max_marks?, parent_note?
     */
    public function schedule(int $branchID, int $actorID, array $p): array
    {
        $this->assertInstalled();
        $ids = $this->ids($p['application_ids'] ?? (isset($p['application_id']) ? [$p['application_id']] : null));
        $start = $this->dateTime($p['scheduled_at'] ?? '', 'scheduled_at');
        if (strtotime($start) < time() - 300) {
            throw new AdmissionException(400, 'The interview time is in the past');
        }
        $slot = (int) ($p['slot_minutes'] ?? 0);
        if ($slot < 0 || $slot > 480) {
            throw new AdmissionException(400, 'slot_minutes must be between 0 and 480');
        }
        $fields = $this->detailsInput($branchID, $p, true);
        $roundID = (int) ($p['round_id'] ?? 0);
        $maxMarks = $this->marksValue($p['max_marks'] ?? null, 'max_marks', 1000, true);

        $n = 0;
        $result = $this->eachApplication($ids, function (int $id) use ($branchID, $actorID, $start, $slot, &$n, $fields, $roundID, $maxMarks) {
            $app = $this->lockApplication($branchID, $id);
            $this->assertInterviewsOn($app);
            if (!in_array($app['status'], self::SCHEDULE_FROM, true)) {
                throw new AdmissionException(400, 'Shortlist the application first (it is ' . strtolower($this->statusLabel($app['status'])) . ')');
            }
            if ($roundID > 0 && !$this->db()->select('id')->from('admission_rounds')->where('id', $roundID)->where('setting_id', (int) $app['setting_id'])->limit(1)->get()->row_array()) {
                throw new AdmissionException(400, 'The round belongs to another session');
            }
            if ($this->db()->query("SELECT id FROM admission_interviews WHERE application_id = ? AND status IN ('scheduled','rescheduled') LIMIT 1", [$id])->row_array()) {
                throw new AdmissionException(400, 'An interview is already scheduled. Reschedule or cancel it first.');
            }
            $at = date('Y-m-d H:i:s', strtotime($start) + $n * $slot * 60);
            $this->db()->insert('admission_interviews', [
                'fk_branchID' => $branchID,
                'application_id' => $id,
                'round_id' => $roundID,
                'scheduled_at' => $at,
                'max_marks' => $maxMarks,
                'created_by' => $actorID,
                'updated_by' => $actorID,
            ] + $fields);
            $interviewID = (int) $this->db()->insert_id();
            $to = $app['status'] === 'shortlisted' ? 'interview_scheduled' : $app['status'];
            if ($to !== $app['status']) {
                $this->db()->update('admission_applications', ['status' => $to], ['id' => $id]);
            }
            $this->apps->history($branchID, $id, $app['status'], $to, 'interview_scheduled', $this->parentMessage('Interview scheduled', $at, $fields), 'admin', $actorID,
                ['interview_id' => $interviewID, 'panel' => json_decode($fields['panel'], true)]);
            $n++;
            return ['application_no' => $app['application_no'], 'interview_id' => $interviewID, 'scheduled_at' => $at, 'sms' => $this->interviewSms($branchID, $app, $at, $fields)];
        });
        return ['scheduled' => $result['done'], 'failed' => $result['failed'], 'results' => $result['results']];
    }

    /** $p: interview_id, scheduled_at, reason?, and optional duration_minutes / mode / venue / panel / parent_note */
    public function reschedule(int $branchID, int $actorID, array $p): array
    {
        $this->assertInstalled();
        $at = $this->dateTime($p['scheduled_at'] ?? '', 'scheduled_at');
        if (strtotime($at) < time() - 300) {
            throw new AdmissionException(400, 'The interview time is in the past');
        }
        $reason = $this->text($p['reason'] ?? '', 300, 'Reason');
        $fields = $this->detailsInput($branchID, $p, false);
        $interviewID = (int) ($p['interview_id'] ?? 0);
        $sms = $this->transaction(function () use ($branchID, $actorID, $interviewID, $at, $reason, $fields) {
            [$interview, $app] = $this->lockInterview($branchID, $interviewID);
            if (!in_array($interview['status'], self::ACTIVE, true)) {
                throw new AdmissionException(400, 'Only a scheduled interview can be rescheduled (this one is ' . $interview['status'] . ')');
            }
            $this->db()->set('reschedule_count', 'reschedule_count + 1', false)->where('id', $interviewID)
                ->update('admission_interviews', ['scheduled_at' => $at, 'status' => 'rescheduled', 'updated_by' => $actorID] + $fields);
            $merged = $fields + $interview;
            $this->apps->history($branchID, (int) $app['id'], $app['status'], $app['status'], 'interview_rescheduled', $this->parentMessage('Interview rescheduled', $at, $merged), 'admin', $actorID,
                ['interview_id' => $interviewID, 'from' => $interview['scheduled_at'], 'to' => $at, 'reason' => $reason]);
            return $this->interviewSms($branchID, $app, $at, $merged);
        });
        return $this->interview($branchID, $interviewID) + ['sms' => $sms];
    }

    /** $p: interview_id, status completed|absent, marks?, max_marks?, remark? (can be edited later) */
    public function result(int $branchID, int $actorID, array $p): array
    {
        $this->assertInstalled();
        $status = strtolower(trim((string) ($p['status'] ?? '')));
        if (!in_array($status, ['completed', 'absent'], true)) {
            throw new AdmissionException(400, 'status must be completed or absent');
        }
        $remark = $this->text($p['remark'] ?? '', 500, 'Remark');
        $interviewID = (int) ($p['interview_id'] ?? 0);
        $this->transaction(function () use ($branchID, $actorID, $interviewID, $status, $remark, $p) {
            [$interview, $app] = $this->lockInterview($branchID, $interviewID);
            if ($interview['status'] === 'cancelled') {
                throw new AdmissionException(400, 'This interview was cancelled');
            }
            $max = $this->marksValue($p['max_marks'] ?? $interview['max_marks'], 'max_marks', 1000, true);
            $marks = null;
            if ($status === 'completed') {
                $marks = $this->marksValue($p['marks'] ?? null, 'marks', 1000, true);
                if ($marks !== null && $max === null) {
                    throw new AdmissionException(400, 'Give max_marks together with marks');
                }
                if ($marks !== null && $marks > $max) {
                    throw new AdmissionException(400, 'marks cannot be more than max_marks (' . $max . ')');
                }
            }
            $this->db()->update('admission_interviews', [
                'status' => $status, 'marks' => $marks, 'max_marks' => $max, 'remark' => $remark !== '' ? $remark : null,
                'completed_at' => date('Y-m-d H:i:s'), 'updated_by' => $actorID,
            ], ['id' => $interviewID]);
            $first = in_array($interview['status'], self::ACTIVE, true);
            $this->apps->history($branchID, (int) $app['id'], $app['status'], $app['status'], 'interview_result',
                $first ? ($status === 'completed' ? 'Interview completed' : 'Marked absent for the interview') : null, 'admin', $actorID,
                ['interview_id' => $interviewID, 'status' => $status, 'marks' => $marks, 'max_marks' => $max]);
            return [];
        });
        return $this->interview($branchID, $interviewID);
    }

    public function cancel(int $branchID, int $actorID, int $interviewID, string $reason): array
    {
        $this->assertInstalled();
        $reason = $this->text($reason, 300, 'Reason');
        $this->transaction(function () use ($branchID, $actorID, $interviewID, $reason) {
            [$interview, $app] = $this->lockInterview($branchID, $interviewID);
            if (!in_array($interview['status'], self::ACTIVE, true)) {
                throw new AdmissionException(400, 'Only a scheduled interview can be cancelled');
            }
            $this->db()->update('admission_interviews', ['status' => 'cancelled', 'remark' => $reason !== '' ? $reason : $interview['remark'], 'updated_by' => $actorID], ['id' => $interviewID]);
            $to = $app['status'];
            if ($app['status'] === 'interview_scheduled') {
                $pendingExam = $this->db()->query("SELECT id FROM admission_entrance_marks WHERE application_id = ? AND result = 'pending' LIMIT 1", [(int) $app['id']])->row_array();
                $doneInterview = $this->db()->query("SELECT id FROM admission_interviews WHERE application_id = ? AND status IN ('completed','absent') LIMIT 1", [(int) $app['id']])->row_array();
                $to = $pendingExam ? 'exam_scheduled' : ($doneInterview ? 'interview_scheduled' : 'shortlisted');
                if ($to !== $app['status']) {
                    $this->db()->update('admission_applications', ['status' => $to], ['id' => (int) $app['id']]);
                }
            }
            $this->apps->history($branchID, (int) $app['id'], $app['status'], $to, 'interview_cancelled', 'The interview has been cancelled', 'admin', $actorID, ['interview_id' => $interviewID, 'reason' => $reason]);
            return [];
        });
        return $this->interview($branchID, $interviewID);
    }

    public function listInterviews(int $branchID, array $f): array
    {
        $this->assertInstalled();
        $page = max(1, (int) ($f['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($f['per_page'] ?? 20)));
        $total = (int) $this->query($branchID, $f)->count_all_results();
        $rows = $this->query($branchID, $f)
            ->select('i.*, a.application_no, a.student_name, a.father_name, a.mobile, a.status AS application_status, a.class_id, c.class AS class_name, a.session_id, r.name AS round_name', false)
            ->order_by('i.scheduled_at', strtolower((string) ($f['order'] ?? 'asc')) === 'desc' ? 'DESC' : 'ASC')->order_by('i.id', 'ASC')
            ->limit($perPage, ($page - 1) * $perPage)->get()->result_array();
        $names = $this->staffNames(array_merge([], ...array_map(static fn (array $r) => json_decode((string) $r['panel'], true) ?: [], $rows)));
        return [
            'interviews' => array_map(fn (array $r) => $this->view($r, $names), $rows),
            'pagination' => ['current_page' => $page, 'per_page' => $perPage, 'total_rows' => $total, 'total_pages' => (int) ceil($total / $perPage)],
        ];
    }

    public function interview(int $branchID, int $interviewID): array
    {
        $row = $this->db()->select('i.*, a.application_no, a.student_name, a.father_name, a.mobile, a.status AS application_status, a.class_id, c.class AS class_name, a.session_id, r.name AS round_name', false)
            ->from('admission_interviews i')->join('admission_applications a', 'a.id = i.application_id', 'inner')
            ->join('classes c', 'c.id = a.class_id', 'left')->join('admission_rounds r', 'r.id = i.round_id', 'left')
            ->where('i.id', $interviewID)->where('i.fk_branchID', $branchID)->limit(1)->get()->row_array();
        if (!$row) {
            throw new AdmissionException(404, 'Interview not found');
        }
        return $this->view($row, $this->staffNames(json_decode((string) $row['panel'], true) ?: []));
    }

    // ----------------------------------------------------------------

    private function query(int $branchID, array $f)
    {
        $db = $this->db();
        $db->from('admission_interviews i')->join('admission_applications a', 'a.id = i.application_id', 'inner')
            ->join('classes c', 'c.id = a.class_id', 'left')->join('admission_rounds r', 'r.id = i.round_id', 'left')
            ->where('i.fk_branchID', $branchID);
        foreach (['session_id' => 'a.session_id', 'class_id' => 'a.class_id', 'application_id' => 'i.application_id'] as $key => $col) {
            if ((int) ($f[$key] ?? 0) > 0) {
                $db->where($col, (int) $f[$key]);
            }
        }
        if (isset($f['round_id']) && is_numeric($f['round_id'])) {
            $db->where('i.round_id', (int) $f['round_id']);
        }
        $statuses = array_values(array_intersect(array_map('trim', explode(',', (string) ($f['status'] ?? ''))), ['scheduled', 'rescheduled', 'completed', 'absent', 'cancelled']));
        if ($statuses) {
            $db->where_in('i.status', $statuses);
        }
        if ((int) ($f['panel_staff_id'] ?? 0) > 0) {
            $db->where("JSON_CONTAINS(i.panel, '" . (int) $f['panel_staff_id'] . "')", null, false);
        }
        $date = (string) ($f['date'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $db->where('i.scheduled_at >=', $date . ' 00:00:00')->where('i.scheduled_at <=', $date . ' 23:59:59');
        }
        foreach (['from_date' => ['>=', ' 00:00:00'], 'to_date' => ['<=', ' 23:59:59']] as $key => [$op, $time]) {
            $d = (string) ($f[$key] ?? '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
                $db->where('i.scheduled_at ' . $op, $d . $time);
            }
        }
        $search = trim((string) ($f['search'] ?? ''));
        if ($search !== '') {
            $db->group_start()->like('a.application_no', mb_substr($search, 0, 60))->or_like('a.student_name', mb_substr($search, 0, 60))->or_like('a.mobile', mb_substr($search, 0, 60))->group_end();
        }
        return $db;
    }

    private function view(array $r, array $names): array
    {
        $panel = json_decode((string) $r['panel'], true) ?: [];
        return [
            'interview_id' => (int) $r['id'],
            'application_id' => (int) $r['application_id'],
            'application_no' => $r['application_no'],
            'student_name' => $r['student_name'],
            'father_name' => $r['father_name'],
            'mobile' => $r['mobile'],
            'class_id' => (int) $r['class_id'],
            'class_name' => $r['class_name'],
            'application_status' => $r['application_status'],
            'round_id' => (int) $r['round_id'] ?: null,
            'round_name' => $r['round_name'],
            'scheduled_at' => $r['scheduled_at'],
            'duration_minutes' => $r['duration_minutes'] !== null ? (int) $r['duration_minutes'] : null,
            'mode' => $r['mode'],
            'venue' => $r['venue'],
            'panel' => array_map(static fn (int $id) => ['staff_id' => $id, 'name' => $names[$id] ?? null], array_map('intval', $panel)),
            'parent_note' => $r['parent_note'],
            'status' => $r['status'],
            'marks' => $r['marks'] !== null ? (float) $r['marks'] : null,
            'max_marks' => $r['max_marks'] !== null ? (float) $r['max_marks'] : null,
            'remark' => $r['remark'],
            'reschedule_count' => (int) $r['reschedule_count'],
            'completed_at' => $r['completed_at'],
        ];
    }

    /** duration / mode / venue / panel / parent_note from input ($all = fill defaults). */
    private function detailsInput(int $branchID, array $p, bool $all): array
    {
        $out = [];
        if ($all || array_key_exists('mode', $p)) {
            $mode = strtolower(trim((string) ($p['mode'] ?? 'in_person')));
            if (!in_array($mode, self::MODES, true)) {
                throw new AdmissionException(400, 'mode must be one of: ' . implode(', ', self::MODES));
            }
            $out['mode'] = $mode;
        }
        if ($all || array_key_exists('venue', $p)) {
            $venue = $this->text($p['venue'] ?? '', 255, 'Venue');
            $out['venue'] = $venue !== '' ? $venue : null;
        }
        if ($all || array_key_exists('panel', $p)) {
            $out['panel'] = json_encode($this->staffIds($branchID, $p['panel'] ?? []));
        }
        if ($all || array_key_exists('parent_note', $p)) {
            $note = $this->text($p['parent_note'] ?? '', 500, 'Note for the parent');
            $out['parent_note'] = $note !== '' ? $note : null;
        }
        if ($all || array_key_exists('duration_minutes', $p)) {
            $d = $p['duration_minutes'] ?? null;
            if ($d !== null && $d !== '' && (!is_numeric($d) || (int) $d < 1 || (int) $d > 600)) {
                throw new AdmissionException(400, 'duration_minutes must be between 1 and 600');
            }
            $out['duration_minutes'] = $d === null || $d === '' ? null : (int) $d;
        }
        return $out;
    }

    private function marksValue($value, string $label, float $max, bool $nullable): ?float
    {
        if ($value === null || $value === '') {
            if ($nullable) {
                return null;
            }
            throw new AdmissionException(400, $label . ' is required');
        }
        if (!is_numeric($value) || (float) $value < 0 || (float) $value > $max) {
            throw new AdmissionException(400, $label . ' must be a number between 0 and ' . $max);
        }
        return round((float) $value, 2);
    }

    private function assertInterviewsOn(array $app): void
    {
        if ((int) ($this->settingByID((int) $app['setting_id'])['interview_enabled'] ?? 0) !== 1) {
            throw new AdmissionException(400, 'Interviews are switched off for this session (Admission Settings -> interview_enabled)');
        }
    }

    /** @return array{0: array, 1: array} interview row, application row (both locked) */
    private function lockInterview(int $branchID, int $interviewID): array
    {
        $interview = $this->db()->query('SELECT * FROM admission_interviews WHERE id = ? AND fk_branchID = ? FOR UPDATE', [$interviewID, $branchID])->row_array();
        if (!$interview) {
            throw new AdmissionException(404, 'Interview not found');
        }
        return [$interview, $this->lockApplication($branchID, (int) $interview['application_id'])];
    }

    private function parentMessage(string $prefix, string $at, array $f): string
    {
        $mode = ['in_person' => 'In person', 'online' => 'Online', 'phone' => 'By phone'][$f['mode'] ?? 'in_person'] ?? '';
        $text = $prefix . ' on ' . date('d M Y', strtotime($at)) . ' at ' . date('h:i A', strtotime($at)) . ' (' . $mode . ')';
        if (!empty($f['venue'])) {
            $text .= '. Venue: ' . $f['venue'];
        }
        return mb_substr($text, 0, 500);
    }

    private function interviewSms(int $branchID, array $app, string $at, array $f): array
    {
        return $this->sms($branchID, $app, 'Admission Interview', [
            'date' => date('d M Y', strtotime($at)),
            'time' => date('h:i A', strtotime($at)),
            'venue' => (string) ($f['venue'] ?? ($f['mode'] ?? '')),
        ]);
    }
}
