<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityPayablesSupport.php';
require_once __DIR__ . '/UniversityStockPoster.php';
require_once __DIR__ . '/UniversityScopeService.php';
require_once __DIR__ . '/UniversityWorkflowService.php';

/**
 * Shared pieces of the M10 store services (design
 * docs/university/E5_M10_Inventory_Stores_Design.html). Expects $this->model
 * (UniversityInventoryModel), $this->scopes, $this->audit, $this->today and
 * $this->now.
 *
 * Who (M10-Q2): the stores officer (administrator or finance_officer) sets up
 * stores and settings and sees everything; store keepers named on a store who
 * hold the M3 position store_keeper move its stock (the administrator may
 * too); staff raise indents for the units in their M3 scope.
 *
 * Quantities are whole numbers (M10-Q3); values integer paise; unit costs
 * integer ten-thousandths of a rupee ("cost4").
 */
trait UniversityInventorySupport
{
    use UniversityPayablesSupport;

    private static array $INV_DEFAULTS = ['stores_live' => '0', 'live_from' => null, 'valuation_method' => null, 'valuation_set_by' => null, 'valuation_set_at' => null,
        'valuation_locked_at' => null, 'allow_negative' => '0', 'default_store_id' => null, 'expiry_warn_days' => '90', 'non_moving_days' => '180', 'blind_count' => '1'];

    /** uni_number_series patterns of the M10 documents. */
    private static array $INV_PATTERNS = ['inv_indent' => 'IND/{FY}/{SEQ5}', 'inv_opening' => 'OPN/{FY}/{SEQ4}', 'inv_receipt' => 'SRV/{FY}/{SEQ5}', 'inv_issue' => 'SIV/{FY}/{SEQ5}',
        'inv_return' => 'SRN/{FY}/{SEQ5}', 'inv_transfer' => 'STO/{FY}/{SEQ5}', 'inv_adjust' => 'ADJ/{FY}/{SEQ4}', 'inv_sync' => 'SYN/{FY}/{SEQ5}', 'inv_count' => 'CNT/{FY}/{SEQ4}'];

    private function invSettingsRow(int $branchId, bool $lock = false): array
    {
        $row = $this->model->invSettings($branchId, $lock);

        return array_intersect_key(($row ?? []) + self::$INV_DEFAULTS, self::$INV_DEFAULTS);
    }

    private function poster(): UniversityStockPoster
    {
        return new UniversityStockPoster($this->model, $this->now, fn (int $branchId, int $actorId, string $key, string $date): string => $this->invNumber($branchId, $actorId, $key, $date));
    }

    // ------------------------------------------------------------------ access

    /** Stores officer: administrator or finance_officer (M10-Q2). */
    private function isStoreOfficer(array $actor): bool
    {
        return $this->isFinance($actor);
    }

    private function assertStoreOfficer(array $actor): void
    {
        if (!$this->isStoreOfficer($actor)) {
            throw new UniversityException(403, 'Only the stores officer (administrator or Finance Officer) can do this.', 'FORBIDDEN');
        }
    }

    /** Administrator, or a keeper named on the store today who holds the position store_keeper. */
    private function isKeeper(array $actor, int $storeId): bool
    {
        if (!empty($actor['is_admin'])) {
            return true;
        }
        $today = ($this->today)();

        return in_array($storeId, $this->model->keptStoreIds($actor['branch_id'], (int) $actor['id'], $today), true)
            && $this->model->holdsPosition($actor['branch_id'], (int) $actor['id'], 'store_keeper', $today);
    }

    private function assertKeeper(array $actor, int $storeId, string $what = 'move stock in this store'): void
    {
        if (!$this->isKeeper($actor, $storeId)) {
            throw new UniversityException(403, 'Only a store keeper of this store can ' . $what . '.', 'FORBIDDEN');
        }
    }

    /** Stores the actor keeps (all for the administrator). */
    private function keptStores(array $actor): array
    {
        if (!empty($actor['is_admin'])) {
            return array_map('intval', array_column($this->model->stores($actor['branch_id']), 'id'));
        }
        if (!$this->model->holdsPosition($actor['branch_id'], (int) $actor['id'], 'store_keeper', ($this->today)())) {
            return [];
        }

        return $this->model->keptStoreIds($actor['branch_id'], (int) $actor['id'], ($this->today)());
    }

