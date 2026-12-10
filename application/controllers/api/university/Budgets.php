<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityBudgetService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * University budgets API (module M6): control settings, budget calendars,
 * unit proposals, allocations, availability, revisions / transfers,
 * carry-forward and the budget office's manual commitments.
 * Routes: application/config/routes.php (api/university/budget-*).
 * Docs: docs/api/university-module/budget.md.
 * Finance office (administrator or position finance_officer): everything;
 * unit heads: proposals and change requests for their units, and their
 * units' budgets. Approvals go through api/university/approvals (M4).
 * Needs tenant migrations 20261209_013 and 014.
 */
class Budgets extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_budget';
    private ?UniversityBudgetService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityBudgetModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/budget-options */
    public function options()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->options($actor), 'Budget options.', self::CONTEXT);
    }

    /** GET api/university/budget-settings */
    public function settings()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->settings($actor), 'Budget settings.', self::CONTEXT);
    }

    /** PUT api/university/budget-settings/heads/{id} {control_mode, warn_percent} | {inherit: true} */
    public function headSetting(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->saveHeadSetting($actor, (int) $id, $this->body()), 'Budget control saved.', self::CONTEXT);
    }

    /** PUT api/university/budget-settings/funds/{id} {carry_unspent} */
    public function fundSetting(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->saveFundSetting($actor, (int) $id, $this->body()), 'Carry-forward rule saved.', self::CONTEXT);
    }

    /** GET | POST api/university/budget-calendars {year_id, submit_from, submit_to, instructions?} */
    public function calendars()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createCalendar($actor, $this->body()), 'Budget calendar created.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->calendars($actor), 'Budget calendars.', self::CONTEXT);
    }

    /** GET | PUT api/university/budget-calendars/{id} */
    public function calendar(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateCalendar($actor, (int) $id, $this->body()), 'Budget calendar saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->calendar($actor, (int) $id), 'Budget calendar.', self::CONTEXT);
    }

    /** POST api/university/budget-calendars/{id}/(open|close|finalise) */
    public function calendarStatus(string $id, string $action)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->setCalendarStatus($actor, (int) $id, $action), 'Budget calendar ' . $action . 'd.', self::CONTEXT);
    }

    /** GET api/university/budget-proposals?calendar_id=&status=&org_unit_id= | POST {calendar_id, org_unit_id, lines?, remarks?} */
    public function proposals()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createProposal($actor, $this->body()), 'Budget proposal created.', self::CONTEXT);

            return;
        }
        $filters = $this->query(['calendar_id', 'status', 'org_unit_id']);
        $this->handle('GET', fn (array $actor) => $this->service()->proposals($actor, $filters), 'Budget proposals.', self::CONTEXT);
    }

    /** GET | PUT api/university/budget-proposals/{id} {lines?, remarks?} */
    public function proposal(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateProposal($actor, (int) $id, $this->body()), 'Budget proposal saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->proposal($actor, (int) $id), 'Budget proposal.', self::CONTEXT);
    }

    /** POST api/university/budget-proposals/{id}/submit */
    public function submitProposal(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->submitProposal($actor, (int) $id), 'Budget proposal sent for approval.', self::CONTEXT);
    }

    /** PUT api/university/budget-proposals/{id}/approved-amounts {lines: [{id, approved_amount}]} */
    public function approvedAmounts(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->setApprovedAmounts($actor, (int) $id, $this->body()), 'Approved amounts saved.', self::CONTEXT);
    }

    /** POST api/university/budget-proposals/{id}/new-version */
    public function newVersion(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->newProposalVersion($actor, (int) $id), 'New proposal version created.', self::CONTEXT);
    }

    /** POST api/university/budget-proposals/{id}/cancel (drafts) */
    public function cancelProposal(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->cancelProposal($actor, (int) $id), 'Budget proposal cancelled.', self::CONTEXT);
    }

    /** GET api/university/budget-allocations?year_id=&org_unit_id=&budget_head_id=&fund_id= */
    public function allocations()
    {
        $filters = $this->query(['year_id', 'org_unit_id', 'budget_head_id', 'fund_id']);
        $this->handle('GET', fn (array $actor) => $this->service()->allocations($actor, $filters), 'Budget allocations.', self::CONTEXT);
    }

    /** GET api/university/budget-allocations/{id}/history */
    public function history(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->history($actor, (int) $id), 'Budget allocation history.', self::CONTEXT);
    }

    /** GET api/university/budget-availability?date=|year_id=&org_unit_id=&budget_head_id=&fund_id= */
    public function availability()
    {
        $filters = $this->query(['date', 'year_id', 'org_unit_id', 'budget_head_id', 'fund_id']);
        $this->handle('GET', fn (array $actor) => $this->service()->availability($actor, $filters), 'Budget available.', self::CONTEXT);
    }

    /** GET api/university/budget-changes?year_id=&change_type=&status= | POST {change_type, year_id, org_unit_id?, reason, lines} */
    public function changes()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createChange($actor, $this->body()), 'Budget change request created.', self::CONTEXT);

            return;
        }
        $filters = $this->query(['year_id', 'change_type', 'status']);
        $this->handle('GET', fn (array $actor) => $this->service()->changes($actor, $filters), 'Budget change requests.', self::CONTEXT);
    }

    /** GET | PUT api/university/budget-changes/{id} {reason?, lines?} */
    public function change(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateChange($actor, (int) $id, $this->body()), 'Budget change request saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->change($actor, (int) $id), 'Budget change request.', self::CONTEXT);
    }

    /** POST api/university/budget-changes/{id}/submit */
    public function submitChange(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->submitChange($actor, (int) $id), 'Budget change request sent for approval.', self::CONTEXT);
    }

    /** POST api/university/budget-changes/{id}/cancel (drafts) */
    public function cancelChange(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->cancelChange($actor, (int) $id), 'Budget change request cancelled.', self::CONTEXT);
    }

    /** POST api/university/budget-carry-forward {from_year_id, to_year_id, reason} */
    public function carryForward()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->createCarryForward($actor, $this->body()), 'Carry-forward request created.', self::CONTEXT);
    }

    /** GET api/university/budget-carry-forward/preview?from_year_id=&to_year_id= */
    public function carryForwardPreview()
    {
        $filters = $this->query(['from_year_id', 'to_year_id']);
        $this->handle('GET', fn (array $actor) => $this->service()->carryForwardPreview($actor, $filters), 'Carry-forward preview.', self::CONTEXT);
    }

    /**
     * GET api/university/budget-commitments?year_id=&status=&source_module=&org_unit_id= (the commitment register)
     * POST {date, org_unit_id, budget_head_id, fund_id, amount, document_ref, remarks?} (manual commitment)
     */
    public function commitments()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createManualCommitment($actor, $this->body()), 'Budget set aside.', self::CONTEXT);

            return;
        }
        require_once APPPATH . 'libraries/university/UniversityBudgetReportService.php';
        $filters = $this->query(['year_id', 'status', 'source_module', 'org_unit_id']);
        $reports = new UniversityBudgetReportService($this->UniversityBudgetModel, new UniversityScopeService($this->UniversityScopeModel));
        $this->handle('GET', fn (array $actor) => $reports->commitments($actor, $filters), 'Budget commitments.', self::CONTEXT);
    }

    /** POST api/university/budget-commitments/{id}/(adjust|release|close|cancel) {amount?, step_key?} (manual commitments) */
    public function commitmentAction(string $id, string $action)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->manualCommitmentAction($actor, (int) $id, $action, $this->body()), 'Budget commitment updated.', self::CONTEXT);
    }

    private function query(array $keys): array
    {
        $out = [];
        foreach ($keys as $key) {
            $out[$key] = $this->input->get($key, true);
        }

        return $out;
    }

    private function service(): UniversityBudgetService
    {
        if ($this->service === null) {
            $this->service = new UniversityBudgetService($this->UniversityBudgetModel, new UniversityScopeService($this->UniversityScopeModel), $this->buildWorkflowService(), $this->auditCallback());
        }

        return $this->service;
    }
}
