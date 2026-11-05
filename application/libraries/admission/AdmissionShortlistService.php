<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/AdmissionException.php';
require_once __DIR__ . '/AdmissionApplicationService.php';
require_once __DIR__ . '/AdmissionReviewService.php';
require_once __DIR__ . '/AdmissionSmsSender.php';
require_once __DIR__ . '/AdmissionExport.php';

/**
 * Phase 6: selection rounds per session and the shortlist (single / bulk /
 * class-wise), with criteria, internal remark, date and the assigned
 * admission staff; list + Excel / PDF export.
 *
 * Shortlisting sets the application status to "shortlisted" (history +
 * public message). One application can be shortlisted once per round
 * (round 0 = no round). Removing keeps the row (removed_at); when no
 * active row is left the application goes back to under_review.
 */
final class AdmissionShortlistService
{
    public const ROUND_TYPES = ['screening', 'interview', 'exam', 'final'];
    public const CRITERIA = [
        'age' => 'Age eligibility',
        'academic' => 'Previous academic performance',
        'entrance_exam' => 'Entrance examination',
        'interview' => 'Interview performance',
        'documents' => 'Document verification',
        'other' => 'Other school criteria',
    ];
    private const MAX_BULK = 200;
    private const MAX_EXPORT = 5000;
    private const CLOSED = ['rejected', 'withdrawn'];

