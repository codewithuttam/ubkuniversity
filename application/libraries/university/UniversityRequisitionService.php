<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityProcurementSupport.php';
require_once __DIR__ . '/UniversityScopeService.php';
require_once __DIR__ . '/UniversityWorkflowService.php';

/**
 * University procurement part 1 (module M8a; tenant migration 20261209_015;
 * design docs/university/E5_M8_Procurement_Design.html, M8-Q1..Q10):
 * procurement methods, number patterns and requisitions.
 *
 * A requisition is raised for one unit; each line is a catalogue item
 * (existing product), non-catalogue goods or a service, charged to a budget
 * head and fund. On final approval (M4 uni_proc_requisition) every line's
 * estimate is set aside in M6 in the same transaction; in block mode a
 * shortfall fails the approval, in approval mode the line waits for
 * uni_budget_override and cannot be ordered until it is approved.
 *
 * Access: requesters (staff whose scope covers the unit) raise, edit, send,
 * cancel drafts and close their units' requisitions; the purchase office
 * (administrator or purchase_officer) also manages methods and numbers and
 * sees every requisition; the finance office reads everything.
 */
class UniversityRequisitionService
{
    use UniversityProcurementSupport;

    public const LINE_KINDS = ['catalogue', 'goods', 'service'];
    public const ITEM_CLASSES = ['consumable', 'capital'];
    private const MAX_LINES = 200;

    private string $auditModule = 'UniversityProcurement';
    private $model;
    private ?UniversityScopeService $scopes;
    private ?UniversityWorkflowService $workflow;
    private UniversityBudgetControl $control;
    private ?string $fileRoot;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;

    public function __construct($model, ?UniversityScopeService $scopes, ?UniversityWorkflowService $workflow, ?callable $audit = null, ?callable $today = null, ?callable $now = null, ?string $fileRoot = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->workflow = $workflow;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->fileRoot = $fileRoot;
        $this->control = new UniversityBudgetControl($model, $workflow, $audit, $this->today, $this->now, $scopes);
    }

