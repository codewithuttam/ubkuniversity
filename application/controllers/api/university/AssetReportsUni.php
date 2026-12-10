<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityAssetReportService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * M11 reports: fixed asset schedule, register summary, dead stock register, awaiting registration / invoice,
 * contracts expiring, assets without cover, condemned assets, disposals, consistency.
 * Routes: api/university/asset-reports/{report}.
 * Docs: docs/api/university-module/assets.md. Needs tenant migration 20261209_020.
 */
class AssetReportsUni extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_asset_reports';

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityAssetModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/asset-reports/(schedule|register|dead-stock|awaiting|expiring|uncovered|condemned|disposals|consistency) */
    public function report(string $name)
    {
        $q = [];
        foreach (['from', 'to', 'org_unit_id', 'location_id', 'days', 'contract_kind', 'date'] as $key) {
            if (($v = $this->input->get($key, true)) !== null) {
                $q[$key] = $v;
            }
        }
        $this->handle('GET', function (array $actor) use ($name, $q) {
            $s = new UniversityAssetReportService($this->UniversityAssetModel, new UniversityScopeService($this->UniversityScopeModel));
            switch ($name) {
                case 'schedule':
                    return $s->schedule($actor, $q);
                case 'register':
                    return $s->registerSummary($actor);
                case 'dead-stock':
                    return $s->deadStock($actor, $q);
                case 'awaiting':
                    return $s->awaiting($actor);
                case 'expiring':
                    return $s->expiring($actor, $q);
                case 'uncovered':
                    return $s->uncovered($actor, $q);
                case 'condemned':
                    return $s->condemned($actor);
                case 'disposals':
                    return $s->disposed($actor, $q);
            }

            return $s->consistency($actor);
        }, 'Asset report.', self::CONTEXT);
    }
}