    private CI_Controller $ci;
    private AdmissionApplicationService $apps;
    private AdmissionReviewService $review;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->apps = new AdmissionApplicationService();
        $this->review = new AdmissionReviewService();
    }

    public function assertInstalled(): void
    {
        $this->review->assertInstalled();
        $count = (int) $this->db()->query("SELECT COUNT(*) AS c FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('admission_rounds','admission_shortlist')")->row()->c;
        if ($count !== 2) {
            throw new AdmissionException(503, 'Online admission Phase 6 tables are not installed. Run docs/Online Admssion/school-online-admission.sql on this school database.');
        }
    }

    // ----------------------------------------------------------------
    // Rounds
    // ----------------------------------------------------------------

    public function rounds(int $branchID, int $sessionID): array
    {
        $this->assertInstalled();
        $setting = $this->setting($branchID, $sessionID);
        $rows = $this->db()->query(
            'SELECT r.*, (SELECT COUNT(*) FROM admission_shortlist s WHERE s.round_id = r.id AND s.removed_at IS NULL) AS shortlisted
             FROM admission_rounds r WHERE r.fk_branchID = ? AND r.setting_id = ? ORDER BY r.sequence, r.id',
            [$branchID, (int) $setting['id']]
        )->result_array();
        return [
            'session_id' => $sessionID,
            'round_types' => self::ROUND_TYPES,
            'rounds' => array_map([$this, 'roundView'], $rows),
        ];
    }

    /** Create (no id) or update one round. */
    public function saveRound(int $branchID, int $actorID, array $p): array
    {
        $this->assertInstalled();
        $setting = $this->setting($branchID, (int) ($p['session_id'] ?? 0));
        $name = trim(strip_tags((string) ($p['name'] ?? '')));
        if ($name === '' || mb_strlen($name) > 100) {
            throw new AdmissionException(400, 'Round name is required (max 100 characters)');
        }
        $type = strtolower(trim((string) ($p['round_type'] ?? 'screening')));
        if (!in_array($type, self::ROUND_TYPES, true)) {
            throw new AdmissionException(400, 'round_type must be one of: ' . implode(', ', self::ROUND_TYPES));
        }
        $db = $this->db();
        $id = (int) ($p['id'] ?? 0);
        $dup = $db->select('id')->from('admission_rounds')->where('setting_id', (int) $setting['id'])->where('name', $name)->where('id <>', $id)->limit(1)->get()->row_array();
        if ($dup) {
            throw new AdmissionException(400, 'A round with this name already exists for this session');
        }
        $sequence = isset($p['sequence']) && is_numeric($p['sequence']) ? max(1, min(99, (int) $p['sequence'])) : null;
        $row = ['name' => $name, 'round_type' => $type, 'updated_by' => $actorID];
        if (array_key_exists('is_active', $p)) {
            $row['is_active'] = in_array($p['is_active'], [true, 1, '1', 'true', 'yes'], true) ? 1 : 0;
        }
        if ($id > 0) {
            if (!$db->select('id')->from('admission_rounds')->where('id', $id)->where('fk_branchID', $branchID)->where('setting_id', (int) $setting['id'])->limit(1)->get()->row_array()) {
                throw new AdmissionException(404, 'Round not found');
            }
            if ($sequence !== null) {
                $row['sequence'] = $sequence;
            }
            $db->update('admission_rounds', $row, ['id' => $id]);
        } else {
            $next = (int) $db->query('SELECT COALESCE(MAX(sequence), 0) + 1 AS n FROM admission_rounds WHERE setting_id = ?', [(int) $setting['id']])->row()->n;
            $db->insert('admission_rounds', $row + [
                'fk_branchID' => $branchID,
                'setting_id' => (int) $setting['id'],
                'sequence' => $sequence ?? $next,
                'is_active' => $row['is_active'] ?? 1,
                'created_by' => $actorID,
            ]);
        }
        return $this->rounds($branchID, (int) $setting['session_id']);
    }

    public function deleteRound(int $branchID, int $id): array
    {
        $this->assertInstalled();
        $round = $this->db()->select('r.*, s.session_id')->from('admission_rounds r')->join('admission_settings s', 's.id = r.setting_id', 'inner')
            ->where('r.id', $id)->where('r.fk_branchID', $branchID)->limit(1)->get()->row_array();
        if (!$round) {
            throw new AdmissionException(404, 'Round not found');
        }
        $used = (int) $this->db()->query('SELECT COUNT(*) AS c FROM admission_shortlist WHERE round_id = ?', [$id])->row()->c;
        if ($used > 0) {
            throw new AdmissionException(400, 'This round is used by ' . $used . ' shortlist entr' . ($used === 1 ? 'y' : 'ies') . '. Turn it off (is_active: false) instead of deleting it.');
        }
        $this->db()->delete('admission_rounds', ['id' => $id]);
        return $this->rounds($branchID, (int) $round['session_id']);
    }

    // ----------------------------------------------------------------
    // Shortlist
    // ----------------------------------------------------------------

    /**
     * $p: application_ids[] (or application_id), round_id?, criteria[]?, remark?,
     * assigned_staff_id?, public_message?
     */
    public function shortlist(int $branchID, int $actorID, array $p): array
    {
        $this->assertInstalled();
        $ids = $this->ids($p['application_ids'] ?? (isset($p['application_id']) ? [$p['application_id']] : null));
        $roundID = (int) ($p['round_id'] ?? 0);
        $round = $roundID > 0 ? $this->db()->select('*')->from('admission_rounds')->where('id', $roundID)->where('fk_branchID', $branchID)->limit(1)->get()->row_array() : null;
        if ($roundID > 0 && !$round) {
            throw new AdmissionException(404, 'Round not found');
        }
        if ($round && (int) $round['is_active'] !== 1) {
            throw new AdmissionException(400, 'This round is turned off');
        }
        $criteria = $this->criteria($p['criteria'] ?? []);
        $remark = $this->text($p['remark'] ?? '', 500, 'Remark');
        $staffID = $this->staff($branchID, $p['assigned_staff_id'] ?? null);
        $message = $this->text($p['public_message'] ?? '', 500, 'Message to the parent');
        if ($message === '') {
            $message = 'Your application has been shortlisted' . ($round ? ' (' . $round['name'] . ')' : '');
        }
        $bulk = count($ids) > 1 ? bin2hex(random_bytes(6)) : null;

        $results = [];
        foreach ($ids as $id) {
            try {
                $results[] = $this->shortlistOne($branchID, $actorID, $id, $round, $criteria, $remark, $staffID, $message, $bulk);
            } catch (AdmissionException $exception) {
                $results[] = ['id' => $id, 'success' => false, 'message' => $exception->getMessage()];
            }
        }
        $ok = count(array_filter($results, static fn (array $r) => $r['success']));
        return ['shortlisted' => $ok, 'failed' => count($results) - $ok, 'results' => $results];
    }

    private function shortlistOne(int $branchID, int $actorID, int $id, ?array $round, array $criteria, string $remark, ?int $staffID, string $message, ?string $bulk): array
    {
        $db = $this->db();
        $db->trans_begin();
        try {
            $app = $db->query('SELECT * FROM admission_applications WHERE id = ? AND fk_branchID = ? FOR UPDATE', [$id, $branchID])->row_array();
            if (!$app || $app['status'] === 'draft') {
                throw new AdmissionException(404, 'Application not found');
            }
            if ($app['converted_student_id'] !== null) {
                throw new AdmissionException(400, 'Already converted to a student');
            }
            if (!in_array($app['status'], AdmissionReviewService::SHORTLIST_FROM, true)) {
                throw new AdmissionException(400, 'Cannot shortlist an application that is ' . strtolower(AdmissionApplicationService::STATUS_LABELS[$app['status']] ?? $app['status']));
            }
            if ($round !== null && (int) $round['setting_id'] !== (int) $app['setting_id']) {
                throw new AdmissionException(400, 'The round belongs to another session');
            }
            $roundID = $round !== null ? (int) $round['id'] : 0;
            if ($db->query('SELECT id FROM admission_shortlist WHERE application_id = ? AND round_id = ? AND removed_at IS NULL LIMIT 1', [$id, $roundID])->row_array()) {
                throw new AdmissionException(400, 'Already shortlisted' . ($round ? ' in ' . $round['name'] : ''));
            }
            $db->insert('admission_shortlist', [
                'fk_branchID' => $branchID,
                'application_id' => $id,
                'round_id' => $roundID,
                'criteria' => json_encode($criteria),
                'remark' => $remark !== '' ? $remark : null,
                'assigned_staff_id' => $staffID,
                'shortlisted_by' => $actorID,
                'shortlisted_at' => date('Y-m-d H:i:s'),
            ]);
            $entryID = (int) $db->insert_id();
            if ($app['status'] !== 'shortlisted') {
                $db->update('admission_applications', ['status' => 'shortlisted', 'round_id' => $roundID ?: null], ['id' => $id]);
            } elseif ($roundID > 0) {
                $db->update('admission_applications', ['round_id' => $roundID], ['id' => $id]);
            }
            $this->apps->history($branchID, $id, $app['status'], 'shortlisted', 'shortlist', $message, 'admin', $actorID,
                array_filter(['shortlist_id' => $entryID, 'round_id' => $roundID ?: null, 'criteria' => $criteria, 'assigned_staff_id' => $staffID, 'bulk' => $bulk], static fn ($v) => $v !== null && $v !== []));
            if ($db->trans_status() === false) {
                throw new AdmissionException(500, PLEASE_TRY_AGAIN);
            }
            $db->trans_commit();
        } catch (Throwable $throwable) {
            $db->trans_rollback();
            throw $throwable;
        }

        $warnings = [];
        if ($app['document_status'] !== 'verified') {
            $warnings[] = 'Documents are not fully verified';
        }
        if ($app['payment_status'] === 'pending') {
            $warnings[] = 'Application fee is not paid';
        }
        return [
            'id' => $id,
            'application_no' => $app['application_no'],
            'success' => true,
            'message' => 'Shortlisted',
            'warnings' => $warnings,
            'sms' => $this->notify($branchID, $app),
        ];
    }

    /** Remove from one round (round_id given) or from every active round. */
    public function remove(int $branchID, int $actorID, int $id, ?int $roundID, string $reason): array
    {
        $this->assertInstalled();
        $reason = $this->text($reason, 300, 'Reason');
        $db = $this->db();
        $db->trans_begin();
        try {
            $app = $db->query('SELECT * FROM admission_applications WHERE id = ? AND fk_branchID = ? FOR UPDATE', [$id, $branchID])->row_array();
            if (!$app) {
                throw new AdmissionException(404, 'Application not found');
            }
            if ($app['status'] !== 'shortlisted') {
                throw new AdmissionException(400, 'Only applications with status "Shortlisted" can be removed from the shortlist (this one is ' . strtolower(AdmissionApplicationService::STATUS_LABELS[$app['status']] ?? $app['status']) . ')');
            }
            $db->where('application_id', $id)->where('removed_at IS NULL', null, false);
            if ($roundID !== null) {
                $db->where('round_id', $roundID);
            }
            $db->update('admission_shortlist', ['removed_at' => date('Y-m-d H:i:s'), 'removed_by' => $actorID, 'remove_reason' => $reason !== '' ? $reason : null]);
            if ($db->affected_rows() === 0) {
                throw new AdmissionException(400, 'This application is not shortlisted in that round');
            }
            $left = $db->query('SELECT round_id FROM admission_shortlist WHERE application_id = ? AND removed_at IS NULL ORDER BY shortlisted_at DESC, id DESC LIMIT 1', [$id])->row_array();
            if ($left) {
                $db->update('admission_applications', ['round_id' => (int) $left['round_id'] ?: null], ['id' => $id]);
                $this->apps->history($branchID, $id, 'shortlisted', 'shortlisted', 'shortlist_removed', null, 'admin', $actorID, ['round_id' => $roundID, 'reason' => $reason]);
            } else {
                $db->update('admission_applications', ['status' => 'under_review', 'round_id' => null], ['id' => $id]);
                $this->apps->history($branchID, $id, 'shortlisted', 'under_review', 'shortlist_removed', 'Your application is under review', 'admin', $actorID, ['round_id' => $roundID, 'reason' => $reason]);
            }
            if ($db->trans_status() === false) {
                throw new AdmissionException(500, PLEASE_TRY_AGAIN);
            }
            $db->trans_commit();
        } catch (Throwable $throwable) {
            $db->trans_rollback();
            throw $throwable;
        }
        return ['id' => $id, 'status' => $left ? 'shortlisted' : 'under_review', 'active_rounds' => $this->activeEntries($id)];
    }

    /** Change the assigned admission staff of active shortlist rows. */
    public function assign(int $branchID, int $actorID, array $p): array
    {
        $this->assertInstalled();
        $ids = $this->ids($p['application_ids'] ?? (isset($p['application_id']) ? [$p['application_id']] : null));
        if (!array_key_exists('assigned_staff_id', $p)) {
            throw new AdmissionException(400, 'assigned_staff_id is required (null to clear)');
        }
        $staffID = $this->staff($branchID, $p['assigned_staff_id']);
        $db = $this->db();
        $db->where('fk_branchID', $branchID)->where_in('application_id', $ids)->where('removed_at IS NULL', null, false);
        if ((int) ($p['round_id'] ?? 0) > 0) {
            $db->where('round_id', (int) $p['round_id']);
        }
        $db->update('admission_shortlist', ['assigned_staff_id' => $staffID]);
        $updated = $db->affected_rows();
        foreach ($ids as $id) {
            if ($db->select('id')->from('admission_shortlist')->where('application_id', $id)->where('fk_branchID', $branchID)->where('removed_at IS NULL', null, false)->limit(1)->get()->row_array()) {
                $this->apps->history($branchID, $id, 'shortlisted', 'shortlisted', 'staff_assigned', null, 'admin', $actorID, ['assigned_staff_id' => $staffID]);
            }
        }
        return ['updated_rows' => $updated, 'assigned_staff_id' => $staffID];
    }

    public function listShortlist(int $branchID, array $f): array
    {
        $this->assertInstalled();
        $page = max(1, (int) ($f['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($f['per_page'] ?? 20)));
        $total = (int) $this->query($branchID, $f)->count_all_results();
        $rows = $this->select($this->query($branchID, $f))->limit($perPage, ($page - 1) * $perPage)->get()->result_array();
        return [
            'shortlist' => array_map([$this, 'rowView'], $rows),
            'pagination' => ['current_page' => $page, 'per_page' => $perPage, 'total_rows' => $total, 'total_pages' => (int) ceil($total / $perPage)],
            'criteria_options' => self::CRITERIA,
        ];
    }

    /** Streams an .xlsx or .pdf of the filtered shortlist and exits. */
    public function export(int $branchID, array $f, string $format): void
    {
        $this->assertInstalled();
        if (!in_array($format, ['xlsx', 'pdf'], true)) {
            throw new AdmissionException(400, 'format must be xlsx or pdf');
        }
        $rows = array_map([$this, 'rowView'], $this->select($this->query($branchID, $f))->limit(self::MAX_EXPORT)->get()->result_array());
        $headers = ['#', 'Application no', 'Student', 'Class', 'Date of birth', 'Age', 'Father', 'Mobile', 'Prev. marks %', 'Documents', 'Round', 'Criteria', 'Remark', 'Assigned staff', 'Shortlisted on', 'Status'];
        $data = [];
        foreach ($rows as $i => $r) {
            $data[] = [
                $i + 1, $r['application_no'], $r['student_name'], trim($r['class_name'] . ' ' . ($r['section_name'] ?? '')), $r['dob'], $r['age_years'],
                $r['father_name'], $r['mobile'], $r['previous_marks'], str_replace('_', ' ', (string) $r['document_status']), $r['round_name'] ?? '-',
                implode(', ', array_map(static fn ($c) => self::CRITERIA[$c] ?? $c, $r['criteria'])), $r['remark'], $r['assigned_staff_name'],
                $r['shortlisted_at'] !== null ? date('d-m-Y', strtotime($r['shortlisted_at'])) : '', $r['status_label'],
            ];
        }
        $school = $this->schoolName($branchID);
        $title = 'Shortlisted applications' . (isset($f['round_id']) && (int) $f['round_id'] > 0 && $rows ? ' - ' . ($rows[0]['round_name'] ?? '') : '');
        AdmissionExport::stream($format, 'admission-shortlist-' . date('Ymd-His'), $school, $title, $headers, $data);
    }

    /** Active staff for the "Assigned admission staff" picker. */
    public function staffOptions(int $branchID): array
    {
        return array_map(static fn (array $r) => [
            'id' => (int) $r['id'],
            'name' => trim($r['name'] . ' ' . $r['surname']),
            'employee_id' => $r['employee_id'],
            'designation' => $r['designation'],
        ], $this->db()->select('id, employee_id, name, surname, designation')->from('staff')
            ->where('fk_branchID', $branchID)->where('is_active', 1)->where('status', 'Active')
            ->order_by('name', 'asc')->get()->result_array());
    }

    // ----------------------------------------------------------------
    // Helpers
    // ----------------------------------------------------------------

    private function query(int $branchID, array $f)
    {
        $db = $this->db();
        $db->from('admission_shortlist sl')
            ->join('admission_applications a', 'a.id = sl.application_id', 'inner')
            ->join('admission_rounds r', 'r.id = sl.round_id', 'left')
            ->join('academy_years ay', 'ay.id = a.session_id', 'left')
            ->join('classes c', 'c.id = a.class_id', 'left')
            ->join('sections sec', 'sec.id = a.section_id', 'left')
            ->join('staff st', 'st.id = sl.assigned_staff_id', 'left')
            ->where('sl.fk_branchID', $branchID);
        if (!in_array((string) ($f['include_removed'] ?? ''), ['1', 'true', 'yes'], true)) {
            $db->where('sl.removed_at IS NULL', null, false);
        }
        if (!in_array((string) ($f['include_closed'] ?? ''), ['1', 'true', 'yes'], true)) {
            $db->where_not_in('a.status', self::CLOSED);
        }
        foreach (['session_id' => 'a.session_id', 'class_id' => 'a.class_id', 'section_id' => 'a.section_id', 'assigned_staff_id' => 'sl.assigned_staff_id'] as $key => $col) {
            if ((int) ($f[$key] ?? 0) > 0) {
                $db->where($col, (int) $f[$key]);
            }
        }
        if (isset($f['round_id']) && $f['round_id'] !== '' && is_numeric($f['round_id'])) {
            $db->where('sl.round_id', (int) $f['round_id']);
        }
        $status = trim((string) ($f['status'] ?? ''));
        if ($status !== '' && isset(AdmissionApplicationService::STATUS_LABELS[$status])) {
            $db->where('a.status', $status);
        }
        $criterion = trim((string) ($f['criteria'] ?? ''));
        if ($criterion !== '' && isset(self::CRITERIA[$criterion])) {
            $db->where('JSON_CONTAINS(sl.criteria, ' . $db->escape(json_encode($criterion)) . ')', null, false);
        }
        foreach (['from_date' => ['>=', ' 00:00:00'], 'to_date' => ['<=', ' 23:59:59']] as $key => [$op, $time]) {
            $date = (string) ($f[$key] ?? '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $db->where('sl.shortlisted_at ' . $op, $date . $time);
            }
        }
        $search = trim((string) ($f['search'] ?? ''));
        if ($search !== '') {
            $search = mb_substr($search, 0, 60);
            $db->group_start()->like('a.application_no', $search)->or_like('a.student_name', $search)
                ->or_like('a.father_name', $search)->or_like('a.mobile', $search)->group_end();
        }
        return $db;
    }

    private function select($db)
    {
        $sort = ['shortlisted_at' => 'sl.shortlisted_at', 'student_name' => 'a.student_name', 'application_no' => 'a.seq', 'class' => 'c.class', 'previous_marks' => 'previous_marks', 'age' => 'age_years'][(string) $this->ci->input->get('sort')] ?? 'sl.shortlisted_at';
        $order = strtolower((string) $this->ci->input->get('order')) === 'asc' ? 'ASC' : 'DESC';
        return $db->select("sl.id AS shortlist_id, sl.round_id, r.name AS round_name, r.round_type, sl.criteria, sl.remark, sl.assigned_staff_id,
                TRIM(CONCAT(COALESCE(st.name,''), ' ', COALESCE(st.surname,''))) AS assigned_staff_name, sl.shortlisted_at, sl.removed_at, sl.remove_reason,
                a.id, a.application_no, a.student_name, a.dob, a.gender, a.father_name, a.mobile, a.status, a.document_status, a.payment_status,
                a.session_id, ay.name AS session_name, a.class_id, c.class AS class_name, a.section_id, sec.section AS section_name,
                ROUND(TIMESTAMPDIFF(MONTH, a.dob, COALESCE(ay.start_date, CURDATE())) / 12, 1) AS age_years,
                CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(a.form_data, '$.previous_marks')), 'null') AS DECIMAL(6,2)) AS previous_marks", false)
            ->order_by($sort, $order)->order_by('sl.id', $order);
    }

    private function rowView(array $r): array
    {
        return [
            'shortlist_id' => (int) $r['shortlist_id'],
            'id' => (int) $r['id'],
            'application_no' => $r['application_no'],
            'student_name' => $r['student_name'],
            'dob' => $r['dob'],
            'age_years' => $r['age_years'] !== null ? (float) $r['age_years'] : null,
            'gender' => $r['gender'],
            'father_name' => $r['father_name'],
            'mobile' => $r['mobile'],
            'previous_marks' => $r['previous_marks'] !== null ? (float) $r['previous_marks'] : null,
            'session_id' => (int) $r['session_id'],
            'session_name' => $r['session_name'],
            'class_id' => (int) $r['class_id'],
            'class_name' => $r['class_name'],
            'section_name' => (int) $r['section_id'] > 0 ? $r['section_name'] : null,
            'status' => $r['status'],
            'status_label' => AdmissionApplicationService::STATUS_LABELS[$r['status']] ?? $r['status'],
            'document_status' => $r['document_status'],
            'payment_status' => $r['payment_status'],
            'round_id' => (int) $r['round_id'] ?: null,
            'round_name' => $r['round_name'],
            'round_type' => $r['round_type'],
            'criteria' => json_decode((string) $r['criteria'], true) ?: [],
            'remark' => $r['remark'],
            'assigned_staff_id' => $r['assigned_staff_id'] !== null ? (int) $r['assigned_staff_id'] : null,
            'assigned_staff_name' => $r['assigned_staff_id'] !== null ? $r['assigned_staff_name'] : null,
            'shortlisted_at' => $r['shortlisted_at'],
            'removed_at' => $r['removed_at'],
            'remove_reason' => $r['remove_reason'],
        ];
    }

    private function roundView(array $r): array
    {
        return [
            'id' => (int) $r['id'],
            'name' => $r['name'],
            'round_type' => $r['round_type'],
            'sequence' => (int) $r['sequence'],
            'is_active' => (bool) $r['is_active'],
            'shortlisted' => (int) $r['shortlisted'],
        ];
    }

    private function activeEntries(int $id): array
    {
        return array_map(static fn (array $r) => ['round_id' => (int) $r['round_id'] ?: null, 'round_name' => $r['name']],
            $this->db()->select('sl.round_id, r.name')->from('admission_shortlist sl')->join('admission_rounds r', 'r.id = sl.round_id', 'left')
                ->where('sl.application_id', $id)->where('sl.removed_at IS NULL', null, false)->get()->result_array());
    }

    private function setting(int $branchID, int $sessionID): array
    {
        $row = $sessionID > 0 ? $this->db()->select('id, session_id')->from('admission_settings')->where('fk_branchID', $branchID)->where('session_id', $sessionID)->limit(1)->get()->row_array() : null;
        if (!$row) {
            throw new AdmissionException(400, 'Online admission is not set up for this session');
        }
        return $row;
    }

    private function ids($raw): array
    {
        $ids = is_array($raw) ? array_values(array_unique(array_filter(array_map('intval', $raw), static fn (int $v) => $v > 0))) : [];
        if ($ids === []) {
            throw new AdmissionException(400, 'Select at least one application');
        }
        if (count($ids) > self::MAX_BULK) {
            throw new AdmissionException(400, 'At most ' . self::MAX_BULK . ' applications at once');
        }
        return $ids;
    }

    private function criteria($raw): array
    {
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $c) {
            $c = is_scalar($c) ? strtolower(trim((string) $c)) : '';
            if (!isset(self::CRITERIA[$c])) {
                throw new AdmissionException(400, 'Unknown criterion "' . $c . '". Use: ' . implode(', ', array_keys(self::CRITERIA)));
            }
            $out[$c] = true;
        }
        return array_keys($out);
    }

    private function staff(int $branchID, $raw): ?int
    {
        if ($raw === null || $raw === '' || (int) $raw === 0) {
            return null;
        }
        $row = $this->db()->select('id')->from('staff')->where('id', (int) $raw)->where('fk_branchID', $branchID)->where('is_active', 1)->limit(1)->get()->row_array();
        if (!$row) {
            throw new AdmissionException(400, 'Assigned staff not found (use an active staff of this school)');
        }
        return (int) $row['id'];
    }

    private function text($value, int $max, string $label): string
    {
        $text = is_scalar($value) ? trim(strip_tags((string) $value)) : '';
        if (mb_strlen($text) > $max) {
            throw new AdmissionException(400, $label . ' can be at most ' . $max . ' characters');
        }
        return $text;
    }

    private function notify(int $branchID, array $app): array
    {
        $setting = $this->db()->select('notify_sms')->from('admission_settings')->where('id', (int) $app['setting_id'])->limit(1)->get()->row_array();
        if ((int) ($setting['notify_sms'] ?? 0) !== 1) {
            return ['sent' => false, 'reason' => 'notify_sms_off'];
        }
        $result = (new AdmissionSmsSender())->send((string) $app['mobile'], 'Admission Status Update', [
            'application_no' => $app['application_no'],
            'student_name' => $app['student_name'],
            'status_label' => AdmissionApplicationService::STATUS_LABELS['shortlisted'],
            'school_name' => $this->schoolName($branchID),
        ]);
        return ['sent' => $result['sent'], 'reason' => $result['reason']];
    }

    private function schoolName(int $branchID): string
    {
        $row = $this->db()->select('name')->from('settings')->where('fk_branchId', $branchID)->limit(1)->get()->row_array();
        if (!empty($row['name'])) {
            return (string) $row['name'];
        }
        $branch = $this->db()->select('branch_name')->from('branch')->where('branch_id', $branchID)->limit(1)->get()->row_array();
        return (string) ($branch['branch_name'] ?? '');
    }

    /** @return CI_DB_query_builder */
    private function db()
    {
        return $this->ci->db;
    }
}
