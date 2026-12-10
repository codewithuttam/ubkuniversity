<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityPurchaseOrderService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * University purchase orders (module M8a), built from approved requisition
 * lines. Approval through api/university/approvals (M4 chain uni_proc_order).
 * Routes: api/university/purchase-orders*. Docs: docs/api/university-module/procurement.md.
 * Purchase office writes; finance office reads. Needs tenant migrations 20261209_013, 014 and 015.
 */
class PurchaseOrders extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_purchase_orders';
    private ?UniversityPurchaseOrderService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityProcurementModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/purchase-orders?status=&vendor_id=&year_id=&q= | POST */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createOrder($actor, $this->body()), 'Purchase order created.', self::CONTEXT);

            return;
        }
        $filters = [];
        foreach (['status', 'vendor_id', 'year_id', 'q'] as $key) {
            $filters[$key] = $this->input->get($key, true);
        }
        $this->handle('GET', fn (array $actor) => $this->service()->orders($actor, $filters), 'Purchase orders.', self::CONTEXT);
    }

    /** GET | PUT api/university/purchase-orders/{id} */
    public function order(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateOrder($actor, (int) $id, $this->body()), 'Purchase order saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->order($actor, (int) $id), 'Purchase order.', self::CONTEXT);
    }

    /** PUT api/university/purchase-orders/{id}/quotations {quotations, lowest_not_chosen_reason?} */
    public function quotations(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->saveQuotations($actor, (int) $id, $this->body()), 'Quotations saved.', self::CONTEXT);
    }

    /** POST api/university/purchase-orders/{id}/(submit|amend|cancel) — amend / cancel: {reason} */
    public function action(string $id, string $action)
    {
        $messages = ['submit' => 'Purchase order sent for approval.', 'amend' => 'Amendment started.', 'cancel' => 'Purchase order cancelled.'];
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'submit':
                    return $this->service()->submitOrder($actor, (int) $id);
                case 'amend':
                    return $this->service()->amendOrder($actor, (int) $id, $this->body());
                default:
                    return $this->service()->cancelOrder($actor, (int) $id, $this->body());
            }
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

    /** POST api/university/purchase-orders/{id}/amend/withdraw */
    public function withdrawAmendment(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->withdrawAmendment($actor, (int) $id), 'Amendment withdrawn.', self::CONTEXT);
    }

    /** GET api/university/purchase-orders/{id}/versions */
    public function versions(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->versions($actor, (int) $id), 'Order versions.', self::CONTEXT);
    }

    /** GET api/university/purchase-orders/{id}/pdf -> application/pdf */
    public function pdf(string $id)
    {
        $this->handle('GET', function (array $actor) use ($id) {
            $file = $this->service()->orderPdf($actor, (int) $id);
            $this->sendFile($file['pdf'], $file['filename'], 'application/pdf');
        }, '', self::CONTEXT);
    }

    /** POST api/university/purchase-orders/{id}/attachments (multipart: file, kind, quotation_id?) */
    public function attachments(string $id)
    {
        $input = ['kind' => $this->input->post('kind', true), 'quotation_id' => $this->input->post('quotation_id', true)];
        $this->handle('POST', fn (array $actor) => $this->service()->uploadAttachment($actor, (int) $id, $input, $this->uploadedFile()), 'File uploaded.', self::CONTEXT);
    }

    /** GET api/university/purchase-orders/{id}/attachments/{fileId}/download */
    public function download(string $id, string $fileId)
    {
        $this->handle('GET', function (array $actor) use ($id, $fileId) {
            $file = $this->service()->downloadAttachment($actor, (int) $id, (int) $fileId);
            $this->sendFile($file['content'], $file['name'], $file['mime']);
        }, '', self::CONTEXT);
    }

    private function service(): UniversityPurchaseOrderService
    {
        if ($this->service === null) {
            require_once APPPATH . 'libraries/certificates/CertificatePdfService.php';
            $this->config->load('certificates', true);
            $config = (array) $this->config->item('certificates');
            $pdf = new CertificatePdfService((string) ($config['certificate_storage_root'] ?? (APPPATH . 'cache/uniproc')));
            $this->service = new UniversityPurchaseOrderService($this->UniversityProcurementModel, new UniversityScopeService($this->UniversityScopeModel),
                $this->buildWorkflowService(), $this->auditCallback(), null, null, FCPATH . 'secure/uniproc/', $pdf);
        }

        return $this->service;
    }
}
