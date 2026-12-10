<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityException.php';

/**
 * The only writer of the M10 stock ledger, balances and FIFO layers
 * (design docs/university/E5_M10_Inventory_Stores_Design.html, M10-Q4, Q5).
 * Runs inside the caller's transaction, after the caller locked and checked
 * the document.
 *
 * Order of locks, always the same so movements never deadlock: the stores
 * (shared; a count start takes its store exclusively), the products (in id
 * order, as the old Stock Issue and Student Sale do), then the balance rows of
 * those products.
 *
 * Valuation: weighted average = one moving average per item over every store:
 * after stock comes in at a cost, every bin of the item is brought to its
 * quantity x the new average by quantity-0 "revaluation" ledger rows, so stock
 * always leaves a bin at the item's average (an emptied bin gives up exactly
 * its value); FIFO = cost layers per bin, item and batch, oldest first, a move
 * between bins carrying its layers.
 * Values are integer paise, unit costs integer ten-thousandths of a rupee.
 *
 * Every movement that changes the total of an item (opening above what the
 * product already shows, receipt, issue, return, adjustment) also writes one
 * approved stock_transactions row and product.quantity (M10-Q1); transfers do
 * not. When stores are live, the difference the old screens made between
 * product.quantity and the store balances is first written to the default
 * store as a legacy sync document.
 */
final class UniversityStockPoster
{
    private $model;
    /** @var callable */
    private $now;
    /** @var callable(int $branchId, int $actorId, string $key, string $date): string */
    private $number;

    private array $settings = [];
    private array $shortages = [];
    /** @var array<int, int> product id => product.quantity as this transaction left it */
    private array $productQty = [];

    public function __construct($model, callable $now, callable $number)
    {
        $this->model = $model;
        $this->now = $now;
        $this->number = $number;
    }

    /**
     * Posts the document. $step: post (opening, receipt, issue, return, adjustment), dispatch / receive / cancel (transfer).
     * Returns the value moved in rupees (signed for adjustments, absolute otherwise).
     */
    public function post(array $actor, array $doc, string $step = 'post'): string
    {
        $branchId = (int) $doc['fk_branchID'];
        $this->settings = $this->model->invSettings($branchId) ?? [];
        if (empty($this->settings['valuation_method'])) {
            throw UniversityException::conflict('Choose the valuation method (weighted average or FIFO) in the store settings first.', 'VALUATION_NOT_SET');
        }
        $stores = array_filter([(int) $doc['store_id'], (int) ($doc['to_store_id'] ?? 0)]);
        $this->model->lockStoresShared($stores);
        if (($c = $this->model->countingIn($stores)) !== null) {
            throw UniversityException::conflict('Store ' . $c['store_code'] . ' is being counted (' . $c['count_no'] . '); no stock can move until the count is submitted.', 'STORE_FROZEN');
        }
        $lines = $this->model->documentLines((int) $doc['id']);
        $serials = $this->model->lineSerials(array_map('intval', array_column($lines, 'id')));
        $locked = $this->model->lockProducts(array_column($lines, 'product_id'));
        foreach ($locked as $id => $p) {
            $this->productQty[$id] = (int) $p['quantity'];
        }
        if ((int) ($this->settings['stores_live'] ?? 0) === 1 && $doc['doc_type'] !== 'opening') {
            $this->sync($actor, $branchId, array_keys($locked), (string) $doc['doc_date']);
        }
        $this->shortages = [];
        $total = 0;
        foreach ($lines as $l) {
            $total += $this->postLine($actor, $doc, $l, $serials[(int) $l['id']] ?? [], $step);
        }
        if ($this->shortages !== []) {
            throw new UniversityException(409, 'Not enough stock: ' . implode('; ', array_slice($this->shortages, 0, 20)) . '.', 'INSUFFICIENT_STOCK');
        }
        if (empty($this->settings['valuation_locked_at'])) {
            $this->model->saveInvSettings($branchId, ['valuation_locked_at' => ($this->now)()]);
        }

        return self::rupees($doc['doc_type'] === 'adjustment' ? $total : abs($total));
    }

