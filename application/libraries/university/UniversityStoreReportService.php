<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityInventorySupport.php';
require_once __DIR__ . '/UniversityRequisitionService.php';

/**
 * M10 reports (design docs/university/E5_M10_Inventory_Stores_Design.html,
 * M10-Q4, Q10): stock on hand and value, item ledger, movement summary,
 * consumption by unit and budget head, expiry, non-moving items, in transit,
 * serials, count variances, reorder (with "make requisition" into an M8a
 * draft) and the consistency check.
 *
 * Readers: the stores officer sees every store; a keeper sees the stores they
 * keep; consumption is also open to staff for the units in their scope.
 */
class UniversityStoreReportService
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

    public function __construct($model, ?UniversityScopeService $scopes, ?UniversityWorkflowService $workflow = null, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->workflow = $workflow;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->control = new UniversityBudgetControl($model, null, $audit, $this->today, $this->now, $scopes);
    }

    /** Stores the actor may report on, narrowed to $storeId when given (403 when not theirs). */
    private function readableStores(array $actor, $storeId = null): array
    {
        $all = $this->isStoreOfficer($actor) ? array_map('intval', array_column($this->model->stores($actor['branch_id']), 'id')) : $this->keptStores($actor);
        if ($all === [] && !$this->isStoreOfficer($actor)) {
            throw new UniversityException(403, 'Store reports are for the stores officer and store keepers.', 'FORBIDDEN');
        }
        if ($storeId !== null && $storeId !== '') {
            $id = self::id($storeId);
            if ($id === null || !in_array($id, $all, true)) {
                throw new UniversityException(403, 'You do not keep this store.', 'FORBIDDEN');
            }

            return [$id];
        }

        return $all === [] ? [0] : $all;
    }

    /** Filters: store_id, product_id, bin_id, group (bin | item | store), format (csv). */
    public function stockOnHand(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $stores = $this->readableStores($actor, $filters['store_id'] ?? null);
        $where = ['store_ids' => $stores];
        foreach (['product_id', 'bin_id'] as $key) {
            if (($v = self::id($filters[$key] ?? null)) !== null) {
                $where[$key] = $v;
            }
        }
        $group = in_array($filters['group'] ?? 'bin', ['bin', 'item', 'store'], true) ? ($filters['group'] ?? 'bin') : 'bin';
        $rows = [];
        $total = 0;
        foreach ($this->model->balances($actor['branch_id'], $where) as $b) {
            $key = $group === 'bin' ? $b['id'] : ($group === 'item' ? $b['store_id'] . ':' . $b['product_id'] : (string) $b['store_id']);
            $rows[$key] ??= ['store_id' => (int) $b['store_id'], 'store_code' => $b['store_code'], 'store_name' => $b['store_name']] + ($group === 'store' ? ['items' => 0] : ['product_id' => (int) $b['product_id'],
                'product_name' => $b['product_name'], 'unit_name' => $b['unit_name'], 'tracking' => $b['tracking']]) + ($group === 'bin' ? ['bin_id' => (int) $b['bin_id'], 'bin_code' => $b['bin_code'],
                'in_transit' => $b['bin_kind'] === 'transit', 'batch_id' => $b['batch_id'] === null ? null : (int) $b['batch_id'], 'batch_no' => $b['batch_no'], 'expiry_date' => $b['expiry_date']] : [])
                + ['quantity' => 0, 'value' => 0];
            $rows[$key]['quantity'] += (int) $b['quantity'];
            $rows[$key]['value'] += self::dbPaise($b['value']);
            if ($group === 'store') {
                $rows[$key]['items']++;
            }
            $total += self::dbPaise($b['value']);
        }
        $rows = array_values(array_map(static function ($r) {
            $r['value'] = self::rupees($r['value']);
            if (isset($r['product_id'])) {
                $r['unit_cost'] = $r['quantity'] > 0 ? self::cost4Text(self::mulDiv(max(0, self::dbPaise($r['value'])), 100, $r['quantity'])) : null;
            }

            return $r;
        }, $rows));
        if (($filters['format'] ?? '') === 'csv') {
            return $this->csv('stock-on-hand-' . ($this->today)() . '.csv', $rows);
        }

        return ['as_on' => ($this->today)(), 'valuation_method' => $this->invSettingsRow($actor['branch_id'])['valuation_method'], 'group' => $group, 'rows' => $rows, 'total_value' => self::rupees($total)];
    }

    /** {product_id, store_id?, from?, to?, format?} Every ledger row with the running quantity and value. */
    public function itemLedger(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $pid = self::id($filters['product_id'] ?? null);
        if ($pid === null || $this->model->productRow($actor['branch_id'], $pid) === null) {
            throw UniversityException::validation(['product_id' => 'Choose an item.']);
        }
        $stores = $this->readableStores($actor, $filters['store_id'] ?? null);
        [$from, $to] = $this->period($filters);
        $openQ = 0;
        $openV = 0;
        foreach ($this->model->ledgerOpening($actor['branch_id'], $from, ['product_id' => $pid]) as $o) {
            if (in_array((int) $o['store_id'], $stores, true)) {
                $openQ += (int) $o['quantity'];
                $openV += self::dbPaise($o['value']);
            }
        }
        $q = $openQ;
        $v = $openV;
        $rows = [];
        foreach ($this->model->ledgerRows($actor['branch_id'], ['product_id' => $pid, 'from' => $from, 'to' => $to]) as $g) {
            if (!in_array((int) $g['store_id'], $stores, true)) {
                continue;
            }
            $q += (int) $g['quantity'];
            $v += self::dbPaise($g['value']);
            $rows[] = ['id' => (int) $g['id'], 'entry_date' => $g['entry_date'], 'doc_no' => $g['doc_no'], 'doc_type' => $g['doc_type'], 'document_id' => (int) $g['document_id'], 'entry_kind' => $g['entry_kind'],
                'store_code' => $g['store_code'], 'bin_code' => $g['bin_code'], 'batch_no' => $g['batch_no'], 'quantity' => (int) $g['quantity'], 'unit_cost' => $g['unit_cost'], 'value' => $g['value'],
                'balance_quantity' => $q, 'balance_value' => self::rupees($v)];
        }
        if (($filters['format'] ?? '') === 'csv') {
            return $this->csv('item-ledger-' . $pid . '.csv', $rows);
        }

        return ['product_id' => $pid, 'from' => $from, 'to' => $to, 'opening_quantity' => $openQ, 'opening_value' => self::rupees($openV), 'rows' => $rows, 'closing_quantity' => $q, 'closing_value' => self::rupees($v)];
    }

    /** {from?, to?, store_id?, product_id?} Per store and item: opening, receipts (opening stock, GRN, found, legacy), issues, returns, transfers in / out, write-offs, closing. */
    public function movementSummary(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $stores = $this->readableStores($actor, $filters['store_id'] ?? null);
        [$from, $to] = $this->period($filters);
        $extra = ($pid = self::id($filters['product_id'] ?? null)) !== null ? ['product_id' => $pid] : [];
        $cols = ['received' => ['opening', 'receipt'], 'issued' => ['issue'], 'returned' => ['return'], 'transfer_in' => ['transfer_in', 'transit_back'], 'transfer_out' => ['transfer_out'],
            'transit' => ['transit_in', 'transit_out'], 'adjusted' => ['adjustment'], 'legacy' => ['legacy_sync'], 'revalued' => ['revaluation']];
        $rows = [];
        $blank = static fn () => array_fill_keys(['opening', 'received', 'issued', 'returned', 'transfer_in', 'transfer_out', 'transit', 'adjusted', 'legacy', 'revalued', 'closing'], ['quantity' => 0, 'value' => 0]);
        foreach ($this->model->ledgerOpening($actor['branch_id'], $from, $extra) as $o) {
            if (in_array((int) $o['store_id'], $stores, true)) {
                $k = $o['store_id'] . ':' . $o['product_id'];
                $rows[$k] ??= ['store_id' => (int) $o['store_id'], 'product_id' => (int) $o['product_id']] + $blank();
                $rows[$k]['opening'] = ['quantity' => (int) $o['quantity'], 'value' => self::dbPaise($o['value'])];
            }
        }
        foreach ($this->model->ledgerMovement($actor['branch_id'], $from, $to, $extra) as $m) {
            if (!in_array((int) $m['store_id'], $stores, true)) {
                continue;
            }
            $k = $m['store_id'] . ':' . $m['product_id'];
            $rows[$k] ??= ['store_id' => (int) $m['store_id'], 'product_id' => (int) $m['product_id']] + $blank();
            foreach ($cols as $col => $kinds) {
                if (in_array($m['entry_kind'], $kinds, true)) {
                    $rows[$k][$col]['quantity'] += (int) $m['quantity'];
                    $rows[$k][$col]['value'] += self::dbPaise($m['value']);
                }
            }
        }
        $names = array_column($this->model->items($actor['branch_id']), 'product_name', 'product_id');
        $codes = array_column($this->model->stores($actor['branch_id']), 'code', 'id');
        $out = [];
        foreach ($rows as $r) {
            foreach (array_keys($cols) as $col) {
                $r['closing']['quantity'] += $r[$col]['quantity'];
                $r['closing']['value'] += $r[$col]['value'];
            }
            $r['closing']['quantity'] += $r['opening']['quantity'];
            $r['closing']['value'] += $r['opening']['value'];
            foreach (['opening', 'closing', ...array_keys($cols)] as $col) {
                $r[$col]['value'] = self::rupees($r[$col]['value']);
            }
            $out[] = ['store_code' => $codes[$r['store_id']] ?? null, 'product_name' => $names[$r['product_id']] ?? null] + $r;
        }

        return ['from' => $from, 'to' => $to, 'rows' => $out];
    }

    /** {from?, to?, org_unit_id?, store_id?, format?} Issued less returned, by unit, budget head and item. */
    public function consumption(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        [$from, $to] = $this->period($filters);
        $where = [];
        if (($u = self::id($filters['org_unit_id'] ?? null)) !== null) {
            $where['org_unit_id'] = $u;
        }
        if (($s = self::id($filters['store_id'] ?? null)) !== null) {
            $where['store_id'] = $s;
        }
        $officer = $this->isStoreOfficer($actor);
        $scope = $officer ? [] : $this->scopeUnits($actor);
        if (!$officer && $scope === []) {
            throw new UniversityException(403, 'Consumption is for the stores officer and staff of the units.', 'FORBIDDEN');
        }
        $rows = [];
        $total = 0;
        foreach ($this->model->consumption($actor['branch_id'], $from, $to, $where) as $r) {
            if (!$officer && !in_array((int) $r['org_unit_id'], $scope, true)) {
                continue;
            }
            $rows[] = ['org_unit_id' => (int) $r['org_unit_id'], 'org_unit_name' => $r['org_unit_name'], 'budget_head_id' => $r['budget_head_id'] === null ? null : (int) $r['budget_head_id'],
                'budget_head_code' => $r['budget_head_code'], 'budget_head_name' => $r['budget_head_name'], 'product_id' => (int) $r['product_id'], 'product_name' => $r['product_name'],
                'quantity' => (int) $r['quantity'], 'value' => self::rupees(self::dbPaise($r['value']))];
            $total += self::dbPaise($r['value']);
        }
        if (($filters['format'] ?? '') === 'csv') {
            return $this->csv('consumption-' . $from . '-' . $to . '.csv', $rows);
        }

        return ['from' => $from, 'to' => $to, 'rows' => $rows, 'total_value' => self::rupees($total)];
    }

    /** {days?, store_id?} Batches in stock already expired or expiring within the days (setting expiry_warn_days). */
    public function expiry(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $stores = $this->readableStores($actor, $filters['store_id'] ?? null);
        $days = self::qty($filters['days'] ?? null) ?? (int) $this->invSettingsRow($actor['branch_id'])['expiry_warn_days'];
        $today = ($this->today)();
        $until = date('Y-m-d', strtotime($today . ' +' . $days . ' days'));
        $rows = [];
        foreach ($this->model->balances($actor['branch_id'], ['store_ids' => $stores]) as $b) {
            if ($b['expiry_date'] === null || $b['expiry_date'] > $until || (int) $b['quantity'] <= 0) {
                continue;
            }
            $rows[] = ['store_code' => $b['store_code'], 'bin_code' => $b['bin_code'], 'product_id' => (int) $b['product_id'], 'product_name' => $b['product_name'], 'batch_id' => (int) $b['batch_id'],
                'batch_no' => $b['batch_no'], 'expiry_date' => $b['expiry_date'], 'expired' => $b['expiry_date'] < $today, 'quantity' => (int) $b['quantity'], 'value' => $b['value']];
        }
        usort($rows, static fn ($a, $b) => strcmp($a['expiry_date'], $b['expiry_date']));

        return ['as_on' => $today, 'days' => $days, 'rows' => $rows];
    }

    /** {days?, store_id?} Items in stock with no issue or transfer out for the days (setting non_moving_days). */
    public function nonMoving(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $stores = $this->readableStores($actor, $filters['store_id'] ?? null);
        $days = self::qty($filters['days'] ?? null) ?? (int) $this->invSettingsRow($actor['branch_id'])['non_moving_days'];
        $since = date('Y-m-d', strtotime(($this->today)() . ' -' . $days . ' days'));
        $last = $this->model->lastIssues($actor['branch_id']);
        $rows = [];
        foreach ($this->stockOnHand($actor, ['group' => 'item'] + (isset($filters['store_id']) ? ['store_id' => $filters['store_id']] : []))['rows'] as $r) {
            if (!in_array($r['store_id'], $stores, true) || $r['quantity'] <= 0) {
                continue;
            }
            $l = $last[$r['store_id'] . ':' . $r['product_id']] ?? null;
            if ($l === null || $l < $since) {
                $rows[] = $r + ['last_issue_date' => $l];
            }
        }

        return ['days' => $days, 'since' => $since, 'rows' => $rows];
    }

    /** Transfers dispatched and not yet received. */
    public function inTransit(array $actor): array
    {
        $this->assertReady($actor);
        $stores = $this->readableStores($actor);

        return array_values(array_map(fn ($d) => $this->presentDocument($d, true), $this->model->documents($actor['branch_id'], ['doc_type' => 'transfer', 'status' => 'dispatched', 'store_any' => $stores])));
    }

    /** {product_id?, store_id?, status?, q?} Serials and where each is; with serial_id: its history. */
    public function serials(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $this->readableStores($actor);
        $where = ['fk_branchID' => $actor['branch_id']];
        foreach (['product_id', 'store_id'] as $key) {
            if (($v = self::id($filters[$key] ?? null)) !== null) {
                $where[$key] = $v;
            }
        }
        if (in_array($filters['status'] ?? '', ['pending', 'in_store', 'in_transit', 'issued', 'written_off'], true)) {
            $where['status'] = $filters['status'];
        }
        if (is_string($filters['q'] ?? null) && $filters['q'] !== '') {
            $where['q'] = $filters['q'];
        }
        $rows = $this->model->serials($where);
        $withHistory = count($rows) === 1 || self::id($filters['serial_id'] ?? null) !== null;

        return array_map(fn ($s) => ['id' => (int) $s['id'], 'product_id' => (int) $s['product_id'], 'product_name' => $s['product_name'], 'serial_no' => $s['serial_no'], 'batch_no' => $s['batch_no'],
            'status' => $s['status'], 'store_code' => $s['store_code'], 'bin_code' => $s['bin_code']] + ($withHistory ? ['history' => $this->model->serialHistory((int) $s['id'])] : []), $rows);
    }

    /** {from?, to?, store_id?} Lines with a difference of submitted / closed counts. */
    public function countVariances(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $stores = $this->readableStores($actor, $filters['store_id'] ?? null);
        [$from, $to] = $this->period($filters);
        $out = [];
        foreach ($this->model->counts($actor['branch_id']) as $c) {
            if (!in_array((int) $c['store_id'], $stores, true) || !in_array($c['status'], ['submitted', 'closed'], true) || substr((string) $c['submitted_at'], 0, 10) < $from || substr((string) $c['submitted_at'], 0, 10) > $to) {
                continue;
            }
            foreach ($this->model->countLines((int) $c['id']) as $l) {
                $diff = (int) $l['counted_quantity'] - (int) $l['book_quantity'];
                if ($diff !== 0) {
                    $out[] = ['count_no' => $c['count_no'], 'store_code' => $c['store_code'], 'submitted_at' => $c['submitted_at'], 'adjustment_no' => $c['adjustment_no'], 'adjustment_status' => $c['adjustment_status'],
                        'bin_code' => $l['bin_code'], 'product_name' => $l['product_name'], 'batch_no' => $l['batch_no'], 'book_quantity' => (int) $l['book_quantity'], 'counted_quantity' => (int) $l['counted_quantity'], 'difference' => $diff];
                }
            }
        }

        return ['from' => $from, 'to' => $to, 'rows' => $out];
    }

    // ----------------------------------------------------------------- reorder

    /** {store_id?} Items at or below the reorder level: on hand (incoming transfers counted), on order (open purchase orders), suggested quantity. */
    public function reorder(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $stores = $this->readableStores($actor, $filters['store_id'] ?? null);
        $rules = array_filter($this->model->reorderRules($actor['branch_id']), static fn ($r) => in_array((int) $r['store_id'], $stores, true));
        $onOrder = $this->model->onOrder(array_values(array_unique(array_map(static fn ($r) => (int) $r['product_id'], $rules))));
        $out = [];
        foreach ($rules as $r) {
            $have = 0;
            foreach ($this->model->balances($actor['branch_id'], ['store_id' => (int) $r['store_id'], 'product_id' => (int) $r['product_id']]) as $b) {
                $have += (int) $b['quantity'];
            }
            if ($have > (int) $r['reorder_level']) {
                continue;
            }
            $ordered = $onOrder[(int) $r['product_id']] ?? 0;
            $target = $r['max_quantity'] === null ? (int) $r['reorder_level'] + (int) $r['reorder_quantity'] : (int) $r['max_quantity'];
            $suggest = max(0, max((int) $r['reorder_quantity'], $target - $have) - $ordered);
            $out[] = ['rule_id' => (int) $r['id'], 'store_id' => (int) $r['store_id'], 'store_code' => $r['store_code'], 'org_unit_id' => (int) $r['org_unit_id'], 'product_id' => (int) $r['product_id'],
                'product_name' => $r['product_name'], 'on_hand' => $have, 'min_quantity' => (int) $r['min_quantity'], 'reorder_level' => (int) $r['reorder_level'], 'below_minimum' => $have < (int) $r['min_quantity'],
                'on_order' => $ordered, 'suggested_quantity' => $suggest];
        }

        return $out;
    }

    /**
     * {store_id, fund_id, budget_head_id?, purpose?, lines?: [{product_id, quantity}]} One M8a requisition draft for the store's unit with the given lines
     * (default: every suggestion of the reorder report for the store), at the current cost; head from the line, else the item's default, else budget_head_id.
     */
    public function makeRequisition(array $actor, array $input, UniversityRequisitionService $requisitions): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $store = $this->requireStore($branch, $input['store_id'] ?? null);
        $this->readableStores($actor, (string) $store['id']);
        $lines = $input['lines'] ?? null;
        if (!is_array($lines) || $lines === []) {
            $lines = array_map(static fn ($r) => ['product_id' => $r['product_id'], 'quantity' => $r['suggested_quantity']],
                array_filter($this->reorder($actor, ['store_id' => (string) $store['id']]), static fn ($r) => $r['suggested_quantity'] > 0));
        }
        if ($lines === []) {
            throw UniversityException::conflict('Nothing in this store is at its reorder level.', 'NOTHING_TO_ORDER');
        }
        $errors = [];
        $req = [];
        foreach (array_values($lines) as $n => $l) {
            $f = "lines.$n.";
            $p = $this->itemOf($branch, (int) $actor['id'], is_array($l) ? ($l['product_id'] ?? null) : null, $f . 'product_id', $errors, false);
            $qty = is_array($l) ? self::qty($l['quantity'] ?? null) : null;
            if ($qty === null) {
                $errors[$f . 'quantity'] = 'Whole number more than 0.';
            }
            if ($p === null || $qty === null) {
                continue;
            }
            $head = $p['budget_head_id'] ?? ($input['budget_head_id'] ?? null);
            if ($head === null) {
                $errors[$f . 'budget_head_id'] = 'Give budget_head_id (the item has no default head).';
                continue;
            }
            $rate = $this->currentCost4((int) $p['id'], $p);
            $req[] = ['line_kind' => 'catalogue', 'product_id' => (int) $p['id'], 'quantity' => (string) $qty, 'estimated_rate' => self::rupees(intdiv($rate + 50, 100)),
                'budget_head_id' => (int) $head, 'fund_id' => $input['fund_id'] ?? null];
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $r = $requisitions->createRequisition($actor, ['org_unit_id' => (int) $store['org_unit_id'], 'purpose' => is_string($input['purpose'] ?? null) && $input['purpose'] !== '' ? $input['purpose'] : 'Reorder for store ' . $store['code'],
            'delivery_location' => $store['code'] . ' ' . $store['name'], 'lines' => $req]);
        $this->log($actor, 'CREATE', (int) $r['id'], [], ['store' => $store['code'], 'lines' => count($req)], 'Requisition drafted from reorder');

        return $r;
    }

    // ------------------------------------------------------------- consistency

    /**
     * Ledger = balances per bin, item and batch; FIFO layers = balances; serials in a place = balance of serial items; no negative balance; and per item
     * product.quantity against the stores (a difference is what the existing screens changed since the last movement: synced on the next one).
     */
    public function consistency(array $actor): array
    {
        $this->assertReady($actor);
        $this->assertStoreOfficer($actor);
        $branch = $actor['branch_id'];
        $balances = [];
        foreach ($this->model->allBalances($branch) as $b) {
            $balances[$b['bin_id'] . ':' . $b['product_id'] . ':' . $b['batch_key']] = $b;
        }
        $problems = [];
        $ledger = [];
        foreach ($this->model->ledgerSums($branch) as $g) {
            $k = $g['bin_id'] . ':' . $g['product_id'] . ':' . $g['batch_key'];
            $ledger[$k] = true;
            $b = $balances[$k] ?? ['quantity' => 0, 'value' => '0'];
            if ((int) $g['quantity'] !== (int) $b['quantity'] || self::dbPaise($g['value']) !== self::dbPaise($b['value'])) {
                $problems[] = ['check' => 'ledger_vs_balance', 'place' => $k, 'ledger' => [(int) $g['quantity'], $g['value']], 'balance' => [(int) $b['quantity'], $b['value']]];
            }
        }
        foreach ($balances as $k => $b) {
            if (!isset($ledger[$k]) && ((int) $b['quantity'] !== 0 || self::dbPaise($b['value']) !== 0)) {
                $problems[] = ['check' => 'balance_without_ledger', 'place' => $k, 'balance' => [(int) $b['quantity'], $b['value']]];
            }
        }
        $fifo = $this->invSettingsRow($branch)['valuation_method'] === 'fifo';
        if ($fifo) {
            $layers = [];
            foreach ($this->model->layerSums($branch) as $l) {
                $layers[$l['bin_id'] . ':' . $l['product_id'] . ':' . $l['batch_key']] = $l;
            }
            foreach ($balances as $k => $b) {
                if ((int) $b['quantity'] < 0) {
                    continue;
                }
                $l = $layers[$k] ?? ['quantity' => 0, 'value' => '0'];
                if ((int) $l['quantity'] !== (int) $b['quantity'] || self::dbPaise($l['value']) !== self::dbPaise($b['value'])) {
                    $problems[] = ['check' => 'layers_vs_balance', 'place' => $k, 'layers' => [(int) $l['quantity'], $l['value']], 'balance' => [(int) $b['quantity'], $b['value']]];
                }
            }
        }
        $serialItems = array_map('intval', array_column($this->model->items($branch, ['tracking' => 'serial']), 'product_id'));
        $places = [];
        foreach ($this->model->serialPlaces($branch) as $s) {
            $places[$s['bin_id'] . ':' . $s['product_id'] . ':' . $s['batch_key']] = (int) $s['n'];
        }
        foreach ($balances as $k => $b) {
            if (in_array((int) $b['product_id'], $serialItems, true) && ($places[$k] ?? 0) !== (int) $b['quantity']) {
                $problems[] = ['check' => 'serials_vs_balance', 'place' => $k, 'serials' => $places[$k] ?? 0, 'balance' => (int) $b['quantity']];
            }
        }
        $negative = array_values(array_map(static fn ($b) => ['place' => $b['bin_id'] . ':' . $b['product_id'] . ':' . $b['batch_key'], 'quantity' => (int) $b['quantity']],
            array_filter($balances, static fn ($b) => (int) $b['quantity'] < 0)));
        $legacy = array_values(array_map(static fn ($r) => ['product_id' => (int) $r['product_id'], 'product_name' => $r['product_name'], 'product_quantity' => (int) $r['product_quantity'],
            'store_quantity' => (int) $r['store_quantity']], array_filter($this->model->productVsStores($branch), static fn ($r) => (int) $r['product_quantity'] !== (int) $r['store_quantity'])));

        return ['consistent' => $problems === [] && $negative === [], 'problems' => $problems, 'negative_balances' => $negative, 'legacy_differences' => $legacy];
    }

    // ------------------------------------------------------------------ helpers

    /** @return array{0:string, 1:string} from (default first day of the financial year or month) .. to (default today). */
    private function period(array $filters): array
    {
        $errors = [];
        $to = $this->date($filters['to'] ?? ($this->today)(), 'to', $errors, true, 'To');
        $from = $this->date($filters['from'] ?? substr(($this->today)(), 0, 8) . '01', 'from', $errors, true, 'From');
        if ($errors === [] && $from > $to) {
            $errors['from'] = 'From must not be after to.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return [$from, $to];
    }

    private function csv(string $filename, array $rows): array
    {
        $h = fopen('php://temp', 'r+');
        if ($rows !== []) {
            fputcsv($h, array_keys($rows[0]));
            foreach ($rows as $r) {
                fputcsv($h, array_map(static fn ($v) => is_bool($v) ? ($v ? '1' : '0') : (is_array($v) ? json_encode($v) : $v), $r));
            }
        }
        rewind($h);
        $content = (string) stream_get_contents($h);
        fclose($h);

        return ['csv' => $content, 'filename' => $filename];
    }
}
