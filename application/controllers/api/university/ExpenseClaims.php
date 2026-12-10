<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityExpenseClaimService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * M9 requests (prior sanction with an optional advance) and claims (general, travel with TA/DA, imprest top-up): draft, send
 * (M4 uni_exp_request / uni_exp_claim), approver review, late claims, cancel, files, claim PDF.
 * Routes: api/university/expense-requests*, expense-claims*, expense-files/{id}/download.
 * Docs: docs/api/university-module/expenses.md. Needs tenant migrations 20261209_013 to 018.
 */
class ExpenseClaims extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_expense_claims';
    private ?UniversityExpenseClaimService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityExpenseModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/expense-requests?staff_id=&status=&q=&mine= | POST */
    public function requests()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createRequest($actor, $this->body()), 'Request drafted.', self::CONTEXT);

            return;
        }
        $filters = $this->filters(['staff_id', 'status', 'q', 'mine']);
        $this->handle('GET', fn (array $actor) => $this->service()->requests($actor, $filters), 'Requests.', self::CONTEXT);
    }

    /** GET | PUT api/university/expense-requests/{id} */
    public function request(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateRequest($actor, (int) $id, $this->body()), 'Request saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->request($actor, (int) $id), 'Request.', self::CONTEXT);
    }

    /** POST api/university/expense-requests/{id}/(submit|cancel) — cancel: {reason} */
    public function requestAction(string $id, string $action)
    {
        $this->handle('POST', fn (array $actor) => $action === 'submit' ? $this->service()->submitRequest($actor, (int) $id) : $this->service()->cancelRequest($actor, (int) $id, $this->body()),
            $action === 'submit' ? 'Request sent for approval.' : 'Request cancelled.', self::CONTEXT);
    }

    /** POST api/university/expense-requests/{id}/files (multipart: file, kind) */
    public function requestFiles(string $id)
    {
        $input = ['kind' => $this->input->post('kind', true)];
        $this->handle('POST', fn (array $actor) => $this->service()->addFile($actor, 'request', (int) $id, $input, $this->uploadedFile()), 'File uploaded.', self::CONTEXT);
    }

    /** GET api/university/expense-claims?staff_id=&status=&claim_kind=&request_id=&q=&mine= | POST */
    public function claims()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createClaim($actor, $this->body()), 'Claim drafted.', self::CONTEXT);

            return;
        }
        $filters = $this->filters(['staff_id', 'status', 'claim_kind', 'request_id', 'q', 'mine']);
        $this->handle('GET', fn (array $actor) => $this->service()->claims($actor, $filters), 'Claims.', self::CONTEXT);
    }

    /** POST api/university/expense-claims/entitlement (same body as create; nothing is saved) */
    public function entitlement()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->entitlement($actor, $this->body()), 'Entitlement worked out.', self::CONTEXT);
    }

    /** GET | PUT api/university/expense-claims/{id} */
    public function claim(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateClaim($actor, (int) $id, $this->body()), 'Claim saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->claim($actor, (int) $id), 'Claim.', self::CONTEXT);
    }

    /** POST api/university/expense-claims/{id}/(submit|cancel|review|allow-late) */
    public function claimAction(string $id, string $action)
    {
        $messages = ['submit' => 'Claim sent for approval.', 'cancel' => 'Claim cancelled.', 'review' => 'Amounts changed.', 'allow-late' => 'Late claim allowed.'];
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'submit':
                    return $this->service()->submitClaim($actor, (int) $id);
                case 'cancel':
                    return $this->service()->cancelClaim($actor, (int) $id, $this->body());
                case 'review':
                    return $this->service()->reviewClaim($actor, (int) $id, $this->body());
                default:
                    return $this->service()->allowLate($actor, (int) $id, $this->body());
            }
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

    /** POST api/university/expense-claims/{id}/files (multipart: file, kind, claim_line_no?) */
    public function claimFiles(string $id)
    {
        $input = ['kind' => $this->input->post('kind', true), 'claim_line_no' => $this->input->post('claim_line_no', true)];
        $this->handle('POST', fn (array $actor) => $this->service()->addFile($actor, 'claim', (int) $id, $input, $this->uploadedFile()), 'File uploaded.', self::CONTEXT);
    }

    /** GET api/university/expense-claims/{id}/pdf -> application/pdf */
    public function pdf(string $id)
    {
        $this->handle('GET', function (array $actor) use ($id) {
            $file = $this->service()->claimPdf($actor, (int) $id);
            $this->sendFile($file['pdf'], $file['filename'], 'application/pdf');
        }, '', self::CONTEXT);
    }

    /** GET api/university/expense-files/{id}/download (files of requests and claims) */
    public function download(string $fileId)
    {
        $this->handle('GET', function (array $actor) use ($fileId) {
            $file = $this->service()->downloadFile($actor, (int) $fileId);
            $this->sendFile($file['content'], $file['name'], $file['mime']);
        }, '', self::CONTEXT);
    }

    private function filters(array $keys): array
    {
        $out = [];
        foreach ($keys as $key) {
            $out[$key] = $this->input->get($key, true);
        }

        return $out;
    }

    private function service(): UniversityExpenseClaimService
    {
        if ($this->service === null) {
            require_once APPPATH . 'libraries/certificates/CertificatePdfService.php';
            $this->config->load('certificates', true);
            $config = (array) $this->config->item('certificates');
            $pdf = new CertificatePdfService((string) ($config['certificate_storage_root'] ?? (APPPATH . 'cache/uniexp')));
            $this->service = new UniversityExpenseClaimService($this->UniversityExpenseModel, new UniversityScopeService($this->UniversityScopeModel), $this->buildWorkflowService(),
                $this->voucherPoster(), $this->auditCallback(), null, null, FCPATH . 'secure/uniexp/', $pdf);
        }

        return $this->service;
    }
}
