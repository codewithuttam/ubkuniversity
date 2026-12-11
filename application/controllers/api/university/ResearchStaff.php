<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityResearchStaffService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * M13 project staff: engagements (M4 uni_rsh_engagement) and monthly pay sheets (M4 uni_rsh_pay_sheet, posted on approval).
 * Routes: api/university/rsh-engagements*, rsh-projects/{id}/engagements, rsh-pay-sheets*, rsh-projects/{id}/pay-sheets.
 * Docs: docs/api/university-module/research.md. Needs tenant migration 20261210_024.
 */
class ResearchStaff extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_research_staff';
    private ?UniversityResearchStaffService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityResearchModel');
        $this->load->model('UniversityFinanceModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/rsh-engagements?project_id=&status=&post= */
    public function engagements()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->engagements($actor, $this->query(['project_id', 'status', 'post'])), 'Engagements.', self::CONTEXT);
    }

    /** POST api/university/rsh-projects/{id}/engagements */
    public function createEngagement(string $projectId)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->createEngagement($actor, (int) $projectId, $this->body()), 'Engagement drafted.', self::CONTEXT);
    }

    /** GET | PUT api/university/rsh-engagements/{id} */
    public function engagement(string $id)
    {
        if ($this->verb() === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateEngagement($actor, (int) $id, $this->body()), 'Engagement saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->engagement($actor, (int) $id), 'Engagement.', self::CONTEXT);
    }

    /** POST api/university/rsh-engagements/{id}/(submit|end) */
    public function engagementAction(string $id, string $action)
    {
        $this->handle('POST', fn (array $actor) => $action === 'submit' ? $this->service()->submitEngagement($actor, (int) $id)
            : $this->service()->endEngagement($actor, (int) $id, $this->body()), $action === 'submit' ? 'Engagement sent for approval.' : 'Engagement ended.', self::CONTEXT);
    }

    /** GET api/university/rsh-engagements/{id}/letter -> application/pdf */
    public function letter(string $id)
    {
        $this->handle('GET', function (array $actor) use ($id) {
            $f = $this->service()->engagementLetter($actor, (int) $id, $this->UniversityResearchModel->branchName($actor['branch_id']));
            $this->sendFile($f['pdf'], $f['filename'], 'application/pdf');
        }, '', self::CONTEXT);
    }

    /** GET api/university/rsh-pay-sheets?project_id=&status=&month= */
    public function sheets()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->paySheets($actor, $this->query(['project_id', 'status', 'month'])), 'Pay sheets.', self::CONTEXT);
    }

    /** POST api/university/rsh-projects/{id}/pay-sheets {month} */
    public function createSheet(string $projectId)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->createPaySheet($actor, (int) $projectId, $this->body()), 'Pay sheet made.', self::CONTEXT);
    }

    /** GET api/university/rsh-pay-sheets/{id} */
    public function sheet(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->paySheet($actor, (int) $id), 'Pay sheet.', self::CONTEXT);
    }

    /** PUT api/university/rsh-pay-sheets/{id}/lines */
    public function lines(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->updatePayLines($actor, (int) $id, $this->body()), 'Pay sheet saved.', self::CONTEXT);
    }

    /** POST api/university/rsh-pay-sheets/{id}/(submit|cancel|payments) */
    public function sheetAction(string $id, string $action)
    {
        $messages = ['submit' => 'Pay sheet sent for approval.', 'cancel' => 'Pay sheet cancelled.', 'payments' => 'Payments recorded.'];
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'submit':
                    return $this->service()->submitPaySheet($actor, (int) $id);
                case 'cancel':
                    return $this->service()->cancelPaySheet($actor, (int) $id);
                default:
                    return $this->service()->recordPayments($actor, (int) $id, $this->body());
            }
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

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

    private function service(): UniversityResearchStaffService
    {
        if ($this->service === null) {
            require_once APPPATH . 'libraries/certificates/CertificatePdfService.php';
            $this->config->load('certificates', true);
            $config = (array) $this->config->item('certificates');
            $pdf = new CertificatePdfService((string) ($config['certificate_storage_root'] ?? (APPPATH . 'cache/unirsh')));
            $this->service = new UniversityResearchStaffService($this->UniversityResearchModel, new UniversityScopeService($this->UniversityScopeModel), $this->UniversityFinanceModel,
                $this->voucherPoster(), $this->auditCallback(), $this->buildWorkflowService(), null, null, $pdf);
        }

        return $this->service;
    }
}
