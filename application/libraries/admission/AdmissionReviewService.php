<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/AdmissionException.php';
require_once __DIR__ . '/AdmissionFormSchema.php';
require_once __DIR__ . '/AdmissionApplicationService.php';
require_once __DIR__ . '/AdmissionDocumentStorage.php';
require_once __DIR__ . '/AdmissionOtpService.php';
require_once __DIR__ . '/AdmissionPortalService.php';
require_once __DIR__ . '/AdmissionSmsSender.php';

/**
 * The school's side of online applications (ERP login): dashboard, list,
 * detail, status actions, correction / info requests (D2), internal
 * remarks, admin data edits and the enquiry "Send admission link" (D9).
 *
 * Every status change goes through transition(): it checks the move is
 * allowed, locks the row and writes admission_status_history. Internal
 * remarks and history details are only ever returned here (never public).
 * The controller decides who may call what (D8: changes = admin only).
 */
final class AdmissionReviewService
{
    /**
     * action => target status, allowed current statuses, default public
     * message (null = the admin must write one), usable in bulk.
     */
    public const ACTIONS = [
        'under_review' => ['to' => 'under_review', 'from' => ['submitted', 'on_hold', 'correction_requested', 'info_requested'], 'message' => 'Your application is under review', 'label' => 'Mark under review', 'bulk' => true],
        'hold' => ['to' => 'on_hold', 'from' => ['submitted', 'under_review'], 'message' => 'Your application has been put on hold', 'label' => 'Put on hold', 'bulk' => true],
        'correction' => ['to' => 'correction_requested', 'from' => ['submitted', 'under_review', 'on_hold'], 'message' => null, 'label' => 'Ask for correction', 'bulk' => false],
        'info' => ['to' => 'info_requested', 'from' => ['submitted', 'under_review', 'on_hold'], 'message' => null, 'label' => 'Ask for more information', 'bulk' => false],
        'reject' => ['to' => 'rejected', 'from' => self::ACTIVE, 'message' => 'We are sorry, your application has not been selected', 'label' => 'Reject', 'bulk' => true],
        'reopen' => ['to' => 'under_review', 'from' => ['rejected'], 'message' => 'Your application has been reopened for review', 'label' => 'Reopen', 'bulk' => false],
        'withdraw' => ['to' => 'withdrawn', 'from' => self::ACTIVE, 'message' => 'Your application has been withdrawn', 'label' => 'Withdraw (parent request)', 'bulk' => false],
    ];
    /** Statuses from which an application can be shortlisted (Phase 6; "shortlisted" = into a further round). */
    public const SHORTLIST_FROM = ['submitted', 'under_review', 'on_hold', 'shortlisted'];
    /** Submitted and not finished yet. */
    private const ACTIVE = ['submitted', 'under_review', 'correction_requested', 'info_requested', 'on_hold', 'shortlisted', 'interview_scheduled', 'exam_scheduled', 'selected', 'waiting_list', 'admission_fee_pending'];
    private const SORTS = ['submitted_at' => 'a.submitted_at', 'application_no' => 'a.seq', 'student_name' => 'a.student_name', 'status' => 'a.status', 'updated_at' => 'a.updated_at', 'created_at' => 'a.created_at', 'merit_rank' => 'a.merit_rank', 'wait_rank' => 'a.wait_rank', 'decision_at' => 'a.decision_at'];
    private const MAX_BULK = 200;
    private const MARKS_SQL = "CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(a.form_data, '$.previous_marks')), 'null') AS DECIMAL(6,2))";
    private const NOT_FOUND = 'Application not found';

