<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/certificates/CertificateBaseController.php';

/**
 * Template images (logo, signature, seal, background). Stored in secure
 * storage and served only through this authenticated endpoint.
 * Docs: docs/api/CERTIFICATE_MANAGEMENT_API.md
 */
class CertificateAssets extends CertificateBaseController
{
    /**
     * GET  /api/certificates/assets?kind=
     * POST /api/certificates/assets   multipart/form-data: file, kind, label
     */
    public function index(): void
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', 'manage_templates', function (array $user) {
                $label = $this->input->post('label', true);

                return $this->service()->uploadAsset(
                    $user,
                    (array) ($_FILES['file'] ?? []),
                    (string) ($this->input->post('kind', true) ?: 'image'),
                    is_string($label) && trim($label) !== '' ? trim($label) : null
                );
            }, 'Asset uploaded successfully.');

            return;
        }
        $this->handle('GET', 'view', fn (array $user) => $this->service()->listAssets($user, $this->input->get('kind', true) ?: null), 'Assets fetched successfully.');
    }

    /**
     * GET    /api/certificates/assets/{id}   -> image bytes
     * DELETE /api/certificates/assets/{id}
     */
    public function asset(string $id): void
    {
        if ($this->input->server('REQUEST_METHOD') === 'DELETE') {
            $this->handle('DELETE', 'manage_templates', function (array $user) use ($id) {
                $this->service()->deleteAsset($user, (int) $id);

                return ['id' => (int) $id];
            }, 'Asset deleted successfully.');

            return;
        }
        $this->handle('GET', 'view', function (array $user) use ($id) {
            $asset = $this->service()->assetContent($user, (int) $id);
            $this->sendFile($asset['bytes'], $asset['mime'], 'asset-' . (int) $id . ($asset['mime'] === 'image/png' ? '.png' : '.jpg'), true);

            return null;
        }, '');
    }
}
