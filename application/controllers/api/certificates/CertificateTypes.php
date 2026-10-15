<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/certificates/CertificateBaseController.php';

/**
 * Certificate types and the placeholder catalog.
 * Docs: docs/api/CERTIFICATE_MANAGEMENT_API.md
 */
class CertificateTypes extends CertificateBaseController
{
    /**
     * GET  /api/certificates/types   ?category=&entity_type=&enabled=
     * POST /api/certificates/types   (custom type)
     */
    public function index(): void
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', 'manage_settings', fn (array $user) => $this->service()->createType($user, $this->body()), 'Certificate type created successfully.');

            return;
        }
        $this->handle('GET', 'view', fn (array $user) => $this->service()->listTypes($user, $this->queryFilters(['category', 'entity_type', 'enabled'])), 'Certificate types fetched successfully.');
    }

    /**
     * GET /api/certificates/types/{id}
     * PUT /api/certificates/types/{id}   (custom types only)
     */
    public function type(string $id): void
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', 'manage_settings', fn (array $user) => $this->service()->updateType($user, (int) $id, $this->body()), 'Certificate type updated successfully.');

            return;
        }
        $this->handle('GET', 'view', fn (array $user) => $this->service()->getType($user, (int) $id), 'Certificate type fetched successfully.');
    }

    /**
     * GET /api/certificates/placeholders?certificate_type_id=
     */
    public function placeholders(): void
    {
        $this->handle('GET', 'view', function (array $user) {
            $typeId = (int) $this->input->get('certificate_type_id');
            if ($typeId <= 0) {
                throw CertificateException::validation([['field' => 'certificate_type_id', 'message' => 'certificate_type_id is required.']]);
            }

            return $this->service()->placeholders($user, $typeId);
        }, 'Placeholders fetched successfully.');
    }
}
