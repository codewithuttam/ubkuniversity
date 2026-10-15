<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/certificates/CertificateBaseController.php';

/**
 * Template management (draft config, publish -> immutable versions).
 * Docs: docs/api/CERTIFICATE_MANAGEMENT_API.md
 */
class CertificateTemplates extends CertificateBaseController
{
    /**
     * GET  /api/certificates/templates  ?certificate_type_id=&status=&search=&page=&limit=
     * POST /api/certificates/templates
     */
    public function index(): void
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', 'manage_templates', fn (array $user) => $this->service()->createTemplate($user, $this->body()), 'Template created successfully.');

            return;
        }
        $this->handle('GET', 'view', function (array $user) {
            [$page, $limit, $offset] = $this->paging();
            $filters = $this->queryFilters(['certificate_type_id', 'status', 'search']);

            return $this->paginated($this->service()->listTemplates($user, $filters, $offset, $limit), $page, $limit);
        }, 'Templates fetched successfully.');
    }

    /**
     * GET /api/certificates/templates/{id}
     * PUT /api/certificates/templates/{id}
     */
    public function template(string $id): void
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', 'manage_templates', fn (array $user) => $this->service()->updateTemplate($user, (int) $id, $this->body()), 'Template updated successfully.');

            return;
        }
        $this->handle('GET', 'view', fn (array $user) => $this->service()->getTemplate($user, (int) $id), 'Template fetched successfully.');
    }

    // POST /api/certificates/templates/{id}/duplicate
    public function duplicate(string $id): void
    {
        $this->handle('POST', 'manage_templates', fn (array $user) => $this->service()->duplicateTemplate($user, (int) $id, $this->body()), 'Template duplicated successfully.');
    }

    // POST /api/certificates/templates/{id}/publish
    public function publish(string $id): void
    {
        $this->handle('POST', 'manage_templates', fn (array $user) => $this->service()->publishTemplate($user, (int) $id, $this->body()), 'Template published successfully.');
    }

    // GET /api/certificates/templates/{id}/versions
    public function versions(string $id): void
    {
        $this->handle('GET', 'view', fn (array $user) => $this->service()->templateVersions($user, (int) $id), 'Template versions fetched successfully.');
    }
}