    private function assertLive(int $branchId): array
    {
        $s = $this->invSettingsRow($branchId);
        if ((int) $s['stores_live'] !== 1) {
            throw UniversityException::conflict('University stores are not switched on yet. The stores officer switches them on after opening stock.', 'STORES_NOT_LIVE');
        }

        return $s;
    }

    // ----------------------------------------------------------------- lookups

    private function requireStore(int $branchId, $id, string $field = 'store_id', bool $activeOnly = true): array
    {
        $storeId = self::id($id);
        $s = $storeId === null ? null : $this->model->store($branchId, $storeId);
        if ($s === null || ($activeOnly && $s['status'] !== 'active')) {
            throw UniversityException::validation([$field => 'Choose an active store.']);
        }

        return $s;
    }

    private function invYear(int $branchId, string $date): array
    {
        $year = $this->model->yearCovering($branchId, $date);
        if ($year === null) {
            throw UniversityException::conflict('No university financial year covers ' . $date . '. The finance office creates it first.', 'NO_FIN_YEAR');
        }

        return $year;
    }

    private function invNumber(int $branchId, int $actorId, string $key, string $date): string
    {
        $series = $this->model->numberSeries($branchId, $key);
        if ($series === null) {
            $this->model->saveNumberSeries($branchId, $key, ['pattern' => self::$INV_PATTERNS[$key], 'seq_scope' => 'year', 'updated_by' => $actorId]);
        }

        return $this->nextNumber($branchId, $actorId, $key, $this->invYear($branchId, $date));
    }

    /** Product of this branch with its item settings; the settings row is made (tracking none) when $create. */
    private function itemOf(int $branchId, int $actorId, $productId, string $field, array &$errors, bool $create): ?array
    {
        $id = self::id($productId);
        $p = $id === null ? null : $this->model->productRow($branchId, $id);
        if ($p === null) {
            $errors[$field] = 'Choose an item (product) of this institution.';

            return null;
        }
        if ($p['item_id'] === null) {
            if (!$create) {
                $errors[$field] = $p['name'] . ' is not set up as a store item.';

                return null;
            }
            $this->model->insertItem(['product_id' => $id, 'fk_branchID' => $branchId, 'tracking' => 'none', 'created_by' => $actorId]);
            $p = $this->model->productRow($branchId, $id);
        }
        if ($p['item_status'] !== 'active') {
            $errors[$field] = $p['name'] . ' is inactive in the stores.';

            return null;
        }

        return $p;
    }

    /** Bin of the store; transit bins only when $transitOk. */
    private function binOf(int $storeId, $binId, string $field, array &$errors, bool $transitOk = false): ?array
    {
        if ($binId === null || $binId === '') {
            return $this->model->systemBin($storeId, 'general');
        }
        $id = self::id($binId);
        $b = $id === null ? null : $this->model->bin($id);
        if ($b === null || (int) $b['store_id'] !== $storeId || $b['status'] !== 'active' || (!$transitOk && $b['bin_kind'] === 'transit')) {
            $errors[$field] = 'Choose an active bin of this store' . ($transitOk ? '' : ' (not IN-TRANSIT)') . '.';

            return null;
        }

        return $b;
    }

    /** Batch for an incoming line: an existing batch_id of the item, or {batch_no, mfg_date?, expiry_date?} found or made. */
    private function incomingBatch(int $branchId, array $item, array $input, string $prefix, array &$errors): ?int
    {
        if ($item['tracking'] !== 'batch') {
            if (!empty($input['batch_id']) || !empty($input['batch_no'])) {
                $errors[$prefix . 'batch_no'] = $item['name'] . ' is not tracked by batch.';
            }

            return null;
        }
        if (!empty($input['batch_id'])) {
            $b = $this->model->batch((int) self::id($input['batch_id']));
            if ($b === null || (int) $b['product_id'] !== (int) $item['id']) {
                $errors[$prefix . 'batch_id'] = 'Choose a batch of ' . $item['name'] . '.';

                return null;
            }

            return (int) $b['id'];
        }
        $no = $this->text($input['batch_no'] ?? null, 60, $prefix . 'batch_no', $errors, true, 'Batch number');
        $mfg = $this->date($input['mfg_date'] ?? null, $prefix . 'mfg_date', $errors, false, 'Manufacturing date');
        $expiry = $this->date($input['expiry_date'] ?? null, $prefix . 'expiry_date', $errors, (int) $item['expiry_required'] === 1, 'Expiry date');
        if ($no === null) {
            return null;
        }
        if ($mfg !== null && $expiry !== null && $expiry < $mfg) {
            $errors[$prefix . 'expiry_date'] = 'Expiry cannot be before manufacture.';

            return null;
        }
        $b = $this->model->batchByNo((int) $item['id'], $no);
        if ($b !== null) {
            if ($expiry !== null && $b['expiry_date'] !== null && $b['expiry_date'] !== $expiry) {
                $errors[$prefix . 'expiry_date'] = 'Batch ' . $no . ' is already recorded with expiry ' . $b['expiry_date'] . '.';

                return null;
            }

            return (int) $b['id'];
        }
        if (isset($errors[$prefix . 'expiry_date']) || isset($errors[$prefix . 'mfg_date'])) {
            return null;
        }

        return $this->model->insertBatch(['fk_branchID' => $branchId, 'product_id' => (int) $item['id'], 'batch_no' => $no, 'mfg_date' => $mfg, 'expiry_date' => $expiry]);
    }

