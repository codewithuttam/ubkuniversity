<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityAdvanceService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * M9 advances (return, salary recovery), imprest (M4 uni_exp_imprest, close), staff payments (one payee, pay run, bank advice,
 * cancel) and the expense reports.
 * Routes: api/university/advances*, imprests*, expense-bank-accounts, expense-payables, expense-payments*, expense-reports/{name}.
 * Docs: docs/api/university-module/expenses.md. Payments and reports: finance office. Needs tenant migrations 20261209_013 to 018.
 */
class Advances extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_advances';
    private ?UniversityAdvanceService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityExpenseModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/advances?staff_id=&status=&advance_kind=&overdue=&mine= */
    public function index()
    {
        $filters = $this->filters(['staff_id', 'status', 'advance_kind', 'overdue', 'mine']);
        $this->handle('GET', fn (array $actor) => $this->service()->advances($actor, $filters), 'Advances.', self::CONTEXT);
    }

    /** GET api/university/advances/{id} */
    public function advance(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->advance($actor, (int) $id), 'Advance.', self::CONTEXT);
    }

    /** POST api/university/advances/{id}/(return|mark-recovery|recover) */
    public function advanceAction(string $id, string $action)
    {
        $messages = ['return' => 'Return recorded.', 'mark-recovery' => 'Salary recovery marked.', 'recover' => 'Salary recovery recorded.'];
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'return':
                    return $this->service()->returnAdvance($actor, (int) $id, $this->body());
                case 'mark-recovery':
                    return $this->service()->markRecovery($actor, (int) $id, $this->body());
                default:
                    return $this->service()->recover($actor, (int) $id, $this->body());
            }
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

    /** GET api/university/imprests?status=&mine= | POST */
    public function imprests()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createImprest($actor, $this->body()), 'Imprest drafted.', self::CONTEXT);

            return;
        }
        $filters = $this->filters(['status', 'mine']);
        $this->handle('GET', fn (array $actor) => $this->service()->imprests($actor, $filters), 'Imprests.', self::CONTEXT);
    }

    /** GET | PUT api/university/imprests/{id} */
    public function imprest(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateImprest($actor, (int) $id, $this->body()), 'Imprest saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->imprest($actor, (int) $id), 'Imprest.', self::CONTEXT);
    }

    /** POST api/university/imprests/{id}/(submit|cancel|close) */
    public function imprestAction(string $id, string $action)
    {
        $messages = ['submit' => 'Imprest sent for approval.', 'cancel' => 'Imprest cancelled.', 'close' => 'Imprest closed.'];
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'submit':
                    return $this->service()->submitImprest($actor, (int) $id);
                case 'cancel':
                    return $this->service()->cancelImprest($actor, (int) $id, $this->body());
                default:
                    return $this->service()->closeImprest($actor, (int) $id, $this->body());
            }
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

    /** GET api/university/expense-bank-accounts?date= */
    public function bankAccounts()
    {
        $filters = ['date' => $this->input->get('date', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->bankAccounts($actor, $filters), 'Paying and receiving accounts.', self::CONTEXT);
    }

    /** GET api/university/expense-payables?staff_id= */
    public function payables()
    {
        $filters = ['staff_id' => $this->input->get('staff_id', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->payables($actor, $filters), 'Payables.', self::CONTEXT);
    }

    /** GET api/university/expense-payments?staff_id=&status=&pay_run= | POST (one payee) */
    public function payments()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createPayment($actor, $this->body()), 'Payment made.', self::CONTEXT);

            return;
        }
        $filters = $this->filters(['staff_id', 'status', 'pay_run']);
        $this->handle('GET', fn (array $actor) => $this->service()->payments($actor, $filters), 'Payments.', self::CONTEXT);
    }

    /** POST api/university/expense-payments/pay-run */
    public function payRun()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->payRun($actor, $this->body()), 'Pay run made.', self::CONTEXT);
    }

    /** GET api/university/expense-payments/advice?pay_run=|payment_id= (JSON) */
    public function advice()
    {
        $filters = $this->filters(['pay_run', 'payment_id']);
        $this->handle('GET', fn (array $actor) => $this->service()->advice($actor, $filters), 'Bank advice.', self::CONTEXT);
    }

    /** GET api/university/expense-payments/advice/pdf?pay_run=|payment_id= -> application/pdf */
    public function advicePdf()
    {
        $filters = $this->filters(['pay_run', 'payment_id']);
        $this->handle('GET', function (array $actor) use ($filters) {
            $file = $this->service()->advicePdf($actor, $filters);
            $this->sendFile($file['pdf'], $file['filename'], 'application/pdf');
        }, '', self::CONTEXT);
    }

    /** GET api/university/expense-payments/{id} */
    public function payment(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->payment($actor, (int) $id), 'Payment.', self::CONTEXT);
    }

    /** POST api/university/expense-payments/{id}/cancel {reason, date?} */
    public function cancelPayment(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->cancelPayment($actor, (int) $id, $this->body()), 'Payment cancelled.', self::CONTEXT);
    }

    /** GET api/university/expense-reports/(advances-open|advances-overdue|recoveries|imprest-balances|by-unit|by-category|separations)?as_of=&from=&to= */
    public function report(string $name)
    {
        $filters = $this->filters(['as_of', 'from', 'to']);
        $this->handle('GET', fn (array $actor) => $this->service()->report($actor, $name, $filters), 'Report.', self::CONTEXT);
    }

    private function filters(array $keys): array
    {
        $out = [];
        foreach ($keys as $key) {
            $out[$key] = $this->input->get($key, true);
        }

        return $out;
    }

    private function service(): UniversityAdvanceService
    {
        if ($this->service === null) {
            require_once APPPATH . 'libraries/certificates/CertificatePdfService.php';
            $this->config->load('certificates', true);
            $config = (array) $this->config->item('certificates');
            $pdf = new CertificatePdfService((string) ($config['certificate_storage_root'] ?? (APPPATH . 'cache/uniexp')));
            $this->service = new UniversityAdvanceService($this->UniversityExpenseModel, new UniversityScopeService($this->UniversityScopeModel), $this->buildWorkflowService(),
                $this->voucherPoster(), $this->auditCallback(), null, null, $pdf);
        }

        return $this->service;
    }
}
