<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityPhdReportService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityPhdController.php';

/**
 * U8 reports: dashboard, register, supervisor load, progress due, period alerts, evaluation follow-up, NAAC / NIRF / AISHE figures.
 * Routes: api/university/phd-reports/{report}. Docs: docs/api/university-module/phd.md. Needs tenant migration 20261211_025.
 */
class PhdReports extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityPhdController;

    private const CONTEXT = 'university_phd_reports';

    public function __construct()
    {
        parent::__construct();
        $this->loadPhd();
    }

    /** GET api/university/phd-reports/(dashboard|register|supervisor-load|progress-due|period-alerts|evaluation|figures) */
    public function report(string $name)
    {
        $this->handle('GET', function (array $actor) use ($name) {
            $s = new UniversityPhdReportService($this->UniversityPhdModel, $this->phdScopes());
            switch ($name) {
                case 'dashboard':
                    return $s->dashboard($actor);
                case 'register':
                    return $s->register($actor, $this->query(['stage', 'org_unit_id', 'mode', 'route', 'admitted_from', 'admitted_to']));
                case 'supervisor-load':
                    return $s->supervisorLoad($actor);
                case 'progress-due':
                    return $s->progressDueList($actor, $this->query(['days']));
                case 'period-alerts':
                    return $s->periodAlerts($actor, $this->query(['days']));
                case 'evaluation':
                    return $s->evaluation($actor);
                case 'figures':
                    return $s->figures($actor, $this->query(['from', 'to']));
            }
            throw UniversityException::notFound('Unknown report.');
        }, 'PhD report.', self::CONTEXT);
    }
}
