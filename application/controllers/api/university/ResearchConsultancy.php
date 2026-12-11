<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityResearchConsultancyService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * M13 consultancy (M4 uni_rsh_consultancy), invoices, receipts and the distribution of consultancy and royalty shares (M4 uni_rsh_distribution).
 * Routes: api/university/rsh-consultancies*, rsh-invoices/{id}*, rsh-cons-receipts/{id}/cancel, rsh-distributions*.
 * Docs: docs/api/university-module/research.md. Needs tenant migration 20261210_024.
 */
class ResearchConsultancy extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_research_consultancy';
    private ?UniversityResearchConsultancyService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityResearchModel');
        $this->load->model('UniversityFinanceModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/rsh-consultancies?status=&client_id=&org_unit_id= | POST */
    public function consultancies()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createConsultancy($actor, $this->body()), 'Consultancy drafted.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->consultancies($actor, $this->query(['status', 'client_id', 'org_unit_id'])), 'Consultancy.', self::CONTEXT);
    }

    /** GET | PUT api/university/rsh-consultancies/{id} */
    public function consultancy(string $id)
    {
        if ($this->verb() === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateConsultancy($actor, (int) $id, $this->body()), 'Consultancy saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->consultancy($actor, (int) $id), 'Consultancy.', self::CONTEXT);
    }

    /** POST api/university/rsh-consultancies/{id}/(submit|complete|cancel|invoices|documents) — documents is multipart */
    public function consultancyAction(string $id, string $action)
    {
        $messages = ['submit' => 'Consultancy sent for approval.', 'complete' => 'Consultancy completed.', 'cancel' => 'Consultancy cancelled.', 'invoices' => 'Invoice issued.',
            'documents' => 'Document uploaded.'];
        $docInput = $action === 'documents' ? ['doc_kind' => $this->input->post('doc_kind', true) ?: 'other', 'title' => $this->input->post('title', true)] : [];
        $this->handle('POST', function (array $actor) use ($id, $action, $docInput) {
            switch ($action) {
                case 'submit':
                    return $this->service()->submitConsultancy($actor, (int) $id);
                case 'complete':
                    return $this->service()->completeConsultancy($actor, (int) $id);
                case 'cancel':
                    return $this->service()->cancelConsultancy($actor, (int) $id);
                case 'invoices':
                    return $this->service()->createInvoice($actor, (int) $id, $this->body());
                default:
                    return $this->service()->uploadDocument($actor, (int) $id, $docInput, $this->uploadedFile());
            }
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

    /** POST api/university/rsh-invoices/{id}/(cancel|receipts) */
    public function invoiceAction(string $id, string $action)
    {
        $this->handle('POST', fn (array $actor) => $action === 'cancel' ? $this->service()->cancelInvoice($actor, (int) $id, $this->body())
            : $this->service()->recordReceipt($actor, (int) $id, $this->body()), $action === 'cancel' ? 'Invoice cancelled.' : 'Receipt posted.', self::CONTEXT);
    }

    /** GET api/university/rsh-invoices/{id}/pdf -> application/pdf */
    public function invoicePdf(string $id)
    {
        $this->handle('GET', function (array $actor) use ($id) {
            $settings = $this->UniversityResearchModel->rshSettings($actor['branch_id']);
            $f = $this->service()->invoicePdf($actor, (int) $id, $this->UniversityResearchModel->branchName($actor['branch_id']), $settings['university_gstin'] ?? null);
            $this->sendFile($f['pdf'], $f['filename'], 'application/pdf');
        }, '', self::CONTEXT);
    }

    /** POST api/university/rsh-cons-receipts/{id}/cancel */
    public function cancelReceipt(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->cancelReceipt($actor, (int) $id), 'Receipt cancelled.', self::CONTEXT);
    }

    /** POST api/university/rsh-distributions {kind, consultancy_id | ipr_id} */
    public function distributions()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->createDistribution($actor, $this->body()), 'Distribution drafted.', self::CONTEXT);
    }

    /** GET api/university/rsh-distributions/{id} */
    public function distribution(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->distribution($actor, (int) $id), 'Distribution.', self::CONTEXT);
    }

    /** PUT api/university/rsh-distributions/{id}/lines */
    public function distributionLines(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->updateDistributionLines($actor, (int) $id, $this->body()), 'Distribution saved.', self::CONTEXT);
    }

    /** POST api/university/rsh-distributions/{id}/(submit|cancel|payments) */
    public function distributionAction(string $id, string $action)
    {
        $messages = ['submit' => 'Distribution sent for approval.', 'cancel' => 'Distribution cancelled.', 'payments' => 'Payments recorded.'];
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'submit':
                    return $this->service()->submitDistribution($actor, (int) $id);
                case 'cancel':
                    return $this->service()->cancelDistribution($actor, (int) $id);
                default:
                    return $this->service()->recordDistributionPayments($actor, (int) $id, $this->body());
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

    private function service(): UniversityResearchConsultancyService
    {
        if ($this->service === null) {
            require_once APPPATH . 'libraries/certificates/CertificatePdfService.php';
            $this->config->load('certificates', true);
            $config = (array) $this->config->item('certificates');
            $pdf = new CertificatePdfService((string) ($config['certificate_storage_root'] ?? (APPPATH . 'cache/unirsh')));
            $this->service = new UniversityResearchConsultancyService($this->UniversityResearchModel, new UniversityScopeService($this->UniversityScopeModel), $this->UniversityFinanceModel,
                $this->voucherPoster(), $this->auditCallback(), $this->buildWorkflowService(), null, null, FCPATH . 'secure/unirsh/', $pdf);
        }

        return $this->service;
    }
}
