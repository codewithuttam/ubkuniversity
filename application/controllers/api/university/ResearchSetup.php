<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityResearchSetupService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * M13 setup: settings, setup check, options, agencies, agency heads, fellowship rates, research centres.
 * Routes: api/university/rsh-settings, rsh-setup-check, rsh-options, rsh-agencies, rsh-head-types*, rsh-fellowship-rates*, rsh-centres*.
 * Docs: docs/api/university-module/research.md. Needs tenant migration 20261210_024.
 */
class ResearchSetup extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_research_setup';
    private ?UniversityResearchSetupService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityResearchModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET | PUT api/university/rsh-settings */
    public function settings()
    {
        if ($this->verb() === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->saveSettings($actor, $this->body()), 'Research settings saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->settings($actor), 'Research settings.', self::CONTEXT);
    }

    /** GET api/university/rsh-setup-check */
    public function check()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->setupCheck($actor), 'Research setup check.', self::CONTEXT);
    }

    /** GET api/university/rsh-options */
    public function options()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->options($actor), 'Research options.', self::CONTEXT);
    }

    /** GET api/university/rsh-agencies?agency_type=&status= | POST (with id updates) */
    public function agencies()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->saveAgency($actor, $this->body()), 'Agency saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->agencies($actor, $this->query(['agency_type', 'status'])), 'Agencies.', self::CONTEXT);
    }

    /** GET | POST api/university/rsh-head-types (POST with id updates) */
    public function headTypes()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->saveHeadType($actor, $this->body()), 'Agency head saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->headTypes($actor), 'Agency heads.', self::CONTEXT);
    }

    /** POST api/university/rsh-head-types/sample */
    public function sampleHeadTypes()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->sampleHeadTypes($actor), 'Sample agency heads added.', self::CONTEXT);
    }

    /** GET | POST api/university/rsh-fellowship-rates */
    public function rates()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->saveRate($actor, $this->body()), 'Fellowship rate entered.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->rates($actor), 'Fellowship rates.', self::CONTEXT);
    }

    /** POST api/university/rsh-fellowship-rates/sample */
    public function sampleRates()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->sampleRates($actor), 'Sample fellowship rates added.', self::CONTEXT);
    }

    /** GET api/university/rsh-centres */
    public function centres()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->centres($actor), 'Research centres.', self::CONTEXT);
    }

    /** GET | PUT api/university/rsh-centres/{orgUnitId} */
    public function centre(string $id)
    {
        if ($this->verb() === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->saveCentre($actor, (int) $id, $this->body()), 'Research centre saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->centre($actor, (int) $id), 'Research centre.', self::CONTEXT);
    }

    /** POST api/university/rsh-centres/{orgUnitId}/(members|assets) */
    public function centreAction(string $id, string $action)
    {
        $this->handle('POST', fn (array $actor) => $action === 'members' ? $this->service()->centreMember($actor, (int) $id, $this->body())
            : $this->service()->centreAsset($actor, (int) $id, $this->body()), 'Research centre saved.', self::CONTEXT);
    }

    private function verb(): string
    {
        return (string) $this->input->server('REQUEST_METHOD');
    }

    private function query(array $keys): array
    {
        $out = [];
        foreach ($keys as $k) {
            $out[$k] = $this->input->get($k, true);
        }

        return $out;
    }

    private function service(): UniversityResearchSetupService
    {
        return $this->service ??= new UniversityResearchSetupService($this->UniversityResearchModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback());
    }
}