    /**
     * Listener for uni_proc_requisition. $workflow gives the approval engine (for over-budget requests made
     * while setting the budget aside), resolved when the listener runs.
     *
     * @return array<string, callable>
     */
    public static function workflowListeners($model, ?callable $workflow = null, ?callable $now = null): array
    {
        return [
            'uni_proc_requisition' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $workflow, $now): void {
                (new self($model, null, $workflow === null ? null : $workflow(), null, null, $now))->decideRequisition($branchId, $id, $status, $instanceId);
            },
        ];
    }

    // ---------------------------------------------------------------- options

    public function options(array $actor): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $children = $this->model->headChildCounts($branch);

        return [
            'is_purchase' => $this->isPurchase($actor), 'is_finance' => $this->isFinance($actor), 'my_unit_ids' => $this->scopeUnits($actor),
            'line_kinds' => self::LINE_KINDS, 'item_classes' => self::ITEM_CLASSES, 'gst_types' => ['intra', 'inter', 'none'], 'gst_rates' => ['0', '5', '12', '18', '28'],
            'approval_document_types' => ['uni_proc_requisition', 'uni_proc_order'],
            'budget_heads' => array_values(array_map(static fn ($h) => ['id' => (int) $h['id'], 'code' => $h['code'], 'name' => $h['name']],
                array_filter($this->model->listRows('budget_head', $branch, ['status' => 'active']), static fn ($h) => ($children[(int) $h['id']] ?? 0) === 0))),
            'funds' => array_map(static fn ($f) => ['id' => (int) $f['id'], 'code' => $f['code'], 'name' => $f['name']], $this->model->listRows('fund', $branch, ['status' => 'active'])),
            'methods' => array_map(fn ($m) => $this->presentMethod($m), $this->model->methods($branch, ['status' => 'active'])),
        ];
    }

    // ---------------------------------------------------------------- methods

    /** Lists methods; creates the sample GFR-style defaults the first time (M8-Q5). */
    public function methods(array $actor): array
    {
        $this->assertReady($actor);
        $this->ensureMethods($actor);

        return array_map(fn ($m) => $this->presentMethod($m), $this->model->methods($actor['branch_id']));
    }

    /** {code, name, min_amount, max_amount?, min_quotations, needs_reference, reference_label?, fund_id?, effective_from, sort_order?, status?, remarks?} */
    public function createMethod(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        $row = $this->methodFields($actor, $input, null);
        $row += ['fk_branchID' => $actor['branch_id'], 'created_by' => $actor['id']];
        $id = $this->model->transaction(fn () => $this->model->insertMethod($row));
        $this->log($actor, 'CREATE', $id, [], $row, 'Procurement method created');

        return $this->presentMethod($this->model->method($actor['branch_id'], $id));
    }

    /** A method used on an order keeps its code, band, rules and date: only name, sort order, status and remarks change. Use a new effective date for new limits. */
    public function updateMethod(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        $current = $this->model->method($actor['branch_id'], $id);
        if ($current === null) {
            throw UniversityException::notFound('Procurement method not found.');
        }
        $row = $this->methodFields($actor, $input, $current);
        if ($this->model->methodUsed($id)) {
            foreach (['code', 'min_amount', 'max_amount', 'min_quotations', 'needs_reference', 'fund_id', 'effective_from'] as $key) {
                if ((string) $row[$key] !== (string) $current[$key]) {
                    throw UniversityException::conflict('This method is used on purchase orders; add a new version with a later effective date to change its limits or rules.', 'METHOD_IN_USE');
                }
            }
        }
        $this->model->updateMethod($actor['branch_id'], $id, $row);
        $this->log($actor, 'UPDATE', $id, $current, $row, 'Procurement method updated');

        return $this->presentMethod($this->model->method($actor['branch_id'], $id));
    }

    private function ensureMethods(array $actor): void
    {
        $branch = $actor['branch_id'];
        if ($this->model->countMethods($branch) > 0) {
            return;
        }
        $defaults = [
            ['DIRECT', 'Direct purchase (without quotation)', '0.00', '25000.00', 0, 0, null, 10],
            ['COMMITTEE', 'Purchase committee (3 quotations)', '25000.00', '250000.00', 3, 0, null, 20],
            ['LIMITED_TENDER', 'Limited tender', '250000.00', '2500000.00', 0, 1, 'Tender no.', 30],
            ['OPEN_TENDER', 'Open tender', '250000.00', null, 0, 1, 'Tender no.', 40],
            ['GEM', 'GeM (Government e-Marketplace)', '0.00', null, 0, 1, 'GeM contract no.', 50],
        ];
        $this->model->transaction(function () use ($actor, $branch, $defaults) {
            if ($this->model->countMethods($branch) > 0) {
                return;
            }
            foreach ($defaults as [$code, $name, $min, $max, $quotes, $ref, $label, $sort]) {
                $this->model->insertMethod(['fk_branchID' => $branch, 'code' => $code, 'name' => $name, 'min_amount' => $min, 'max_amount' => $max, 'min_quotations' => $quotes,
                    'needs_reference' => $ref, 'reference_label' => $label, 'effective_from' => '2000-01-01', 'sort_order' => $sort,
                    'remarks' => 'Sample default in the style of GFR 2017; change to the university rules.', 'created_by' => $actor['id']]);
            }
        });
    }

    private function methodFields(array $actor, array $input, ?array $current): array
    {
        $pick = static fn (string $key) => array_key_exists($key, $input) ? $input[$key] : ($current[$key] ?? null);
        $errors = [];
        $code = is_scalar($pick('code')) ? strtoupper(trim((string) $pick('code'))) : '';
        if (!preg_match('/^[A-Z][A-Z0-9_]{1,29}$/', $code)) {
            $errors['code'] = 'Code: 2-30 capital letters, digits or _, starting with a letter.';
        }
        $row = ['code' => $code, 'name' => $this->text($pick('name'), 150, 'name', $errors, true, 'Name')];
        $min = $pick('min_amount');
        $minPaise = $min === null || $min === '' ? 0 : self::paise($min);
        $max = $pick('max_amount');
        $maxPaise = $max === null || $max === '' ? null : self::paise($max);
        if ($minPaise === null) {
            $errors['min_amount'] = 'From amount must be 0 or more, with up to 2 decimals.';
        }
        if ($max !== null && $max !== '' && ($maxPaise === null || ($minPaise !== null && $maxPaise <= $minPaise))) {
            $errors['max_amount'] = 'Up-to amount must be more than the from amount.';
        }
        $row['min_amount'] = self::rupees((int) $minPaise);
        $row['max_amount'] = $maxPaise === null ? null : self::rupees($maxPaise);
        $quotes = $pick('min_quotations') ?? 0;
        $quotes = is_int($quotes) || (is_string($quotes) && ctype_digit($quotes)) ? (int) $quotes : -1;
        if ($quotes < 0 || $quotes > 10) {
            $errors['min_quotations'] = 'Minimum quotations: 0 to 10.';
        }
        $row['min_quotations'] = $quotes;
        $row['needs_reference'] = in_array($pick('needs_reference'), [true, 1, '1', 'true'], true) ? 1 : 0;
        $row['reference_label'] = $this->text($pick('reference_label'), 60, 'reference_label', $errors, false, 'Reference label');
        $fund = $pick('fund_id');
        $row['fund_id'] = $fund === null || $fund === '' ? null : self::id($fund);
        if ($fund !== null && $fund !== '' && ($row['fund_id'] === null || $this->model->listRow('fund', $actor['branch_id'], $row['fund_id']) === null)) {
            $errors['fund_id'] = 'Fund not found.';
        }
        $row['effective_from'] = $this->date($pick('effective_from'), 'effective_from', $errors, true, 'Effective from');
        $sort = $pick('sort_order') ?? 100;
        $row['sort_order'] = is_int($sort) || (is_string($sort) && ctype_digit($sort)) ? min(9999, (int) $sort) : 100;
        $status = $pick('status') ?? 'active';
        if (!in_array($status, ['active', 'inactive'], true)) {
            $errors['status'] = 'Choose active or inactive.';
        }
        $row['status'] = $status;
        $row['remarks'] = $this->text($pick('remarks'), 500, 'remarks', $errors, false, 'Remarks');
        if (!isset($errors['code']) && $row['effective_from'] !== null && $this->model->methodTaken($actor['branch_id'], $code, $row['effective_from'], (int) ($current['id'] ?? 0))) {
            $errors['effective_from'] = 'This method already has a version from this date.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $row;
    }

    private function presentMethod(array $m): array
    {
        return ['id' => (int) $m['id'], 'code' => $m['code'], 'name' => $m['name'], 'min_amount' => $m['min_amount'], 'max_amount' => $m['max_amount'],
            'min_quotations' => (int) $m['min_quotations'], 'needs_reference' => (bool) (int) $m['needs_reference'], 'reference_label' => $m['reference_label'],
            'fund_id' => $m['fund_id'] === null ? null : (int) $m['fund_id'], 'fund_code' => $m['fund_code'], 'effective_from' => $m['effective_from'],
            'sort_order' => (int) $m['sort_order'], 'status' => $m['status'], 'remarks' => $m['remarks']];
    }

    // ---------------------------------------------------------- number series

    public function numberSeries(array $actor): array
    {
        $this->assertReady($actor);
        $out = [];
        foreach (self::$DEFAULT_PATTERNS as $key => $default) {
            $row = $this->model->numberSeries($actor['branch_id'], $key);
            $out[$key] = ['pattern' => $row['pattern'] ?? $default, 'saved' => $row !== null];
        }

        return $out;
    }

    /** {proc_requisition?|proc_order?|proc_receipt?|proc_invoice?|proc_payment?: {pattern}} Tokens {FY} {YYYY} {YY} {SEQ3}..{SEQ6}; numbering restarts each financial year. */
    public function saveNumberSeries(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        $errors = [];
        $save = [];
        foreach (array_keys(self::$DEFAULT_PATTERNS) as $key) {
            if (!isset($input[$key])) {
                continue;
            }
            $pattern = is_array($input[$key]) && is_string($input[$key]['pattern'] ?? null) ? trim($input[$key]['pattern']) : '';
            $rest = preg_replace('/\{(FY|YYYY|YY|SEQ[3-6])\}/', '', $pattern);
            if (!preg_match('/\{SEQ[3-6]\}/', $pattern) || mb_strlen($pattern) > 60 || !preg_match('/^[A-Za-z0-9\/\-_.]*$/', (string) $rest)) {
                $errors[$key . '.pattern'] = 'Pattern: letters, digits, / - _ . and the tokens {FY} {YYYY} {YY}, with one {SEQ3}..{SEQ6}; up to 60 characters.';
                continue;
            }
            $save[$key] = $pattern;
        }
        if ($errors !== [] || $save === []) {
            throw UniversityException::validation($errors ?: ['proc_requisition' => 'Send at least one of ' . implode(', ', array_keys(self::$DEFAULT_PATTERNS)) . '.']);
        }
        foreach ($save as $key => $pattern) {
            $this->model->saveNumberSeries($actor['branch_id'], $key, ['pattern' => $pattern, 'seq_scope' => 'year', 'updated_by' => $actor['id']]);
        }
        $this->log($actor, 'UPDATE', 0, [], $save, 'Procurement number patterns saved');

        return $this->numberSeries($actor);
    }

    // ----------------------------------------------------------- requisitions

    /** Filters: status, org_unit_id, year_id, q. Requesters see their units; purchase and finance offices see all. */
    public function requisitions(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $where = [];
        foreach (['status', 'q'] as $key) {
            if (is_string($filters[$key] ?? null) && trim($filters[$key]) !== '') {
                $where[$key] = mb_substr(trim($filters[$key]), 0, 60);
            }
        }
        if (($year = self::id($filters['year_id'] ?? null)) !== null) {
            $where['year_id'] = $year;
        }
        if (($unit = self::id($filters['org_unit_id'] ?? null)) !== null) {
            $where['org_unit_ids'] = [$unit];
        }
        if (!$this->isPurchase($actor) && !$this->isFinance($actor)) {
            $scope = $this->scopeUnits($actor);
            $where['org_unit_ids'] = isset($where['org_unit_ids']) ? array_values(array_intersect($where['org_unit_ids'], $scope)) : $scope;
            if ($where['org_unit_ids'] === []) {
                return [];
            }
        }

        return array_map(fn ($r) => $this->presentRequisition($r, null), $this->model->requisitions($actor['branch_id'], $where));
    }

    public function requisition(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $r = $this->requireRequisition($actor, $id);

        return $this->presentRequisition($r, $this->model->requisitionLines($actor['branch_id'], ['requisition_ids' => [$id]]), true);
    }

    /** {org_unit_id, req_date?, purpose, needed_by?, delivery_location?, lines: [{line_kind, product_id? | description, unit_name?, hsn_sac?, item_class?, specification?, quantity, estimated_rate, budget_head_id, fund_id}]} */
    public function createRequisition(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $unitId = self::id($input['org_unit_id'] ?? null);
        $unit = $unitId === null ? null : $this->model->orgUnit($branch, $unitId);
        if ($unit === null || $unit['status'] !== 'active') {
            throw UniversityException::validation(['org_unit_id' => 'Choose an active unit.']);
        }
        if (!$this->isPurchase($actor) && !in_array($unitId, $this->scopeUnits($actor), true)) {
            throw new UniversityException(403, 'You can only raise requisitions for units in your scope.', 'FORBIDDEN');
        }
        [$header, $lines] = $this->requisitionFields($branch, $unitId, $input, null);
        $year = $this->model->yearCovering($branch, $header['req_date']);
        if ($year === null) {
            throw UniversityException::conflict('No financial year covers ' . $header['req_date'] . '. The finance office creates it first.', 'NO_FIN_YEAR');
        }
        $id = $this->model->transaction(function () use ($actor, $branch, $unitId, $header, $lines, $year) {
            $id = $this->model->insertRequisition($header + ['fk_branchID' => $branch, 'org_unit_id' => $unitId, 'year_id' => (int) $year['id'],
                'req_no' => $this->nextNumber($branch, (int) $actor['id'], 'proc_requisition', $year), 'created_by' => $actor['id']]);
            $this->model->replaceRequisitionLines($id, $lines);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $header + ['lines' => count($lines)], 'Requisition created');

        return $this->requisition($actor, $id);
    }

    /** Same fields as create, while draft or returned. */
    public function updateRequisition(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $current = $this->requireRequisition($actor, $id, true);
        [$header, $lines] = $this->requisitionFields($branch, (int) $current['org_unit_id'], $input, $current);
        $year = $this->model->yearCovering($branch, $header['req_date']);
        if ($year === null || (int) $year['id'] !== (int) $current['year_id']) {
            throw UniversityException::validation(['req_date' => 'The date must stay in financial year ' . $current['year_code'] . '.']);
        }
        $this->model->transaction(function () use ($branch, $id, $header, $lines) {
            $r = $this->model->requisition($branch, $id, true);
            if (!in_array($r['status'], ['draft', 'returned'], true)) {
                throw UniversityException::conflict('Only a draft or returned requisition can be changed; this one is ' . $r['status'] . '.', 'INVALID_STATUS');
            }
            $this->model->updateRequisition($id, $header);
            if ($lines !== null) {
                $this->model->replaceRequisitionLines($id, $lines);
            }
        });
        $this->log($actor, 'UPDATE', $id, [], $header + ['lines' => $lines === null ? null : count($lines)], 'Requisition updated');

        return $this->requisition($actor, $id);
    }

    /** Sends a draft into uni_proc_requisition, or resubmits a returned one. */
    public function submitRequisition(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $current = $this->requireRequisition($actor, $id, true);
        if ($this->workflow === null) {
            throw new RuntimeException('Approval engine not configured.');
        }
        $this->model->transaction(function () use ($actor, $branch, $id) {
            $r = $this->model->requisition($branch, $id, true);
            if (!in_array($r['status'], ['draft', 'returned'], true)) {
                throw UniversityException::conflict('Only a draft or returned requisition can be sent; this one is ' . $r['status'] . '.', 'INVALID_STATUS');
            }
            $lines = $this->model->requisitionLines($branch, ['requisition_ids' => [$id]]);
            if ($lines === []) {
                throw UniversityException::validation(['lines' => 'Add at least one line.']);
            }
            // M13 project head check (block refuses with 409 PROJECT_HEAD_EXCEEDED; warn lets it through).
            require_once __DIR__ . '/UniversityResearchControl.php';
            (new UniversityResearchControl(null, $this->today))->check($branch, array_map(static fn ($l) => ['project_id' => (int) ($l['project_id'] ?? 0),
                'budget_head_id' => (int) $l['budget_head_id'], 'amount' => self::dbPaise($l['estimated_amount']), 'date' => $r['req_date'], 'field' => 'lines.' . ((int) $l['line_no'] - 1) . '.project_id'],
                $lines), ['proc_requisition' => $id]);
            $this->model->updateRequisition($id, ['submitted_by' => $actor['id'], 'submitted_at' => ($this->now)()]);
            if ($r['status'] === 'returned') {
                $this->workflow->resubmit($actor, (int) $r['workflow_instance_id'], ['amount' => $r['estimated_total']]);
            } else {
                $this->workflow->submit($actor, ['document_type' => 'uni_proc_requisition', 'document_id' => $id, 'org_unit_id' => (int) $r['org_unit_id'],
                    'amount' => $r['estimated_total'], 'document_ref' => $r['req_no']], true);
            }
        });
        $this->log($actor, 'UPDATE', $id, ['status' => $current['status']], ['status' => 'pending'], 'Requisition sent for approval');

        return $this->requisition($actor, $id);
    }

    public function cancelRequisition(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->requireRequisition($actor, $id, true);
        $this->model->transaction(function () use ($actor, $id) {
            $r = $this->model->requisition($actor['branch_id'], $id, true);
            if ($r['status'] !== 'draft') {
                throw UniversityException::conflict('Only a draft can be cancelled here; withdraw a requisition in approval from the approvals screen, or close an approved one.', 'INVALID_STATUS');
            }
            $this->model->updateRequisition($id, ['status' => 'cancelled', 'decided_at' => ($this->now)()]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'cancelled'], 'Requisition cancelled');

        return $this->requisition($actor, $id);
    }

    /** {reason} Closes every open line of an approved requisition: what will not be ordered is released from the budget. */
    public function closeRequisition(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $this->requireRequisition($actor, $id, true);
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $branch, $id, $reason) {
            $r = $this->model->requisition($branch, $id, true);
            if (!in_array($r['status'], ['approved', 'partly_ordered', 'ordered'], true)) {
                throw UniversityException::conflict('Only an approved requisition can be closed; this one is ' . $r['status'] . '.', 'INVALID_STATUS');
            }
            $ids = array_map(static fn ($l) => (int) $l['id'], array_filter($this->model->requisitionLines($branch, ['requisition_ids' => [$id]]), static fn ($l) => $l['status'] === 'open'));
            $this->closeLines($actor, $branch, $ids);
            $this->model->updateRequisition($id, ['status' => 'closed', 'closed_by' => $actor['id'], 'closed_at' => ($this->now)(), 'close_reason' => $reason]);
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'closed', 'reason' => $reason], 'Requisition closed');

        return $this->requisition($actor, $id);
    }

    /** {reason} Closes one line: nothing more of it will be ordered. */
    public function closeLine(array $actor, int $lineId, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $line = $this->model->requisitionLines($branch, ['ids' => [$lineId]])[0] ?? null;
        if ($line === null) {
            throw UniversityException::notFound('Requisition line not found.');
        }
        $this->requireRequisition($actor, (int) $line['requisition_id'], true);
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $branch, $line) {
            $this->model->requisition($branch, (int) $line['requisition_id'], true);
            if (!in_array($line['requisition_status'], ['approved', 'partly_ordered', 'ordered'], true)) {
                throw UniversityException::conflict('Lines can be closed only on an approved requisition.', 'INVALID_STATUS');
            }
            if ($line['status'] === 'closed') {
                return;
            }
            $this->closeLines($actor, $branch, [(int) $line['id']]);
            $this->refreshRequisitions($branch, [(int) $line['requisition_id']]);
        });
        $this->log($actor, 'UPDATE', (int) $line['requisition_id'], [], ['line_id' => $lineId, 'closed' => true, 'reason' => $reason], 'Requisition line closed');

        return $this->requisition($actor, (int) $line['requisition_id']);
    }

    /** Purchase office work list: approved, open lines with quantity still to order. Filters: org_unit_id. */
    public function openLines(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        $where = ['orderable' => true];
        if (($unit = self::id($filters['org_unit_id'] ?? null)) !== null) {
            $where['org_unit_ids'] = [$unit];
        }

        $lines = $this->model->requisitionLines($actor['branch_id'], $where);
        $tendered = $this->model->linesInLiveTenders(array_map(static fn ($l) => (int) $l['id'], $lines));

        return array_map(function ($l) use ($tendered) {
            $line = $this->presentLine($l, false);

            return $line + ['req_no' => $l['req_no'], 'org_unit_id' => (int) $l['org_unit_id'], 'org_unit_name' => $l['org_unit_name'], 'req_date' => $l['req_date'],
                'to_order' => self::qtyText(self::dbMilli($l['quantity']) - self::dbMilli($l['ordered_quantity'])),
                'orderable' => in_array($l['commitment_status'], UniversityBudgetControl::OPEN, true) && !isset($tendered[(int) $l['id']]),
                'tender_no' => $tendered[(int) $l['id']] ?? null];
        }, $lines);
    }

    // ------------------------------------------------------------ attachments

    /** Multipart file + kind (specification | other) while the requisition is not closed. */
    public function uploadAttachment(array $actor, int $id, array $input, ?array $file): array
    {
        $this->assertReady($actor);
        $r = $this->requireRequisition($actor, $id, true);
        if (in_array($r['status'], ['closed', 'cancelled', 'rejected'], true)) {
            throw UniversityException::conflict('This requisition is ' . $r['status'] . '.', 'INVALID_STATUS');
        }
        $kind = in_array($input['kind'] ?? 'specification', ['specification', 'other'], true) ? ($input['kind'] ?? 'specification') : null;
        if ($kind === null) {
            throw UniversityException::validation(['kind' => 'Choose specification or other.']);
        }
        $upload = $this->readUpload($file);
        $path = $this->writeFile($actor['branch_id'], 'req/' . $id, $upload['content']);
        $row = ['fk_branchID' => $actor['branch_id'], 'requisition_id' => $id, 'kind' => $kind, 'original_name' => $upload['name'], 'file_path' => $path, 'mime_type' => $upload['mime'],
            'size_bytes' => strlen($upload['content']), 'sha256' => hash('sha256', $upload['content']), 'uploaded_by' => $actor['id'], 'uploaded_at' => ($this->now)()];
        $fileId = $this->model->insertAttachment($row);
        $this->log($actor, 'CREATE', $id, [], ['attachment_id' => $fileId, 'kind' => $kind, 'name' => $upload['name']], 'Requisition file uploaded');

        return $this->presentAttachment($this->model->attachment($actor['branch_id'], $fileId));
    }

    /** @return array{content:string, name:string, mime:string} */
    public function downloadAttachment(array $actor, int $id, int $fileId): array
    {
        $this->assertReady($actor);
        $this->requireRequisition($actor, $id);
        $a = $this->model->attachment($actor['branch_id'], $fileId);
        if ($a === null || (int) $a['requisition_id'] !== $id) {
            throw UniversityException::notFound('File not found.');
        }

        return ['content' => $this->readFile($a['file_path'], $a['sha256']), 'name' => $a['original_name'], 'mime' => $a['mime_type']];
    }

    // ---------------------------------------------------------------- listener

    /** Listener body for uni_proc_requisition: on approval every line's estimate is set aside in M6 (same transaction). */
    public function decideRequisition(int $branchId, int $id, string $status, int $instanceId): void
    {
        $r = $this->model->requisition($branchId, $id, true);
        if ($r === null) {
            return;
        }
        $change = ['workflow_instance_id' => $instanceId, 'status' => $status];
        if (in_array($status, ['approved', 'rejected', 'cancelled'], true)) {
            $change['decided_at'] = ($this->now)();
        }
        if ($status === 'approved') {
            $actor = $this->approverActor($branchId, $instanceId);
            foreach ($this->model->requisitionLines($branchId, ['requisition_ids' => [$id]]) as $l) {
                $this->control->reserve($actor, ['source_module' => 'proc_requisition', 'document_id' => $id, 'line_key' => (string) $l['id'], 'document_ref' => $r['req_no'] . '/' . $l['line_no'],
                    'date' => $r['req_date'], 'org_unit_id' => (int) $r['org_unit_id'], 'budget_head_id' => (int) $l['budget_head_id'], 'fund_id' => (int) $l['fund_id'],
                    'amount' => $l['estimated_amount']]);
            }
        }
        $this->model->updateRequisition($id, $change);
    }

    // ----------------------------------------------------------------- private

    /** Closes open lines (none may sit on an order that is not yet approved) and brings their commitments down. */
    private function closeLines(array $actor, int $branchId, array $lineIds): void
    {
        if ($lineIds === []) {
            return;
        }
        $this->model->lockRequisitionLines($branchId, $lineIds);
        $busy = $this->model->linesOnUnapprovedOrders($lineIds);
        if ($busy !== []) {
            throw UniversityException::conflict('Line(s) are on purchase order ' . implode(', ', array_unique($busy)) . ', which is not approved yet. Finish or cancel that order first.', 'LINE_IN_ORDER');
        }
        $tendered = $this->model->linesInLiveTenders($lineIds);
        if ($tendered !== []) {
            throw UniversityException::conflict('Line(s) are in tender ' . implode(', ', array_unique($tendered)) . '. Cancel the tender or order from its award first.', 'LINE_IN_TENDER');
        }
        foreach ($lineIds as $lineId) {
            $this->model->updateRequisitionLine($lineId, ['status' => 'closed']);
        }
        $this->syncCommitments($actor, $branchId, $lineIds, 'close');
    }

    /** @return array{0: array, 1: ?list<array>} header, lines (null when not sent on update) */
    private function requisitionFields(int $branchId, int $unitId, array $input, ?array $current): array
    {
        $errors = [];
        $pick = static fn (string $key) => array_key_exists($key, $input) ? $input[$key] : ($current[$key] ?? null);
        $header = ['req_date' => $this->date($pick('req_date') ?? ($this->today)(), 'req_date', $errors, true, 'Date'),
            'purpose' => $this->text($pick('purpose'), 1000, 'purpose', $errors, true, 'Purpose'),
            'needed_by' => $this->date($pick('needed_by'), 'needed_by', $errors, false, 'Needed by'),
            'delivery_location' => $this->text($pick('delivery_location'), 255, 'delivery_location', $errors, false, 'Delivery location')];
        if ($header['req_date'] !== null && $header['needed_by'] !== null && $header['needed_by'] < $header['req_date']) {
            $errors['needed_by'] = 'Needed by must be on or after the requisition date.';
        }
        $lines = null;
        $total = null;
        if ($current === null || array_key_exists('lines', $input)) {
            $value = $input['lines'] ?? null;
            if (!is_array($value) || $value === [] || count($value) > self::MAX_LINES) {
                $errors['lines'] = 'Send 1 to ' . self::MAX_LINES . ' lines.';
                $value = [];
            }
            $lines = [];
            $total = 0;
            foreach (array_values($value) as $i => $line) {
                $row = is_array($line) ? $this->lineFields($branchId, $unitId, $line, "lines.$i.", $errors) : null;
                if (!is_array($line)) {
                    $errors["lines.$i"] = 'Each line is an object.';
                }
                if ($row !== null) {
                    $row['line_no'] = $i + 1;
                    $lines[] = $row;
                    $total += self::dbPaise($row['estimated_amount']);
                }
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($total !== null) {
            $header['estimated_total'] = self::rupees($total);
        }

        return [$header, $lines];
    }

    private function lineFields(int $branchId, int $unitId, array $line, string $f, array &$errors): ?array
    {
        $count = count($errors);
        $kind = in_array($line['line_kind'] ?? null, self::LINE_KINDS, true) ? $line['line_kind'] : null;
        if ($kind === null) {
            $errors[$f . 'line_kind'] = 'Choose catalogue, goods or service.';

            return null;
        }
        $row = ['line_kind' => $kind, 'product_id' => null];
        if ($kind === 'catalogue') {
            $product = ($pid = self::id($line['product_id'] ?? null)) === null ? null : $this->model->product($pid);
            if ($product === null) {
                $errors[$f . 'product_id'] = 'Choose an item from the catalogue.';

                return null;
            }
            $row['product_id'] = (int) $product['id'];
            $row += ['description' => mb_substr((string) $product['name'], 0, 500), 'unit_name' => $product['unit_name'] === null ? null : mb_substr((string) $product['unit_name'], 0, 40),
                'hsn_sac' => $product['hsn_code'] ? (string) $product['hsn_code'] : null];
            $defaultClass = $product['item_type'] === 'asset' ? 'capital' : 'consumable';
        } else {
            $row['description'] = $this->text($line['description'] ?? null, 500, $f . 'description', $errors, true, 'Description');
            $row['unit_name'] = $this->text($line['unit_name'] ?? null, 40, $f . 'unit_name', $errors, false, 'Unit') ?? ($kind === 'goods' ? 'Nos' : null);
            $hsn = $this->text($line['hsn_sac'] ?? null, 10, $f . 'hsn_sac', $errors, false, 'HSN / SAC');
            if ($hsn !== null && !preg_match('/^[0-9]{4,8}$/', $hsn)) {
                $errors[$f . 'hsn_sac'] = 'HSN / SAC: 4 to 8 digits.';
            }
            $row['hsn_sac'] = $hsn;
            $defaultClass = 'consumable';
        }
        $class = $line['item_class'] ?? $defaultClass;
        if (!in_array($class, self::ITEM_CLASSES, true) || ($kind === 'service' && $class === 'capital')) {
            $errors[$f . 'item_class'] = 'Choose consumable or capital (services are consumable).';
        }
        $row['item_class'] = $class;
        $row['specification'] = $this->text($line['specification'] ?? null, 2000, $f . 'specification', $errors, false, 'Specification');
        $qty = self::milli($line['quantity'] ?? ($kind === 'service' ? '1' : null));
        if ($qty === null) {
            $errors[$f . 'quantity'] = 'Quantity: more than 0, up to 999999.999, with up to 3 decimals.';
        }
        $rate = $this->amountIn($line['estimated_rate'] ?? null, $f . 'estimated_rate', $errors, false, 'Estimated rate');
        [, $head, $fund] = $this->budgetKey($branchId, ['org_unit_id' => $unitId] + $line, $errors, $f);
        // M13: a line may name a project / grant of its fund; a fund that requires a project needs one.
        $project = null;
        if (($line['project_id'] ?? null) !== null && $line['project_id'] !== '') {
            $p = ($pid = self::id($line['project_id'])) === null || !$this->model->hasLineProjects() ? null : $this->model->finProject($branchId, $pid);
            if ($p === null || $p['status'] !== 'active') {
                $errors[$f . 'project_id'] = 'Choose an active project / grant.';
            } elseif ($fund !== null && (int) $p['fund_id'] !== $fund) {
                $errors[$f . 'project_id'] = 'Project ' . $p['code'] . ' belongs to another fund.';
            } else {
                $project = $pid;
            }
        } elseif ($fund !== null && (int) ($this->model->listRow('fund', $branchId, $fund)['requires_project'] ?? 0) === 1 && $this->model->hasLineProjects()) {
            $errors[$f . 'project_id'] = 'This fund needs a project / grant on every line.';
        }
        if (count($errors) > $count) {
            return null;
        }
        $amount = self::mulDiv($rate, $qty, 1000);
        if ($amount <= 0) {
            $errors[$f . 'estimated_rate'] = 'The estimate of the line must be more than 0.';

            return null;
        }

        return $row + ['quantity' => self::qtyText($qty), 'estimated_rate' => self::rupees($rate), 'estimated_amount' => self::rupees($amount), 'budget_head_id' => $head, 'fund_id' => $fund]
            + ($project === null ? [] : ['_project_id' => $project]);
    }

    private function requireRequisition(array $actor, int $id, bool $write = false): array
    {
        $r = $id > 0 ? $this->model->requisition($actor['branch_id'], $id) : null;
        $allowed = $r !== null && ($this->isPurchase($actor) || in_array((int) $r['org_unit_id'], $this->scopeUnits($actor), true) || (!$write && $this->isFinance($actor)));
        if (!$allowed) {
            throw UniversityException::notFound('Requisition not found.');
        }

        return $r;
    }

    private function presentRequisition(array $r, ?array $lines, bool $detail = false): array
    {
        $out = ['id' => (int) $r['id'], 'req_no' => $r['req_no'], 'org_unit_id' => (int) $r['org_unit_id'], 'org_unit_code' => $r['org_unit_code'], 'org_unit_name' => $r['org_unit_name'],
            'year_id' => (int) $r['year_id'], 'year_code' => $r['year_code'], 'req_date' => $r['req_date'], 'purpose' => $r['purpose'], 'needed_by' => $r['needed_by'],
            'delivery_location' => $r['delivery_location'], 'status' => $r['status'], 'estimated_total' => $r['estimated_total'],
            'workflow_instance_id' => $r['workflow_instance_id'] === null ? null : (int) $r['workflow_instance_id'], 'approval_status' => $r['approval_status'],
            'created_by' => (int) $r['created_by'], 'submitted_at' => $r['submitted_at'], 'decided_at' => $r['decided_at'], 'closed_at' => $r['closed_at'], 'close_reason' => $r['close_reason']];
        if ($lines !== null) {
            $orders = $this->model->ordersOfLines(array_map(static fn ($l) => (int) $l['id'], $lines));
            $out['lines'] = array_map(fn ($l) => $this->presentLine($l, $detail) + ['orders' => $orders[(int) $l['id']] ?? [],
                'available' => $detail && $l['commitment_status'] === null ? $this->availableFor((int) $r['fk_branchID'], (int) $r['year_id'], (int) $r['org_unit_id'], (int) $l['budget_head_id'], (int) $l['fund_id']) : null], $lines);
            $out['attachments'] = array_map(fn ($a) => $this->presentAttachment($a), $this->model->attachments('requisition_id', (int) $r['id']));
        }

        return $out;
    }

    private function presentLine(array $l, bool $detail): array
    {
        return ['id' => (int) $l['id'], 'requisition_id' => (int) $l['requisition_id'], 'line_no' => (int) $l['line_no'], 'line_kind' => $l['line_kind'],
            'product_id' => $l['product_id'] === null ? null : (int) $l['product_id'], 'description' => $l['description'], 'unit_name' => $l['unit_name'], 'hsn_sac' => $l['hsn_sac'],
            'item_class' => $l['item_class'], 'specification' => $l['specification'], 'quantity' => $l['quantity'], 'estimated_rate' => $l['estimated_rate'],
            'estimated_amount' => $l['estimated_amount'], 'budget_head_id' => (int) $l['budget_head_id'], 'head_code' => $l['head_code'], 'fund_id' => (int) $l['fund_id'],
            'project_id' => isset($l['project_id']) && $l['project_id'] !== null ? (int) $l['project_id'] : null,
            'fund_code' => $l['fund_code'], 'ordered_quantity' => $l['ordered_quantity'], 'approved_quantity' => self::qtyText(self::dbMilli($l['approved_quantity'])),
            'approved_amount' => self::rupees(self::dbPaise($l['approved_amount'])), 'status' => $l['status'],
            'budget' => $l['commitment_id'] === null ? null : ['commitment_id' => (int) $l['commitment_id'], 'status' => $l['commitment_status'], 'amount' => $l['commitment_amount'],
                'warning' => $l['commitment_warning']]];
    }
}
