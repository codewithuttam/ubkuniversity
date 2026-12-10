<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityBudgetControl.php';
require_once __DIR__ . '/UniversityScopeService.php';
require_once __DIR__ . '/UniversityWorkflowService.php';

/**
 * University budgets (module M6; tenant migration 20261209_014; design
 * docs/university/E4_M6_Budget_Management_Design.html, M6-Q1..Q10).
 *
 * - Control settings: over-budget mode and warning % per budget head
 *   (inherited by sub-heads), carry-unspent per fund.
 * - Budget calendar per financial year; each unit proposes once (a new
 *   version after a rejection); the budget office sets approved amounts while
 *   the proposal is in approval (M4 uni_budget_proposal); final approval turns
 *   the lines into allocations ("original" events) in the same transaction.
 * - Revisions (supplementary, reduction: uni_budget_revision) and transfers
 *   (uni_budget_transfer, same fund, lines net to zero) move budget only when
 *   the last approver approves; every affected allocation is then locked and
 *   checked again (a cut cannot go below committed + spent).
 * - Carry-forward (uni_budget_revision): open commitments move to the next
 *   year with an equal budget, and unspent budget of "carry unspent" funds;
 *   the figures are worked out again at approval; the old year's allocations
 *   are then frozen.
 * - Manual commitments by the budget office (source_module "manual") through
 *   UniversityBudgetControl.
 *
 * Access: the finance office (administrator or finance_officer) does
 * everything; unit heads (M3 scope) prepare and submit proposals and change
 * requests for their units and read their units' budgets.
 */
class UniversityBudgetService
{
    use UniversityBudgetSupport;

    public const CONTROL_MODES = ['block', 'warn', 'approval'];
    public const CHANGE_TYPES = ['supplementary', 'reduction', 'transfer'];
    public const DOCUMENT_TYPES = ['uni_budget_proposal', 'uni_budget_revision', 'uni_budget_transfer', 'uni_budget_override'];
    private const MAX_LINES = 500;

    private string $auditModule = 'UniversityBudget';
    private $model;
    private ?UniversityScopeService $scopes;
    private ?UniversityWorkflowService $workflow;
    private UniversityBudgetControl $control;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;

    public function __construct($model, ?UniversityScopeService $scopes, ?UniversityWorkflowService $workflow, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->workflow = $workflow;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->control = new UniversityBudgetControl($model, $workflow, $audit, $this->today, $this->now, $scopes);
    }

    public function control(): UniversityBudgetControl
    {
        return $this->control;
    }

    /**
     * Listeners for UniversityWorkflowService: proposals, revisions / carry-forward, transfers and
     * over-budget approvals change status (and move budget) in the approval's transaction.
     *
     * @return array<string, callable>
     */
    public static function workflowListeners($model, ?callable $now = null): array
    {
        $service = static fn () => new self($model, null, null, null, null, $now);
        $change = static function (int $branchId, int $id, string $status, int $instanceId) use ($service): void {
            $service()->decideChange($branchId, $id, $status, $instanceId);
        };

        return [
            'uni_budget_proposal' => static function (int $branchId, int $id, string $status, int $instanceId) use ($service): void {
                $service()->decideProposal($branchId, $id, $status, $instanceId);
            },
            'uni_budget_revision' => $change,
            'uni_budget_transfer' => $change,
            'uni_budget_override' => UniversityBudgetControl::overrideListener($model, $now),
        ];
    }

    // ---------------------------------------------------------------- options

    public function options(array $actor): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $children = $this->model->headChildCounts($branch);

