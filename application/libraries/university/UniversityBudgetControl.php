<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityBudgetSupport.php';
require_once __DIR__ . '/UniversityWorkflowService.php';

/**
 * Budget control and commitments (module M6, M6-Q5 / Q6). The one door for
 * procurement (M8), expenses (M9) and the budget office's manual commitments.
 *
 * A commitment is one source document line (source module + document + line
 * key, unique). Lifecycle: reserve (requisition approved) -> adjust / convert
 * (purchase order) -> release by the invoiced amount (call it in the same
 * transaction that posts the invoice through UniversityPostingAdapter, so the
 * amount moves from "committed" to "actual" at once) -> close / cancel
 * (releases the rest); undoRelease puts a release back when its invoice is
 * cancelled (M8b). Memo only (D13): nothing goes to the books here.
 *
 * Every movement is an insert into uni_bud_events with a unique event key, so
 * a repeated call changes nothing; allocation totals change in the same
 * transaction, on the allocation row locked with SELECT ... FOR UPDATE, so two
 * callers cannot both take the last of a budget.
 *
 * Over budget (per budget head, inherited): block -> BUDGET_EXCEEDED (409);
 * warn -> set aside with a warning; approval -> the commitment waits for the
 * M4 chain uni_budget_override and is set aside when approved.
 *
 * Access is the caller's job (M8 / M9 decide who may raise a document); the
 * API for manual commitments allows the finance office only.
 */
final class UniversityBudgetControl
{
    use UniversityBudgetSupport;

    public const OPEN = ['reserved', 'converted'];
    private const NAME = '/^[a-z][a-z0-9_]{1,39}$/';
    private const LINE_KEY = '/^[A-Za-z0-9][A-Za-z0-9_.-]{0,39}$/';

    private string $auditModule = 'UniversityBudget';
    private $model;
    private ?UniversityWorkflowService $workflow;
    private ?UniversityScopeService $scopes;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;

    public function __construct($model, ?UniversityWorkflowService $workflow = null, ?callable $audit = null, ?callable $today = null, ?callable $now = null, ?UniversityScopeService $scopes = null)
    {
        $this->model = $model;
        $this->workflow = $workflow;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->scopes = $scopes;
    }

    /** Listener for uni_budget_override: an approved over-budget commitment is set aside (same transaction as the approval). */
    public static function overrideListener($model, ?callable $now = null): callable
    {
        return static function (int $branchId, int $commitmentId, string $status, int $instanceId) use ($model, $now): void {
            $control = new self($model, null, null, null, $now);
            $control->decideOverride($branchId, $commitmentId, $status, $instanceId);
        };
    }

    // ------------------------------------------------------------ movements

    /**
     * Applies one event to an allocation the caller has LOCKED. $budgetPaise is the size of the budget
     * change (>= 0; the event type says which way), $committedPaise is signed. false = key used before.
     */
    public function move(array $actorRow, int $branchId, array $allocation, string $type, int $budgetPaise, int $committedPaise, string $key, array $refs = [], ?string $remarks = null): bool
    {
        $column = UniversityBudgetModel::EVENT_COLUMNS[$type];
        if ($column === null && $budgetPaise !== 0) {
            throw new LogicException('Event ' . $type . ' cannot change the budget.');
        }
        $signedBudget = in_array($column, UniversityBudgetModel::DECREASING, true) ? -$budgetPaise : $budgetPaise;
        $inserted = $this->model->insertEvent([
            'fk_branchID' => $branchId, 'allocation_id' => (int) $allocation['id'], 'event_type' => $type, 'budget_delta' => self::rupees($signedBudget),
            'committed_delta' => self::rupees($committedPaise), 'event_key' => $key, 'commitment_id' => $refs['commitment_id'] ?? null, 'change_id' => $refs['change_id'] ?? null,
            'proposal_id' => $refs['proposal_id'] ?? null, 'workflow_instance_id' => $refs['workflow_instance_id'] ?? null,
            'actor_id' => $actorRow['actor_id'], 'actor_type' => $actorRow['actor_type'] === 'admin' ? 'admin' : 'staff',
            'remarks' => $remarks === null ? null : mb_substr($remarks, 0, 255), 'created_at' => ($this->now)(),
        ]);
        if ($inserted) {
            $this->model->addMovement((int) $allocation['id'], $column, $budgetPaise, $committedPaise);
        }

        return $inserted;
    }

