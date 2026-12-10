<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityVendorInvoiceService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * University vendor invoices with three-way match (module M8b). A mismatch is approved through
 * api/university/approvals (M4 chain uni_proc_invoice_exception). Routes: api/university/vendor-invoices*.
 * Docs: docs/api/university-module/payables.md. Finance office writes; purchase and store offices read.
 * Needs tenant migrations 20261209_013 to 016 and the accounts tables.
 */
class VendorInvoices extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_vendor_invoices';
    private ?UniversityVendorInvoiceService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityPayablesModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/vendor-invoices?order_id=&vendor_id=&status=&payment_status=&q= | POST */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createInvoice($actor, $this->body()), 'Invoice recorded.', self::CONTEXT);

            return;
        }
        $filters = [];
        foreach (['order_id', 'vendor_id', 'status', 'payment_status', 'q'] as $key) {
            $filters[$key] = $this->input->get($key, true);
        }
        $this->handle('GET', fn (array $actor) => $this->service()->invoices($actor, $filters), 'Invoices.', self::CONTEXT);
    }

    /** GET | PUT api/university/vendor-invoices/{id} */
    public function invoice(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateInvoice($actor, (int) $id, $this->body()), 'Invoice saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->invoice($actor, (int) $id), 'Invoice.', self::CONTEXT);
    }

    /** POST api/university/vendor-invoices/{id}/(match|approve|submit-exception|cancel) */
    public function action(string $id, string $action)
    {
        $messages = ['match' => 'Invoice matched.', 'approve' => 'Invoice approved and posted.', 'submit-exception' => 'Invoice sent for exception approval.', 'cancel' => 'Invoice cancelled.'];
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'match':
                    return $this->service()->match($actor, (int) $id);
                case 'approve':
                    return $this->service()->approve($actor, (int) $id);
                case 'submit-exception':
                    return $this->service()->submitException($actor, (int) $id, $this->body());
                default:
                    return $this->service()->cancel($actor, (int) $id, $this->body());
            }
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

    /** POST (multipart: file) | GET api/university/vendor-invoices/{id}/attachment */
    public function attachment(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->uploadFile($actor, (int) $id, $this->uploadedFile()), 'Scanned invoice uploaded.', self::CONTEXT);

            return;
        }
        $this->handle('GET', function (array $actor) use ($id) {
            $file = $this->service()->downloadFile($actor, (int) $id);
            $this->sendFile($file['content'], $file['name'], $file['mime']);
        }, '', self::CONTEXT);
    }

    private function service(): UniversityVendorInvoiceService
    {
        if ($this->service === null) {
            $this->service = new UniversityVendorInvoiceService($this->UniversityPayablesModel, new UniversityScopeService($this->UniversityScopeModel), $this->buildWorkflowService(),
                $this->voucherPoster(), $this->auditCallback(), null, null, FCPATH . 'secure/uniproc/');
        }

        return $this->service;
    }
}
