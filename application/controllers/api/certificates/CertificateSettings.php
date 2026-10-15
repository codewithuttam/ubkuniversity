<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/certificates/CertificateBaseController.php';

/**
 * Module status, branch settings, reports and audit logs.
 * Docs: docs/api/CERTIFICATE_MANAGEMENT_API.md
 */
class CertificateSettings extends CertificateBaseController
{
    /**
     * GET /api/certificates/status
     * Works on an unmigrated tenant too (installed=false) so the frontend can
     * hide the module instead of erroring.
     */
    public function status(): void
    {
        try {
            if ($this->input->server('REQUEST_METHOD') !== 'GET') {
                throw new CertificateException(405, 'Method not allowed.', 'METHOD_NOT_ALLOWED');
            }
            $user = $this->certificateUser();
            $this->response(200, 'Certificate module status fetched successfully.', $this->service()->status($user, $this->migrationDir()), []);
        } catch (CertificateException $exception) {
            $this->response($exception->getHttpCode(), $exception->getMessage(), null, $exception->getErrors());
        } catch (Throwable $throwable) {
            $this->fail($throwable);
        }
    }

    /**
     * GET /api/certificates/settings
     * PUT /api/certificates/settings   (partial update)
     */
    public function settings(): void
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', 'manage_settings', fn (array $user) => $this->service()->updateSettings($user, $this->body(), $this->roles()), 'Certificate settings updated successfully.');

            return;
        }
        $this->handle('GET', 'view', fn (array $user) => $this->service()->getSettings($user, $this->roles()), 'Certificate settings fetched successfully.');
    }

    // GET /api/certificates/reports?from_date=&to_date=&certificate_type_id=
    public function reports(): void
    {
        $this->handle('GET', 'view_reports', fn (array $user) => $this->service()->report($user, $this->queryFilters(['from_date', 'to_date', 'certificate_type_id'])), 'Certificate report fetched successfully.');
    }

    // GET /api/certificates/audit-logs?object_type=&object_id=&request_id=&action=&actor_id=&from_date=&to_date=&page=&limit=
    public function auditLogs(): void
    {
        $this->handle('GET', 'view_reports', function (array $user) {
            [$page, $limit, $offset] = $this->paging();
            $filters = $this->queryFilters(['object_type', 'object_id', 'request_id', 'action', 'actor_id', 'from_date', 'to_date']);

            return $this->paginated($this->service()->auditLogs($user, $filters, $offset, $limit), $page, $limit);
        }, 'Certificate audit logs fetched successfully.');
    }

    /**
     * Staff roles of the tenant, for the permission / approval-level pickers.
     *
     * @return list<array{id:int,name:string}>
     */
    private function roles(): array
    {
        return array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name']],
            $this->db->select('id, name')->from('roles')->order_by('name', 'ASC')->get()->result_array()
        );
    }
}
