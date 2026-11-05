<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/AdmissionServiceTools.php';
require_once __DIR__ . '/AdmissionInterviewService.php';
require_once __DIR__ . '/AdmissionExport.php';

/**
 * Phase 7 entrance examinations (school side): exams per session (date,
 * subjects with max marks, total, passing marks), candidates, subject-wise
 * marks grid -> total + pass / fail / absent, results, export.
 * Only when the session's entrance_exam_enabled is on.
 *
 * Assigning moves a shortlisted application to exam_scheduled (an
 * interview_scheduled one keeps its status). Marks are internal; the
 * parent sees the exam name, date, time, venue, instructions.
 */
final class AdmissionExamService
{
    use AdmissionServiceTools;

    private const MAX_SUBJECTS = 20;

    private CI_Controller $ci;
    private AdmissionApplicationService $apps;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->apps = new AdmissionApplicationService();
    }

    public function exams(int $branchID, int $sessionID): array
    {
        (new AdmissionInterviewService())->assertInstalled();
        $setting = $this->settingForSession($branchID, $sessionID);
        $rows = $this->db()->query(
            "SELECT e.*,
                (SELECT COUNT(*) FROM admission_entrance_marks m WHERE m.exam_id = e.id) AS candidates,
                (SELECT COUNT(*) FROM admission_entrance_marks m WHERE m.exam_id = e.id AND m.result IN ('pass','fail')) AS appeared,
                (SELECT COUNT(*) FROM admission_entrance_marks m WHERE m.exam_id = e.id AND m.result = 'pass') AS passed,
                (SELECT COUNT(*) FROM admission_entrance_marks m WHERE m.exam_id = e.id AND m.result = 'absent') AS absent
             FROM admission_entrance_exams e WHERE e.fk_branchID = ? AND e.setting_id = ? ORDER BY e.exam_date, e.id",
            [$branchID, (int) $setting['id']]
        )->result_array();
        return [
            'session_id' => $sessionID,
            'entrance_exam_enabled' => (bool) $setting['entrance_exam_enabled'],
            'exams' => array_map([$this, 'examView'], $rows),
        ];
    }

    /** Create (no id) or update an exam. Subjects can't change once marks are entered. */
    public function save(int $branchID, int $actorID, array $p): array
    {
        (new AdmissionInterviewService())->assertInstalled();
        $setting = $this->settingForSession($branchID, (int) ($p['session_id'] ?? 0));
        $name = $this->text($p['name'] ?? '', 150, 'Exam name');
        if ($name === '') {
            throw new AdmissionException(400, 'Exam name is required');
        }
        $date = (string) ($p['exam_date'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date)) {
            throw new AdmissionException(400, 'exam_date must be YYYY-MM-DD');
        }
        $time = trim((string) ($p['start_time'] ?? ''));
        if ($time !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', substr($time, 0, 5))) {
            throw new AdmissionException(400, 'start_time must be HH:MM');
        }
        $subjects = $this->subjects($p['subjects'] ?? null);
        $total = round(array_sum(array_column($subjects, 'max_marks')), 2);
        $passing = $p['passing_marks'] ?? 0;
        if (!is_numeric($passing) || (float) $passing < 0 || (float) $passing > $total) {
            throw new AdmissionException(400, 'passing_marks must be between 0 and the total (' . $total . ')');
        }
        $classIDs = array_values(array_unique(array_filter(array_map('intval', is_array($p['class_ids'] ?? null) ? $p['class_ids'] : []), static fn (int $v) => $v > 0)));
        if ($classIDs && count($this->db()->select('id')->from('classes')->where_in('id', $classIDs)->get()->result_array()) !== count($classIDs)) {
            throw new AdmissionException(400, 'Unknown class in class_ids');
        }
        $duration = $p['duration_minutes'] ?? null;
        if ($duration !== null && $duration !== '' && (!is_numeric($duration) || (int) $duration < 1 || (int) $duration > 600)) {
            throw new AdmissionException(400, 'duration_minutes must be between 1 and 600');
        }
        $venue = $this->text($p['venue'] ?? '', 255, 'Venue');
        $instructions = $this->text($p['instructions'] ?? '', 1000, 'Instructions');

        $db = $this->db();
        $id = (int) ($p['id'] ?? 0);
        if ($db->select('id')->from('admission_entrance_exams')->where('setting_id', (int) $setting['id'])->where('name', $name)->where('id <>', $id)->limit(1)->get()->row_array()) {
            throw new AdmissionException(400, 'An exam with this name already exists for this session');
        }
        $row = [
            'name' => $name, 'exam_date' => $date, 'start_time' => $time !== '' ? substr($time, 0, 5) . ':00' : null,
            'duration_minutes' => $duration === null || $duration === '' ? null : (int) $duration,
            'venue' => $venue !== '' ? $venue : null, 'class_ids' => json_encode($classIDs),
            'subjects' => json_encode($subjects, JSON_UNESCAPED_UNICODE), 'total_marks' => $total, 'passing_marks' => round((float) $passing, 2),
            'instructions' => $instructions !== '' ? $instructions : null, 'updated_by' => $actorID,
        ];
        if (array_key_exists('is_active', $p)) {
            $row['is_active'] = in_array($p['is_active'], [true, 1, '1', 'true', 'yes'], true) ? 1 : 0;
        }
        if ($id > 0) {
            $old = $db->select('*')->from('admission_entrance_exams')->where('id', $id)->where('fk_branchID', $branchID)->where('setting_id', (int) $setting['id'])->limit(1)->get()->row_array();
            if (!$old) {
                throw new AdmissionException(404, 'Exam not found');
            }
            $entered = (int) $db->query("SELECT COUNT(*) AS c FROM admission_entrance_marks WHERE exam_id = ? AND result <> 'pending'", [$id])->row()->c;
            $changed = json_decode((string) $old['subjects'], true) != $subjects || (float) $old['passing_marks'] !== (float) $row['passing_marks'];
            if ($entered > 0 && $changed) {
                throw new AdmissionException(400, 'Marks are already entered for ' . $entered . ' candidate(s): subjects and passing marks can no longer be changed');
            }
            $db->update('admission_entrance_exams', $row, ['id' => $id]);
        } else {
            $db->insert('admission_entrance_exams', $row + ['fk_branchID' => $branchID, 'setting_id' => (int) $setting['id'], 'created_by' => $actorID, 'is_active' => $row['is_active'] ?? 1]);
        }
        return $this->exams($branchID, (int) $setting['session_id']);
    }

    public function delete(int $branchID, int $examID): array
    {
        $exam = $this->exam($branchID, $examID);
        $used = (int) $this->db()->query('SELECT COUNT(*) AS c FROM admission_entrance_marks WHERE exam_id = ?', [$examID])->row()->c;
        if ($used > 0) {
            throw new AdmissionException(400, 'This exam has ' . $used . ' candidate(s). Remove them first, or turn the exam off (is_active: false).');
        }
        $this->db()->delete('admission_entrance_exams', ['id' => $examID]);
        return $this->exams($branchID, (int) $exam['session_id']);
    }

    public function assign(int $branchID, int $actorID, int $examID, $applicationIDs): array
    {
        $exam = $this->exam($branchID, $examID);
        if ((int) $exam['is_active'] !== 1) {
            throw new AdmissionException(400, 'This exam is turned off');
        }
        if ((int) ($this->settingByID((int) $exam['setting_id'])['entrance_exam_enabled'] ?? 0) !== 1) {
            throw new AdmissionException(400, 'Entrance exams are switched off for this session (Admission Settings -> entrance_exam_enabled)');
        }
        $classIDs = json_decode((string) $exam['class_ids'], true) ?: [];
        $ids = $this->ids($applicationIDs);
        $result = $this->eachApplication($ids, function (int $id) use ($branchID, $actorID, $exam, $classIDs) {
            $app = $this->lockApplication($branchID, $id);
            if ((int) $app['setting_id'] !== (int) $exam['setting_id']) {
                throw new AdmissionException(400, 'The exam belongs to another session');
            }
            if ($classIDs && !in_array((int) $app['class_id'], $classIDs, true)) {
                throw new AdmissionException(400, 'This exam is not for the applied class');
            }
            if (!in_array($app['status'], AdmissionInterviewService::SCHEDULE_FROM, true)) {
                throw new AdmissionException(400, 'Shortlist the application first (it is ' . strtolower($this->statusLabel($app['status'])) . ')');
            }
            if ($this->db()->select('id')->from('admission_entrance_marks')->where('exam_id', (int) $exam['id'])->where('application_id', $id)->limit(1)->get()->row_array()) {
                throw new AdmissionException(400, 'Already assigned to this exam');
            }
            $this->db()->insert('admission_entrance_marks', ['fk_branchID' => $branchID, 'exam_id' => (int) $exam['id'], 'application_id' => $id, 'result' => 'pending', 'assigned_by' => $actorID]);
            $to = $app['status'] === 'shortlisted' ? 'exam_scheduled' : $app['status'];
            if ($to !== $app['status']) {
                $this->db()->update('admission_applications', ['status' => $to], ['id' => $id]);
            }
            $this->apps->history($branchID, $id, $app['status'], $to, 'exam_assigned', $this->parentMessage($exam), 'admin', $actorID, ['exam_id' => (int) $exam['id']]);
            return ['application_no' => $app['application_no'], 'sms' => $this->sms($branchID, $app, 'Admission Exam', [
                'exam_name' => $exam['name'],
                'date' => date('d M Y', strtotime((string) $exam['exam_date'])),
                'time' => $exam['start_time'] ? date('h:i A', strtotime((string) $exam['start_time'])) : '',
                'venue' => (string) $exam['venue'],
            ])];
        });
        return ['assigned' => $result['done'], 'failed' => $result['failed'], 'results' => $result['results']];
    }

    public function unassign(int $branchID, int $actorID, int $examID, int $applicationID): array
    {
        $exam = $this->exam($branchID, $examID);
        $this->transaction(function () use ($branchID, $actorID, $exam, $applicationID) {
            $app = $this->lockApplication($branchID, $applicationID);
            $row = $this->db()->query('SELECT * FROM admission_entrance_marks WHERE exam_id = ? AND application_id = ? FOR UPDATE', [(int) $exam['id'], $applicationID])->row_array();
            if (!$row) {
                throw new AdmissionException(404, 'This application is not assigned to the exam');
            }
            if ($row['result'] !== 'pending') {
                throw new AdmissionException(400, 'Marks are already entered. Set them back to pending first (marks with "clear": true).');
            }
            $this->db()->delete('admission_entrance_marks', ['id' => (int) $row['id']]);
            $to = $app['status'];
            if ($app['status'] === 'exam_scheduled') {
                $other = $this->db()->query('SELECT id FROM admission_entrance_marks WHERE application_id = ? LIMIT 1', [$applicationID])->row_array();
                $interview = $this->db()->query("SELECT id FROM admission_interviews WHERE application_id = ? AND status <> 'cancelled' LIMIT 1", [$applicationID])->row_array();
                $to = $other ? 'exam_scheduled' : ($interview ? 'interview_scheduled' : 'shortlisted');
                if ($to !== $app['status']) {
                    $this->db()->update('admission_applications', ['status' => $to], ['id' => $applicationID]);
                }
            }
            $this->apps->history($branchID, $applicationID, $app['status'], $to, 'exam_unassigned', 'Removed from the entrance exam ' . $exam['name'], 'admin', $actorID, ['exam_id' => (int) $exam['id']]);
            return [];
        });
        return $this->candidates($branchID, (int) $exam['id'], []);
    }

    /** Marks grid: every candidate of the exam with subject marks, total, result, rank. */
    public function candidates(int $branchID, int $examID, array $f): array
    {
        $exam = $this->exam($branchID, $examID);
        $db = $this->db();
        $db->select('m.*, a.application_no, a.student_name, a.father_name, a.mobile, a.dob, a.class_id, c.class AS class_name, a.status AS application_status', false)
            ->from('admission_entrance_marks m')->join('admission_applications a', 'a.id = m.application_id', 'inner')
            ->join('classes c', 'c.id = a.class_id', 'left')->where('m.exam_id', $examID);
        $results = array_values(array_intersect(array_map('trim', explode(',', (string) ($f['result'] ?? ''))), ['pending', 'pass', 'fail', 'absent']));
        if ($results) {
            $db->where_in('m.result', $results);
        }
        if ((int) ($f['class_id'] ?? 0) > 0) {
            $db->where('a.class_id', (int) $f['class_id']);
        }
        $search = trim((string) ($f['search'] ?? ''));
        if ($search !== '') {
            $db->group_start()->like('a.application_no', mb_substr($search, 0, 60))->or_like('a.student_name', mb_substr($search, 0, 60))->group_end();
        }
        $rows = $db->order_by('a.seq', 'ASC')->get()->result_array();

        // Rank by total among those who appeared (ties share a rank).
        $totals = array_filter(array_map(static fn (array $r) => in_array($r['result'], ['pass', 'fail'], true) ? (float) $r['total'] : null, array_column($rows, null, 'application_id')), static fn ($v) => $v !== null);
        arsort($totals);
        $rank = [];
        $pos = 0;
        $prev = null;
        $shown = 0;
        foreach ($totals as $appID => $total) {
            $pos++;
            if ($prev === null || $total !== $prev) {
                $shown = $pos;
                $prev = $total;
            }
            $rank[$appID] = $shown;
        }
        $out = array_map(static fn (array $r) => [
            'application_id' => (int) $r['application_id'],
            'application_no' => $r['application_no'],
            'student_name' => $r['student_name'],
            'father_name' => $r['father_name'],
            'mobile' => $r['mobile'],
            'dob' => $r['dob'],
            'class_id' => (int) $r['class_id'],
            'class_name' => $r['class_name'],
            'application_status' => $r['application_status'],
            'subject_marks' => json_decode((string) $r['subject_marks'], true) ?: new stdClass(),
            'total' => $r['total'] !== null ? (float) $r['total'] : null,
            'percentage' => $r['total'] !== null && (float) $exam['total_marks'] > 0 ? round((float) $r['total'] * 100 / (float) $exam['total_marks'], 2) : null,
            'result' => $r['result'],
            'rank' => $rank[(int) $r['application_id']] ?? null,
            'remark' => $r['remark'],
            'entered_at' => $r['entered_at'],
        ], $rows);
        if (($f['sort'] ?? '') === 'rank') {
            usort($out, static fn (array $a, array $b) => [$a['rank'] === null, $a['rank']] <=> [$b['rank'] === null, $b['rank']]);
        }
        return ['exam' => $this->examView($exam), 'candidates' => $out];
    }

    /**
     * $rows: [{application_id, subject_marks: {"Maths": 42}, absent?: true, clear?: true, remark?}]
     * All rows are checked first; nothing is saved if any row is wrong.
     */
    public function marks(int $branchID, int $actorID, int $examID, $rows): array
    {
        $exam = $this->exam($branchID, $examID);
        if (!is_array($rows) || $rows === [] || count($rows) > 500) {
            throw new AdmissionException(400, 'rows must be a list of 1-500 candidates');
        }
        $subjects = array_column(json_decode((string) $exam['subjects'], true) ?: [], 'max_marks', 'name');
        $this->transaction(function () use ($branchID, $actorID, $exam, $rows, $subjects) {
            $errors = [];
            $saves = [];
            foreach ($rows as $i => $row) {
                $appID = is_array($row) ? (int) ($row['application_id'] ?? 0) : 0;
                $key = $appID > 0 ? (string) $appID : 'row ' . ($i + 1);
                $mark = $appID > 0 ? $this->db()->query('SELECT m.*, a.setting_id, a.status FROM admission_entrance_marks m JOIN admission_applications a ON a.id = m.application_id WHERE m.exam_id = ? AND m.application_id = ? FOR UPDATE', [(int) $exam['id'], $appID])->row_array() : null;
                if (!$mark) {
                    $errors[$key] = 'Not a candidate of this exam';
                    continue;
                }
                $remark = is_scalar($row['remark'] ?? null) ? trim(strip_tags((string) $row['remark'])) : '';
                if (mb_strlen($remark) > 500) {
                    $errors[$key] = 'Remark can be at most 500 characters';
                    continue;
                }
                $base = ['remark' => $remark !== '' ? $remark : null, 'entered_by' => $actorID, 'entered_at' => date('Y-m-d H:i:s')];
                if (!empty($row['clear'])) {
                    $saves[] = [$mark, $base + ['subject_marks' => null, 'total' => null, 'result' => 'pending', 'entered_by' => null, 'entered_at' => null]];
                    continue;
                }
                if (!empty($row['absent'])) {
                    $saves[] = [$mark, $base + ['subject_marks' => null, 'total' => null, 'result' => 'absent']];
                    continue;
                }
                $given = is_array($row['subject_marks'] ?? null) ? $row['subject_marks'] : [];
                $clean = [];
                foreach ($subjects as $name => $max) {
                    $v = $given[$name] ?? null;
                    if ($v === null || $v === '' || !is_numeric($v) || (float) $v < 0 || (float) $v > (float) $max) {
                        $errors[$key] = $name . ': enter marks between 0 and ' . $max;
                        continue 2;
                    }
                    $clean[$name] = round((float) $v, 2);
                }
                if (array_diff_key($given, $subjects)) {
                    $errors[$key] = 'Unknown subject: ' . implode(', ', array_keys(array_diff_key($given, $subjects)));
                    continue;
                }
                $total = round(array_sum($clean), 2);
                $saves[] = [$mark, $base + ['subject_marks' => json_encode($clean, JSON_UNESCAPED_UNICODE), 'total' => $total, 'result' => $total >= (float) $exam['passing_marks'] ? 'pass' : 'fail']];
            }
            if ($errors) {
                throw new AdmissionValidationException('Please correct the highlighted rows (nothing was saved)', $errors);
            }
            foreach ($saves as [$mark, $data]) {
                $this->db()->update('admission_entrance_marks', $data, ['id' => (int) $mark['id']]);
                if ($mark['result'] === 'pending' && $data['result'] !== 'pending') {
                    $this->apps->history($branchID, (int) $mark['application_id'], $mark['status'], $mark['status'], 'exam_result',
                        $data['result'] === 'absent' ? 'Marked absent for the entrance exam ' . $exam['name'] : 'Appeared for the entrance exam ' . $exam['name'],
                        'admin', $actorID, ['exam_id' => (int) $exam['id'], 'result' => $data['result'], 'total' => $data['total']]);
                }
            }
            return [];
        });
        return $this->candidates($branchID, (int) $exam['id'], []);
    }

    public function export(int $branchID, int $examID, string $format): void
    {
        if (!in_array($format, ['xlsx', 'pdf'], true)) {
            throw new AdmissionException(400, 'format must be xlsx or pdf');
        }
        $data = $this->candidates($branchID, $examID, ['sort' => 'rank']);
        $subjects = array_column($data['exam']['subjects'], 'name');
        $headers = array_merge(['Rank', 'Application no', 'Student', 'Class'], array_map(static fn ($s) => $s, $subjects), ['Total', '%', 'Result', 'Remark']);
        $rows = [];
        foreach ($data['candidates'] as $c) {
            $marks = (array) $c['subject_marks'];
            $rows[] = array_merge([$c['rank'] ?? '-', $c['application_no'], $c['student_name'], $c['class_name']],
                array_map(static fn ($s) => $marks[$s] ?? '', $subjects),
                [$c['total'] ?? '', $c['percentage'] ?? '', ucfirst($c['result']), $c['remark']]);
        }
        $e = $data['exam'];
        AdmissionExport::stream($format, 'entrance-exam-' . preg_replace('/[^A-Za-z0-9]+/', '-', $e['name']) . '-' . date('Ymd'), $this->schoolName($branchID),
            $e['name'] . ' (' . date('d-m-Y', strtotime($e['exam_date'])) . ') - total ' . $e['total_marks'] . ', pass ' . $e['passing_marks'], $headers, $rows);
    }

    // ----------------------------------------------------------------

    private function exam(int $branchID, int $examID): array
    {
        (new AdmissionInterviewService())->assertInstalled();
        $row = $examID > 0 ? $this->db()->select('e.*, s.session_id')->from('admission_entrance_exams e')->join('admission_settings s', 's.id = e.setting_id', 'inner')
            ->where('e.id', $examID)->where('e.fk_branchID', $branchID)->limit(1)->get()->row_array() : null;
        if (!$row) {
            throw new AdmissionException(404, 'Exam not found');
        }
        return $row;
    }

    private function subjects($raw): array
    {
        if (!is_array($raw) || $raw === [] || count($raw) > self::MAX_SUBJECTS) {
            throw new AdmissionException(400, 'subjects must be a list of 1-' . self::MAX_SUBJECTS . ' {name, max_marks}');
        }
        $out = [];
        $seen = [];
        foreach ($raw as $i => $s) {
            $name = is_array($s) ? $this->text($s['name'] ?? '', 60, 'Subject name') : '';
            $max = is_array($s) ? ($s['max_marks'] ?? null) : null;
            if ($name === '') {
                throw new AdmissionException(400, 'Subject ' . ($i + 1) . ': name is required');
            }
            if (isset($seen[mb_strtolower($name)])) {
                throw new AdmissionException(400, 'Subject "' . $name . '" is listed twice');
            }
            if (!is_numeric($max) || (float) $max <= 0 || (float) $max > 1000) {
                throw new AdmissionException(400, 'Subject "' . $name . '": max_marks must be between 1 and 1000');
            }
            $seen[mb_strtolower($name)] = true;
            $out[] = ['name' => $name, 'max_marks' => round((float) $max, 2)];
        }
        return $out;
    }

    private function examView(array $e): array
    {
        return [
            'id' => (int) $e['id'],
            'name' => $e['name'],
            'exam_date' => $e['exam_date'],
            'start_time' => $e['start_time'] !== null ? substr((string) $e['start_time'], 0, 5) : null,
            'duration_minutes' => $e['duration_minutes'] !== null ? (int) $e['duration_minutes'] : null,
            'venue' => $e['venue'],
            'class_ids' => json_decode((string) $e['class_ids'], true) ?: [],
            'subjects' => json_decode((string) $e['subjects'], true) ?: [],
            'total_marks' => (float) $e['total_marks'],
            'passing_marks' => (float) $e['passing_marks'],
            'instructions' => $e['instructions'],
            'is_active' => (bool) $e['is_active'],
            'candidates' => isset($e['candidates']) ? (int) $e['candidates'] : null,
            'appeared' => isset($e['appeared']) ? (int) $e['appeared'] : null,
            'passed' => isset($e['passed']) ? (int) $e['passed'] : null,
            'absent' => isset($e['absent']) ? (int) $e['absent'] : null,
        ];
    }

    private function parentMessage(array $exam): string
    {
        $text = 'Entrance exam "' . $exam['name'] . '" on ' . date('d M Y', strtotime((string) $exam['exam_date']));
        if ($exam['start_time']) {
            $text .= ' at ' . date('h:i A', strtotime((string) $exam['start_time']));
        }
        if ($exam['venue']) {
            $text .= '. Venue: ' . $exam['venue'];
        }
        return mb_substr($text, 0, 500);
    }
}
