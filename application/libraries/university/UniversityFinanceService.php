<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityFinanceSupport.php';
require_once __DIR__ . '/UniversityPostingAdapter.php';
require_once __DIR__ . '/UniversityScopeService.php';
require_once __DIR__ . '/UniversityWorkflowService.php';

/**
 * University financial dimensions (module M5; tenant migration 20261209_013;
 * design docs/university/E4_M5_Financial_Dimensions_Design.html, M5-Q1..Q10).
 *
 * - Financial years (normally April-March) with 12 monthly periods. A period
 *   is closed by the finance office (a per-ledger snapshot is kept); earlier
 *   months must be closed first. Reopening goes through the M4 chain
 *   uni_fin_period_reopen.
 * - Tag lists: cost centres, funds, budget heads, projects / grants. Used
 *   items are made inactive, never deleted.
 * - Lines of existing vouchers (fees, payroll, hostel, manual ...) are tagged
 *   afterwards: by ledger defaults (apply-defaults) or by hand. Only tags
 *   change, never amounts or ledgers; lines of university postings and lines
 *   in closed months cannot be re-tagged.
 * - Posting rules say which ledger each line role of a university posting
 *   uses (UniversityPostingAdapter).
 *
 * Access: the finance office (administrator or position finance_officer)
 * manages everything here; other university staff may read the tag lists.
 */
class UniversityFinanceService
{
    use UniversityFinanceSupport;

    public const FUND_TYPES = ['general', 'endowment', 'corpus', 'earmarked_grant', 'plan_grant', 'other'];
    public const PROJECT_TYPES = ['research', 'grant', 'consultancy', 'other'];
    public const HEAD_TYPES = ['revenue', 'capital'];
    public const STATUSES = ['active', 'inactive'];
    public const PROJECT_STATUSES = ['active', 'closed', 'inactive'];
    public const GROUP_BY = ['fund', 'cost_centre', 'org_unit', 'campus', 'budget_head', 'project'];
    private const NAME = '/^[a-z][a-z0-9_]{1,39}$/';
    private const MAX_TAG_LINES = 500;
    private const DEFAULTS_BATCH = 5000;

