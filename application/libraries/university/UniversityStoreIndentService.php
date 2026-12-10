<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityInventorySupport.php';
require_once __DIR__ . '/UniversityStockMoveService.php';

/**
 * M10 indents, issues and returns (design
 * docs/university/E5_M10_Inventory_Stores_Design.html, M10-Q7): a unit asks
 * a store for items (M4 uni_inv_indent; an approver may only lower
 * quantities), the store keeper issues against the approved indent in parts
 * (an indent from a store on another store is filled by transfer), direct
 * issues without an indent (keeper, with a reason), returns into the same
 * store at the cost the items left at, and the unit's acknowledgement.
 *
 * Issue lines carry the unit and a budget head (the indent line's, else the
 * item's default) for the consumption report. No accounting posting
 * (M10-Q10).
 */
class UniversityStoreIndentService
{
    use UniversityInventorySupport;

    private string $auditModule = 'UniversityStores';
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
    /** @var object|null renderer with render(string $html): string */
    private $pdf;

    public function __construct($model, ?UniversityScopeService $scopes, ?UniversityWorkflowService $workflow, ?callable $audit = null, ?callable $today = null, ?callable $now = null, $pdf = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->workflow = $workflow;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->pdf = $pdf;
        $this->control = new UniversityBudgetControl($model, null, $audit, $this->today, $this->now, $scopes);
    }

