<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityAwardSetupService.php';
require_once __DIR__ . '/UniversityAwardClearanceService.php';
require_once __DIR__ . '/UniversityAwardService.php';
require_once __DIR__ . '/UniversityAwardDocumentService.php';
require_once __DIR__ . '/UniversityConvocationService.php';
require_once __DIR__ . '/UniversityAwardReportService.php';
require_once __DIR__ . '/UniversityExamVault.php';

/**
 * Small plumbing shared by the U6 controllers (api/university/Award*,
 * Convocations): verb, query filters, services with the PDF renderer, the
 * document key and verify URL, the file root (secure/uniawd/) and the scope
 * service. Used together with UniversityApiTrait.
 */
trait UniversityAwardController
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

    private function loadAwards(): void
    {
        $this->load->model('UniversityAwardModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    private static function awardRoot(): string
    {
        return FCPATH . 'secure/uniawd/';
    }

    private function awardScopes(): UniversityScopeService
    {
        return new UniversityScopeService($this->UniversityScopeModel);
    }

    private function setupService(): UniversityAwardSetupService
    {
        return new UniversityAwardSetupService($this->UniversityAwardModel, $this->awardScopes(), $this->auditCallback(), null, null, self::awardRoot());
    }

    private function clearanceService(): UniversityAwardClearanceService
    {
        return new UniversityAwardClearanceService($this->UniversityAwardModel, $this->awardScopes(), $this->auditCallback());
    }

    private function awardService(bool $workflow = false): UniversityAwardService
    {
        return new UniversityAwardService($this->UniversityAwardModel, $this->awardScopes(), $this->auditCallback(), $workflow ? $this->buildWorkflowService() : null);
    }

    private function documentService(bool $workflow = false): UniversityAwardDocumentService
    {
        return self::buildDocumentService($this, $workflow ? $this->buildWorkflowService() : null);
    }

    private function convocationService(bool $workflow = false): UniversityConvocationService
    {
        return new UniversityConvocationService($this->UniversityAwardModel, $this->awardScopes(), $this->auditCallback(), $workflow ? $this->buildWorkflowService() : null, null, null,
            $this->documentService());
    }

    private function reportService(): UniversityAwardReportService
    {
        return new UniversityAwardReportService($this->UniversityAwardModel, $this->awardScopes(), $this->auditCallback(), null, null, $this->documentService());
    }

    /** Also used by the public exam-verify page. Same key and verify URL as hall tickets and grade cards. */
    public static function buildDocumentService($ci, ?UniversityWorkflowService $workflow = null): UniversityAwardDocumentService
    {
        require_once APPPATH . 'libraries/certificates/CertificatePdfService.php';
        $ci->config->load('certificates', true);
        $config = (array) $ci->config->item('certificates');
        $secret = (string) $ci->config->item('encryption_key');
        if (strlen($secret) < 16) {
            $secret = UniversityExamVault::secretFromEnvironment();
        }

        return new UniversityAwardDocumentService($ci->UniversityAwardModel, new UniversityScopeService($ci->UniversityScopeModel),
            static function (array $entry) use ($ci): void {
                $ci->activitylog->save($entry);
            }, $workflow, null, null, $secret, rtrim((string) $ci->config->item('base_url'), '/') . '/api/university/exam-verify',
            new CertificatePdfService((string) ($config['certificate_storage_root'] ?? (APPPATH . 'cache/uniawd'))), self::awardRoot());
    }
}
