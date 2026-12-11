<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityResearchMoneyService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * M13 money of a project: position, Statement of Expenditure, receipts with overhead, the grant utilisation journal, UCs (M4 uni_rsh_utilisation),
 * refunds and closure. Routes: api/university/rsh-projects/{id}/(position|statement|receipts|ucs|refunds|closure|close), rsh-receipts/{id}/cancel,
 * rsh-utilisation, rsh-ucs/{id}*, rsh-refunds/{id}/cancel. Docs: docs/api/university-module/research.md. Needs tenant migration 20261210_024.
 */
class ResearchMoney extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_research_money';
    private ?UniversityResearchMoneyService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityResearchModel');
        $this->load->model('UniversityFinanceModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/rsh-projects/{id}/position */
    public function position(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->position($actor, (int) $id), 'Project position.', self::CONTEXT);
    }

    /** GET api/university/rsh-projects/{id}/statement?from=&to= */
    public function statement(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->statement($actor, (int) $id, $this->query(['from', 'to'])), 'Statement of Expenditure.', self::CONTEXT);
    }

    /** GET | POST api/university/rsh-projects/{id}/receipts */
    public function receipts(string $id)
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->recordReceipt($actor, (int) $id, $this->body()), 'Receipt posted.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->receipts($actor, (int) $id), 'Receipts.', self::CONTEXT);
    }

    /** POST api/university/rsh-receipts/{id}/cancel */
    public function cancelReceipt(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->cancelReceipt($actor, (int) $id, $this->body()), 'Receipt cancelled.', self::CONTEXT);
    }

    /** POST api/university/rsh-utilisation {month, project_id?} */
    public function utilisation()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->runUtilisation($actor, $this->body()), 'Grant utilisation run.', self::CONTEXT);
    }

    /** GET | POST api/university/rsh-projects/{id}/ucs */
    public function ucs(string $id)
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createUc($actor, (int) $id, $this->body()), 'UC drafted.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->ucs($actor, (int) $id), 'UCs.', self::CONTEXT);
    }

    /** GET api/university/rsh-ucs/{id} */
    public function uc(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->uc($actor, (int) $id), 'UC.', self::CONTEXT);
    }

    /** POST api/university/rsh-ucs/{id}/(submit|cancel|signed) — signed is multipart (file) */
    public function ucAction(string $id, string $action)
    {
        $messages = ['submit' => 'UC sent for approval.', 'cancel' => 'UC cancelled.', 'signed' => 'Signed UC uploaded.'];
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'submit':
                    return $this->service()->submitUc($actor, (int) $id);
                case 'cancel':
                    return $this->service()->cancelUc($actor, (int) $id);
                default:
                    return $this->service()->uploadSignedUc($actor, (int) $id, $this->uploadedFile());
            }
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

    /** GET api/university/rsh-ucs/{id}/pdf -> application/pdf */
    public function ucPdf(string $id)
    {
        $this->handle('GET', function (array $actor) use ($id) {
            $f = $this->service()->ucPdf($actor, (int) $id, $this->UniversityResearchModel->branchName($actor['branch_id']));
            $this->sendFile($f['pdf'], $f['filename'], 'application/pdf');
        }, '', self::CONTEXT);
    }

    /** GET | POST api/university/rsh-projects/{id}/refunds */
    public function refunds(string $id)
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->recordRefund($actor, (int) $id, $this->body()), 'Refund posted.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->refunds($actor, (int) $id), 'Refunds.', self::CONTEXT);
    }

    /** POST api/university/rsh-refunds/{id}/cancel */
    public function cancelRefund(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->cancelRefund($actor, (int) $id), 'Refund cancelled.', self::CONTEXT);
    }

    /** GET api/university/rsh-projects/{id}/closure (what still stops it) | POST api/university/rsh-projects/{id}/close */
    public function closure(string $id)
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->closeProject($actor, (int) $id, $this->body()), 'Project closed.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->closureCheck($actor, (int) $id), 'Closure check.', self::CONTEXT);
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

    private function service(): UniversityResearchMoneyService
    {
        if ($this->service === null) {
            require_once APPPATH . 'libraries/certificates/CertificatePdfService.php';
            $this->config->load('certificates', true);
            $config = (array) $this->config->item('certificates');
            $pdf = new CertificatePdfService((string) ($config['certificate_storage_root'] ?? (APPPATH . 'cache/unirsh')));
            $this->service = new UniversityResearchMoneyService($this->UniversityResearchModel, new UniversityScopeService($this->UniversityScopeModel), $this->UniversityFinanceModel,
                $this->voucherPoster(), $this->auditCallback(), $this->buildWorkflowService(), null, null, FCPATH . 'secure/unirsh/', $pdf);
        }

        return $this->service;
    }
}