    /** The allocation of a key, locked; created with zero totals when $createBy is given. */
    public function lockedAllocation(int $branchId, int $yearId, int $unitId, int $headId, int $fundId, ?int $createBy): ?array
    {
        $id = $this->model->allocationIdByKey($branchId, $yearId, $unitId, $headId, $fundId, $createBy);

        return $id === null ? null : ($this->model->lockAllocations($branchId, [$id])[$id] ?? null);
    }

    // --------------------------------------------------------- availability

    /** {date | year_id, org_unit_id, budget_head_id, fund_id} Budget, committed, actual and available, with the control rule. */
    public function availability(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $year = $this->yearFrom($branch, $input, $errors);
        [$unit, $head, $fund] = $this->budgetKey($branch, $input, $errors, '', true);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->assertUnits($actor, [$unit], 'You can only see the budget of units in your scope.');
        $id = $this->model->allocationIdByKey($branch, (int) $year['id'], $unit, $head, $fund, null);
        $allocation = $id === null ? null : $this->model->allocation($branch, $id);
        $control = $this->controlFor($branch, $head);
        if ($allocation === null) {
            $actual = self::dbPaise($this->model->actualFor($year['start_date'], $year['end_date'], $unit, $head, $fund));

            return ['allocation_id' => null, 'year_id' => (int) $year['id'], 'year_code' => $year['code'], 'org_unit_id' => $unit, 'budget_head_id' => $head, 'fund_id' => $fund,
                'status' => null, 'note' => 'No budget for this unit, head and fund: it counts as a budget of 0.'] + self::money(self::figures([], $actual)) + $control;
        }

        return $this->presentAllocation($allocation, $this->actualOf($allocation)) + $control;
    }

    // ----------------------------------------------------------- lifecycle

