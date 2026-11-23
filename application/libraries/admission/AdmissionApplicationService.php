<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/AdmissionException.php';
require_once __DIR__ . '/AdmissionFormSchema.php';
require_once __DIR__ . '/AdmissionFormService.php';
require_once __DIR__ . '/AdmissionDocumentStorage.php';
require_once __DIR__ . '/AdmissionSmsSender.php';

/**
 * The applicant side of an admission application (school database).
 * Every method takes the OTP-verified mobile: an application is only ever
 * visible to / changeable by the mobile that created it (anything else is
 * a 404, so ids can't be probed).
 *
 * Lifecycle here: draft (editable) -> submit -> submitted. The school's
 * review (AdmissionReviewService) moves it further. D2: while a correction /
 * info request is open (status correction_requested / info_requested) the
 * applicant may change ONLY the fields/documents that request unlocked,
 * then submit() again -> under_review.
 *
 * No ERP student record is created here (that is Phase 9 conversion).
 */
final class AdmissionApplicationService
{
    public const STATUS_LABELS = [
        'draft' => 'Draft (not submitted)',
        'submitted' => 'Application received',
        'under_review' => 'Under review',
        'correction_requested' => 'Correction required',
        'info_requested' => 'More information required',
        'on_hold' => 'On hold',
        'shortlisted' => 'Shortlisted',
        'interview_scheduled' => 'Interview scheduled',
        'exam_scheduled' => 'Entrance exam scheduled',
        'selected' => 'Selected',
        'waiting_list' => 'Waiting list',
        'rejected' => 'Not selected',
        'admission_fee_pending' => 'Admission fee pending',
        'confirmed' => 'Admission confirmed',
        'withdrawn' => 'Withdrawn',
    ];
    private const EDITABLE = ['draft', 'correction_requested', 'info_requested'];
    public const REQUEST_STATUSES = ['correction_requested', 'info_requested'];
    private const NOT_COUNTED = ['draft', 'withdrawn'];