    private $model;
    private ?UniversityScopeService $scopes;
    private ?UniversityWorkflowService $workflow;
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
    }

    /**
     * Listener for UniversityWorkflowService: an approved reopen request opens
     * the period again (same transaction).
     *
     * @return array<string, callable>
     */
    public static function workflowListeners($model, ?callable $now = null): array
    {
        $now = $now ?? static fn (): string => date('Y-m-d H:i:s');

        return [
            'uni_fin_period_reopen' => static function (int $branchId, int $periodId, string $status, int $instanceId) use ($model, $now): void {
                $change = ['reopen_workflow_instance_id' => $instanceId];
                if ($status === 'approved') {
                    $change += ['status' => 'open', 'reopened_at' => $now()];
                }
                $model->updatePeriod($branchId, $periodId, $change);
                $period = $status === 'approved' ? $model->period($branchId, $periodId) : null;
                if ($period !== null) {
                    $model->updateYear($branchId, (int) $period['year_id'], ['status' => 'open']);
                }
            },
        ];
    }

    // ---------------------------------------------------------------- options

    public function options(array $actor): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $short = static fn (array $rows, string $name = 'name') => array_map(static fn ($r) => ['id' => (int) $r['id'], 'code' => $r['code'], 'name' => $r[$name]], $rows);

        return [
            'is_finance' => $this->isFinance($actor),
            'fund_types' => self::FUND_TYPES, 'project_types' => self::PROJECT_TYPES, 'head_types' => self::HEAD_TYPES, 'statuses' => self::STATUSES,
            'project_statuses' => self::PROJECT_STATUSES, 'group_by' => self::GROUP_BY, 'voucher_types' => UniversityPostingAdapter::VOUCHER_TYPES,
            'cost_centres' => $short($this->model->listRows('cost_centre', $branch, ['status' => 'active'])),
            'funds' => $short($this->model->listRows('fund', $branch, ['status' => 'active'])),
            'budget_heads' => $short($this->model->listRows('budget_head', $branch, ['status' => 'active'])),
            'projects' => $short($this->model->listRows('project', $branch, ['status' => 'active']), 'title'),
            'ledgers' => array_values(array_map(static fn ($l) => ['id' => (int) $l['id'], 'name' => $l['name'], 'code' => $l['code'], 'nature' => $l['nature'], 'status' => $l['status']], $this->model->ledgers())),
            'approval_document_types' => ['uni_fin_period_reopen'],
        ];
    }

    // ------------------------------------------------------ years and periods

    public function years(array $actor): array
    {
        $this->assertReady($actor);
        $periods = [];
        foreach ($this->model->periods($actor['branch_id']) as $p) {
            $periods[(int) $p['year_id']][$p['status']] = ($periods[(int) $p['year_id']][$p['status']] ?? 0) + 1;
        }

        return array_map(fn ($y) => $this->presentYear($y) + ['open_periods' => $periods[(int) $y['id']]['open'] ?? 0, 'closed_periods' => $periods[(int) $y['id']]['closed'] ?? 0],
            $this->model->years($actor['branch_id']));
    }

    public function year(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $year = $id > 0 ? $this->model->year($actor['branch_id'], $id) : null;
        if ($year === null) {
            throw UniversityException::notFound('Financial year not found.');
        }

        return $this->presentYear($year) + ['periods' => array_map(fn ($p) => $this->presentPeriod($p), $this->model->periods($actor['branch_id'], $id))];
    }

    /** {start_date (1st of a month), code?} Creates the year and its 12 monthly periods. */
    public function createYear(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $errors = [];
        $start = $this->date($input['start_date'] ?? null, 'start_date', $errors, true, 'Start date');
        if ($start !== null && substr($start, 8, 2) !== '01') {
            $errors['start_date'] = 'A financial year starts on the 1st of a month (normally 1 April).';
        }
        $code = null;
        if ($start !== null && !isset($errors['start_date'])) {
            $first = new DateTimeImmutable($start);
            $end = $first->modify('+12 months')->modify('-1 day')->format('Y-m-d');
            $code = is_scalar($input['code'] ?? null) && trim((string) $input['code']) !== '' ? trim((string) $input['code']) : $first->format('Y') . '-' . $first->modify('+12 months -1 day')->format('y');
            if (!preg_match('/^[0-9A-Za-z][0-9A-Za-z\-\/]{1,19}$/', $code)) {
                $errors['code'] = 'Code: 2-20 letters, digits, - or /.';
            } elseif ($this->model->yearCodeTaken($actor['branch_id'], $code)) {
                $errors['code'] = 'A financial year with this code already exists.';
            }
            if (($overlap = $this->model->overlappingYear($actor['branch_id'], $start, $end)) !== null) {
                $errors['start_date'] = 'This overlaps financial year ' . $overlap['code'] . ' (' . $overlap['start_date'] . ' to ' . $overlap['end_date'] . ').';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $periods = [];
        for ($i = 0; $i < 12; $i++) {
            $from = $first->modify('+' . $i . ' months');
            $periods[] = ['fk_branchID' => $actor['branch_id'], 'period_no' => $i + 1, 'start_date' => $from->format('Y-m-d'), 'end_date' => $from->modify('last day of this month')->format('Y-m-d')];
        }
        $row = ['fk_branchID' => $actor['branch_id'], 'code' => $code, 'start_date' => $start, 'end_date' => $end, 'created_by' => $actor['id']];
        $id = $this->model->transaction(fn () => $this->model->insertYear($row, $periods));
        $this->log($actor, 'CREATE', $id, [], $row, 'Financial year created');

        return $this->year($actor, $id);
    }

    /** Closes a month: earlier months must be closed; saves the per-ledger snapshot. */
    public function closePeriod(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $result = $this->model->transaction(function () use ($actor, $branch, $id) {
            $period = $id > 0 ? $this->model->period($branch, $id, true) : null;
            if ($period === null) {
                throw UniversityException::notFound('Period not found.');
            }
            if ($period['status'] === 'closed') {
                throw UniversityException::conflict('This month is already closed.', 'ALREADY_CLOSED');
            }
            if (($earlier = $this->model->earlierOpenPeriods($branch, $period['start_date'])) > 0) {
                throw UniversityException::conflict('Close the ' . $earlier . ' earlier open month(s) first.', 'EARLIER_OPEN');
            }
            $snapshot = array_map(static fn ($r) => ['ledger_id' => (int) $r['ledger_id'], 'debit' => self::rupees(self::dbPaise($r['debit'])),
                'credit' => self::rupees(self::dbPaise($r['credit'])), 'line_count' => (int) $r['line_count']], $this->model->ledgerTotals($period['start_date'], $period['end_date']));
            $this->model->replaceSnapshot($id, $snapshot);
            $this->model->updatePeriod($branch, $id, ['status' => 'closed', 'closed_at' => ($this->now)(), 'closed_by' => $actor['id']]);
            if ($this->model->openPeriodsOfYear((int) $period['year_id']) === 0) {
                $this->model->updateYear($branch, (int) $period['year_id'], ['status' => 'closed']);
            }

            return ['period' => $period, 'ledgers' => count($snapshot)];
        });
        $period = $result['period'];
        $untagged = $this->model->countEntries($branch, ['from_date' => $period['start_date'], 'to_date' => $period['end_date'], 'tagged' => 'no']);
        $this->log($actor, 'UPDATE', $id, ['status' => 'open'], ['status' => 'closed', 'ledgers' => $result['ledgers'], 'untagged_lines' => $untagged], 'Financial period closed');

        return $this->presentPeriod($this->model->period($branch, $id)) + ['untagged_lines' => $untagged];
    }

    /** {reason} Sends a closed month for reopening through the M4 chain uni_fin_period_reopen. */
    public function requestReopen(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $period = $id > 0 ? $this->model->period($branch, $id) : null;
        if ($period === null) {
            throw UniversityException::notFound('Period not found.');
        }
        if ($period['status'] !== 'closed') {
            throw UniversityException::conflict('Only a closed month can be reopened.', 'NOT_CLOSED');
        }
        $root = $this->model->rootUnitId($branch);
        if ($root === null) {
            throw UniversityException::conflict('Add the university unit (top of the org unit tree) first; reopen requests are raised by it.', 'NO_UNIVERSITY_UNIT');
        }
        if ($this->workflow === null) {
            throw new RuntimeException('Approval engine not configured.');
        }
        $this->model->transaction(function () use ($actor, $branch, $id, $root, $period, $reason) {
            $this->model->updatePeriod($branch, $id, ['reopen_reason' => $reason]);
            $this->workflow->submit($actor, ['document_type' => 'uni_fin_period_reopen', 'document_id' => $id, 'org_unit_id' => $root,
                'document_ref' => 'Reopen ' . $period['year_code'] . ' month ' . $period['period_no']], true);
        });
        $this->log($actor, 'UPDATE', $id, [], ['reopen_requested' => true, 'reason' => $reason], 'Financial period reopen requested');

        return $this->presentPeriod($this->model->period($branch, $id));
    }

    private function presentYear(array $y): array
    {
        return ['id' => (int) $y['id'], 'code' => $y['code'], 'start_date' => $y['start_date'], 'end_date' => $y['end_date'], 'status' => $y['status']];
    }

    private function presentPeriod(array $p): array
    {
        return ['id' => (int) $p['id'], 'year_id' => (int) $p['year_id'], 'year_code' => $p['year_code'], 'period_no' => (int) $p['period_no'], 'start_date' => $p['start_date'],
            'end_date' => $p['end_date'], 'status' => $p['status'], 'closed_at' => $p['closed_at'], 'closed_by' => $p['closed_by'] === null ? null : (int) $p['closed_by'],
            'reopen_workflow_instance_id' => $p['reopen_workflow_instance_id'] === null ? null : (int) $p['reopen_workflow_instance_id'],
            'reopen_status' => $p['reopen_status'], 'reopen_reason' => $p['reopen_reason'], 'reopened_at' => $p['reopened_at']];
    }

    // -------------------------------------------------------------- tag lists

    /** kind: cost_centre | fund | budget_head | project. Filters: status, q, org_unit_id, fund_id. Readable by all university staff. */
    public function lists(array $actor, string $kind, array $filters): array
    {
        $this->assertReady($actor);
        $clean = [];
        if (in_array($filters['status'] ?? null, self::PROJECT_STATUSES, true)) {
            $clean['status'] = $filters['status'];
        }
        if (is_string($filters['q'] ?? null) && trim($filters['q']) !== '') {
            $clean['q'] = mb_substr(trim($filters['q']), 0, 60);
        }
        if (($unit = $this->positiveInt($filters['org_unit_id'] ?? null)) !== null && in_array($kind, ['cost_centre', 'project'], true)) {
            $clean['org_unit_ids'] = [$unit];
        }
        if (($fund = $this->positiveInt($filters['fund_id'] ?? null)) !== null && $kind === 'project') {
            $clean['fund_id'] = $fund;
        }
        $rows = $this->model->listRows($kind, $actor['branch_id'], $clean);

        return $this->presentList($kind, $rows);
    }

    public function listItem(array $actor, string $kind, int $id): array
    {
        $this->assertReady($actor);

        return $this->presentList($kind, [$this->requireItem($actor, $kind, $id)])[0];
    }

    public function createItem(array $actor, string $kind, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        [$row, $links] = $this->itemFields($actor, $kind, $input, null);
        $row += ['fk_branchID' => $actor['branch_id'], 'created_by' => $actor['id']];
        $id = $this->model->transaction(function () use ($kind, $row, $links) {
            $id = $this->model->insertListRow($kind, $row);
            $this->saveLinks($kind, $id, $links);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $row + $links, 'Finance ' . str_replace('_', ' ', $kind) . ' created');

        return $this->listItem($actor, $kind, $id);
    }

    public function updateItem(array $actor, string $kind, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $current = $this->requireItem($actor, $kind, $id);
        [$row, $links] = $this->itemFields($actor, $kind, $input, $current);
        $this->model->transaction(function () use ($actor, $kind, $id, $row, $links) {
            $this->model->updateListRow($kind, $actor['branch_id'], $id, $row);
            $this->saveLinks($kind, $id, $links);
        });
        $this->clearTagCache();
        $this->log($actor, 'UPDATE', $id, $current, $row + $links, 'Finance ' . str_replace('_', ' ', $kind) . ' updated');

        return $this->listItem($actor, $kind, $id);
    }

    private function requireItem(array $actor, string $kind, int $id): array
    {
        $row = $this->model->listRow($kind, $actor['branch_id'], $id);
        if ($row === null) {
            throw UniversityException::notFound(ucfirst(str_replace('_', ' ', $kind)) . ' not found.');
        }

        return $row;
    }

    /** @return array{0: array, 1: array} [row, links (ledger_ids / budget_head_ids)] */
    private function itemFields(array $actor, string $kind, array $input, ?array $current): array
    {
        $branch = $actor['branch_id'];
        $errors = [];
        $pick = static fn (string $key) => array_key_exists($key, $input) ? $input[$key] : ($current[$key] ?? null);
        $row = ['code' => $this->code($pick('code'), 30, 'code', $errors)];
        if ($row['code'] !== null && $this->model->listCodeTaken($kind, $branch, $row['code'], (int) ($current['id'] ?? 0))) {
            $errors['code'] = 'This code is already used.';
        }
        $row += $kind === 'project'
            ? ['title' => $this->text($pick('title'), 255, 'title', $errors, true, 'Title')]
            : ['name' => $this->text($pick('name'), 150, 'name', $errors, true, 'Name')];
        $row['status'] = $this->choice($pick('status'), $kind === 'project' ? self::PROJECT_STATUSES : self::STATUSES, 'status', $errors, 'active');
        $links = [];
        $used = $current !== null && $this->model->tagUsed($kind . '_id', (int) $current['id']);
        if ($current !== null && $row['status'] === 'inactive' && $current['status'] === 'active' && in_array($kind, ['fund', 'budget_head'], true)
            && $this->model->budgetAllocationCount($kind . '_id', (int) $current['id'], true) > 0) {
            $errors['status'] = 'This ' . str_replace('_', ' ', $kind) . ' has budget allocations in a year that is still open (M6); it can be made inactive after carry-forward.';
        } elseif ($current !== null && $row['status'] === 'inactive' && $current['status'] === 'active' && in_array($kind, ['fund', 'budget_head'], true)
            && $this->model->openRequisitionLineCount($kind . '_id', (int) $current['id']) > 0) {
            $errors['status'] = 'This ' . str_replace('_', ' ', $kind) . ' is on open requisition lines (M8); close those lines first.';
        }

        if ($kind === 'cost_centre' || $kind === 'project') {
            $unitId = $this->positiveInt($pick('org_unit_id'));
            $unit = $unitId === null ? null : $this->model->orgUnit($branch, $unitId);
            if ($unit === null || ($unit['status'] !== 'active' && $unitId !== (int) ($current['org_unit_id'] ?? 0))) {
                $errors['org_unit_id'] = 'Choose an active unit.';
            } elseif ($kind === 'cost_centre' && $used && $unitId !== (int) $current['org_unit_id']) {
                $errors['org_unit_id'] = 'This cost centre is already used on lines, defaults or rules; its unit cannot change. Create a new cost centre instead.';
            }
            $row['org_unit_id'] = $unitId;
        }
        if ($kind === 'fund') {
            $row['fund_type'] = $this->choice($pick('fund_type'), self::FUND_TYPES, 'fund_type', $errors, 'general');
            $row['grantor'] = $this->text($pick('grantor'), 150, 'grantor', $errors, false, 'Grantor');
            $row['is_restricted'] = $this->flag($pick('is_restricted'), false);
            $row['requires_project'] = $row['is_restricted'] === 1 ? $this->flag($pick('requires_project'), false) : 0;
            $row['valid_from'] = $this->date($pick('valid_from'), 'valid_from', $errors, false, 'Valid from');
            $row['valid_to'] = $this->date($pick('valid_to'), 'valid_to', $errors, false, 'Valid to');
            if ($row['valid_from'] !== null && $row['valid_to'] !== null && $row['valid_to'] < $row['valid_from']) {
                $errors['valid_to'] = 'Valid to must be on or after valid from.';
            }
            $row['remarks'] = $this->text($pick('remarks'), 500, 'remarks', $errors, false, 'Remarks');
            $heads = array_key_exists('budget_head_ids', $input) ? $this->idList($input['budget_head_ids'], 'budget_head_ids', $errors)
                : ($current === null ? [] : $this->model->fundBudgetHeads([(int) $current['id']])[(int) $current['id']]);
            foreach ($heads as $headId) {
                if ($this->model->listRow('budget_head', $branch, $headId) === null) {
                    $errors['budget_head_ids'] = 'Budget head ' . $headId . ' does not exist.';
                }
            }
            if ($heads !== [] && $row['is_restricted'] === 0) {
                $errors['budget_head_ids'] = 'Only a restricted fund lists allowed budget heads.';
            }
            $links['budget_head_ids'] = $heads;
        }
        if ($kind === 'budget_head') {
            $row['head_type'] = $this->choice($pick('head_type'), self::HEAD_TYPES, 'head_type', $errors, 'revenue');
            $row['sort_order'] = $this->intIn($pick('sort_order') ?? 0, 0, 9999, 'sort_order', $errors, false, 'Sort order');
            $parentId = $this->positiveInt($pick('parent_id'));
            if ($parentId !== null) {
                if ($this->model->listRow('budget_head', $branch, $parentId) === null) {
                    $errors['parent_id'] = 'Parent budget head not found.';
                } elseif ($current !== null && in_array((int) $current['id'], $this->model->budgetHeadAncestors($branch, $parentId), true)) {
                    $errors['parent_id'] = 'A budget head cannot sit under itself or one of its own sub-heads.';
                }
            }
            if (!isset($errors['parent_id']) && $parentId !== null && $parentId !== (int) ($current['parent_id'] ?? 0) && $this->model->budgetAllocationCount('budget_head_id', $parentId) > 0) {
                $errors['parent_id'] = 'The parent head already has budget allocations (M6); budgets stay on lowest-level heads, so it cannot get sub-heads.';
            }
            if (!isset($errors['parent_id']) && $current !== null && $parentId !== ($current['parent_id'] === null ? null : (int) $current['parent_id'])
                && $this->model->budgetAllocationCount('budget_head_id', (int) $current['id']) > 0) {
                $errors['parent_id'] = 'This head has budget allocations (M6); it cannot move in the tree.';
            }
            $row['parent_id'] = $parentId;
            $ledgers = array_key_exists('ledger_ids', $input) ? $this->idList($input['ledger_ids'], 'ledger_ids', $errors)
                : ($current === null ? [] : $this->model->budgetHeadLedgers([(int) $current['id']])[(int) $current['id']]);
            $known = $this->model->ledgers($ledgers);
            foreach ($ledgers as $ledgerId) {
                if (!isset($known[$ledgerId])) {
                    $errors['ledger_ids'] = 'Ledger ' . $ledgerId . ' does not exist.';
                }
            }
            $links['ledger_ids'] = $ledgers;
        }
        if ($kind === 'project') {
            $row['project_type'] = $this->choice($pick('project_type'), self::PROJECT_TYPES, 'project_type', $errors, 'research');
            // M13 keeps research / grant / consultancy projects once it is live in the branch (M13-Q2).
            require_once __DIR__ . '/UniversityResearchControl.php';
            if ((in_array($row['project_type'], ['research', 'grant', 'consultancy'], true) || in_array($current['project_type'] ?? null, ['research', 'grant', 'consultancy'], true))
                && (new UniversityResearchControl())->isLive($branch)) {
                throw UniversityException::conflict('Research, grant and consultancy projects are kept in the research module (M13) now; change them there.', 'MANAGED_BY_M13');
            }
            $fundId = $this->positiveInt($pick('fund_id'));
            $fund = $fundId === null ? null : $this->model->listRow('fund', $branch, $fundId);
            if ($fund === null || ($fund['status'] !== 'active' && $fundId !== (int) ($current['fund_id'] ?? 0))) {
                $errors['fund_id'] = 'Choose an active fund.';
            } elseif ($used && $fundId !== (int) $current['fund_id']) {
                $errors['fund_id'] = 'This project is already used on lines, defaults or rules; its fund cannot change.';
            }
            $row['fund_id'] = $fundId;
            $pi = $pick('pi_staff_id');
            $row['pi_staff_id'] = $pi === null || $pi === '' ? null : $this->positiveInt($pi);
            if ($pi !== null && $pi !== '' && ($row['pi_staff_id'] === null || !$this->model->staffExists($row['pi_staff_id']))) {
                $errors['pi_staff_id'] = 'Choose a staff member as principal investigator.';
            }
            $row['sponsor'] = $this->text($pick('sponsor'), 150, 'sponsor', $errors, false, 'Sponsor');
            $row['sanction_no'] = $this->text($pick('sanction_no'), 60, 'sanction_no', $errors, false, 'Sanction number');
            $row['sanction_date'] = $this->date($pick('sanction_date'), 'sanction_date', $errors, false, 'Sanction date');
            $amount = $pick('sanctioned_amount');
            $paise = $amount === null || $amount === '' ? 0 : self::paise($amount);
            if ($paise === null) {
                $errors['sanctioned_amount'] = 'Sanctioned amount must be 0 or more, with up to 2 decimals.';
            }
            $row['sanctioned_amount'] = self::rupees((int) $paise);
            $row['start_date'] = $this->date($pick('start_date'), 'start_date', $errors, false, 'Start date');
            $row['end_date'] = $this->date($pick('end_date'), 'end_date', $errors, false, 'End date');
            if ($row['start_date'] !== null && $row['end_date'] !== null && $row['end_date'] < $row['start_date']) {
                $errors['end_date'] = 'End date must be on or after the start date.';
            }
            $row['remarks'] = $this->text($pick('remarks'), 500, 'remarks', $errors, false, 'Remarks');
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return [$row, $links];
    }

    private function saveLinks(string $kind, int $id, array $links): void
    {
        if ($kind === 'fund') {
            $this->model->setFundBudgetHeads($id, $links['budget_head_ids']);
        } elseif ($kind === 'budget_head') {
            $this->model->setBudgetHeadLedgers($id, $links['ledger_ids']);
        }
    }

    /** @return list<int> */
    private function idList($value, string $field, array &$errors): array
    {
        if ($value === null || $value === '') {
            return [];
        }
        if (!is_array($value) || count($value) > 500) {
            $errors[$field] = 'Send a list of ids (up to 500).';

            return [];
        }
        $ids = [];
        foreach ($value as $item) {
            $id = $this->positiveInt($item);
            if ($id === null) {
                $errors[$field] = 'Every id must be a positive whole number.';

                return [];
            }
            $ids[$id] = $id;
        }

        return array_values($ids);
    }

    private function presentList(string $kind, array $rows): array
    {
        $ids = array_map(static fn ($r) => (int) $r['id'], $rows);
        $heads = $kind === 'fund' ? $this->model->fundBudgetHeads($ids) : [];
        $ledgers = $kind === 'budget_head' ? $this->model->budgetHeadLedgers($ids) : [];

        return array_map(static function (array $r) use ($kind, $heads, $ledgers): array {
            $id = (int) $r['id'];
            $out = ['id' => $id, 'code' => $r['code'], 'status' => $r['status'], 'created_at' => $r['created_at'], 'updated_at' => $r['updated_at']];
            switch ($kind) {
                case 'cost_centre':
                    return $out + ['name' => $r['name'], 'org_unit_id' => (int) $r['org_unit_id'], 'org_unit_name' => $r['org_unit_name']];
                case 'fund':
                    return $out + ['name' => $r['name'], 'fund_type' => $r['fund_type'], 'grantor' => $r['grantor'], 'is_restricted' => (bool) (int) $r['is_restricted'],
                        'requires_project' => (bool) (int) $r['requires_project'], 'valid_from' => $r['valid_from'], 'valid_to' => $r['valid_to'], 'remarks' => $r['remarks'],
                        'budget_head_ids' => $heads[$id] ?? []];
                case 'budget_head':
                    return $out + ['name' => $r['name'], 'parent_id' => $r['parent_id'] === null ? null : (int) $r['parent_id'], 'head_type' => $r['head_type'],
                        'sort_order' => (int) $r['sort_order'], 'ledger_ids' => $ledgers[$id] ?? []];
                default:
                    return $out + ['title' => $r['title'], 'project_type' => $r['project_type'], 'fund_id' => (int) $r['fund_id'], 'fund_code' => $r['fund_code'], 'fund_name' => $r['fund_name'],
                        'org_unit_id' => (int) $r['org_unit_id'], 'org_unit_name' => $r['org_unit_name'], 'pi_staff_id' => $r['pi_staff_id'] === null ? null : (int) $r['pi_staff_id'],
                        'sponsor' => $r['sponsor'], 'sanction_no' => $r['sanction_no'], 'sanction_date' => $r['sanction_date'], 'sanctioned_amount' => $r['sanctioned_amount'],
                        'start_date' => $r['start_date'], 'end_date' => $r['end_date'], 'remarks' => $r['remarks']];
            }
        }, $rows);
    }

    // ------------------------------------------------------- ledger defaults

    public function ledgerDefaults(array $actor): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);

        return array_map(fn ($r) => $this->presentTagged($r, ['ledger_id' => (int) $r['ledger_id'], 'ledger_name' => $r['ledger_name'], 'ledger_code' => $r['ledger_code'],
            'updated_by' => (int) $r['updated_by'], 'updated_at' => $r['updated_at']]), $this->model->ledgerDefaults($actor['branch_id']));
    }

    /** PUT ledger-defaults/{ledgerId} {org_unit_id?, cost_centre_id?, fund_id?, budget_head_id?, project_id?} */
    public function saveLedgerDefault(array $actor, int $ledgerId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $ledger = $ledgerId > 0 ? ($this->model->ledgers([$ledgerId])[$ledgerId] ?? null) : null;
        if ($ledger === null) {
            throw UniversityException::notFound('Ledger not found.');
        }
        $tags = $this->ruleTags($actor, $input, $ledgerId);
        $old = $this->model->ledgerDefaults($actor['branch_id'], [$ledgerId])[0] ?? [];
        $this->model->transaction(fn () => $this->model->saveLedgerDefault($actor['branch_id'], $ledgerId, $tags + ['updated_by' => $actor['id']]));
        $this->log($actor, $old === [] ? 'CREATE' : 'UPDATE', $ledgerId, $old, $tags, 'Ledger default tags saved');

        return $this->presentTagged($this->model->ledgerDefaults($actor['branch_id'], [$ledgerId])[0], ['ledger_id' => $ledgerId, 'ledger_name' => $ledger['name'], 'ledger_code' => $ledger['code']]);
    }

    public function deleteLedgerDefault(array $actor, int $ledgerId): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $old = $this->model->ledgerDefaults($actor['branch_id'], [$ledgerId])[0] ?? null;
        if ($old === null) {
            throw UniversityException::notFound('This ledger has no default tags.');
        }
        $this->model->deleteLedgerDefault($actor['branch_id'], $ledgerId);
        $this->log($actor, 'DELETE', $ledgerId, $old, [], 'Ledger default tags removed');

        return ['ledger_id' => $ledgerId, 'deleted' => true];
    }

    /** Tags of a ledger default or posting rule (no date checks; at least one tag for a default). */
    private function ruleTags(array $actor, array $input, int $ledgerId, bool $requireOne = true): array
    {
        $raw = [];
        foreach (UniversityFinanceModel::TAG_COLUMNS as $column) {
            $raw[$column] = $input[$column] ?? null;
        }
        [$tags, $problems] = $this->resolveTags($actor['branch_id'], $raw, $ledgerId, null);
        $this->throwTagProblems($problems);
        unset($tags['campus_id']);
        if ($requireOne && !self::hasTags($tags)) {
            throw UniversityException::validation(['tags' => 'Choose at least one tag.']);
        }

        return $tags;
    }

    private function presentTagged(array $r, array $extra): array
    {
        $out = $extra;
        foreach (UniversityFinanceModel::TAG_COLUMNS as $column) {
            $out[$column] = isset($r[$column]) && $r[$column] !== null ? (int) $r[$column] : null;
        }

        return $out;
    }

    // ---------------------------------------------------------- posting rules

    /** Filters: source_module, event, status */
    public function rules(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $clean = [];
        foreach (['source_module', 'event'] as $key) {
            if (is_string($filters[$key] ?? null) && preg_match(self::NAME, $filters[$key])) {
                $clean[$key] = $filters[$key];
            }
        }
        if (in_array($filters['status'] ?? null, self::STATUSES, true)) {
            $clean['status'] = $filters['status'];
        }

        return array_map(fn ($r) => $this->presentRule($r), $this->model->rules($actor['branch_id'], $clean));
    }

    /** {source_module, event, line_role, ledger_id, effective_from, tags..., remarks?} */
    public function createRule(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $errors = [];
        $row = [];
        foreach (['source_module' => 'Source module', 'event' => 'Event', 'line_role' => 'Line role'] as $key => $label) {
            $value = is_string($input[$key] ?? null) ? trim($input[$key]) : '';
            if (!preg_match(self::NAME, $value)) {
                $errors[$key] = $label . ': lower-case letters, digits and _, starting with a letter (2-40).';
            }
            $row[$key] = $value;
        }
        $row['effective_from'] = $this->date($input['effective_from'] ?? null, 'effective_from', $errors, true, 'Effective from');
        $row['ledger_id'] = $this->activeLedger($input['ledger_id'] ?? null, $errors);
        $row['remarks'] = $this->text($input['remarks'] ?? null, 500, 'remarks', $errors, false, 'Remarks');
        if ($errors === [] && $this->model->ruleTaken($actor['branch_id'], $row['source_module'], $row['event'], $row['line_role'], $row['effective_from'])) {
            $errors['effective_from'] = 'A rule for this module, event and role already starts on this date; edit it instead.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $row += $this->ruleTags($actor, $input, $row['ledger_id'], false) + ['fk_branchID' => $actor['branch_id'], 'created_by' => $actor['id']];
        $id = $this->model->transaction(fn () => $this->model->insertRule($row));
        $this->log($actor, 'CREATE', $id, [], $row, 'Posting rule created');

        return $this->presentRule($this->model->rule($actor['branch_id'], $id));
    }

    /** {ledger_id?, tags..., status?, remarks?} The key (module, event, role, date) does not change; add a rule with a later date instead. */
    public function updateRule(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $current = $this->model->rule($actor['branch_id'], $id);
        if ($current === null) {
            throw UniversityException::notFound('Posting rule not found.');
        }
        $errors = [];
        $row = [
            'ledger_id' => array_key_exists('ledger_id', $input) ? $this->activeLedger($input['ledger_id'], $errors) : (int) $current['ledger_id'],
            'status' => $this->choice($input['status'] ?? $current['status'], self::STATUSES, 'status', $errors),
            'remarks' => $this->text(array_key_exists('remarks', $input) ? $input['remarks'] : $current['remarks'], 500, 'remarks', $errors, false, 'Remarks'),
        ];
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $tagInput = [];
        foreach (UniversityFinanceModel::TAG_COLUMNS as $column) {
            $tagInput[$column] = array_key_exists($column, $input) ? $input[$column] : $current[$column];
        }
        $row += $this->ruleTags($actor, $tagInput, $row['ledger_id'], false);
        $this->model->transaction(fn () => $this->model->updateRule($actor['branch_id'], $id, $row));
        $this->clearTagCache();
        $this->log($actor, 'UPDATE', $id, $current, $row, 'Posting rule updated');

        return $this->presentRule($this->model->rule($actor['branch_id'], $id));
    }

    private function activeLedger($value, array &$errors): ?int
    {
        $id = $this->positiveInt($value);
        $ledger = $id === null ? null : ($this->model->ledgers([$id])[$id] ?? null);
        if ($ledger === null || $ledger['status'] !== 'active') {
            $errors['ledger_id'] = 'Choose an active ledger.';

            return null;
        }

        return $id;
    }

    private function presentRule(array $r): array
    {
        return $this->presentTagged($r, ['id' => (int) $r['id'], 'source_module' => $r['source_module'], 'event' => $r['event'], 'line_role' => $r['line_role'],
            'ledger_id' => (int) $r['ledger_id'], 'ledger_name' => $r['ledger_name'], 'ledger_code' => $r['ledger_code'], 'effective_from' => $r['effective_from'],
            'status' => $r['status'], 'remarks' => $r['remarks'], 'updated_at' => $r['updated_at']]);
    }

    // --------------------------------------------------------------- postings

    /** Filters: source_module, document_id, event */
    public function postings(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $clean = [];
        foreach (['source_module', 'event'] as $key) {
            if (is_string($filters[$key] ?? null) && preg_match(self::NAME, $filters[$key])) {
                $clean[$key] = $filters[$key];
            }
        }
        if (($doc = $this->positiveInt($filters['document_id'] ?? null)) !== null) {
            $clean['document_id'] = $doc;
        }

        return array_map(static fn ($r) => ['id' => (int) $r['id'], 'source_module' => $r['source_module'], 'document_id' => (int) $r['document_id'], 'event' => $r['event'],
            'voucher_id' => $r['voucher_id'] === null ? null : (int) $r['voucher_id'], 'voucher_no' => $r['voucher_no'], 'voucher_type' => $r['voucher_type'],
            'transaction_date' => $r['transaction_date'], 'amount' => $r['amount'], 'reversal_of_id' => $r['reversal_of_id'] === null ? null : (int) $r['reversal_of_id'],
            'posted_by' => (int) $r['posted_by'], 'posted_at' => $r['posted_at']], $this->model->postings($actor['branch_id'], $clean));
    }

    // ---------------------------------------------------------------- tagging

    /** Filters: from_date, to_date (default: this month), ledger_id, voucher_id, tagged (yes|no), tag columns, page, per_page (<= 200). */
    public function entries(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $errors = [];
        $today = ($this->today)();
        $from = $this->date($filters['from_date'] ?? null, 'from_date', $errors, false, 'From date') ?? substr($today, 0, 8) . '01';
        $to = $this->date($filters['to_date'] ?? null, 'to_date', $errors, false, 'To date') ?? $today;
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $clean = ['from_date' => $from, 'to_date' => $to];
        foreach (array_merge(['ledger_id', 'voucher_id'], UniversityFinanceModel::TAG_COLUMNS) as $key) {
            if (($value = $this->positiveInt($filters[$key] ?? null)) !== null) {
                $clean[$key] = $value;
            }
        }
        if (in_array($filters['tagged'] ?? null, ['yes', 'no'], true)) {
            $clean['tagged'] = $filters['tagged'];
        }
        $perPage = min(200, max(1, (int) ($filters['per_page'] ?? 100)));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $total = $this->model->countEntries($actor['branch_id'], $clean);
        $closed = $this->model->closedPeriodsBetween($actor['branch_id'], $from, $to);

        return [
            'from_date' => $from, 'to_date' => $to,
            'pagination' => ['page' => $page, 'per_page' => $perPage, 'total_rows' => $total, 'total_pages' => (int) ceil($total / $perPage)],
            'lines' => array_map(fn ($r) => $this->presentEntry($r, $closed), $this->model->entries($actor['branch_id'], $clean, $perPage, ($page - 1) * $perPage)),
        ];
    }

    /** {entry_ids: [...], clear?: bool, org_unit_id?, cost_centre_id?, fund_id?, budget_head_id?, project_id?, campus_id?} All or nothing. */
    public function tagEntries(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $ids = $this->idList($input['entry_ids'] ?? null, 'entry_ids', $errors);
        if ($ids === [] && !isset($errors['entry_ids'])) {
            $errors['entry_ids'] = 'Choose the lines to tag.';
        }
        if (count($ids) > self::MAX_TAG_LINES) {
            $errors['entry_ids'] = 'Tag up to ' . self::MAX_TAG_LINES . ' lines at a time.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $clear = $this->flag($input['clear'] ?? null, false) === 1;
        $rows = $this->model->entries($branch, ['ids' => $ids], 0);
        if (count($rows) !== count($ids)) {
            throw UniversityException::notFound('Some lines were not found: ' . implode(', ', array_diff($ids, array_map('intval', array_column($rows, 'entry_id')))) . '.');
        }
        $this->assertTaggable($branch, $rows);
        $now = ($this->now)();
        $saves = [];
        if (!$clear) {
            $problems = [];
            foreach ($rows as $r) {
                [$tags, $lineProblems] = $this->resolveTags($branch, $input, (int) $r['ledger_id'], $r['transaction_date']);
                foreach ($lineProblems as $p) {
                    $problems[] = ['code' => $p['code'], 'message' => 'Line ' . $r['entry_id'] . ' (' . $r['voucher_no'] . '): ' . $p['message']];
                }
                if ($tags !== null) {
                    $saves[] = $tags + ['entry_id' => (int) $r['entry_id'], 'voucher_id' => (int) $r['voucher_id'], 'fk_branchID' => $branch, 'source' => 'manual', 'tagged_by' => $actor['id'], 'tagged_at' => $now];
                }
            }
            $this->throwTagProblems(array_slice($problems, 0, 10));
            if ($saves !== [] && !self::hasTags(array_intersect_key($saves[0], array_flip(['campus_id', 'org_unit_id', 'cost_centre_id', 'fund_id', 'budget_head_id', 'project_id'])))) {
                throw UniversityException::validation(['tags' => 'Choose at least one tag, or send clear: true to remove the tags.']);
            }
        }
        $this->model->transaction(function () use ($branch, $ids, $clear, $saves) {
            if ($clear) {
                $this->model->deleteDimensions($branch, $ids);
            }
            foreach ($saves as $row) {
                $this->model->saveDimension($row);
            }
        });
        $old = array_map(fn ($r) => $this->presentTagged($r, ['entry_id' => (int) $r['entry_id']]), $rows);
        $this->log($actor, 'UPDATE', 0, ['lines' => $old], $clear ? ['cleared' => $ids] : ['lines' => $ids, 'tags' => array_intersect_key($saves[0], array_flip(['campus_id', 'org_unit_id', 'cost_centre_id', 'fund_id', 'budget_head_id', 'project_id']))],
            $clear ? 'Line tags removed' : 'Lines tagged');

        return ['tagged' => $clear ? 0 : count($saves), 'cleared' => $clear ? count($ids) : 0,
            'lines' => array_map(fn ($r) => $this->presentEntry($r, []), $this->model->entries($branch, ['ids' => $ids], 0))];
    }

    /** {from_date, to_date} Tags untagged lines (not university postings, not in closed months) with their ledger's defaults, up to 5000 per call. */
    public function applyDefaults(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $from = $this->date($input['from_date'] ?? null, 'from_date', $errors, true, 'From date');
        $to = $this->date($input['to_date'] ?? null, 'to_date', $errors, true, 'To date');
        if ($from !== null && $to !== null && $to < $from) {
            $errors['to_date'] = 'To date must be on or after from date.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $defaults = array_column($this->model->ledgerDefaults($branch), null, 'ledger_id');
        if ($defaults === []) {
            throw UniversityException::conflict('No ledger has default tags yet. Set them under ledger defaults first.', 'NO_DEFAULTS');
        }
        $closed = $this->model->closedPeriodsBetween($branch, $from, $to);
        $filters = ['from_date' => $from, 'to_date' => $to, 'tagged' => 'no', 'posted' => 'no', 'ledger_ids' => array_map('intval', array_keys($defaults))];
        $rows = $this->model->entries($branch, $filters, self::DEFAULTS_BATCH);
        $now = ($this->now)();
        $saves = [];
        $skipped = [];
        foreach ($rows as $r) {
            if ($this->inClosed($r['transaction_date'], $closed)) {
                $skipped[] = ['entry_id' => (int) $r['entry_id'], 'voucher_no' => $r['voucher_no'], 'reason' => 'The month is closed.'];
                continue;
            }
            [$tags, $problems] = $this->resolveTags($branch, $defaults[$r['ledger_id']], (int) $r['ledger_id'], $r['transaction_date']);
            if ($tags === null) {
                $skipped[] = ['entry_id' => (int) $r['entry_id'], 'voucher_no' => $r['voucher_no'], 'reason' => implode(' ', array_column($problems, 'message'))];
                continue;
            }
            $saves[] = $tags + ['entry_id' => (int) $r['entry_id'], 'voucher_id' => (int) $r['voucher_id'], 'fk_branchID' => $branch, 'source' => 'default', 'tagged_by' => $actor['id'], 'tagged_at' => $now];
        }
        $this->model->transaction(function () use ($saves) {
            foreach ($saves as $row) {
                $this->model->saveDimension($row);
            }
        });
        $remaining = count($rows) === self::DEFAULTS_BATCH ? max(0, $this->model->countEntries($branch, $filters) - count($skipped)) : 0;
        $this->log($actor, 'UPDATE', 0, [], ['from_date' => $from, 'to_date' => $to, 'tagged' => count($saves), 'skipped' => count($skipped)], 'Ledger default tags applied');

        return ['tagged' => count($saves), 'skipped_count' => count($skipped), 'skipped' => array_slice($skipped, 0, 50), 'remaining' => $remaining];
    }

    /** Lines of university postings keep the tags of their document; closed months are frozen. */
    private function assertTaggable(int $branchId, array $rows): void
    {
        $dates = array_column($rows, 'transaction_date');
        $closed = $this->model->closedPeriodsBetween($branchId, min($dates), max($dates));
        foreach ($rows as $r) {
            if ($r['posting_id'] !== null) {
                throw UniversityException::conflict('Line ' . $r['entry_id'] . ' (' . $r['voucher_no'] . ') is a university posting; its tags come from the document.', 'POSTED_LINE');
            }
            if ($this->inClosed($r['transaction_date'], $closed)) {
                throw UniversityException::conflict('Line ' . $r['entry_id'] . ' (' . $r['voucher_no'] . ') is in a closed month (' . $r['transaction_date'] . ').', 'PERIOD_CLOSED');
            }
        }
    }

    private function inClosed(string $date, array $closed): bool
    {
        foreach ($closed as $p) {
            if ($date >= $p['start_date'] && $date <= $p['end_date']) {
                return true;
            }
        }

        return false;
    }

    private function presentEntry(array $r, array $closed): array
    {
        $out = $this->presentTagged($r, ['entry_id' => (int) $r['entry_id'], 'voucher_id' => (int) $r['voucher_id'], 'voucher_no' => $r['voucher_no'], 'voucher_type' => $r['voucher_type'],
            'transaction_date' => $r['transaction_date'], 'reference_module' => $r['reference_module'], 'reference_id' => $r['reference_id'] === null ? null : (int) $r['reference_id'],
            'ledger_id' => (int) $r['ledger_id'], 'ledger_name' => $r['ledger_name'], 'ledger_code' => $r['ledger_code'], 'entry_type' => $r['entry_type'], 'amount' => $r['amount'],
            'line_narration' => $r['line_narration']]);

        return $out + ['campus_id' => $r['campus_id'] === null ? null : (int) $r['campus_id'], 'tag_source' => $r['tag_source'], 'tagged_at' => $r['tagged_at'],
            'is_posting' => $r['posting_id'] !== null, 'in_closed_month' => $this->inClosed($r['transaction_date'], $closed)];
    }

    // --------------------------------------------------------------- helpers

    private function positiveInt($value): ?int
    {
        if (is_int($value) && $value > 0) {
            return $value;
        }

        return is_string($value) && ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }

    private function intIn($value, int $min, int $max, string $field, array &$errors, bool $nullable = false, string $label = 'Value'): ?int
    {
        if (($value === null || $value === '') && $nullable) {
            return null;
        }
        $int = is_int($value) ? $value : (is_string($value) && preg_match('/^\d{1,9}$/', trim($value)) ? (int) trim($value) : null);
        if ($int === null || $int < $min || $int > $max) {
            $errors[$field] = $label . ' must be a whole number from ' . $min . ' to ' . $max . '.';

            return null;
        }

        return $int;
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

    private function choice($value, array $allowed, string $field, array &$errors, ?string $default = null): ?string
    {
        if (($value === null || $value === '') && $default !== null) {
            return $default;
        }
        if (!is_string($value) || !in_array($value, $allowed, true)) {
            $errors[$field] = 'Choose one of: ' . implode(', ', $allowed) . '.';

            return null;
        }

        return $value;
    }

    private function flag($value, bool $default): int
    {
        if ($value === null) {
            return $default ? 1 : 0;
        }

        return in_array($value, [true, 1, '1', 'true', 'yes'], true) ? 1 : 0;
    }

    private function code($value, int $max, string $field, array &$errors): ?string
    {
        $code = is_scalar($value) ? strtoupper(trim((string) $value)) : '';
        if (!preg_match('/^[A-Z0-9][A-Z0-9_\-\/.]{1,' . ($max - 1) . '}$/', $code)) {
            $errors[$field] = 'Code: 2-' . $max . ' characters (letters, digits, - _ / .), starting with a letter or digit.';

            return null;
        }

        return $code;
    }
}