    /**
     * Sets money aside for a source line.
     * {source_module, document_id, line_key, document_ref?, date, org_unit_id, budget_head_id, fund_id, amount, remarks?}
     * @return array{commitment: array, already: bool, warnings: list<string>, availability: array}
     */
    public function reserve(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        [$module, $documentId, $lineKey] = $this->source($input, $errors);
        $ref = $this->text($input['document_ref'] ?? null, 100, 'document_ref', $errors, false, 'Document reference');
        $remarks = $this->text($input['remarks'] ?? null, 500, 'remarks', $errors, false, 'Remarks');
        $date = $this->date($input['date'] ?? null, 'date', $errors, true, 'Date');
        $amount = $this->amountIn($input['amount'] ?? null, 'amount', $errors);
        [$unit, $head, $fund] = $this->budgetKey($branch, $input, $errors);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $year = $this->model->yearCovering($branch, $date);
        if ($year === null) {
            throw UniversityException::conflict('No financial year covers ' . $date . '. The finance office creates it first.', 'NO_FIN_YEAR');
        }
        $fundRow = $this->model->listRow('fund', $branch, $fund);
        if (($fundRow['valid_from'] !== null && $date < $fundRow['valid_from']) || ($fundRow['valid_to'] !== null && $date > $fundRow['valid_to'])) {
            throw UniversityException::conflict('Fund ' . $fundRow['code'] . ' can only be used from ' . ($fundRow['valid_from'] ?? '…') . ' to ' . ($fundRow['valid_to'] ?? '…') . '.', 'FUND_RESTRICTED');
        }

        $result = $this->model->transaction(function () use ($actor, $branch, $module, $documentId, $lineKey, $ref, $remarks, $date, $amount, $unit, $head, $fund, $year) {
            $existing = $this->model->commitmentBySource($branch, $module, $documentId, $lineKey, true);
            if ($existing !== null) {
                return ['id' => (int) $existing['id'], 'already' => true, 'warnings' => []];
            }
            $allocation = $this->lockedAllocation($branch, (int) $year['id'], $unit, $head, $fund, (int) $actor['id']);
            if ($allocation['status'] === 'frozen') {
                throw UniversityException::conflict('The ' . $year['code'] . ' budget of this unit, head and fund was carried forward and is closed. Date the document in the new year.', 'BUDGET_FROZEN');
            }
            $f = self::figures($allocation, $this->actualOf($allocation));
            $control = $this->controlFor($branch, $head);
            $warnings = [];
            $status = 'reserved';
            if ($amount > $f['available']) {
                $short = 'Available ' . self::rupees($f['available']) . ', asked ' . self::rupees($amount) . ', short by ' . self::rupees($amount - $f['available']) . '.';
                if ($control['control_mode'] === 'block') {
                    throw new UniversityException(409, 'Not enough budget. ' . $short, 'BUDGET_EXCEEDED', [['field' => 'amount', 'message' => $short, 'code' => 'BUDGET_EXCEEDED',
                        'available' => self::rupees($f['available']), 'shortfall' => self::rupees($amount - $f['available'])]]);
                }
                $warnings[] = 'Over budget. ' . $short;
                $status = $control['control_mode'] === 'approval' ? 'pending_approval' : 'reserved';
            } elseif ($f['current'] > 0 && ($f['committed'] + $f['actual'] + $amount) * 100 >= $control['warn_percent'] * $f['current']) {
                $warnings[] = 'Use reaches ' . sprintf('%.2f', ($f['committed'] + $f['actual'] + $amount) * 100 / $f['current']) . ' % of the budget (warning level ' . $control['warn_percent'] . ' %).';
            }
            $claimed = $this->model->insertCommitment([
                'fk_branchID' => $branch, 'source_module' => $module, 'document_id' => $documentId, 'line_key' => $lineKey, 'document_ref' => $ref,
                'allocation_id' => (int) $allocation['id'], 'amount' => self::rupees($amount), 'status' => $status, 'warning' => $warnings === [] ? null : mb_substr(implode(' ', $warnings), 0, 255),
                'commitment_date' => $date, 'remarks' => $remarks, 'created_by' => (int) $actor['id'],
            ]);
            $row = $this->model->commitmentBySource($branch, $module, $documentId, $lineKey, true);
            if (!$claimed) {
                return ['id' => (int) $row['id'], 'already' => true, 'warnings' => []];
            }
            $id = (int) $row['id'];
            if ($status === 'pending_approval') {
                if ($this->workflow === null) {
                    throw new RuntimeException('Approval engine not configured.');
                }
                $this->workflow->submit($actor, ['document_type' => 'uni_budget_override', 'document_id' => $id, 'org_unit_id' => $unit, 'amount' => self::rupees($amount),
                    'document_ref' => mb_substr('Over budget ' . ($ref ?? ($module . ' ' . $documentId . '/' . $lineKey)), 0, 60)], true);
                $warnings[] = 'Sent for over-budget approval; nothing is set aside until it is approved.';
            } else {
                $this->move(self::actorRow($actor), $branch, $allocation, 'reserve', 0, $amount, 'c:' . $id . ':reserve', ['commitment_id' => $id]);
            }

            return ['id' => $id, 'already' => false, 'warnings' => $warnings];
        });
        if (!$result['already']) {
            $this->log($actor, 'CREATE', $result['id'], [], ['source' => "$module $documentId/$lineKey", 'amount' => self::rupees($amount), 'warnings' => $result['warnings']], 'Budget commitment');
        }

        return $this->result($branch, $result['id'], $result['already'], $result['warnings']);
    }

