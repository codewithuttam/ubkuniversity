<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityResearchReportService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * M13 reports and the NAAC criterion 3 figures (read-only data provider for the academic platform, L5).
 * Routes: api/university/rsh-reports/{kind}, rsh-staff/{id}/research. Docs: docs/api/university-module/research.md. Needs tenant migration 20261210_024.
 */
class ResearchReports extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_research_reports';
    private ?UniversityResearchReportService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityResearchModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/rsh-reports/(dashboard|register|uc-due|ending|engagements-ending|overhead|grants|consultancy|publications|naac) */
    public function report(string $kind)
    {
        $q = $this->query(['status', 'agency_id', 'org_unit_id', 'days', 'from', 'to']);
        $this->handle('GET', function (array $actor) use ($kind, $q) {
            $s = $this->service();
            switch ($kind) {
                case 'dashboard':
                    return $s->dashboard($actor);
                case 'register':
                    return $s->register($actor, $q);
                case 'uc-due':
                    return $s->ucDue($actor);
                case 'ending':
                    return $s->endingProjects($actor, $q);
                case 'engagements-ending':
                    return $s->engagementsEnding($actor, $q);
                case 'overhead':
                    return $s->overhead($actor, $q);
                case 'grants':
                    return $s->grants($actor, $q);
                case 'consultancy':
                    return $s->consultancyRevenue($actor, $q);
                case 'publications':
                    return $s->publications($actor, $q);
                case 'naac':
                    return $s->naac($actor, $q);
            }
            throw UniversityException::notFound('Report not found.');
        }, 'Research report.', self::CONTEXT);
    }

    /** GET api/university/rsh-staff/{id}/research */
    public function staff(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->staffResearch($actor, (int) $id), 'Research record.', self::CONTEXT);
    }

    private function query(array $keys): array
    {
        $out = [];
        foreach ($keys as $k) {
            $out[$k] = $this->input->get($k, true);
        }

        return $out;
    }

    private function service(): UniversityResearchReportService
    {
        return $this->service ??= new UniversityResearchReportService($this->UniversityResearchModel, new UniversityScopeService($this->UniversityScopeModel));
    }
}