    /** New serial numbers for an incoming line: exactly $qty distinct, not already known for the item (a written-off serial may come back). @return list<string> */
    private function newSerialNos(array $item, $input, int $qty, string $field, array &$errors): array
    {
        $nos = is_array($input) ? array_values(array_unique(array_filter(array_map(static fn ($s) => is_scalar($s) ? trim((string) $s) : '', $input), static fn ($s) => $s !== '' && mb_strlen($s) <= 80))) : [];
        if (count($nos) !== $qty || (is_array($input) && count($input) !== $qty)) {
            $errors[$field] = 'Give exactly ' . $qty . ' different serial numbers (up to 80 characters each).';

            return [];
        }
        $known = $this->model->serials(['product_id' => (int) $item['id'], 'serial_nos' => $nos]);
        $taken = array_column(array_filter($known, static fn ($s) => in_array($s['status'], ['in_store', 'in_transit', 'issued'], true)), 'serial_no');
        if ($taken !== []) {
            $errors[$field] = 'Already in the books: ' . implode(', ', array_slice($taken, 0, 10)) . '.';

            return [];
        }

        return $nos;
    }

    /** Writes serials for an incoming line (status pending until posted; written-off or pending ones are reused) and links them to the line. */
    private function attachNewSerials(int $branchId, int $lineId, int $productId, ?int $batchId, array $nos): void
    {
        $known = array_column($this->model->serials(['product_id' => $productId, 'serial_nos' => $nos], true), null, 'serial_no');
        $ids = [];
        foreach ($nos as $no) {
            if (isset($known[$no])) {
                $ids[] = (int) $known[$no]['id'];
                continue;
            }
            $ids[] = $this->model->insertSerial(['fk_branchID' => $branchId, 'product_id' => $productId, 'serial_no' => $no, 'batch_id' => $batchId, 'status' => 'pending', 'last_line_id' => $lineId]);
        }
        $this->model->insertLineSerials($lineId, $ids);
    }

    /**
     * Existing serials leaving a place: every one must be of the item and at ($storeId, $binId when given) with $status. Locked.
     * @return list<array> serial rows
     */
    private function placedSerials(int $branchId, array $item, $input, int $storeId, ?int $binId, string $status, string $field, array &$errors): array
    {
        $nos = is_array($input) ? array_values(array_unique(array_filter(array_map(static fn ($s) => is_scalar($s) ? trim((string) $s) : '', $input), static fn ($s) => $s !== ''))) : [];
        if ($nos === [] || count($nos) !== count($input)) {
            $errors[$field] = 'List the serial numbers (each once).';

            return [];
        }
        $rows = $this->model->serials(['fk_branchID' => $branchId, 'product_id' => (int) $item['id'], 'serial_nos' => $nos], true);
        $bad = [];
        $found = array_column($rows, null, 'serial_no');
        foreach ($nos as $no) {
            $s = $found[$no] ?? null;
            if ($s === null || $s['status'] !== $status || (int) $s['store_id'] !== $storeId || ($binId !== null && (int) $s['bin_id'] !== $binId)) {
                $bad[] = $no;
            }
        }
        if ($bad !== []) {
            $errors[$field] = 'Not ' . str_replace('_', ' ', $status) . ' here: ' . implode(', ', array_slice($bad, 0, 10)) . '.';

            return [];
        }

        return array_values(array_map(static fn ($no) => $found[$no], $nos));
    }

