<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityGovBodyService.php';
require_once __DIR__ . '/UniversityGovMeetingService.php';
require_once __DIR__ . '/UniversityGovItemService.php';
require_once __DIR__ . '/UniversityGovResolutionService.php';
require_once __DIR__ . '/UniversityGovCirculationService.php';
require_once __DIR__ . '/UniversityGovActionService.php';
require_once __DIR__ . '/UniversityGovReportService.php';

/**
 * Small plumbing shared by the M15 controllers (api/university/Gov*): verb,
 * query filters, services with the PDF renderer, the file root
 * (secure/unigov/) and the approval engine with every module's listeners
 * (a resolution that approves an M4 task must update the owning document).
 * Used together with UniversityApiTrait.
 */
trait UniversityGovController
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

    private function loadGov(): void
    {
        $this->load->model('UniversityGovModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    private static function govRoot(): string
    {
        return FCPATH . 'secure/unigov/';
    }

    private function govPdf()
    {
        require_once APPPATH . 'libraries/certificates/CertificatePdfService.php';
        $this->config->load('certificates', true);
        $config = (array) $this->config->item('certificates');

        return new CertificatePdfService((string) ($config['certificate_storage_root'] ?? (APPPATH . 'cache/unigov')));
    }

    private function bodyService(): UniversityGovBodyService
    {
        return new UniversityGovBodyService($this->UniversityGovModel, $this->auditCallback(), null, null, self::govRoot());
    }

    private function meetingService(bool $pdf = false): UniversityGovMeetingService
    {
        return new UniversityGovMeetingService($this->UniversityGovModel, $this->auditCallback(), null, null, $pdf ? $this->govPdf() : null);
    }

    private function itemService(): UniversityGovItemService
    {
        return new UniversityGovItemService($this->UniversityGovModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback(), null, null, self::govRoot());
    }

    /** $workflow: approving minutes may act on M4 tasks. */
    private function resolutionService(bool $workflow = false, bool $pdf = false): UniversityGovResolutionService
    {
        return new UniversityGovResolutionService($this->UniversityGovModel, $this->auditCallback(), $workflow ? $this->buildWorkflowService() : null, null, null,
            $pdf ? $this->govPdf() : null, self::govRoot());
    }

    private function circulationService(bool $workflow = false): UniversityGovCirculationService
    {
        return new UniversityGovCirculationService($this->UniversityGovModel, $this->auditCallback(), $workflow ? $this->buildWorkflowService() : null);
    }

    private function actionService(): UniversityGovActionService
    {
        return new UniversityGovActionService($this->UniversityGovModel, $this->auditCallback());
    }

    private function govReportService(): UniversityGovReportService
    {
        return new UniversityGovReportService($this->UniversityGovModel, $this->auditCallback());
    }
}