    private CI_Controller $ci;
    private array $config;
    private AdmissionApplicationService $apps;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->config->load('admission', true);
        $this->config = (array) $this->ci->config->item('admission', 'admission');
        $this->apps = new AdmissionApplicationService();
    }

    public function assertInstalled(): void
    {
        $this->apps->assertInstalled();
        $count = (int) $this->db()->query(
            "SELECT COUNT(*) AS c FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('admission_change_requests','admission_internal_remarks','admission_enquiry_invites')"
        )->row()->c;
        if ($count !== 3) {
            throw new AdmissionException(503, 'Online admission Phase 5 tables are not installed. Run docs/Online Admssion/school-online-admission.sql on this school database.');
        }
    }

    // ----------------------------------------------------------------
    // Dashboard + list
    // ----------------------------------------------------------------

    public function dashboard(int $branchID, int $sessionID): array
    {
        $this->assertInstalled();
        $db = $this->db();
        $where = 'fk_branchID = ?' . ($sessionID > 0 ? ' AND session_id = ?' : '');
        $bind = $sessionID > 0 ? [$branchID, $sessionID] : [$branchID];

        $byStatus = array_fill_keys(array_keys(AdmissionApplicationService::STATUS_LABELS), 0);
        foreach ($db->query("SELECT status, COUNT(*) AS c FROM admission_applications WHERE $where GROUP BY status", $bind)->result_array() as $r) {
            $byStatus[$r['status']] = (int) $r['c'];
        }
        $group = function (string $column) use ($db, $where, $bind): array {
            $out = [];
            foreach ($db->query("SELECT $column AS k, COUNT(*) AS c FROM admission_applications WHERE $where AND status <> 'draft' GROUP BY $column", $bind)->result_array() as $r) {
                $out[(string) ($r['k'] ?? 'unknown')] = (int) $r['c'];
            }
            return $out;
        };

        $daily = [];
        for ($i = 6; $i >= 0; $i--) {
            $daily[date('Y-m-d', strtotime("-$i day"))] = 0;
        }
        foreach ($db->query("SELECT DATE(submitted_at) AS d, COUNT(*) AS c FROM admission_applications WHERE $where AND submitted_at >= ? GROUP BY DATE(submitted_at)", array_merge($bind, [date('Y-m-d', strtotime('-6 day'))]))->result_array() as $r) {
            $daily[$r['d']] = (int) $r['c'];
        }

        $classes = $db->query(
            "SELECT a.class_id, c.class AS class_name, COUNT(*) AS applications,
                    SUM(a.status IN ('selected','admission_fee_pending','confirmed')) AS selected,
                    SUM(a.status = 'confirmed') AS confirmed
             FROM admission_applications a LEFT JOIN classes c ON c.id = a.class_id
             WHERE a.fk_branchID = ?" . ($sessionID > 0 ? ' AND a.session_id = ?' : '') . " AND a.status NOT IN ('draft','withdrawn')
             GROUP BY a.class_id, c.class ORDER BY c.class",
            $bind
        )->result_array();
        $seats = [];
        if ($sessionID > 0) {
            foreach ($db->query('SELECT sc.class_id, SUM(sc.seats) AS seats FROM admission_setting_classes sc JOIN admission_settings s ON s.id = sc.setting_id WHERE s.fk_branchID = ? AND s.session_id = ? GROUP BY sc.class_id', [$branchID, $sessionID])->result_array() as $r) {
                $seats[(int) $r['class_id']] = $r['seats'] !== null ? (int) $r['seats'] : null;
            }
        }

        $total = array_sum($byStatus) - $byStatus['draft'];
        return [
            'session_id' => $sessionID ?: null,
            'total_applications' => $total,
            'drafts' => $byStatus['draft'],
            'submitted_today' => $daily[date('Y-m-d')],
            'pending_review' => $byStatus['submitted'] + $byStatus['under_review'],
            'waiting_for_parent' => $byStatus['correction_requested'] + $byStatus['info_requested'],
            'by_status' => array_map(static fn (string $s, int $c) => ['status' => $s, 'label' => AdmissionApplicationService::STATUS_LABELS[$s], 'count' => $c], array_keys($byStatus), $byStatus),
            'by_payment_status' => $group('payment_status'),
            'by_document_status' => $group('document_status'),
            'by_source' => $group('source'),
            'last_7_days' => array_map(static fn (string $d, int $c) => ['date' => $d, 'count' => $c], array_keys($daily), $daily),
            'by_class' => array_map(static fn (array $r) => [
                'class_id' => (int) $r['class_id'],
                'class_name' => $r['class_name'],
                'seats' => $seats[(int) $r['class_id']] ?? null,
                'applications' => (int) $r['applications'],
                'selected' => (int) $r['selected'],
                'confirmed' => (int) $r['confirmed'],
            ], $classes),
        ];
    }

    public function listApplications(int $branchID, array $f): array
    {
        $this->assertInstalled();
        $page = max(1, (int) ($f['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($f['per_page'] ?? 20)));
        $sort = self::SORTS[(string) ($f['sort'] ?? '')] ?? 'a.submitted_at';
        $order = strtolower((string) ($f['order'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';

        $filter = function () use ($branchID, $f) {
            $db = $this->db();
            $db->from('admission_applications a')->where('a.fk_branchID', $branchID);
            foreach (['session_id', 'class_id', 'section_id'] as $key) {
                if ((int) ($f[$key] ?? 0) > 0) {
                    $db->where('a.' . $key, (int) $f[$key]);
                }
            }
            $statuses = array_values(array_intersect(array_map('trim', explode(',', (string) ($f['status'] ?? ''))), array_keys(AdmissionApplicationService::STATUS_LABELS)));
            if ($statuses) {
                $db->where_in('a.status', $statuses);
            } elseif (!in_array((string) ($f['include_drafts'] ?? ''), ['1', 'true', 'yes'], true)) {
                $db->where('a.status <>', 'draft');
            }
            foreach (['payment_status', 'document_status', 'source'] as $key) {
                $value = trim((string) ($f[$key] ?? ''));
                if ($value !== '' && preg_match('/^[a-z_]{2,30}$/', $value)) {
                    $db->where('a.' . $key, $value);
                }
            }
            foreach (['from_date' => ['>=', ' 00:00:00'], 'to_date' => ['<=', ' 23:59:59']] as $key => [$op, $time]) {
                $date = (string) ($f[$key] ?? '');
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                    $db->where('a.submitted_at ' . $op, $date . $time);
                }
            }
            if (in_array((string) ($f['from_enquiry'] ?? ''), ['1', 'true', 'yes'], true)) {
                $db->where('a.enquiry_id IS NOT NULL', null, false);
            }
            // Shortlisting helpers: age on the session start date, previous class marks (%).
            $db->join('academy_years ay', 'ay.id = a.session_id', 'left');
            foreach (['min_age' => '>=', 'max_age' => '<='] as $key => $op) {
                if (isset($f[$key]) && is_numeric($f[$key])) {
                    $db->where('TIMESTAMPDIFF(MONTH, a.dob, COALESCE(ay.start_date, CURDATE())) ' . $op . ' ' . (int) round((float) $f[$key] * 12), null, false);
                }
            }
            foreach (['min_marks' => '>=', 'max_marks' => '<='] as $key => $op) {
                if (isset($f[$key]) && is_numeric($f[$key])) {
                    $db->where(self::MARKS_SQL . ' ' . $op . ' ' . round((float) $f[$key], 2), null, false);
                }
            }
            $search = trim((string) ($f['search'] ?? ''));
            if ($search !== '') {
                $search = mb_substr($search, 0, 60);
                $db->group_start()
                    ->like('a.application_no', $search)
                    ->or_like('a.student_name', $search)
                    ->or_like('a.father_name', $search)
                    ->or_like('a.mobile', $search)
                    ->or_like('a.guardian_phone', $search)
                    ->or_like('a.email', $search)
                    ->group_end();
            }
            return $db;
        };

        $total = (int) $filter()->count_all_results();
        $rows = $filter()
            ->select('a.id, a.application_no, a.status, a.payment_status, a.document_status, a.application_fee, a.student_name, a.dob, a.gender,
                a.father_name, a.mobile, a.guardian_phone, a.email, a.source, a.enquiry_id, a.session_id, ay.name AS session_name,
                a.class_id, c.class AS class_name, a.section_id, sec.section AS section_name, a.submitted_at, a.updated_at, a.merit_rank, a.wait_rank,' . ($this->hasColumn('decision_at') ? ' a.decision_at, a.decision_remark,' : '') . '
                (SELECT COUNT(*) FROM admission_documents d WHERE d.application_id = a.id) AS documents,
                (SELECT COUNT(*) FROM admission_documents d WHERE d.application_id = a.id AND d.status = \'verified\') AS documents_verified,
                ROUND(TIMESTAMPDIFF(MONTH, a.dob, COALESCE(ay.start_date, CURDATE())) / 12, 1) AS age_years,
                ' . self::MARKS_SQL . ' AS previous_marks', false)
            ->join('classes c', 'c.id = a.class_id', 'left')
            ->join('sections sec', 'sec.id = a.section_id', 'left')
            ->order_by(in_array($sort, ['a.merit_rank', 'a.wait_rank'], true) ? $sort . ' IS NULL' : 'a.id IS NULL', '', false)->order_by($sort, $order)->order_by('a.id', $order)
            ->limit($perPage, ($page - 1) * $perPage)->get()->result_array();

        return [
            'applications' => array_map(static fn (array $r) => [
                'id' => (int) $r['id'],
                'application_no' => $r['application_no'],
                'student_name' => $r['student_name'],
                'dob' => $r['dob'],
                'gender' => $r['gender'],
                'father_name' => $r['father_name'],
                'mobile' => $r['mobile'],
                'guardian_phone' => $r['guardian_phone'],
                'email' => $r['email'],
                'session_id' => (int) $r['session_id'],
                'session_name' => $r['session_name'],
                'class_id' => (int) $r['class_id'],
                'class_name' => $r['class_name'],
                'section_id' => (int) $r['section_id'] ?: null,
                'section_name' => (int) $r['section_id'] > 0 ? $r['section_name'] : null,
                'status' => $r['status'],
                'status_label' => AdmissionApplicationService::STATUS_LABELS[$r['status']] ?? $r['status'],
                'payment_status' => $r['payment_status'],
                'application_fee' => (float) $r['application_fee'],
                'document_status' => $r['document_status'],
                'documents' => (int) $r['documents'],
                'documents_verified' => (int) $r['documents_verified'],
                'age_years' => $r['age_years'] !== null ? (float) $r['age_years'] : null,
                'previous_marks' => $r['previous_marks'] !== null ? (float) $r['previous_marks'] : null,
                'source' => $r['source'],
                'from_enquiry' => $r['enquiry_id'] !== null,
                'submitted_at' => $r['submitted_at'],
                'updated_at' => $r['updated_at'],
                'merit_rank' => $r['merit_rank'] !== null ? (int) $r['merit_rank'] : null,
                'wait_rank' => $r['wait_rank'] !== null ? (int) $r['wait_rank'] : null,
                'decision_at' => $r['decision_at'] ?? null,
                'decision_remark' => $r['decision_remark'] ?? null,
            ], $rows),
            'pagination' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total_rows' => $total,
                'total_pages' => (int) ceil($total / $perPage),
            ],
        ];
    }

    // ----------------------------------------------------------------
    // Detail
    // ----------------------------------------------------------------

    public function detail(int $branchID, int $id): array
    {
        $this->assertInstalled();
        $app = $this->find($branchID, $id);
        $base = $this->apps->detail($branchID, (string) $app['mobile'], $id);
        // The parent's views of interviews / exams are replaced by the internal ones below.
        unset($base['terms_html'], $base['editable'], $base['edit_scope'], $base['request'], $base['interviews'], $base['exams'], $base['waiting_list_position']);

        $storedDocs = [];
        foreach ($this->db()->select('id, status, review_remark, reviewed_at, sha256')->from('admission_documents')->where('application_id', $id)->get()->result_array() as $d) {
            $storedDocs[(int) $d['id']] = $d;
        }
        foreach ($base['documents'] as &$doc) {
            $doc['reviewed_at'] = $storedDocs[$doc['id']]['reviewed_at'] ?? null;
            $doc['download_url'] = 'api/admission/AdmissionApplication/document?id=' . $id . '&document_id=' . $doc['id'];
        }
        unset($doc);

        $enquiry = null;
        if ($app['enquiry_id'] !== null) {
            $enquiry = $this->db()->select('id, name, contact, email, date, source, status')->from('enquiry')
                ->where('id', (int) $app['enquiry_id'])->where('fk_branchID', $branchID)->limit(1)->get()->row_array() ?: null;
        }

        return $base + [
            'father_name' => $app['father_name'],
            'guardian_phone' => $app['guardian_phone'],
            'email' => $app['email'],
            'source' => $app['source'],
            'updated_at' => $app['updated_at'],
            'converted_student_id' => $app['converted_student_id'] !== null ? (int) $app['converted_student_id'] : null,
            'enquiry' => $enquiry,
            'open_request' => $this->requestView($this->apps->openRequest($id)),
            'requests' => $this->requests($id),
            'internal_remarks' => $this->remarks($branchID, $id),
            'history' => $this->history($branchID, $id),
            'allowed_actions' => $this->allowedActions($app),
            'editable_by_admin' => $this->adminEditable($app),
            'merit_rank' => $app['merit_rank'] !== null ? (int) $app['merit_rank'] : null,
            'wait_rank' => $app['wait_rank'] !== null ? (int) $app['wait_rank'] : null,
            'decision_at' => $app['decision_at'] ?? null,
            'decision_remark' => $app['decision_remark'] ?? null,
            'interviews' => $this->interviewsFor($id),
            'exams' => $this->examsFor($id),
        ];
    }

    public function history(int $branchID, int $id): array
    {
        $this->find($branchID, $id);
        $rows = $this->db()->select('id, from_status, to_status, action, public_message, details, actor_type, actor_id, created_at')
            ->from('admission_status_history')->where('application_id', $id)->order_by('id', 'asc')->get()->result_array();
        return array_map(static fn (array $r) => [
            'id' => (int) $r['id'],
            'action' => $r['action'],
            'from_status' => $r['from_status'],
            'to_status' => $r['to_status'],
            'to_status_label' => AdmissionApplicationService::STATUS_LABELS[$r['to_status']] ?? $r['to_status'],
            'public_message' => $r['public_message'],
            'details' => $r['details'] !== null ? json_decode((string) $r['details'], true) : null,
            'actor_type' => $r['actor_type'],
            'actor' => match ($r['actor_type']) {
                'applicant' => 'Parent / applicant',
                'admin' => 'Admin',
                default => ucfirst((string) $r['actor_type']),
            },
            'at' => $r['created_at'],
        ], $rows);
    }

    public function remarks(int $branchID, int $id): array
    {
        $this->find($branchID, $id);
        $rows = $this->db()->select('id, remark, actor_type, actor_id, created_at')->from('admission_internal_remarks')
            ->where('application_id', $id)->order_by('id', 'desc')->get()->result_array();
        return array_map(static fn (array $r) => [
            'id' => (int) $r['id'],
            'remark' => $r['remark'],
            'by' => $r['actor_type'] === 'admin' ? 'Admin' : ucfirst((string) $r['actor_type']),
            'at' => $r['created_at'],
        ], $rows);
    }

    public function addRemark(int $branchID, int $actorID, int $id, string $remark): array
    {
        $this->assertInstalled();
        $this->find($branchID, $id);
        $remark = $this->cleanText($remark, 1000, 'Remark');
        if ($remark === '') {
            throw new AdmissionException(400, 'Please write the remark');
        }
        $this->insertRemark($branchID, $id, $remark, $actorID);
        return $this->remarks($branchID, $id);
    }

    // ----------------------------------------------------------------
    // Status actions
    // ----------------------------------------------------------------

    /**
     * $params: public_message?, internal_remark?, fields? (correction/info),
     * documents? (["photo"] or [{"key":"photo","remark":"Blurred"}]).
     */
    public function changeStatus(int $branchID, int $actorID, int $id, string $action, array $params): array
    {
        $this->assertInstalled();
        $result = $this->transition($branchID, $actorID, $id, $action, $params, null);
        return $this->detail($branchID, $id) + ['sms' => $this->notify($branchID, $result)];
    }

    /** under_review / hold / reject for many applications. Each one succeeds or fails on its own. */
    public function bulkStatus(int $branchID, int $actorID, $ids, string $action, array $params): array
    {
        $this->assertInstalled();
        if (!isset(self::ACTIONS[$action]) || !self::ACTIONS[$action]['bulk']) {
            throw new AdmissionException(400, 'Bulk action must be one of: ' . implode(', ', array_keys(array_filter(self::ACTIONS, static fn (array $a) => $a['bulk']))));
        }
        $ids = is_array($ids) ? array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $v) => $v > 0))) : [];
        if ($ids === []) {
            throw new AdmissionException(400, 'Select at least one application');
        }
        if (count($ids) > self::MAX_BULK) {
            throw new AdmissionException(400, 'At most ' . self::MAX_BULK . ' applications can be changed at once');
        }
        unset($params['fields'], $params['documents']);
        $bulkRef = bin2hex(random_bytes(6));
        $results = [];
        foreach ($ids as $id) {
            try {
                $done = $this->transition($branchID, $actorID, $id, $action, $params, $bulkRef);
                $results[] = ['id' => $id, 'application_no' => $done['application_no'], 'success' => true, 'status' => $done['to'], 'message' => 'Updated', 'sms' => $this->notify($branchID, $done)];
            } catch (AdmissionException $exception) {
                $results[] = ['id' => $id, 'success' => false, 'message' => $exception->getMessage()];
            }
        }
        $ok = count(array_filter($results, static fn (array $r) => $r['success']));
        return ['updated' => $ok, 'failed' => count($results) - $ok, 'results' => $results];
    }

    /** @return array{id:int, application_no:?string, from:string, to:string, mobile:string, student_name:?string} */
    private function transition(int $branchID, int $actorID, int $id, string $action, array $params, ?string $bulkRef): array
    {
        $rule = self::ACTIONS[$action] ?? null;
        if ($rule === null) {
            throw new AdmissionException(400, 'Unknown action. Use one of: ' . implode(', ', array_keys(self::ACTIONS)));
        }
        $message = $this->cleanText($params['public_message'] ?? '', 500, 'Message to the parent');
        $remark = $this->cleanText($params['internal_remark'] ?? '', 1000, 'Internal remark');
        $isRequest = in_array($action, ['correction', 'info'], true);
        if ($isRequest && $message === '') {
            throw new AdmissionException(400, 'Please write the message the parent will see (what must be corrected / what information is needed)');
        }
        $message = $message !== '' ? $message : (string) $rule['message'];

        $db = $this->db();
        $db->trans_begin();
        try {
            $app = $db->query('SELECT * FROM admission_applications WHERE id = ? AND fk_branchID = ? FOR UPDATE', [$id, $branchID])->row_array();
            if (!$app) {
                throw new AdmissionException(404, self::NOT_FOUND);
            }
            $this->assertManageable($app);
            if (!in_array($app['status'], $rule['from'], true)) {
                throw new AdmissionException(400, 'Cannot "' . $rule['label'] . '" an application that is ' . strtolower(AdmissionApplicationService::STATUS_LABELS[$app['status']] ?? $app['status']));
            }

            $details = $bulkRef !== null ? ['bulk' => $bulkRef] : [];
            $update = ['status' => $rule['to']];
            // Leaving (or replacing) an open request closes it.
            $db->query("UPDATE admission_change_requests SET status = 'cancelled', resolved_at = NOW() WHERE application_id = ? AND status = 'open'", [$id]);
            if (!$isRequest) {
                $update['document_status'] = $this->apps->documentStatusFor($branchID, $app);
            }

            if ($isRequest) {
                [$fields, $documents] = $this->unlockList($branchID, $app, $action, $params);
                $db->insert('admission_change_requests', [
                    'fk_branchID' => $branchID,
                    'application_id' => $id,
                    'type' => $action,
                    'fields' => json_encode(array_keys($fields)),
                    'documents' => json_encode(array_keys($documents)),
                    'message' => $message,
                    'requested_by' => $actorID,
                ]);
                $details += ['request_id' => (int) $db->insert_id(), 'fields' => array_keys($fields), 'documents' => array_keys($documents)];
                foreach ($documents as $key => $docRemark) {
                    $db->where('application_id', $id)->where('field_key', $key)->update('admission_documents', [
                        'status' => 'rejected',
                        'review_remark' => $docRemark !== '' ? $docRemark : 'Please upload this document again',
                        'reviewed_by' => $actorID,
                        'reviewed_at' => date('Y-m-d H:i:s'),
                    ]);
                }
                if ($documents !== []) {
                    $update['document_status'] = 'correction_requested';
                }
            }

            if ($rule['to'] === 'rejected' && $this->hasColumn('decision_at')) {
                // Phase 7: selection date / remark also for "not selected".
                $update += ['decision_at' => date('Y-m-d H:i:s'), 'decision_remark' => $remark !== '' ? mb_substr($remark, 0, 500) : null];
            }
            $db->update('admission_applications', $update, ['id' => $id]);
            if ($app['status'] === 'waiting_list') {
                $this->apps->renumberWaitingList((int) $app['setting_id'], (int) $app['class_id']);
            }
            $this->apps->history($branchID, $id, $app['status'], $rule['to'], $action, $message, 'admin', $actorID, $details ?: null);
            if ($remark !== '') {
                $this->insertRemark($branchID, $id, $remark, $actorID);
            }
            if ($db->trans_status() === false) {
                throw new AdmissionException(500, PLEASE_TRY_AGAIN);
            }
            $db->trans_commit();
        } catch (Throwable $throwable) {
            $db->trans_rollback();
            throw $throwable;
        }
        return [
            'id' => $id,
            'application_no' => $app['application_no'],
            'from' => $app['status'],
            'to' => $rule['to'],
            'mobile' => (string) $app['mobile'],
            'student_name' => $app['student_name'],
            'setting_id' => (int) $app['setting_id'],
        ];
    }

    /**
     * Validated field / document keys a request unlocks.
     * @return array{0: array<string,true>, 1: array<string,string>} fields, documents (key => remark)
     */
    private function unlockList(int $branchID, array $app, string $action, array $params): array
    {
        $setting = $this->db()->select('allow_correction_edit')->from('admission_settings')->where('id', (int) $app['setting_id'])->limit(1)->get()->row_array();
        $schema = $this->apps->schemaFor($branchID, $app);
        $classID = (int) $app['class_id'];
        $fileKeys = array_column(AdmissionFormSchema::fileFields($schema, $classID), 'label', 'key');
        $fieldKeys = array_diff_key($this->apps->fieldKeys($schema, $classID), $fileKeys);

        $fields = [];
        $rawFields = $params['fields'] ?? [];
        foreach (is_array($rawFields) ? $rawFields : [] as $key) {
            $key = is_scalar($key) ? (string) $key : '';
            if (!isset($fieldKeys[$key])) {
                throw new AdmissionException(400, 'Unknown form field "' . $key . '". Use the field keys of this application\'s form.');
            }
            $fields[$key] = true;
        }
        $documents = [];
        $rawDocuments = $params['documents'] ?? [];
        foreach (is_array($rawDocuments) ? $rawDocuments : [] as $doc) {
            $key = is_array($doc) ? (string) ($doc['key'] ?? '') : (is_scalar($doc) ? (string) $doc : '');
            if (!isset($fileKeys[$key])) {
                throw new AdmissionException(400, 'Unknown document "' . $key . '". Use the document keys of this application\'s form.');
            }
            $documents[$key] = is_array($doc) ? $this->cleanText($doc['remark'] ?? '', 500, 'Document remark') : '';
        }

        if (($fields !== [] || $documents !== []) && (int) ($setting['allow_correction_edit'] ?? 1) !== 1) {
            throw new AdmissionException(400, 'Parents cannot edit applications after submitting: "allow_correction_edit" is off in Admission Settings. Turn it on, or send an information request without fields/documents (the parent replies with a message).');
        }
        if ($action === 'correction' && $fields === [] && $documents === []) {
            throw new AdmissionException(400, 'Choose at least one field or document the parent must correct');
        }
        return [$fields, $documents];
    }

    /** Status SMS (template "Admission Status Update"), only if the session's notify_sms is on. */
    private function notify(int $branchID, array $done): array
    {
        $setting = $this->db()->select('notify_sms')->from('admission_settings')->where('id', (int) $done['setting_id'])->limit(1)->get()->row_array();
        if ((int) ($setting['notify_sms'] ?? 0) !== 1) {
            return ['sent' => false, 'reason' => 'notify_sms_off'];
        }
        $result = (new AdmissionSmsSender())->send($done['mobile'], 'Admission Status Update', [
            'application_no' => $done['application_no'],
            'student_name' => $done['student_name'],
            'status_label' => AdmissionApplicationService::STATUS_LABELS[$done['to']] ?? $done['to'],
            'school_name' => $this->schoolName($branchID),
        ]);
        return ['sent' => $result['sent'], 'reason' => $result['reason']];
    }

    // ----------------------------------------------------------------
    // Admin edit of application data
    // ----------------------------------------------------------------

    public function update(int $branchID, int $actorID, int $id, $values, string $reason): array
    {
        $this->assertInstalled();
        if (!is_array($values) || $values === []) {
            throw new AdmissionException(400, 'values must be an object of field_key: value');
        }
        $reason = $this->cleanText($reason, 500, 'Reason');
        if (mb_strlen($reason) < 3) {
            throw new AdmissionException(400, 'Please give the reason for the change');
        }
        $db = $this->db();
        $db->trans_begin();
        try {
            $app = $db->query('SELECT * FROM admission_applications WHERE id = ? AND fk_branchID = ? FOR UPDATE', [$id, $branchID])->row_array();
            if (!$app) {
                throw new AdmissionException(404, self::NOT_FOUND);
            }
            if (!$this->adminEditable($app)) {
                throw new AdmissionException(400, $app['status'] === 'draft'
                    ? 'A draft can only be changed by the parent. You can edit it after it is submitted.'
                    : 'This application can no longer be edited');
            }
            $schema = $this->apps->schemaFor($branchID, $app);
            $classID = (int) $app['class_id'];
            $known = $this->apps->fieldKeys($schema, $classID);
            $fileKeys = array_column(AdmissionFormSchema::fileFields($schema, $classID), 'key');

            $errors = [];
            $old = json_decode((string) $app['form_data'], true) ?: [];
            $new = $old;
            foreach ($values as $key => $value) {
                $key = (string) $key;
                if (!isset($known[$key]) || in_array($key, $fileKeys, true)) {
                    $errors[$key] = 'Unknown field';
                } elseif ($value === null || $value === '' || $value === []) {
                    unset($new[$key]);
                }
            }
            $partial = AdmissionFormSchema::validateValues($schema, array_diff_key($values, $errors), $classID, true);
            $new = array_merge($new, $partial['values']);
            // The result must still be a complete, valid application.
            $full = AdmissionFormSchema::validateValues($schema, $new, $classID);
            $errors += $partial['errors'] + $full['errors'];
            if ($errors) {
                throw new AdmissionValidationException('Please correct the highlighted fields', $errors);
            }
            $new = $full['values'];

            $changes = [];
            foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $key) {
                $before = $old[$key] ?? null;
                $after = $new[$key] ?? null;
                if ($before !== $after) {
                    $changes[$key] = $key === 'aadhaar_number'
                        ? ['old' => $this->maskAadhaar($before), 'new' => $this->maskAadhaar($after)]
                        : ['old' => $before, 'new' => $after];
                }
            }
            if ($changes === []) {
                throw new AdmissionException(400, 'Nothing changed');
            }
            $db->update('admission_applications', ['form_data' => json_encode($new, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)] + $this->apps->indexColumns($branchID, $new), ['id' => $id]);
            $this->apps->history($branchID, $id, $app['status'], $app['status'], 'edited', null, 'admin', $actorID, ['reason' => $reason, 'changes' => $changes]);
            if ($db->trans_status() === false) {
                throw new AdmissionException(500, PLEASE_TRY_AGAIN);
            }
            $db->trans_commit();
        } catch (Throwable $throwable) {
            $db->trans_rollback();
            throw $throwable;
        }
        return $this->detail($branchID, $id) + ['changed_fields' => array_keys($changes)];
    }

    /** @return array{path:string, mime:string, name:string} */
    public function documentFile(int $branchID, int $id, int $documentID): array
    {
        $this->assertInstalled();
        $app = $this->find($branchID, $id);
        return $this->apps->documentFile($branchID, (string) $app['mobile'], $id, $documentID);
    }

    // ----------------------------------------------------------------
    // Enquiry -> "Send admission link" (D9)
    // ----------------------------------------------------------------

    public function inviteEnquiry(int $branchID, int $actorID, int $enquiryID, int $sessionID, int $classID): array
    {
        $this->assertInstalled();
        $db = $this->db();
        $enquiry = $enquiryID > 0 ? $db->select('id, name, contact, email, class')->from('enquiry')
            ->where('id', $enquiryID)->where('fk_branchID', $branchID)->limit(1)->get()->row_array() : null;
        if (!$enquiry) {
            throw new AdmissionException(404, 'Enquiry not found');
        }
        try {
            $mobile = AdmissionOtpService::normalizeMobile($enquiry['contact']);
        } catch (AdmissionException $exception) {
            throw new AdmissionException(400, 'The enquiry contact number "' . $enquiry['contact'] . '" is not a valid 10-digit mobile number. Correct it in Front Office first.');
        }
        $linked = $db->select('application_no, status')->from('admission_applications')
            ->where('fk_branchID', $branchID)->where('enquiry_id', $enquiryID)->order_by('id', 'desc')->limit(1)->get()->row_array();
        if ($linked) {
            throw new AdmissionException(400, $linked['status'] === 'draft'
                ? 'The parent has already started an application from the link (not submitted yet)'
                : 'This enquiry has already applied: application ' . $linked['application_no']);
        }
        if ($sessionID > 0 && !$db->select('id')->from('admission_settings')->where('fk_branchID', $branchID)->where('session_id', $sessionID)->limit(1)->get()->row_array()) {
            throw new AdmissionException(400, 'Online admission is not set up for this session');
        }
        $classID = $classID > 0 ? $classID : (int) $enquiry['class'];
        if ($classID > 0 && !$db->select('id')->from('classes')->where('id', $classID)->limit(1)->get()->row_array()) {
            $classID = 0;
        }

        $portals = new AdmissionPortalService();
        $portal = $portals->getOrCreate($branchID, $actorID);
        if (!(int) $portal['is_active']) {
            throw new AdmissionException(400, 'The admission link is switched off. Activate it in Online Admission -> Admission Link first.');
        }

        $existing = $db->query('SELECT id, TIMESTAMPDIFF(SECOND, last_sent_at, NOW()) AS age FROM admission_enquiry_invites WHERE fk_branchID = ? AND enquiry_id = ?', [$branchID, $enquiryID])->row_array();
        if ($existing && $existing['age'] !== null && (int) $existing['age'] < 60) {
            throw new AdmissionException(429, 'The link was just sent. Please wait a minute before sending it again.');
        }
        $token = bin2hex(random_bytes(10));
        $expires = date('Y-m-d H:i:s', strtotime('+' . (int) ($this->config['invite_ttl_days'] ?? 30) . ' days'));
        $row = [
            'token_hash' => hash('sha256', $token),
            'mobile' => $mobile,
            'class_id' => $classID ?: null,
            'session_id' => $sessionID ?: null,
            'last_sent_at' => date('Y-m-d H:i:s'),
            'expires_at' => $expires,
            'application_id' => null,
            'used_at' => null,
        ];
        if ($existing) {
            // A new link replaces the old one (the old link stops working).
            $db->set('sent_count', 'sent_count + 1', false)->where('id', (int) $existing['id'])->update('admission_enquiry_invites', $row);
        } else {
            $db->insert('admission_enquiry_invites', $row + ['fk_branchID' => $branchID, 'enquiry_id' => $enquiryID, 'sent_count' => 1, 'created_by' => $actorID]);
        }

        $link = $portals->publicUrl((string) $portal['school_code']) . '?enq=' . $token;
        $schoolName = $this->schoolName($branchID);
        $sms = (new AdmissionSmsSender())->send($mobile, 'Admission Invite', ['school_name' => $schoolName, 'link' => $link, 'name' => $enquiry['name']]);
        $shareText = 'Dear Parent, thank you for your enquiry at ' . $schoolName . '. Apply online for admission here: ' . $link;

        return [
            'enquiry_id' => $enquiryID,
            'mobile' => $mobile,
            'link' => $link,
            'expires_at' => $expires,
            'sms' => ['sent' => $sms['sent'], 'reason' => $sms['reason']],
            'whatsapp_url' => 'https://wa.me/91' . $mobile . '?text=' . rawurlencode($shareText),
        ];
    }

    /** Invite + application status for enquiry ids (for the Front Office enquiry list). */
    public function enquiryStatus(int $branchID, $ids): array
    {
        $this->assertInstalled();
        $ids = array_values(array_unique(array_filter(array_map('intval', is_array($ids) ? $ids : explode(',', (string) $ids)), static fn (int $v) => $v > 0)));
        if ($ids === []) {
            throw new AdmissionException(400, 'enquiry_ids is required (comma separated)');
        }
        $ids = array_slice($ids, 0, self::MAX_BULK);
        $out = array_fill_keys($ids, null);

        $invites = [];
        foreach ($this->db()->select('enquiry_id, sent_count, last_sent_at, expires_at, application_id')->from('admission_enquiry_invites')
            ->where('fk_branchID', $branchID)->where_in('enquiry_id', $ids)->get()->result_array() as $r) {
            $invites[(int) $r['enquiry_id']] = $r;
        }
        $apps = [];
        foreach ($this->db()->select('id, enquiry_id, application_no, status')->from('admission_applications')
            ->where('fk_branchID', $branchID)->where_in('enquiry_id', $ids)->order_by('id', 'asc')->get()->result_array() as $r) {
            $apps[(int) $r['enquiry_id']] = $r;
        }
        foreach ($ids as $id) {
            $invite = $invites[$id] ?? null;
            $app = $apps[$id] ?? null;
            $out[$id] = [
                'enquiry_id' => $id,
                'invited' => $invite !== null,
                'invited_at' => $invite['last_sent_at'] ?? null,
                'sent_count' => (int) ($invite['sent_count'] ?? 0),
                'link_expires_at' => $invite['expires_at'] ?? null,
                'application' => $app === null ? null : [
                    'id' => (int) $app['id'],
                    'application_no' => $app['application_no'],
                    'status' => $app['status'],
                    'status_label' => AdmissionApplicationService::STATUS_LABELS[$app['status']] ?? $app['status'],
                ],
            ];
        }
        return array_values($out);
    }

    // ----------------------------------------------------------------
    // Helpers
    // ----------------------------------------------------------------

    private function find(int $branchID, int $id): array
    {
        $row = $id > 0 ? $this->db()->select('*')->from('admission_applications')
            ->where('id', $id)->where('fk_branchID', $branchID)->limit(1)->get()->row_array() : null;
        if (!$row) {
            throw new AdmissionException(404, self::NOT_FOUND);
        }
        return $row;
    }

    private function assertManageable(array $app): void
    {
        if ($app['status'] === 'draft') {
            throw new AdmissionException(400, 'This application has not been submitted yet');
        }
        if ($app['converted_student_id'] !== null) {
            throw new AdmissionException(400, 'This application has already been converted to a student');
        }
    }

    private function adminEditable(array $app): bool
    {
        return $app['status'] !== 'draft' && $app['converted_student_id'] === null;
    }

    private function allowedActions(array $app): array
    {
        if ($app['status'] === 'draft' || $app['converted_student_id'] !== null) {
            return [];
        }
        $out = [];
        foreach (self::ACTIONS as $action => $rule) {
            if (in_array($app['status'], $rule['from'], true)) {
                $out[] = [
                    'action' => $action,
                    'label' => $rule['label'],
                    'to_status' => $rule['to'],
                    'message_required' => $rule['message'] === null,
                    'default_message' => $rule['message'],
                    'unlocks_fields' => in_array($action, ['correction', 'info'], true),
                    'endpoint' => 'AdmissionApplication/status',
                ];
            }
        }
        // Phase 7: interview / exam / selection (own endpoints).
        $setting = $this->db()->select('interview_enabled, entrance_exam_enabled')->from('admission_settings')->where('id', (int) $app['setting_id'])->limit(1)->get()->row_array() ?: [];
        $stage = ['shortlisted', 'interview_scheduled', 'exam_scheduled'];
        $extra = [
            ['schedule_interview', 'Schedule interview', 'interview_scheduled', 'AdmissionInterview/schedule', !empty($setting['interview_enabled']) && in_array($app['status'], $stage, true)],
            ['assign_exam', 'Assign entrance exam', 'exam_scheduled', 'AdmissionEntranceExam/assign', !empty($setting['entrance_exam_enabled']) && in_array($app['status'], $stage, true)],
            ['select', 'Select for admission', 'selected', 'AdmissionSelection/select', in_array($app['status'], ['shortlisted', 'interview_scheduled', 'exam_scheduled', 'waiting_list'], true)],
            ['waitlist', 'Move to waiting list', 'waiting_list', 'AdmissionSelection/waitlist', in_array($app['status'], ['shortlisted', 'interview_scheduled', 'exam_scheduled', 'selected'], true)],
            // Phase 8 / 9
            ['request_fee', 'Request admission fee', 'admission_fee_pending', 'AdmissionPayment/requestFee', $app['status'] === 'selected'],
            ['record_payment', 'Record payment (paid at school)', $app['status'], 'AdmissionPayment/recordOffline', !in_array($app['status'], ['rejected', 'withdrawn'], true)],
            ['selection_letter', 'Selection letter (PDF)', $app['status'], 'AdmissionConversion/letter', in_array($app['status'], ['selected', 'admission_fee_pending', 'confirmed'], true)],
            ['convert', 'Convert to student', 'confirmed', 'AdmissionConversion/preview', in_array($app['status'], ['selected', 'admission_fee_pending', 'confirmed'], true)],
        ];
        foreach ($extra as [$action, $label, $to, $endpoint, $allowed]) {
            if ($allowed) {
                $out[] = ['action' => $action, 'label' => $label, 'to_status' => $to, 'message_required' => false, 'default_message' => null, 'unlocks_fields' => false, 'endpoint' => $endpoint];
            }
        }
        // "Approve" in the brief = shortlist (own endpoint: round, criteria, staff).
        if (in_array($app['status'], self::SHORTLIST_FROM, true)) {
            $out[] = [
                'action' => 'shortlist',
                'label' => $app['status'] === 'shortlisted' ? 'Shortlist for another round' : 'Shortlist / approve',
                'to_status' => 'shortlisted',
                'message_required' => false,
                'default_message' => 'Your application has been shortlisted',
                'unlocks_fields' => false,
                'endpoint' => 'AdmissionShortlist/shortlist',
            ];
        }
        return $out;
    }

    /** Interviews of an application with marks (internal view). */
    private function interviewsFor(int $id): array
    {
        if (!$this->hasTable('admission_interviews')) {
            return [];
        }
        return array_map(static fn (array $r) => [
            'interview_id' => (int) $r['id'], 'scheduled_at' => $r['scheduled_at'], 'mode' => $r['mode'], 'venue' => $r['venue'],
            'panel' => json_decode((string) $r['panel'], true) ?: [], 'status' => $r['status'],
            'marks' => $r['marks'] !== null ? (float) $r['marks'] : null, 'max_marks' => $r['max_marks'] !== null ? (float) $r['max_marks'] : null,
            'remark' => $r['remark'], 'reschedule_count' => (int) $r['reschedule_count'],
        ], $this->db()->select('*')->from('admission_interviews')->where('application_id', $id)->order_by('scheduled_at', 'ASC')->get()->result_array());
    }

    /** Entrance exams of an application with marks (internal view). */
    private function examsFor(int $id): array
    {
        if (!$this->hasTable('admission_entrance_marks')) {
            return [];
        }
        return array_map(static fn (array $r) => [
            'exam_id' => (int) $r['exam_id'], 'name' => $r['name'], 'exam_date' => $r['exam_date'],
            'subject_marks' => json_decode((string) $r['subject_marks'], true) ?: new stdClass(),
            'total' => $r['total'] !== null ? (float) $r['total'] : null, 'total_marks' => (float) $r['total_marks'],
            'passing_marks' => (float) $r['passing_marks'], 'result' => $r['result'], 'remark' => $r['remark'],
        ], $this->db()->select('m.*, e.name, e.exam_date, e.total_marks, e.passing_marks')->from('admission_entrance_marks m')
            ->join('admission_entrance_exams e', 'e.id = m.exam_id', 'inner')->where('m.application_id', $id)->order_by('e.exam_date', 'ASC')->get()->result_array());
    }

    private function hasTable(string $table): bool
    {
        static $cache = [];
        return $cache[$table] ??= (int) $this->db()->query('SELECT COUNT(*) AS c FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table])->row()->c === 1;
    }

    private function hasColumn(string $column): bool
    {
        static $cache = [];
        return $cache[$column] ??= (int) $this->db()->query("SELECT COUNT(*) AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admission_applications' AND COLUMN_NAME = ?", [$column])->row()->c === 1;
    }

    private function requests(int $id): array
    {
        $rows = $this->db()->select('*')->from('admission_change_requests')->where('application_id', $id)->order_by('id', 'desc')->get()->result_array();
        return array_map(function (array $r) {
            $r['fields'] = json_decode((string) $r['fields'], true) ?: [];
            $r['documents'] = json_decode((string) $r['documents'], true) ?: [];
            return $this->requestView($r);
        }, $rows);
    }

    private function requestView(?array $r): ?array
    {
        return $r === null ? null : [
            'id' => (int) $r['id'],
            'type' => $r['type'],
            'message' => $r['message'],
            'fields' => $r['fields'],
            'documents' => $r['documents'],
            'status' => $r['status'],
            'applicant_reply' => $r['applicant_reply'],
            'requested_at' => $r['created_at'],
            'resolved_at' => $r['resolved_at'],
        ];
    }

    private function insertRemark(int $branchID, int $id, string $remark, int $actorID): void
    {
        $this->db()->insert('admission_internal_remarks', [
            'fk_branchID' => $branchID,
            'application_id' => $id,
            'remark' => $remark,
            'actor_type' => 'admin',
            'actor_id' => $actorID,
        ]);
    }

    private function cleanText($value, int $max, string $label): string
    {
        $text = is_scalar($value) ? trim(strip_tags((string) $value)) : '';
        if (mb_strlen($text) > $max) {
            throw new AdmissionException(400, $label . ' can be at most ' . $max . ' characters');
        }
        return $text;
    }

    private function maskAadhaar($value): ?string
    {
        return $value === null || $value === '' ? null : 'XXXX-XXXX-' . substr((string) $value, -4);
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