    /**
     * Splits an outgoing quantity over the issuable bins and batches of a store: the given bin / batch only when named, else
     * earliest expiry first (FEFO), then GENERAL, then other bins by code. Expired batches are never used (EXPIRED_BATCH when
     * named). Short stock is reported by the poster. @return list<array{bin_id:int, batch_id:?int, quantity:int}>
     */
    private function allocate(int $branchId, int $storeId, array $item, int $qty, ?int $binId, ?int $batchId, string $date, string $field, array &$errors, bool $transitOk = false, bool $allowExpired = false): array
    {
        if ($batchId !== null) {
            $b = $this->model->batch($batchId);
            if ($b === null || (int) $b['product_id'] !== (int) $item['id']) {
                $errors[$field . 'batch_id'] = 'Choose a batch of ' . $item['name'] . '.';

                return [];
            }
            if (!$allowExpired && $b['expiry_date'] !== null && $b['expiry_date'] < $date) {
                throw UniversityException::conflict('Batch ' . $b['batch_no'] . ' of ' . $item['name'] . ' expired on ' . $b['expiry_date'] . '; it can only be written off.', 'EXPIRED_BATCH');
            }
        }
        $filters = ['store_id' => $storeId, 'product_id' => (int) $item['id']] + ($binId !== null ? ['bin_id' => $binId] : []) + ($batchId !== null ? ['batch_id' => $batchId] : []);
        if (!$transitOk) {
            $filters['issuable'] = true;
        }
        $out = [];
        $left = $qty;
        foreach ($this->model->balances($branchId, $filters) as $bal) {
            if ($left === 0) {
                break;
            }
            if ((int) $bal['quantity'] <= 0) {
                continue;
            }
            if (!$allowExpired && $batchId === null && $bal['expiry_date'] !== null && $bal['expiry_date'] < $date) {
                continue;
            }
            $take = min($left, (int) $bal['quantity']);
            $out[] = ['bin_id' => (int) $bal['bin_id'], 'batch_id' => $bal['batch_id'] === null ? null : (int) $bal['batch_id'], 'quantity' => $take];
            $left -= $take;
        }
        if ($left > 0) {
            // Whatever is short goes on the first place asked (or GENERAL) so the poster reports INSUFFICIENT_STOCK with the real figures.
            $place = $binId ?? (int) $this->model->systemBin($storeId, 'general')['id'];
            $merged = false;
            foreach ($out as &$o) {
                if ($o['bin_id'] === $place && $o['batch_id'] === $batchId) {
                    $o['quantity'] += $left;
                    $merged = true;
                }
            }
            unset($o);
            if (!$merged) {
                $out[] = ['bin_id' => $place, 'batch_id' => $batchId, 'quantity' => $left];
            }
        }

        return $out;
    }

