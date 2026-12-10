<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityPayablesSupport.php';
require_once __DIR__ . '/UniversityScopeService.php';

/**
 * Goods receipts, inspection and service acceptance (module M8b; tenant
 * migration 20261209_016; design docs/university/E5_M8b_Receipt_Invoice_Payment_Design.html,
 * M8b-Q1..Q3, Q9).
 *
 * Goods: the store or purchase office records a receipt (GRN) against one
 * approved order — vendor challan, quantity received per goods / catalogue
 * line (no more than ordered, plus the tolerance setting, less what was
 * accepted or is waiting on other receipts) — and names the inspectors (the
 * receiver cannot be the only one). A named inspector records accepted and
 * rejected quantity per line; every inspector then signs; the store accepts
 * the receipt, when accepted catalogue items go into the existing store (one
 * approved stock_transactions IN row with the GRN number, product.quantity
 * added) and the order status moves on. Catalogue quantities are whole
 * numbers because the store keeps whole numbers. Rejected goods are marked
 * returned to the vendor.
 *
 * Services: the requesting unit (staff whose scope covers it, e.g. the HOD)
 * accepts service lines by quantity on a service acceptance certificate,
 * which counts as the receipt.
 *
 * The purchase office can short-close an order when the rest will never
 * come: the budget of what was not accepted goes back (UniversityPayablesSupport).
 */
class UniversityReceiptService
{
    use UniversityPayablesSupport;

    private const MAX_INSPECTORS = 10;

