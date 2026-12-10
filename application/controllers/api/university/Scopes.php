<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityScopeService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * University positions and staff scopes API (module M3 / U1c).
 * Routes: application/config/routes.php (api/university/...).
 * Docs: docs/api/university-module/scopes-and-approvals.md.
 * Reads: admin and staff. Writes: branch administrator only (service).
 * Needs tenant migration 20261205_003_uni_user_scopes (503 until it has run).
 */
class Scopes extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_scopes';
    private ?UniversityScopeService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET | POST api/university/positions */
    public function positions()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->savePosition($actor, null, $this->body()), 'Position created.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->positions($actor), 'Positions.', self::CONTEXT);
    }

    /** PUT api/university/positions/{code} */
    public function position(string $code)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->savePosition($actor, $code, $this->body()), 'Position updated.', self::CONTEXT);
    }

    /** GET api/university/scopes?org_unit_id=&staff_id=&position_code=&status= | POST api/university/scopes */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->assign($actor, $this->body()), 'Scope assigned.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->scopes($actor, [
            'org_unit_id'   => $this->input->get('org_unit_id', true),
            'staff_id'      => $this->input->get('staff_id', true),
            'position_code' => $this->input->get('position_code', true),
            'status'        => $this->input->get('status', true) ?: 'active',
        ]), 'Scopes.', self::CONTEXT);
    }

    /** PUT api/university/scopes/{id} - dates, descendants, primary, or {"status":"inactive"} to end it */
    public function scope(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->updateScope($actor, (int) $id, $this->body()), 'Scope updated.', self::CONTEXT);
    }

    /** GET api/university/my-units - org unit ids the signed-in staff member may act on */
    public function myUnits()
    {
        $this->handle('GET', function (array $actor) {
            $this->service()->positions($actor);   // installed + university checks

            return ['all_units' => $actor['is_admin'], 'org_unit_ids' => $actor['is_admin'] ? [] : $this->service()->unitIdsFor($actor['branch_id'], $actor['id'])];
        }, 'My units.', self::CONTEXT);
    }

    private function service(): UniversityScopeService
    {
        if ($this->service === null) {
            $this->service = new UniversityScopeService($this->UniversityScopeModel, null, $this->auditCallback());
        }

        return $this->service;
    }
}
