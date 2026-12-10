<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityStoreReportService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * M10 reports: stock on hand, item ledger, movement summary, consumption, expiry, non-moving, in transit, serials, count variances, reorder
 * (+ make requisition into M8a), consistency. ?format=csv on stock-on-hand, item-ledger and consumption.
 * Routes: api/university/store-reports/{report}, store-reports/reorder/requisition.
 * Docs: docs/api/university-module/inventory.md. Needs tenant migrations 20261209_013 to 016 and 019.
 */
class StoreReports extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_store_reports';
    private ?UniversityStoreReportService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityInventoryModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/store-reports/(stock-on-hand|item-ledger|movement|consumption|expiry|non-moving|in-transit|serials|count-variances|reorder|consistency) */
    public function report(string $name)
    {
        $filters = [];
        foreach (['store_id', 'product_id', 'bin_id', 'group', 'format', 'from', 'to', 'org_unit_id', 'days', 'status', 'q', 'serial_id'] as $key) {
            $value = $this->input->get($key, true);
            if ($value !== null && $value !== '') {
                $filters[$key] = $value;
            }
        }
        $this->handle('GET', function (array $actor) use ($name, $filters) {
            $s = $this->service();
            $map = ['stock-on-hand' => fn () => $s->stockOnHand($actor, $filters), 'item-ledger' => fn () => $s->itemLedger($actor, $filters), 'movement' => fn () => $s->movementSummary($actor, $filters),
                'consumption' => fn () => $s->consumption($actor, $filters), 'expiry' => fn () => $s->expiry($actor, $filters), 'non-moving' => fn () => $s->nonMoving($actor, $filters),
                'in-transit' => fn () => $s->inTransit($actor), 'serials' => fn () => $s->serials($actor, $filters), 'count-variances' => fn () => $s->countVariances($actor, $filters),
                'reorder' => fn () => $s->reorder($actor, $filters), 'consistency' => fn () => $s->consistency($actor)];
            if (!isset($map[$name])) {
                throw UniversityException::notFound('Unknown report.');
            }
            $result = $map[$name]();
            if (isset($result['csv'])) {
                $this->sendFile($result['csv'], $result['filename'], 'text/csv');
            }

            return $result;
        }, 'Report.', self::CONTEXT);
    }

    /** POST api/university/store-reports/reorder/requisition {store_id, fund_id, budget_head_id?, purpose?, lines?} */
    public function requisition()
    {
        $this->handle('POST', function (array $actor) {
            require_once APPPATH . 'libraries/university/UniversityRequisitionService.php';
            $this->load->model('UniversityProcurementModel');
            $requisitions = new UniversityRequisitionService($this->UniversityProcurementModel, new UniversityScopeService($this->UniversityScopeModel), $this->buildWorkflowService(),
                $this->auditCallback(), null, null, FCPATH . 'secure/uniproc/');

            return $this->service()->makeRequisition($actor, $this->body(), $requisitions);
        }, 'Requisition drafted.', self::CONTEXT);
    }

    private function service(): UniversityStoreReportService
    {
        return $this->service ??= new UniversityStoreReportService($this->UniversityInventoryModel, new UniversityScopeService($this->UniversityScopeModel), null, $this->auditCallback());
    }
}
