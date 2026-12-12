<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityCaseController.php';

/**
 * M18 reports (grievance office): register, pendency, overdue, time taken, annual report of a case type (UGC SGRC, POSH section 21, SC/ST).
 * Route: api/university/case-reports/{name}. Docs: docs/api/university-module/cases.md. Needs tenant migration 20261212_028.
 */
class CaseReports extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityCaseController;

    private const CONTEXT = 'university_case_reports';

    public function __construct()
    {
        parent::__construct();
        $this->loadCases();
    }

    /** GET api/university/case-reports/(register|pendency|overdue|time-taken|annual) (?type_id, body_id, from, to, year) */
    public function report(string $name)
    {
        $this->handle('GET', fn (array $a) => $this->caseReportService()->report($a, $name, $this->query(['type_id', 'body_id', 'from', 'to', 'year'])), 'Report.', self::CONTEXT);
    }
}