    public static function workflowListeners($model, ?callable $today = null, ?callable $now = null): array
    {
        return [
            'uni_inv_indent' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $today, $now): void {
                (new self($model, null, null, null, $today, $now))->decideIndent($branchId, $id, $status, $instanceId);
            },
        ];
    }

    public function decideIndent(int $branchId, int $id, string $status, int $instanceId): void
    {
        $n = $this->model->indent($branchId, $id, true);
        if ($n === null) {
            return;
        }
        if ($status !== 'approved') {
            $this->model->updateIndent($id, ['workflow_instance_id' => $instanceId, 'status' => ['cancelled' => 'draft'][$status] ?? $status]);

            return;
        }
        foreach ($this->model->indentLines($id) as $l) {
            if ($l['approved_quantity'] === null) {
                $this->model->updateIndentLine((int) $l['id'], ['approved_quantity' => (int) $l['quantity']]);
            }
        }
        $this->model->updateIndent($id, ['workflow_instance_id' => $instanceId, 'status' => 'approved', 'approved_at' => ($this->now)()]);
    }

    // ================================================================= indents

    /** Filters: status, store_id, org_unit_id, mine (1). */
    public function indents(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $where = [];
        if (is_string($filters['status'] ?? null) && $filters['status'] !== '') {
            $where['status'] = $filters['status'];
        }
        foreach (['store_id', 'org_unit_id'] as $key) {
            if (($v = self::id($filters[$key] ?? null)) !== null) {
                $where[$key] = $v;
            }
        }
        $mine = self::flag($filters['mine'] ?? false);
        $rows = array_filter($this->model->indents($actor['branch_id'], $where, 2000), fn ($n) => $this->canSeeIndent($actor, $n) && (!$mine || (int) $n['raised_by'] === (int) $actor['id']));

        return array_values(array_map(fn ($n) => $this->presentIndent($n, false), $rows));
    }

    public function indent(array $actor, int $id): array
    {
        $this->assertReady($actor);

        return $this->presentIndent($this->requireIndent($actor, $id), true);
    }

    /**
     * {org_unit_id, store_id, to_store_id?, staff_id?, indent_date?, required_by?, purpose, lines: [{product_id, quantity, budget_head_id?, remarks?}]}
     * to_store_id: a store indenting on store_id (filled by transfer; raised by a keeper of to_store_id).
     */
    public function createIndent(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $this->assertLive($branch);
        [$header, $lines] = $this->indentFields($actor, $input, null);
        $id = $this->model->transaction(function () use ($actor, $branch, $header, $lines) {
            $year = $this->invYear($branch, $header['indent_date']);
            $id = $this->model->insertIndent($header + ['fk_branchID' => $branch, 'year_id' => (int) $year['id'], 'raised_by' => $actor['id'],
                'indent_no' => $this->invNumber($branch, (int) $actor['id'], 'inv_indent', $header['indent_date'])]);
            $this->model->replaceIndentLines($id, $lines);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $header + ['lines' => count($lines)], 'Indent raised');

        return $this->indent($actor, $id);
    }

    /** Same fields while draft / returned (unit and stores stay). */
    public function updateIndent(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $current = $this->requireIndent($actor, $id);
        $this->assertIndentOwner($actor, $current);
        [$header, $lines] = $this->indentFields($actor, ['org_unit_id' => $current['org_unit_id'], 'store_id' => $current['store_id'], 'to_store_id' => $current['to_store_id']] + $input, $current);
        $this->model->transaction(function () use ($actor, $id, $header, $lines) {
            $n = $this->model->indent($actor['branch_id'], $id, true);
            if (!in_array($n['status'], ['draft', 'returned'], true)) {
                throw UniversityException::conflict('Only a draft or returned indent can be changed; this one is ' . $n['status'] . '.', 'INVALID_STATUS');
            }
            $this->model->updateIndent($id, $header);
            $this->model->replaceIndentLines($id, $lines);
        });
        $this->log($actor, 'UPDATE', $id, [], $header, 'Indent changed');

        return $this->indent($actor, $id);
    }

    /** Sends a draft (or a returned) indent into uni_inv_indent in the raiser's name. */
    public function submitIndent(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $n = $this->requireIndent($actor, $id);
        $this->assertIndentOwner($actor, $n);
        if ($this->workflow === null) {
            throw new RuntimeException('Approval engine not configured.');
        }
        $this->model->transaction(function () use ($branch, $id) {
            $n = $this->model->indent($branch, $id, true);
            if (!in_array($n['status'], ['draft', 'returned'], true)) {
                throw UniversityException::conflict('Only a draft or returned indent can be sent; this one is ' . $n['status'] . '.', 'INVALID_STATUS');
            }
            $raiser = ['id' => (int) $n['raised_by'], 'branch_id' => $branch, 'is_admin' => false, 'ip' => null];
            if ($this->model->staffBasic($branch, (int) $n['raised_by']) === null) {
                $raiser['is_admin'] = true;
            }
            $value = $this->estimate($branch, $id);
            $this->model->updateIndent($id, ['status' => 'pending', 'estimated_value' => $value]);
            if ($n['status'] === 'returned') {
                $this->workflow->resubmit($raiser, (int) $n['workflow_instance_id'], ['amount' => $value]);
            } else {
                $i = $this->workflow->submit($raiser, ['document_type' => 'uni_inv_indent', 'document_id' => $id, 'org_unit_id' => (int) $n['org_unit_id'], 'amount' => $value,
                    'document_ref' => mb_substr($n['indent_no'] . ' ' . $n['org_unit_name'], 0, 60)], true);
                $this->model->updateIndent($id, ['workflow_instance_id' => (int) $i['id']]);
            }
        });
        $this->log($actor, 'UPDATE', $id, ['status' => $n['status']], ['status' => 'pending'], 'Indent sent for approval');

        return $this->indent($actor, $id);
    }

    /** {lines: [{line_id, approved_quantity, reason}]} The approver holding the open step may lower quantities (never raise). */
    public function reviewIndent(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $items = $input['lines'] ?? null;
        if (!is_array($items) || $items === []) {
            throw UniversityException::validation(['lines' => 'List the lines to change.']);
        }
        $changes = $this->model->transaction(function () use ($actor, $branch, $id, $items) {
            $n = $this->model->indent($branch, $id, true);
            if ($n === null) {
                throw UniversityException::notFound('Indent not found.');
            }
            if ($n['status'] !== 'pending' || !empty($actor['is_admin']) || !$this->model->openTaskOf((int) $n['workflow_instance_id'], (int) $actor['id'])) {
                throw new UniversityException(403, 'Only the approver holding the open step of this indent can change its quantities.', 'NOT_YOUR_TASK');
            }
            $lines = array_column($this->model->indentLines($id), null, 'id');
            $errors = [];
            $changes = [];
            foreach (array_values($items) as $k => $item) {
                $f = "lines.$k.";
                $l = is_array($item) ? ($lines[(int) ($item['line_id'] ?? 0)] ?? null) : null;
                if ($l === null) {
                    $errors[$f . 'line_id'] = 'Line of this indent.';
                    continue;
                }
                $raw = $item['approved_quantity'] ?? null;
                $q = $raw === 0 || $raw === '0' ? 0 : self::qty($raw);
                $max = (int) ($l['approved_quantity'] ?? $l['quantity']);
                if ($q === null || $q > $max) {
                    $errors[$f . 'approved_quantity'] = 'From 0 to ' . $max . ' (an approver can only lower).';
                    continue;
                }
                $reason = $this->text($item['reason'] ?? null, 255, $f . 'reason', $errors, true, 'Reason');
                if ($reason !== null) {
                    $this->model->updateIndentLine((int) $l['id'], ['approved_quantity' => $q, 'reduce_reason' => $reason]);
                    $changes[] = ['line_id' => (int) $l['id'], 'from' => $max, 'to' => $q];
                }
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            $this->model->updateIndent($id, ['estimated_value' => $this->estimate($branch, $id)]);

            return $changes;
        });
        $this->log($actor, 'UPDATE', $id, [], ['reduced' => $changes], 'Indent quantities lowered by approver');

        return $this->indent($actor, $id);
    }

    /** {reason} Draft / returned / rejected, or approved with nothing issued: cancelled (raiser, stores officer). */
    public function cancelIndent(array $actor, int $id, array $input): array
    {
        return $this->closeOrCancel($actor, $id, $input, 'cancelled');
    }

    /** {reason} Short-close of an approved / partly issued indent by a keeper of the store or the stores officer: nothing more is issued. */
    public function closeIndent(array $actor, int $id, array $input): array
    {
        return $this->closeOrCancel($actor, $id, $input, 'closed');
    }

    private function closeOrCancel(array $actor, int $id, array $input, string $to): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->requireIndent($actor, $id);
        $old = $this->model->transaction(function () use ($actor, $branch, $id, $reason, $to) {
            $n = $this->model->indent($branch, $id, true);
            $issued = array_sum(array_map(static fn ($l) => (int) $l['issued_quantity'], $this->model->indentLines($id)));
            if ($to === 'cancelled') {
                if (!in_array($n['status'], ['draft', 'returned', 'rejected', 'approved'], true) || $issued > 0) {
                    throw UniversityException::conflict('Only an indent with nothing issued, not in approval, can be cancelled; this one is ' . $n['status'] . '.', 'INVALID_STATUS');
                }
                if ((int) $n['raised_by'] !== (int) $actor['id'] && !$this->isStoreOfficer($actor)) {
                    throw new UniversityException(403, 'Only who raised the indent or the stores officer can cancel it.', 'FORBIDDEN');
                }
            } else {
                if (!in_array($n['status'], ['approved', 'partly_issued'], true)) {
                    throw UniversityException::conflict('Only an approved or partly issued indent can be short-closed; this one is ' . $n['status'] . '.', 'INVALID_STATUS');
                }
                if (!$this->isStoreOfficer($actor)) {
                    $this->assertKeeper($actor, (int) $n['store_id'], 'close indents of this store');
                }
            }
            $this->model->updateIndent($id, ['status' => $to, 'closed_by' => $actor['id'], 'closed_at' => ($this->now)(), 'close_reason' => $reason]);

            return $n['status'];
        });
        $this->log($actor, 'UPDATE', $id, ['status' => $old], ['status' => $to, 'reason' => $reason], $to === 'closed' ? 'Indent short-closed' : 'Indent cancelled');

        return $this->indent($actor, $id);
    }

    /** @return array{0: array, 1: list<array>} */
    private function indentFields(array $actor, array $input, ?array $current): array
    {
        $branch = $actor['branch_id'];
        $errors = [];
        $unitId = self::id($input['org_unit_id'] ?? null);
        $unit = $unitId === null ? null : $this->model->orgUnit($branch, $unitId);
        if ($unit === null || $unit['status'] !== 'active') {
            $errors['org_unit_id'] = 'Choose the active unit asking for the items.';
        }
        $store = $this->requireStore($branch, $input['store_id'] ?? null);
        $toStore = null;
        if (($input['to_store_id'] ?? null) !== null && $input['to_store_id'] !== '') {
            $toStore = $this->requireStore($branch, $input['to_store_id'], 'to_store_id');
            if ((int) $toStore['id'] === (int) $store['id']) {
                $errors['to_store_id'] = 'A store cannot indent on itself.';
            }
        }
        if ($current === null && $unit !== null) {
            if ($toStore !== null) {
                $this->assertKeeper($actor, (int) $toStore['id'], 'raise indents for this store');
            } elseif (!$this->isStoreOfficer($actor) && !in_array($unitId, $this->scopeUnits($actor), true)) {
                throw new UniversityException(403, 'You can only raise indents for units in your scope.', 'FORBIDDEN');
            }
        }
        $staffId = null;
        if (($input['staff_id'] ?? null) !== null && $input['staff_id'] !== '') {
            $staffId = self::id($input['staff_id']);
            $s = $staffId === null ? null : $this->model->staffBasic($branch, $staffId);
            if ($s === null || $s['status'] !== 'Active') {
                $errors['staff_id'] = 'Choose an active staff member.';
            }
        }
        $date = $this->date($input['indent_date'] ?? ($current['indent_date'] ?? ($this->today)()), 'indent_date', $errors, true, 'Indent date');
        $needed = $this->date($input['required_by'] ?? ($current['required_by'] ?? null), 'required_by', $errors, false, 'Required by');
        if ($date !== null && $needed !== null && $needed < $date) {
            $errors['required_by'] = 'Not before the indent date.';
        }
        $purpose = $this->text($input['purpose'] ?? ($current['purpose'] ?? null), 500, 'purpose', $errors, true, 'Purpose');
        $items = $input['lines'] ?? null;
        if (!is_array($items) || $items === []) {
            $errors['lines'] = 'Add at least one item.';
        }
        $lines = [];
        $seen = [];
        foreach (is_array($items) ? array_values($items) : [] as $n => $item) {
            $f = "lines.$n.";
            $p = $this->itemOf($branch, (int) $actor['id'], is_array($item) ? ($item['product_id'] ?? null) : null, $f . 'product_id', $errors, false);
            $qty = is_array($item) ? self::qty($item['quantity'] ?? null) : null;
            if ($qty === null) {
                $errors[$f . 'quantity'] = 'Whole number more than 0.';
            }
            if ($p === null || $qty === null) {
                continue;
            }
            if (isset($seen[(int) $p['id']])) {
                $errors[$f . 'product_id'] = $p['name'] . ' is already on line ' . ($seen[(int) $p['id']] + 1) . '.';
                continue;
            }
            $seen[(int) $p['id']] = $n;
            $head = ($item['budget_head_id'] ?? null) === null || $item['budget_head_id'] === '' ? ($p['budget_head_id'] === null ? null : (int) $p['budget_head_id']) : self::id($item['budget_head_id']);
            if ($head !== null && $this->model->listRow('budget_head', $branch, $head) === null) {
                $errors[$f . 'budget_head_id'] = 'Choose a budget head.';
            }
            $lines[] = ['product_id' => (int) $p['id'], 'quantity' => $qty, 'budget_head_id' => $head,
                'remarks' => isset($item['remarks']) && is_scalar($item['remarks']) ? mb_substr(trim((string) $item['remarks']), 0, 255) : null];
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return [['org_unit_id' => $unitId, 'store_id' => (int) $store['id'], 'to_store_id' => $toStore === null ? null : (int) $toStore['id'], 'staff_id' => $staffId,
            'indent_date' => $date, 'required_by' => $needed, 'purpose' => $purpose], $lines];
    }

    private function estimate(int $branch, int $indentId): string
    {
        $total = 0;
        foreach ($this->model->indentLines($indentId) as $l) {
            $p = $this->model->productRow($branch, (int) $l['product_id']);
            $total += self::mulDiv((int) ($l['approved_quantity'] ?? $l['quantity']), $this->currentCost4((int) $l['product_id'], $p ?? []), 100);
        }

        return self::rupees($total);
    }

    private function requireIndent(array $actor, int $id): array
    {
        $n = $this->model->indent($actor['branch_id'], $id);
        if ($n === null || !$this->canSeeIndent($actor, $n)) {
            throw UniversityException::notFound('Indent not found.');
        }

        return $n;
    }

    private function assertIndentOwner(array $actor, array $n): void
    {
        if ((int) $n['raised_by'] !== (int) $actor['id'] && !$this->isStoreOfficer($actor)) {
            throw new UniversityException(403, 'Only who raised the indent or the stores officer can change or send it.', 'FORBIDDEN');
        }
    }

    private function canSeeIndent(array $actor, array $n): bool
    {
        return $this->isStoreOfficer($actor) || (int) $n['raised_by'] === (int) $actor['id'] || $this->isKeeper($actor, (int) $n['store_id'])
            || ($n['to_store_id'] !== null && $this->isKeeper($actor, (int) $n['to_store_id'])) || in_array((int) $n['org_unit_id'], $this->scopeUnits($actor), true)
            || ($n['workflow_instance_id'] !== null && empty($actor['is_admin']) && $this->model->openTaskOf((int) $n['workflow_instance_id'], (int) $actor['id']));
    }

    private function presentIndent(array $n, bool $detail): array
    {
        $out = ['id' => (int) $n['id'], 'indent_no' => $n['indent_no'], 'year_code' => $n['year_code'], 'org_unit_id' => (int) $n['org_unit_id'], 'org_unit_name' => $n['org_unit_name'],
            'store_id' => (int) $n['store_id'], 'store_code' => $n['store_code'], 'store_name' => $n['store_name'], 'to_store_id' => $n['to_store_id'] === null ? null : (int) $n['to_store_id'],
            'to_store_code' => $n['to_store_code'], 'staff_id' => $n['staff_id'] === null ? null : (int) $n['staff_id'], 'staff_name' => $n['staff_id'] === null ? null : $n['staff_name'],
            'raised_by' => (int) $n['raised_by'], 'indent_date' => $n['indent_date'], 'required_by' => $n['required_by'], 'purpose' => $n['purpose'], 'estimated_value' => $n['estimated_value'],
            'status' => $n['status'], 'workflow_instance_id' => $n['workflow_instance_id'] === null ? null : (int) $n['workflow_instance_id'], 'approved_at' => $n['approved_at'],
            'closed_at' => $n['closed_at'], 'close_reason' => $n['close_reason']];
        if ($detail) {
            $out['lines'] = array_map(static fn ($l) => ['id' => (int) $l['id'], 'product_id' => (int) $l['product_id'], 'product_name' => $l['product_name'], 'unit_name' => $l['unit_name'],
                'tracking' => $l['tracking'], 'quantity' => (int) $l['quantity'], 'approved_quantity' => $l['approved_quantity'] === null ? null : (int) $l['approved_quantity'],
                'issued_quantity' => (int) $l['issued_quantity'], 'pending_quantity' => max(0, (int) ($l['approved_quantity'] ?? $l['quantity']) - (int) $l['issued_quantity']),
                'budget_head_id' => $l['budget_head_id'] === null ? null : (int) $l['budget_head_id'], 'budget_head_code' => $l['budget_head_code'], 'remarks' => $l['remarks'],
                'reduce_reason' => $l['reduce_reason']], $this->model->indentLines((int) $n['id']));
            $out['documents'] = array_map(fn ($d) => $this->presentDocument($d, false), $this->model->documents((int) $n['fk_branchID'], ['indent_id' => (int) $n['id']]));
        }

        return $out;
    }

    // ================================================================== issues

    /**
     * {doc_date?, staff_id?, lines: [{indent_line_id, quantity, bin_id?, batch_id?, serials?}]} A keeper of the indent's store issues (or, for a store's
     * indent, dispatches a transfer) up to what is approved and not yet issued.
     */
    public function issueIndent(array $actor, int $indentId, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $this->assertLive($branch);
        $n = $this->requireIndent($actor, $indentId);
        $this->assertKeeper($actor, (int) $n['store_id'], 'issue from this store');
        $docId = $this->model->transaction(function () use ($actor, $branch, $indentId, $input) {
            $n = $this->model->indent($branch, $indentId, true);
            if (!in_array($n['status'], ['approved', 'partly_issued'], true)) {
                throw UniversityException::conflict('Only an approved indent can be issued; this one is ' . $n['status'] . '.', 'INVALID_STATUS');
            }
            $lines = array_column($this->model->indentLines($indentId), null, 'id');
            $items = $input['lines'] ?? null;
            if (!is_array($items) || $items === []) {
                throw UniversityException::validation(['lines' => 'List the indent lines to issue.']);
            }
            $errors = [];
            $out = [];
            foreach (array_values($items) as $k => $item) {
                $f = "lines.$k.";
                $l = is_array($item) ? ($lines[(int) ($item['indent_line_id'] ?? 0)] ?? null) : null;
                if ($l === null) {
                    $errors[$f . 'indent_line_id'] = 'Line of this indent.';
                    continue;
                }
                $left = (int) ($l['approved_quantity'] ?? $l['quantity']) - (int) $l['issued_quantity'];
                $qty = self::qty($item['quantity'] ?? null);
                if ($qty === null || $qty > $left) {
                    $errors[$f . 'quantity'] = 'From 1 to ' . $left . ' (approved, not yet issued).';
                    continue;
                }
                $this->model->addIndentIssued((int) $l['id'], $qty);
                $out[] = ['product_id' => (int) $l['product_id'], 'quantity' => $qty, 'indent_line_id' => (int) $l['id'], 'budget_head_id' => $l['budget_head_id']]
                    + array_intersect_key($item, array_flip(['bin_id', 'batch_id', 'serials']));
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            if ($n['to_store_id'] !== null) {
                $moves = new UniversityStockMoveService($this->model, $this->scopes, $this->workflow, $this->audit, $this->today, $this->now);
                $t = $moves->createTransfer($actor, ['store_id' => (int) $n['store_id'], 'to_store_id' => (int) $n['to_store_id'], 'doc_date' => $input['doc_date'] ?? null,
                    'reason' => 'Indent ' . $n['indent_no'], 'lines' => $out], $n);
                $docId = (int) $t['id'];
            } else {
                $staff = ($input['staff_id'] ?? null) !== null && $input['staff_id'] !== '' ? $input['staff_id'] : $n['staff_id'];
                $docId = $this->writeIssue($actor, $branch, (int) $n['store_id'], (int) $n['org_unit_id'], $staff, $input['doc_date'] ?? null, null, $out, (int) $n['id']);
            }
            $this->refreshIndentStatus($branch, $indentId);

            return $docId;
        });
        $this->log($actor, 'CREATE', $docId, [], ['indent' => $n['indent_no']], 'Issued against indent');

        return $this->documentFor($actor, $docId);
    }

    /** {store_id, org_unit_id, staff_id?, doc_date?, reason, lines: [{product_id, quantity, bin_id?, batch_id?, serials?, budget_head_id?}]} Urgent issue without an indent (keeper only). */
    public function directIssue(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $this->assertLive($branch);
        $store = $this->requireStore($branch, $input['store_id'] ?? null);
        $this->assertKeeper($actor, (int) $store['id'], 'issue from this store');
        $errors = [];
        $unitId = self::id($input['org_unit_id'] ?? null);
        $unit = $unitId === null ? null : $this->model->orgUnit($branch, $unitId);
        if ($unit === null || $unit['status'] !== 'active') {
            $errors['org_unit_id'] = 'Choose the active unit receiving the items.';
        }
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason (why there is no indent)');
        $items = $input['lines'] ?? null;
        if (!is_array($items) || $items === []) {
            $errors['lines'] = 'Add at least one line.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $docId = $this->model->transaction(fn () => $this->writeIssue($actor, $branch, (int) $store['id'], $unitId, $input['staff_id'] ?? null, $input['doc_date'] ?? null, $reason, array_values($items), null));
        $this->log($actor, 'CREATE', $docId, [], ['store' => $store['code'], 'org_unit_id' => $unitId, 'reason' => $reason], 'Direct stock issue');

        return $this->documentFor($actor, $docId);
    }

    /** Writes and posts one issue document. Inside a transaction. */
    private function writeIssue(array $actor, int $branch, int $storeId, int $unitId, $staffInput, $dateInput, ?string $reason, array $items, ?int $indentId): int
    {
        $errors = [];
        $date = $this->date($dateInput ?? ($this->today)(), 'doc_date', $errors, true, 'Date');
        if ($date !== null && $date > ($this->today)()) {
            $errors['doc_date'] = 'The date cannot be in the future.';
        }
        $staffId = null;
        if ($staffInput !== null && $staffInput !== '') {
            $staffId = self::id($staffInput);
            $s = $staffId === null ? null : $this->model->staffBasic($branch, $staffId);
            if ($s === null || $s['status'] !== 'Active') {
                $errors['staff_id'] = 'Choose an active staff member.';
            }
        }
        $rows = [];
        foreach ($items as $k => $item) {
            $f = "lines.$k.";
            $head = is_array($item) && ($item['budget_head_id'] ?? null) !== null && $item['budget_head_id'] !== '' ? self::id($item['budget_head_id']) : null;
            if ($head !== null && $this->model->listRow('budget_head', $branch, $head) === null) {
                $errors[$f . 'budget_head_id'] = 'Choose a budget head.';
            }
            foreach ($this->outgoingParts($branch, (int) $actor['id'], $storeId, $item, (string) $date, $f, $errors) as $p) {
                $rows[] = ['product_id' => $p['product_id'], 'bin_id' => $p['bin_id'], 'batch_id' => $p['batch_id'], 'quantity' => $p['quantity'], 'serial_ids' => $p['serial_ids'],
                    'indent_line_id' => $item['indent_line_id'] ?? null, 'budget_head_id' => $head ?? ($p['item']['budget_head_id'] === null ? null : (int) $p['item']['budget_head_id'])];
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->insertDocument(['fk_branchID' => $branch, 'doc_no' => $this->invNumber($branch, (int) $actor['id'], 'inv_issue', $date), 'doc_type' => 'issue', 'doc_date' => $date,
            'store_id' => $storeId, 'org_unit_id' => $unitId, 'staff_id' => $staffId, 'indent_id' => $indentId, 'direct' => $indentId === null ? 1 : 0, 'reason' => $reason,
            'status' => 'draft', 'created_by' => $actor['id']]);
        $this->writeLines($branch, $id, $rows);
        $total = $this->poster()->post($actor, $this->model->document($branch, $id));
        $this->model->updateDocument($id, ['status' => 'posted', 'total_value' => $total, 'posted_by' => $actor['id'], 'posted_at' => ($this->now)()]);

        return $id;
    }

    /** {doc_date?, reason?, lines: [{line_id, quantity, serials?}]} Items of a posted issue brought back to the same store, bin and batch, at the cost they left at. */
    public function returnIssue(array $actor, int $issueId, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $issue = $this->model->document($branch, $issueId);
        if ($issue === null || $issue['doc_type'] !== 'issue') {
            throw UniversityException::notFound('Issue not found.');
        }
        $this->assertKeeper($actor, (int) $issue['store_id'], 'take returns into this store');
        $id = $this->model->transaction(function () use ($actor, $branch, $issueId, $input) {
            $issue = $this->model->document($branch, $issueId, true);
            if ($issue['status'] !== 'posted') {
                throw UniversityException::conflict('Only a posted issue can be returned against.', 'INVALID_STATUS');
            }
            $errors = [];
            $date = $this->date($input['doc_date'] ?? ($this->today)(), 'doc_date', $errors, true, 'Date');
            if ($date !== null && ($date > ($this->today)() || $date < $issue['doc_date'])) {
                $errors['doc_date'] = 'From the issue date (' . $issue['doc_date'] . ') to today.';
            }
            $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, false, 'Reason');
            $lines = array_column($this->model->documentLines($issueId), null, 'id');
            $serials = $this->model->lineSerials(array_keys($lines));
            $rows = [];
            $items = $input['lines'] ?? null;
            if (!is_array($items) || $items === []) {
                $errors['lines'] = 'List the issue lines coming back.';
            }
            foreach (is_array($items) ? array_values($items) : [] as $k => $item) {
                $f = "lines.$k.";
                $l = is_array($item) ? ($lines[(int) ($item['line_id'] ?? 0)] ?? null) : null;
                if ($l === null) {
                    $errors[$f . 'line_id'] = 'Line of this issue.';
                    continue;
                }
                $out = (int) $l['quantity'] - (int) $l['returned_quantity'];
                $qty = self::qty($item['quantity'] ?? null);
                if ($qty === null || $qty > $out) {
                    $errors[$f . 'quantity'] = 'From 1 to ' . $out . ' (issued, not yet returned).';
                    continue;
                }
                $ids = [];
                if (($serials[(int) $l['id']] ?? []) !== []) {
                    $all = array_column(array_filter($serials[(int) $l['id']], static fn ($s) => $s['status'] === 'issued'), 'id', 'serial_no');
                    $nos = is_array($item['serials'] ?? null) ? array_values(array_unique(array_map('strval', $item['serials']))) : [];
                    foreach ($nos as $no) {
                        if (!isset($all[$no])) {
                            $errors[$f . 'serials'] = 'Serial ' . $no . ' was not issued on this line or is already back.';
                            continue 2;
                        }
                        $ids[] = (int) $all[$no];
                    }
                    if (count($ids) !== $qty) {
                        $errors[$f . 'serials'] = 'List the ' . $qty . ' serial numbers coming back.';
                        continue;
                    }
                }
                $rows[] = ['product_id' => (int) $l['product_id'], 'bin_id' => (int) $l['bin_id'], 'batch_id' => $l['batch_id'] === null ? null : (int) $l['batch_id'], 'quantity' => $qty,
                    'source_line_id' => (int) $l['id'], 'budget_head_id' => $l['budget_head_id'] === null ? null : (int) $l['budget_head_id'], 'serial_ids' => $ids];
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            $id = $this->model->insertDocument(['fk_branchID' => $branch, 'doc_no' => $this->invNumber($branch, (int) $actor['id'], 'inv_return', $date), 'doc_type' => 'return', 'doc_date' => $date,
                'store_id' => (int) $issue['store_id'], 'org_unit_id' => (int) $issue['org_unit_id'], 'staff_id' => $issue['staff_id'], 'issue_id' => $issueId, 'indent_id' => $issue['indent_id'],
                'reason' => $reason, 'status' => 'draft', 'created_by' => $actor['id']]);
            $this->writeLines($branch, $id, $rows);
            $total = $this->poster()->post($actor, $this->model->document($branch, $id));
            $this->model->updateDocument($id, ['status' => 'posted', 'total_value' => $total, 'posted_by' => $actor['id'], 'posted_at' => ($this->now)()]);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['issue' => $issue['doc_no']], 'Stock returned to store');

        return $this->documentFor($actor, $id);
    }

    /** The receiving unit confirms the items arrived (staff in its scope, the named staff member, or the stores officer). */
    public function acknowledge(array $actor, int $issueId): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $this->model->transaction(function () use ($actor, $branch, $issueId) {
            $d = $this->model->document($branch, $issueId, true);
            if ($d === null || $d['doc_type'] !== 'issue') {
                throw UniversityException::notFound('Issue not found.');
            }
            $mine = empty($actor['is_admin']) && $d['staff_id'] !== null && (int) $d['staff_id'] === (int) $actor['id'];
            if (!$mine && !$this->isStoreOfficer($actor) && !in_array((int) $d['org_unit_id'], $this->scopeUnits($actor), true)) {
                throw new UniversityException(403, 'Only the receiving unit can acknowledge this issue.', 'FORBIDDEN');
            }
            if ($d['status'] !== 'posted' || $d['acknowledged_at'] !== null) {
                throw UniversityException::conflict($d['acknowledged_at'] !== null ? 'Already acknowledged on ' . $d['acknowledged_at'] . '.' : 'Only a posted issue can be acknowledged.', 'INVALID_STATUS');
            }
            $this->model->updateDocument($issueId, ['acknowledged_by' => $actor['id'], 'acknowledged_at' => ($this->now)()]);
        });
        $this->log($actor, 'UPDATE', $issueId, [], ['acknowledged' => true], 'Stock issue acknowledged');

        return $this->documentFor($actor, $issueId);
    }

    /** @return array{filename:string, pdf:string} Issue / return / transfer note. */
    public function documentPdf(array $actor, int $id): array
    {
        $doc = $this->documentFor($actor, $id);
        if ($this->pdf === null) {
            throw new RuntimeException('PDF renderer not configured.');
        }
        $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $title = ['issue' => 'Stores Issue Voucher', 'return' => 'Stores Return Note', 'transfer' => 'Stock Transfer Note', 'receipt' => 'Stores Receipt Voucher', 'opening' => 'Opening Stock',
            'adjustment' => 'Stock Adjustment', 'legacy_sync' => 'Legacy Stock Sync'][$doc['doc_type']];
        $rows = '';
        foreach ($doc['lines'] as $l) {
            $rows .= '<tr><td>' . $l['line_no'] . '</td><td>' . $e($l['product_name']) . ($l['serials'] ? '<br><small>' . $e(implode(', ', $l['serials'])) . '</small>' : '') . '</td><td>' . $e($l['bin_code'])
                . '</td><td>' . $e($l['batch_no'] ?? '') . '</td><td style="text-align:right">' . $l['quantity'] . ' ' . $e($l['unit_name'] ?? '') . '</td><td style="text-align:right">' . $e($l['value'] ?? '') . '</td></tr>';
        }
        $html = '<html><body style="font-family:DejaVu Sans,sans-serif;font-size:11px"><h2 style="margin:0">' . $e($title) . ($doc['status'] === 'posted' || $doc['status'] === 'dispatched' ? '' : ' (' . $e(strtoupper($doc['status'])) . ')') . '</h2>'
            . '<p>No. <b>' . $e($doc['doc_no']) . '</b> &nbsp; Date ' . $e($doc['doc_date']) . '<br>Store: ' . $e($doc['store_code'] . ' ' . $doc['store_name'])
            . ($doc['to_store_code'] ? '<br>To store: ' . $e($doc['to_store_code'] . ' ' . $doc['to_store_name']) : '') . ($doc['org_unit_name'] ? '<br>Unit: ' . $e($doc['org_unit_name']) : '')
            . ($doc['staff_name'] ? '<br>Staff: ' . $e($doc['staff_name']) : '') . ($doc['indent_no'] ? '<br>Indent: ' . $e($doc['indent_no']) : '') . ($doc['reason'] ? '<br>Reason: ' . $e($doc['reason']) : '') . '</p>'
            . '<table border="1" cellspacing="0" cellpadding="4" width="100%"><tr><th>#</th><th>Item</th><th>Bin</th><th>Batch</th><th>Quantity</th><th>Value</th></tr>' . $rows
            . '<tr><td colspan="5" style="text-align:right"><b>Total</b></td><td style="text-align:right"><b>' . $e($doc['total_value'] ?? '') . '</b></td></tr></table>'
            . '<p style="margin-top:40px">Issued by ____________________ &nbsp;&nbsp;&nbsp; Received by ____________________</p></body></html>';

        return ['filename' => preg_replace('/[^A-Za-z0-9_-]+/', '-', $doc['doc_no']) . '.pdf', 'pdf' => $this->pdf->render($html)];
    }

    private function documentFor(array $actor, int $id): array
    {
        $d = $this->model->document($actor['branch_id'], $id);
        if ($d === null || !$this->canSeeDocument($actor, $d)) {
            throw UniversityException::notFound('Stock document not found.');
        }

        return $this->presentDocument($d, true);
    }
}