    /** Legacy sync on its own (switching stores on, "sync now"): locks the products, then syncs. Runs inside the caller's transaction. */
    public function syncItems(array $actor, int $branchId, array $productIds, string $date): ?int
    {
        $this->settings = $this->model->invSettings($branchId) ?? [];
        $this->model->lockStoresShared([(int) $this->settings['default_store_id']]);
        foreach ($this->model->lockProducts($productIds) as $id => $p) {
            $this->productQty[$id] = (int) $p['quantity'];
        }

        return $this->sync($actor, $branchId, $productIds, $date);
    }

    /**
     * Brings the store balances of these items back to product.quantity (M10-Q1): the difference goes in or out of the default store's
     * GENERAL bin on one legacy sync document. Only items set up in M10 are synced. Products must already be locked.
     */
    public function sync(array $actor, int $branchId, array $productIds, string $date): ?int
    {
        $diffs = [];
        foreach ($productIds as $pid) {
            $p = $this->model->productRow($branchId, (int) $pid);
            if ($p === null || $p['item_id'] === null) {
                continue;
            }
            $qty = $this->productQty[(int) $pid] ?? (int) $p['quantity'];
            $diff = $qty - $this->model->itemTotals((int) $pid)['quantity'];
            if ($diff !== 0) {
                $diffs[(int) $pid] = [$diff, $p];
            }
        }
        if ($diffs === []) {
            return null;
        }
        $storeId = (int) $this->settings['default_store_id'];
        $bin = $this->model->systemBin($storeId, 'general');
        $now = ($this->now)();
        $docId = $this->model->insertDocument(['fk_branchID' => $branchId, 'doc_no' => ($this->number)($branchId, (int) $actor['id'], 'inv_sync', $date), 'doc_type' => 'legacy_sync',
            'doc_date' => $date, 'store_id' => $storeId, 'reason' => 'Changes made by the existing store screens (Student Sale, Stock Issue, Stock Return, product edit)',
            'status' => 'posted', 'posted_by' => $actor['id'], 'posted_at' => $now, 'created_by' => $actor['id']]);
        $doc = ['id' => $docId, 'fk_branchID' => $branchId, 'doc_date' => $date, 'doc_type' => 'legacy_sync', 'doc_no' => ''];
        $n = 0;
        $total = 0;
        foreach ($diffs as $pid => [$diff, $p]) {
            $lineId = $this->model->insertDocumentLine(['document_id' => $docId, 'line_no' => ++$n, 'product_id' => $pid, 'bin_id' => (int) $bin['id'], 'quantity' => $diff]);
            $line = ['id' => $lineId, 'product_id' => $pid, 'product_name' => $p['name'], 'tracking' => 'none', 'batch_id' => null];
            if ($diff > 0) {
                $cost = $this->currentCost($pid, $p);
                $value = self::mulDiv($diff, $cost, 100);
                $this->inflow($actor, $doc, $line, $storeId, (int) $bin['id'], null, $diff, $value, 'legacy_sync');
            } else {
                $value = -$this->outflow($actor, $doc, $line, $storeId, (int) $bin['id'], null, -$diff, 'legacy_sync', true);
            }
            $this->model->updateDocumentLine($lineId, ['value' => self::rupees($value), 'unit_cost' => self::cost4Text(self::mulDiv(abs($value), 100, abs($diff)))]);
            $total += $value;
        }
        $this->model->updateDocument($docId, ['total_value' => self::rupees($total)]);

        return $docId;
    }

    // ------------------------------------------------------------------ lines

