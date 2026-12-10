<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityInventorySupport.php';
require_once __DIR__ . '/UniversityStockMoveService.php';

/**
 * M10 physical verification (design
 * docs/university/E5_M10_Inventory_Stores_Design.html, M10-Q9). The stores
 * officer names a committee (not the store's keepers) and starts the count:
 * book quantities are snapshot and the store is frozen (no movement,
 * STORE_FROZEN) until the count is submitted. Members enter counted
 * quantities per bin, item and batch (blind by default: the book quantity is
 * hidden from them) and tick serials seen; every member signs; on submit the
 * differences become one "count" adjustment sent to M4 uni_inv_adjustment.
 */
class UniversityStockCountService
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
    /** @var object|null */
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

    /** Filters: status, store_id. Stores officer, keepers and members see counts. */
    public function counts(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $where = [];
        if (is_string($filters['status'] ?? null) && $filters['status'] !== '') {
            $where['status'] = $filters['status'];
        }
        if (($v = self::id($filters['store_id'] ?? null)) !== null) {
            $where['store_id'] = $v;
        }

        return array_values(array_map(fn ($c) => $this->present($actor, $c, false), array_filter($this->model->counts($actor['branch_id'], $where), fn ($c) => $this->canSee($actor, $c))));
    }

    public function count(array $actor, int $id): array
    {
        $this->assertReady($actor);

        return $this->present($actor, $this->requireCount($actor, $id), true);
    }

    /** {store_id, members: [staff ids], bin_ids?, product_ids?, blind?, remarks?} Stores officer. */
    public function createCount(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertStoreOfficer($actor);
        $branch = $actor['branch_id'];
        $this->assertLive($branch);
        $store = $this->requireStore($branch, $input['store_id'] ?? null);
        $errors = [];
        $members = $this->membersOf($branch, (int) $store['id'], $input['members'] ?? null, $errors);
        $bins = self::idList($input['bin_ids'] ?? []);
        foreach ($bins as $b) {
            $bin = $this->model->bin($b);
            if ($bin === null || (int) $bin['store_id'] !== (int) $store['id'] || $bin['bin_kind'] === 'transit') {
                $errors['bin_ids'] = 'Bins of this store (not IN-TRANSIT).';
            }
        }
        $products = self::idList($input['product_ids'] ?? []);
        if ($products !== [] && count($this->model->items($branch, ['ids' => $products])) !== count($products)) {
            $errors['product_ids'] = 'Store items only.';
        }
        $remarks = $this->text($input['remarks'] ?? null, 1000, 'remarks', $errors, false, 'Remarks');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $blind = array_key_exists('blind', $input) ? (self::flag($input['blind']) ? 1 : 0) : (int) $this->invSettingsRow($branch)['blind_count'];
        $id = $this->model->transaction(function () use ($actor, $branch, $store, $members, $bins, $products, $blind, $remarks) {
            $id = $this->model->insertCount(['fk_branchID' => $branch, 'count_no' => $this->invNumber($branch, (int) $actor['id'], 'inv_count', ($this->today)()), 'store_id' => (int) $store['id'],
                'scope_bins' => $bins === [] ? null : implode(',', $bins), 'scope_products' => $products === [] ? null : mb_substr(implode(',', $products), 0, 2000), 'blind' => $blind,
                'remarks' => $remarks, 'created_by' => $actor['id']]);
            $this->model->replaceCountMembers($id, $members);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['store' => $store['code'], 'members' => $members], 'Stock count planned');

        return $this->count($actor, $id);
    }

    /** Snapshot of the book and freeze of the store (stores officer). */
    public function startCount(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertStoreOfficer($actor);
        $branch = $actor['branch_id'];
        $this->requireCount($actor, $id);
        $this->model->transaction(function () use ($actor, $branch, $id) {
            $c = $this->model->stockCount($branch, $id, true);
            if ($c['status'] !== 'draft') {
                throw UniversityException::conflict('Only a planned count can start; this one is ' . $c['status'] . '.', 'INVALID_STATUS');
            }
            $this->model->store($branch, (int) $c['store_id'], 'update');
            if (($other = $this->model->countingIn([(int) $c['store_id']])) !== null) {
                throw UniversityException::conflict('Count ' . $other['count_no'] . ' of this store is in progress.', 'COUNT_IN_PROGRESS');
            }
            $bins = self::idList($c['scope_bins'] ?? '');
            $products = self::idList($c['scope_products'] ?? '');
            foreach ($this->model->balances($branch, ['store_id' => (int) $c['store_id']] + ($products === [] ? [] : ['product_ids' => $products])) as $b) {
                if ($b['bin_kind'] === 'transit' || ($bins !== [] && !in_array((int) $b['bin_id'], $bins, true))) {
                    continue;
                }
                $this->model->insertCountLine(['count_id' => $id, 'bin_id' => (int) $b['bin_id'], 'product_id' => (int) $b['product_id'], 'batch_id' => $b['batch_id'] === null ? null : (int) $b['batch_id'],
                    'book_quantity' => (int) $b['quantity'], 'counted_quantity' => $b['tracking'] === 'serial' ? 0 : null]);
            }
            foreach ($this->model->serials(['fk_branchID' => $branch, 'store_id' => (int) $c['store_id'], 'status' => 'in_store']) as $s) {
                if (($bins !== [] && !in_array((int) $s['bin_id'], $bins, true)) || ($products !== [] && !in_array((int) $s['product_id'], $products, true))) {
                    continue;
                }
                $this->model->insertCountSerial($id, (int) $s['id']);
            }
            $this->model->updateCount($id, ['status' => 'counting', 'started_by' => $actor['id'], 'started_at' => ($this->now)()]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'counting'], 'Stock count started: store frozen');

        return $this->count($actor, $id);
    }

    /**
     * {lines?: [{line_id | bin_id + product_id + batch_id?, counted_quantity, remarks?}], serials?: [{serial_no, product_id, seen}]} A member (or the stores
     * officer) records what was counted; an item found where the book shows none gets a new line. Any change clears the signatures.
     */
    public function record(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $this->requireCount($actor, $id);
        $this->model->transaction(function () use ($actor, $branch, $id, $input) {
            $c = $this->model->stockCount($branch, $id, true);
            if ($c['status'] !== 'counting') {
                throw UniversityException::conflict('Counts are recorded only while counting; this one is ' . $c['status'] . '.', 'INVALID_STATUS');
            }
            $this->assertMemberOrOfficer($actor, $id);
            $lines = $this->model->countLines($id);
            $byId = array_column($lines, null, 'id');
            $byPlace = [];
            foreach ($lines as $l) {
                $byPlace[$l['bin_id'] . ':' . $l['product_id'] . ':' . ($l['batch_id'] ?? 0)] = $l;
            }
            $errors = [];
            foreach (is_array($input['lines'] ?? null) ? array_values($input['lines']) : [] as $k => $item) {
                $f = "lines.$k.";
                if (!is_array($item)) {
                    $errors[$f . 'line_id'] = 'Line or place.';
                    continue;
                }
                $raw = $item['counted_quantity'] ?? null;
                $qty = $raw === 0 || $raw === '0' ? 0 : self::qty($raw);
                if ($qty === null) {
                    $errors[$f . 'counted_quantity'] = 'Whole number 0 or more.';
                    continue;
                }
                $remarks = isset($item['remarks']) && is_scalar($item['remarks']) ? mb_substr(trim((string) $item['remarks']), 0, 255) : null;
                $l = isset($item['line_id']) ? ($byId[(int) $item['line_id']] ?? null) : null;
                if ($l === null && !isset($item['line_id'])) {
                    $p = $this->itemOf($branch, (int) $actor['id'], $item['product_id'] ?? null, $f . 'product_id', $errors, false);
                    $bin = $this->binOf((int) $c['store_id'], $item['bin_id'] ?? null, $f . 'bin_id', $errors);
                    if ($p === null || $bin === null) {
                        continue;
                    }
                    if ($p['tracking'] === 'serial') {
                        $errors[$f . 'product_id'] = 'Serial items are counted by ticking serials; extra units are raised as a "found" adjustment.';
                        continue;
                    }
                    $batch = ($item['batch_id'] ?? null) === null || $item['batch_id'] === '' ? null : self::id($item['batch_id']);
                    if ($batch !== null && (($b = $this->model->batch($batch)) === null || (int) $b['product_id'] !== (int) $p['id'])) {
                        $errors[$f . 'batch_id'] = 'Batch of this item.';
                        continue;
                    }
                    $products = self::idList($c['scope_products'] ?? '');
                    $bins = self::idList($c['scope_bins'] ?? '');
                    if (($products !== [] && !in_array((int) $p['id'], $products, true)) || ($bins !== [] && !in_array((int) $bin['id'], $bins, true))) {
                        $errors[$f . 'product_id'] = 'Outside the scope of this count.';
                        continue;
                    }
                    $l = $byPlace[$bin['id'] . ':' . $p['id'] . ':' . ($batch ?? 0)] ?? null;
                    if ($l === null) {
                        $this->model->insertCountLine(['count_id' => $id, 'bin_id' => (int) $bin['id'], 'product_id' => (int) $p['id'], 'batch_id' => $batch, 'book_quantity' => 0,
                            'counted_quantity' => $qty, 'counted_by' => $actor['id'], 'remarks' => $remarks]);
                        continue;
                    }
                }
                if ($l === null) {
                    $errors[$f . 'line_id'] = 'Line of this count.';
                    continue;
                }
                if ($l['tracking'] === 'serial') {
                    $errors[$f . 'line_id'] = 'Serial items are counted by ticking serials.';
                    continue;
                }
                $this->model->updateCountLine((int) $l['id'], ['counted_quantity' => $qty, 'counted_by' => $actor['id'], 'remarks' => $remarks]);
            }
            $book = [];
            foreach ($this->model->countSerials($id) as $s) {
                $book[$s['product_id'] . ':' . $s['serial_no']] = $s;
            }
            foreach (is_array($input['serials'] ?? null) ? array_values($input['serials']) : [] as $k => $item) {
                $key = is_array($item) ? ((int) ($item['product_id'] ?? 0)) . ':' . trim((string) ($item['serial_no'] ?? '')) : '';
                if (!isset($book[$key])) {
                    $errors["serials.$k.serial_no"] = 'Serial not on the book of this count (extra units are raised as a "found" adjustment).';
                    continue;
                }
                $this->model->markCountSerial($id, (int) $book[$key]['serial_id'], self::flag($item['seen'] ?? true));
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            // Serial lines: counted = serials seen in that bin / batch.
            $seen = [];
            foreach ($this->model->countSerials($id) as $s) {
                if ((int) $s['seen'] === 1) {
                    $k = $s['bin_id'] . ':' . $s['product_id'] . ':' . ($s['batch_id'] ?? 0);
                    $seen[$k] = ($seen[$k] ?? 0) + 1;
                }
            }
            foreach ($this->model->countLines($id) as $l) {
                if ($l['tracking'] === 'serial') {
                    $this->model->updateCountLine((int) $l['id'], ['counted_quantity' => $seen[$l['bin_id'] . ':' . $l['product_id'] . ':' . ($l['batch_id'] ?? 0)] ?? 0]);
                }
            }
            $this->model->signCount($id, 0, null);
        });
        $this->log($actor, 'UPDATE', $id, [], ['lines' => count($input['lines'] ?? []), 'serials' => count($input['serials'] ?? [])], 'Stock count recorded');

        return $this->count($actor, $id);
    }

    /** A member agrees with the counts as recorded (every line counted). */
    public function sign(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $this->requireCount($actor, $id);
        $this->model->transaction(function () use ($actor, $branch, $id) {
            $c = $this->model->stockCount($branch, $id, true);
            if ($c['status'] !== 'counting') {
                throw UniversityException::conflict('Only a count in progress can be signed.', 'INVALID_STATUS');
            }
            if (!in_array((int) $actor['id'], array_map(static fn ($m) => (int) $m['staff_id'], $this->model->countMembers($id)), true) || !empty($actor['is_admin'])) {
                throw new UniversityException(403, 'Only members of the counting committee sign.', 'FORBIDDEN');
            }
            $open = array_filter($this->model->countLines($id), static fn ($l) => $l['counted_quantity'] === null);
            if ($open !== []) {
                throw UniversityException::conflict(count($open) . ' line(s) are not counted yet.', 'NOT_COUNTED');
            }
            $this->model->signCount($id, (int) $actor['id'], ($this->now)());
        });
        $this->log($actor, 'UPDATE', $id, [], ['signed' => true], 'Stock count signed');

        return $this->count($actor, $id);
    }

    /** All members signed: the store is unfrozen and the differences go for approval as one adjustment (none: the count is closed). */
    public function submit(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $this->requireCount($actor, $id);
        $this->assertMemberOrOfficer($actor, $id);
        $adjustment = $this->model->transaction(function () use ($actor, $branch, $id) {
            $c = $this->model->stockCount($branch, $id, true);
            if ($c['status'] !== 'counting') {
                throw UniversityException::conflict('Only a count in progress can be submitted; this one is ' . $c['status'] . '.', 'INVALID_STATUS');
            }
            $unsigned = array_filter($this->model->countMembers($id), static fn ($m) => $m['signed_at'] === null);
            if ($unsigned !== []) {
                throw UniversityException::conflict('Waiting for signatures of ' . implode(', ', array_column($unsigned, 'staff_name')) . '.', 'NOT_SIGNED');
            }
            $rows = [];
            $unseen = [];
            foreach ($this->model->countSerials($id) as $s) {
                if ((int) $s['seen'] === 0) {
                    $unseen[$s['bin_id'] . ':' . $s['product_id'] . ':' . ($s['batch_id'] ?? 0)][] = (int) $s['serial_id'];
                }
            }
            foreach ($this->model->countLines($id) as $l) {
                $diff = (int) $l['counted_quantity'] - (int) $l['book_quantity'];
                if ($diff === 0) {
                    continue;
                }
                $p = $this->model->productRow($branch, (int) $l['product_id']);
                $rows[] = ['product_id' => (int) $l['product_id'], 'bin_id' => (int) $l['bin_id'], 'batch_id' => $l['batch_id'] === null ? null : (int) $l['batch_id'], 'quantity' => $diff,
                    'unit_cost' => self::cost4Text($this->currentCost4((int) $l['product_id'], $p)), 'remarks' => 'Book ' . $l['book_quantity'] . ', counted ' . $l['counted_quantity'],
                    'serial_ids' => $l['tracking'] === 'serial' ? ($unseen[$l['bin_id'] . ':' . $l['product_id'] . ':' . ($l['batch_id'] ?? 0)] ?? []) : []];
            }
            if ($rows === []) {
                $this->model->updateCount($id, ['status' => 'closed', 'submitted_by' => $actor['id'], 'submitted_at' => ($this->now)()]);

                return null;
            }
            $moves = new UniversityStockMoveService($this->model, $this->scopes, $this->workflow, $this->audit, $this->today, $this->now);
            $adj = $moves->systemAdjustment($actor, $branch, (int) $c['store_id'], 'count', 'Physical verification ' . $c['count_no'], $rows);
            $this->model->updateCount($id, ['status' => 'submitted', 'submitted_by' => $actor['id'], 'submitted_at' => ($this->now)(), 'adjustment_id' => $adj]);
            $this->submitAdjustmentDocument($actor, $adj);

            return $adj;
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'counting'], ['status' => $adjustment === null ? 'closed' : 'submitted', 'adjustment_id' => $adjustment], 'Stock count submitted');

        return $this->count($actor, $id);
    }

    /** {reason} A planned or running count is dropped (the store is unfrozen). Stores officer. */
    public function cancel(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertStoreOfficer($actor);
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->requireCount($actor, $id);
        $this->model->transaction(function () use ($actor, $id, $reason) {
            $c = $this->model->stockCount($actor['branch_id'], $id, true);
            if (!in_array($c['status'], ['draft', 'counting'], true)) {
                throw UniversityException::conflict('Only a planned or running count can be cancelled.', 'INVALID_STATUS');
            }
            $this->model->updateCount($id, ['status' => 'cancelled', 'cancelled_by' => $actor['id'], 'cancelled_at' => ($this->now)(), 'cancel_reason' => $reason]);
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'cancelled', 'reason' => $reason], 'Stock count cancelled');

        return $this->count($actor, $id);
    }

    /** @return array{filename:string, pdf:string} Count sheet (blind: no book quantity) while counting; variance statement after. */
    public function pdf(array $actor, int $id): array
    {
        $c = $this->count($actor, $id);
        if ($this->pdf === null) {
            throw new RuntimeException('PDF renderer not configured.');
        }
        $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $variance = in_array($c['status'], ['submitted', 'closed'], true);
        $rows = '';
        foreach ($c['lines'] as $l) {
            $rows .= '<tr><td>' . $e($l['bin_code']) . '</td><td>' . $e($l['product_name']) . '</td><td>' . $e($l['batch_no'] ?? '') . '</td>'
                . ($l['book_quantity'] === null ? '' : '<td style="text-align:right">' . $l['book_quantity'] . '</td>') . '<td style="text-align:right">' . ($l['counted_quantity'] ?? '&nbsp;') . '</td>'
                . ($variance ? '<td style="text-align:right">' . ($l['difference'] ?? '') . '</td>' : '') . '</tr>';
        }
        $head = '<tr><th>Bin</th><th>Item</th><th>Batch</th>' . (($c['lines'][0]['book_quantity'] ?? null) === null && $c['lines'] !== [] ? '' : '<th>Book</th>') . '<th>Counted</th>' . ($variance ? '<th>Difference</th>' : '') . '</tr>';
        $sign = implode(' &nbsp; ', array_map(static fn ($m) => $e($m['staff_name']) . ($m['signed_at'] ? ' (signed ' . $e($m['signed_at']) . ')' : ' ____________'), $c['members']));
        $html = '<html><body style="font-family:DejaVu Sans,sans-serif;font-size:11px"><h2 style="margin:0">' . ($variance ? 'Physical Verification: Variance Statement' : 'Physical Verification: Count Sheet') . '</h2>'
            . '<p>No. <b>' . $e($c['count_no']) . '</b> &nbsp; Store ' . $e($c['store_code'] . ' ' . $c['store_name']) . ' &nbsp; Started ' . $e($c['started_at'] ?? '-') . '</p>'
            . '<table border="1" cellspacing="0" cellpadding="4" width="100%">' . $head . $rows . '</table><p style="margin-top:30px">Committee: ' . $sign . '</p></body></html>';

        return ['filename' => preg_replace('/[^A-Za-z0-9_-]+/', '-', $c['count_no']) . ($variance ? '-variance' : '-sheet') . '.pdf', 'pdf' => $this->pdf->render($html)];
    }

    // ------------------------------------------------------------------ helpers

    private function membersOf(int $branch, int $storeId, $input, array &$errors): array
    {
        $ids = self::idList(is_array($input) ? $input : []);
        if ($ids === []) {
            $errors['members'] = 'Name at least one committee member.';

            return [];
        }
        foreach ($ids as $k => $sid) {
            $s = $this->model->staffBasic($branch, $sid);
            if ($s === null || $s['status'] !== 'Active') {
                $errors["members.$k"] = 'Choose active staff.';
            } elseif (in_array($storeId, $this->model->keptStoreIds($branch, $sid, ($this->today)()), true)) {
                $errors["members.$k"] = $s['name'] . ' keeps this store and cannot count it.';
            }
        }

        return $ids;
    }

    private function requireCount(array $actor, int $id): array
    {
        $c = $this->model->stockCount($actor['branch_id'], $id);
        if ($c === null || !$this->canSee($actor, $c)) {
            throw UniversityException::notFound('Stock count not found.');
        }

        return $c;
    }

    private function canSee(array $actor, array $c): bool
    {
        return $this->isStoreOfficer($actor) || $this->isKeeper($actor, (int) $c['store_id']) || $this->isMember($actor, (int) $c['id']);
    }

    private function isMember(array $actor, int $countId): bool
    {
        return empty($actor['is_admin']) && in_array((int) $actor['id'], array_map(static fn ($m) => (int) $m['staff_id'], $this->model->countMembers($countId)), true);
    }

    private function assertMemberOrOfficer(array $actor, int $countId): void
    {
        if (!$this->isStoreOfficer($actor) && !$this->isMember($actor, $countId)) {
            throw new UniversityException(403, 'Only the counting committee or the stores officer can do this.', 'FORBIDDEN');
        }
    }

    private function present(array $actor, array $c, bool $detail): array
    {
        $out = ['id' => (int) $c['id'], 'count_no' => $c['count_no'], 'store_id' => (int) $c['store_id'], 'store_code' => $c['store_code'], 'store_name' => $c['store_name'],
            'scope_bins' => self::idList($c['scope_bins'] ?? ''), 'scope_products' => self::idList($c['scope_products'] ?? ''), 'blind' => (int) $c['blind'] === 1, 'status' => $c['status'],
            'started_at' => $c['started_at'], 'submitted_at' => $c['submitted_at'], 'adjustment_id' => $c['adjustment_id'] === null ? null : (int) $c['adjustment_id'],
            'adjustment_no' => $c['adjustment_no'], 'adjustment_status' => $c['adjustment_status'], 'remarks' => $c['remarks'], 'cancel_reason' => $c['cancel_reason']];
        if ($detail) {
            $hide = (int) $c['blind'] === 1 && $c['status'] === 'counting' && !$this->isStoreOfficer($actor);
            $out['members'] = array_map(static fn ($m) => ['staff_id' => (int) $m['staff_id'], 'staff_name' => $m['staff_name'], 'signed_at' => $m['signed_at']], $this->model->countMembers((int) $c['id']));
            $out['lines'] = array_map(static fn ($l) => ['id' => (int) $l['id'], 'bin_id' => (int) $l['bin_id'], 'bin_code' => $l['bin_code'], 'product_id' => (int) $l['product_id'],
                'product_name' => $l['product_name'], 'unit_name' => $l['unit_name'], 'tracking' => $l['tracking'], 'batch_id' => $l['batch_id'] === null ? null : (int) $l['batch_id'],
                'batch_no' => $l['batch_no'], 'book_quantity' => $hide ? null : (int) $l['book_quantity'], 'counted_quantity' => $l['counted_quantity'] === null ? null : (int) $l['counted_quantity'],
                'difference' => $hide || $l['counted_quantity'] === null ? null : (int) $l['counted_quantity'] - (int) $l['book_quantity'], 'remarks' => $l['remarks']], $this->model->countLines((int) $c['id']));
            $out['serials'] = array_map(static fn ($s) => ['serial_no' => $s['serial_no'], 'product_id' => (int) $s['product_id'], 'product_name' => $s['product_name'], 'seen' => (int) $s['seen'] === 1],
                $this->model->countSerials((int) $c['id']));
        }

        return $out;
    }
}
