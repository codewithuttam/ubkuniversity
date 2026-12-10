<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityReceiptService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * University goods receipts, inspection, service acceptance and short-close (module M8b).
 * Routes: api/university/goods-receipts*, service-acceptances, purchase-orders/{id}/short-close,
 * proc-reports/grn-pending-invoice. Docs: docs/api/university-module/payables.md.
 * Store / purchase office record and accept; named inspectors inspect; the requesting unit accepts
 * services. Needs tenant migrations 20261209_013 to 016.
 */
class GoodsReceipts extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_goods_receipts';
    private ?UniversityReceiptService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityPayablesModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/goods-receipts?order_id=&status=&receipt_kind=&q= | POST */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createReceipt($actor, $this->body()), 'Goods received.', self::CONTEXT);

            return;
        }
        $filters = [];
        foreach (['order_id', 'status', 'receipt_kind', 'q'] as $key) {
            $filters[$key] = $this->input->get($key, true);
        }
        $this->handle('GET', fn (array $actor) => $this->service()->receipts($actor, $filters), 'Receipts.', self::CONTEXT);
    }

    /** GET api/university/goods-receipts/receivable?order_id= */
    public function receivable()
    {
        $filters = ['order_id' => $this->input->get('order_id', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->receivable($actor, $filters), 'What can be received.', self::CONTEXT);
    }

    /** GET | PUT api/university/goods-receipts/{id} */
    public function receipt(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateReceipt($actor, (int) $id, $this->body()), 'Receipt saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->receipt($actor, (int) $id), 'Receipt.', self::CONTEXT);
    }

    /** POST api/university/goods-receipts/{id}/(inspect|accept|return|cancel) */
    public function action(string $id, string $action)
    {
        $messages = ['inspect' => 'Inspection recorded.', 'accept' => 'Receipt accepted.', 'return' => 'Returned goods recorded.', 'cancel' => 'Receipt cancelled.'];
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'inspect':
                    return $this->service()->inspect($actor, (int) $id, $this->body());
                case 'accept':
                    return $this->service()->accept($actor, (int) $id, $this->body());
                case 'return':
                    return $this->service()->markReturned($actor, (int) $id, $this->body());
                default:
                    return $this->service()->cancel($actor, (int) $id, $this->body());
            }
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

    /** GET api/university/goods-receipts/{id}/pdf -> application/pdf */
    public function pdf(string $id)
    {
        $this->handle('GET', function (array $actor) use ($id) {
            $file = $this->service()->receiptPdf($actor, (int) $id);
            $this->sendFile($file['pdf'], $file['filename'], 'application/pdf');
        }, '', self::CONTEXT);
    }

    /** POST api/university/service-acceptances {order_id, accepted_on?, remarks?, lines, rating?} */
    public function serviceAcceptance()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->acceptService($actor, $this->body()), 'Service accepted.', self::CONTEXT);
    }

    /** POST api/university/purchase-orders/{id}/short-close {reason} */
    public function shortClose(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->shortClose($actor, (int) $id, $this->body()), 'Purchase order short-closed.', self::CONTEXT);
    }

    /** GET api/university/proc-reports/grn-pending-invoice */
    public function pendingInvoice()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->pendingInvoice($actor), 'Accepted, not yet invoiced.', self::CONTEXT);
    }

    private function service(): UniversityReceiptService
    {
        if ($this->service === null) {
            require_once APPPATH . 'libraries/certificates/CertificatePdfService.php';
            $this->config->load('certificates', true);
            $config = (array) $this->config->item('certificates');
            $pdf = new CertificatePdfService((string) ($config['certificate_storage_root'] ?? (APPPATH . 'cache/uniproc')));
            $this->service = new UniversityReceiptService($this->UniversityPayablesModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback(), null, null, $pdf,
                function (array $actor, array $receipt, array $lines, string $date, array $input): ?array {
                    // M10: when university stores are live, accepted goods go into a store (tenant migration 019).
                    require_once APPPATH . 'libraries/university/UniversityStockMoveService.php';
                    $this->load->model('UniversityInventoryModel');

                    return (new UniversityStockMoveService($this->UniversityInventoryModel, new UniversityScopeService($this->UniversityScopeModel), null, $this->auditCallback()))
                        ->receiveGrn($actor, $receipt, $lines, $date, $input);
                },
                function (array $actor, array $receipt, array $lines, string $date): array {
                    // M11: when university fixed assets are live, capital lines go to the asset queue (tenant migration 020).
                    require_once APPPATH . 'libraries/university/UniversityAssetRegisterService.php';
                    $this->load->model('UniversityAssetModel');

                    return (new UniversityAssetRegisterService($this->UniversityAssetModel, new UniversityScopeService($this->UniversityScopeModel), null, $this->auditCallback()))
                        ->receiveGrn($actor, $receipt, $lines, $date);
                });
        }

        return $this->service;
    }
}