    /**
     * One outgoing input line {product_id, quantity, bin_id?, batch_id?, serials?} split into document lines of one bin and batch each.
     * Serial items are placed by their serials (all in this store: in store, or in transit when $transitOk). Errors are collected under $f.
     * @return list<array{product_id:int, bin_id:int, batch_id:?int, quantity:int, serial_ids:list<int>, item:array}>
     */
    private function outgoingParts(int $branchId, int $actorId, int $storeId, $input, string $date, string $f, array &$errors, bool $transitOk = false, bool $allowExpired = false): array
    {
        if (!is_array($input)) {
            $errors[$f . 'product_id'] = 'Each line needs product_id and quantity.';

            return [];
        }
        $item = $this->itemOf($branchId, $actorId, $input['product_id'] ?? null, $f . 'product_id', $errors, false);
        $qty = self::qty($input['quantity'] ?? null);
        if ($qty === null) {
            $errors[$f . 'quantity'] = 'Whole number more than 0.';
        }
        if ($item === null || $qty === null) {
            return [];
        }
        if ($item['tracking'] === 'serial') {
            $rows = $this->placedSerials($branchId, $item, $input['serials'] ?? null, $storeId, null, $transitOk ? 'in_transit' : 'in_store', $f . 'serials', $errors);
            if ($rows === []) {
                return [];
            }
            if (count($rows) !== $qty) {
                $errors[$f . 'serials'] = 'Give exactly ' . $qty . ' serial numbers.';

                return [];
            }
            $parts = [];
            foreach ($rows as $r) {
                $key = $r['bin_id'] . ':' . ($r['batch_id'] ?? 0);
                $parts[$key] ??= ['product_id' => (int) $item['id'], 'bin_id' => (int) $r['bin_id'], 'batch_id' => $r['batch_id'] === null ? null : (int) $r['batch_id'], 'quantity' => 0, 'serial_ids' => [], 'item' => $item];
                $parts[$key]['quantity']++;
                $parts[$key]['serial_ids'][] = (int) $r['id'];
            }

            return array_values($parts);
        }
        $bin = null;
        if (($input['bin_id'] ?? null) !== null && $input['bin_id'] !== '') {
            $bin = $this->binOf($storeId, $input['bin_id'], $f . 'bin_id', $errors, $transitOk);
            if ($bin === null) {
                return [];
            }
        } elseif ($transitOk) {
            $bin = $this->model->systemBin($storeId, 'transit');
        }
        $batchId = ($input['batch_id'] ?? null) === null || $input['batch_id'] === '' ? null : self::id($input['batch_id']);
        if ($batchId !== null && $item['tracking'] !== 'batch') {
            $errors[$f . 'batch_id'] = $item['name'] . ' is not tracked by batch.';

            return [];
        }

        return array_map(static fn ($a) => $a + ['product_id' => (int) $item['id'], 'serial_ids' => [], 'item' => $item],
            $this->allocate($branchId, $storeId, $item, $qty, $bin === null ? null : (int) $bin['id'], $batchId, $date, $f, $errors, $transitOk, $allowExpired));
    }

    /**
     * One incoming input line {product_id, quantity, bin_id?, unit_cost?, batch_id? | batch_no, mfg_date?, expiry_date?, serials?, remarks?}.
     * @return array{row: array, item: array}|null row includes serial_nos
     */
    private function incomingPart(int $branchId, int $actorId, int $storeId, $input, string $f, array &$errors, bool $costRequired, bool $createItem): ?array
    {
        if (!is_array($input)) {
            $errors[$f . 'product_id'] = 'Each line needs product_id and quantity.';

            return null;
        }
        $item = $this->itemOf($branchId, $actorId, $input['product_id'] ?? null, $f . 'product_id', $errors, $createItem);
        $qty = self::qty($input['quantity'] ?? null);
        if ($qty === null) {
            $errors[$f . 'quantity'] = 'Whole number more than 0.';
        }
        $bin = $this->binOf($storeId, $input['bin_id'] ?? null, $f . 'bin_id', $errors);
        $given = ($input['unit_cost'] ?? null) !== null && $input['unit_cost'] !== '';
        $cost = $given ? self::cost4($input['unit_cost']) : null;
        if ($given && $cost === null) {
            $errors[$f . 'unit_cost'] = 'Cost 0 or more, up to 4 decimals.';
        } elseif (!$given && $costRequired) {
            $errors[$f . 'unit_cost'] = 'Unit cost is required.';
        }
        if ($item === null || $qty === null || $bin === null) {
            return null;
        }
        if ($cost === null) {
            $cost = $this->currentCost4((int) $item['id'], $item);
        }
        $batchId = $this->incomingBatch($branchId, $item, $input, $f, $errors);
        $nos = [];
        if ($item['tracking'] === 'serial') {
            $nos = $this->newSerialNos($item, $input['serials'] ?? null, $qty, $f . 'serials', $errors);
        } elseif (!empty($input['serials'])) {
            $errors[$f . 'serials'] = $item['name'] . ' is not tracked by serial number.';
        }

        return ['row' => ['product_id' => (int) $item['id'], 'bin_id' => (int) $bin['id'], 'batch_id' => $batchId, 'quantity' => $qty, 'unit_cost' => self::cost4Text($cost),
            'remarks' => isset($input['remarks']) && is_scalar($input['remarks']) ? mb_substr(trim((string) $input['remarks']), 0, 255) : null, 'serial_nos' => $nos], 'item' => $item];
    }