    /** Returns the signed value of the line (in +, out -; transfers: the value moved). */
    private function postLine(array $actor, array $doc, array $l, array $serials, string $step): int
    {
        $branch = (int) $doc['fk_branchID'];
        $pid = (int) $l['product_id'];
        $qty = (int) $l['quantity'];
        $batch = $l['batch_id'] === null ? null : (int) $l['batch_id'];
        $store = (int) $doc['store_id'];
        $serialIds = array_map(static fn ($s) => (int) $s['id'], $serials);
        $ref = (string) $doc['doc_no'];
        $date = (string) $doc['doc_date'];
        $set = [];
        switch ($doc['doc_type']) {
            case 'opening':
            case 'receipt':
                $cost = self::cost4Of((string) $l['unit_cost']);
                $value = self::mulDiv($qty, $cost, 100);
                $this->inflow($actor, $doc, $l, $store, (int) $l['bin_id'], $batch, $qty, $value, $doc['doc_type']);
                $unallocated = $doc['doc_type'] === 'opening' ? max(0, $this->productQty[$pid] - ($this->model->itemTotals($pid)['quantity'] - $qty)) : 0;
                $add = $qty - min($qty, $unallocated);
                if ($add > 0 && $l['stock_transaction_id'] === null) {
                    $set['stock_transaction_id'] = $this->model->stockIn($pid, $add, $date, $ref, 'University store ' . $doc['doc_type'] . ' ' . $ref);
                    $this->productQty[$pid] += $add;
                }
                $this->placeSerials($serialIds, 'in_store', $store, (int) $l['bin_id'], (int) $l['id']);
                break;
            case 'return':
                $src = $this->model->documentLine((int) $l['source_line_id']);
                $srcQty = (int) $src['quantity'];
                $srcValue = self::paise((string) $src['value']);
                $done = self::paise($this->model->returnedValue((int) $src['id']));
                $value = (int) $src['returned_quantity'] + $qty >= $srcQty ? $srcValue - $done : self::mulDiv($qty, $srcValue, $srcQty);
                $this->inflow($actor, $doc, $l, $store, (int) $l['bin_id'], $batch, $qty, max(0, $value), 'return');
                $this->model->addReturned((int) $src['id'], $qty);
                $set['stock_transaction_id'] = $this->model->stockIn($pid, $qty, $date, $ref, 'University store return ' . $ref);
                $this->productQty[$pid] += $qty;
                $this->placeSerials($serialIds, 'in_store', $store, (int) $l['bin_id'], (int) $l['id']);
                break;
            case 'adjustment':
                if ($qty > 0) {
                    $cost = self::cost4Of((string) $l['unit_cost']);
                    $value = self::mulDiv($qty, $cost, 100);
                    $this->inflow($actor, $doc, $l, $store, (int) $l['bin_id'], $batch, $qty, $value, 'adjustment');
                    $set['stock_transaction_id'] = $this->model->stockIn($pid, $qty, $date, $ref, 'University store adjustment ' . $ref);
                    $this->productQty[$pid] += $qty;
                    $this->placeSerials($serialIds, 'in_store', $store, (int) $l['bin_id'], (int) $l['id']);
                } else {
                    $value = -$this->outflow($actor, $doc, $l, $store, (int) $l['bin_id'], $batch, -$qty, 'adjustment', false);
                    $set['stock_transaction_id'] = $this->model->stockOut($pid, -$qty, $date, $ref, 'University store adjustment ' . $ref);
                    $this->productQty[$pid] += $qty;
                    $this->model->updateSerials($serialIds, ['status' => 'written_off', 'store_id' => null, 'bin_id' => null, 'last_line_id' => (int) $l['id']]);
                }
                break;
            case 'issue':
                $value = -$this->outflow($actor, $doc, $l, $store, (int) $l['bin_id'], $batch, $qty, 'issue', false);
                $set['stock_transaction_id'] = $this->model->stockOut($pid, $qty, $date, $ref, 'University store issue ' . $ref . ' to ' . ($doc['org_unit_name'] ?? 'unit'));
                $this->productQty[$pid] -= $qty;
                $this->model->updateSerials($serialIds, ['status' => 'issued', 'store_id' => null, 'bin_id' => null, 'last_line_id' => (int) $l['id']]);
                break;
            case 'transfer':
                $to = (int) $doc['to_store_id'];
                $transit = (int) $this->model->systemBin($to, 'transit')['id'];
                if ($step === 'dispatch') {
                    $value = $this->move($actor, $doc, $l, [$store, (int) $l['bin_id']], [$to, $transit], $batch, $qty, 'transfer_out', 'transit_in');
                    $this->placeSerials($serialIds, 'in_transit', $to, $transit, (int) $l['id']);
                } elseif ($step === 'receive') {
                    $got = (int) $l['received_quantity'];
                    $value = $got > 0 ? $this->move($actor, $doc, $l, [$to, $transit], [$to, (int) $l['to_bin_id']], $batch, $got, 'transit_out', 'transfer_in') : 0;
                    $this->placeSerials(array_map(static fn ($s) => (int) $s['id'], array_filter($serials, static fn ($s) => (string) $s['received'] === '1')), 'in_store', $to, (int) $l['to_bin_id'], (int) $l['id']);

                    return $value;
                } else {
                    $value = $this->move($actor, $doc, $l, [$to, $transit], [$store, (int) $l['bin_id']], $batch, $qty, 'transit_out', 'transit_back');
                    $this->placeSerials($serialIds, 'in_store', $store, (int) $l['bin_id'], (int) $l['id']);

                    return $value;
                }
                break;
            default:
                throw new RuntimeException('Unknown stock document type ' . $doc['doc_type']);
        }
        $set['value'] = self::rupees($doc['doc_type'] === 'adjustment' ? $value : abs($value));
        $set['unit_cost'] = self::cost4Text(self::mulDiv(abs($value), 100, abs($qty)));
        $this->model->updateDocumentLine((int) $l['id'], $set);

        return $value;
    }