    /**
     * Changes the amount set aside, e.g. to the purchase order value. {source_module, document_id, line_key, amount (new total), step_key, convert?}
     * An increase is checked against the budget again (approval mode: raise the extra as a new line, OVERRIDE_NEEDED).
     */
    public function adjust(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        [$module, $documentId, $lineKey] = $this->source($input, $errors);
        $stepKey = $this->stepKey($input, $errors);
        $amount = $this->amountIn($input['amount'] ?? null, 'amount', $errors, false, 'New amount');
        $convert = in_array($input['convert'] ?? false, [true, 1, '1', 'true'], true);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $result = $this->model->transaction(function () use ($actor, $branch, $module, $documentId, $lineKey, $stepKey, $amount, $convert) {
            $c = $this->lockSource($branch, $module, $documentId, $lineKey);
            $key = 'c:' . $c['id'] . ':adjust:' . $stepKey;
            if ($this->model->eventByKey($branch, $key) !== null) {
                return ['id' => (int) $c['id'], 'already' => true, 'warnings' => []];
            }
            if (!in_array($c['status'], self::OPEN, true)) {
                throw UniversityException::conflict('This commitment is ' . str_replace('_', ' ', $c['status']) . '.', 'INVALID_STATUS');
            }
            $released = self::dbPaise($c['released']);
            if ($amount < $released) {
                throw UniversityException::validation(['amount' => 'The new amount cannot be below what invoices already released (' . self::rupees($released) . ').']);
            }
            $delta = $amount - self::dbPaise($c['amount']);
            $warnings = [];
            if ($delta !== 0) {
                $allocation = $this->model->lockAllocations($branch, [(int) $c['allocation_id']])[(int) $c['allocation_id']];
                if ($delta > 0) {
                    $f = self::figures($allocation, $this->actualOf($allocation));
                    if ($delta > $f['available']) {
                        $short = 'Available ' . self::rupees($f['available']) . ', increase ' . self::rupees($delta) . ', short by ' . self::rupees($delta - $f['available']) . '.';
                        $mode = $this->controlFor($branch, (int) $allocation['budget_head_id'])['control_mode'];
                        if ($mode === 'block') {
                            throw new UniversityException(409, 'Not enough budget. ' . $short, 'BUDGET_EXCEEDED', [['field' => 'amount', 'message' => $short, 'code' => 'BUDGET_EXCEEDED']]);
                        }
                        if ($mode === 'approval') {
                            throw UniversityException::conflict('Not enough budget. ' . $short . ' Raise the extra amount as a new line so it can go for over-budget approval.', 'OVERRIDE_NEEDED');
                        }
                        $warnings[] = 'Over budget. ' . $short;
                    }
                }
                $this->move(self::actorRow($actor), $branch, $allocation, 'adjust', 0, $delta, $key, ['commitment_id' => (int) $c['id']], $convert ? 'Converted' : null);
            }
            $change = ['amount' => self::rupees($amount)];
            if ($convert) {
                $change['status'] = 'converted';
            }
            if ($warnings !== []) {
                $change['warning'] = mb_substr(implode(' ', $warnings), 0, 255);
            }
            $this->model->updateCommitment((int) $c['id'], $change);

            return ['id' => (int) $c['id'], 'already' => false, 'warnings' => $warnings, 'old' => $c['amount']];
        });
        if (!$result['already']) {
            $this->log($actor, 'UPDATE', $result['id'], ['amount' => $result['old']], ['amount' => self::rupees($amount), 'converted' => $convert], 'Budget commitment changed');
        }

        return $this->result($branch, $result['id'], $result['already'], $result['warnings']);
    }

