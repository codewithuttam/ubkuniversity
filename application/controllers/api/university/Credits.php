<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityCreditService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * Credit transfer and Academic Bank of Credits API (module U3, E3-Q6).
 * Routes: application/config/routes.php (api/university/...).
 * Docs: docs/api/university-module/students.md.
 * Administrator: everything. Staff: students of programmes in their scope;
 * ABC status and CSV export are administrator only (service).
 * Needs tenant migration 20261206_007.
 */
class Credits extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_credits';
    private ?UniversityCreditService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityStudentModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/credit-transfers?student_academic_id=&status=&source_type= | POST */
    public function transfers()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createCreditTransfer($actor, $this->body()), 'Credit transfer created.', self::CONTEXT);

            return;
        }
        $filters = [];
        foreach (['student_academic_id', 'status', 'source_type'] as $key) {
            $filters[$key] = $this->input->get($key, true);
        }
        $this->handle('GET', fn (array $actor) => $this->service()->creditTransfers($actor, $filters), 'Credit transfers.', self::CONTEXT);
    }

    /** GET | PUT | DELETE api/university/credit-transfers/{id} */
    public function transfer(string $id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateCreditTransfer($actor, (int) $id, $this->body()), 'Credit transfer updated.', self::CONTEXT);

            return;
        }
        if ($method === 'DELETE') {
            $this->handle('DELETE', fn (array $actor) => $this->service()->deleteCreditTransfer($actor, (int) $id), 'Credit transfer deleted.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->creditTransferDetail($actor, (int) $id), 'Credit transfer.', self::CONTEXT);
    }

    /** POST api/university/credit-transfers/{id}/submit */
    public function submitTransfer(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->submitCreditTransfer($actor, (int) $id), 'Credit transfer submitted for approval.', self::CONTEXT);
    }

    /** GET api/university/abc-transactions?student_academic_id=&status=&txn_type=&academy_year_id=&upload_batch= | POST */
    public function abc()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createAbc($actor, $this->body()), 'ABC entry recorded.', self::CONTEXT);

            return;
        }
        $filters = [];
        foreach (['student_academic_id', 'status', 'txn_type', 'academy_year_id', 'upload_batch'] as $key) {
            $filters[$key] = $this->input->get($key, true);
        }
        $this->handle('GET', fn (array $actor) => $this->service()->abcTransactions($actor, $filters), 'ABC entries.', self::CONTEXT);
    }

    /** POST api/university/abc-transactions/status */
    public function abcStatus()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->setAbcStatus($actor, $this->body()), 'ABC entries updated.', self::CONTEXT);
    }

    /** POST api/university/abc-transactions/export */
    public function abcExport()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->exportAbc($actor, $this->body()), 'ABC entries exported.', self::CONTEXT);
    }

    private function service(): UniversityCreditService
    {
        if ($this->service === null) {
            $this->service = new UniversityCreditService($this->UniversityStudentModel, new UniversityScopeService($this->UniversityScopeModel), $this->buildWorkflowService(), $this->auditCallback());
        }

        return $this->service;
    }
}