    private function placeSerials(array $ids, string $status, int $storeId, int $binId, int $lineId): void
    {
        $this->model->updateSerials($ids, ['status' => $status, 'store_id' => $storeId, 'bin_id' => $binId, 'last_line_id' => $lineId]);
    }

    // --------------------------------------------------------------- movements

    /** Stock in at a value (paise). FIFO: a new layer, less what fills a negative balance. */
    private function inflow(array $actor, array $doc, array $l, int $storeId, int $binId, ?int $batchId, int $qty, int $value, string $kind): void
    {
        $branch = (int) $doc['fk_branchID'];
        $pid = (int) $l['product_id'];
        $bal = $this->model->lockBalance($branch, $storeId, $binId, $pid, $batchId);
        $ledgerId = $this->ledger($actor, $doc, $l, $storeId, $binId, $batchId, $qty, $value, $kind);
        $this->model->changeBalance((int) $bal['id'], $qty, self::rupees($value), ($this->now)());
        if (!$this->fifo()) {
            if (!in_array($kind, ['transit_in', 'transfer_in', 'transit_back'], true)) {
                $this->revalue($actor, $doc, $l, $pid);
            }
        } else {
            $covered = min($qty, max(0, -(int) $bal['quantity']));
            $left = $qty - $covered;
            if ($left > 0) {
                $this->model->insertLayer(['store_id' => $storeId, 'bin_id' => $binId, 'product_id' => $pid, 'batch_id' => $batchId, 'ledger_id' => $ledgerId, 'quantity_in' => $qty,
                    'quantity_left' => $left, 'value_left' => self::rupees(self::mulDiv($value, $left, $qty)), 'unit_cost' => self::cost4Text(self::mulDiv($value, 100, $qty))]);
            }
        }
    }

    /** Stock out; returns the value taken (paise, positive). Shortages are collected and reported together. */
    private function outflow(array $actor, array $doc, array $l, int $storeId, int $binId, ?int $batchId, int $qty, string $kind, bool $force): int
    {
        $total = 0;
        foreach ($this->take($doc, $l, $storeId, $binId, $batchId, $qty, $force) as [$q, $v]) {
            $this->ledger($actor, $doc, $l, $storeId, $binId, $batchId, -$q, -$v, $kind);
            $total += $v;
        }

        return $total;
    }

    /** Moves stock between two bins (other store or transit) at the value it leaves with; returns that value. */
    private function move(array $actor, array $doc, array $l, array $from, array $to, ?int $batchId, int $qty, string $outKind, string $inKind): int
    {
        $total = 0;
        foreach ($this->take($doc, $l, $from[0], $from[1], $batchId, $qty, false) as [$q, $v]) {
            $this->ledger($actor, $doc, $l, $from[0], $from[1], $batchId, -$q, -$v, $outKind);
            $this->inflow($actor, $doc, $l, $to[0], $to[1], $batchId, $q, $v, $inKind);
            $total += $v;
        }

        return $total;
    }

