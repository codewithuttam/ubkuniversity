<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityStockMoveService.php';
require_once APPPATH . 'libraries/university/UniversityStoreIndentService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * M10 stock documents: list / view / PDF of every document, opening stock, adjustments (M4 uni_inv_adjustment), transfers with in-transit.
 * Routes: api/university/stock-documents*, stock-openings[/from-products], stock-adjustments, stock-transfers[/{id}/(receive|cancel)].
 * Docs: docs/api/university-module/inventory.md. Needs tenant migrations 20261209_013 to 016 and 019.
 */
class StockMoves extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_stock_moves';
    private ?UniversityStockMoveService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityInventoryModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/stock-documents?doc_type=&status=&store_id=&org_unit_id=&from=&to=&adjust_kind=&direct=&acknowledged=&indent_id= */
    public function index()
    {
        $filters = [];
        foreach (['doc_type', 'status', 'store_id', 'org_unit_id', 'from', 'to', 'adjust_kind', 'direct', 'acknowledged', 'indent_id'] as $key) {
            $filters[$key] = $this->input->get($key, true);
        }
        $this->handle('GET', fn (array $actor) => $this->service()->documents($actor, $filters), 'Stock documents.', self::CONTEXT);
    }

    /** GET | PUT api/university/stock-documents/{id} (PUT: opening / adjustment while draft or returned) */
    public function document(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateDocument($actor, (int) $id, $this->body()), 'Document saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->document($actor, (int) $id), 'Stock document.', self::CONTEXT);
    }

    /** POST api/university/stock-documents/{id}/(submit|cancel) */
    public function action(string $id, string $action)
    {
        $this->handle('POST', fn (array $actor) => $action === 'submit' ? $this->service()->submitDocument($actor, (int) $id) : $this->service()->cancelDocument($actor, (int) $id, $this->body()),
            $action === 'submit' ? 'Sent for approval.' : 'Document cancelled.', self::CONTEXT);
    }

    /** GET api/university/stock-documents/{id}/pdf */
    public function pdf(string $id)
    {
        $this->handle('GET', function (array $actor) use ($id) {
            require_once APPPATH . 'libraries/certificates/CertificatePdfService.php';
            $this->config->load('certificates', true);
            $config = (array) $this->config->item('certificates');
            $notes = new UniversityStoreIndentService($this->UniversityInventoryModel, new UniversityScopeService($this->UniversityScopeModel), null, $this->auditCallback(), null, null,
                new CertificatePdfService((string) ($config['certificate_storage_root'] ?? (APPPATH . 'cache/uniproc'))));
            $file = $notes->documentPdf($actor, (int) $id);
            $this->sendFile($file['pdf'], $file['filename'], 'application/pdf');
        }, '', self::CONTEXT);
    }

    /** POST api/university/stock-openings */
    public function openings()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->createOpening($actor, $this->body()), 'Opening stock drafted.', self::CONTEXT);
    }

    /** POST api/university/stock-openings/from-products {store_id?} */
    public function openingFromProducts()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->openingFromProducts($actor, $this->body()), 'Opening stock drafted from product quantities.', self::CONTEXT);
    }

    /** POST api/university/stock-adjustments */
    public function adjustments()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->createAdjustment($actor, $this->body()), 'Adjustment drafted.', self::CONTEXT);
    }

    /** POST api/university/stock-transfers */
    public function transfers()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->createTransfer($actor, $this->body()), 'Transfer dispatched.', self::CONTEXT);
    }

    /** POST api/university/stock-transfers/{id}/(receive|cancel) */
    public function transferAction(string $id, string $action)
    {
        $this->handle('POST', fn (array $actor) => $action === 'receive' ? $this->service()->receiveTransfer($actor, (int) $id, $this->body()) : $this->service()->cancelTransfer($actor, (int) $id, $this->body()),
            $action === 'receive' ? 'Transfer received.' : 'Transfer cancelled.', self::CONTEXT);
    }

    private function service(): UniversityStockMoveService
    {
        return $this->service ??= new UniversityStockMoveService($this->UniversityInventoryModel, new UniversityScopeService($this->UniversityScopeModel), $this->buildWorkflowService(), $this->auditCallback());
    }
}
