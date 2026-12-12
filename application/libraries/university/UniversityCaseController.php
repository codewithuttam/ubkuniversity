<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityCaseTypeService.php';
require_once __DIR__ . '/UniversityCaseService.php';
require_once __DIR__ . '/UniversityCaseInquiryService.php';
require_once __DIR__ . '/UniversityCaseDecisionService.php';
require_once __DIR__ . '/UniversityCaseReportService.php';

/**
 * Small plumbing shared by the M18 controllers (api/university/Case*): verb,
 * query filters, the case vault (UNICASE_SECRET_KEY, secure/unicase/), the
 * plain file root for standard types (secure/unicase/) and the PDF renderer.
 * Used together with UniversityApiTrait.
 */
trait UniversityCaseController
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

    private function loadCases(): void
    {
        $this->load->model('UniversityCaseModel');
        $this->load->library('ActivityLog');
    }

    private static function caseRoot(): string
    {
        return FCPATH . 'secure/unicase/';
    }

    private function caseVault(): UniversityCaseVault
    {
        require_once APPPATH . 'libraries/PaymentCredentialEncryption.php';

        return new UniversityCaseVault(self::caseRoot(), new PaymentCredentialEncryption(UniversityCaseVault::ENV_KEY));
    }

    private function casePdf()
    {
        require_once APPPATH . 'libraries/certificates/CertificatePdfService.php';
        $this->config->load('certificates', true);
        $config = (array) $this->config->item('certificates');

        return new CertificatePdfService((string) ($config['certificate_storage_root'] ?? (APPPATH . 'cache/unicase')));
    }

    private function caseTypeService(): UniversityCaseTypeService
    {
        return new UniversityCaseTypeService($this->UniversityCaseModel, $this->auditCallback(), null, null, $this->caseVault());
    }

    private function caseService(): UniversityCaseService
    {
        return new UniversityCaseService($this->UniversityCaseModel, $this->auditCallback(), null, null, $this->caseVault(), self::caseRoot());
    }

    private function inquiryService(): UniversityCaseInquiryService
    {
        return new UniversityCaseInquiryService($this->UniversityCaseModel, $this->auditCallback(), null, null, $this->caseVault(), self::caseRoot());
    }

    private function decisionService(bool $pdf = false): UniversityCaseDecisionService
    {
        return new UniversityCaseDecisionService($this->UniversityCaseModel, $this->auditCallback(), null, null, $this->caseVault(), $pdf ? $this->casePdf() : null,
            $this->appealListener());
    }

    /** U12: an appeal allowed for a respondent student revokes the case's penalties (only when U12a is installed). */
    private function appealListener(): ?callable
    {
        if (!$this->db->table_exists('uni_wel_penalties')) {
            return null;
        }
        $audit = $this->auditCallback();

        return function (array $actor, array $case, array $decision) use ($audit): void {
            require_once APPPATH . 'models/UniversityWelfareModel.php';
            require_once APPPATH . 'libraries/university/UniversityPenaltyService.php';
            (new UniversityPenaltyService(new UniversityWelfareModel(), $audit))->onAppealDecided($actor, $case, $decision);
        };
    }

    private function caseReportService(): UniversityCaseReportService
    {
        return new UniversityCaseReportService($this->UniversityCaseModel, $this->auditCallback());
    }
}
