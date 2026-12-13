<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/StudentPanelException.php';

/**
 * Student requests: what a student asks the institution for, and how staff
 * answer. One row in student_requests per request; two types hand over to
 * an existing module:
 *
 * - bonafide / transfer / character: staff turn the request into a
 *   certificate request (linkCertificate) and approve / issue it in
 *   Certificate Management. The student's status then follows the
 *   certificate request, and the issued PDF is downloaded through the
 *   student API.
 * - hostel_leave: submit also creates the hostel_leaves row, so wardens
 *   decide it on the existing Hostel > Leave screen; the student's status
 *   follows that row.
 *
 * feedback, grievance and scholarship are decided on student_requests
 * itself (staff endpoints in api/branchapi/StudentRequests).
 *
 * Statuses shown to the student:
 *   pending -> in_review -> approved -> issued     certificates
 *   pending -> in_review -> approved               scholarship, hostel_leave
 *   pending -> in_review -> resolved               feedback, grievance
 *   pending | in_review -> rejected                any type
 *   pending -> cancelled                           by the student
 */
class StudentRequestService
{
    public const MAX_FILES = 3;
    public const MAX_FILE_BYTES = 5242880;
    public const MAX_TEXT = 1000;

    private const CERTIFICATE_CODES = ['bonafide' => 'BONAFIDE', 'transfer' => 'TC', 'character' => 'CHARACTER'];
    private const MIME_EXT = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];
    private const FINAL = ['issued', 'resolved', 'rejected', 'cancelled'];

    private StudentRequestModel $model;
    private CI_DB_query_builder $db;
    private string $storageRoot;

    public function __construct(StudentRequestModel $model, CI_DB_query_builder $db, string $storageRoot)
    {
        $this->model = $model;
        $this->db = $db;
        $this->storageRoot = rtrim($storageRoot, '/\\') . '/';
    }

    // ==================================================================
    // Student side
    // ==================================================================

    /**
     * @param array{student_id:int,branch_id:int,session_id:int} $s
     * @return list<array<string,mixed>>
     */
    public function options(array $s): array
    {
        $out = [];
        foreach ($this->model->typeSettings($s['branch_id']) as $type => $setting) {
            if (!$setting['enabled'] || !$this->typeAvailable($s, $type)) {
                continue;
            }
            $out[] = [
                'type'       => $type,
                'categories' => $type === 'scholarship' ? [] : $this->model->categories($s['branch_id'], $type),
                'fee'        => $setting['fee'],
                'note'       => $setting['note'],
            ];
        }

        return $out;
    }

    /**
     * @param array{student_id:int,branch_id:int,session_id:int} $s
     * @return array{rows:list<array<string,mixed>>,total:int}
     */
    public function listForStudent(array $s, ?string $typeCsv, int $offset, int $limit): array
    {
        $types = $this->parseTypes($typeCsv);
        $result = $this->model->listForStudent($s['branch_id'], $s['student_id'], $types, $offset, $limit);
        $rows = $this->withLiveStatus($s['branch_id'], $result['rows']);

        return ['rows' => array_map(fn (array $r): array => $this->present($r), $rows), 'total' => $result['total']];
    }

    /**
     * @param array{student_id:int,branch_id:int,session_id:int} $s
     * @param array<string,mixed> $in
     * @return array<string,mixed> the new request, as one list row
     */
    public function submit(array $s, array $in): array
    {
        $type = is_string($in['type'] ?? null) ? $in['type'] : '';
        if (!in_array($type, StudentRequestModel::TYPES, true)) {
            throw StudentPanelException::invalid('type must be one of: ' . implode(', ', StudentRequestModel::TYPES) . '.');
        }
        $settings = $this->model->typeSettings($s['branch_id'])[$type];
        if (!$settings['enabled'] || !$this->typeAvailable($s, $type)) {
            throw StudentPanelException::invalid('This request is not available online. Please contact the office.');
        }

        $message = $this->text($in['message'] ?? null, 'message', true);
        $row = [
            'fk_branchID' => $s['branch_id'],
            'student_id'  => $s['student_id'],
            'session_id'  => $s['session_id'],
            'type'        => $type,
            'message'     => $message,
            'status'      => 'pending',
        ];

        $categories = $type === 'scholarship' ? [] : $this->model->categories($s['branch_id'], $type);
        if ($categories !== []) {
            $categoryId = $this->positiveInt($in['category_id'] ?? null);
            $match = array_values(array_filter($categories, static fn (array $c): bool => $c['id'] === $categoryId));
            if ($categoryId === null || $match === []) {
                throw StudentPanelException::invalid('Please choose a category from the list.');
            }
            $row['category_id'] = $categoryId;
            $row['category_name'] = $match[0]['name'];
        }

        $files = $this->files($s, $in['files'] ?? null);
        if ($files !== []) {
            $row['files'] = json_encode($files);
        }

        if ($type === 'feedback') {
            $rating = $this->positiveInt($in['rating'] ?? null);
            if ($rating === null || $rating > 5) {
                throw StudentPanelException::invalid('rating must be a whole number from 1 to 5.');
            }
            $row['rating'] = $rating;
        }

        if ($type === 'scholarship') {
            $opening = $this->openingForStudent($s, $this->positiveInt($in['ref_id'] ?? null));
            $row['ref_id'] = (int) $opening['id'];
            $row['category_name'] = mb_substr((string) $opening['name'], 0, 150);
        }

        $allocation = null;
        if ($type === 'hostel_leave') {
            [$from, $to] = $this->leaveDates($in['from_date'] ?? null, $in['to_date'] ?? null);
            $allocation = $this->model->activeAllocation($s['branch_id'], $s['student_id']);
            if ($allocation === null) {
                throw StudentPanelException::invalid('You do not have a hostel room, so hostel leave cannot be requested.');
            }
            if ($this->model->hostelLeaveOverlaps($s['branch_id'], $s['student_id'], $from, $to)) {
                throw StudentPanelException::invalid('You already have a hostel leave for some of these days.');
            }
            $row['from_date'] = $from;
            $row['to_date'] = $to;
        }

        $id = $this->insertRequest($row, $allocation);

        $created = $this->model->findForStudent($s['branch_id'], $s['student_id'], $id);

        return $this->present($this->withLiveStatus($s['branch_id'], [$created])[0]);
    }

    /**
     * Stores one attachment privately (not on the public image server) and
     * returns the stored name to send in submit.files.
     *
     * @param array{student_id:int,branch_id:int,session_id:int} $s
     * @param array<string,mixed>|null $file one $_FILES entry
     */
    public function storeUpload(array $s, string $schema, ?array $file): string
    {
        if ($file === null || !isset($file['error']) || is_array($file['error'])) {
            throw StudentPanelException::invalid('Please choose a file (form field "file").');
        }
        if ((int) $file['error'] === UPLOAD_ERR_INI_SIZE || (int) $file['error'] === UPLOAD_ERR_FORM_SIZE) {
            throw StudentPanelException::invalid('The file is larger than 5 MB.');
        }
        if ((int) $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            throw StudentPanelException::invalid('The file could not be uploaded. Please try again.');
        }
        $size = (int) filesize((string) $file['tmp_name']);
        if ($size <= 0 || $size > self::MAX_FILE_BYTES) {
            throw StudentPanelException::invalid('The file must be a JPG, PNG or PDF of at most 5 MB.');
        }
        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file((string) $file['tmp_name']);
        if (!isset(self::MIME_EXT[$mime])) {
            throw StudentPanelException::invalid('Only JPG, PNG and PDF files are accepted.');
        }

        $dir = $this->studentDir($schema, $s['branch_id'], $s['student_id']);
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create the student request upload folder ' . $dir);
        }
        $name = time() . '_' . bin2hex(random_bytes(6)) . '.' . self::MIME_EXT[$mime];
        if (!move_uploaded_file((string) $file['tmp_name'], $dir . $name)) {
            throw new RuntimeException('Cannot store the uploaded student request file.');
        }

        return $name;
    }

    /**
     * @param array{student_id:int,branch_id:int,session_id:int} $s
     */
    public function cancel(array $s, int $id): array
    {
        $row = $this->model->findForStudent($s['branch_id'], $s['student_id'], $id);
        if ($row === null) {
            throw StudentPanelException::notFound();
        }
        $row = $this->withLiveStatus($s['branch_id'], [$row])[0];
        if (!$this->canCancel($row)) {
            throw StudentPanelException::invalid('Only a pending request can be cancelled.');
        }

        $this->db->trans_start();
        $done = $this->model->updateIfStatus($s['branch_id'], $id, 'pending', ['status' => 'cancelled', 'decided_by' => $s['student_id'], 'decided_by_type' => 'student', 'decided_at' => date('Y-m-d H:i:s')]);
        if ($done && $row['type'] === 'hostel_leave' && !empty($row['hostel_leave_id'])) {
            $done = $this->model->cancelHostelLeave($s['branch_id'], (int) $row['hostel_leave_id']);
        }
        if (!$done) {
            $this->db->trans_rollback();
            $this->db->trans_complete();
            throw StudentPanelException::invalid('Only a pending request can be cancelled.');
        }
        $this->db->trans_complete();

        return $this->present($this->withLiveStatus($s['branch_id'], [$this->model->findForStudent($s['branch_id'], $s['student_id'], $id)])[0]);
    }

    /**
     * The issued certificate id behind a request the student may download.
     *
     * @param array{student_id:int,branch_id:int,session_id:int} $s
     */
    public function downloadableCertificateId(array $s, int $id): int
    {
        $row = $this->model->findForStudent($s['branch_id'], $s['student_id'], $id);
        if ($row === null) {
            throw StudentPanelException::notFound();
        }
        $row = $this->withLiveStatus($s['branch_id'], [$row])[0];
        if (!$this->canDownload($row)) {
            throw StudentPanelException::invalid('This certificate is not ready to download.');
        }

        return (int) $row['_cert']['issued_id'];
    }

    // ==================================================================
    // Staff side
    // ==================================================================

    /**
     * @param array<string,string> $filters
     * @return array{rows:list<array<string,mixed>>,total:int}
     */
    public function listForStaff(int $branchId, array $filters, int $offset, int $limit): array
    {
        foreach (['type' => StudentRequestModel::TYPES, 'status' => ['pending', 'in_review', 'approved', 'issued', 'resolved', 'rejected', 'cancelled']] as $key => $allowed) {
            if (!empty($filters[$key]) && array_diff(explode(',', $filters[$key]), $allowed) !== []) {
                throw StudentPanelException::invalid($key . ' must be one or more of: ' . implode(', ', $allowed) . '.');
            }
        }
        foreach (['from_date', 'to_date'] as $key) {
            if (!empty($filters[$key]) && !$this->isDate($filters[$key])) {
                throw StudentPanelException::invalid($key . ' must be a date (YYYY-MM-DD).');
            }
        }
        $result = $this->model->listForStaff($branchId, $filters, $offset, $limit);
        $rows = $this->withLiveStatus($branchId, $result['rows']);

        return ['rows' => array_map(fn (array $r): array => $this->presentForStaff($r), $rows), 'total' => $result['total']];
    }

    /**
     * @return array<string,mixed>
     */
    public function detailForStaff(int $branchId, int $id): array
    {
        $row = $this->model->find($branchId, $id);
        if ($row === null) {
            throw StudentPanelException::notFound();
        }
        $row = $this->withLiveStatus($branchId, [$row])[0];
        $out = $this->presentForStaff($row);
        $out['student'] = $this->model->studentSummary($branchId, (int) $row['student_id'], (int) $row['session_id']);
        foreach (['student_name' => 'name', 'admission_no' => 'admission_no', 'class' => 'class', 'section' => 'section'] as $key => $from) {
            $out[$key] = $out['student'][$from] ?? null;
        }
        $out['allowed_status'] = $this->staffTransitions($row);
        $out['can_link_certificate'] = $this->canLinkCertificate($row);
        if ($row['type'] === 'scholarship' && !empty($row['ref_id'])) {
            $out['scholarship'] = $this->model->opening($branchId, (int) $row['ref_id']);
        }

        return $out;
    }

    /**
     * Staff answer: status (where this module owns it), reply for the
     * student, internal note, assignee, and for scholarships the amount and
     * credit date.
     *
     * @param array{id:int,type:string} $user
     * @param array<string,mixed> $in
     * @return array<string,mixed>
     */
    public function updateByStaff(int $branchId, array $user, int $id, array $in): array
    {
        $this->db->trans_start();
        $row = $this->model->find($branchId, $id, true);
        if ($row === null) {
            $this->db->trans_complete();
            throw StudentPanelException::notFound();
        }
        $row = $this->withLiveStatus($branchId, [$row])[0];
        $fields = [];

        if (array_key_exists('status', $in) && $in['status'] !== $row['status']) {
            $status = is_string($in['status']) ? $in['status'] : '';
            if (!in_array($status, $this->staffTransitions($row), true)) {
                $this->db->trans_complete();
                throw StudentPanelException::invalid($this->transitionError($row, $status));
            }
            $fields['status'] = $status;
            if (in_array($status, ['approved', 'resolved', 'rejected'], true)) {
                $fields += ['decided_by' => $user['id'], 'decided_by_type' => $user['type'], 'decided_at' => date('Y-m-d H:i:s')];
            }
        }
        foreach (['reply', 'internal_note'] as $key) {
            if (array_key_exists($key, $in)) {
                $fields[$key] = $in[$key] === null || $in[$key] === '' ? null : $this->text($in[$key], $key, false);
            }
        }
        if (array_key_exists('assigned_to', $in)) {
            $staffId = $in['assigned_to'] === null ? null : $this->positiveInt($in['assigned_to']);
            if ($in['assigned_to'] !== null && ($staffId === null || $this->db->select('id')->from('staff')->where('id', $staffId)->where('fk_branchID', $branchId)->get()->num_rows() === 0)) {
                $this->db->trans_complete();
                throw StudentPanelException::invalid('assigned_to must be a staff member of this branch.');
            }
            $fields['assigned_to'] = $staffId;
        }
        if (array_key_exists('amount', $in) || array_key_exists('credited_on', $in)) {
            $finalStatus = $fields['status'] ?? $row['status'];
            if ($row['type'] !== 'scholarship' || $finalStatus !== 'approved') {
                $this->db->trans_complete();
                throw StudentPanelException::invalid('amount and credited_on can be set only on an approved scholarship.');
            }
            if (array_key_exists('amount', $in)) {
                if ($in['amount'] !== null && (!is_numeric($in['amount']) || (float) $in['amount'] < 0 || (float) $in['amount'] > 9999999999)) {
                    $this->db->trans_complete();
                    throw StudentPanelException::invalid('amount must be a positive number in rupees.');
                }
                $fields['amount'] = $in['amount'] === null ? null : round((float) $in['amount'], 2);
            }
            if (array_key_exists('credited_on', $in)) {
                if ($in['credited_on'] !== null && !$this->isDate((string) $in['credited_on'])) {
                    $this->db->trans_complete();
                    throw StudentPanelException::invalid('credited_on must be a date (YYYY-MM-DD).');
                }
                $fields['credited_on'] = $in['credited_on'];
            }
        }
        if ($fields === []) {
            $this->db->trans_complete();
            throw StudentPanelException::invalid('Nothing to change. Send status, reply, internal_note, assigned_to, amount or credited_on.');
        }

        $this->model->update($branchId, $id, $fields);
        $this->db->trans_complete();

        return $this->detailForStaff($branchId, $id);
    }

    /**
     * Turns a certificate request from a student into a Certificate
     * Management request (draft, or submitted for approval with submit:true)
     * and links the two. $generate is CertificateService::generate bound to
     * the staff user, so certificate permissions and validation apply as on
     * the certificate screens.
     *
     * @param array<string,mixed> $in {template_id?, request_data?, submit?}
     * @param callable(array):array $generate
     * @return array<string,mixed>
     */
    public function linkCertificate(int $branchId, int $id, array $in, callable $generate): array
    {
        $row = $this->model->find($branchId, $id);
        if ($row === null) {
            throw StudentPanelException::notFound();
        }
        $row = $this->withLiveStatus($branchId, [$row])[0];
        if (!$this->canLinkCertificate($row)) {
            throw StudentPanelException::invalid('A certificate can be prepared only for a pending or in-review certificate request that has none yet.');
        }
        $typeId = $this->certificateTypeId($branchId, self::CERTIFICATE_CODES[$row['type']]);
        if ($typeId === null) {
            throw StudentPanelException::invalid('The certificate type for this request is not set up in Certificate Management.');
        }

        $requestData = is_array($in['request_data'] ?? null) ? $in['request_data'] : [];
        if ($row['type'] === 'bonafide' && !isset($requestData['purpose'])) {
            $requestData['purpose'] = mb_substr((string) ($row['category_name'] ?: $row['message']), 0, 150);
        }
        if ($row['type'] === 'transfer') {
            $requestData += ['reason_for_leaving' => mb_substr((string) ($row['category_name'] ?: $row['message']), 0, 200), 'application_date' => substr((string) $row['created_at'], 0, 10)];
        }
        $input = [
            'certificate_type_id' => $typeId,
            'entity_id'           => (int) $row['student_id'],
            'academic_session_id' => (int) $row['session_id'],
            'request_data'        => $requestData,
            'remarks'             => 'Student request ' . $row['request_no'],
            'submit'              => ($in['submit'] ?? false) === true,
        ];
        if (!empty($in['template_id'])) {
            $input['template_id'] = (int) $in['template_id'];
        }

        $certificate = $generate($input);

        $this->model->update($branchId, $id, ['certificate_request_id' => (int) $certificate['id'], 'status' => 'in_review']);
        $detail = $this->detailForStaff($branchId, $id);
        $detail['certificate_request'] = $certificate;

        return $detail;
    }

    /**
     * @return array{bytes:string,mime:string,name:string}
     */
    public function fileForStaff(int $branchId, string $schema, int $id, string $name): array
    {
        $row = $this->model->find($branchId, $id);
        $files = $row !== null ? (array) json_decode((string) $row['files'], true) : [];
        if ($row === null || !in_array($name, $files, true)) {
            throw StudentPanelException::notFound();
        }
        $path = $this->studentDir($schema, $branchId, (int) $row['student_id']) . $name;
        if (!is_file($path)) {
            throw StudentPanelException::notFound();
        }
        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($path);

        return ['bytes' => (string) file_get_contents($path), 'mime' => isset(self::MIME_EXT[$mime]) ? $mime : 'application/octet-stream', 'name' => $name];
    }

    /**
     * @return array<string,mixed>
     */
    public function settings(int $branchId): array
    {
        $types = array_values(array_map(static function (array $t): array {
            unset($t['branch_row']);

            return $t;
        }, $this->model->typeSettings($branchId)));
        $rows = $this->model->categoryRows($branchId);
        $categories = [];
        foreach (['bonafide', 'transfer', 'character', 'feedback'] as $type) {
            $own = array_values(array_filter($rows, static fn (array $r): bool => $r['type'] === $type && (int) $r['fk_branchID'] === $branchId));
            $list = $own !== [] ? $own : array_values(array_filter($rows, static fn (array $r): bool => $r['type'] === $type && (int) $r['fk_branchID'] === 0));
            $categories[$type] = [
                'source' => $own !== [] ? 'branch' : 'system',
                'items'  => array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'name' => $r['name'], 'sort_order' => (int) $r['sort_order'], 'status' => $r['status'], 'editable' => (int) $r['fk_branchID'] === $branchId], $list),
            ];
        }
        $categories['grievance'] = ['source' => 'complaint_type', 'items' => $this->model->categories($branchId, 'grievance')];
        $categories['hostel_leave'] = ['source' => 'hostel_leave_types', 'items' => $this->model->categories($branchId, 'hostel_leave', false)];

        return ['types' => $types, 'categories' => $categories];
    }

    /**
     * @param array<string,mixed> $in {type, enabled, fee?, note?}
     */
    public function saveType(int $branchId, int $userId, array $in): array
    {
        $type = is_string($in['type'] ?? null) ? $in['type'] : '';
        if (!in_array($type, StudentRequestModel::TYPES, true)) {
            throw StudentPanelException::invalid('type must be one of: ' . implode(', ', StudentRequestModel::TYPES) . '.');
        }
        if (!is_bool($in['enabled'] ?? null)) {
            throw StudentPanelException::invalid('enabled must be true or false.');
        }
        $fee = $in['fee'] ?? 0;
        if (!is_numeric($fee) || (float) $fee < 0 || (float) $fee > 99999999) {
            throw StudentPanelException::invalid('fee must be 0 or a positive amount in rupees.');
        }
        $note = ($in['note'] ?? null) === null || $in['note'] === '' ? null : $this->text($in['note'], 'note', false, 300);
        $this->model->saveTypeSetting($branchId, $type, $in['enabled'], round((float) $fee, 2), $note, $userId);

        return $this->settings($branchId);
    }

    /**
     * Adds (no id) or edits (id) a branch category. The first change for a
     * type copies the system list into the branch so nothing disappears.
     *
     * @param array<string,mixed> $in {id?, type, name, sort_order?, status?}
     */
    public function saveCategory(int $branchId, int $userId, array $in): array
    {
        $type = is_string($in['type'] ?? null) ? $in['type'] : '';
        if (!in_array($type, ['bonafide', 'transfer', 'character', 'feedback'], true)) {
            throw StudentPanelException::invalid('type must be bonafide, transfer, character or feedback. Grievance categories are the Front Office complaint types, and hostel leave categories are the hostel leave types.');
        }
        $name = $this->text($in['name'] ?? null, 'name', true, 150);
        $sort = isset($in['sort_order']) ? $this->positiveInt($in['sort_order']) : 100;
        $status = $in['status'] ?? 'active';
        if ($sort === null || $sort > 65535 || !in_array($status, ['active', 'inactive'], true)) {
            throw StudentPanelException::invalid('sort_order must be a whole number and status active or inactive.');
        }

        $this->db->trans_start();
        $id = $this->positiveInt($in['id'] ?? null);
        if ($id !== null) {
            $existing = $this->model->categoryRow($branchId, $id);
            if ($existing === null) {
                // A system row: copy the system list, then edit the branch copy of it.
                $system = $this->model->categoryRow(0, $id);
                if ($system === null || $system['type'] !== $type) {
                    $this->db->trans_complete();
                    throw StudentPanelException::notFound();
                }
                $this->model->copySystemCategories($branchId, $type, $userId);
                $copies = array_values(array_filter($this->model->categoryRows($branchId), static fn (array $r): bool => (int) $r['fk_branchID'] === $branchId && $r['type'] === $type && $r['name'] === $system['name']));
                $id = $copies !== [] ? (int) $copies[0]['id'] : null;
                $existing = $id !== null ? $this->model->categoryRow($branchId, $id) : null;
            }
            if ($existing === null || $existing['type'] !== $type) {
                $this->db->trans_complete();
                throw StudentPanelException::notFound();
            }
        } else {
            $this->model->copySystemCategories($branchId, $type, $userId);
        }
        if ($this->model->categoryNameTaken($branchId, $type, $name, (int) $id)) {
            $this->db->trans_complete();
            throw StudentPanelException::invalid('A category with this name already exists.');
        }
        $fields = ['name' => $name, 'sort_order' => $sort, 'status' => $status];
        if ($id !== null) {
            $this->model->updateCategory($branchId, $id, $fields);
        } else {
            $this->model->insertCategory($fields + ['fk_branchID' => $branchId, 'type' => $type, 'created_by' => $userId]);
        }
        $this->db->trans_complete();

        return $this->settings($branchId);
    }

    // ==================================================================
    // Status and presentation
    // ==================================================================

    /**
     * Adds the live status from the linked module (certificate request /
     * hostel leave) as `status` and keeps student_requests.status in step,
     * so the open-request guard and the staff filters stay accurate.
     *
     * @param list<array<string,mixed>> $rows
     * @return list<array<string,mixed>>
     */
    private function withLiveStatus(int $branchId, array $rows): array
    {
        $certIds = [];
        $leaveIds = [];
        foreach ($rows as $row) {
            if (!empty($row['certificate_request_id'])) {
                $certIds[] = (int) $row['certificate_request_id'];
            }
            if (!empty($row['hostel_leave_id'])) {
                $leaveIds[] = (int) $row['hostel_leave_id'];
            }
        }
        $certs = $this->model->certificateStates($branchId, $certIds);
        $leaves = $this->model->hostelLeaveStates($branchId, $leaveIds);

        foreach ($rows as &$row) {
            $live = $row['status'];
            $row['_cert'] = null;
            $row['_leave'] = null;
            if (!empty($row['certificate_request_id']) && isset($certs[(int) $row['certificate_request_id']])) {
                $cert = $certs[(int) $row['certificate_request_id']];
                $row['_cert'] = $cert;
                $live = $this->certificateStatus($cert);
            } elseif (!empty($row['hostel_leave_id']) && isset($leaves[(int) $row['hostel_leave_id']])) {
                $leave = $leaves[(int) $row['hostel_leave_id']];
                $row['_leave'] = $leave;
                $live = ['pending' => 'pending', 'approved' => 'approved', 'returned' => 'approved', 'overdue' => 'approved', 'rejected' => 'rejected', 'cancelled' => 'cancelled'][$leave['status']] ?? $row['status'];
            }
            if ($live !== $row['status']) {
                $this->model->update($branchId, (int) $row['id'], ['status' => $live]);
                $row['status'] = $live;
                $row['updated_at'] = date('Y-m-d H:i:s');
            }
        }
        unset($row);

        return $rows;
    }

    /**
     * @param array{status:string,issued_id:?int,issued_status:?string} $cert
     */
    private function certificateStatus(array $cert): string
    {
        switch ($cert['status']) {
            case 'approved':
                return 'approved';
            case 'issued':
                return $cert['issued_status'] === 'revoked' ? 'rejected' : 'issued';
            case 'rejected':
            case 'cancelled':
            case 'revoked':
                return 'rejected';
            default: // draft, pending_approval, returned
                return 'in_review';
        }
    }

    private function canCancel(array $row): bool
    {
        return $row['status'] === 'pending' && empty($row['certificate_request_id']);
    }

    private function canDownload(array $row): bool
    {
        return in_array($row['type'], StudentRequestModel::CERTIFICATE_TYPES, true)
            && $row['status'] === 'issued'
            && !empty($row['_cert']['issued_id'])
            && $row['_cert']['issued_status'] === 'issued';
    }

    private function canLinkCertificate(array $row): bool
    {
        return in_array($row['type'], StudentRequestModel::CERTIFICATE_TYPES, true)
            && empty($row['certificate_request_id'])
            && in_array($row['status'], ['pending', 'in_review'], true);
    }

    /**
     * Statuses staff may set here. Certificates move on in Certificate
     * Management once linked, and hostel leave on the hostel leave screen.
     *
     * @return list<string>
     */
    private function staffTransitions(array $row): array
    {
        if (in_array($row['status'], self::FINAL, true) || $row['type'] === 'hostel_leave' || !empty($row['certificate_request_id'])) {
            return [];
        }
        $next = [
            'pending'   => ['in_review', 'rejected'],
            'in_review' => ['rejected'],
            'approved'  => [],
        ][$row['status']] ?? [];
        if ($row['type'] === 'scholarship' && in_array($row['status'], ['pending', 'in_review'], true)) {
            $next[] = 'approved';
        }
        if (in_array($row['type'], ['feedback', 'grievance'], true) && in_array($row['status'], ['pending', 'in_review'], true)) {
            $next[] = 'resolved';
        }

        return array_values(array_unique($next));
    }

    private function transitionError(array $row, string $status): string
    {
        if ($row['type'] === 'hostel_leave') {
            return 'Hostel leave is approved or rejected on the Hostel > Leave screen.';
        }
        if (!empty($row['certificate_request_id'])) {
            return 'This request is now in Certificate Management; approve, reject or issue it there.';
        }
        if (in_array($row['type'], StudentRequestModel::CERTIFICATE_TYPES, true) && in_array($status, ['approved', 'issued'], true)) {
            return 'Prepare the certificate first (link-certificate); it is approved and issued in Certificate Management.';
        }
        $allowed = $this->staffTransitions($row);

        return $allowed === []
            ? sprintf('A %s request cannot change status any more.', $row['status'])
            : sprintf('From %s the status can change to: %s.', $row['status'], implode(', ', $allowed));
    }

    /**
     * One row as the student sees it (no internal note, no assignee).
     *
     * @return array<string,mixed>
     */
    private function present(array $row): array
    {
        $reply = $row['reply'];
        if (($reply === null || $reply === '') && $row['_leave'] !== null && !empty($row['_leave']['remarks'])) {
            $reply = $row['_leave']['remarks'];
        }

        return [
            'id'           => (int) $row['id'],
            'request_no'   => $row['request_no'],
            'type'         => $row['type'],
            'category'     => $row['category_name'],
            'message'      => $row['message'],
            'files'        => $row['files'] !== null ? array_values((array) json_decode((string) $row['files'], true)) : [],
            'rating'       => $row['rating'] !== null ? (int) $row['rating'] : null,
            'ref_id'       => $row['ref_id'] !== null ? (int) $row['ref_id'] : null,
            'from_date'    => $row['from_date'],
            'to_date'      => $row['to_date'],
            'status'       => $row['status'],
            'reply'        => $reply,
            'can_cancel'   => $this->canCancel($row),
            'can_download' => $this->canDownload($row),
            'created_at'   => $row['created_at'],
            'updated_at'   => $row['updated_at'],
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function presentForStaff(array $row): array
    {
        $out = $this->present($row);
        unset($out['can_cancel'], $out['can_download']);
        $out['reply'] = $row['reply'];

        return $out + [
            'student_id'             => (int) $row['student_id'],
            'student_name'           => $row['student_name'] ?? null,
            'admission_no'           => $row['admission_no'] ?? null,
            'class'                  => $row['class'] ?? null,
            'section'                => $row['section'] ?? null,
            'session_id'             => (int) $row['session_id'],
            'internal_note'          => $row['internal_note'],
            'assigned_to'            => $row['assigned_to'] !== null ? (int) $row['assigned_to'] : null,
            'certificate_request_id' => $row['certificate_request_id'] !== null ? (int) $row['certificate_request_id'] : null,
            'certificate_status'     => $row['_cert']['status'] ?? null,
            'hostel_leave_id'        => $row['hostel_leave_id'] !== null ? (int) $row['hostel_leave_id'] : null,
            'hostel_leave_status'    => $row['_leave']['status'] ?? null,
            'amount'                 => $row['amount'] !== null ? (float) $row['amount'] : null,
            'credited_on'            => $row['credited_on'],
            'decided_at'             => $row['decided_at'],
        ];
    }

    // ==================================================================
    // Helpers
    // ==================================================================

    /**
     * Whether a type can be offered to this student at all.
     *
     * @param array{student_id:int,branch_id:int,session_id:int} $s
     */
    private function typeAvailable(array $s, string $type): bool
    {
        if ($type === 'hostel_leave') {
            return $this->model->hasTable('hostel_leaves') && $this->model->activeAllocation($s['branch_id'], $s['student_id']) !== null && $this->model->categories($s['branch_id'], 'hostel_leave') !== [];
        }
        if ($type === 'grievance') {
            return $this->model->categories($s['branch_id'], 'grievance') !== [];
        }

        return true;
    }

    /**
     * @param array<string,mixed>|null $allocation
     */
    private function insertRequest(array $row, ?array $allocation): int
    {
        $debug = $this->db->db_debug;
        $this->db->db_debug = false;
        try {
            $this->db->trans_begin();
            if ($allocation !== null) {
                $leaveId = $this->model->insertHostelLeave([
                    'fk_branchID'   => $row['fk_branchID'],
                    'student_id'    => $row['student_id'],
                    'allocation_id' => (int) $allocation['id'],
                    'leave_type_id' => $row['category_id'],
                    'from_date'     => $row['from_date'],
                    'to_date'       => $row['to_date'],
                    'reason'        => mb_substr($row['message'], 0, 500),
                    'status'        => 'pending',
                ]);
                if ($leaveId <= 0) {
                    throw new RuntimeException('hostel_leaves insert failed: ' . json_encode($this->db->error()));
                }
                $row['hostel_leave_id'] = $leaveId;
            }
            $id = $this->model->insert($row);
            if ($id <= 0) {
                $error = $this->db->error();
                $this->db->trans_rollback();
                if ((int) ($error['code'] ?? 0) === 1062) {
                    throw StudentPanelException::invalid('You already have a request in progress.');
                }
                throw new RuntimeException('student_requests insert failed: ' . json_encode($error));
            }
            $this->db->trans_commit();

            return $id;
        } catch (Throwable $throwable) {
            $this->db->trans_rollback();
            // mysqli may throw instead of returning false (PHP 8.1+ report mode); 1062 = the open_key guard.
            if ($throwable instanceof mysqli_sql_exception && $throwable->getCode() === 1062) {
                throw StudentPanelException::invalid('You already have a request in progress.');
            }
            throw $throwable;
        } finally {
            $this->db->db_debug = $debug;
        }
    }

    /**
     * @param array{student_id:int,branch_id:int,session_id:int} $s
     * @return array<string,mixed>
     */
    private function openingForStudent(array $s, ?int $id): array
    {
        if ($id === null) {
            throw StudentPanelException::invalid('ref_id (the scholarship id) is required.');
        }
        $opening = $this->model->opening($s['branch_id'], $id);
        if ($opening === null || $opening['status'] !== 'open' || !$this->classAllowed($opening['class_ids'], $this->model->studentClassId($s['student_id'], $s['session_id']))) {
            throw StudentPanelException::invalid('This scholarship is not open for you.');
        }
        if ($this->model->scholarshipGranted($s['branch_id'], $s['student_id'], (int) $opening['id'])) {
            throw StudentPanelException::invalid('You have already been granted this scholarship.');
        }
        if ($opening['last_date'] !== null && $opening['last_date'] < date('Y-m-d')) {
            throw StudentPanelException::invalid('The last date to apply for this scholarship has passed.');
        }

        return $opening;
    }

    private function classAllowed(?string $classIdsJson, ?int $classId): bool
    {
        if ($classIdsJson === null || $classIdsJson === '') {
            return true;
        }
        $ids = array_map('intval', (array) json_decode($classIdsJson, true));

        return $ids === [] || ($classId !== null && in_array($classId, $ids, true));
    }

    /**
     * @return array{0:string,1:string}
     */
    private function leaveDates($from, $to): array
    {
        if (!is_string($from) || !is_string($to) || !$this->isDate($from) || !$this->isDate($to)) {
            throw StudentPanelException::invalid('from_date and to_date are required (YYYY-MM-DD).');
        }
        if ($to < $from) {
            throw StudentPanelException::invalid('to_date cannot be before from_date.');
        }
        if ($from < date('Y-m-d')) {
            throw StudentPanelException::invalid('Leave cannot start in the past.');
        }

        return [$from, $to];
    }

    /**
     * @param array{student_id:int,branch_id:int,session_id:int} $s
     * @return list<string>
     */
    private function files(array $s, $files): array
    {
        if ($files === null || $files === []) {
            return [];
        }
        if (!is_array($files) || !array_is_list($files) || count($files) > self::MAX_FILES) {
            throw StudentPanelException::invalid('files must be a list of at most ' . self::MAX_FILES . ' names returned by uploadfile.');
        }
        $schema = (string) $this->db->database;
        foreach ($files as $name) {
            if (!is_string($name) || !preg_match('/^\d{9,11}_[a-f0-9]{12}\.(jpg|png|pdf)$/', $name) || !is_file($this->studentDir($schema, $s['branch_id'], $s['student_id']) . $name)) {
                throw StudentPanelException::invalid('Unknown file in files. Upload it again with uploadfile.');
            }
        }

        return array_values(array_unique($files));
    }

    private function studentDir(string $schema, int $branchId, int $studentId): string
    {
        return $this->storageRoot . preg_replace('/[^A-Za-z0-9_\-]/', '', $schema) . '/' . $branchId . '/' . $studentId . '/';
    }

    private function certificateTypeId(int $branchId, string $code): ?int
    {
        if (!$this->model->hasTable('certificate_types')) {
            return null;
        }
        $row = $this->db->select('id')->from('certificate_types')->where('code', $code)->where_in('fk_branchID', [0, $branchId])
            ->where('status', 'active')->order_by('fk_branchID', 'DESC')->limit(1)->get()->row_array();

        return $row ? (int) $row['id'] : null;
    }

    /**
     * @return list<string>
     */
    private function parseTypes(?string $csv): array
    {
        if ($csv === null || trim($csv) === '') {
            return [];
        }
        $types = array_values(array_unique(array_map('trim', explode(',', $csv))));
        if (array_diff($types, StudentRequestModel::TYPES) !== []) {
            throw StudentPanelException::invalid('type must be one or more of: ' . implode(', ', StudentRequestModel::TYPES) . '.');
        }

        return $types;
    }

    private function text($value, string $field, bool $required, int $max = self::MAX_TEXT): string
    {
        $text = is_string($value) ? trim(str_replace("\0", '', $value)) : '';
        if ($text === '') {
            throw StudentPanelException::invalid($required ? $field . ' is required.' : $field . ' must be text.');
        }
        if (!mb_check_encoding($text, 'UTF-8')) {
            throw StudentPanelException::invalid($field . ' contains invalid characters.');
        }
        if (mb_strlen($text) > $max) {
            throw StudentPanelException::invalid(sprintf('%s can be at most %d characters.', $field, $max));
        }

        return $text;
    }

    private function positiveInt($value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (is_string($value) && ctype_digit($value) && (int) $value > 0) {
            return (int) $value;
        }

        return null;
    }

    private function isDate(string $value): bool
    {
        $date = DateTime::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
