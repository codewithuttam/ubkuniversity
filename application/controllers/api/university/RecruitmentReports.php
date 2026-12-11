<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityRecruitmentReportService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * U11b reports. Routes: api/university/rec-reports/(vacancies|roster-register|pipeline|fees|committees|hiring), rec-reports/score-sheet/{application id}.
 * Docs: docs/api/university-module/recruitment.md. Needs tenant migration 20261210_023.
 */
class RecruitmentReports extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_recruitment_reports';

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityRecruitmentModel');
        $this->load->model('UniversityScopeModel');
    }

    /** GET api/university/rec-reports/{report}?advert_id=&from=&to= */
    public function report(string $report)
    {
        $this->handle('GET', function (array $actor) use ($report) {
            $s = $this->service();
            switch ($report) {
                case 'vacancies':
                    return $s->vacancies($actor);
                case 'roster-register':
                    return $s->rosterRegister($actor);
                case 'pipeline':
                    return $s->pipeline($actor, ['advert_id' => $this->input->get('advert_id', true)]);
                case 'fees':
                    return $s->fees($actor, ['from' => $this->input->get('from', true), 'to' => $this->input->get('to', true)]);
                case 'committees':
                    return $s->committees($actor);
                default:
                    return $s->hiring($actor);
            }
        }, 'Recruitment report.', self::CONTEXT);
    }

    /** GET api/university/rec-reports/score-sheet/{application id} */
    public function scoreSheet(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->scoreSheet($actor, (int) $id), 'Score sheet.', self::CONTEXT);
    }

    private function service(): UniversityRecruitmentReportService
    {
        return new UniversityRecruitmentReportService($this->UniversityRecruitmentModel, new UniversityScopeService($this->UniversityScopeModel));
    }
}
