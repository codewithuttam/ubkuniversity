<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityVendorPaymentService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * University vendor payments with TDS, procurement settings and payables reports (module M8b).
 * Approval through api/university/approvals (M4 chain uni_proc_payment). Routes: api/university/
 * proc-settings, tds-rates*, paying-accounts, vendor-payments*, proc-reports/(msme-dues|vendor-outstanding|tds-register).
 * Docs: docs/api/university-module/payables.md. Finance office writes; purchase and store offices read.
 * Needs tenant migrations 20261209_013 to 016 and the accounts tables.
 */
class VendorPayments extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_vendor_payments';
    private ?UniversityVendorPaymentService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityPayablesModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET | PUT api/university/proc-settings */
    public function settings()
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->saveSettings($actor, $this->body()), 'Settings saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->settings($actor), 'Settings.', self::CONTEXT);
    }

    /** GET | POST api/university/tds-rates */
    public function tdsRates()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->saveTdsRate($actor, null, $this->body()), 'TDS rate added.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->tdsRates($actor), 'TDS rates.', self::CONTEXT);
    }

    /** PUT api/university/tds-rates/{id} */
    public function tdsRate(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->saveTdsRate($actor, (int) $id, $this->body()), 'TDS rate saved.', self::CONTEXT);
    }

    /** GET api/university/paying-accounts?date= */
    public function payingAccounts()
    {
        $filters = ['date' => $this->input->get('date', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->payingAccounts($actor, $filters), 'Paying accounts.', self::CONTEXT);
    }

    /** GET api/university/vendor-payments?vendor_id=&status=&q= | POST */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createPayment($actor, $this->body()), 'Payment drafted.', self::CONTEXT);

            return;
        }
        $filters = [];
        foreach (['vendor_id', 'status', 'q'] as $key) {
            $filters[$key] = $this->input->get($key, true);
        }
        $this->handle('GET', fn (array $actor) => $this->service()->payments($actor, $filters), 'Payments.', self::CONTEXT);
    }

    /** POST api/university/vendor-payments/tds-preview */
    public function tdsPreview()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->tdsPreview($actor, $this->body()), 'TDS worked out.', self::CONTEXT);
    }

    /** GET | PUT api/university/vendor-payments/{id} */
    public function payment(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updatePayment($actor, (int) $id, $this->body()), 'Payment saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->payment($actor, (int) $id), 'Payment.', self::CONTEXT);
    }

    /** POST api/university/vendor-payments/{id}/(submit|cancel) — cancel: {reason, date?} */
    public function action(string $id, string $action)
    {
        $this->handle('POST', fn (array $actor) => $action === 'submit' ? $this->service()->submitPayment($actor, (int) $id) : $this->service()->cancelPayment($actor, (int) $id, $this->body()),
            $action === 'submit' ? 'Payment sent for approval.' : 'Payment cancelled.', self::CONTEXT);
    }

    /** GET api/university/vendor-payments/{id}/pdf -> application/pdf (payment advice) */
    public function pdf(string $id)
    {
        $this->handle('GET', function (array $actor) use ($id) {
            $file = $this->service()->paymentPdf($actor, (int) $id);
            $this->sendFile($file['pdf'], $file['filename'], 'application/pdf');
        }, '', self::CONTEXT);
    }

    /** GET api/university/proc-reports/(msme-dues|vendor-outstanding|tds-register) */
    public function report(string $name)
    {
        $filters = [];
        foreach (['as_of', 'vendor_id', 'from', 'to', 'section'] as $key) {
            $filters[$key] = $this->input->get($key, true);
        }
        $this->handle('GET', function (array $actor) use ($name, $filters) {
            switch ($name) {
                case 'msme-dues':
                    return $this->service()->msmeDues($actor, $filters);
                case 'vendor-outstanding':
                    return $this->service()->outstanding($actor, $filters);
                default:
                    return $this->service()->tdsRegister($actor, $filters);
            }
        }, 'Report.', self::CONTEXT);
    }

    private function service(): UniversityVendorPaymentService
    {
        if ($this->service === null) {
            require_once APPPATH . 'libraries/certificates/CertificatePdfService.php';
            $this->config->load('certificates', true);
            $config = (array) $this->config->item('certificates');
            $pdf = new CertificatePdfService((string) ($config['certificate_storage_root'] ?? (APPPATH . 'cache/uniproc')));
            $this->service = new UniversityVendorPaymentService($this->UniversityPayablesModel, new UniversityScopeService($this->UniversityScopeModel), $this->buildWorkflowService(),
                $this->voucherPoster(), $this->auditCallback(), null, null, $pdf);
        }

        return $this->service;
    }
}