    /** Cost4 of the item now: moving average over all stores, else last receipt cost, else product.cost_price, else 0. */
    private function currentCost4(int $productId, array $product): int
    {
        $t = $this->model->itemTotals($productId);
        $v = self::dbPaise($t['value']);
        if ((int) $t['quantity'] > 0 && $v >= 0) {
            return self::mulDiv($v, 100, (int) $t['quantity']);
        }
        $last = $this->model->lastUnitCost($productId);
        if ($last !== null) {
            return self::cost4($last) ?? 0;
        }

        return ($product['cost_price'] ?? null) !== null && $product['cost_price'] !== '' ? (self::cost4((string) $product['cost_price']) ?? 0) : 0;
    }

    /** Inserts document lines (numbered from 1) with their serials; incoming serial numbers are written as pending. */
    private function writeLines(int $branchId, int $documentId, array $rows): void
    {
        $n = 0;
        foreach ($rows as $r) {
            $lineId = $this->model->insertDocumentLine(array_intersect_key($r, array_flip(['product_id', 'bin_id', 'to_bin_id', 'batch_id', 'quantity', 'unit_cost', 'indent_line_id', 'source_line_id',
                'receipt_line_id', 'budget_head_id', 'remarks'])) + ['document_id' => $documentId, 'line_no' => ++$n]);
            if (!empty($r['serial_ids'])) {
                $this->model->insertLineSerials($lineId, $r['serial_ids']);
            }
            if (!empty($r['serial_nos'])) {
                $this->attachNewSerials($branchId, $lineId, (int) $r['product_id'], $r['batch_id'] ?? null, $r['serial_nos']);
            }
        }
    }

    /**
     * Before a document approved later is posted: serials of outgoing lines are still in the bin the line takes them from, serials
     * of incoming lines are still not in stock anywhere (SERIAL_MOVED).
     */
    private function recheckSerials(array $doc): void
    {
        $lines = $this->model->documentLines((int) $doc['id']);
        $serials = $this->model->lineSerials(array_map('intval', array_column($lines, 'id')));
        $bad = [];
        foreach ($lines as $l) {
            $ids = array_map(static fn ($s) => (int) $s['id'], $serials[(int) $l['id']] ?? []);
            if ($ids === []) {
                continue;
            }
            $outgoing = (int) $l['quantity'] < 0 || in_array($doc['doc_type'], ['issue', 'transfer'], true);
            foreach ($this->model->serials(['ids' => $ids], true) as $s) {
                $ok = $outgoing ? in_array($s['status'], ['in_store', 'in_transit'], true) && (int) $s['bin_id'] === (int) $l['bin_id']
                    : !in_array($s['status'], ['in_store', 'in_transit', 'issued'], true);
                if (!$ok) {
                    $bad[] = $s['serial_no'];
                }
            }
        }
        if ($bad !== []) {
            throw UniversityException::conflict('These serial numbers have moved since the document was made: ' . implode(', ', array_slice($bad, 0, 10)) . '. Change the document and send it again.', 'SERIAL_MOVED');
        }
    }

    /** Sends an opening or adjustment document into M4 uni_inv_adjustment in the creator's name (or resubmits a returned one). */
    private function submitAdjustmentDocument(array $actor, int $id): void
    {
        if ($this->workflow === null) {
            throw new RuntimeException('Approval engine not configured.');
        }
        $branch = $actor['branch_id'];
        $this->model->transaction(function () use ($actor, $branch, $id) {
            $d = $this->model->document($branch, $id, true);
            if (!in_array($d['status'], ['draft', 'returned'], true)) {
                throw UniversityException::conflict('Only a draft or returned document can be sent; this one is ' . $d['status'] . '.', 'INVALID_STATUS');
            }
            if ($d['doc_type'] === 'opening' && (int) $this->invSettingsRow($branch)['stores_live'] === 1) {
                throw UniversityException::conflict('Stores are live: opening stock can no longer be loaded. Use a "found" adjustment.', 'STORES_LIVE');
            }
            $amount = 0;
            foreach ($this->model->documentLines($id) as $l) {
                $amount += self::mulDiv(abs((int) $l['quantity']), self::cost4((string) ($l['unit_cost'] ?? '0')) ?? 0, 100);
            }
            $store = $this->model->store($branch, (int) $d['store_id']);
            $sender = ['id' => (int) $d['created_by'], 'branch_id' => $branch, 'is_admin' => !empty($actor['is_admin']) && (int) $d['created_by'] === (int) $actor['id'], 'ip' => $actor['ip'] ?? null];
            $this->model->updateDocument($id, ['status' => 'pending']);
            if ($d['status'] === 'returned') {
                $this->workflow->resubmit($sender, (int) $d['workflow_instance_id'], ['amount' => self::rupees($amount)]);
            } else {
                $i = $this->workflow->submit($sender, ['document_type' => 'uni_inv_adjustment', 'document_id' => $id, 'org_unit_id' => (int) $store['org_unit_id'], 'amount' => self::rupees($amount),
                    'document_ref' => mb_substr($d['doc_no'] . ' ' . $d['doc_type'] . ' ' . $store['code'], 0, 60)], true);
                $this->model->updateDocument($id, ['workflow_instance_id' => (int) $i['id']]);
            }
        });
    }

