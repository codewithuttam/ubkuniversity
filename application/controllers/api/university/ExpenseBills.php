<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityExpenseBillService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * M9 vendor expense bills (no purchase order; M4 uni_exp_bill; paid through M8b vendor-payments with "bills") and recurring
 * schedules that make draft bills on each due date.
 * Routes: api/university/expense-bills*, expense-schedules*.
 * Docs: docs/api/university-module/expenses.md. Unit office (scope over the unit) and finance office. Needs tenant migrations 20261209_013 to 018.
 */
class ExpenseBills extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_expense_bills';
    private ?UniversityExpenseBillService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityExpenseModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/expense-bills?vendor_id=&status=&schedule_id=&q= | POST */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createBill($actor, $this->body()), 'Bill drafted.', self::CONTEXT);

            return;
        }
        $filters = [];
        foreach (['vendor_id', 'status', 'schedule_id', 'q'] as $key) {
            $filters[$key] = $this->input->get($key, true);
        }
        $this->handle('GET', fn (array $actor) => $this->service()->bills($actor, $filters), 'Bills.', self::CONTEXT);
    }

    /** GET | PUT api/university/expense-bills/{id} */
    public function bill(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateBill($actor, (int) $id, $this->body()), 'Bill saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->bill($actor, (int) $id), 'Bill.', self::CONTEXT);
    }

    /** POST api/university/expense-bills/{id}/(submit|cancel) — cancel: {reason, date?} */
    public function action(string $id, string $action)
    {
        $this->handle('POST', fn (array $actor) => $action === 'submit' ? $this->service()->submitBill($actor, (int) $id) : $this->service()->cancelBill($actor, (int) $id, $this->body()),
            $action === 'submit' ? 'Bill sent for approval.' : 'Bill cancelled.', self::CONTEXT);
    }

    /** POST api/university/expense-bills/{id}/files (multipart: file, kind) */
    public function files(string $id)
    {
        $input = ['kind' => $this->input->post('kind', true)];
        $this->handle('POST', fn (array $actor) => $this->service()->addFile($actor, (int) $id, $input, $this->uploadedFile()), 'File uploaded.', self::CONTEXT);
    }

    /** GET api/university/expense-bills/files/{fileId}/download */
    public function download(string $fileId)
    {
        $this->handle('GET', function (array $actor) use ($fileId) {
            $file = $this->service()->downloadFile($actor, (int) $fileId);
            $this->sendFile($file['content'], $file['name'], $file['mime']);
        }, '', self::CONTEXT);
    }

    /** GET api/university/expense-schedules?status=&vendor_id= | POST */
    public function schedules()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createSchedule($actor, $this->body()), 'Schedule added.', self::CONTEXT);

            return;
        }
        $filters = ['status' => $this->input->get('status', true), 'vendor_id' => $this->input->get('vendor_id', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->schedules($actor, $filters), 'Schedules.', self::CONTEXT);
    }

    /** PUT api/university/expense-schedules/{id} */
    public function schedule(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->updateSchedule($actor, (int) $id, $this->body()), 'Schedule saved.', self::CONTEXT);
    }

    /** POST api/university/expense-schedules/run {as_of?} */
    public function run()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->runSchedules($actor, $this->body()), 'Scheduled bills made.', self::CONTEXT);
    }

    private function service(): UniversityExpenseBillService
    {
        if ($this->service === null) {
            $this->service = new UniversityExpenseBillService($this->UniversityExpenseModel, new UniversityScopeService($this->UniversityScopeModel), $this->buildWorkflowService(),
                $this->voucherPoster(), $this->auditCallback(), null, null, FCPATH . 'secure/uniexp/');
        }

        return $this->service;
    }
}
