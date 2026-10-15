<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/certificates/CertificateBaseController.php';

/**
 * Preview, generation (single/bulk), requests and the approval workflow.
 * Docs: docs/api/CERTIFICATE_MANAGEMENT_API.md
 */
class CertificateRequests extends CertificateBaseController
{
    /** Seconds a bulk call may run (each certificate is processed independently). */
    private const BULK_TIME_LIMIT = 600;

    // POST /api/certificates/preview  -> {pdf_base64, warnings}
    public function preview(): void
    {
        $this->handle('POST', ['generate', 'manage_templates'], function (array $user) {
            $result = $this->service()->preview($user, $this->body());

            return ['mime_type' => 'application/pdf', 'pdf_base64' => base64_encode($result['pdf']), 'warnings' => $result['warnings']];
        }, 'Preview generated successfully.');
    }

    // POST /api/certificates/generate
    public function generate(): void
    {
        $this->handle('POST', 'generate', fn (array $user) => $this->service()->generate($user, $this->body()), 'Certificate request created successfully.', true);
    }

    // POST /api/certificates/bulk-generate
    public function bulkGenerate(): void
    {
        @set_time_limit(self::BULK_TIME_LIMIT);
        $this->handle('POST', 'generate', fn (array $user) => $this->service()->bulkGenerate($user, $this->body()), 'Bulk generation completed.', true);
    }

    /**
     * GET /api/certificates/requests
     *   ?status=&certificate_type_id=&entity_type=&entity_id=&batch_ref=&current_level=&academic_session_id=
     *    &from_date=&to_date=&search=&sort=&order=&page=&limit=
     */
    public function index(): void
    {
        $this->handle('GET', 'view', function (array $user) {
            [$page, $limit, $offset] = $this->paging();
            $filters = $this->queryFilters(['status', 'certificate_type_id', 'entity_type', 'entity_id', 'batch_ref', 'current_level', 'academic_session_id', 'from_date', 'to_date', 'search']);

            return $this->paginated(
                $this->service()->listRequests($user, $filters, $offset, $limit, (string) $this->input->get('sort'), (string) $this->input->get('order')),
                $page,
                $limit
            );
        }, 'Certificate requests fetched successfully.');
    }

    /**
     * GET /api/certificates/requests/{id}
     * PUT /api/certificates/requests/{id}   (draft/returned: edit request_data, refresh snapshot)
     */
    public function request(string $id): void
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', 'generate', fn (array $user) => $this->service()->updateRequest($user, (int) $id, $this->body()), 'Certificate request updated successfully.', true);

            return;
        }
        $this->handle('GET', 'view', fn (array $user) => $this->service()->getRequest($user, (int) $id), 'Certificate request fetched successfully.');
    }

    // POST /api/certificates/requests/{id}/submit
    public function submit(string $id): void
    {
        $this->handle('POST', 'generate', fn (array $user) => $this->service()->submit($user, (int) $id, $this->body()), 'Certificate request submitted successfully.', true);
    }

    // POST /api/certificates/requests/{id}/approve
    public function approve(string $id): void
    {
        $this->handle('POST', 'approve', fn (array $user) => $this->service()->decide($user, (int) $id, 'approve', $this->body()), 'Certificate request approved successfully.', true);
    }

    // POST /api/certificates/requests/{id}/reject
    public function reject(string $id): void
    {
        $this->handle('POST', 'approve', fn (array $user) => $this->service()->decide($user, (int) $id, 'reject', $this->body()), 'Certificate request rejected.', true);
    }

    // POST /api/certificates/requests/{id}/return   ("return" is a PHP keyword, hence the method name)
    public function returnRequest(string $id): void
    {
        $this->handle('POST', 'approve', fn (array $user) => $this->service()->decide($user, (int) $id, 'return', $this->body()), 'Certificate request returned for correction.', true);
    }

    // POST /api/certificates/requests/{id}/cancel
    public function cancel(string $id): void
    {
        $this->handle('POST', 'generate', fn (array $user) => $this->service()->cancel($user, (int) $id, $this->body()), 'Certificate request cancelled.', true);
    }

    // POST /api/certificates/requests/{id}/issue
    public function issue(string $id): void
    {
        $this->handle('POST', 'issue', fn (array $user) => $this->service()->issue($user, (int) $id, $this->body()), 'Certificate issued successfully.', true);
    }

    // POST /api/certificates/requests/bulk-action
    public function bulkAction(): void
    {
        @set_time_limit(self::BULK_TIME_LIMIT);
        $this->handle('POST', null, fn (array $user) => $this->service()->bulkAction($user, $this->body()), 'Bulk action completed.', true);
    }

    // GET /api/certificates/entities?entity_type=student|staff&search=&class_id=&section_id=&status=&academic_session_id=&page=&limit=
    public function entities(): void
    {
        $this->handle('GET', 'generate', function (array $user) {
            [$page, $limit, $offset] = $this->paging();
            $input = $this->queryFilters(['entity_type', 'search', 'class_id', 'section_id', 'status', 'academic_session_id']);

            return $this->paginated($this->service()->searchEntities($user, $input, $offset, $limit), $page, $limit);
        }, 'Records fetched successfully.');
    }
}
