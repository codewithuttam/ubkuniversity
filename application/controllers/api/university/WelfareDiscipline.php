<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityWelfareController.php';

/**
 * U12a discipline and anti-ragging: welfare settings, police / FIR details of a ragging case, the discipline register, Anti-Ragging Squad visits and
 * inquiry reports, the anti-ragging report. Routes: api/university/welfare-settings, welfare-register, squad-visits, cases/{id}/ragging-details,
 * cases/{id}/squad-report, welfare-reports/anti-ragging. Docs: docs/api/university-module/discipline.md. Needs tenant migration 20261212_029.
 */
class WelfareDiscipline extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityWelfareController;

    private const CONTEXT = 'university_welfare_discipline';

    public function __construct()
    {
        parent::__construct();
        $this->loadWelfare();
    }

    /** GET | PUT api/university/welfare-settings */
    public function settings()
    {
        if ($this->verb() === 'PUT') {
            $this->handle('PUT', fn (array $a) => $this->disciplineService()->saveSettings($a, $this->body()), 'Settings saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->disciplineService()->settings($a), 'Welfare settings.', self::CONTEXT);
    }

    /** POST api/university/cases/{id}/ragging-details */
    public function ragging(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->disciplineService()->saveRagging($a, (int) $id, $this->body()), 'Saved.', self::CONTEXT);
    }

    /** GET api/university/welfare-register (?kind=ragging|discipline, open, from, to) */
    public function register()
    {
        $this->handle('GET', fn (array $a) => $this->disciplineService()->register($a, $this->query(['kind', 'open', 'from', 'to'])), 'Discipline register.', self::CONTEXT);
    }

    /** GET (?body_id, from, to) | POST api/university/squad-visits */
    public function visits()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->disciplineService()->addVisit($a, $this->body()), 'Visit recorded.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->disciplineService()->visits($a, $this->query(['body_id', 'from', 'to'])), 'Squad visits.', self::CONTEXT);
    }

    /** POST (multipart: text, file?) api/university/cases/{id}/squad-report */
    public function squadReport(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->disciplineService()->inquiryReport($a, (int) $id, $this->formOrBody(), $this->uploadedFile()), 'Report filed.', self::CONTEXT);
    }

    /** GET api/university/welfare-reports/anti-ragging (?year, from, to, academy_year_id) */
    public function report()
    {
        $this->handle('GET', fn (array $a) => $this->disciplineService()->antiRaggingReport($a, $this->query(['year', 'from', 'to', 'academy_year_id'])), 'Report.', self::CONTEXT);
    }
}