    /** Indent status from what was issued: approved -> partly_issued -> issued (shared with the indent service). */
    private function refreshIndentStatus(int $branch, int $indentId): void
    {
        $n = $this->model->indent($branch, $indentId);
        if ($n === null || !in_array($n['status'], ['approved', 'partly_issued', 'issued'], true)) {
            return;
        }
        $any = false;
        $all = true;
        foreach ($this->model->indentLines($indentId) as $l) {
            $any = $any || (int) $l['issued_quantity'] > 0;
            $all = $all && (int) $l['issued_quantity'] >= (int) ($l['approved_quantity'] ?? $l['quantity']);
        }
        $status = $all ? 'issued' : ($any ? 'partly_issued' : 'approved');
        if ($status !== $n['status']) {
            $this->model->updateIndent($indentId, ['status' => $status]);
        }
    }

    // ------------------------------------------------------------------- input

    private static function qty($value): ?int
    {
        if (is_int($value)) {
            return $value > 0 && $value <= 99999999 ? $value : null;
        }
        if (is_string($value) && preg_match('/^\s*(\d{1,8})(?:\.0+)?\s*$/', $value, $m)) {
            return (int) $m[1] > 0 ? (int) $m[1] : null;
        }
        if (is_float($value) && floor($value) === $value && $value > 0 && $value <= 99999999) {
            return (int) $value;
        }

        return null;
    }

    /** "12.5" -> 125000 (ten-thousandths of a rupee); null when not a non-negative cost with up to 4 decimals. */
    private static function cost4($value): ?int
    {
        $text = is_string($value) ? trim($value) : (is_int($value) ? (string) $value : (is_float($value) ? rtrim(rtrim(sprintf('%.4f', $value), '0'), '.') : ''));
        if (!preg_match('/^(\d{1,10})(?:\.(\d{1,4}))?$/', $text, $m)) {
            return null;
        }

        return (int) $m[1] * 10000 + (int) str_pad($m[2] ?? '', 4, '0');
    }

    private static function cost4Text(int $cost4): string
    {
        return intdiv($cost4, 10000) . '.' . str_pad((string) ($cost4 % 10000), 4, '0', STR_PAD_LEFT);
    }

    private static function flag($v): bool
    {
        return $v === true || $v === 1 || $v === '1' || $v === 'true' || $v === 'yes';
    }

    /** Comma / array list of positive ids. */
    private static function idList($value): array
    {
        if (is_string($value)) {
            $value = $value === '' ? [] : explode(',', $value);
        }

        return is_array($value) ? array_values(array_unique(array_filter(array_map(static fn ($v) => self::id(is_int($v) ? $v : trim((string) $v)), $value)))) : [];
    }

    private function presentLine(array $l, array $serials = []): array
    {
        return ['id' => (int) $l['id'], 'line_no' => (int) $l['line_no'], 'product_id' => (int) $l['product_id'], 'product_name' => $l['product_name'], 'unit_name' => $l['unit_name'],
            'tracking' => $l['tracking'], 'bin_id' => (int) $l['bin_id'], 'bin_code' => $l['bin_code'], 'to_bin_id' => $l['to_bin_id'] === null ? null : (int) $l['to_bin_id'], 'to_bin_code' => $l['to_bin_code'],
            'batch_id' => $l['batch_id'] === null ? null : (int) $l['batch_id'], 'batch_no' => $l['batch_no'], 'expiry_date' => $l['expiry_date'], 'quantity' => (int) $l['quantity'],
            'received_quantity' => $l['received_quantity'] === null ? null : (int) $l['received_quantity'], 'returned_quantity' => (int) $l['returned_quantity'],
            'unit_cost' => $l['unit_cost'], 'value' => $l['value'], 'indent_line_id' => $l['indent_line_id'] === null ? null : (int) $l['indent_line_id'],
            'source_line_id' => $l['source_line_id'] === null ? null : (int) $l['source_line_id'], 'receipt_line_id' => $l['receipt_line_id'] === null ? null : (int) $l['receipt_line_id'],
            'budget_head_id' => $l['budget_head_id'] === null ? null : (int) $l['budget_head_id'], 'budget_head_code' => $l['budget_head_code'],
            'stock_transaction_id' => $l['stock_transaction_id'] === null ? null : (int) $l['stock_transaction_id'], 'remarks' => $l['remarks'],
            'serials' => array_map(static fn ($s) => $s['serial_no'], $serials), 'serials_received' => array_values(array_map(static fn ($s) => $s['serial_no'], array_filter($serials, static fn ($s) => (string) $s['received'] === '1')))];
    }