    /** @var MY_Controller */
    private CI_Controller $ci;
    private array $config;
    private AdmissionFormService $forms;
    private AdmissionDocumentStorage $storage;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->config->load('admission', true);
        $this->config = (array) $this->ci->config->item('admission', 'admission');
        $this->forms = new AdmissionFormService();
        $this->storage = new AdmissionDocumentStorage();
    }

    public function assertInstalled(): void
    {
        $count = (int) $this->db()->query(
            "SELECT COUNT(*) AS c FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('admission_applications','admission_documents','admission_status_history','admission_otps','admission_applicant_tokens','admission_form_versions')"
        )->row()->c;
        if ($count !== 6) {
            throw new AdmissionException(503, 'Online admission is not installed for this school yet.');
        }
    }

    // ----------------------------------------------------------------
    // Draft
    // ----------------------------------------------------------------

    public function create(int $branchID, string $mobile, int $sessionID, int $classID, int $sectionID, ?string $source, string $ip, ?string $inviteToken = null): array
    {
        $this->assertInstalled();
        $invite = $inviteToken !== null && $inviteToken !== '' ? $this->findInvite($branchID, $inviteToken) : null;
        if ($invite !== null && $classID <= 0 && (int) $invite['class_id'] > 0) {
            $classID = (int) $invite['class_id'];
        }
        $setting = $this->openSetting($branchID, $sessionID);
        $classRow = $this->openClass((int) $setting['id'], $classID, $sectionID);

        $drafts = (int) $this->db()->query(
            "SELECT COUNT(*) AS c FROM admission_applications WHERE fk_branchID = ? AND mobile = ? AND session_id = ? AND status = 'draft'",
            [$branchID, $mobile, $sessionID]
        )->row()->c;
        if ($drafts >= (int) $this->config['max_drafts_per_mobile']) {
            throw new AdmissionException(400, 'You already have ' . $drafts . ' unfinished applications for this session. Please continue or submit one of them.');
        }

        $source = strtolower(trim((string) $source));
        $this->db()->insert('admission_applications', [
            'fk_branchID' => $branchID,
            'setting_id' => (int) $setting['id'],
            'session_id' => $sessionID,
            'class_id' => $classID,
            'section_id' => $sectionID,
            'form_version_id' => (int) $setting['active_form_version_id'],
            'status' => 'draft',
            'payment_status' => (float) $classRow['application_fee'] > 0 ? 'pending' : 'not_required',
            'application_fee' => (float) $classRow['application_fee'],
            'mobile' => $mobile,
            'form_data' => '{}',
            'source' => preg_match('/^[a-z_]{2,30}$/', $source) ? $source : 'website',
            'ip' => $ip,
        ]);
        $id = (int) $this->db()->insert_id();
        $this->history($branchID, $id, null, 'draft', 'created', 'Application started', 'applicant', null);
        // D9: only the mobile the invite was sent to gets the prefill + link.
        if ($invite !== null && $invite['mobile'] === $mobile) {
            $this->applyInvite($branchID, $id, $invite);
        }

        return $this->detail($branchID, $mobile, $id);
    }

    /** @return array{values:array, field_errors:array, application:array} */
    public function save(int $branchID, string $mobile, int $id, $values): array
    {
        $this->assertInstalled();
        if (!is_array($values)) {
            throw new AdmissionException(400, 'values must be an object of field_key: value');
        }
        $app = $this->owned($branchID, $mobile, $id);
        $scope = $this->assertEditable($app);
        $schema = $this->schemaFor($branchID, $app);

        $locked = [];
        if (!$scope['all']) {
            foreach (array_keys($values) as $key) {
                if (!in_array((string) $key, $scope['fields'], true)) {
                    $locked[$key] = 'This field cannot be changed now';
                    unset($values[$key]);
                }
            }
        }
        $result = AdmissionFormSchema::validateValues($schema, $values, (int) $app['class_id'], true);
        $result['errors'] = $locked + $result['errors'];
        $data = json_decode((string) $app['form_data'], true) ?: [];
        $known = $this->fieldKeys($schema, (int) $app['class_id']);
        foreach ($values as $key => $value) {
            if (isset($known[$key]) && ($value === null || $value === '' || $value === [])) {
                unset($data[$key]);
            }
        }
        $data = array_merge($data, $result['values']);

        $this->db()->update('admission_applications', ['form_data' => $this->encode($data)] + $this->indexColumns($branchID, $data), ['id' => $id]);
        return [
            'saved_keys' => array_keys($result['values']),
            'field_errors' => $result['errors'],
            'application' => $this->detail($branchID, $mobile, $id),
        ];
    }

    // ----------------------------------------------------------------
    // Documents
    // ----------------------------------------------------------------

    public function uploadDocument(int $branchID, string $mobile, int $id, string $fieldKey, $file): array
    {
        $this->assertInstalled();
        if (!is_array($file)) {
            throw new AdmissionException(400, 'No file received. Please choose a file and try again.');
        }
        $app = $this->owned($branchID, $mobile, $id);
        $scope = $this->assertEditable($app);
        $field = null;
        foreach (AdmissionFormSchema::fileFields($this->schemaFor($branchID, $app), (int) $app['class_id']) as $f) {
            if ($f['key'] === $fieldKey) {
                $field = $f;
            }
        }
        if ($field === null) {
            throw new AdmissionException(400, 'Unknown document. Use one of the document keys from the form.');
        }
        if (!$scope['all'] && !in_array($fieldKey, $scope['documents'], true)) {
            throw new AdmissionException(400, 'This document cannot be changed now');
        }

        $stored = $this->storage->store($branchID, $id, $file, $field);
        $db = $this->db();
        $db->trans_begin();
        try {
            $locked = $db->query('SELECT status FROM admission_applications WHERE id = ? FOR UPDATE', [$id])->row_array();
            if (!$locked || $locked['status'] !== $app['status']) {
                throw new AdmissionException(400, 'This application can no longer be changed');
            }
            $old = $db->query('SELECT id, stored_name FROM admission_documents WHERE application_id = ? AND field_key = ? FOR UPDATE', [$id, $fieldKey])->row_array();
            $row = [
                'original_name' => $stored['original_name'],
                'stored_name' => $stored['stored_name'],
                'mime' => $stored['mime'],
                'size_bytes' => $stored['size_bytes'],
                'sha256' => $stored['sha256'],
                'status' => 'pending',
                'review_remark' => null,
                'reviewed_by' => null,
                'reviewed_at' => null,
            ];
            if ($old) {
                $db->update('admission_documents', $row, ['id' => (int) $old['id']]);
            } else {
                $db->insert('admission_documents', $row + ['fk_branchID' => $branchID, 'application_id' => $id, 'field_key' => $fieldKey]);
            }
            if ($db->trans_status() === false) {
                throw new AdmissionException(500, PLEASE_TRY_AGAIN);
            }
            $db->trans_commit();
        } catch (Throwable $throwable) {
            $db->trans_rollback();
            $this->storage->delete($branchID, $id, $stored['stored_name']);
            throw $throwable;
        }
        if ($old) {
            $this->storage->delete($branchID, $id, (string) $old['stored_name']);
        }
        return $this->detail($branchID, $mobile, $id);
    }

    public function deleteDocument(int $branchID, string $mobile, int $id, int $documentID): array
    {
        $this->assertInstalled();
        $app = $this->owned($branchID, $mobile, $id);
        $scope = $this->assertEditable($app);
        $doc = $this->db()->select('id, field_key, stored_name')->from('admission_documents')
            ->where('id', $documentID)->where('application_id', $id)->limit(1)->get()->row_array();
        if (!$doc) {
            throw new AdmissionException(404, 'Document not found');
        }
        if (!$scope['all'] && !in_array($doc['field_key'], $scope['documents'], true)) {
            throw new AdmissionException(400, 'This document cannot be changed now');
        }
        $this->db()->delete('admission_documents', ['id' => $documentID]);
        $this->storage->delete($branchID, $id, (string) $doc['stored_name']);
        return $this->detail($branchID, $mobile, $id);
    }

    /** @return array{path:string, mime:string, name:string} */
    public function documentFile(int $branchID, string $mobile, int $id, int $documentID): array
    {
        $this->assertInstalled();
        $this->owned($branchID, $mobile, $id);
        $doc = $this->db()->select('*')->from('admission_documents')
            ->where('id', $documentID)->where('application_id', $id)->limit(1)->get()->row_array();
        $path = $doc ? $this->storage->path($branchID, $id, (string) $doc['stored_name']) : null;
        if (!$doc || $path === null) {
            throw new AdmissionException(404, 'Document not found');
        }
        return ['path' => $path, 'mime' => (string) $doc['mime'], 'name' => (string) $doc['original_name']];
    }

    // ----------------------------------------------------------------
    // Submit
    // ----------------------------------------------------------------

    public function submit(int $branchID, string $mobile, int $id, bool $acceptTerms, string $schoolName, ?string $reply = null): array
    {
        $this->assertInstalled();
        if (!$acceptTerms) {
            throw new AdmissionException(400, 'Please accept the terms and conditions to submit');
        }
        if (in_array($this->owned($branchID, $mobile, $id)['status'], self::REQUEST_STATUSES, true)) {
            return $this->resubmit($branchID, $mobile, $id, (string) $reply);
        }
        $db = $this->db();
        $db->trans_begin();
        try {
            $app = $db->query('SELECT * FROM admission_applications WHERE id = ? AND fk_branchID = ? AND mobile = ? FOR UPDATE', [$id, $branchID, $mobile])->row_array();
            if (!$app) {
                throw new AdmissionException(404, 'Application not found');
            }
            if ($app['status'] !== 'draft') {
                throw new AdmissionException(400, 'This application has already been submitted');
            }
            // Lock the session's settings row: serialises capacity checks.
            $setting = $this->openSetting($branchID, (int) $app['session_id'], true);
            $classRow = $this->openClass((int) $setting['id'], (int) $app['class_id'], (int) $app['section_id']);

            $schema = $this->schemaFor($branchID, $app);
            $data = json_decode((string) $app['form_data'], true) ?: [];
            $result = AdmissionFormSchema::validateValues($schema, $data, (int) $app['class_id']);
            $errors = $result['errors'];

            $uploaded = array_column($db->select('field_key')->from('admission_documents')->where('application_id', $id)->get()->result_array(), 'field_key');
            foreach (AdmissionFormSchema::fileFields($schema, (int) $app['class_id']) as $doc) {
                if ($doc['required'] && !in_array($doc['key'], $uploaded, true)) {
                    $errors[$doc['key']] = $doc['label'] . ' is required';
                }
            }
            if ($errors) {
                throw new AdmissionValidationException('Please complete the highlighted fields before submitting', $errors);
            }
            $values = $result['values'];

            $this->assertAge($values['dob'] ?? null, $classRow, $setting);
            // Phase 8: "pay before submit" applies only while online payment is switched on
            // and the school has a gateway admission can use.
            require_once __DIR__ . '/AdmissionPaymentService.php';
            if ((int) $setting['require_payment_before_submit'] === 1 && (float) $classRow['application_fee'] > 0
                && (int) ($setting['payment_online_enabled'] ?? 0) === 1 && !in_array($app['payment_status'], ['paid', 'waived'], true)
                && $db->select('id')->from('payment_gateway')->where('fk_branchID', $branchID)->where_in('gateway', array_keys(AdmissionPaymentService::GATEWAYS))->where('status', 'Active')->limit(1)->get()->row_array()) {
                throw new AdmissionException(400, 'Please pay the application fee before submitting the application');
            }
            $index = $this->indexColumns($branchID, $values);
            $this->assertNotDuplicate($branchID, $id, $app, $setting, $index);

            if ($setting['max_applications'] !== null) {
                $count = (int) $db->query(
                    "SELECT COUNT(*) AS c FROM admission_applications WHERE setting_id = ? AND status NOT IN ('draft','withdrawn')",
                    [(int) $setting['id']]
                )->row()->c;
                if ($count >= (int) $setting['max_applications']) {
                    throw new AdmissionException(400, 'Sorry, the maximum number of applications for this session has been reached.');
                }
            }

            // Atomic per-branch+session counter. The upsert keeps the row locked
            // until commit, so the value read back is ours. (LAST_INSERT_ID()
            // is not used: on the first insert it returns the row's AUTO_INCREMENT id.)
            $db->query(
                'INSERT INTO admission_sequences (fk_branchID, session_id, last_seq) VALUES (?, ?, 1)
                 ON DUPLICATE KEY UPDATE last_seq = last_seq + 1',
                [$branchID, (int) $app['session_id']]
            );
            $seq = (int) $db->query('SELECT last_seq FROM admission_sequences WHERE fk_branchID = ? AND session_id = ? FOR UPDATE', [$branchID, (int) $app['session_id']])->row()->last_seq;
            $applicationNo = $this->formatNumber($setting, $seq);

            $db->update('admission_applications', [
                'status' => 'submitted',
                'application_no' => $applicationNo,
                'seq' => $seq,
                'submitted_at' => date('Y-m-d H:i:s'),
                'form_data' => $this->encode($values),
                'application_fee' => (float) $classRow['application_fee'],
                'payment_status' => (float) $classRow['application_fee'] > 0 ? ($app['payment_status'] === 'paid' ? 'paid' : 'pending') : 'not_required',
            ] + $index, ['id' => $id]);
            $this->history($branchID, $id, 'draft', 'submitted', 'submitted', 'Application submitted. Application number ' . $applicationNo, 'applicant', null);

            if ($db->trans_status() === false) {
                throw new AdmissionException(500, PLEASE_TRY_AGAIN);
            }
            $db->trans_commit();
        } catch (Throwable $throwable) {
            $db->trans_rollback();
            throw $throwable;
        }

        if ((int) $setting['notify_sms'] === 1) {
            (new AdmissionSmsSender())->send($mobile, 'Admission Submitted', [
                'application_no' => $applicationNo,
                'student_name' => $index['student_name'],
                'class_name' => $classRow['class_name'],
                'school_name' => $schoolName,
            ]);
        }
        return $this->detail($branchID, $mobile, $id);
    }

    /**
     * D2: answer an open correction / info request. The whole form is
     * validated again (the application number stays the same), the request
     * is resolved and the application goes back to under_review.
     */
    private function resubmit(int $branchID, string $mobile, int $id, string $reply): array
    {
        $reply = trim(strip_tags($reply));
        if (mb_strlen($reply) > 1000) {
            throw new AdmissionValidationException('Please correct the highlighted fields', ['reply' => 'Reply can be at most 1000 characters']);
        }
        $db = $this->db();
        $db->trans_begin();
        try {
            $app = $db->query('SELECT * FROM admission_applications WHERE id = ? AND fk_branchID = ? AND mobile = ? FOR UPDATE', [$id, $branchID, $mobile])->row_array();
            if (!$app || !in_array($app['status'], self::REQUEST_STATUSES, true)) {
                throw new AdmissionException(400, 'This application has already been submitted');
            }
            $request = $db->query("SELECT * FROM admission_change_requests WHERE application_id = ? AND status = 'open' ORDER BY id DESC LIMIT 1 FOR UPDATE", [$id])->row_array();
            if (!$request) {
                throw new AdmissionException(400, 'This application can no longer be changed');
            }
            $fields = json_decode((string) $request['fields'], true) ?: [];
            $documents = json_decode((string) $request['documents'], true) ?: [];

            // The admission window may have closed meanwhile: corrections still go through.
            $setting = $db->query('SELECT s.*, ay.start_date AS session_start FROM admission_settings s LEFT JOIN academy_years ay ON ay.id = s.session_id WHERE s.id = ? LIMIT 1', [(int) $app['setting_id']])->row_array() ?: [];
            $classRow = $db->select('sc.*, c.class AS class_name')->from('admission_setting_classes sc')
                ->join('classes c', 'c.id = sc.class_id', 'left')
                ->where('sc.setting_id', (int) $app['setting_id'])->where('sc.class_id', (int) $app['class_id'])->where('sc.section_id', (int) $app['section_id'])
                ->limit(1)->get()->row_array();

            $schema = $this->schemaFor($branchID, $app);
            $result = AdmissionFormSchema::validateValues($schema, json_decode((string) $app['form_data'], true) ?: [], (int) $app['class_id']);
            $errors = $result['errors'];
            $uploaded = array_column($db->select('field_key')->from('admission_documents')->where('application_id', $id)->get()->result_array(), 'field_key');
            foreach (AdmissionFormSchema::fileFields($schema, (int) $app['class_id']) as $doc) {
                if ($doc['required'] && !in_array($doc['key'], $uploaded, true)) {
                    $errors[$doc['key']] = $doc['label'] . ' is required';
                }
            }
            if ($request['type'] === 'info' && $fields === [] && $documents === [] && $reply === '') {
                $errors['reply'] = 'Please write the information the school asked for';
            }
            if ($errors) {
                throw new AdmissionValidationException('Please complete the highlighted fields before submitting', $errors);
            }
            $values = $result['values'];
            if ($classRow) {
                $this->assertAge($values['dob'] ?? null, $classRow, $setting);
            }
            $index = $this->indexColumns($branchID, $values);
            if ($setting) {
                $this->assertNotDuplicate($branchID, $id, $app, $setting, $index);
            }

            $db->update('admission_change_requests', [
                'status' => 'resolved',
                'applicant_reply' => $reply !== '' ? $reply : null,
                'resolved_at' => date('Y-m-d H:i:s'),
            ], ['id' => (int) $request['id']]);
            $db->update('admission_applications', [
                'status' => 'under_review',
                'form_data' => $this->encode($values),
                'document_status' => $this->documentStatusFor($branchID, $app),
            ] + $index, ['id' => $id]);
            $this->history($branchID, $id, $app['status'], 'under_review', 'resubmitted',
                $request['type'] === 'info' ? 'Requested information submitted' : 'Corrections submitted', 'applicant', null,
                ['request_id' => (int) $request['id']]);

            if ($db->trans_status() === false) {
                throw new AdmissionException(500, PLEASE_TRY_AGAIN);
            }
            $db->trans_commit();
        } catch (Throwable $throwable) {
            $db->trans_rollback();
            throw $throwable;
        }
        return $this->detail($branchID, $mobile, $id);
    }

    // ----------------------------------------------------------------
    // Read
    // ----------------------------------------------------------------

    public function mine(int $branchID, string $mobile): array
    {
        $this->assertInstalled();
        $rows = $this->db()->select('a.id, a.application_no, a.status, a.payment_status, a.document_status, a.session_id, ay.name AS session_name,
                a.class_id, c.class AS class_name, a.student_name, a.submitted_at, a.created_at, a.updated_at', false)
            ->from('admission_applications a')
            ->join('academy_years ay', 'ay.id = a.session_id', 'left')
            ->join('classes c', 'c.id = a.class_id', 'left')
            ->where('a.fk_branchID', $branchID)->where('a.mobile', $mobile)
            ->order_by('a.id', 'desc')->get()->result_array();
        return array_map(fn (array $r) => [
            'id' => (int) $r['id'],
            'application_no' => $r['application_no'],
            'status' => $r['status'],
            'status_label' => self::STATUS_LABELS[$r['status']] ?? $r['status'],
            'editable' => in_array($r['status'], self::EDITABLE, true),
            'student_name' => $r['student_name'],
            'session_id' => (int) $r['session_id'],
            'session_name' => $r['session_name'],
            'class_id' => (int) $r['class_id'],
            'class_name' => $r['class_name'],
            'payment_status' => $r['payment_status'],
            'document_status' => $r['document_status'],
            'submitted_at' => $r['submitted_at'],
            'updated_at' => $r['updated_at'],
        ], $rows);
    }

    /** Full applicant view. Internal remarks / reviewer ids are never included. */
    public function detail(int $branchID, string $mobile, int $id): array
    {
        $app = $this->owned($branchID, $mobile, $id);
        $setting = $this->db()->select('s.*, ay.name AS session_name')->from('admission_settings s')
            ->join('academy_years ay', 'ay.id = s.session_id', 'left')
            ->where('s.id', (int) $app['setting_id'])->limit(1)->get()->row_array() ?: [];
        $names = $this->db()->select('c.class AS class_name, s.section AS section_name', false)
            ->from('classes c')->join('sections s', 's.id = ' . (int) $app['section_id'], 'left')
            ->where('c.id', (int) $app['class_id'])->limit(1)->get()->row_array() ?: [];

        $schema = $this->schemaFor($branchID, $app);
        $fileFields = AdmissionFormSchema::fileFields($schema, (int) $app['class_id']);
        $labels = array_column($fileFields, 'label', 'key');
        $docs = $this->db()->select('id, field_key, original_name, mime, size_bytes, status, review_remark, created_at, updated_at')
            ->from('admission_documents')->where('application_id', $id)->order_by('id', 'asc')->get()->result_array();
        $uploaded = array_column($docs, 'field_key');
        $missing = array_values(array_map(static fn (array $f) => $f['key'], array_filter($fileFields, static fn (array $f) => $f['required'] && !in_array($f['key'], $uploaded, true))));
        $scope = $this->editScope($app);

        return [
            'id' => (int) $app['id'],
            'application_no' => $app['application_no'],
            'status' => $app['status'],
            'status_label' => self::STATUS_LABELS[$app['status']] ?? $app['status'],
            'editable' => $scope !== null,
            'edit_scope' => $this->scopeView($scope),
            'request' => $scope === null || $scope['request'] === null ? null : [
                'type' => $scope['request']['type'],
                'message' => $scope['request']['message'],
                'fields' => $scope['fields'],
                'documents' => $scope['documents'],
                'requested_at' => $scope['request']['created_at'],
            ],
            'session_id' => (int) $app['session_id'],
            'session_name' => $setting['session_name'] ?? null,
            'class_id' => (int) $app['class_id'],
            'class_name' => $names['class_name'] ?? null,
            'section_id' => (int) $app['section_id'] ?: null,
            'section_name' => (int) $app['section_id'] > 0 ? ($names['section_name'] ?? null) : null,
            'form_version_id' => (int) $app['form_version_id'],
            'prefilled_from_enquiry' => $app['enquiry_id'] !== null,
            'mobile' => $app['mobile'],
            'student_name' => $app['student_name'],
            'values' => json_decode((string) $app['form_data'], true) ?: new stdClass(),
            'documents' => array_map(static fn (array $d) => [
                'id' => (int) $d['id'],
                'field_key' => $d['field_key'],
                'label' => $labels[$d['field_key']] ?? $d['field_key'],
                'original_name' => $d['original_name'],
                'mime' => $d['mime'],
                'size_kb' => (int) ceil(((int) $d['size_bytes']) / 1024),
                'status' => $d['status'],
                'remark' => $d['review_remark'],
                'uploaded_at' => $d['updated_at'] ?? $d['created_at'],
            ], $docs),
            'missing_required_documents' => $missing,
            'document_status' => $app['document_status'],
            'payment' => ['status' => $app['payment_status'], 'application_fee' => (float) $app['application_fee']],
            'terms_html' => $setting['terms_html'] ?? null,
            'submitted_at' => $app['submitted_at'],
            'created_at' => $app['created_at'],
            'progress' => $this->progress($app, $setting),
            'timeline' => $this->timeline($id),
            'interviews' => $this->publicInterviews($id),
            'exams' => $this->publicExams($id),
            'waiting_list_position' => $app['status'] === 'waiting_list' && $app['wait_rank'] !== null ? (int) $app['wait_rank'] : null,
            'form' => AdmissionFormSchema::publicView(AdmissionFormSchema::forClass($schema, (int) $app['class_id'])),
        ];
    }

    /** Tracking by application number for the verified mobile. */
    public function track(int $branchID, string $mobile, string $applicationNo): array
    {
        $this->assertInstalled();
        $row = $this->db()->select('id')->from('admission_applications')
            ->where('fk_branchID', $branchID)->where('mobile', $mobile)->where('application_no', trim($applicationNo))
            ->limit(1)->get()->row_array();
        if (!$row) {
            throw new AdmissionException(404, 'No application found with this number for your mobile number');
        }
        $detail = $this->detail($branchID, $mobile, (int) $row['id']);
        return array_intersect_key($detail, array_flip(['id', 'application_no', 'status', 'status_label', 'editable', 'request', 'student_name', 'session_name', 'class_name', 'document_status', 'payment', 'submitted_at', 'progress', 'timeline', 'interviews', 'exams', 'waiting_list_position', 'documents', 'missing_required_documents']));
    }

    /** Printable acknowledgement (PDF bytes) for a submitted application. */
    public function acknowledgementPdf(int $branchID, string $mobile, int $id): array
    {
        $this->assertInstalled();
        $d = $this->detail($branchID, $mobile, $id);
        if ($d['application_no'] === null) {
            throw new AdmissionException(400, 'The acknowledgement is available after you submit the application');
        }
        $school = $this->db()->select('name, address, logo')->from('settings')->where('fk_branchId', $branchID)->limit(1)->get()->row_array() ?: [];
        $branch = $this->db()->select('branch_name, email, conatct_number')->from('branch')->where('branch_id', $branchID)->limit(1)->get()->row_array() ?: [];
        $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

        $logo = '';
        if (!empty($school['logo'])) {
            $file = FCPATH . 'uploads/branch/logo/' . basename((string) $school['logo']);
            $mime = is_file($file) ? (string) (new finfo(FILEINFO_MIME_TYPE))->file($file) : '';
            if (in_array($mime, ['image/png', 'image/jpeg'], true) && filesize($file) < 1048576) {
                $logo = '<img src="data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($file)) . '" style="height:60px">';
            }
        }
        $values = (array) $d['values'];
        $rows = [
            'Application number' => $d['application_no'],
            'Submitted on' => date('d M Y, h:i A', strtotime((string) $d['submitted_at'])),
            'Student name' => $d['student_name'],
            'Date of birth' => isset($values['dob']) ? date('d M Y', strtotime((string) $values['dob'])) : '',
            'Applying for' => trim(($d['class_name'] ?? '') . ' ' . ($d['section_name'] ?? '')) . ' (' . ($d['session_name'] ?? '') . ')',
            "Father's name" => $values['father_name'] ?? '',
            'Registered mobile' => $d['mobile'],
            'Application fee' => $d['payment']['application_fee'] > 0 ? 'Rs. ' . number_format($d['payment']['application_fee'], 2) . ' (' . str_replace('_', ' ', $d['payment']['status']) . ')' : 'Not applicable',
            'Status' => $d['status_label'],
        ];
        $table = '';
        foreach ($rows as $label => $value) {
            $table .= '<tr><th>' . $e($label) . '</th><td>' . $e($value) . '</td></tr>';
        }
        $docs = '';
        foreach ($d['documents'] as $doc) {
            $docs .= '<li>' . $e($doc['label']) . '</li>';
        }
        $html = '<html><head><meta charset="UTF-8"><style>
            body{font-family:"DejaVu Sans",sans-serif;font-size:12px;color:#222}
            .head{text-align:center;border-bottom:2px solid #1565c0;padding-bottom:8px;margin-bottom:14px}
            h1{font-size:18px;margin:4px 0} h2{font-size:14px;color:#1565c0;margin:12px 0 6px}
            table{width:100%;border-collapse:collapse} th,td{border:1px solid #ccc;padding:6px 8px;text-align:left}
            th{width:35%;background:#f3f6fb} .note{margin-top:16px;font-size:11px;color:#555}
            </style></head><body>
            <div class="head">' . $logo . '<h1>' . $e($school['name'] ?? ($branch['branch_name'] ?? '')) . '</h1>
            <div>' . $e($school['address'] ?? '') . '</div>
            <div>' . $e(trim(($branch['conatct_number'] ?? '') . '  ' . ($branch['email'] ?? ''))) . '</div></div>
            <h2>Online Admission - Acknowledgement</h2><table>' . $table . '</table>
            ' . ($docs !== '' ? '<h2>Documents uploaded</h2><ul>' . $docs . '</ul>' : '') . '
            <p class="note">Please keep this acknowledgement and your application number for tracking. Submitting an application does not guarantee admission.</p>
            </body></html>';

        return ['filename' => 'admission-acknowledgement-' . preg_replace('/[^A-Za-z0-9]+/', '-', (string) $d['application_no']) . '.pdf', 'pdf' => $this->renderPdf($html)];
    }

    // ----------------------------------------------------------------
    // Rules
    // ----------------------------------------------------------------

    private function openSetting(int $branchID, int $sessionID, bool $forUpdate = false): array
    {
        $sql = 'SELECT s.*, ay.name AS session_name, ay.start_date AS session_start FROM admission_settings s
                LEFT JOIN academy_years ay ON ay.id = s.session_id
                WHERE s.fk_branchID = ? AND s.session_id = ? LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : '');
        $setting = $this->db()->query($sql, [$branchID, $sessionID])->row_array();
        if (!$setting || (int) $setting['is_enabled'] !== 1) {
            throw new AdmissionException(400, 'Admission is not available for this session');
        }
        $today = date('Y-m-d');
        if (empty($setting['start_date']) || $today < $setting['start_date']) {
            throw new AdmissionException(400, 'Admission for this session has not started yet');
        }
        if (empty($setting['end_date']) || $today > $setting['end_date']) {
            throw new AdmissionException(400, 'Admission for this session is closed');
        }
        if ($setting['active_form_version_id'] === null) {
            throw new AdmissionException(400, 'The admission form for this session is not published yet');
        }
        return $setting;
    }

    private function openClass(int $settingID, int $classID, int $sectionID): array
    {
        $row = $this->db()->select('sc.*, c.class AS class_name')->from('admission_setting_classes sc')
            ->join('classes c', 'c.id = sc.class_id', 'left')
            ->where('sc.setting_id', $settingID)->where('sc.class_id', $classID)->where('sc.section_id', $sectionID)
            ->where('sc.is_open', 1)->limit(1)->get()->row_array();
        if (!$row) {
            throw new AdmissionException(400, 'Admission is not open for this class');
        }
        return $row;
    }

    private function assertAge(?string $dob, array $classRow, array $setting): void
    {
        if ($dob === null || ($classRow['min_age'] === null && $classRow['max_age'] === null)) {
            return;
        }
        $asOn = $classRow['age_as_on_date'] ?: ($setting['session_start'] ?: date('Y-m-d'));
        $days = (strtotime($asOn) - strtotime($dob)) / 86400;
        $age = $days / 365.25;
        $min = $classRow['min_age'] !== null ? (float) $classRow['min_age'] : null;
        $max = $classRow['max_age'] !== null ? (float) $classRow['max_age'] : null;
        if (($min !== null && $age < $min) || ($max !== null && $age > $max)) {
            $range = $min !== null && $max !== null ? "between {$min} and {$max} years" : ($min !== null ? "at least {$min} years" : "at most {$max} years");
            throw new AdmissionValidationException(
                'The student must be ' . $range . ' old on ' . date('d M Y', strtotime($asOn)) . ' for ' . $classRow['class_name'],
                ['dob' => 'Age must be ' . $range . ' on ' . date('d M Y', strtotime($asOn))]
            );
        }
    }

    private function assertNotDuplicate(int $branchID, int $id, array $app, array $setting, array $index): void
    {
        $rule = (string) $setting['duplicate_rule'];
        if ($rule === 'mobile_dob_class' && $index['dob'] !== null) {
            $dup = $this->db()->query(
                "SELECT application_no FROM admission_applications WHERE fk_branchID = ? AND session_id = ? AND class_id = ? AND dob = ?
                 AND (mobile = ? OR guardian_phone = ?) AND id <> ? AND status NOT IN ('draft','withdrawn') LIMIT 1",
                [$branchID, (int) $app['session_id'], (int) $app['class_id'], $index['dob'], $app['mobile'], $index['guardian_phone'] ?? $app['mobile'], $id]
            )->row_array();
            if ($dup) {
                throw new AdmissionException(400, 'An application for this student and class has already been submitted (application ' . $dup['application_no'] . '). Please track it instead of applying again.');
            }
        }
        if ($rule === 'aadhaar' && $index['aadhaar_hash'] !== null) {
            $dup = $this->db()->query(
                "SELECT application_no FROM admission_applications WHERE fk_branchID = ? AND session_id = ? AND aadhaar_hash = ? AND id <> ? AND status NOT IN ('draft','withdrawn') LIMIT 1",
                [$branchID, (int) $app['session_id'], $index['aadhaar_hash'], $id]
            )->row_array();
            if ($dup) {
                throw new AdmissionException(400, 'An application with this Aadhaar number has already been submitted for this session (application ' . $dup['application_no'] . ').');
            }
        }
    }

    /** PREFIX/YEAR/000125 - YEAR = the session's start year. */
    private function formatNumber(array $setting, int $seq): string
    {
        $prefix = $setting['application_no_prefix'] ?: 'ADM';
        $year = !empty($setting['session_start']) ? date('Y', strtotime((string) $setting['session_start'])) : date('Y');
        return $prefix . '/' . $year . '/' . str_pad((string) $seq, 6, '0', STR_PAD_LEFT);
    }

    // ----------------------------------------------------------------
    // Helpers
    // ----------------------------------------------------------------

    private function owned(int $branchID, string $mobile, int $id): array
    {
        $row = $id > 0 ? $this->db()->select('*')->from('admission_applications')
            ->where('id', $id)->where('fk_branchID', $branchID)->where('mobile', $mobile)
            ->limit(1)->get()->row_array() : null;
        if (!$row) {
            throw new AdmissionException(404, 'Application not found');
        }
        return $row;
    }

    /** @return array{all:bool, fields:string[], documents:string[], request:?array} */
    private function assertEditable(array $app): array
    {
        $scope = $this->editScope($app);
        if ($scope === null) {
            throw new AdmissionException(400, 'This application has been submitted and can no longer be changed');
        }
        return $scope;
    }

    /** What the applicant may change now: everything (draft), the unlocked part (open request), or null. */
    private function editScope(array $app): ?array
    {
        if ($app['status'] === 'draft') {
            return ['all' => true, 'fields' => [], 'documents' => [], 'request' => null];
        }
        if (!in_array($app['status'], self::REQUEST_STATUSES, true)) {
            return null;
        }
        $request = $this->openRequest((int) $app['id']);
        return $request === null ? null : ['all' => false, 'fields' => $request['fields'], 'documents' => $request['documents'], 'request' => $request];
    }

    /** @return string|array|null "all" (draft), {fields, documents} (open request) or null (locked) */
    private function scopeView(?array $scope)
    {
        if ($scope === null) {
            return null;
        }
        return $scope['all'] ? 'all' : ['fields' => $scope['fields'], 'documents' => $scope['documents']];
    }

    /**
     * Overall document_status from the documents themselves:
     * correction_requested (open request lists documents), verified (every
     * required document uploaded and every uploaded one verified),
     * partially_verified (some verified) or pending.
     */
    public function documentStatusFor(int $branchID, array $app): string
    {
        $request = $this->openRequest((int) $app['id']);
        if ($request !== null && $request['documents'] !== []) {
            return 'correction_requested';
        }
        $docs = array_column($this->db()->select('field_key, status')->from('admission_documents')
            ->where('application_id', (int) $app['id'])->get()->result_array(), 'status', 'field_key');
        if ($docs === []) {
            return 'pending';
        }
        $verified = array_keys(array_filter($docs, static fn ($s) => $s === 'verified'));
        $required = array_column(array_filter(AdmissionFormSchema::fileFields($this->schemaFor($branchID, $app), (int) $app['class_id']), static fn (array $f) => $f['required']), 'key');
        if (count($verified) === count($docs) && array_diff($required, array_keys($docs)) === []) {
            return 'verified';
        }
        return $verified !== [] ? 'partially_verified' : 'pending';
    }

    /**
     * Phase 7: waiting-list positions 1..n per session + class, keeping the
     * current order; clears the position of everything no longer waiting.
     */
    public function renumberWaitingList(int $settingID, int $classID): void
    {
        $this->db()->query("UPDATE admission_applications SET wait_rank = NULL WHERE setting_id = ? AND class_id = ? AND status <> 'waiting_list' AND wait_rank IS NOT NULL", [$settingID, $classID]);
        $this->db()->query(
            "UPDATE admission_applications a
             JOIN (SELECT id, ROW_NUMBER() OVER (ORDER BY wait_rank IS NULL, wait_rank, id) AS rn
                   FROM admission_applications WHERE setting_id = ? AND class_id = ? AND status = 'waiting_list') t ON t.id = a.id
             SET a.wait_rank = t.rn",
            [$settingID, $classID]
        );
    }

    /** The open correction / info request of an application (fields/documents decoded). */
    public function openRequest(int $applicationID): ?array
    {
        $row = $this->db()->select('*')->from('admission_change_requests')
            ->where('application_id', $applicationID)->where('status', 'open')
            ->order_by('id', 'desc')->limit(1)->get()->row_array();
        if (!$row) {
            return null;
        }
        $row['fields'] = json_decode((string) $row['fields'], true) ?: [];
        $row['documents'] = json_decode((string) $row['documents'], true) ?: [];
        return $row;
    }

    // ----------------------------------------------------------------
    // Enquiry invite (D9)
    // ----------------------------------------------------------------

    /** Public preview of an invite link (?enq=token): masked mobile, no enquiry id. */
    public function invite(int $branchID, string $token): array
    {
        $this->assertInstalled();
        $invite = $this->findInvite($branchID, $token);
        if ($invite === null) {
            throw new AdmissionException(404, 'This invitation link is invalid or has expired');
        }
        $class = (int) $invite['class_id'] > 0 ? $this->db()->select('class')->from('classes')->where('id', (int) $invite['class_id'])->limit(1)->get()->row_array() : null;
        return [
            'name' => $invite['enquiry_name'],
            'class_id' => (int) $invite['class_id'] ?: null,
            'class_name' => $class['class'] ?? null,
            'session_id' => (int) $invite['session_id'] ?: null,
            'mobile_masked' => substr($invite['mobile'], 0, 2) . '******' . substr($invite['mobile'], -2),
            'expires_at' => $invite['expires_at'],
        ];
    }

    private function findInvite(int $branchID, string $token): ?array
    {
        $token = strtolower(trim($token));
        if (!preg_match('/^[a-f0-9]{20}$/', $token) || !$this->tableExists('admission_enquiry_invites')) {
            return null;
        }
        $row = $this->db()->select('i.*, e.name AS enquiry_name, e.email AS enquiry_email')->from('admission_enquiry_invites i')
            ->join('enquiry e', 'e.id = i.enquiry_id AND e.fk_branchID = i.fk_branchID', 'inner')
            ->where('i.fk_branchID', $branchID)->where('i.token_hash', hash('sha256', $token))
            ->where('i.application_id IS NULL', null, false)->where('i.expires_at >=', date('Y-m-d H:i:s'))
            ->limit(1)->get()->row_array();
        return $row ?: null;
    }

    /** Link the new draft to the enquiry (single use) and prefill what the form has room for. */
    private function applyInvite(int $branchID, int $id, array $invite): void
    {
        $db = $this->db();
        $db->query('UPDATE admission_enquiry_invites SET application_id = ?, used_at = NOW() WHERE id = ? AND application_id IS NULL', [$id, (int) $invite['id']]);
        if ($db->affected_rows() !== 1) {
            return;
        }
        $app = $db->select('*')->from('admission_applications')->where('id', $id)->limit(1)->get()->row_array();
        $schema = $this->schemaFor($branchID, $app);
        $keys = $this->fieldKeys($schema, (int) $app['class_id']);

        $parts = preg_split('/\s+/', trim((string) $invite['enquiry_name']), 2) ?: [];
        $prefill = array_filter([
            'first_name' => $parts[0] ?? null,
            'last_name' => $parts[1] ?? null,
            'guardian_phone' => $invite['mobile'],
        ], static fn ($v) => $v !== null && $v !== '');
        $email = trim((string) $invite['enquiry_email']);
        foreach (['father_email', 'student_email', 'mother_email'] as $key) {
            if ($email !== '' && isset($keys[$key])) {
                $prefill[$key] = $email;
                break;
            }
        }
        $valid = AdmissionFormSchema::validateValues($schema, array_intersect_key($prefill, $keys), (int) $app['class_id'], true)['values'];
        $db->update('admission_applications', ['enquiry_id' => (int) $invite['enquiry_id'], 'form_data' => $this->encode($valid)] + $this->indexColumns($branchID, $valid), ['id' => $id]);
    }

    /** Interviews as the parent sees them: when / how / where; never marks, panel or remarks. */
    private function publicInterviews(int $applicationID): array
    {
        if (!$this->tableExists('admission_interviews')) {
            return [];
        }
        $label = ['scheduled' => 'Scheduled', 'rescheduled' => 'Rescheduled', 'completed' => 'Completed', 'absent' => 'Absent', 'cancelled' => 'Cancelled'];
        return array_map(static fn (array $r) => [
            'scheduled_at' => $r['scheduled_at'],
            'duration_minutes' => $r['duration_minutes'] !== null ? (int) $r['duration_minutes'] : null,
            'mode' => $r['mode'],
            'venue' => $r['venue'],
            'note' => $r['parent_note'],
            'status' => $r['status'],
            'status_label' => $label[$r['status']] ?? $r['status'],
        ], $this->db()->select('scheduled_at, duration_minutes, mode, venue, parent_note, status')->from('admission_interviews')
            ->where('application_id', $applicationID)->where('status <>', 'cancelled')->order_by('scheduled_at', 'ASC')->get()->result_array());
    }

    /** Entrance exams as the parent sees them: name, date, venue, instructions, appeared / absent; never marks. */
    private function publicExams(int $applicationID): array
    {
        if (!$this->tableExists('admission_entrance_marks')) {
            return [];
        }
        return array_map(static fn (array $r) => [
            'name' => $r['name'],
            'exam_date' => $r['exam_date'],
            'start_time' => $r['start_time'] !== null ? substr((string) $r['start_time'], 0, 5) : null,
            'duration_minutes' => $r['duration_minutes'] !== null ? (int) $r['duration_minutes'] : null,
            'venue' => $r['venue'],
            'instructions' => $r['instructions'],
            'status' => match ($r['result']) {
                'pending' => 'scheduled',
                'absent' => 'absent',
                default => 'appeared',
            },
        ], $this->db()->select('e.name, e.exam_date, e.start_time, e.duration_minutes, e.venue, e.instructions, m.result')->from('admission_entrance_marks m')
            ->join('admission_entrance_exams e', 'e.id = m.exam_id', 'inner')->where('m.application_id', $applicationID)
            ->order_by('e.exam_date', 'ASC')->get()->result_array());
    }

    private function tableExists(string $table): bool
    {
        return (int) $this->db()->query('SELECT COUNT(*) AS c FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table])->row()->c === 1;
    }

    public function schemaFor(int $branchID, array $app): array
    {
        $row = $this->db()->select('schema_json')->from('admission_form_versions')
            ->where('id', (int) $app['form_version_id'])->where('fk_branchID', $branchID)->limit(1)->get()->row_array();
        if (!$row) {
            throw new AdmissionException(500, PLEASE_TRY_AGAIN);
        }
        return $this->forms->resolveOptions($branchID, json_decode((string) $row['schema_json'], true));
    }

    public function fieldKeys(array $schema, int $classID): array
    {
        $keys = [];
        foreach (AdmissionFormSchema::forClass($schema, $classID)['sections'] as $section) {
            foreach ($section['fields'] as $field) {
                $keys[$field['key']] = true;
            }
        }
        return $keys;
    }

    /** Indexed copies of the main answers (search, duplicate checks, lists). */
    public function indexColumns(int $branchID, array $values): array
    {
        $name = trim(trim((string) ($values['first_name'] ?? '')) . ' ' . trim((string) ($values['last_name'] ?? '')));
        $aadhaar = (string) ($values['aadhaar_number'] ?? '');
        $email = $values['student_email'] ?? ($values['father_email'] ?? ($values['mother_email'] ?? null));
        return [
            'student_name' => $name !== '' ? mb_substr($name, 0, 200) : null,
            'dob' => $values['dob'] ?? null,
            'gender' => isset($values['gender']) ? mb_substr((string) $values['gender'], 0, 20) : null,
            'father_name' => isset($values['father_name']) ? mb_substr((string) $values['father_name'], 0, 150) : null,
            'guardian_phone' => $values['guardian_phone'] ?? null,
            'email' => $email !== null ? mb_substr((string) $email, 0, 150) : null,
            'aadhaar_hash' => $aadhaar !== '' ? hash('sha256', $branchID . '|' . $aadhaar) : null,
        ];
    }

    public function history(int $branchID, int $applicationID, ?string $from, string $to, string $action, ?string $message, string $actorType, ?int $actorID, ?array $details = null): void
    {
        $this->db()->insert('admission_status_history', ($details !== null ? ['details' => json_encode($details, JSON_UNESCAPED_UNICODE)] : []) + [
            'fk_branchID' => $branchID,
            'application_id' => $applicationID,
            'from_status' => $from,
            'to_status' => $to,
            'action' => $action,
            'public_message' => $message,
            'actor_type' => $actorType,
            'actor_id' => $actorID,
        ]);
    }

    public function timeline(int $applicationID): array
    {
        $rows = $this->db()->select('to_status, action, public_message, created_at')->from('admission_status_history')
            ->where('application_id', $applicationID)->where('public_message IS NOT NULL', null, false)
            ->order_by('id', 'asc')->get()->result_array();
        return array_map(static fn (array $r) => [
            'status' => $r['to_status'],
            'status_label' => self::STATUS_LABELS[$r['to_status']] ?? $r['to_status'],
            'message' => $r['public_message'],
            'at' => $r['created_at'],
        ], $rows);
    }

    /**
     * Stage-by-stage tracker for the applicant:
     * state = done | current | pending | skipped | action_required | failed
     */
    public function progress(array $app, array $setting): array
    {
        $rank = [
            'draft' => 0, 'submitted' => 1, 'under_review' => 2, 'correction_requested' => 2, 'info_requested' => 2, 'on_hold' => 2,
            'shortlisted' => 3, 'interview_scheduled' => 4, 'exam_scheduled' => 4, 'selected' => 5, 'waiting_list' => 5, 'rejected' => 5,
            'admission_fee_pending' => 6, 'confirmed' => 7, 'withdrawn' => 0,
        ];
        $status = $app['status'];
        $r = $rank[$status] ?? 0;
        $stage = static fn (int $needed) => $r > $needed ? 'done' : ($r === $needed ? 'current' : 'pending');
        $interviewing = !empty($setting['interview_enabled']) || !empty($setting['entrance_exam_enabled']);

        $payment = match ($app['payment_status']) {
            'paid' => 'done',
            'not_required', 'waived' => 'skipped',
            'failed' => 'action_required',
            default => $r >= 1 ? 'action_required' : 'pending',
        };
        $documents = match ($app['document_status']) {
            'verified' => 'done',
            'correction_requested' => 'action_required',
            default => $r >= 1 ? 'current' : 'pending',
        };
        $result = $status === 'rejected' ? 'failed' : ($r >= 5 ? ($status === 'waiting_list' ? 'current' : 'done') : 'pending');
        $resultLabel = match ($status) {
            'selected', 'admission_fee_pending', 'confirmed' => 'Selected',
            'waiting_list' => 'Waiting list',
            'rejected' => 'Not selected',
            default => 'Result',
        };

        return [
            ['key' => 'received', 'label' => 'Application received', 'state' => $r >= 1 ? 'done' : 'pending'],
            ['key' => 'payment', 'label' => 'Application fee', 'state' => $payment],
            ['key' => 'documents', 'label' => 'Document verification', 'state' => $documents],
            ['key' => 'review', 'label' => $status === 'on_hold' ? 'On hold' : 'Under review', 'state' => in_array($status, ['correction_requested', 'info_requested'], true) ? 'action_required' : $stage(2)],
            ['key' => 'shortlisted', 'label' => 'Shortlisted', 'state' => $status === 'rejected' && $r === 5 ? 'skipped' : $stage(3)],
            ['key' => 'interview', 'label' => 'Interview / entrance exam', 'state' => $interviewing ? $stage(4) : 'skipped'],
            ['key' => 'result', 'label' => $resultLabel, 'state' => $result],
            ['key' => 'admission_fee', 'label' => 'Admission fee', 'state' => $status === 'rejected' ? 'skipped' : $stage(6)],
            ['key' => 'confirmed', 'label' => 'Admission confirmed', 'state' => $status === 'confirmed' ? 'done' : 'pending'],
        ];
    }

    /** Also used by the shortlist export (AdmissionShortlistService). */
    public function renderPdf(string $html, string $orientation = 'portrait'): string
    {
        $root = $this->storage->root();
        $fontCache = $root . '_fontcache';
        if (!is_dir($fontCache)) {
            @mkdir($fontCache, 0750, true);
        }
        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('isJavascriptEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->setChroot([$root]);
        $options->setFontCache($fontCache);
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', $orientation);
        $dompdf->render();
        return (string) $dompdf->output();
    }

    private function encode(array $data): string
    {
        return $data === [] ? '{}' : json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @return CI_DB_query_builder */
    /**
     * @return CI_DB_query_builder|CI_DB_mysqli_driver
     */
    private function db()
    {
        return $this->ci->db;
    }
}

/** Validation failure that carries per-field errors (field_key => message). */
final class AdmissionValidationException extends AdmissionException
{
    private array $errors;

    public function __construct(string $message, array $errors)
    {
        parent::__construct(400, $message);
        $this->errors = $errors;
    }

    public function getErrors(): array
    {
        return $this->errors;
    }
}