    /**
     * Takes $qty from a bin: checks the balance, values the outflow and changes the balance. @return list<array{int,int}> chunks
     * [quantity, value paise] (FIFO: one per layer used; weighted average: one).
     */
    private function take(array $doc, array $l, int $storeId, int $binId, ?int $batchId, int $qty, bool $force): array
    {
        $branch = (int) $doc['fk_branchID'];
        $pid = (int) $l['product_id'];
        $bal = $this->model->lockBalance($branch, $storeId, $binId, $pid, $batchId);
        $have = (int) $bal['quantity'];
        $haveValue = self::paise((string) $bal['value']);
        $negativeOk = $force || ((int) ($this->settings['allow_negative'] ?? 0) === 1 && !$this->fifo() && ($l['tracking'] ?? 'none') === 'none');
        if ($have < $qty && !$negativeOk) {
            $this->shortages[] = $l['product_name'] . ($batchId !== null ? ' batch ' . ($l['batch_no'] ?? $batchId) : '') . ' in ' . ($l['bin_code'] ?? 'bin ' . $binId)
                . ': asked ' . $qty . ', available ' . max(0, $have);

            return [[$qty, 0]];
        }
        $chunks = [];
        if ($this->fifo()) {
            $left = $qty;
            foreach ($this->model->openLayers($binId, $pid, $batchId) as $layer) {
                if ($left === 0) {
                    break;
                }
                $lq = (int) $layer['quantity_left'];
                $lv = self::paise((string) $layer['value_left']);
                $t = min($left, $lq);
                $v = $t === $lq ? $lv : self::mulDiv($t, $lv, $lq);
                $this->model->updateLayer((int) $layer['id'], $lq - $t, self::rupees($lv - $v));
                $chunks[] = [$t, $v];
                $left -= $t;
            }
            if ($left > 0) {
                $chunks[] = [$left, self::mulDiv($left, $this->lastCost($pid), 100)];
            }
        } else {
            // Every bin holds quantity x the item's average (revalue()), so its own value per unit is the average.
            if ($have > 0 && $haveValue >= 0) {
                $v = $qty >= $have ? $haveValue + ($qty > $have ? self::mulDiv($qty - $have, $haveValue, $have) : 0) : self::mulDiv($qty, $haveValue, $have);
            } else {
                $totals = $this->model->itemTotals($pid);
                $tq = (int) $totals['quantity'];
                $tv = self::paise((string) $totals['value']);
                $v = $tq > 0 && $tv >= 0 ? self::mulDiv($qty, $tv, $tq) : self::mulDiv($qty, $this->lastCost($pid), 100);
            }
            $chunks[] = [$qty, max(0, $v)];
        }
        $taken = array_sum(array_column($chunks, 1));
        $this->model->changeBalance((int) $bal['id'], -$qty, self::rupees(-$taken), ($this->now)());

        return $chunks;
    }

    /**
     * Weighted average (M10-Q5): after stock came in, brings every bin of the item to quantity x (total value / total quantity), the rounding
     * remainder on the bin holding the most, by quantity-0 revaluation rows on the line that changed the average.
     */
    private function revalue(array $actor, array $doc, array $l, int $pid): void
    {
        $rows = $this->model->lockItemBalances($pid);
        $tq = 0;
        $tv = 0;
        foreach ($rows as $b) {
            $tq += (int) $b['quantity'];
            $tv += self::paise((string) $b['value']);
        }
        if ($tq <= 0 || $tv < 0) {
            return;
        }
        $targets = [];
        $sum = 0;
        $big = null;
        foreach ($rows as $k => $b) {
            $q = (int) $b['quantity'];
            $targets[$k] = $q === 0 ? 0 : self::mulDiv($q, $tv, $tq);
            $sum += $targets[$k];
            if ($q > 0 && ($big === null || $q > (int) $rows[$big]['quantity'])) {
                $big = $k;
            }
        }
        $targets[$big] += $tv - $sum;
        foreach ($rows as $k => $b) {
            $diff = $targets[$k] - self::paise((string) $b['value']);
            if ($diff !== 0) {
                $this->ledger($actor, $doc, $l, (int) $b['store_id'], (int) $b['bin_id'], $b['batch_id'] === null ? null : (int) $b['batch_id'], 0, $diff, 'revaluation');
                $this->model->changeBalance((int) $b['id'], 0, self::rupees($diff), ($this->now)());
            }
        }
    }

