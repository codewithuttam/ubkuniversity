<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/certificates/CertificateBaseController.php';

/**
 * Issued certificates: list, detail, secure PDF download, reprint,
 * history, bulk print and revocation.
 * Docs: docs/api/CERTIFICATE_MANAGEMENT_API.md
 */
class CertificateIssued extends CertificateBaseController
{
    /**
     * GET /api/certificates/issued
     *   ?status=&certificate_type_id=&entity_type=&entity_id=&academic_session_id=&batch_ref=&from_date=&to_date=&search=&sort=&order=&page=&limit=
     */
    public function index(): void
    {
        $this->handle('GET', 'view', function (array $user) {
            [$page, $limit, $offset] = $this->paging();
            $filters = $this->queryFilters(['status', 'certificate_type_id', 'entity_type', 'entity_id', 'academic_session_id', 'batch_ref', 'from_date', 'to_date', 'search']);

            return $this->paginated(
                $this->service()->listIssued($user, $filters, $offset, $limit, (string) $this->input->get('sort'), (string) $this->input->get('order')),
                $page,
                $limit
            );
        }, 'Issued certificates fetched successfully.');
    }

    // GET /api/certificates/issued/{id}
    public function show(string $id): void
    {
        $this->handle('GET', 'view', fn (array $user) => $this->service()->getIssued($user, (int) $id), 'Issued certificate fetched successfully.');
    }

    // GET /api/certificates/issued/{id}/download   -> application/pdf
    public function download(string $id): void
    {
        $this->handle('GET', 'download', function (array $user) use ($id) {
            $file = $this->service()->download($user, (int) $id);
            $this->sendFile($file['pdf'], 'application/pdf', $file['file_name'], $this->input->get('inline') === '1');

            return null;
        }, '', true);
    }

    // POST /api/certificates/issued/{id}/reprint   -> application/pdf (duplicate watermark)
    public function reprint(string $id): void
    {
        $this->handle('POST', 'download', function (array $user) use ($id) {
            $file = $this->service()->reprint($user, (int) $id, $this->body());
            $this->sendFile($file['pdf'], 'application/pdf', $file['file_name'], false);

            return null;
        }, '', true);
    }

    // POST /api/certificates/issued/bulk-download   -> application/pdf (one page per certificate)
    public function bulkDownload(): void
    {
        @set_time_limit(600);
        $this->handle('POST', 'download', function (array $user) {
            $file = $this->service()->bulkDownload($user, $this->body());
            $this->sendFile($file['pdf'], 'application/pdf', $file['file_name'], false);

            return null;
        }, '', true);
    }

    // GET /api/certificates/issued/{id}/history
    public function history(string $id): void
    {
        $this->handle('GET', 'view', fn (array $user) => $this->service()->history($user, (int) $id), 'Certificate history fetched successfully.');
    }

    // POST /api/certificates/{id}/revoke   ({id} = issued certificate id)
    public function revoke(string $id): void
    {
        $this->handle('POST', 'revoke', fn (array $user) => $this->service()->revoke($user, (int) $id, $this->body()), 'Certificate revoked successfully.', true);
    }
}
