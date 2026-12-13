<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityLegalSetupService.php';
require_once __DIR__ . '/UniversityLegalCaseService.php';
require_once __DIR__ . '/UniversityLegalDiaryService.php';
require_once __DIR__ . '/UniversityLegalFeeService.php';
require_once __DIR__ . '/UniversityLegalReportService.php';
require_once __DIR__ . '/UniversityCaseVault.php';

/**
 * Small plumbing shared by the U13a controllers (api/university/Legal*): verb,
 * query filters, the plain file root (secure/unilegal/), the M18 case vault
 * (UNICASE_SECRET_KEY, secure/unicase/) for sensitive cases, the PDF renderer
 * and the U13a services. Used together with UniversityApiTrait.
 */
trait UniversityLegalController
{
    private function verb(): string
    {
        return (string) $this->input->server('REQUEST_METHOD');
    }

    private function query(array $keys): array
    {
        $out = [];
        foreach ($keys as $k) {
            $out[$k] = $this->input->get($k, true);
        }

        return $out;
    }

    /** Multipart form fields (uploads) or the JSON body. */
    private function formOrBody(): array
    {
        $post = $this->input->post(null, true);

        return is_array($post) && $post !== [] ? $post : $this->body();
    }

    private function loadLegal(): void
    {
        $this->load->model('UniversityLegalModel');
        $this->load->library('ActivityLog');
    }

    private static function legalRoot(): string
    {
        return FCPATH . 'secure/unilegal/';
    }

    private function legalVault(): UniversityCaseVault
    {
        require_once APPPATH . 'libraries/PaymentCredentialEncryption.php';

        return new UniversityCaseVault(FCPATH . 'secure/unicase/', new PaymentCredentialEncryption(UniversityCaseVault::ENV_KEY));
    }

    private function legalPdf()
    {
        require_once APPPATH . 'libraries/certificates/CertificatePdfService.php';
        $this->config->load('certificates', true);
        $config = (array) $this->config->item('certificates');

        return new CertificatePdfService((string) ($config['certificate_storage_root'] ?? (APPPATH . 'cache/unilegal')));
    }

    private function legalSetupService(): UniversityLegalSetupService
    {
        return new UniversityLegalSetupService($this->UniversityLegalModel, $this->auditCallback());
    }

    private function legalCaseService(bool $pdf = false): UniversityLegalCaseService
    {
        return new UniversityLegalCaseService($this->UniversityLegalModel, $this->auditCallback(), null, null, $this->legalVault(), self::legalRoot(), $pdf ? $this->legalPdf() : null);
    }

    private function legalDiaryService(bool $pdf = false): UniversityLegalDiaryService
    {
        return new UniversityLegalDiaryService($this->UniversityLegalModel, $this->auditCallback(), null, null, $pdf ? $this->legalPdf() : null);
    }

    private function legalFeeService(): UniversityLegalFeeService
    {
        return new UniversityLegalFeeService($this->UniversityLegalModel, $this->auditCallback());
    }

    private function legalReportService(): UniversityLegalReportService
    {
        return new UniversityLegalReportService($this->UniversityLegalModel, $this->auditCallback());
    }
}