    private function ledger(array $actor, array $doc, array $l, int $storeId, int $binId, ?int $batchId, int $qty, int $value, string $kind): int
    {
        return $this->model->insertLedger(['fk_branchID' => (int) $doc['fk_branchID'], 'store_id' => $storeId, 'bin_id' => $binId, 'product_id' => (int) $l['product_id'], 'batch_id' => $batchId,
            'entry_kind' => $kind, 'quantity' => $qty, 'unit_cost' => self::cost4Text($qty === 0 ? 0 : self::mulDiv(abs($value), 100, abs($qty))), 'value' => self::rupees($value),
            'document_id' => (int) $doc['id'], 'line_id' => (int) $l['id'], 'entry_date' => $doc['doc_date'], 'created_by' => (int) $actor['id']]);
    }

    // ------------------------------------------------------------------ costs

    private function fifo(): bool
    {
        return ($this->settings['valuation_method'] ?? '') === 'fifo';
    }

    /** Cost4 used when nothing is in stock to value from: last receipt cost of the item, else 0. */
    private function lastCost(int $productId): int
    {
        $c = $this->model->lastUnitCost($productId);

        return $c === null ? 0 : self::cost4Of($c);
    }

    /** Cost4 of stock found by the legacy sync: the moving average, else the last cost, else product.cost_price. */
    private function currentCost(int $productId, array $product): int
    {
        if (!$this->fifo()) {
            $t = $this->model->itemTotals($productId);
            $v = self::paise((string) $t['value']);
            if ((int) $t['quantity'] > 0 && $v >= 0) {
                return self::mulDiv($v, 100, (int) $t['quantity']);
            }
        }
        $last = $this->model->lastUnitCost($productId);
        if ($last !== null) {
            return self::cost4Of($last);
        }

        return $product['cost_price'] !== null && $product['cost_price'] !== '' ? self::cost4Of((string) $product['cost_price']) : 0;
    }

    // ------------------------------------------------------------------ math

    /** round(a * b / c), half away from zero, c > 0. */
    private static function mulDiv(int $a, int $b, int $c): int
    {
        $neg = ($a < 0) !== ($b < 0);
        $a = abs($a);
        $b = abs($b);
        $q = intdiv($a, $c);
        $r = $a % $c;
        $v = $q * $b + intdiv(2 * $r * $b + $c, 2 * $c);

        return $neg ? -$v : $v;
    }

    private static function paise(string $value): int
    {
        $neg = str_starts_with($value, '-');
        [$whole, $fraction] = array_pad(explode('.', ltrim($value, '-'), 2), 2, '');
        $v = (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');

        return $neg ? -$v : $v;
    }

    /** DECIMAL unit cost -> ten-thousandths of a rupee. */
    private static function cost4Of(string $value): int
    {
        [$whole, $fraction] = array_pad(explode('.', ltrim($value, '-'), 2), 2, '');

        return (int) $whole * 10000 + (int) str_pad(substr($fraction, 0, 4), 4, '0');
    }

    private static function rupees(int $paise): string
    {
        $sign = $paise < 0 ? '-' : '';
        $paise = abs($paise);

        return $sign . intdiv($paise, 100) . '.' . str_pad((string) ($paise % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function cost4Text(int $cost4): string
    {
        return intdiv($cost4, 10000) . '.' . str_pad((string) ($cost4 % 10000), 4, '0', STR_PAD_LEFT);
    }
}