    private function presentDocument(array $d, bool $withLines): array
    {
        $out = ['id' => (int) $d['id'], 'doc_no' => $d['doc_no'], 'doc_type' => $d['doc_type'], 'doc_date' => $d['doc_date'], 'status' => $d['status'],
            'store_id' => (int) $d['store_id'], 'store_code' => $d['store_code'], 'store_name' => $d['store_name'],
            'to_store_id' => $d['to_store_id'] === null ? null : (int) $d['to_store_id'], 'to_store_code' => $d['to_store_code'], 'to_store_name' => $d['to_store_name'],
            'org_unit_id' => $d['org_unit_id'] === null ? null : (int) $d['org_unit_id'], 'org_unit_name' => $d['org_unit_name'],
            'staff_id' => $d['staff_id'] === null ? null : (int) $d['staff_id'], 'staff_name' => $d['staff_id'] === null ? null : $d['staff_name'],
            'indent_id' => $d['indent_id'] === null ? null : (int) $d['indent_id'], 'indent_no' => $d['indent_no'], 'issue_id' => $d['issue_id'] === null ? null : (int) $d['issue_id'], 'issue_no' => $d['issue_no'],
            'transfer_id' => $d['transfer_id'] === null ? null : (int) $d['transfer_id'], 'transfer_no' => $d['transfer_no'], 'receipt_id' => $d['receipt_id'] === null ? null : (int) $d['receipt_id'], 'grn_no' => $d['grn_no'],
            'adjust_kind' => $d['adjust_kind'], 'direct' => (int) $d['direct'] === 1, 'reason' => $d['reason'], 'total_value' => $d['total_value'],
            'workflow_instance_id' => $d['workflow_instance_id'] === null ? null : (int) $d['workflow_instance_id'], 'posted_at' => $d['posted_at'], 'received_at' => $d['received_at'],
            'acknowledged_at' => $d['acknowledged_at'], 'acknowledged_by' => $d['acknowledged_by'] === null ? null : (int) $d['acknowledged_by'], 'cancelled_at' => $d['cancelled_at'],
            'cancel_reason' => $d['cancel_reason'], 'created_by' => (int) $d['created_by'], 'created_at' => $d['created_at']];
        if ($withLines) {
            $lines = $this->model->documentLines((int) $d['id']);
            $serials = $this->model->lineSerials(array_map('intval', array_column($lines, 'id')));
            $out['lines'] = array_map(fn ($l) => $this->presentLine($l, $serials[(int) $l['id']] ?? []), $lines);
        }

        return $out;
    }

    /** Document of this branch, or 404. */
    private function requireDocument(array $actor, int $id, array $types, bool $lock = false): array
    {
        $d = $this->model->document($actor['branch_id'], $id, $lock);
        if ($d === null || !in_array($d['doc_type'], $types, true)) {
            throw UniversityException::notFound('Stock document not found.');
        }

        return $d;
    }

    /** Keepers of either store, the stores officer, or staff whose scope covers the document's unit. */
    private function canSeeDocument(array $actor, array $d): bool
    {
        if ($this->isStoreOfficer($actor) || $this->isKeeper($actor, (int) $d['store_id']) || ($d['to_store_id'] !== null && $this->isKeeper($actor, (int) $d['to_store_id']))) {
            return true;
        }

        return $d['org_unit_id'] !== null && in_array((int) $d['org_unit_id'], $this->scopeUnits($actor), true);
    }
}
