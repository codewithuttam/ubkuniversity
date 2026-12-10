<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityStockCountService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * M10 physical verification: plan, start (store frozen), record, sign, submit (difference adjustment to M4 uni_inv_adjustment), cancel, count sheet PDF.
 * Routes: api/university/stock-counts[/{id}[/(start|record|sign|submit|cancel)|/pdf]].
 * Docs: docs/api/university-module/inventory.md. Needs tenant migrations 20261209_013 to 016 and 019.
 */
class StockCounts extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_stock_counts';
    private ?UniversityStockCountService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityInventoryModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/stock-counts?status=&store_id= | POST */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createCount($actor, $this->body()), 'Count planned.', self::CONTEXT);

            return;
        }
        $filters = ['status' => $this->input->get('status', true), 'store_id' => $this->input->get('store_id', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->counts($actor, $filters), 'Stock counts.', self::CONTEXT);
    }

    /** GET api/university/stock-counts/{id} */
    public function count(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->count($actor, (int) $id), 'Stock count.', self::CONTEXT);
    }

    /** POST api/university/stock-counts/{id}/(start|record|sign|submit|cancel) */
    public function action(string $id, string $action)
    {
        $messages = ['start' => 'Count started; the store is frozen.', 'record' => 'Counts recorded.', 'sign' => 'Signed.', 'submit' => 'Count submitted.', 'cancel' => 'Count cancelled.'];
        $this->handle('POST', function (array $actor) use ($id, $action) {
            $s = $this->service();
            switch ($action) {
                case 'start':
                    return $s->startCount($actor, (int) $id);
                case 'record':
                    return $s->record($actor, (int) $id, $this->body());
                case 'sign':
                    return $s->sign($actor, (int) $id);
                case 'submit':
                    return $s->submit($actor, (int) $id);
            }

            return $s->cancel($actor, (int) $id, $this->body());
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

    /** GET api/university/stock-counts/{id}/pdf */
    public function pdf(string $id)
    {
        $this->handle('GET', function (array $actor) use ($id) {
            $file = $this->service()->pdf($actor, (int) $id);
            $this->sendFile($file['pdf'], $file['filename'], 'application/pdf');
        }, '', self::CONTEXT);
    }

    private function service(): UniversityStockCountService
    {
        if ($this->service === null) {
            require_once APPPATH . 'libraries/certificates/CertificatePdfService.php';
            $this->config->load('certificates', true);
            $config = (array) $this->config->item('certificates');
            $this->service = new UniversityStockCountService($this->UniversityInventoryModel, new UniversityScopeService($this->UniversityScopeModel), $this->buildWorkflowService(), $this->auditCallback(),
                null, null, new CertificatePdfService((string) ($config['certificate_storage_root'] ?? (APPPATH . 'cache/uniproc'))));
        }

        return $this->service;
    }
}
