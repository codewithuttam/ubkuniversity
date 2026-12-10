<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityFacultyReportService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * U11a reports. Routes: api/university/fac-reports/{strength|increments-due|probation|retirements|appraisal-status|research|contributions|on-leave|bonds|consistency}.
 * Docs: docs/api/university-module/faculty-career.md. Needs tenant migration 20261210_022.
 */
class FacultyReports extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_faculty_reports';
    private ?UniversityFacultyReportService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityFacultyModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/fac-reports/{report} */
    public function report(string $report)
    {
        $f = [];
        foreach (['month', 'within_days', 'months', 'academic_year', 'from', 'to', 'date'] as $k) {
            $f[$k] = $this->input->get($k, true);
        }
        $this->handle('GET', function (array $actor) use ($report, $f) {
            $s = $this->service();
            switch ($report) {
                case 'strength':
                    return $s->strength($actor);
                case 'increments-due':
                    return $s->incrementsDue($actor, $f);
                case 'probation':
                    return $s->probationDue($actor, $f);
                case 'retirements':
                    return $s->retirements($actor, $f);
                case 'appraisal-status':
                    return $s->appraisalStatus($actor, $f);
                case 'research':
                    return $s->research($actor, $f);
                case 'contributions':
                    return $s->contributions($actor, $f);
                case 'on-leave':
                    return $s->onLeave($actor, $f);
                case 'bonds':
                    return $s->bonds($actor);
                default:
                    return $s->consistency($actor);
            }
        }, 'Faculty report.', self::CONTEXT);
    }

    private function service(): UniversityFacultyReportService
    {
        return $this->service ??= new UniversityFacultyReportService($this->UniversityFacultyModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback());
    }
}