    /**
     * Releases by the invoiced amount. {source_module, document_id, line_key, amount, step_key (e.g. the invoice id)}
     * Only what is still open is released; the rest is reported as "beyond_commitment" (it shows as actual spend).
     */
    public function release(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        [$module, $documentId, $lineKey] = $this->source($input, $errors);
        $stepKey = $this->stepKey($input, $errors);
        $amount = $this->amountIn($input['amount'] ?? null, 'amount', $errors, false, 'Invoiced amount');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $result = $this->model->transaction(function () use ($actor, $branch, $module, $documentId, $lineKey, $stepKey, $amount) {
            $c = $this->lockSource($branch, $module, $documentId, $lineKey);
            $key = 'c:' . $c['id'] . ':release:' . $stepKey;
            if ($this->model->eventByKey($branch, $key) !== null) {
                return ['id' => (int) $c['id'], 'already' => true, 'released' => 0, 'beyond' => 0];
            }
            if (!in_array($c['status'], self::OPEN, true)) {
                throw UniversityException::conflict('This commitment is ' . str_replace('_', ' ', $c['status']) . '.', 'INVALID_STATUS');
            }
            $open = self::dbPaise($c['amount']) - self::dbPaise($c['released']);
            $release = min($amount, $open);
            if ($release > 0) {
                $allocation = $this->model->lockAllocations($branch, [(int) $c['allocation_id']])[(int) $c['allocation_id']];
                $this->move(self::actorRow($actor), $branch, $allocation, 'release', 0, -$release, $key, ['commitment_id' => (int) $c['id']], 'Invoice ' . $stepKey);
                $this->model->updateCommitment((int) $c['id'], ['released' => self::rupees(self::dbPaise($c['released']) + $release)]);
            }

            return ['id' => (int) $c['id'], 'already' => false, 'released' => $release, 'beyond' => $amount - $release];
        });
        if (!$result['already']) {
            $this->log($actor, 'UPDATE', $result['id'], [], ['released' => self::rupees($result['released']), 'invoice' => $stepKey], 'Budget commitment released');
        }

        return $this->result($branch, $result['id'], $result['already'], $result['beyond'] > 0 ? ['Invoiced ' . self::rupees($result['beyond']) . ' beyond the commitment; it counts as actual spend only.'] : [])
            + ['released_now' => self::rupees($result['released']), 'beyond_commitment' => self::rupees($result['beyond'])];
    }

    /**
     * Undoes an earlier release (an invoice was cancelled), so the amount is committed again (M8b-Q6).
     * {source_module, document_id, line_key, step_key (the one given to release)}. Once per step; a commitment
     * that was closed or cancelled since is left alone (its budget is already free).
     */
    public function undoRelease(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        [$module, $documentId, $lineKey] = $this->source($input, $errors);
        $stepKey = $this->stepKey($input, $errors);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $result = $this->model->transaction(function () use ($actor, $branch, $module, $documentId, $lineKey, $stepKey) {
            $c = $this->lockSource($branch, $module, $documentId, $lineKey);
            $key = 'c:' . $c['id'] . ':release_undo:' . $stepKey;
            $release = $this->model->eventByKey($branch, 'c:' . $c['id'] . ':release:' . $stepKey);
            if ($release === null || $this->model->eventByKey($branch, $key) !== null) {
                return ['id' => (int) $c['id'], 'already' => true, 'restored' => 0];
            }
            if (!in_array($c['status'], self::OPEN, true)) {
                return ['id' => (int) $c['id'], 'already' => false, 'restored' => 0];
            }
            $amount = -self::dbPaise($release['committed_delta']);
            $allocation = $this->model->lockAllocations($branch, [(int) $c['allocation_id']])[(int) $c['allocation_id']];
            $this->move(self::actorRow($actor), $branch, $allocation, 'release_undo', 0, $amount, $key, ['commitment_id' => (int) $c['id']], 'Undo ' . $stepKey);
            $this->model->updateCommitment((int) $c['id'], ['released' => self::rupees(self::dbPaise($c['released']) - $amount)]);

            return ['id' => (int) $c['id'], 'already' => false, 'restored' => $amount];
        });
        if (!$result['already'] && $result['restored'] > 0) {
            $this->log($actor, 'UPDATE', $result['id'], [], ['restored' => self::rupees($result['restored']), 'step' => $stepKey], 'Budget commitment release undone');
        }

        return $this->result($branch, $result['id'], $result['already'], []) + ['restored_now' => self::rupees($result['restored'])];
    }

