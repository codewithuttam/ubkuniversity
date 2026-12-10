<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityFacultySetupService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * U11a setup: settings and going live, the setup check, pay matrix, DA rates, designation map, options.
 * Routes: api/university/fac-settings*, fac-setup-check, fac-options, pay-levels*, da-rates*, fac-designation-map*.
 * Docs: docs/api/university-module/faculty-career.md. Needs tenant migration 20261210_022.
 */
class FacultySetup extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_faculty_setup';
    private ?UniversityFacultySetupService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityFacultyModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET | PUT api/university/fac-settings */
    public function settings()
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->saveSettings($actor, $this->body()), 'Faculty career settings saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->settings($actor), 'Faculty career settings.', self::CONTEXT);
    }

    /** POST api/university/fac-settings/go-live {confirm: true} */
    public function goLive()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->goLive($actor, $this->body()), 'Faculty career switched on.', self::CONTEXT);
    }

    /** GET api/university/fac-setup-check */
    public function check()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->setupCheck($actor), 'Faculty career setup check.', self::CONTEXT);
    }

    /** GET api/university/fac-options */
    public function options()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->options($actor), 'Faculty career options.', self::CONTEXT);
    }

    /** GET api/university/pay-levels?matrix_version= | POST */
    public function levels()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->saveLevel($actor, null, $this->body()), 'Pay level added.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->levels($actor, ['matrix_version' => $this->input->get('matrix_version', true)]), 'Pay matrix.', self::CONTEXT);
    }

    /** POST api/university/pay-levels/sample */
    public function sample()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->sampleMatrix($actor), 'UGC academic pay levels added. Check them against the notified matrix.', self::CONTEXT);
    }

    /** PUT | DELETE api/university/pay-levels/{id} */
    public function level(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'DELETE') {
            $this->handle('DELETE', fn (array $actor) => $this->service()->deleteLevel($actor, (int) $id), 'Pay level deleted.', self::CONTEXT);

            return;
        }
        $this->handle('PUT', fn (array $actor) => $this->service()->saveLevel($actor, (int) $id, $this->body()), 'Pay level saved.', self::CONTEXT);
    }

    /** GET | POST api/university/da-rates */
    public function daRates()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->addDaRate($actor, $this->body()), 'DA rate added.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->daRates($actor), 'DA rates.', self::CONTEXT);
    }

    /** DELETE api/university/da-rates/{id} */
    public function daRate(string $id)
    {
        $this->handle('DELETE', fn (array $actor) => $this->service()->deleteDaRate($actor, (int) $id), 'DA rate deleted.', self::CONTEXT);
    }

    /** GET api/university/fac-designation-map */
    public function designationMap()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->designationMap($actor), 'Designation map.', self::CONTEXT);
    }

    /** PUT api/university/fac-designation-map/{designation id} */
    public function designation(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->saveDesignationMap($actor, (int) $id, $this->body()), 'Designation map saved.', self::CONTEXT);
    }

    private function service(): UniversityFacultySetupService
    {
        return $this->service ??= new UniversityFacultySetupService($this->UniversityFacultyModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback());
    }
}