        return [
            'is_finance' => $this->isFinance($actor), 'control_modes' => self::CONTROL_MODES, 'change_types' => self::CHANGE_TYPES,
            'approval_document_types' => self::DOCUMENT_TYPES,
            'years' => array_map(static fn ($y) => ['id' => (int) $y['id'], 'code' => $y['code'], 'start_date' => $y['start_date'], 'end_date' => $y['end_date']], $this->model->years($branch)),
            'calendars' => array_map(static fn ($c) => ['id' => (int) $c['id'], 'year_id' => (int) $c['year_id'], 'year_code' => $c['year_code'], 'status' => $c['status']], $this->model->calendars($branch)),
            'budget_heads' => array_map(static fn ($h) => ['id' => (int) $h['id'], 'code' => $h['code'], 'name' => $h['name'], 'parent_id' => $h['parent_id'] === null ? null : (int) $h['parent_id'],
                'lowest_level' => ($children[(int) $h['id']] ?? 0) === 0], $this->model->listRows('budget_head', $branch, ['status' => 'active'])),
            'funds' => array_map(static fn ($f) => ['id' => (int) $f['id'], 'code' => $f['code'], 'name' => $f['name'], 'fund_type' => $f['fund_type']], $this->model->listRows('fund', $branch, ['status' => 'active'])),
            'my_unit_ids' => $this->scopeUnits($actor),
        ];
    }

    // --------------------------------------------------------------- settings

    public function settings(array $actor): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $heads = $this->model->headSettings($branch);
        $funds = $this->model->fundSettings($branch);

        return [
            'budget_heads' => array_map(fn ($h) => ['id' => (int) $h['id'], 'code' => $h['code'], 'name' => $h['name'], 'parent_id' => $h['parent_id'] === null ? null : (int) $h['parent_id'],
                'own' => isset($heads[(int) $h['id']]) ? ['control_mode' => $heads[(int) $h['id']]['control_mode'], 'warn_percent' => (int) $heads[(int) $h['id']]['warn_percent']] : null,
                'effective' => $this->controlFor($branch, (int) $h['id'], $heads)], $this->model->listRows('budget_head', $branch)),
            'funds' => array_map(static fn ($f) => ['id' => (int) $f['id'], 'code' => $f['code'], 'name' => $f['name'], 'fund_type' => $f['fund_type'],
                'own' => isset($funds[(int) $f['id']]) ? (bool) (int) $funds[(int) $f['id']]['carry_unspent'] : null, 'carry_unspent' => self::carriesUnspent($f, $funds)], $this->model->listRows('fund', $branch)),
        ];
    }

    /** PUT budget-settings/heads/{id} {control_mode, warn_percent?} or {inherit: true} */
    public function saveHeadSetting(array $actor, int $headId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $head = $headId > 0 ? $this->model->listRow('budget_head', $branch, $headId) : null;
        if ($head === null) {
            throw UniversityException::notFound('Budget head not found.');
        }
        $old = $this->controlFor($branch, $headId);
        if (in_array($input['inherit'] ?? false, [true, 1, '1', 'true'], true)) {
            $this->model->deleteHeadSetting($branch, $headId);
        } else {
            $errors = [];
            $mode = is_string($input['control_mode'] ?? null) && in_array($input['control_mode'], self::CONTROL_MODES, true) ? $input['control_mode'] : null;
            if ($mode === null) {
                $errors['control_mode'] = 'Choose one of: ' . implode(', ', self::CONTROL_MODES) . '.';
            }
            $warn = $input['warn_percent'] ?? 90;
            $warn = is_int($warn) || (is_string($warn) && ctype_digit($warn)) ? (int) $warn : 0;
            if ($warn < 1 || $warn > 100) {
                $errors['warn_percent'] = 'Warning level must be a whole number from 1 to 100.';
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            $this->model->saveHeadSetting($branch, $headId, ['control_mode' => $mode, 'warn_percent' => $warn, 'updated_by' => $actor['id']]);
        }
        $new = $this->controlFor($branch, $headId);
        $this->log($actor, 'UPDATE', $headId, $old, $new, 'Budget control of head ' . $head['code']);

        return ['budget_head_id' => $headId, 'code' => $head['code']] + $new;
    }

    /** PUT budget-settings/funds/{id} {carry_unspent} */
    public function saveFundSetting(array $actor, int $fundId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $fund = $fundId > 0 ? $this->model->listRow('fund', $branch, $fundId) : null;
        if ($fund === null) {
            throw UniversityException::notFound('Fund not found.');
        }
        if (!array_key_exists('carry_unspent', $input) || !in_array($input['carry_unspent'], [true, false, 1, 0, '1', '0', 'true', 'false'], true)) {
            throw UniversityException::validation(['carry_unspent' => 'Send true or false.']);
        }
        $carry = in_array($input['carry_unspent'], [true, 1, '1', 'true'], true) ? 1 : 0;
        $this->model->saveFundSetting($branch, $fundId, $carry, $actor['id']);
        $this->log($actor, 'UPDATE', $fundId, [], ['carry_unspent' => $carry], 'Budget carry-forward rule of fund ' . $fund['code']);

        return ['fund_id' => $fundId, 'code' => $fund['code'], 'carry_unspent' => (bool) $carry];
    }

    // -------------------------------------------------------------- calendars

    public function calendars(array $actor): array
    {
        $this->assertReady($actor);

        return array_map(fn ($c) => $this->presentCalendar($c), $this->model->calendars($actor['branch_id']));
    }

    public function calendar(array $actor, int $id): array
    {
        $this->assertReady($actor);

        return $this->presentCalendar($this->requireCalendar($actor['branch_id'], $id));
    }

    /** {year_id, submit_from, submit_to, instructions?} */
    public function createCalendar(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $yearId = $input['year_id'] ?? null;
        $year = (is_int($yearId) || (is_string($yearId) && ctype_digit($yearId))) ? $this->model->year($branch, (int) $yearId) : null;
        if ($year === null) {
            $errors['year_id'] = 'Choose a financial year.';
        } elseif ($this->model->calendarForYear($branch, (int) $year['id']) !== null) {
            $errors['year_id'] = 'This year already has a budget calendar.';
        }
        $row = $this->calendarFields($input, null, $errors);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $row += ['fk_branchID' => $branch, 'year_id' => (int) $year['id'], 'created_by' => $actor['id']];
        $id = $this->model->transaction(fn () => $this->model->insertCalendar($row));
        $this->log($actor, 'CREATE', $id, [], $row, 'Budget calendar created');

        return $this->calendar($actor, $id);
    }

    /** {submit_from?, submit_to?, instructions?} while not finalised. */
    public function updateCalendar(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $current = $this->requireCalendar($actor['branch_id'], $id);
        if ($current['status'] === 'finalised') {
            throw UniversityException::conflict('This budget calendar is finalised.', 'CALENDAR_FINALISED');
        }
        $errors = [];
        $row = $this->calendarFields($input, $current, $errors);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->updateCalendar($actor['branch_id'], $id, $row);
        $this->log($actor, 'UPDATE', $id, $current, $row, 'Budget calendar updated');

        return $this->calendar($actor, $id);
    }

    /** action: open | close | finalise. Finalise refuses while proposals are in approval and cancels drafts. */
    public function setCalendarStatus(array $actor, int $id, string $action): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $result = $this->model->transaction(function () use ($actor, $branch, $id, $action) {
            $c = $this->model->calendar($branch, $id, true);
            if ($c === null) {
                throw UniversityException::notFound('Budget calendar not found.');
            }
            if ($c['status'] === 'finalised') {
                throw UniversityException::conflict('This budget calendar is finalised.', 'CALENDAR_FINALISED');
            }
            $cancelled = 0;
            if ($action === 'finalise') {
                $waiting = $this->model->countProposals($id, ['pending', 'returned']);
                if ($waiting > 0) {
                    throw UniversityException::conflict($waiting . ' proposal(s) are still in approval or returned. Decide or withdraw them first.', 'PROPOSALS_WAITING');
                }
                $cancelled = $this->model->cancelDraftProposals($id);
                $this->model->updateCalendar($branch, $id, ['status' => 'finalised', 'finalised_at' => ($this->now)(), 'finalised_by' => $actor['id']]);
            } else {
                $this->model->updateCalendar($branch, $id, ['status' => $action === 'open' ? 'open' : 'closed']);
            }

            return ['old' => $c['status'], 'cancelled_drafts' => $cancelled];
        });
        $this->log($actor, 'UPDATE', $id, ['status' => $result['old']], ['action' => $action, 'cancelled_drafts' => $result['cancelled_drafts']], 'Budget calendar ' . $action);

        return $this->calendar($actor, $id) + ['cancelled_drafts' => $result['cancelled_drafts']];
    }

    private function calendarFields(array $input, ?array $current, array &$errors): array
    {
        $pick = static fn (string $key) => array_key_exists($key, $input) ? $input[$key] : ($current[$key] ?? null);
        $from = $this->date($pick('submit_from'), 'submit_from', $errors, true, 'Submit from');
        $to = $this->date($pick('submit_to'), 'submit_to', $errors, true, 'Submit to');
        if ($from !== null && $to !== null && $to < $from) {
            $errors['submit_to'] = 'Submit to must be on or after submit from.';
        }
        $instructions = $pick('instructions');
        $instructions = is_scalar($instructions) && trim((string) $instructions) !== '' ? trim((string) $instructions) : null;
        if ($instructions !== null && mb_strlen($instructions) > 2000) {
            $errors['instructions'] = 'Instructions can be up to 2000 characters.';
        }

        return ['submit_from' => $from, 'submit_to' => $to, 'instructions' => $instructions];
    }

    private function requireCalendar(int $branchId, int $id): array
    {
        $c = $id > 0 ? $this->model->calendar($branchId, $id) : null;
        if ($c === null) {
            throw UniversityException::notFound('Budget calendar not found.');
        }

        return $c;
    }

    private function presentCalendar(array $c): array
    {
        $today = ($this->today)();

        return ['id' => (int) $c['id'], 'year_id' => (int) $c['year_id'], 'year_code' => $c['year_code'], 'year_start' => $c['year_start'], 'year_end' => $c['year_end'],
            'submit_from' => $c['submit_from'], 'submit_to' => $c['submit_to'], 'instructions' => $c['instructions'], 'status' => $c['status'],
            'accepting_proposals' => $c['status'] === 'open' && $today >= $c['submit_from'] && $today <= $c['submit_to'],
            'finalised_at' => $c['finalised_at'], 'finalised_by' => $c['finalised_by'] === null ? null : (int) $c['finalised_by']];
    }

    // -------------------------------------------------------------- proposals

    /** Filters: calendar_id, status, org_unit_id. Staff see their scope's units. */
    public function proposals(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $clean = [];
        foreach (['calendar_id', 'org_unit_id'] as $key) {
            if (is_scalar($filters[$key] ?? null) && ctype_digit((string) $filters[$key])) {
                $clean[$key] = (int) $filters[$key];
            }
        }
        if (is_string($filters['status'] ?? null) && $filters['status'] !== '') {
            $clean['status'] = $filters['status'];
        }
        if (isset($clean['org_unit_id'])) {
            $clean['org_unit_ids'] = [$clean['org_unit_id']];
            unset($clean['org_unit_id']);
        }
        if (!$this->isFinance($actor)) {
            $scope = $this->scopeUnits($actor);
            $clean['org_unit_ids'] = isset($clean['org_unit_ids']) ? array_values(array_intersect($clean['org_unit_ids'], $scope)) : $scope;
            if ($clean['org_unit_ids'] === []) {
                return [];
            }
        }
        $rows = $this->model->proposals($actor['branch_id'], $clean);

        return array_map(fn ($p) => $this->presentProposal($p, null), $rows);
    }

    public function proposal(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $p = $this->requireProposal($actor, $id);
        $lines = $this->model->proposalLines([$id])[$id];

        return $this->presentProposal($p, $this->withPreviousYear($actor['branch_id'], $p, $lines));
    }

    /** {calendar_id, org_unit_id, lines?: [{budget_head_id, fund_id, requested_amount, justification?}], remarks?} */
    public function createProposal(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $calendarId = $input['calendar_id'] ?? null;
        $calendar = (is_int($calendarId) || (is_string($calendarId) && ctype_digit($calendarId))) ? $this->model->calendar($branch, (int) $calendarId) : null;
        if ($calendar === null) {
            throw UniversityException::validation(['calendar_id' => 'Choose a budget calendar.']);
        }
        $unitId = $input['org_unit_id'] ?? null;
        $unit = (is_int($unitId) || (is_string($unitId) && ctype_digit($unitId))) ? $this->model->orgUnit($branch, (int) $unitId) : null;
        if ($unit === null || $unit['status'] !== 'active') {
            throw UniversityException::validation(['org_unit_id' => 'Choose an active unit.']);
        }
        $this->assertUnits($actor, [(int) $unit['id']], 'You can only prepare budget proposals for units in your scope.');
        $this->assertCalendarAccepts($actor, $calendar);
        $lines = array_key_exists('lines', $input) ? $this->proposalLineFields($branch, (int) $unit['id'], $input['lines'], $errors) : [];
        $remarks = $this->text($input['remarks'] ?? null, 1000, 'remarks', $errors, false, 'Remarks');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $branch, $calendar, $unit, $lines, $remarks) {
            $this->model->calendar($branch, (int) $calendar['id'], true);
            if ($this->model->proposals($branch, ['calendar_id' => (int) $calendar['id'], 'org_unit_ids' => [(int) $unit['id']], 'statuses' => ['draft', 'pending', 'returned', 'approved']]) !== []) {
                throw UniversityException::conflict($unit['name'] . ' already has a proposal for ' . $calendar['year_code'] . '. Edit it, or make a new version after a rejection.', 'PROPOSAL_EXISTS');
            }
            $id = $this->model->insertProposal(['fk_branchID' => $branch, 'calendar_id' => (int) $calendar['id'], 'org_unit_id' => (int) $unit['id'],
                'version_no' => $this->model->maxProposalVersion((int) $calendar['id'], (int) $unit['id']) + 1, 'remarks' => $remarks, 'created_by' => $actor['id']]);
            $this->saveProposalLines($id, $lines);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['org_unit_id' => (int) $unit['id'], 'calendar_id' => (int) $calendar['id'], 'lines' => count($lines)], 'Budget proposal created');

        return $this->proposal($actor, $id);
    }

    /** {lines?, remarks?} while draft or returned. */
    public function updateProposal(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $p = $this->requireProposal($actor, $id);
        $errors = [];
        $lines = array_key_exists('lines', $input) ? $this->proposalLineFields($branch, (int) $p['org_unit_id'], $input['lines'], $errors) : null;
        $remarks = array_key_exists('remarks', $input) ? $this->text($input['remarks'], 1000, 'remarks', $errors, false, 'Remarks') : false;
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($branch, $id, $lines, $remarks) {
            $p = $this->model->proposal($branch, $id, true);
            if (!in_array($p['status'], ['draft', 'returned'], true)) {
                throw UniversityException::conflict('Only a draft or returned proposal can be changed; this one is ' . $p['status'] . '.', 'INVALID_STATUS');
            }
            if ($lines !== null) {
                $this->saveProposalLines($id, $lines);
            }
            if ($remarks !== false) {
                $this->model->updateProposal($id, ['remarks' => $remarks]);
            }
        });
        $this->log($actor, 'UPDATE', $id, [], ['lines' => $lines === null ? null : count($lines)], 'Budget proposal updated');

        return $this->proposal($actor, $id);
    }

    /** Sends a draft proposal into approval, or resubmits a returned one (by its submitter). */
    public function submitProposal(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $p = $this->requireProposal($actor, $id);
        if ($this->workflow === null) {
            throw new RuntimeException('Approval engine not configured.');
        }
        $this->model->transaction(function () use ($actor, $branch, $id) {
            $p = $this->model->proposal($branch, $id, true);
            if (!in_array($p['status'], ['draft', 'returned'], true)) {
                throw UniversityException::conflict('Only a draft or returned proposal can be sent; this one is ' . $p['status'] . '.', 'INVALID_STATUS');
            }
            $lines = $this->model->proposalLines([$id])[$id];
            if ($lines === []) {
                throw UniversityException::validation(['lines' => 'Add at least one line before sending the proposal.']);
            }
            $calendar = $this->model->calendar($branch, (int) $p['calendar_id']);
            if ($p['status'] === 'draft') {
                $this->assertCalendarAccepts($actor, $calendar);
            } elseif ($calendar['status'] === 'finalised') {
                throw UniversityException::conflict('This budget calendar is finalised.', 'CALENDAR_FINALISED');
            }
            $this->model->updateProposal($id, ['submitted_by' => $actor['id'], 'submitted_at' => ($this->now)()]);
            if ($p['status'] === 'returned') {
                $this->workflow->resubmit($actor, (int) $p['workflow_instance_id'], ['amount' => $p['total_approved']]);
            } else {
                $this->workflow->submit($actor, ['document_type' => 'uni_budget_proposal', 'document_id' => $id, 'org_unit_id' => (int) $p['org_unit_id'], 'amount' => $p['total_requested'],
                    'document_ref' => mb_substr('Budget ' . $p['year_code'] . ' ' . $p['org_unit_code'] . ' v' . $p['version_no'], 0, 60)], true);
            }
        });
        $this->log($actor, 'UPDATE', $id, ['status' => $p['status']], ['status' => 'pending'], 'Budget proposal sent for approval');

        return $this->proposal($actor, $id);
    }

    /** Budget office, while the proposal is in approval: {lines: [{id, approved_amount (null = as asked)}]} */
    public function setApprovedAmounts(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $this->requireProposal($actor, $id);
        $items = is_array($input['lines'] ?? null) ? array_values($input['lines']) : [];
        if ($items === [] || count($items) > self::MAX_LINES) {
            throw UniversityException::validation(['lines' => 'Send the lines to change (1 to ' . self::MAX_LINES . ').']);
        }
        $changes = $this->model->transaction(function () use ($branch, $id, $items) {
            $p = $this->model->proposal($branch, $id, true);
            if ($p['status'] !== 'pending') {
                throw UniversityException::conflict('Approved amounts can only be set while the proposal is in approval; it is ' . $p['status'] . '.', 'INVALID_STATUS');
            }
            $lines = array_column($this->model->proposalLines([$id])[$id], null, 'id');
            $errors = [];
            $changes = [];
            foreach ($items as $i => $item) {
                $lineId = is_array($item) ? ($item['id'] ?? null) : null;
                $lineId = (is_int($lineId) || (is_string($lineId) && ctype_digit($lineId))) ? (int) $lineId : 0;
                if (!isset($lines[$lineId])) {
                    $errors["lines.$i.id"] = 'Line not found in this proposal.';
                    continue;
                }
                $value = $item['approved_amount'] ?? null;
                if ($value === null || $value === '') {
                    $amount = null;
                } else {
                    $paise = self::paise($value);
                    if ($paise === null) {
                        $errors["lines.$i.approved_amount"] = 'Approved amount must be 0 or more, with up to 2 decimals.';
                        continue;
                    }
                    $amount = self::rupees($paise);
                }
                $changes[$lineId] = ['from' => $lines[$lineId]['approved_amount'], 'to' => $amount];
                $this->model->updateProposalLine($id, $lineId, ['approved_amount' => $amount]);
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            $this->saveProposalTotals($id);

            return $changes;
        });
        $this->log($actor, 'UPDATE', $id, [], ['approved_amounts' => $changes], 'Budget proposal amounts set by the budget office');

        return $this->proposal($actor, $id);
    }

    /** A new draft version copying the lines of a rejected or cancelled proposal. */
    public function newProposalVersion(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $p = $this->requireProposal($actor, $id);
        if (!in_array($p['status'], ['rejected', 'cancelled'], true)) {
            throw UniversityException::conflict('A new version can be made only after a rejection or cancellation.', 'INVALID_STATUS');
        }
        $lines = array_map(static fn ($l) => ['budget_head_id' => (int) $l['budget_head_id'], 'fund_id' => (int) $l['fund_id'], 'requested_amount' => $l['requested_amount'],
            'justification' => $l['justification']], $this->model->proposalLines([$id])[$id]);

        return $this->createProposal($actor, ['calendar_id' => (int) $p['calendar_id'], 'org_unit_id' => (int) $p['org_unit_id'], 'lines' => $lines, 'remarks' => $p['remarks']]);
    }

    /** Cancels a draft (a proposal in approval is withdrawn through the approvals API). */
    public function cancelProposal(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->requireProposal($actor, $id);
        $this->model->transaction(function () use ($actor, $id) {
            $p = $this->model->proposal($actor['branch_id'], $id, true);
            if ($p['status'] !== 'draft') {
                throw UniversityException::conflict('Only a draft can be cancelled here; withdraw a proposal in approval from the approvals screen.', 'INVALID_STATUS');
            }
            $this->model->updateProposal($id, ['status' => 'cancelled', 'decided_at' => ($this->now)()]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'cancelled'], 'Budget proposal cancelled');

        return $this->proposal($actor, $id);
    }

    /** Listener body for uni_budget_proposal. */
    public function decideProposal(int $branchId, int $id, string $status, int $instanceId): void
    {
        $p = $this->model->proposal($branchId, $id, true);
        if ($p === null) {
            return;
        }
        $change = ['workflow_instance_id' => $instanceId, 'status' => $status];
        if (in_array($status, ['approved', 'rejected', 'cancelled'], true)) {
            $change['decided_at'] = ($this->now)();
        }
        if ($status === 'approved') {
            $calendar = $this->model->calendar($branchId, (int) $p['calendar_id'], true);
            if ($calendar['status'] === 'finalised') {
                throw UniversityException::conflict('The ' . $calendar['year_code'] . ' budget calendar is finalised; this proposal can no longer be approved.', 'CALENDAR_FINALISED');
            }
            $approver = $this->model->lastApprover($instanceId) ?? ['actor_id' => 0, 'actor_type' => 'admin'];
            $lines = array_values(array_filter($this->model->proposalLines([$id])[$id], static fn ($l) => self::dbPaise($l['approved_amount'] ?? $l['requested_amount']) > 0));
            $ids = [];
            foreach ($lines as $l) {
                $ids[(int) $l['id']] = $this->model->allocationIdByKey($branchId, (int) $calendar['year_id'], (int) $p['org_unit_id'], (int) $l['budget_head_id'], (int) $l['fund_id'], (int) $approver['actor_id']);
            }
            $locked = $this->model->lockAllocations($branchId, array_values($ids));
            foreach ($lines as $l) {
                $allocation = $locked[$ids[(int) $l['id']]];
                if ($allocation['status'] === 'frozen') {
                    throw UniversityException::conflict('The ' . $allocation['year_code'] . ' budget was carried forward and is closed.', 'BUDGET_FROZEN');
                }
                $this->control->move($approver, $branchId, $allocation, 'original', self::dbPaise($l['approved_amount'] ?? $l['requested_amount']), 0,
                    'p:' . $id . ':l:' . $l['id'], ['proposal_id' => $id, 'workflow_instance_id' => $instanceId]);
            }
        }
        $this->model->updateProposal($id, $change);
    }

    private function assertCalendarAccepts(array $actor, array $calendar): void
    {
        if ($calendar['status'] === 'finalised') {
            throw UniversityException::conflict('The ' . $calendar['year_code'] . ' budget calendar is finalised. Changes now go through revisions.', 'CALENDAR_FINALISED');
        }
        if ($this->isFinance($actor)) {
            return;
        }
        $today = ($this->today)();
        if ($calendar['status'] !== 'open' || $today < $calendar['submit_from'] || $today > $calendar['submit_to']) {
            throw UniversityException::conflict('Budget proposals for ' . $calendar['year_code'] . ' are accepted from ' . $calendar['submit_from'] . ' to ' . $calendar['submit_to']
                . ' while the calendar is open. The budget office can accept a late proposal.', 'WINDOW_CLOSED');
        }
    }

    /** @return list<array> rows ready for proposal_lines */
    private function proposalLineFields(int $branchId, int $unitId, $value, array &$errors): array
    {
        if (!is_array($value) || count($value) > self::MAX_LINES) {
            $errors['lines'] = 'Send a list of up to ' . self::MAX_LINES . ' lines.';

            return [];
        }
        $out = [];
        $seen = [];
        foreach (array_values($value) as $i => $line) {
            if (!is_array($line)) {
                $errors["lines.$i"] = 'Each line is an object.';
                continue;
            }
            [, $head, $fund] = $this->budgetKey($branchId, ['org_unit_id' => $unitId] + $line, $errors, "lines.$i.");
            $amount = $this->amountIn($line['requested_amount'] ?? null, "lines.$i.requested_amount", $errors, false, 'Amount asked');
            $justification = $this->text($line['justification'] ?? null, 1000, "lines.$i.justification", $errors, false, 'Justification');
            if ($head !== null && $fund !== null) {
                if (isset($seen[$head . '-' . $fund])) {
                    $errors["lines.$i.budget_head_id"] = 'This budget head and fund are already on line ' . ($seen[$head . '-' . $fund] + 1) . '.';
                }
                $seen[$head . '-' . $fund] = $i;
            }
            if ($head !== null && $fund !== null && $amount !== null) {
                $out[] = ['budget_head_id' => $head, 'fund_id' => $fund, 'requested_amount' => self::rupees($amount), 'justification' => $justification];
            }
        }

        return $out;
    }

    private function saveProposalLines(int $id, array $lines): void
    {
        $this->model->replaceProposalLines($id, $lines);
        $this->saveProposalTotals($id);
    }

    private function saveProposalTotals(int $id): void
    {
        $asked = 0;
        $approved = 0;
        foreach ($this->model->proposalLines([$id])[$id] as $l) {
            $asked += self::dbPaise($l['requested_amount']);
            $approved += self::dbPaise($l['approved_amount'] ?? $l['requested_amount']);
        }
        $this->model->updateProposal($id, ['total_requested' => self::rupees($asked), 'total_approved' => self::rupees($approved)]);
    }

    private function requireProposal(array $actor, int $id): array
    {
        $p = $id > 0 ? $this->model->proposal($actor['branch_id'], $id) : null;
        if ($p === null || (!$this->isFinance($actor) && !in_array((int) $p['org_unit_id'], $this->scopeUnits($actor), true))) {
            throw UniversityException::notFound('Budget proposal not found.');
        }

        return $p;
    }

    /** Lines with last year's budget and actual for the same unit, head and fund. */
    private function withPreviousYear(int $branchId, array $p, array $lines): array
    {
        $calendar = $this->model->calendar($branchId, (int) $p['calendar_id']);
        $prev = $this->model->yearCovering($branchId, (new DateTimeImmutable($calendar['year_start']))->modify('-1 day')->format('Y-m-d'));
        $budgets = [];
        $actuals = [];
        if ($prev !== null) {
            foreach ($this->model->allocations($branchId, ['year_id' => (int) $prev['id'], 'org_unit_ids' => [(int) $p['org_unit_id']]]) as $a) {
                $budgets[$a['budget_head_id'] . '-' . $a['fund_id']] = self::figures($a, 0)['current'];
            }
            foreach ($this->model->actuals($prev['start_date'], $prev['end_date'], ['org_unit_ids' => [(int) $p['org_unit_id']]]) as $r) {
                $actuals[$r['budget_head_id'] . '-' . $r['fund_id']] = self::dbPaise($r['actual']);
            }
        }

        return array_map(static function (array $l) use ($prev, $budgets, $actuals): array {
            $key = $l['budget_head_id'] . '-' . $l['fund_id'];

            return $l + ['previous_year_code' => $prev['code'] ?? null, 'previous_budget' => $prev === null ? null : self::rupees($budgets[$key] ?? 0),
                'previous_actual' => $prev === null ? null : self::rupees($actuals[$key] ?? 0)];
        }, $lines);
    }

    private function presentProposal(array $p, ?array $lines): array
    {
        $out = ['id' => (int) $p['id'], 'calendar_id' => (int) $p['calendar_id'], 'year_id' => (int) $p['year_id'], 'year_code' => $p['year_code'], 'org_unit_id' => (int) $p['org_unit_id'],
            'org_unit_code' => $p['org_unit_code'], 'org_unit_name' => $p['org_unit_name'], 'version_no' => (int) $p['version_no'], 'status' => $p['status'],
            'total_requested' => $p['total_requested'], 'total_approved' => $p['total_approved'],
            'workflow_instance_id' => $p['workflow_instance_id'] === null ? null : (int) $p['workflow_instance_id'], 'approval_status' => $p['approval_status'],
            'remarks' => $p['remarks'], 'created_by' => (int) $p['created_by'], 'submitted_by' => $p['submitted_by'] === null ? null : (int) $p['submitted_by'],
            'submitted_at' => $p['submitted_at'], 'decided_at' => $p['decided_at']];
        if ($lines !== null) {
            $out['lines'] = array_map(static fn ($l) => ['id' => (int) $l['id'], 'budget_head_id' => (int) $l['budget_head_id'], 'head_code' => $l['head_code'], 'head_name' => $l['head_name'],
                'fund_id' => (int) $l['fund_id'], 'fund_code' => $l['fund_code'], 'fund_name' => $l['fund_name'], 'requested_amount' => $l['requested_amount'],
                'approved_amount' => $l['approved_amount'], 'justification' => $l['justification'], 'previous_year_code' => $l['previous_year_code'] ?? null,
                'previous_budget' => $l['previous_budget'] ?? null, 'previous_actual' => $l['previous_actual'] ?? null], $lines);
        }

        return $out;
    }

    // ------------------------------------------------------------ allocations

    /** Filters: year_id (default: the year of today), org_unit_id, budget_head_id, fund_id. */
    public function allocations(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $year = $this->yearFilter($branch, $filters['year_id'] ?? null);
        $where = ['year_id' => (int) $year['id']];
        foreach (['budget_head_id', 'fund_id'] as $key) {
            if (is_scalar($filters[$key] ?? null) && ctype_digit((string) $filters[$key])) {
                $where[$key] = (int) $filters[$key];
            }
        }
        if (is_scalar($filters['org_unit_id'] ?? null) && ctype_digit((string) $filters['org_unit_id'])) {
            $where['org_unit_ids'] = [(int) $filters['org_unit_id']];
        }
        if (!$this->isFinance($actor)) {
            $scope = $this->scopeUnits($actor);
            $where['org_unit_ids'] = isset($where['org_unit_ids']) ? array_values(array_intersect($where['org_unit_ids'], $scope)) : $scope;
            if ($where['org_unit_ids'] === []) {
                return ['year_id' => (int) $year['id'], 'year_code' => $year['code'], 'allocations' => []];
            }
        }
        $rows = $this->model->allocations($branch, $where);
        $actuals = $this->actualMap($year, $where);

        return ['year_id' => (int) $year['id'], 'year_code' => $year['code'],
            'allocations' => array_map(fn ($a) => $this->presentAllocation($a, $actuals[$a['org_unit_id'] . '-' . $a['budget_head_id'] . '-' . $a['fund_id']] ?? 0), $rows)];
    }

    /** One allocation with every event (who, when, what). */
    public function history(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $a = $id > 0 ? $this->model->allocation($branch, $id) : null;
        if ($a === null || (!$this->isFinance($actor) && !in_array((int) $a['org_unit_id'], $this->scopeUnits($actor), true))) {
            throw UniversityException::notFound('Budget allocation not found.');
        }

        return $this->presentAllocation($a, $this->actualOf($a)) + [
            'control' => $this->controlFor($branch, (int) $a['budget_head_id']),
            'events' => array_map(static fn ($e) => ['id' => (int) $e['id'], 'event_type' => $e['event_type'], 'budget_delta' => $e['budget_delta'], 'committed_delta' => $e['committed_delta'],
                'commitment_id' => $e['commitment_id'] === null ? null : (int) $e['commitment_id'], 'source' => $e['source_module'] === null ? null : $e['source_module'] . ' ' . $e['document_id'] . '/' . $e['line_key'],
                'document_ref' => $e['document_ref'], 'change_id' => $e['change_id'] === null ? null : (int) $e['change_id'], 'proposal_id' => $e['proposal_id'] === null ? null : (int) $e['proposal_id'],
                'workflow_instance_id' => $e['workflow_instance_id'] === null ? null : (int) $e['workflow_instance_id'], 'actor_id' => (int) $e['actor_id'], 'actor_type' => $e['actor_type'],
                'remarks' => $e['remarks'], 'created_at' => $e['created_at']], $this->model->events($branch, $id)),
        ];
    }

    public function availability(array $actor, array $input): array
    {
        return $this->control->availability($actor, $input);
    }

    // ---------------------------------------------------------------- changes

    /** Filters: year_id, change_type, status. Staff see requests raised by or touching their units. */
    public function changes(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $clean = [];
        if (is_scalar($filters['year_id'] ?? null) && ctype_digit((string) $filters['year_id'])) {
            $clean['year_id'] = (int) $filters['year_id'];
        }
        foreach (['change_type', 'status'] as $key) {
            if (is_string($filters[$key] ?? null) && $filters[$key] !== '') {
                $clean[$key] = $filters[$key];
            }
        }
        if (!$this->isFinance($actor)) {
            $clean['touching_unit_ids'] = $this->scopeUnits($actor);
            if ($clean['touching_unit_ids'] === []) {
                return [];
            }
        }

        return array_map(fn ($c) => $this->presentChange($c, null), $this->model->changes($actor['branch_id'], $clean));
    }

    public function change(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $c = $this->requireChange($actor, $id);

        return $this->presentChange($c, $this->model->changeLines([$id])[$id]);
    }

    /** {change_type: supplementary|reduction|transfer, year_id, org_unit_id?, reason, lines: [{org_unit_id, budget_head_id, fund_id, amount}]} */
    public function createChange(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $type = is_string($input['change_type'] ?? null) && in_array($input['change_type'], self::CHANGE_TYPES, true) ? $input['change_type'] : null;
        if ($type === null) {
            throw UniversityException::validation(['change_type' => 'Choose one of: ' . implode(', ', self::CHANGE_TYPES) . '.']);
        }
        $yearId = $input['year_id'] ?? null;
        $year = (is_int($yearId) || (is_string($yearId) && ctype_digit($yearId))) ? $this->model->year($branch, (int) $yearId) : null;
        if ($year === null) {
            throw UniversityException::validation(['year_id' => 'Choose a financial year.']);
        }
        $reason = $this->text($input['reason'] ?? null, 1000, 'reason', $errors, true, 'Reason');
        $raising = $this->raisingUnit($actor, $input['org_unit_id'] ?? null, $errors);
        $lines = $this->changeLineFields($branch, $type, $year, $input['lines'] ?? null, $errors);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->assertUnits($actor, array_merge([$raising], array_column($lines, 'org_unit_id')), 'You can only request budget changes for units in your scope.');
        $row = ['fk_branchID' => $branch, 'year_id' => (int) $year['id'], 'change_type' => $type, 'org_unit_id' => $raising, 'reason' => $reason,
            'total_amount' => self::rupees(self::changeTotal($type, $lines)), 'created_by' => $actor['id']];
        $id = $this->model->transaction(function () use ($row, $lines) {
            $id = $this->model->insertChange($row);
            $this->model->replaceChangeLines($id, $lines);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $row + ['lines' => count($lines)], 'Budget ' . $type . ' request created');

        return $this->change($actor, $id);
    }

    /** {reason?, lines?} while draft or returned (not carry-forward, which is worked out again at approval). */
    public function updateChange(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $c = $this->requireChange($actor, $id);
        if ($c['change_type'] === 'carry_forward') {
            throw UniversityException::conflict('A carry-forward is worked out by the system; cancel it and run carry-forward again instead.', 'INVALID_STATUS');
        }
        $errors = [];
        $reason = array_key_exists('reason', $input) ? $this->text($input['reason'], 1000, 'reason', $errors, true, 'Reason') : null;
        $lines = array_key_exists('lines', $input) ? $this->changeLineFields($branch, $c['change_type'], $this->model->year($branch, (int) $c['year_id']), $input['lines'], $errors) : null;
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($lines !== null) {
            $this->assertUnits($actor, array_column($lines, 'org_unit_id'), 'You can only request budget changes for units in your scope.');
        }
        $this->model->transaction(function () use ($branch, $id, $reason, $lines, $c) {
            $current = $this->model->change($branch, $id, true);
            if (!in_array($current['status'], ['draft', 'returned'], true)) {
                throw UniversityException::conflict('Only a draft or returned request can be changed; this one is ' . $current['status'] . '.', 'INVALID_STATUS');
            }
            $row = [];
            if ($reason !== null) {
                $row['reason'] = $reason;
            }
            if ($lines !== null) {
                $this->model->replaceChangeLines($id, $lines);
                $row['total_amount'] = self::rupees(self::changeTotal($c['change_type'], $lines));
            }
            if ($row !== []) {
                $this->model->updateChange($id, $row);
            }
        });
        $this->log($actor, 'UPDATE', $id, [], ['reason' => $reason, 'lines' => $lines === null ? null : count($lines)], 'Budget change request updated');

        return $this->change($actor, $id);
    }

    /** Sends a draft request into approval (transfer: uni_budget_transfer, others: uni_budget_revision), or resubmits a returned one. */
    public function submitChange(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $c = $this->requireChange($actor, $id);
        if ($this->workflow === null) {
            throw new RuntimeException('Approval engine not configured.');
        }
        $this->model->transaction(function () use ($actor, $branch, $id) {
            $c = $this->model->change($branch, $id, true);
            if (!in_array($c['status'], ['draft', 'returned'], true)) {
                throw UniversityException::conflict('Only a draft or returned request can be sent; this one is ' . $c['status'] . '.', 'INVALID_STATUS');
            }
            if ($this->model->changeLines([$id])[$id] === []) {
                throw UniversityException::validation(['lines' => 'The request has no lines.']);
            }
            $this->model->updateChange($id, ['submitted_by' => $actor['id'], 'submitted_at' => ($this->now)()]);
            if ($c['status'] === 'returned') {
                $this->workflow->resubmit($actor, (int) $c['workflow_instance_id'], ['amount' => $c['total_amount']]);
            } else {
                $label = ['supplementary' => 'Supplementary', 'reduction' => 'Budget cut', 'transfer' => 'Re-appropriation', 'carry_forward' => 'Carry-forward'][$c['change_type']];
                $this->workflow->submit($actor, ['document_type' => $c['change_type'] === 'transfer' ? 'uni_budget_transfer' : 'uni_budget_revision', 'document_id' => $id,
                    'org_unit_id' => (int) $c['org_unit_id'], 'amount' => $c['total_amount'], 'document_ref' => mb_substr($label . ' ' . $c['year_code'] . ' #' . $id, 0, 60)], true);
            }
        });
        $this->log($actor, 'UPDATE', $id, ['status' => $c['status']], ['status' => 'pending'], 'Budget change request sent for approval');

        return $this->change($actor, $id);
    }

    public function cancelChange(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->requireChange($actor, $id);
        $this->model->transaction(function () use ($actor, $id) {
            $c = $this->model->change($actor['branch_id'], $id, true);
            if ($c['status'] !== 'draft') {
                throw UniversityException::conflict('Only a draft can be cancelled here; withdraw a request in approval from the approvals screen.', 'INVALID_STATUS');
            }
            $this->model->updateChange($id, ['status' => 'cancelled', 'decided_at' => ($this->now)()]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'cancelled'], 'Budget change request cancelled');

        return $this->change($actor, $id);
    }

    /** Listener body for uni_budget_revision / uni_budget_transfer. */
    public function decideChange(int $branchId, int $id, string $status, int $instanceId): void
    {
        $c = $this->model->change($branchId, $id, true);
        if ($c === null) {
            return;
        }
        $row = ['workflow_instance_id' => $instanceId, 'status' => $status];
        if (in_array($status, ['approved', 'rejected', 'cancelled'], true)) {
            $row['decided_at'] = ($this->now)();
        }
        if ($status === 'approved') {
            $approver = $this->model->lastApprover($instanceId) ?? ['actor_id' => 0, 'actor_type' => 'admin'];
            if ($c['change_type'] === 'carry_forward') {
                $row['total_amount'] = self::rupees($this->applyCarryForward($branchId, $c, $approver, $instanceId));
            } else {
                $this->applyChange($branchId, $c, $approver, $instanceId);
            }
        }
        $this->model->updateChange($id, $row);
    }

    private function applyChange(int $branchId, array $c, array $approver, int $instanceId): void
    {
        $lines = $this->model->changeLines([(int) $c['id']])[(int) $c['id']];
        $ids = [];
        foreach ($lines as $l) {
            $increase = self::dbPaise($l['amount']) > 0;
            $id = $this->model->allocationIdByKey($branchId, (int) $l['year_id'], (int) $l['org_unit_id'], (int) $l['budget_head_id'], (int) $l['fund_id'], $increase ? (int) $approver['actor_id'] : null);
            if ($id === null) {
                throw UniversityException::conflict($l['org_unit_name'] . ' has no ' . $l['head_code'] . ' / ' . $l['fund_code'] . ' budget to take from.', 'NO_ALLOCATION');
            }
            $ids[(int) $l['id']] = $id;
        }
        $locked = $this->model->lockAllocations($branchId, array_values($ids));
        foreach ($lines as $l) {
            $allocation = $locked[$ids[(int) $l['id']]];
            if ($allocation['status'] === 'frozen') {
                throw UniversityException::conflict('The ' . $allocation['year_code'] . ' budget was carried forward and is closed.', 'BUDGET_FROZEN');
            }
            $amount = self::dbPaise($l['amount']);
            if ($amount < 0) {
                $f = self::figures($allocation, $this->actualOf($allocation));
                if (-$amount > $f['available']) {
                    throw UniversityException::conflict($allocation['org_unit_name'] . ' ' . $allocation['head_code'] . ' / ' . $allocation['fund_code'] . ': only ' . self::rupees(max(0, $f['available']))
                        . ' is free (budget ' . self::rupees($f['current']) . ', committed ' . self::rupees($f['committed']) . ', spent ' . self::rupees($f['actual']) . '); cannot take ' . self::rupees(-$amount) . '.', 'BUDGET_IN_USE');
                }
            }
            $type = $c['change_type'] === 'transfer' ? ($amount > 0 ? 'transfer_in' : 'transfer_out') : $c['change_type'];
            $this->control->move($approver, $branchId, $allocation, $type, abs($amount), 0, 'ch:' . $c['id'] . ':l:' . $l['id'], ['change_id' => (int) $c['id'], 'workflow_instance_id' => $instanceId]);
            $this->model->setChangeLineAllocation((int) $l['id'], (int) $allocation['id']);
            // Later lines of the same request see this line's effect.
            $locked = $this->model->lockAllocations($branchId, array_values($ids));
        }
    }

    /** @return list<array> change lines (amount signed paise inside the rows as DECIMAL strings) */
    private function changeLineFields(int $branchId, string $type, array $year, $value, array &$errors): array
    {
        if (!is_array($value) || $value === [] || count($value) > self::MAX_LINES) {
            $errors['lines'] = 'Send 1 to ' . self::MAX_LINES . ' lines.';

            return [];
        }
        $out = [];
        $seen = [];
        $sum = 0;
        $funds = [];
        $plus = 0;
        $minus = 0;
        foreach (array_values($value) as $i => $line) {
            if (!is_array($line)) {
                $errors["lines.$i"] = 'Each line is an object.';
                continue;
            }
            [$unit, $head, $fund] = $this->budgetKey($branchId, $line, $errors, "lines.$i.");
            $amount = $this->amountIn($line['amount'] ?? null, "lines.$i.amount", $errors, $type === 'transfer');
            if ($unit === null || $head === null || $fund === null || $amount === null) {
                continue;
            }
            $key = $unit . '-' . $head . '-' . $fund;
            if (isset($seen[$key])) {
                $errors["lines.$i.budget_head_id"] = 'The same unit, head and fund are already on line ' . ($seen[$key] + 1) . '.';
                continue;
            }
            $seen[$key] = $i;
            if ($type === 'reduction') {
                $amount = -$amount;
            }
            $sum += $amount;
            $amount > 0 ? $plus++ : $minus++;
            $funds[$fund] = true;
            if ($amount < 0) {
                $id = $this->model->allocationIdByKey($branchId, (int) $year['id'], $unit, $head, $fund, null);
                $a = $id === null ? null : $this->model->allocation($branchId, $id);
                if ($a === null) {
                    $errors["lines.$i.budget_head_id"] = 'There is no ' . $year['code'] . ' budget for this unit, head and fund to take from.';
                    continue;
                }
                if ($a['status'] === 'frozen') {
                    throw UniversityException::conflict('The ' . $year['code'] . ' budget was carried forward and is closed.', 'BUDGET_FROZEN');
                }
            }
            $out[] = ['year_id' => (int) $year['id'], 'org_unit_id' => $unit, 'budget_head_id' => $head, 'fund_id' => $fund, 'amount' => self::rupees($amount)];
        }
        if ($type === 'transfer' && !isset($errors['lines']) && $out !== []) {
            if ($plus === 0 || $minus === 0 || $sum !== 0) {
                $errors['lines'] = 'A transfer takes from one or more budgets (minus) and gives the same total to others (plus); the lines must add up to 0.';
            } elseif (count($funds) > 1) {
                $errors['lines'] = 'Budget can only be moved within the same fund.';
            }
        }

        return $out;
    }

    private static function changeTotal(string $type, array $lines): int
    {
        $total = 0;
        foreach ($lines as $l) {
            $amount = self::dbPaise($l['amount']);
            $total += $type === 'reduction' ? -$amount : max(0, $amount);
        }

        return $total;
    }

    private function raisingUnit(array $actor, $value, array &$errors): ?int
    {
        if ($value === null || $value === '') {
            $root = $this->model->rootUnitId($actor['branch_id']);
            if ($root === null) {
                $errors['org_unit_id'] = 'Choose the unit raising the request.';
            }

            return $root;
        }
        $unit = (is_int($value) || (is_string($value) && ctype_digit($value))) ? $this->model->orgUnit($actor['branch_id'], (int) $value) : null;
        if ($unit === null) {
            $errors['org_unit_id'] = 'Choose the unit raising the request.';

            return null;
        }

        return (int) $unit['id'];
    }

    private function requireChange(array $actor, int $id): array
    {
        $c = $id > 0 ? $this->model->change($actor['branch_id'], $id) : null;
        if ($c !== null && !$this->isFinance($actor)) {
            $scope = $this->scopeUnits($actor);
            $units = array_merge([(int) $c['org_unit_id']], array_map('intval', array_column($this->model->changeLines([$id])[$id], 'org_unit_id')));
            if (array_intersect($units, $scope) === []) {
                $c = null;
            }
        }
        if ($c === null) {
            throw UniversityException::notFound('Budget change request not found.');
        }

        return $c;
    }

    private function presentChange(array $c, ?array $lines): array
    {
        $out = ['id' => (int) $c['id'], 'change_type' => $c['change_type'], 'year_id' => (int) $c['year_id'], 'year_code' => $c['year_code'],
            'target_year_id' => $c['target_year_id'] === null ? null : (int) $c['target_year_id'], 'target_year_code' => $c['target_year_code'],
            'org_unit_id' => (int) $c['org_unit_id'], 'org_unit_name' => $c['org_unit_name'], 'reason' => $c['reason'], 'status' => $c['status'], 'total_amount' => $c['total_amount'],
            'workflow_instance_id' => $c['workflow_instance_id'] === null ? null : (int) $c['workflow_instance_id'], 'approval_status' => $c['approval_status'],
            'created_by' => (int) $c['created_by'], 'submitted_at' => $c['submitted_at'], 'decided_at' => $c['decided_at']];
        if ($lines !== null) {
            $out['lines'] = array_map(static fn ($l) => ['id' => (int) $l['id'], 'year_id' => (int) $l['year_id'], 'year_code' => $l['year_code'], 'org_unit_id' => (int) $l['org_unit_id'],
                'org_unit_name' => $l['org_unit_name'], 'budget_head_id' => (int) $l['budget_head_id'], 'head_code' => $l['head_code'], 'fund_id' => (int) $l['fund_id'],
                'fund_code' => $l['fund_code'], 'amount' => $l['amount'], 'committed_moved' => $l['committed_moved'],
                'allocation_id' => $l['allocation_id'] === null ? null : (int) $l['allocation_id']], $lines);
        }

        return $out;
    }

    // ---------------------------------------------------------- carry-forward

    /** {from_year_id, to_year_id} What would move today (budget office). */
    public function carryForwardPreview(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        [$from, $to] = $this->carryYears($actor['branch_id'], $input);
        $plan = $this->carryPlan($actor['branch_id'], $from, false);

        return ['from_year' => $from['code'], 'to_year' => $to['code'], 'rows' => array_map(fn ($r) => $this->presentCarry($r), $plan),
            'totals' => ['open_commitments' => self::rupees(array_sum(array_column($plan, 'open'))), 'unspent_carried' => self::rupees(array_sum(array_column($plan, 'unspent'))),
                'budget_moved' => self::rupees(array_sum(array_column($plan, 'budget')))]];
    }

    /** {from_year_id, to_year_id, reason} Creates the carry-forward request (draft); send it with budget-changes/{id}/submit. */
    public function createCarryForward(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        [$from, $to] = $this->carryYears($branch, $input);
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 1000, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if (($this->today)() < $from['end_date']) {
            throw UniversityException::conflict('Carry-forward runs at year end, on or after ' . $from['end_date'] . '.', 'YEAR_NOT_ENDED');
        }
        $root = $this->model->rootUnitId($branch);
        if ($root === null) {
            throw UniversityException::conflict('Add the university unit (top of the org unit tree) first; carry-forward is raised by it.', 'NO_UNIVERSITY_UNIT');
        }
        if ($this->model->changes($branch, ['year_id' => (int) $from['id'], 'change_type' => 'carry_forward', 'statuses' => ['draft', 'pending', 'returned', 'approved']]) !== []) {
            throw UniversityException::conflict('There is already a carry-forward from ' . $from['code'] . '.', 'CARRY_EXISTS');
        }
        $plan = $this->carryPlan($branch, $from, false);
        $lines = $this->carryLines($from, $to, $plan, null);
        $row = ['fk_branchID' => $branch, 'year_id' => (int) $from['id'], 'target_year_id' => (int) $to['id'], 'change_type' => 'carry_forward', 'org_unit_id' => $root,
            'reason' => $reason, 'total_amount' => self::rupees(array_sum(array_column($plan, 'budget'))), 'created_by' => $actor['id']];
        $id = $this->model->transaction(function () use ($row, $lines) {
            $id = $this->model->insertChange($row);
            $this->model->replaceChangeLines($id, $lines);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $row + ['allocations' => count($plan)], 'Budget carry-forward request created');

        return $this->change($actor, $id) + ['note' => 'The figures are worked out again when the last approver approves.'];
    }

    /** @return int budget moved (paise) */
    private function applyCarryForward(int $branchId, array $c, array $approver, int $instanceId): int
    {
        $from = $this->model->year($branchId, (int) $c['year_id']);
        $to = $this->model->year($branchId, (int) $c['target_year_id']);
        $active = $this->model->allocations($branchId, ['year_id' => (int) $from['id'], 'status' => 'active']);
        $activeIds = array_map(static fn ($a) => (int) $a['id'], $active);
        if (($waiting = $this->model->pendingOverrides($branchId, $activeIds)) > 0) {
            throw UniversityException::conflict($waiting . ' over-budget request(s) of ' . $from['code'] . ' are still waiting for approval. Decide them first.', 'PENDING_OVERRIDES');
        }
        $plan = $this->carryPlan($branchId, $from, true);
        $newIds = [];
        foreach ($plan as $r) {
            $a = $r['allocation'];
            $newIds[(int) $a['id']] = $this->model->allocationIdByKey($branchId, (int) $to['id'], (int) $a['org_unit_id'], (int) $a['budget_head_id'], (int) $a['fund_id'], (int) $approver['actor_id']);
        }
        $locked = $this->model->lockAllocations($branchId, array_values($newIds));
        $commitments = [];
        foreach ($this->model->lockOpenCommitments($branchId, $activeIds) as $cm) {
            $commitments[(int) $cm['allocation_id']][] = (int) $cm['id'];
        }
        $refs = ['change_id' => (int) $c['id'], 'workflow_instance_id' => $instanceId];
        foreach ($plan as $r) {
            $old = $r['allocation'];
            $new = $locked[$newIds[(int) $old['id']]];
            $this->control->move($approver, $branchId, $old, 'carry_out', $r['budget'], -$r['open'], 'ch:' . $c['id'] . ':out:' . $old['id'], $refs);
            $this->control->move($approver, $branchId, $new, 'carry_in', $r['budget'], $r['open'], 'ch:' . $c['id'] . ':in:' . $old['id'], $refs);
            foreach ($commitments[(int) $old['id']] ?? [] as $commitmentId) {
                $this->model->updateCommitment($commitmentId, ['allocation_id' => (int) $new['id']]);
            }
        }
        $this->model->replaceChangeLines((int) $c['id'], $this->carryLines($from, $to, $plan, $newIds));
        $this->model->setAllocationStatus($branchId, $activeIds, 'frozen');

        return array_sum(array_column($plan, 'budget'));
    }

    /**
     * Per active allocation of the year: open commitments, unspent carried (funds that carry), budget moved
     * (open + unspent, never more than the budget there is). Locks the allocations when $lock.
     */
    private function carryPlan(int $branchId, array $from, bool $lock): array
    {
        $rows = $this->model->allocations($branchId, ['year_id' => (int) $from['id'], 'status' => 'active']);
        if ($lock && $rows !== []) {
            $rows = array_values($this->model->lockAllocations($branchId, array_map(static fn ($a) => (int) $a['id'], $rows)));
        }
        $actuals = $this->actualMap($from, []);
        $settings = $this->model->fundSettings($branchId);
        $funds = array_column($this->model->listRows('fund', $branchId), null, 'id');
        $plan = [];
        foreach ($rows as $a) {
            $f = self::figures($a, $actuals[$a['org_unit_id'] . '-' . $a['budget_head_id'] . '-' . $a['fund_id']] ?? 0);
            $carries = self::carriesUnspent($funds[(int) $a['fund_id']], $settings);
            $unspent = $carries ? max(0, $f['available']) : 0;
            $budget = min($f['committed'] + $unspent, max(0, $f['current']));
            if ($budget === 0 && $f['committed'] === 0) {
                continue;
            }
            $plan[] = ['allocation' => $a, 'open' => $f['committed'], 'unspent' => $unspent, 'budget' => $budget, 'carries' => $carries, 'figures' => $f];
        }

        return $plan;
    }

    private function carryLines(array $from, array $to, array $plan, ?array $newIds): array
    {
        $lines = [];
        foreach ($plan as $r) {
            $a = $r['allocation'];
            $key = ['org_unit_id' => (int) $a['org_unit_id'], 'budget_head_id' => (int) $a['budget_head_id'], 'fund_id' => (int) $a['fund_id']];
            $lines[] = ['year_id' => (int) $from['id']] + $key + ['amount' => self::rupees(-$r['budget']), 'committed_moved' => self::rupees(-$r['open']),
                'allocation_id' => $newIds === null ? null : (int) $a['id']];
            $lines[] = ['year_id' => (int) $to['id']] + $key + ['amount' => self::rupees($r['budget']), 'committed_moved' => self::rupees($r['open']),
                'allocation_id' => $newIds === null ? null : $newIds[(int) $a['id']]];
        }

        return $lines;
    }

    private function presentCarry(array $r): array
    {
        $a = $r['allocation'];

        return ['allocation_id' => (int) $a['id'], 'org_unit_id' => (int) $a['org_unit_id'], 'org_unit_name' => $a['org_unit_name'], 'head_code' => $a['head_code'], 'fund_code' => $a['fund_code'],
            'carries_unspent' => $r['carries'], 'current' => self::rupees($r['figures']['current']), 'actual' => self::rupees($r['figures']['actual']),
            'open_commitments' => self::rupees($r['open']), 'unspent_carried' => self::rupees($r['unspent']), 'budget_moved' => self::rupees($r['budget'])];
    }

    /** @return array{0: array, 1: array} */
    private function carryYears(int $branchId, array $input): array
    {
        $get = function (string $key) use ($branchId, $input): ?array {
            $v = $input[$key] ?? null;

            return (is_int($v) || (is_string($v) && ctype_digit($v))) ? $this->model->year($branchId, (int) $v) : null;
        };
        $from = $get('from_year_id');
        $to = $get('to_year_id');
        $errors = [];
        if ($from === null) {
            $errors['from_year_id'] = 'Choose the year to carry from.';
        }
        if ($to === null) {
            $errors['to_year_id'] = 'Choose the year to carry into.';
        } elseif ($from !== null && $to['start_date'] !== (new DateTimeImmutable($from['end_date']))->modify('+1 day')->format('Y-m-d')) {
            $errors['to_year_id'] = 'Carry into the year that starts right after ' . $from['code'] . '.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return [$from, $to];
    }

    // ------------------------------------------------------ manual commitments

    /** Budget office: {date, org_unit_id, budget_head_id, fund_id, amount, document_ref, remarks?} */
    public function createManualCommitment(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $errors = [];
        if ($this->text($input['document_ref'] ?? null, 100, 'document_ref', $errors, true, 'Reference (e.g. contract number)') === null) {
            throw UniversityException::validation($errors);
        }

        return $this->model->transaction(function () use ($actor, $input) {
            $documentId = $this->model->nextManualDocumentId($actor['branch_id']);

            return $this->control->reserve($actor, ['source_module' => 'manual', 'document_id' => $documentId, 'line_key' => '1'] + $input);
        });
    }

    /** Budget office, manual commitments only. action: adjust {amount} | release {amount} | close | cancel. */
    public function manualCommitmentAction(array $actor, int $id, string $action, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $c = $id > 0 ? $this->model->commitment($actor['branch_id'], $id) : null;
        if ($c === null) {
            throw UniversityException::notFound('Budget commitment not found.');
        }
        if ($c['source_module'] !== 'manual') {
            throw UniversityException::conflict('This commitment belongs to ' . $c['source_module'] . ' and changes with its document there.', 'NOT_MANUAL');
        }
        $source = ['source_module' => 'manual', 'document_id' => (int) $c['document_id'], 'line_key' => $c['line_key']];
        $step = is_scalar($input['step_key'] ?? null) && trim((string) $input['step_key']) !== '' ? trim((string) $input['step_key']) : 'm' . date('YmdHis') . bin2hex(random_bytes(3));
        switch ($action) {
            case 'adjust':
                return $this->control->adjust($actor, $source + ['amount' => $input['amount'] ?? null, 'step_key' => $step]);
            case 'release':
                return $this->control->release($actor, $source + ['amount' => $input['amount'] ?? null, 'step_key' => $step]);
            case 'close':
            case 'cancel':
                return $this->control->close($actor, $source + ['cancel' => $action === 'cancel']);
        }
        throw UniversityException::notFound('Unknown action.');
    }

    // ---------------------------------------------------------------- helpers

    private function yearFilter(int $branchId, $value): array
    {
        $year = $value !== null && $value !== '' ? (is_scalar($value) && ctype_digit((string) $value) ? $this->model->year($branchId, (int) $value) : null)
            : $this->model->yearCovering($branchId, ($this->today)());
        if ($year === null) {
            throw UniversityException::validation(['year_id' => 'Choose a financial year.']);
        }

        return $year;
    }

    /** @return array<string, int> "unit-head-fund" => actual paise for the year */
    private function actualMap(array $year, array $where): array
    {
        $filters = [];
        if (!empty($where['org_unit_ids'])) {
            $filters['org_unit_ids'] = $where['org_unit_ids'];
        }
        if (!empty($where['budget_head_id'])) {
            $filters['budget_head_ids'] = [$where['budget_head_id']];
        }
        if (!empty($where['fund_id'])) {
            $filters['fund_id'] = $where['fund_id'];
        }
        $map = [];
        foreach ($this->model->actuals($year['start_date'], $year['end_date'], $filters) as $r) {
            $map[$r['org_unit_id'] . '-' . $r['budget_head_id'] . '-' . $r['fund_id']] = self::dbPaise($r['actual']);
        }

        return $map;
    }

    private function text($value, int $max, string $field, array &$errors, bool $required, string $label): ?string
    {
        $text = is_scalar($value) ? trim((string) $value) : '';
        if ($text === '') {
            if ($required) {
                $errors[$field] = $label . ' is required.';
            }

            return null;
        }
        if (mb_strlen($text) > $max) {
            $errors[$field] = $label . ' can be up to ' . $max . ' characters.';

            return null;
        }

        return $text;
    }
}
