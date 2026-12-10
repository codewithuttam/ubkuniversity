<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityRequisitionService.php';
require_once APPPATH . 'libraries/university/UniversityPurchaseOrderService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * University procurement settings and reports (module M8a): options,
 * procurement methods, number patterns, open orders and requisition status.
 * Routes: api/university/proc-*. Docs: docs/api/university-module/procurement.md.
 * Purchase office (administrator or purchase_officer) writes; finance office reads.
 * Needs tenant migrations 20261209_013, 014 and 015.
 */
class Procurement extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_procurement';

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityProcurementModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/proc-options */
    public function options()
    {
        $this->handle('GET', fn (array $actor) => $this->requisitions()->options($actor), 'Procurement options.', self::CONTEXT);
    }

    /** GET | POST api/university/proc-methods */
    public function methods()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->requisitions()->createMethod($actor, $this->body()), 'Procurement method created.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->requisitions()->methods($actor), 'Procurement methods.', self::CONTEXT);
    }

    /** PUT api/university/proc-methods/{id} */
    public function method(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->requisitions()->updateMethod($actor, (int) $id, $this->body()), 'Procurement method saved.', self::CONTEXT);
    }

    /** GET | PUT api/university/proc-number-series {proc_requisition?: {pattern}, proc_order?: {pattern}} */
    public function numberSeries()
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->requisitions()->saveNumberSeries($actor, $this->body()), 'Number patterns saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->requisitions()->numberSeries($actor), 'Number patterns.', self::CONTEXT);
    }

    /** GET api/university/proc-reports/open-orders */
    public function openOrders()
    {
        $this->handle('GET', fn (array $actor) => $this->orders()->openOrders($actor), 'Open purchase orders.', self::CONTEXT);
    }

    /** GET api/university/proc-reports/requisition-status */
    public function requisitionStatus()
    {
        $this->handle('GET', fn (array $actor) => $this->orders()->requisitionStatus($actor), 'Requisitions waiting to be ordered.', self::CONTEXT);
    }

    private function requisitions(): UniversityRequisitionService
    {
        return new UniversityRequisitionService($this->UniversityProcurementModel, new UniversityScopeService($this->UniversityScopeModel), null, $this->auditCallback());
    }

    private function orders(): UniversityPurchaseOrderService
    {
        return new UniversityPurchaseOrderService($this->UniversityProcurementModel, new UniversityScopeService($this->UniversityScopeModel), null, $this->auditCallback());
    }
}
