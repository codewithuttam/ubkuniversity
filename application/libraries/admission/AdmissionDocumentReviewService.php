<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/AdmissionException.php';
require_once __DIR__ . '/AdmissionFormSchema.php';
require_once __DIR__ . '/AdmissionApplicationService.php';
require_once __DIR__ . '/AdmissionReviewService.php';

/**
 * Phase 6 document verification (school side). Each uploaded document is
 * verified / rejected (with a remark the parent sees) / reset to pending;
 * the application's document_status is then recalculated from all its
 * documents. Optionally the rejected documents go straight back to the
 * parent as a correction request (AdmissionReviewService "correction").
 */
final class AdmissionDocumentReviewService
{
    private const STATUSES = ['verified', 'rejected', 'pending'];
    /** Documents can be reviewed while the application is still in progress. */
    private const REVIEWABLE = ['submitted', 'under_review', 'correction_requested', 'info_requested', 'on_hold', 'shortlisted', 'interview_scheduled', 'exam_scheduled', 'selected', 'waiting_list', 'admission_fee_pending'];

    private CI_Controller $ci;
    private AdmissionApplicationService $apps;
    private AdmissionReviewService $review;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->apps = new AdmissionApplicationService();
        $this->review = new AdmissionReviewService();
    }

    /** Documents of one application: uploaded ones + required ones still missing. */
    public function documents(int $branchID, int $applicationID): array
    {
        $this->review->assertInstalled();
        $app = $this->find($branchID, $applicationID);
        $fields = AdmissionFormSchema::fileFields($this->apps->schemaFor($branchID, $app), (int) $app['class_id']);
        $rows = [];
        foreach ($this->db()->select('id, field_key, original_name, mime, size_bytes, status, review_remark, reviewed_at, created_at, updated_at')
            ->from('admission_documents')->where('application_id', $applicationID)->get()->result_array() as $r) {
            $rows[$r['field_key']] = $r;
        }
        $out = [];
        foreach ($fields as $f) {
            $d = $rows[$f['key']] ?? null;
            $out[] = [
                'field_key' => $f['key'],
                'label' => $f['label'],
                'required' => (bool) $f['required'],
                'uploaded' => $d !== null,
                'id' => $d !== null ? (int) $d['id'] : null,
                'original_name' => $d['original_name'] ?? null,
                'mime' => $d['mime'] ?? null,
                'size_kb' => $d !== null ? (int) ceil(((int) $d['size_bytes']) / 1024) : null,
                'status' => $d['status'] ?? 'missing',
                'remark' => $d['review_remark'] ?? null,
                'uploaded_at' => $d !== null ? ($d['updated_at'] ?? $d['created_at']) : null,
                'reviewed_at' => $d['reviewed_at'] ?? null,
                'download_url' => $d !== null ? 'api/admission/AdmissionApplication/document?id=' . $applicationID . '&document_id=' . $d['id'] : null,
            ];
        }
        $counts = array_count_values(array_column($out, 'status'));
        return [
            'application_id' => $applicationID,
            'application_no' => $app['application_no'],
            'student_name' => $app['student_name'],
            'status' => $app['status'],
            'document_status' => $app['document_status'],
            'can_verify' => in_array($app['status'], self::REVIEWABLE, true) && $app['converted_student_id'] === null,
            'summary' => [
                'verified' => $counts['verified'] ?? 0,
                'rejected' => $counts['rejected'] ?? 0,
                'pending' => $counts['pending'] ?? 0,
                'missing_required' => count(array_filter($out, static fn (array $d) => !$d['uploaded'] && $d['required'])),
            ],
            'documents' => $out,
        ];
    }

    /**
     * $items: [{id, status: verified|rejected|pending, remark?}] (documents of
     * this application). $correction: null, or {public_message, internal_remark?}
     * to send the rejected documents back to the parent.
     */
    public function verify(int $branchID, int $actorID, int $applicationID, $items, ?array $correction): array
    {
        $this->review->assertInstalled();
        if (!is_array($items) || $items === []) {
            throw new AdmissionException(400, 'documents must be a list of {id, status, remark}');
        }
        if (count($items) > 50) {
            throw new AdmissionException(400, 'Too many documents in one request');
        }
        if ($correction !== null && trim(strip_tags((string) ($correction['public_message'] ?? ''))) === '') {
            throw new AdmissionException(400, 'Please write the message the parent will see with the correction request');
        }

        $db = $this->db();
        $rejected = [];
        $db->trans_begin();
        try {
            $app = $db->query('SELECT * FROM admission_applications WHERE id = ? AND fk_branchID = ? FOR UPDATE', [$applicationID, $branchID])->row_array();
            if (!$app) {
                throw new AdmissionException(404, 'Application not found');
            }
            if ($app['converted_student_id'] !== null || !in_array($app['status'], self::REVIEWABLE, true)) {
                throw new AdmissionException(400, 'Documents of an application that is ' . strtolower(AdmissionApplicationService::STATUS_LABELS[$app['status']] ?? $app['status']) . ' cannot be reviewed');
            }
            if ($correction !== null && !in_array($app['status'], AdmissionReviewService::ACTIONS['correction']['from'], true)) {
                throw new AdmissionException(400, 'A correction request cannot be sent while the application is ' . strtolower(AdmissionApplicationService::STATUS_LABELS[$app['status']] ?? $app['status']) . '. Save the review without request_correction.');
            }
            $docs = [];
            foreach ($db->select('id, field_key, status')->from('admission_documents')->where('application_id', $applicationID)->get()->result_array() as $d) {
                $docs[(int) $d['id']] = $d;
            }

            $changes = [];
            foreach ($items as $n => $item) {
                $row = $n + 1;
                $id = is_array($item) ? (int) ($item['id'] ?? 0) : 0;
                $status = is_array($item) ? strtolower(trim((string) ($item['status'] ?? ''))) : '';
                $remark = is_array($item) && is_scalar($item['remark'] ?? null) ? trim(strip_tags((string) $item['remark'])) : '';
                if (!isset($docs[$id])) {
                    throw new AdmissionException(400, "Row $row: document not found in this application");
                }
                if (!in_array($status, self::STATUSES, true)) {
                    throw new AdmissionException(400, "Row $row: status must be verified, rejected or pending");
                }
                if ($status === 'rejected' && $remark === '') {
                    throw new AdmissionException(400, "Row $row: write the reason for rejecting (the parent will see it)");
                }
                if (mb_strlen($remark) > 500) {
                    throw new AdmissionException(400, "Row $row: remark can be at most 500 characters");
                }
                $db->update('admission_documents', [
                    'status' => $status,
                    'review_remark' => $remark !== '' ? $remark : null,
                    'reviewed_by' => $status === 'pending' ? null : $actorID,
                    'reviewed_at' => $status === 'pending' ? null : date('Y-m-d H:i:s'),
                ], ['id' => $id]);
                $changes[] = ['key' => $docs[$id]['field_key'], 'from' => $docs[$id]['status'], 'to' => $status, 'remark' => $remark !== '' ? $remark : null];
                if ($status === 'rejected') {
                    $rejected[] = ['key' => $docs[$id]['field_key'], 'remark' => $remark];
                }
            }
            if ($correction !== null && $rejected === []) {
                throw new AdmissionException(400, 'Reject at least one document to send a correction request');
            }

            $newStatus = $this->apps->documentStatusFor($branchID, $app);
            $db->update('admission_applications', ['document_status' => $newStatus], ['id' => $applicationID]);
            $this->apps->history($branchID, $applicationID, $app['status'], $app['status'], 'documents_reviewed',
                $newStatus === 'verified' && $app['document_status'] !== 'verified' ? 'All documents verified' : null,
                'admin', $actorID, ['documents' => $changes, 'document_status' => $newStatus]);

            if ($db->trans_status() === false) {
                throw new AdmissionException(500, PLEASE_TRY_AGAIN);
            }
            $db->trans_commit();
        } catch (Throwable $throwable) {
            $db->trans_rollback();
            throw $throwable;
        }

        $sms = null;
        if ($correction !== null) {
            $sms = $this->review->changeStatus($branchID, $actorID, $applicationID, 'correction', [
                'public_message' => $correction['public_message'],
                'internal_remark' => $correction['internal_remark'] ?? '',
                'documents' => $rejected,
            ])['sms'];
        }
        return $this->documents($branchID, $applicationID) + ['correction_requested' => $correction !== null, 'sms' => $sms];
    }

    private function find(int $branchID, int $id): array
    {
        $row = $id > 0 ? $this->db()->select('*')->from('admission_applications')
            ->where('id', $id)->where('fk_branchID', $branchID)->limit(1)->get()->row_array() : null;
        if (!$row || $row['status'] === 'draft') {
            throw new AdmissionException(404, 'Application not found');
        }
        return $row;
    }

    /** @return CI_DB_query_builder */
    private function db()
    {
        return $this->ci->db;
    }
}