    private string $auditModule = 'UniversityProcurement';
    private $model;
    private ?UniversityScopeService $scopes;
    private UniversityBudgetControl $control;
    private ?string $fileRoot = null;
    /** @var object|null renderer with render(string $html): string */
    private $pdf;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;
    /** @var callable|null M10 (stores live): takes the accepted goods into a store; returns order line id => stock_transactions id, or null when stores are off */
    private $stockHook;
    /** @var callable|null M11 (assets live): queues capital lines for asset registration; returns the order line ids taken (kept out of stock) */
    private $assetHook;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $audit = null, ?callable $today = null, ?callable $now = null, $pdf = null, ?callable $stockHook = null,
        ?callable $assetHook = null)
    {
        $this->stockHook = $stockHook;
        $this->assetHook = $assetHook;
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->pdf = $pdf;
        $this->control = new UniversityBudgetControl($model, null, $audit, $this->today, $this->now, $scopes);
    }

    // ------------------------------------------------------------------ reads

    /** Filters: order_id, status, receipt_kind, q. */
    public function receipts(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $where = [];
        foreach (['status', 'receipt_kind', 'q'] as $key) {
            if (is_string($filters[$key] ?? null) && trim($filters[$key]) !== '') {
                $where[$key] = mb_substr(trim($filters[$key]), 0, 60);
            }
        }
        if (($v = self::id($filters['order_id'] ?? null)) !== null) {
            $where['order_id'] = $v;
        }
        if (!$this->isStore($actor) && !$this->isFinance($actor)) {
            // Others see what they inspect and the service acceptances of their units.
            $mine = array_filter($this->model->receipts($actor['branch_id'], $where), fn ($r) => $this->canSee($actor, $r));

            return array_values(array_map(fn ($r) => $this->present($r, false), $mine));
        }

        return array_map(fn ($r) => $this->present($r, false), $this->model->receipts($actor['branch_id'], $where));
    }

    public function receipt(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $r = $this->requireReceipt($actor['branch_id'], $id);
        if (!$this->isStore($actor) && !$this->isFinance($actor) && !$this->canSee($actor, $r)) {
            throw UniversityException::notFound('Receipt not found.');
        }

        return $this->present($r, true);
    }

    /** {order_id} Lines of an approved order with what is ordered, accepted, waiting on receipts and still to receive. */
    public function receivable(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $orderId = self::id($filters['order_id'] ?? null);
        $o = $orderId === null ? null : $this->model->order($actor['branch_id'], $orderId);
        if ($o === null) {
            throw UniversityException::notFound('Purchase order not found.');
        }
        $service = false;
        foreach ($this->model->orderLines($orderId) as $l) {
            $service = $service || $l['line_kind'] === 'service';
        }
        if (!$this->isStore($actor) && !$this->isFinance($actor) && !($service && $this->coversServiceUnits($actor, $orderId))) {
            throw new UniversityException(403, 'You cannot receive against this order.', 'FORBIDDEN');
        }
        $tolerance = self::paise($this->settingsRow($actor['branch_id'])['receipt_tolerance_pct']);
        $closed = $this->model->closure($orderId);
        $lines = [];
        foreach ($this->orderQuantities($orderId) as $q) {
            $l = $q['line'];
            $left = $closed !== null ? 0 : max(0, $q['ordered'] + self::mulDiv($q['ordered'], $tolerance, 10000) - $q['accepted'] - $q['pending']);
            $lines[] = ['order_line_id' => (int) $l['id'], 'line_no' => (int) $l['line_no'], 'line_kind' => $l['line_kind'], 'product_id' => $l['product_id'] === null ? null : (int) $l['product_id'],
                'description' => $l['description'], 'unit_name' => $l['unit_name'], 'whole_numbers' => $l['line_kind'] === 'catalogue', 'ordered' => self::qtyText($q['ordered']),
                'accepted' => self::qtyText($q['accepted']), 'waiting_inspection' => self::qtyText($q['pending']), 'can_receive' => self::qtyText($left),
                'units' => array_values(array_unique(array_column($l['sources'], 'org_unit_name')))];
        }

        return ['order_id' => $orderId, 'po_no' => $o['po_no'], 'vendor_name' => $o['vendor_name'], 'status' => $o['status'], 'short_closed' => $closed !== null,
            'receipt_tolerance_pct' => $this->settingsRow($actor['branch_id'])['receipt_tolerance_pct'], 'lines' => $lines];
    }

    // ------------------------------------------------------------------ goods

    /** {order_id, challan_no?, challan_date?, received_on?, remarks?, inspectors: [staff ids], lines: [{order_line_id, received_quantity}]} */
    public function createReceipt(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertStore($actor);
        $branch = $actor['branch_id'];
        $orderId = self::id($input['order_id'] ?? null);
        if ($orderId === null) {
            throw UniversityException::validation(['order_id' => 'Choose the purchase order.']);
        }
        $header = $this->headerFields($input, null);
        $inspectors = $this->inspectorIds($actor, $input['inspectors'] ?? null);
        $id = $this->model->transaction(function () use ($actor, $branch, $orderId, $header, $inspectors, $input) {
            $o = $this->lockReceivableOrder($branch, $orderId);
            $year = $this->model->yearCovering($branch, $header['received_on']);
            if ($year === null) {
                throw UniversityException::conflict('No financial year covers ' . $header['received_on'] . '.', 'NO_FIN_YEAR');
            }
            $lines = $this->goodsLines($branch, $o, $input['lines'] ?? null, 0);
            $id = $this->model->insertReceipt($header + ['fk_branchID' => $branch, 'order_id' => $orderId, 'receipt_kind' => 'goods', 'received_by' => $actor['id'],
                'grn_no' => $this->nextNumber($branch, (int) $actor['id'], 'proc_receipt', $year)]);
            $this->model->replaceReceiptLines($id, $lines);
            $this->model->replaceInspectors($id, $inspectors);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $header + ['order_id' => $orderId, 'inspectors' => $inspectors], 'Goods received');

        return $this->receipt($actor, $id);
    }

    /** Same fields as create (except order_id) while the receipt is a draft; results recorded are cleared when lines change. */
    public function updateReceipt(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertStore($actor);
        $branch = $actor['branch_id'];
        $current = $this->requireReceipt($branch, $id);
        $header = $this->headerFields($input, $current);
        $inspectors = array_key_exists('inspectors', $input) ? $this->inspectorIds(['id' => (int) $current['received_by']] + $actor, $input['inspectors']) : null;
        $this->model->transaction(function () use ($branch, $id, $header, $inspectors, $input) {
            $r = $this->model->receipt($branch, $id, true);
            if ($r['status'] !== 'draft' || $r['receipt_kind'] !== 'goods') {
                throw UniversityException::conflict('Only a draft goods receipt can be changed; this one is ' . $r['status'] . '.', 'INVALID_STATUS');
            }
            $o = $this->lockReceivableOrder($branch, (int) $r['order_id']);
            if (array_key_exists('lines', $input)) {
                $this->model->replaceReceiptLines($id, $this->goodsLines($branch, $o, $input['lines'], $id));
            }
            if ($inspectors !== null) {
                $this->model->replaceInspectors($id, $inspectors);
            }
            $this->model->updateReceipt($id, $header);
        });
        $this->log($actor, 'UPDATE', $id, [], $header, 'Goods receipt updated');

        return $this->receipt($actor, $id);
    }

    /**
     * A named inspector records the result {lines: [{order_line_id, accepted_quantity, rejected_quantity, rejection_reason?}], remarks?}
     * or, with no lines, signs the result another inspector recorded. Recording a different result clears earlier signatures.
     */
    public function inspect(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $result = $this->model->transaction(function () use ($actor, $branch, $id, $input) {
            $r = $this->model->receipt($branch, $id, true);
            if ($r === null) {
                throw UniversityException::notFound('Receipt not found.');
            }
            if (!in_array($r['status'], ['draft', 'inspected'], true) || $r['receipt_kind'] !== 'goods') {
                throw UniversityException::conflict('This receipt is ' . $r['status'] . '; it cannot be inspected now.', 'INVALID_STATUS');
            }
            if (!empty($actor['is_admin']) || !in_array((int) $actor['id'], array_map('intval', array_column($this->model->inspectors($id), 'staff_id')), true)) {
                throw new UniversityException(403, 'Only an inspector named on the receipt can inspect it.', 'FORBIDDEN');
            }
            $lines = $this->model->receiptLines($id);
            $changed = false;
            if (array_key_exists('lines', $input)) {
                $results = $this->inspectionResults($lines, $input['lines']);
                foreach ($lines as $l) {
                    $new = $results[(int) $l['order_line_id']];
                    if (self::dbMilli($l['accepted_quantity']) !== $new[0] || self::dbMilli($l['rejected_quantity']) !== $new[1] || (string) $l['rejection_reason'] !== (string) $new[2] || $r['status'] === 'draft') {
                        $changed = true;
                    }
                }
                if ($changed) {
                    foreach ($lines as $l) {
                        [$accepted, $rejected, $reason] = $results[(int) $l['order_line_id']];
                        $this->model->updateReceiptLine((int) $l['id'], ['accepted_quantity' => self::qtyText($accepted), 'rejected_quantity' => self::qtyText($rejected), 'rejection_reason' => $reason]);
                    }
                    $this->model->clearSignatures($id);
                }
            } elseif ($r['status'] === 'draft') {
                throw UniversityException::validation(['lines' => 'Record the accepted and rejected quantity of each line.']);
            }
            $this->model->signInspector($id, (int) $actor['id'], ($this->now)());
            $row = ['status' => 'inspected'];
            if (is_string($input['remarks'] ?? null) && trim($input['remarks']) !== '') {
                $row['remarks'] = mb_substr(trim($input['remarks']), 0, 1000);
            }
            $this->model->updateReceipt($id, $row);

            return $changed;
        });
        $this->log($actor, 'UPDATE', $id, [], ['inspected' => true, 'result_recorded' => $result], $result ? 'Goods receipt inspected' : 'Goods receipt inspection signed');

        return $this->receipt($actor, $id);
    }

    /**
     * {accepted_on?, rating?: {quality, delivery, service, remarks?}, stock?: {store_id?, lines?: [{order_line_id, bin_id?, batch_no?, mfg_date?, expiry_date?, serials?}]}}
     * After every inspector signed: stock in, order status, optional vendor rating. When university stores (M10) are live the goods go into the
     * chosen store (default store) with bins, batches and serials (stock); otherwise into the existing store as before.
     */
    public function accept(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertStore($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $date = $this->date($input['accepted_on'] ?? ($this->today)(), 'accepted_on', $errors, true, 'Acceptance date');
        $rating = $this->ratingFields($input['rating'] ?? null, $errors);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($date > ($this->today)()) {
            throw UniversityException::validation(['accepted_on' => 'The acceptance date cannot be in the future.']);
        }
        $stockInput = is_array($input['stock'] ?? null) ? $input['stock'] : [];
        $stock = $this->model->transaction(function () use ($actor, $branch, $id, $date, $rating, $stockInput) {
            $r = $this->model->receipt($branch, $id, true);
            if ($r === null) {
                throw UniversityException::notFound('Receipt not found.');
            }
            if ($r['status'] !== 'inspected' || $r['receipt_kind'] !== 'goods') {
                throw UniversityException::conflict('Only an inspected goods receipt can be accepted; this one is ' . $r['status'] . '.', 'INVALID_STATUS');
            }
            $unsigned = array_filter($this->model->inspectors($id), static fn ($i) => $i['signed_at'] === null);
            if ($unsigned !== []) {
                $names = $this->model->staffNames(array_map('intval', array_column($unsigned, 'staff_id')));
                throw UniversityException::conflict('Waiting for the inspection to be signed by ' . implode(', ', $names) . '.', 'INSPECTION_NOT_SIGNED');
            }
            if ($date < $r['received_on']) {
                throw UniversityException::validation(['accepted_on' => 'The acceptance date cannot be before the receipt date (' . $r['received_on'] . ').']);
            }
            $o = $this->lockReceivableOrder($branch, (int) $r['order_id']);
            $lines = $this->model->receiptLines($id);
            $this->checkRoom($branch, $o, $id, array_map(static fn ($l) => ['order_line_id' => (int) $l['order_line_id'], 'quantity' => self::dbMilli($l['accepted_quantity'])], $lines), 'accepted');
            $stock = [];
            $assetLines = $this->assetHook === null ? [] : ($this->assetHook)($actor, $r, $lines, $date);
            $stockLines = array_values(array_filter($lines, static fn ($l) => !in_array((int) $l['order_line_id'], $assetLines, true)));
            $stores = $this->stockHook === null ? null : ($this->stockHook)($actor, $r, $stockLines, $date, $stockInput);
            foreach ($stockLines as $l) {
                $qty = self::dbMilli($l['accepted_quantity']);
                if ($l['line_kind'] === 'catalogue' && $qty > 0) {
                    $stockId = $stores !== null ? ($stores[(int) $l['order_line_id']] ?? null)
                        : $this->model->stockIn((int) $l['product_id'], intdiv($qty, 1000), $date, $r['grn_no'], 'University GRN ' . $r['grn_no'] . ' against ' . $r['po_no']);
                    if ($stockId !== null) {
                        $this->model->updateReceiptLine((int) $l['id'], ['stock_transaction_id' => $stockId]);
                        $stock[] = $stockId;
                    }
                }
            }
            $this->model->updateReceipt($id, ['status' => 'accepted', 'accepted_on' => $date, 'accepted_by' => $actor['id'], 'accepted_at' => ($this->now)()]);
            $this->rate($actor, (int) $r['vendor_id'], 'goods_receipt', $id, $rating);
            $this->refreshOrder($branch, (int) $r['order_id']);

            return ['stock' => $stock, 'assets' => $assetLines];
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'inspected'], ['status' => 'accepted', 'accepted_on' => $date, 'stock_rows' => $stock['stock'], 'asset_queue_lines' => $stock['assets']],
            'Goods receipt accepted');

        return $this->receipt($actor, $id);
    }

    /** {lines: [{order_line_id, returned_on}]} Rejected goods handed back to the vendor. */
    public function markReturned(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertStore($actor);
        $branch = $actor['branch_id'];
        $items = $input['lines'] ?? null;
        if (!is_array($items) || $items === []) {
            throw UniversityException::validation(['lines' => 'List the lines whose rejected goods were returned.']);
        }
        $this->model->transaction(function () use ($branch, $id, $items) {
            $r = $this->model->receipt($branch, $id, true);
            if ($r === null || !in_array($r['status'], ['inspected', 'accepted'], true)) {
                throw UniversityException::conflict('Only an inspected or accepted receipt can record returned goods.', 'INVALID_STATUS');
            }
            $lines = array_column($this->model->receiptLines($id), null, 'order_line_id');
            $errors = [];
            foreach (array_values($items) as $i => $item) {
                $f = "lines.$i.";
                $lineId = is_array($item) ? self::id($item['order_line_id'] ?? null) : null;
                $l = $lineId === null ? null : ($lines[$lineId] ?? null);
                if ($l === null || self::dbMilli($l['rejected_quantity']) === 0) {
                    $errors[$f . 'order_line_id'] = 'Choose a line of this receipt with rejected goods.';
                    continue;
                }
                $date = $this->date($item['returned_on'] ?? null, $f . 'returned_on', $errors, true, 'Return date');
                if ($date !== null && $date < $r['received_on']) {
                    $errors[$f . 'returned_on'] = 'The goods cannot be returned before they were received.';
                    continue;
                }
                if ($date !== null) {
                    $this->model->updateReceiptLine((int) $l['id'], ['returned_on' => $date]);
                }
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
        });
        $this->log($actor, 'UPDATE', $id, [], ['returned' => $items], 'Rejected goods returned');

        return $this->receipt($actor, $id);
    }

    /** {reason} A draft or inspected receipt (nothing went into stock). */
    public function cancel(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $branch, $id, $reason) {
            $r = $this->model->receipt($branch, $id, true);
            if ($r === null) {
                throw UniversityException::notFound('Receipt not found.');
            }
            $this->assertStore($actor);
            if (!in_array($r['status'], ['draft', 'inspected'], true)) {
                throw UniversityException::conflict('Only a draft or inspected receipt can be cancelled; this one is ' . $r['status'] . '.', 'INVALID_STATUS');
            }
            $this->model->updateReceipt($id, ['status' => 'cancelled', 'cancelled_by' => $actor['id'], 'cancelled_at' => ($this->now)(), 'cancel_reason' => $reason]);
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'cancelled', 'reason' => $reason], 'Goods receipt cancelled');

        return $this->receipt($actor, $id);
    }

    // --------------------------------------------------------------- services

    /** {order_id, accepted_on?, remarks?, lines: [{order_line_id, quantity}], rating?} Service acceptance certificate by the requesting unit (M8b-Q2). */
    public function acceptService(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $orderId = self::id($input['order_id'] ?? null);
        $errors = [];
        $date = $this->date($input['accepted_on'] ?? ($this->today)(), 'accepted_on', $errors, true, 'Acceptance date');
        $remarks = $this->text($input['remarks'] ?? null, 1000, 'remarks', $errors, false, 'Remarks');
        $rating = $this->ratingFields($input['rating'] ?? null, $errors);
        if ($orderId === null) {
            $errors['order_id'] = 'Choose the purchase order.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($date > ($this->today)()) {
            throw UniversityException::validation(['accepted_on' => 'The acceptance date cannot be in the future.']);
        }
        $id = $this->model->transaction(function () use ($actor, $branch, $orderId, $date, $remarks, $rating, $input) {
            $o = $this->lockReceivableOrder($branch, $orderId);
            $year = $this->model->yearCovering($branch, $date);
            if ($year === null) {
                throw UniversityException::conflict('No financial year covers ' . $date . '.', 'NO_FIN_YEAR');
            }
            $orderLines = array_column($this->model->orderLines($orderId), null, 'id');
            $items = $input['lines'] ?? null;
            if (!is_array($items) || $items === [] || count($items) > 200) {
                throw UniversityException::validation(['lines' => 'List the service lines accepted.']);
            }
            $errors = [];
            $lines = [];
            $units = [];
            foreach (array_values($items) as $i => $item) {
                $f = "lines.$i.";
                $lineId = is_array($item) ? self::id($item['order_line_id'] ?? null) : null;
                $l = $lineId === null ? null : ($orderLines[$lineId] ?? null);
                if ($l === null || $l['line_kind'] !== 'service') {
                    $errors[$f . 'order_line_id'] = 'Choose a service line of this order (goods are received on a goods receipt).';
                    continue;
                }
                if (isset($lines[$lineId])) {
                    $errors[$f . 'order_line_id'] = 'Each line once.';
                    continue;
                }
                $qty = self::milli($item['quantity'] ?? null);
                if ($qty === null) {
                    $errors[$f . 'quantity'] = 'Quantity: more than 0, with up to 3 decimals.';
                    continue;
                }
                $lines[$lineId] = ['order_line_id' => $lineId, 'quantity' => $qty];
                foreach ($l['sources'] as $s) {
                    $units[] = (int) $s['org_unit_id'];
                }
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            if (empty($actor['is_admin'])) {
                $scope = $this->scopeUnits($actor);
                foreach (array_unique($units) as $unit) {
                    if (!in_array($unit, $scope, true)) {
                        throw new UniversityException(403, 'Services are accepted by the requesting unit (its HOD or staff whose scope covers it).', 'FORBIDDEN');
                    }
                }
            }
            $this->checkRoom($branch, $o, 0, array_values($lines), 'accepted');
            $id = $this->model->insertReceipt(['fk_branchID' => $branch, 'order_id' => $orderId, 'receipt_kind' => 'service', 'received_on' => $date, 'received_by' => $actor['id'],
                'status' => 'accepted', 'remarks' => $remarks, 'accepted_on' => $date, 'accepted_by' => $actor['id'], 'accepted_at' => ($this->now)(),
                'grn_no' => $this->nextNumber($branch, (int) $actor['id'], 'proc_receipt', $year)]);
            $this->model->replaceReceiptLines($id, array_map(static fn ($l) => ['order_line_id' => $l['order_line_id'], 'received_quantity' => self::qtyText($l['quantity']),
                'accepted_quantity' => self::qtyText($l['quantity'])], array_values($lines)));
            $this->rate($actor, (int) $o['vendor_id'], 'service_acceptance', $id, $rating);
            $this->refreshOrder($branch, $orderId);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['order_id' => $orderId, 'accepted_on' => $date], 'Service accepted');

        return $this->receipt($actor, $id);
    }

    // ------------------------------------------------------------ short close

    /** {reason} Nothing more will be received on the order: the budget of what was not accepted goes back (M8b-Q9). */
    public function shortClose(array $actor, int $orderId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $branch, $orderId, $reason) {
            $o = $this->model->order($branch, $orderId, true);
            if ($o === null) {
                throw UniversityException::notFound('Purchase order not found.');
            }
            if (!in_array($o['status'], ['approved', 'partly_received'], true) || $this->model->closure($orderId) !== null) {
                throw UniversityException::conflict('Only an approved or partly received order can be short-closed; this one is ' . $o['status'] . '.', 'INVALID_STATUS');
            }
            if (($waiting = $this->model->liveUnacceptedReceipts($orderId)) !== []) {
                throw UniversityException::conflict('Accept or cancel ' . implode(', ', $waiting) . ' first.', 'RECEIPTS_WAITING');
            }
            $this->model->insertClosure(['order_id' => $orderId, 'reason' => $reason, 'closed_by' => $actor['id'], 'closed_at' => ($this->now)()]);
            $this->recommitOrder($actor, $branch, $orderId, 'o' . $orderId . 's');
            $this->refreshOrder($branch, $orderId);
        });
        $this->log($actor, 'UPDATE', $orderId, [], ['short_closed' => true, 'reason' => $reason], 'Purchase order short-closed');
        $o = $this->model->order($branch, $orderId);

        return ['order_id' => $orderId, 'po_no' => $o['po_no'], 'status' => $o['status'], 'short_closed' => true, 'reason' => $reason];
    }

    // ----------------------------------------------------------------- report

    /** Accepted goods and services not yet on an invoice, oldest acceptance first. */
    public function pendingInvoice(array $actor): array
    {
        $this->assertReady($actor);
        $this->assertPayablesReader($actor);
        $today = new DateTimeImmutable(($this->today)());

        return array_map(static fn ($r) => ['order_id' => (int) $r['order_id'], 'po_no' => $r['po_no'], 'vendor_id' => (int) $r['vendor_id'], 'vendor_name' => $r['vendor_name'],
            'msme_category' => $r['msme_category'], 'order_line_id' => (int) $r['order_line_id'], 'line_no' => (int) $r['line_no'], 'description' => $r['description'], 'unit_name' => $r['unit_name'],
            'accepted' => $r['accepted'], 'invoiced' => $r['invoiced'], 'to_invoice' => self::qtyText(self::dbMilli($r['accepted']) - self::dbMilli($r['invoiced'])), 'value' => $r['value'],
            'last_accepted_on' => $r['last_accepted_on'], 'days_since_acceptance' => (int) (new DateTimeImmutable($r['last_accepted_on']))->diff($today)->format('%r%a')],
            $this->model->pendingInvoiceLines($actor['branch_id']));
    }

    // -------------------------------------------------------------------- pdf

    /** @return array{filename:string, pdf:string} GRN with the inspection report (or the service acceptance certificate). */
    public function receiptPdf(array $actor, int $id): array
    {
        $this->assertReady($actor);
        if ($this->pdf === null) {
            throw new RuntimeException('PDF rendering is not configured.');
        }
        $r = $this->requireReceipt($actor['branch_id'], $id);
        if (!$this->isStore($actor) && !$this->isFinance($actor) && !$this->canSee($actor, $r)) {
            throw UniversityException::notFound('Receipt not found.');
        }
        $this->log($actor, 'UPDATE', $id, [], ['printed' => true], 'Goods receipt printed');

        return ['filename' => preg_replace('/[^A-Za-z0-9_-]+/', '-', $r['grn_no']) . '.pdf', 'pdf' => $this->pdf->render($this->html($actor['branch_id'], $r))];
    }

    // ---------------------------------------------------------------- private

    private function requireReceipt(int $branchId, int $id): array
    {
        $r = $id > 0 ? $this->model->receipt($branchId, $id) : null;
        if ($r === null) {
            throw UniversityException::notFound('Receipt not found.');
        }

        return $r;
    }

    /** Inspectors named on a goods receipt; staff whose scope covers the units of a service acceptance. */
    private function canSee(array $actor, array $r): bool
    {
        if (!empty($actor['is_admin'])) {
            return true;
        }
        if ($r['receipt_kind'] === 'goods') {
            return in_array((int) $actor['id'], array_map('intval', array_column($this->model->inspectors((int) $r['id']), 'staff_id')), true);
        }

        return $this->coversServiceUnits($actor, (int) $r['order_id']);
    }

    private function coversServiceUnits(array $actor, int $orderId): bool
    {
        $scope = $this->scopeUnits($actor);
        foreach ($this->model->orderLines($orderId) as $l) {
            if ($l['line_kind'] === 'service') {
                foreach ($l['sources'] as $s) {
                    if (in_array((int) $s['org_unit_id'], $scope, true)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /** The order, locked: approved or partly received, not short-closed. */
    private function lockReceivableOrder(int $branchId, int $orderId): array
    {
        $o = $this->model->order($branchId, $orderId, true);
        if ($o === null) {
            throw UniversityException::notFound('Purchase order not found.');
        }
        if (!in_array($o['status'], ['approved', 'partly_received'], true)) {
            throw UniversityException::conflict('Goods and services are received only on an approved order still open for delivery; this one is ' . str_replace('_', ' ', $o['status']) . '.', 'ORDER_NOT_OPEN');
        }
        if ($this->model->closure($orderId) !== null) {
            throw UniversityException::conflict('This order was short-closed; nothing more is received on it.', 'ORDER_NOT_OPEN');
        }

        return $o;
    }

    private function headerFields(array $input, ?array $current): array
    {
        $errors = [];
        $pick = static fn (string $key) => array_key_exists($key, $input) ? $input[$key] : ($current[$key] ?? null);
        $row = ['challan_no' => $this->text($pick('challan_no'), 60, 'challan_no', $errors, false, 'Challan number'),
            'challan_date' => $this->date($pick('challan_date'), 'challan_date', $errors, false, 'Challan date'),
            'received_on' => $this->date($pick('received_on') ?? ($this->today)(), 'received_on', $errors, true, 'Receipt date'),
            'remarks' => $this->text($pick('remarks'), 1000, 'remarks', $errors, false, 'Remarks')];
        if ($row['received_on'] !== null && $row['received_on'] > ($this->today)()) {
            $errors['received_on'] = 'The receipt date cannot be in the future.';
        }
        if ($row['challan_date'] !== null && $row['received_on'] !== null && $row['challan_date'] > $row['received_on']) {
            $errors['challan_date'] = 'The challan date cannot be after the receipt date.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $row;
    }

    /** 1..10 staff ids; at least one who is not the receiver (M8b-Q1). */
    private function inspectorIds(array $receiver, $value): array
    {
        $ids = is_array($value) ? array_values(array_unique(array_filter(array_map(static fn ($v) => self::id($v), $value)))) : [];
        if ($ids === [] || count($ids) > self::MAX_INSPECTORS || (is_array($value) && count($ids) !== count(array_unique(array_map('strval', $value))))) {
            throw UniversityException::validation(['inspectors' => 'Name 1 to ' . self::MAX_INSPECTORS . ' inspectors (staff ids).']);
        }
        foreach ($ids as $id) {
            if (!$this->model->staffExists($id)) {
                throw UniversityException::validation(['inspectors' => 'Staff ' . $id . ' not found.']);
            }
        }
        if (empty($receiver['is_admin']) && $ids === [(int) $receiver['id']]) {
            throw UniversityException::validation(['inspectors' => 'The person who received the goods cannot be the only inspector.']);
        }

        return $ids;
    }

    /** Validates goods lines of an order (no service lines; whole numbers for catalogue items; within what may still be received). */
    private function goodsLines(int $branchId, array $o, $value, int $receiptId): array
    {
        if (!is_array($value) || $value === [] || count($value) > 200) {
            throw UniversityException::validation(['lines' => 'List the lines received.']);
        }
        $orderLines = array_column($this->model->orderLines((int) $o['id']), null, 'id');
        $errors = [];
        $lines = [];
        foreach (array_values($value) as $i => $item) {
            $f = "lines.$i.";
            $lineId = is_array($item) ? self::id($item['order_line_id'] ?? null) : null;
            $l = $lineId === null ? null : ($orderLines[$lineId] ?? null);
            if ($l === null || $l['line_kind'] === 'service') {
                $errors[$f . 'order_line_id'] = 'Choose a goods line of this order (services are accepted by the requesting unit).';
                continue;
            }
            if (isset($lines[$lineId])) {
                $errors[$f . 'order_line_id'] = 'Each line once.';
                continue;
            }
            $qty = self::milli($item['received_quantity'] ?? null);
            if ($qty === null) {
                $errors[$f . 'received_quantity'] = 'Quantity: more than 0, with up to 3 decimals.';
                continue;
            }
            if ($l['line_kind'] === 'catalogue' && $qty % 1000 !== 0) {
                $errors[$f . 'received_quantity'] = 'Catalogue items are counted in whole numbers in the store.';
                continue;
            }
            $lines[$lineId] = ['order_line_id' => $lineId, 'quantity' => $qty];
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->checkRoom($branchId, $o, $receiptId, array_values($lines), 'received');

        return array_map(static fn ($l) => ['order_line_id' => $l['order_line_id'], 'received_quantity' => self::qtyText($l['quantity'])], array_values($lines));
    }

    /** Refuses quantities above ordered + tolerance - accepted - waiting on other receipts (OVER_DELIVERY). */
    private function checkRoom(int $branchId, array $o, int $receiptId, array $lines, string $word): void
    {
        $tolerance = self::paise($this->settingsRow($branchId)['receipt_tolerance_pct']);
        $q = $this->orderQuantities((int) $o['id'], $receiptId);
        $errors = [];
        foreach ($lines as $i => $l) {
            $x = $q[$l['order_line_id']];
            $left = $x['ordered'] + self::mulDiv($x['ordered'], $tolerance, 10000) - $x['accepted'] - $x['pending'];
            if ($l['quantity'] > $left) {
                $errors[] = ['field' => "lines.$i.quantity", 'message' => 'Line ' . $x['line']['line_no'] . ': ' . self::qtyText($l['quantity']) . ' ' . $word . ', but only ' . self::qtyText(max(0, $left))
                    . ' more can be received (ordered ' . self::qtyText($x['ordered']) . ', accepted ' . self::qtyText($x['accepted']) . ', waiting on other receipts ' . self::qtyText($x['pending']) . ').', 'code' => 'OVER_DELIVERY'];
            }
        }
        if ($errors !== []) {
            throw new UniversityException(409, 'More than was ordered: ' . $errors[0]['message'], 'OVER_DELIVERY', $errors);
        }
    }

    /** @return array<int, array{0:int, 1:int, 2:?string}> order line id => [accepted, rejected, reason] */
    private function inspectionResults(array $lines, $value): array
    {
        if (!is_array($value)) {
            throw UniversityException::validation(['lines' => 'Record the accepted and rejected quantity of each line.']);
        }
        $byLine = array_column($lines, null, 'order_line_id');
        $errors = [];
        $out = [];
        foreach (array_values($value) as $i => $item) {
            $f = "lines.$i.";
            $lineId = is_array($item) ? self::id($item['order_line_id'] ?? null) : null;
            $l = $lineId === null ? null : ($byLine[$lineId] ?? null);
            if ($l === null || isset($out[$lineId])) {
                $errors[$f . 'order_line_id'] = 'Choose each line of this receipt once.';
                continue;
            }
            $accepted = self::zeroOrMilli($item['accepted_quantity'] ?? null);
            $rejected = self::zeroOrMilli($item['rejected_quantity'] ?? null);
            if ($accepted === null || $rejected === null) {
                $errors[$f . 'accepted_quantity'] = 'Quantities: 0 or more, with up to 3 decimals.';
                continue;
            }
            if ($accepted + $rejected !== self::dbMilli($l['received_quantity'])) {
                $errors[$f . 'accepted_quantity'] = 'Accepted + rejected must equal the ' . $l['received_quantity'] . ' received.';
                continue;
            }
            if ($l['line_kind'] === 'catalogue' && ($accepted % 1000 !== 0 || $rejected % 1000 !== 0)) {
                $errors[$f . 'accepted_quantity'] = 'Catalogue items are counted in whole numbers in the store.';
                continue;
            }
            $reason = $this->text($item['rejection_reason'] ?? null, 500, $f . 'rejection_reason', $errors, $rejected > 0, 'Reason for rejection');
            $out[$lineId] = [$accepted, $rejected, $rejected > 0 ? $reason : null];
        }
        foreach ($byLine as $lineId => $l) {
            if (!isset($out[$lineId]) && $errors === []) {
                $errors['lines'] = 'Record every line of the receipt (line ' . $l['line_no'] . ' is missing).';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $out;
    }

    private static function zeroOrMilli($value): ?int
    {
        return $value === null || $value === '' || $value === 0 || $value === '0' ? 0 : self::milli($value);
    }

    private function ratingFields($value, array &$errors): ?array
    {
        if ($value === null || $value === []) {
            return null;
        }
        $out = [];
        foreach (['quality', 'delivery', 'service'] as $key) {
            $v = is_array($value) ? ($value[$key] ?? null) : null;
            $n = is_int($v) ? $v : (is_string($v) && ctype_digit($v) ? (int) $v : 0);
            if ($n < 1 || $n > 5) {
                $errors['rating.' . $key] = 'Rate ' . $key . ' from 1 to 5.';
            }
            $out[$key] = $n;
        }
        $out['remarks'] = $this->text(is_array($value) ? ($value['remarks'] ?? null) : null, 500, 'rating.remarks', $errors, false, 'Rating remarks');

        return $out;
    }

    /** Vendor rating from a receipt (M7 ratings, one per receipt). */
    private function rate(array $actor, int $vendorId, string $type, int $receiptId, ?array $rating): void
    {
        if ($rating === null) {
            return;
        }
        $avg = intdiv(($rating['quality'] + $rating['delivery'] + $rating['service']) * 200 + 3, 6);
        $this->model->insertRating($rating + ['vendor_id' => $vendorId, 'source_type' => $type, 'source_id' => $receiptId, 'overall' => intdiv($avg, 100) . '.' . str_pad((string) ($avg % 100), 2, '0', STR_PAD_LEFT),
            'rated_by' => $actor['id'], 'rated_at' => ($this->now)()]);
    }

    private function present(array $r, bool $detail): array
    {
        $out = ['id' => (int) $r['id'], 'grn_no' => $r['grn_no'], 'receipt_kind' => $r['receipt_kind'], 'order_id' => (int) $r['order_id'], 'po_no' => $r['po_no'],
            'vendor_id' => (int) $r['vendor_id'], 'vendor_name' => $r['vendor_name'], 'challan_no' => $r['challan_no'], 'challan_date' => $r['challan_date'], 'received_on' => $r['received_on'],
            'received_by' => (int) $r['received_by'], 'status' => $r['status'], 'remarks' => $r['remarks'], 'accepted_on' => $r['accepted_on'],
            'accepted_by' => $r['accepted_by'] === null ? null : (int) $r['accepted_by'], 'cancelled_at' => $r['cancelled_at'], 'cancel_reason' => $r['cancel_reason'], 'created_at' => $r['created_at']];
        if ($detail) {
            $out['lines'] = array_map(static fn ($l) => ['id' => (int) $l['id'], 'order_line_id' => (int) $l['order_line_id'], 'line_no' => (int) $l['line_no'], 'line_kind' => $l['line_kind'],
                'product_id' => $l['product_id'] === null ? null : (int) $l['product_id'], 'description' => $l['description'], 'unit_name' => $l['unit_name'], 'ordered_quantity' => $l['ordered_quantity'],
                'received_quantity' => $l['received_quantity'], 'accepted_quantity' => $l['accepted_quantity'], 'rejected_quantity' => $l['rejected_quantity'], 'rejection_reason' => $l['rejection_reason'],
                'returned_on' => $l['returned_on'], 'stock_transaction_id' => $l['stock_transaction_id'] === null ? null : (int) $l['stock_transaction_id']], $this->model->receiptLines((int) $r['id']));
            $inspectors = $this->model->inspectors((int) $r['id']);
            $names = $this->model->staffNames(array_map('intval', array_column($inspectors, 'staff_id')));
            $out['inspectors'] = array_map(static fn ($i) => ['staff_id' => (int) $i['staff_id'], 'name' => $names[(int) $i['staff_id']] ?? null, 'signed_at' => $i['signed_at']], $inspectors);
        }

        return $out;
    }

    private function html(int $branchId, array $r): string
    {
        $e = static fn ($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
        $branch = $this->model->branchRow($branchId) ?? [];
        $service = $r['receipt_kind'] === 'service';
        $rows = '';
        foreach ($this->model->receiptLines((int) $r['id']) as $l) {
            $rows .= '<tr><td>' . (int) $l['line_no'] . '</td><td>' . $e($l['description']) . '</td><td class="r">' . $e($l['ordered_quantity']) . ' ' . $e($l['unit_name']) . '</td>'
                . ($service ? '' : '<td class="r">' . $e($l['received_quantity']) . '</td>') . '<td class="r">' . $e($l['accepted_quantity']) . '</td>'
                . ($service ? '' : '<td class="r">' . $e($l['rejected_quantity']) . '</td><td>' . $e($l['rejection_reason']) . ($l['returned_on'] ? '<br><small>returned ' . $e($l['returned_on']) . '</small>' : '') . '</td>') . '</tr>';
        }
        $inspectors = $this->model->inspectors((int) $r['id']);
        $names = $this->model->staffNames(array_map('intval', array_merge(array_column($inspectors, 'staff_id'), [(int) $r['received_by'], (int) ($r['accepted_by'] ?? 0)])));
        $signs = '';
        foreach ($inspectors as $i) {
            $signs .= '<tr><td>' . $e($names[(int) $i['staff_id']] ?? ('Staff ' . $i['staff_id'])) . '</td><td>' . ($i['signed_at'] ? 'Signed ' . $e($i['signed_at']) : 'Not signed') . '</td></tr>';
        }
        $title = $service ? 'SERVICE ACCEPTANCE CERTIFICATE' : 'GOODS RECEIPT NOTE AND INSPECTION REPORT';
        $draft = $r['status'] !== 'accepted' ? ' (' . strtoupper($r['status']) . ' — NOT FINAL)' : '';

        return '<!doctype html><html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#111}h1{font-size:16px;text-align:center;margin:6px 0}'
            . 'table{width:100%;border-collapse:collapse}td,th{border:1px solid #999;padding:4px;vertical-align:top}th{background:#eee}.r{text-align:right}.n td{border:none;padding:2px}</style></head><body>'
            . '<h1>' . $e($branch['branch_name'] ?? '') . '</h1><div style="text-align:center">' . $e($branch['location_name'] ?? '') . '</div><h1>' . $title . $draft . '</h1>'
            . '<table class="n"><tr><td><b>No.</b> ' . $e($r['grn_no']) . '<br><b>PO</b> ' . $e($r['po_no']) . '<br><b>Vendor</b> ' . $e($r['vendor_name']) . '</td><td>'
            . ($service ? '' : '<b>Challan</b> ' . $e($r['challan_no']) . ($r['challan_date'] ? ' of ' . $e($r['challan_date']) : '') . '<br><b>Received on</b> ' . $e($r['received_on'])
                . ' by ' . $e($names[(int) $r['received_by']] ?? '') . '<br>') . '<b>Accepted on</b> ' . $e($r['accepted_on']) . '</td></tr></table><br>'
            . '<table><tr><th>#</th><th>Item</th><th>Ordered</th>' . ($service ? '' : '<th>Received</th>') . '<th>Accepted</th>' . ($service ? '' : '<th>Rejected</th><th>Reason</th>') . '</tr>' . $rows . '</table>'
            . ($r['remarks'] ? '<p><b>Remarks</b> ' . nl2br($e($r['remarks'])) . '</p>' : '')
            . ($service ? '<br><br><div style="text-align:right">' . $e($names[(int) ($r['accepted_by'] ?? 0)] ?? '') . '<br>Accepted by (requesting unit)</div>'
                : '<br><b>Inspection</b><table>' . $signs . '</table><br><br><div style="text-align:right">Store keeper</div>') . '</body></html>';
    }
}
