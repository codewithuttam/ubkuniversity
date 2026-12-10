<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityInventorySupport.php';

/**
 * M10 stock movements other than indents (design
 * docs/university/E5_M10_Inventory_Stores_Design.html): opening stock and
 * adjustments through M4 uni_inv_adjustment (M10-Q6, Q9), transfers with an
 * in-transit stage (M10-Q8), the receipt of an accepted M8b goods receipt
 * (M10-Q6) and the list / view of every stock document.
 *
 * Who: store keepers of the store move its stock; the stores officer may also
 * raise opening stock and adjustments; anyone sees the documents of the
 * stores they keep or the units in their scope.
 */
class UniversityStockMoveService
{
    use UniversityInventorySupport;

    /** Kinds a person can raise; count and transit_shortage are made by the system. */
    public const ADJUST_KINDS = ['damage', 'expiry', 'loss', 'found', 'correction'];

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

    public function __construct($model, ?UniversityScopeService $scopes, ?UniversityWorkflowService $workflow, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->workflow = $workflow;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->control = new UniversityBudgetControl($model, null, $audit, $this->today, $this->now, $scopes);
    }

    /** M4 listener: approval of opening stock and adjustments posts them in the same transaction. */
    public static function workflowListeners($model, ?callable $today = null, ?callable $now = null): array
    {
        return [
            'uni_inv_adjustment' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $today, $now): void {
                (new self($model, null, null, null, $today, $now))->decide($branchId, $id, $status, $instanceId);
            },
        ];
    }

    public function decide(int $branchId, int $id, string $status, int $instanceId): void
    {
        $d = $this->model->document($branchId, $id, true);
        if ($d === null || !in_array($d['doc_type'], ['opening', 'adjustment'], true)) {
            return;
        }
        if ($status !== 'approved') {
            $this->model->updateDocument($id, ['workflow_instance_id' => $instanceId, 'status' => ['cancelled' => 'draft'][$status] ?? $status]);

            return;
        }
        $actor = $this->approverActor($branchId, $instanceId);
        if ($d['doc_type'] === 'opening' && (int) $this->invSettingsRow($branchId)['stores_live'] === 1) {
            throw UniversityException::conflict('Stores went live after this opening stock was sent; it cannot be loaded now. Reject it and raise a "found" adjustment.', 'STORES_LIVE');
        }
        $this->recheckSerials($d);
        $total = $this->poster()->post($actor, $d);
        $this->model->updateDocument($id, ['workflow_instance_id' => $instanceId, 'status' => 'posted', 'total_value' => $total, 'posted_by' => $actor['id'], 'posted_at' => ($this->now)()]);
        if (($c = $this->model->countByAdjustment($id)) !== null) {
            $this->model->updateCount((int) $c['id'], ['status' => 'closed']);
        }
    }

    // ================================================================ documents

    /** Filters: doc_type, status, store_id, org_unit_id, from, to, adjust_kind, direct (1), acknowledged (0/1), indent_id. */
    public function documents(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $where = [];
        foreach (['doc_type', 'status', 'adjust_kind', 'from', 'to'] as $key) {
            if (is_string($filters[$key] ?? null) && $filters[$key] !== '') {
                $where[$key] = $filters[$key];
            }
        }
        foreach (['store_id', 'org_unit_id', 'indent_id'] as $key) {
            if (($v = self::id($filters[$key] ?? null)) !== null) {
                $where[$key] = $v;
            }
        }
        if (isset($filters['direct']) && $filters['direct'] !== '') {
            $where['direct'] = self::flag($filters['direct']) ? 1 : 0;
        }
        if (isset($filters['acknowledged']) && $filters['acknowledged'] !== '') {
            $where['acknowledged'] = self::flag($filters['acknowledged']);
        }
        if (isset($where['store_id'])) {
            $where['store_any'] = [$where['store_id']];
            unset($where['store_id']);
        }
        $rows = array_filter($this->model->documents($actor['branch_id'], $where, 2000), fn ($d) => $this->canSeeDocument($actor, $d));

        return array_values(array_map(fn ($d) => $this->presentDocument($d, false), $rows));
    }

    public function document(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $d = $this->model->document($actor['branch_id'], $id);
        if ($d === null || !$this->canSeeDocument($actor, $d)) {
            throw UniversityException::notFound('Stock document not found.');
        }

        return $this->presentDocument($d, true);
    }

    // ================================================================ opening

    /** {store_id, doc_date?, reason?, lines: [{product_id, quantity, unit_cost, bin_id?, batch_no?, mfg_date?, expiry_date?, serials?}]} Before stores are live only. */
    public function createOpening(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $store = $this->requireStore($branch, $input['store_id'] ?? null);
        $this->assertOpeningAllowed($actor, $branch, (int) $store['id']);
        $id = $this->model->transaction(function () use ($actor, $branch, $store, $input) {
            [$date, $reason, $rows] = $this->incomingInput($actor, $branch, (int) $store['id'], $input, true);
            $id = $this->model->insertDocument(['fk_branchID' => $branch, 'doc_no' => $this->invNumber($branch, (int) $actor['id'], 'inv_opening', $date), 'doc_type' => 'opening', 'doc_date' => $date,
                'store_id' => (int) $store['id'], 'reason' => $reason ?? 'Opening stock', 'status' => 'draft', 'created_by' => $actor['id']]);
            $this->writeLines($branch, $id, $rows);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['opening' => $store['code']], 'Opening stock drafted');

        return $this->document($actor, $id);
    }

    /** {store_id?} Draft opening stock of what the products already show (product.quantity less store balances), at product.cost_price; batch / serial items and negative quantities are listed, not loaded. */
    public function openingFromProducts(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $settings = $this->invSettingsRow($branch);
        $store = $this->requireStore($branch, $input['store_id'] ?? $settings['default_store_id']);
        $this->assertOpeningAllowed($actor, $branch, (int) $store['id']);
        $general = (int) $this->model->systemBin((int) $store['id'], 'general')['id'];
        [$id, $skipped] = $this->model->transaction(function () use ($actor, $branch, $store, $general) {
            $rows = [];
            $skipped = [];
            foreach ($this->model->branchProducts($branch, false) as $p) {
                $item = $this->model->productRow($branch, (int) $p['id']);
                $left = (int) $p['quantity'] - ($item['item_id'] === null ? 0 : $this->model->itemTotals((int) $p['id'])['quantity']);
                if ($left === 0) {
                    continue;
                }
                if ($left < 0 || ($item['item_id'] !== null && $item['tracking'] !== 'none')) {
                    $skipped[] = ['product_id' => (int) $p['id'], 'product_name' => $p['name'], 'quantity' => $left, 'why' => $left < 0 ? 'negative stock: correct it first' : 'tracked by ' . $item['tracking'] . ': enter batches / serials'];
                    continue;
                }
                if ($item['item_id'] === null) {
                    $this->model->insertItem(['product_id' => (int) $p['id'], 'fk_branchID' => $branch, 'tracking' => 'none', 'created_by' => $actor['id']]);
                } elseif ($item['item_status'] !== 'active') {
                    continue;
                }
                $rows[] = ['product_id' => (int) $p['id'], 'bin_id' => $general, 'batch_id' => null, 'quantity' => $left,
                    'unit_cost' => self::cost4Text($p['cost_price'] === null ? 0 : (self::cost4((string) $p['cost_price']) ?? 0)), 'remarks' => 'From product stock'];
            }
            if ($rows === []) {
                throw UniversityException::conflict('No product shows stock that is not already in the stores.' . ($skipped !== [] ? ' Skipped: ' . implode(', ', array_column($skipped, 'product_name')) . '.' : ''), 'NOTHING_TO_LOAD');
            }
            $date = ($this->today)();
            $id = $this->model->insertDocument(['fk_branchID' => $branch, 'doc_no' => $this->invNumber($branch, (int) $actor['id'], 'inv_opening', $date), 'doc_type' => 'opening', 'doc_date' => $date,
                'store_id' => (int) $store['id'], 'reason' => 'Opening stock from the existing product quantities', 'status' => 'draft', 'created_by' => $actor['id']]);
            $this->writeLines($branch, $id, $rows);

            return [$id, $skipped];
        });
        $this->log($actor, 'CREATE', $id, [], ['opening_from_products' => $store['code'], 'skipped' => count($skipped)], 'Opening stock drafted from products');

        return $this->document($actor, $id) + ['skipped' => $skipped];
    }

    private function assertOpeningAllowed(array $actor, int $branch, int $storeId): void
    {
        if ((int) $this->invSettingsRow($branch)['stores_live'] === 1) {
            throw UniversityException::conflict('Stores are live: receipts come only from goods receipts (GRN). Use a "found" adjustment for stock found.', 'STORES_LIVE');
        }
        if (!$this->isStoreOfficer($actor)) {
            $this->assertKeeper($actor, $storeId, 'load opening stock of this store');
        }
    }

    // ============================================================= adjustments

    /**
     * {store_id, adjust_kind, reason, doc_date?, lines: [{product_id, quantity (+ found / - written off), bin_id?, batch_id? | batch_no ..., unit_cost?, serials?}]}
     * damage / expiry / loss: minus only; found: plus only; correction: either. Stores live only.
     */
    public function createAdjustment(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $this->assertLive($branch);
        $store = $this->requireStore($branch, $input['store_id'] ?? null);
        if (!$this->isStoreOfficer($actor)) {
            $this->assertKeeper($actor, (int) $store['id'], 'adjust stock of this store');
        }
        $kind = $input['adjust_kind'] ?? null;
        if (!in_array($kind, self::ADJUST_KINDS, true)) {
            throw UniversityException::validation(['adjust_kind' => 'Kind: ' . implode(', ', self::ADJUST_KINDS) . '.']);
        }
        $id = $this->model->transaction(function () use ($actor, $branch, $store, $kind, $input) {
            [$date, $reason, $rows] = $this->adjustmentInput($actor, $branch, (int) $store['id'], $kind, $input);
            $id = $this->model->insertDocument(['fk_branchID' => $branch, 'doc_no' => $this->invNumber($branch, (int) $actor['id'], 'inv_adjust', $date), 'doc_type' => 'adjustment', 'doc_date' => $date,
                'store_id' => (int) $store['id'], 'adjust_kind' => $kind, 'reason' => $reason, 'status' => 'draft', 'created_by' => $actor['id']]);
            $this->writeLines($branch, $id, $rows);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['store' => $store['code'], 'kind' => $kind], 'Stock adjustment drafted');

        return $this->document($actor, $id);
    }

    /** Opening or adjustment while draft / returned: same fields as create (store and kind stay). */
    public function updateDocument(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $this->model->transaction(function () use ($actor, $branch, $id, $input) {
            $d = $this->requireDocument($actor, $id, ['opening', 'adjustment'], true);
            $this->assertEditable($actor, $d);
            if (!in_array($d['adjust_kind'], [null, ...self::ADJUST_KINDS], true)) {
                throw UniversityException::conflict('A ' . $d['adjust_kind'] . ' adjustment is made by the system and cannot be changed.', 'SYSTEM_DOCUMENT');
            }
            [$date, $reason, $rows] = $d['doc_type'] === 'opening'
                ? $this->incomingInput($actor, $branch, (int) $d['store_id'], $input + ['doc_date' => $d['doc_date']], true)
                : $this->adjustmentInput($actor, $branch, (int) $d['store_id'], $d['adjust_kind'], $input + ['doc_date' => $d['doc_date'], 'reason' => $d['reason']]);
            $this->model->deleteDocumentLines($id);
            $this->model->updateDocument($id, ['doc_date' => $date, 'reason' => $reason ?? $d['reason']]);
            $this->writeLines($branch, $id, $rows);
        });
        $this->log($actor, 'UPDATE', $id, [], ['lines' => count($input['lines'] ?? [])], 'Stock document changed');

        return $this->document($actor, $id);
    }

    /** Opening or adjustment: draft / returned into M4 uni_inv_adjustment, in the creator's name. */
    public function submitDocument(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $d = $this->requireDocument($actor, $id, ['opening', 'adjustment']);
        $this->assertEditable($actor, $d);
        $this->submitAdjustmentDocument($actor, $id);
        $this->log($actor, 'UPDATE', $id, ['status' => $d['status']], ['status' => 'pending'], 'Stock document sent for approval');

        return $this->document($actor, $id);
    }

    /** {reason} Opening or adjustment while draft / returned / rejected. */
    public function cancelDocument(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $reason) {
            $d = $this->requireDocument($actor, $id, ['opening', 'adjustment'], true);
            if (!in_array($d['status'], ['draft', 'returned', 'rejected'], true)) {
                throw UniversityException::conflict('Only a draft, returned or rejected document can be cancelled; this one is ' . $d['status'] . '.', 'INVALID_STATUS');
            }
            if (!$this->isStoreOfficer($actor) && (int) $d['created_by'] !== (int) $actor['id']) {
                $this->assertKeeper($actor, (int) $d['store_id'], 'cancel this document');
            }
            $this->model->updateDocument($id, ['status' => 'cancelled', 'cancelled_by' => $actor['id'], 'cancelled_at' => ($this->now)(), 'cancel_reason' => $reason]);
            if (($c = $this->model->countByAdjustment($id)) !== null) {
                $this->model->updateCount((int) $c['id'], ['status' => 'closed', 'remarks' => mb_substr('Adjustment cancelled: ' . $reason, 0, 1000)]);
            }
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'cancelled', 'reason' => $reason], 'Stock document cancelled');

        return $this->document($actor, $id);
    }

    /** System adjustment (count difference, transit shortage) as a draft, sent for approval by the caller. Inside a transaction. */
    public function systemAdjustment(array $actor, int $branch, int $storeId, string $kind, string $reason, array $rows, ?int $transferId = null): int
    {
        $date = ($this->today)();
        $id = $this->model->insertDocument(['fk_branchID' => $branch, 'doc_no' => $this->invNumber($branch, (int) $actor['id'], 'inv_adjust', $date), 'doc_type' => 'adjustment', 'doc_date' => $date,
            'store_id' => $storeId, 'transfer_id' => $transferId, 'adjust_kind' => $kind, 'reason' => mb_substr($reason, 0, 500), 'status' => 'draft', 'created_by' => $actor['id']]);
        $this->writeLines($branch, $id, $rows);

        return $id;
    }

    private function assertEditable(array $actor, array $d): void
    {
        if (!in_array($d['status'], ['draft', 'returned'], true)) {
            throw UniversityException::conflict('Only a draft or returned document can be changed or sent; this one is ' . $d['status'] . '.', 'INVALID_STATUS');
        }
        if ((int) $d['created_by'] !== (int) $actor['id'] && !$this->isKeeper($actor, (int) $d['store_id']) && !$this->isStoreOfficer($actor)) {
            throw new UniversityException(403, 'Only who raised the document, a keeper of the store or the stores officer can change it.', 'FORBIDDEN');
        }
    }

    /** @return array{0:string, 1:?string, 2:list<array>} date, reason, line rows */
    private function incomingInput(array $actor, int $branch, int $storeId, array $input, bool $costRequired): array
    {
        $errors = [];
        $date = $this->date($input['doc_date'] ?? ($this->today)(), 'doc_date', $errors, true, 'Date');
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, false, 'Reason');
        $items = $input['lines'] ?? null;
        if (!is_array($items) || $items === []) {
            $errors['lines'] = 'Add at least one line.';
        }
        if ($date !== null && $date > ($this->today)()) {
            $errors['doc_date'] = 'The date cannot be in the future.';
        }
        $rows = [];
        foreach (is_array($items) ? array_values($items) : [] as $n => $line) {
            $part = $this->incomingPart($branch, (int) $actor['id'], $storeId, $line, "lines.$n.", $errors, $costRequired, true);
            if ($part !== null) {
                $rows[] = $part['row'];
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return [$date, $reason, $rows];
    }

    /** @return array{0:string, 1:string, 2:list<array>} */
    private function adjustmentInput(array $actor, int $branch, int $storeId, string $kind, array $input): array
    {
        $errors = [];
        $date = $this->date($input['doc_date'] ?? ($this->today)(), 'doc_date', $errors, true, 'Date');
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        $items = $input['lines'] ?? null;
        if (!is_array($items) || $items === []) {
            $errors['lines'] = 'Add at least one line.';
        }
        if ($date !== null && $date > ($this->today)()) {
            $errors['doc_date'] = 'The date cannot be in the future.';
        }
        $rows = [];
        foreach (is_array($items) ? array_values($items) : [] as $n => $line) {
            $f = "lines.$n.";
            $raw = is_array($line) ? ($line['quantity'] ?? null) : null;
            $signed = is_int($raw) ? $raw : (is_string($raw) && preg_match('/^\s*-?\d{1,8}\s*$/', $raw) ? (int) $raw : 0);
            if ($signed === 0) {
                $errors[$f . 'quantity'] = 'Whole number, + for stock found, - for stock written off.';
                continue;
            }
            if (($signed > 0 && in_array($kind, ['damage', 'expiry', 'loss'], true)) || ($signed < 0 && $kind === 'found')) {
                $errors[$f . 'quantity'] = $kind === 'found' ? 'Stock found is a plus quantity.' : 'A ' . $kind . ' write-off is a minus quantity.';
                continue;
            }
            if ($signed > 0) {
                $part = $this->incomingPart($branch, (int) $actor['id'], $storeId, ['quantity' => $signed] + $line, $f, $errors, false, false);
                if ($part !== null) {
                    $rows[] = $part['row'];
                }
                continue;
            }
            foreach ($this->outgoingParts($branch, (int) $actor['id'], $storeId, ['quantity' => -$signed] + $line, (string) $date, $f, $errors, false, true) as $p) {
                $rows[] = ['product_id' => $p['product_id'], 'bin_id' => $p['bin_id'], 'batch_id' => $p['batch_id'], 'quantity' => -$p['quantity'], 'serial_ids' => $p['serial_ids'],
                    'unit_cost' => self::cost4Text($this->currentCost4($p['product_id'], $p['item'])), 'remarks' => isset($line['remarks']) && is_scalar($line['remarks']) ? mb_substr(trim((string) $line['remarks']), 0, 255) : null];
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return [$date, $reason, $rows];
    }

    // =============================================================== transfers

    /**
     * {store_id (sending), to_store_id, doc_date?, reason?, lines: [{product_id, quantity, bin_id?, batch_id?, serials?}]} Made and dispatched at once
     * by a keeper of the sending store: the stock waits in the receiving store's IN-TRANSIT bin. $indent links it to a store indent (indent service).
     */
    public function createTransfer(array $actor, array $input, ?array $indent = null): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $this->assertLive($branch);
        $from = $this->requireStore($branch, $input['store_id'] ?? null);
        $to = $this->requireStore($branch, $input['to_store_id'] ?? null, 'to_store_id');
        if ((int) $from['id'] === (int) $to['id']) {
            throw UniversityException::validation(['to_store_id' => 'Choose another store.']);
        }
        $this->assertKeeper($actor, (int) $from['id'], 'send stock from this store');
        $id = $this->model->transaction(function () use ($actor, $branch, $from, $to, $input, $indent) {
            $errors = [];
            $date = $this->date($input['doc_date'] ?? ($this->today)(), 'doc_date', $errors, true, 'Date');
            $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, false, 'Reason');
            if ($date !== null && $date > ($this->today)()) {
                $errors['doc_date'] = 'The date cannot be in the future.';
            }
            $items = $input['lines'] ?? null;
            if (!is_array($items) || $items === []) {
                $errors['lines'] = 'Add at least one line.';
            }
            $rows = [];
            foreach (is_array($items) ? array_values($items) : [] as $n => $line) {
                foreach ($this->outgoingParts($branch, (int) $actor['id'], (int) $from['id'], $line, (string) $date, "lines.$n.", $errors) as $p) {
                    $rows[] = ['product_id' => $p['product_id'], 'bin_id' => $p['bin_id'], 'batch_id' => $p['batch_id'], 'quantity' => $p['quantity'], 'serial_ids' => $p['serial_ids'],
                        'indent_line_id' => $line['indent_line_id'] ?? null];
                }
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            $id = $this->model->insertDocument(['fk_branchID' => $branch, 'doc_no' => $this->invNumber($branch, (int) $actor['id'], 'inv_transfer', $date), 'doc_type' => 'transfer', 'doc_date' => $date,
                'store_id' => (int) $from['id'], 'to_store_id' => (int) $to['id'], 'indent_id' => $indent === null ? null : (int) $indent['id'], 'reason' => $reason, 'status' => 'draft', 'created_by' => $actor['id']]);
            $this->writeLines($branch, $id, $rows);
            $total = $this->poster()->post($actor, $this->model->document($branch, $id), 'dispatch');
            $this->model->updateDocument($id, ['status' => 'dispatched', 'total_value' => $total, 'posted_by' => $actor['id'], 'posted_at' => ($this->now)()]);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['from' => $from['code'], 'to' => $to['code']], 'Stock transfer dispatched');

        return $this->document($actor, $id);
    }

    /**
     * {lines: [{line_id, received_quantity, to_bin_id?, serials_received?}]} By a keeper of the receiving store. Lines not listed are received in full.
     * What did not arrive stays in IN-TRANSIT and goes on a draft transit-shortage adjustment.
     */
    public function receiveTransfer(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $shortage = $this->model->transaction(function () use ($actor, $branch, $id, $input) {
            $d = $this->requireDocument($actor, $id, ['transfer'], true);
            if ($d['status'] !== 'dispatched') {
                throw UniversityException::conflict('Only a dispatched transfer can be received; this one is ' . $d['status'] . '.', 'INVALID_STATUS');
            }
            $this->assertKeeper($actor, (int) $d['to_store_id'], 'receive stock into this store');
            $lines = array_column($this->model->documentLines($id), null, 'id');
            $serials = $this->model->lineSerials(array_keys($lines));
            $given = [];
            $errors = [];
            foreach (is_array($input['lines'] ?? null) ? array_values($input['lines']) : [] as $n => $item) {
                $lineId = is_array($item) ? self::id($item['line_id'] ?? null) : null;
                if ($lineId === null || !isset($lines[$lineId])) {
                    $errors["lines.$n.line_id"] = 'Line of this transfer.';
                    continue;
                }
                $given[$lineId] = [$n, $item];
            }
            $short = [];
            $transit = (int) $this->model->systemBin((int) $d['to_store_id'], 'transit')['id'];
            foreach ($lines as $lineId => $l) {
                [$n, $item] = $given[$lineId] ?? [null, []];
                $f = 'lines.' . ($n ?? $lineId) . '.';
                $qty = (int) $l['quantity'];
                $raw = $item['received_quantity'] ?? $qty;
                $got = $raw === 0 || $raw === '0' ? 0 : self::qty($raw);
                if ($got === null || $got > $qty) {
                    $errors[$f . 'received_quantity'] = 'From 0 to ' . $qty . '.';
                    continue;
                }
                $bin = $this->binOf((int) $d['to_store_id'], $item['to_bin_id'] ?? null, $f . 'to_bin_id', $errors);
                $lineSerials = $serials[$lineId] ?? [];
                $receivedIds = [];
                if ($lineSerials !== []) {
                    $all = array_column($lineSerials, 'id', 'serial_no');
                    $nos = array_key_exists('serials_received', $item) ? (is_array($item['serials_received']) ? $item['serials_received'] : []) : array_keys($all);
                    foreach ($nos as $no) {
                        if (!isset($all[(string) $no])) {
                            $errors[$f . 'serials_received'] = 'Serial ' . $no . ' is not on this line.';
                            continue 2;
                        }
                        $receivedIds[] = (int) $all[(string) $no];
                    }
                    if (count(array_unique($receivedIds)) !== $got) {
                        $errors[$f . 'serials_received'] = 'List the ' . $got . ' serial numbers that arrived.';
                        continue;
                    }
                }
                if ($bin === null) {
                    continue;
                }
                $this->model->updateDocumentLine($lineId, ['received_quantity' => $got, 'to_bin_id' => (int) $bin['id']]);
                if ($lineSerials !== []) {
                    $this->model->markLineSerialsReceived($lineId, $receivedIds);
                }
                if ($got < $qty) {
                    $short[] = ['product_id' => (int) $l['product_id'], 'bin_id' => $transit, 'batch_id' => $l['batch_id'] === null ? null : (int) $l['batch_id'], 'quantity' => -($qty - $got),
                        'unit_cost' => self::cost4Text(self::mulDiv(self::dbPaise($l['value']), 100, $qty)), 'source_line_id' => $lineId,
                        'serial_ids' => array_values(array_diff(array_map(static fn ($s) => (int) $s['id'], $lineSerials), $receivedIds)), 'remarks' => 'Not received from ' . $d['doc_no']];
                }
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            $this->poster()->post($actor, $this->model->document($branch, $id), 'receive');
            $this->model->updateDocument($id, ['status' => 'posted', 'received_by' => $actor['id'], 'received_at' => ($this->now)()]);

            return $short === [] ? null : $this->systemAdjustment($actor, $branch, (int) $d['to_store_id'], 'transit_shortage', 'Short or damaged on receipt of transfer ' . $d['doc_no'], $short, $id);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'dispatched'], ['status' => 'posted', 'shortage_adjustment_id' => $shortage], 'Stock transfer received');

        return $this->document($actor, $id) + ['shortage_adjustment_id' => $shortage];
    }

    /** {reason} Before receipt: the stock goes back from IN-TRANSIT to the bins it left. Keeper of the sending store or stores officer. */
    public function cancelTransfer(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $branch, $id, $reason) {
            $d = $this->requireDocument($actor, $id, ['transfer'], true);
            if ($d['status'] !== 'dispatched') {
                throw UniversityException::conflict('Only a transfer not yet received can be cancelled; this one is ' . $d['status'] . '.', 'INVALID_STATUS');
            }
            if (!$this->isStoreOfficer($actor)) {
                $this->assertKeeper($actor, (int) $d['store_id'], 'cancel transfers of this store');
            }
            $this->poster()->post($actor, $d, 'cancel');
            if ($d['indent_id'] !== null) {
                foreach ($this->model->documentLines($id) as $l) {
                    if ($l['indent_line_id'] !== null) {
                        $this->model->addIndentIssued((int) $l['indent_line_id'], -(int) $l['quantity']);
                    }
                }
                $this->refreshIndentStatus($branch, (int) $d['indent_id']);
            }
            $this->model->updateDocument($id, ['status' => 'cancelled', 'cancelled_by' => $actor['id'], 'cancelled_at' => ($this->now)(), 'cancel_reason' => $reason]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'dispatched'], ['status' => 'cancelled', 'reason' => $reason], 'Stock transfer cancelled');

        return $this->document($actor, $id);
    }


    // ===================================================== receipt from a GRN

    /**
     * Called by the M8b goods receipt acceptance in its transaction (M10-Q6). Returns null when stores are not live (M8b then stocks as
     * before), else order line id => stock_transactions id. {store_id?, lines?: [{order_line_id, bin_id?, batch_no?, mfg_date?, expiry_date?, serials?}]}
     */
    public function receiveGrn(array $actor, array $receipt, array $grnLines, string $acceptedOn, array $input): ?array
    {
        $branch = $actor['branch_id'];
        if (!$this->model->isAvailable() || (int) $this->invSettingsRow($branch)['stores_live'] !== 1) {
            return null;
        }
        $settings = $this->invSettingsRow($branch);
        $store = $this->requireStore($branch, $input['store_id'] ?? $settings['default_store_id']);
        if ((int) $store['can_receive'] !== 1) {
            throw UniversityException::validation(['store_id' => 'Store ' . $store['code'] . ' does not take goods from vendors.']);
        }
        $given = [];
        foreach (is_array($input['lines'] ?? null) ? array_values($input['lines']) : [] as $n => $item) {
            if (is_array($item) && ($ol = self::id($item['order_line_id'] ?? null)) !== null) {
                $given[$ol] = [$n, $item];
            }
        }
        $catalogue = array_filter($grnLines, static fn ($l) => $l['line_kind'] === 'catalogue' && self::dbMilli($l['accepted_quantity']) > 0);
        if ($catalogue === []) {
            return [];
        }
        $costs = $this->model->orderLineCosts(array_map(static fn ($l) => (int) $l['order_line_id'], $catalogue));
        $errors = [];
        $rows = [];
        foreach ($catalogue as $l) {
            $ol = (int) $l['order_line_id'];
            [$n, $item] = $given[$ol] ?? [$ol, []];
            $qty = intdiv(self::dbMilli($l['accepted_quantity']), 1000);
            $c = $costs[$ol];
            $cost = self::mulDiv(self::dbPaise($c['budget_amount']), 100000, self::dbMilli($c['quantity']));
            $part = $this->incomingPart($branch, (int) $actor['id'], (int) $store['id'], ['product_id' => (int) $l['product_id'], 'quantity' => $qty, 'unit_cost' => self::cost4Text($cost)] + $item,
                "stock.lines.$n.", $errors, true, true);
            if ($part !== null) {
                $rows[] = $part['row'] + ['receipt_line_id' => (int) $l['id'], 'order_line_id' => $ol];
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->insertDocument(['fk_branchID' => $branch, 'doc_no' => $this->invNumber($branch, (int) $actor['id'], 'inv_receipt', $acceptedOn), 'doc_type' => 'receipt',
            'doc_date' => $acceptedOn, 'store_id' => (int) $store['id'], 'receipt_id' => (int) $receipt['id'], 'reason' => 'GRN ' . $receipt['grn_no'] . ' against ' . ($receipt['po_no'] ?? 'order'),
            'status' => 'draft', 'created_by' => $actor['id']]);
        $this->writeLines($branch, $id, $rows);
        $doc = $this->model->document($branch, $id);
        $this->recheckSerials($doc);
        $total = $this->poster()->post($actor, $doc);
        $this->model->updateDocument($id, ['status' => 'posted', 'total_value' => $total, 'posted_by' => $actor['id'], 'posted_at' => ($this->now)()]);
        $out = [];
        $byReceiptLine = array_column($rows, 'order_line_id', 'receipt_line_id');
        foreach ($this->model->documentLines($id) as $l) {
            $out[(int) $byReceiptLine[(int) $l['receipt_line_id']]] = (int) $l['stock_transaction_id'];
        }
        $this->log($actor, 'CREATE', $id, [], ['grn' => $receipt['grn_no'], 'store' => $store['code'], 'value' => $total], 'Goods receipt taken into store');

        return $out;
    }
}