    /** Releases what is still open and closes the commitment. {source_module, document_id, line_key, cancel?} cancel: only when nothing was invoiced. */
    public function close(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        [$module, $documentId, $lineKey] = $this->source($input, $errors);
        $cancel = in_array($input['cancel'] ?? false, [true, 1, '1', 'true'], true);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $result = $this->model->transaction(function () use ($actor, $branch, $module, $documentId, $lineKey, $cancel) {
            $c = $this->lockSource($branch, $module, $documentId, $lineKey);
            if (in_array($c['status'], ['closed', 'cancelled'], true)) {
                return ['id' => (int) $c['id'], 'already' => true];
            }
            if (!in_array($c['status'], self::OPEN, true)) {
                throw UniversityException::conflict('This commitment is ' . str_replace('_', ' ', $c['status']) . '; withdraw or decide the approval request instead.', 'INVALID_STATUS');
            }
            $released = self::dbPaise($c['released']);
            if ($cancel && $released > 0) {
                throw UniversityException::conflict('Invoices were already released against this commitment; close it instead of cancelling.', 'PARTLY_INVOICED');
            }
            $open = self::dbPaise($c['amount']) - $released;
            if ($open > 0) {
                $allocation = $this->model->lockAllocations($branch, [(int) $c['allocation_id']])[(int) $c['allocation_id']];
                $this->move(self::actorRow($actor), $branch, $allocation, $cancel ? 'cancel' : 'close', 0, -$open, 'c:' . $c['id'] . ':close', ['commitment_id' => (int) $c['id']]);
            }
            $this->model->updateCommitment((int) $c['id'], ['status' => $cancel ? 'cancelled' : 'closed', 'released' => $c['amount']]);

            return ['id' => (int) $c['id'], 'already' => false, 'open' => $open];
        });
        if (!$result['already']) {
            $this->log($actor, 'UPDATE', $result['id'], [], ['status' => $cancel ? 'cancelled' : 'closed', 'released' => self::rupees($result['open'])], 'Budget commitment ' . ($cancel ? 'cancelled' : 'closed'));
        }

        return $this->result($branch, $result['id'], $result['already'], []);
    }

    /** Commitment of a source line, presented. */
    public function find(array $actor, string $module, int $documentId, string $lineKey): ?array
    {
        $this->assertReady($actor);
        $row = $this->model->commitmentBySource($actor['branch_id'], $module, $documentId, $lineKey);

        return $row === null ? null : $this->presentCommitment($this->model->commitment($actor['branch_id'], (int) $row['id']));
    }

    public function presentCommitment(array $c): array
    {
        $open = in_array($c['status'], self::OPEN, true) ? self::dbPaise($c['amount']) - self::dbPaise($c['released']) : 0;

        return ['id' => (int) $c['id'], 'source_module' => $c['source_module'], 'document_id' => (int) $c['document_id'], 'line_key' => $c['line_key'], 'document_ref' => $c['document_ref'],
            'allocation_id' => (int) $c['allocation_id'], 'year_code' => $c['year_code'], 'org_unit_id' => (int) $c['org_unit_id'], 'org_unit_name' => $c['org_unit_name'],
            'budget_head_id' => (int) $c['budget_head_id'], 'head_code' => $c['head_code'], 'fund_id' => (int) $c['fund_id'], 'fund_code' => $c['fund_code'],
            'amount' => $c['amount'], 'released' => $c['released'], 'open' => self::rupees($open), 'status' => $c['status'], 'warning' => $c['warning'],
            'override_workflow_instance_id' => $c['override_workflow_instance_id'] === null ? null : (int) $c['override_workflow_instance_id'], 'override_status' => $c['override_status'],
            'commitment_date' => $c['commitment_date'], 'remarks' => $c['remarks'], 'created_by' => (int) $c['created_by'], 'created_at' => $c['created_at']];
    }

    // -------------------------------------------------------------- private

