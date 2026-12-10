<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityFinanceReportService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * University finance reports by tag (module M5, M5-Q9).
 * Routes: api/university/fin-reports/*. Docs: docs/api/university-module/finance.md.
 * Finance office: everything. Other staff: lines tagged with units in their
 * scope, and statements of their unit's projects. Needs tenant migration 20261209_013.
 */
class FinanceReports extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_finance_reports';
    private const FILTERS = ['from_date', 'to_date', 'period_id', 'group_by', 'fund_id', 'cost_centre_id', 'org_unit_id', 'campus_id', 'budget_head_id', 'project_id'];
    private ?UniversityFinanceReportService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityFinanceModel');
        $this->load->model('UniversityScopeModel');
    }

    /** GET api/university/fin-reports/trial-balance?from_date=&to_date=|period_id=&group_by=&fund_id=... */
    public function trialBalance()
    {
        $filters = $this->filters();
        $this->handle('GET', fn (array $actor) => $this->service()->trialBalance($actor, $filters), 'Trial balance by tag.', self::CONTEXT);
    }

    /** GET api/university/fin-reports/fund-statement?from_date=&to_date=|period_id= */
    public function fundStatement()
    {
        $filters = $this->filters();
        $this->handle('GET', fn (array $actor) => $this->service()->fundStatement($actor, $filters), 'Fund statement.', self::CONTEXT);
    }

    /** GET api/university/fin-reports/project-statement/{projectId}?from_date=&to_date= */
    public function projectStatement(string $id)
    {
        $filters = $this->filters();
        $this->handle('GET', fn (array $actor) => $this->service()->projectStatement($actor, (int) $id, $filters), 'Project statement.', self::CONTEXT);
    }

    /** GET api/university/fin-reports/untagged?from_date=&to_date=|period_id= */
    public function untagged()
    {
        $filters = $this->filters();
        $this->handle('GET', fn (array $actor) => $this->service()->untagged($actor, $filters), 'Untagged lines.', self::CONTEXT);
    }

    /** GET api/university/fin-reports/changed-after-close/{periodId} */
    public function changedAfterClose(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->changedAfterClose($actor, (int) $id), 'Changed after close.', self::CONTEXT);
    }

    private function filters(): array
    {
        $filters = [];
        foreach (self::FILTERS as $key) {
            $filters[$key] = $this->input->get($key, true);
        }

        return $filters;
    }

    private function service(): UniversityFinanceReportService
    {
        return $this->service ??= new UniversityFinanceReportService($this->UniversityFinanceModel, new UniversityScopeService($this->UniversityScopeModel));
    }
}
