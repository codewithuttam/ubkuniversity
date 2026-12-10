<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityBudgetReportService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * University budget reports (module M6, M6-Q9): budget against actual with a
 * forecast, spending without a budget and the consistency check (the
 * commitment register is GET api/university/budget-commitments in Budgets).
 * Routes: api/university/budget-reports/*.
 * Docs: docs/api/university-module/budget.md.
 * Finance office: everything. Unit heads: their scope's units.
 * Needs tenant migrations 20261209_013 and 014.
 */
class BudgetReports extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_budget_reports';
    private const FILTERS = ['year_id', 'org_unit_id', 'budget_head_id', 'fund_id', 'roll_up'];
    private ?UniversityBudgetReportService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityBudgetModel');
        $this->load->model('UniversityScopeModel');
    }

    /** GET api/university/budget-reports/budget-vs-actual?year_id=&org_unit_id=&budget_head_id=&fund_id=&roll_up=unit|budget_head */
    public function budgetVsActual()
    {
        $filters = $this->filters();
        $this->handle('GET', fn (array $actor) => $this->service()->budgetVsActual($actor, $filters), 'Budget against actual.', self::CONTEXT);
    }

    /** GET api/university/budget-reports/spent-without-budget?year_id=&org_unit_id=&budget_head_id=&fund_id= */
    public function spentWithoutBudget()
    {
        $filters = $this->filters();
        $this->handle('GET', fn (array $actor) => $this->service()->spentWithoutBudget($actor, $filters), 'Spent without budget.', self::CONTEXT);
    }

    /** GET api/university/budget-reports/consistency?year_id= */
    public function consistency()
    {
        $filters = $this->filters();
        $this->handle('GET', fn (array $actor) => $this->service()->consistency($actor, $filters), 'Budget consistency check.', self::CONTEXT);
    }

    private function filters(): array
    {
        $filters = [];
        foreach (self::FILTERS as $key) {
            $filters[$key] = $this->input->get($key, true);
        }

        return $filters;
    }

    private function service(): UniversityBudgetReportService
    {
        return $this->service ??= new UniversityBudgetReportService($this->UniversityBudgetModel, new UniversityScopeService($this->UniversityScopeModel));
    }
}
