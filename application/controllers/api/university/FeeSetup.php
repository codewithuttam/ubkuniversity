<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityFeeSetupService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * U7 setup: settings and going live, the setup check, fee type rules, instalment plans, concession and scholarship schemes, refund policies.
 * Routes: api/university/fee-settings*, fee-setup-check, fee-types*, fee-plans*, fee-concession-schemes*, scholarship-schemes*, fee-refund-policies*.
 * Docs: docs/api/university-module/student-finance.md. Needs tenant migration 20261210_021.
 */
class FeeSetup extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_fee_setup';
    private ?UniversityFeeSetupService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityFeeModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET | PUT api/university/fee-settings */
    public function settings()
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->saveSettings($actor, $this->body()), 'Student finance settings saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->settings($actor), 'Student finance settings.', self::CONTEXT);
    }

    /** POST api/university/fee-settings/go-live {confirm: true} */
    public function goLive()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->goLive($actor, $this->body()), 'Student finance switched on.', self::CONTEXT);
    }

    /** GET api/university/fee-setup-check?academy_year_id= */
    public function check()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->setupCheck($actor, ['academy_year_id' => $this->input->get('academy_year_id', true)]), 'Student finance setup check.', self::CONTEXT);
    }

    /** GET api/university/fee-types */
    public function feeTypes()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->feeTypes($actor), 'Fee types.', self::CONTEXT);
    }

    /** PUT api/university/fee-types/{id} */
    public function feeType(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->saveFeeType($actor, (int) $id, $this->body()), 'Fee type rule saved.', self::CONTEXT);
    }

    /** GET | POST api/university/fee-plans */
    public function plans()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->savePlan($actor, null, $this->body()), 'Instalment plan added.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->plans($actor), 'Instalment plans.', self::CONTEXT);
    }

    /** PUT api/university/fee-plans/{id} */
    public function plan(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->savePlan($actor, (int) $id, $this->body()), 'Instalment plan saved.', self::CONTEXT);
    }

    /** GET | POST api/university/fee-concession-schemes, scholarship-schemes ($kind concession | scholarship) */
    public function schemes(string $kind)
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->saveScheme($actor, $kind, null, $this->body()), 'Scheme added.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->schemes($actor, $kind, ['status' => $this->input->get('status', true)]), 'Schemes.', self::CONTEXT);
    }

    /** PUT api/university/fee-concession-schemes/{id}, scholarship-schemes/{id} */
    public function scheme(string $kind, string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->saveScheme($actor, $kind, (int) $id, $this->body()), 'Scheme saved.', self::CONTEXT);
    }

    /** GET | POST api/university/fee-refund-policies */
    public function policies()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->savePolicy($actor, null, $this->body()), 'Refund policy added.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->policies($actor), 'Refund policies.', self::CONTEXT);
    }

    /** PUT api/university/fee-refund-policies/{id} */
    public function policy(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->savePolicy($actor, (int) $id, $this->body()), 'Refund policy saved.', self::CONTEXT);
    }

    /** POST api/university/fee-refund-policies/ugc-default */
    public function ugcDefault()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->ugcDefault($actor), 'UGC refund policy added.', self::CONTEXT);
    }

    private function service(): UniversityFeeSetupService
    {
        return $this->service ??= new UniversityFeeSetupService($this->UniversityFeeModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback());
    }
}