    private function decideOverride(int $branchId, int $commitmentId, string $status, int $instanceId): void
    {
        $c = $this->model->lockCommitment($branchId, $commitmentId);
        if ($c === null) {
            return;
        }
        $change = ['override_workflow_instance_id' => $instanceId];
        if ($status === 'approved' && $c['status'] === 'pending_approval') {
            $allocation = $this->model->lockAllocations($branchId, [(int) $c['allocation_id']])[(int) $c['allocation_id']];
            if ($allocation['status'] === 'frozen') {
                throw UniversityException::conflict('This budget was carried forward and is closed; the request cannot be approved. Cancel it and raise it in the new year.', 'BUDGET_FROZEN');
            }
            $approver = $this->model->lastApprover($instanceId) ?? ['actor_id' => 0, 'actor_type' => 'admin'];
            $this->move($approver, $branchId, $allocation, 'reserve', 0, self::dbPaise($c['amount']), 'c:' . $commitmentId . ':reserve',
                ['commitment_id' => $commitmentId, 'workflow_instance_id' => $instanceId], 'Over budget, approved');
            $change += ['status' => 'reserved', 'warning' => mb_substr('Over budget; approved through uni_budget_override. ' . (string) $c['warning'], 0, 255)];
        } elseif (in_array($status, ['rejected', 'cancelled'], true) && $c['status'] === 'pending_approval') {
            $change['status'] = $status === 'rejected' ? 'rejected' : 'cancelled';
        }
        $this->model->updateCommitment($commitmentId, $change);
    }

    private function result(int $branchId, int $id, bool $already, array $warnings): array
    {
        $c = $this->model->commitment($branchId, $id);
        $allocation = $this->model->allocation($branchId, (int) $c['allocation_id']);

        return ['commitment' => $this->presentCommitment($c), 'already' => $already, 'warnings' => $warnings,
            'availability' => $this->presentAllocation($allocation, $this->actualOf($allocation))];
    }

    /** @return array{0:?string, 1:?int, 2:?string} */
    private function source(array $input, array &$errors): array
    {
        $module = is_string($input['source_module'] ?? null) ? trim($input['source_module']) : '';
        if (!preg_match(self::NAME, $module)) {
            $errors['source_module'] = 'Source module: lower-case letters, digits and _.';
        }
        $doc = $input['document_id'] ?? null;
        $documentId = (is_int($doc) && $doc > 0) || (is_string($doc) && ctype_digit($doc) && (int) $doc > 0) ? (int) $doc : null;
        if ($documentId === null) {
            $errors['document_id'] = 'Document id is required.';
        }
        $line = $input['line_key'] ?? '1';
        $lineKey = is_scalar($line) ? trim((string) $line) : '';
        if (!preg_match(self::LINE_KEY, $lineKey)) {
            $errors['line_key'] = 'Line key: up to 40 letters, digits, . _ or -.';
        }

        return [$module, $documentId, $lineKey];
    }

    private function stepKey(array $input, array &$errors): ?string
    {
        $key = is_scalar($input['step_key'] ?? null) ? trim((string) $input['step_key']) : '';
        if (!preg_match(self::LINE_KEY, $key)) {
            $errors['step_key'] = 'Step key (e.g. the order or invoice number): up to 40 letters, digits, . _ or -.';

            return null;
        }

        return $key;
    }

    private function lockSource(int $branchId, string $module, int $documentId, string $lineKey): array
    {
        $c = $this->model->commitmentBySource($branchId, $module, $documentId, $lineKey, true);
        if ($c === null) {
            throw UniversityException::notFound('No budget commitment for ' . $module . ' ' . $documentId . ' line ' . $lineKey . '.');
        }

        return $c;
    }

    private function yearFrom(int $branchId, array $input, array &$errors): ?array
    {
        $yearId = $input['year_id'] ?? null;
        if ($yearId !== null && $yearId !== '') {
            $year = ctype_digit((string) $yearId) ? $this->model->year($branchId, (int) $yearId) : null;
            if ($year === null) {
                $errors['year_id'] = 'Financial year not found.';
            }

            return $year;
        }
        $date = $this->date($input['date'] ?? null, 'date', $errors, false, 'Date') ?? ($this->today)();
        $year = $this->model->yearCovering($branchId, $date);
        if ($year === null && !isset($errors['date'])) {
            $errors['date'] = 'No financial year covers ' . $date . '.';
        }

        return $year;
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
