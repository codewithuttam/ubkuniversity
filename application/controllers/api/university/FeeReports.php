<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityFeeReportService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * U7 reports: dues, ageing, defaulters, collections, fee type income, concession / scholarship / refund registers, advances, consistency.
 * Routes: api/university/fee-reports/{name}. Docs: docs/api/university-module/student-finance.md. Needs tenant migration 20261210_021.
 */
class FeeReports extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_fee_reports';

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityFeeModel');
        $this->load->model('UniversityScopeModel');
    }

    /** GET api/university/fee-reports/{name}?programme_id=&semester_no=&category_id=&academy_year_id=&scheme_id=&from=&to=&group_by=&min_overdue= */
    public function report(string $name)
    {
        $filters = [];
        foreach (['programme_id', 'semester_no', 'category_id', 'academy_year_id', 'scheme_id', 'from', 'to', 'group_by', 'min_overdue'] as $key) {
            if (($v = $this->input->get($key, true)) !== null && $v !== '') {
                $filters[$key] = $v;
            }
        }
        $this->handle('GET', fn (array $actor) => (new UniversityFeeReportService($this->UniversityFeeModel, new UniversityScopeService($this->UniversityScopeModel)))->report($actor, $name, $filters),
            'Fee report.', self::CONTEXT);
    }
}
