<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityProcurementSupport.php';
require_once __DIR__ . '/UniversityPostingAdapter.php';

/**
 * Shared pieces of the M8b services (receipts, invoices, payments). Expects
 * $this->model (UniversityPayablesModel), $this->control
 * (UniversityBudgetControl) and the members UniversityProcurementSupport
 * needs.
 *
 * Budget per order (M8b-Q6, Q9): for each requisition line on an order, what
 * the order commits in M6 (proc_order_commitments.amount) is
 *   released by its approved invoices + the order value of the quantity still
 *   to be invoiced,
 * where "still to be invoiced" is the ordered quantity (or the accepted
 * quantity once the order is short-closed) less the quantity on approved
 * invoices. It never exceeds the order amount, so an invoice at the order price
 * leaves the total unchanged, a cheaper invoice or a short-close gives budget
 * back, and a cancelled invoice takes it again. The committed quantity stays
 * the ordered quantity, so a short-closed rest does not reappear as unordered
 * on the requisition.
 */
trait UniversityPayablesSupport
{
    use UniversityProcurementSupport;

    private static array $SETTING_DEFAULTS = ['receipt_tolerance_pct' => '0.00', 'invoice_tolerance' => '1.00', 'no_pan_tds_rate' => '20.00', 'gst_tds_enabled' => '0',
        'gst_tds_rate' => '2.00', 'gst_tds_threshold' => '250000.00', 'msme_bank_rate' => '6.50', 'msme_due_soon_days' => '7'];

    private function settingsRow(int $branchId): array
    {
        $row = $this->model->settings($branchId);

        return array_intersect_key(($row ?? []) + self::$SETTING_DEFAULTS, self::$SETTING_DEFAULTS);
    }

    /** Purchase office, or staff holding the M3 position store_keeper (M8b-Q1). */
    private function isStore(array $actor): bool
    {
        return $this->isPurchase($actor) || $this->model->holdsPosition($actor['branch_id'], $actor['id'], 'store_keeper', ($this->today)());
    }

    private function assertStore(array $actor): void
    {
        if (!$this->isStore($actor)) {
            throw new UniversityException(403, 'Only the store or purchase office (administrator, Store Keeper or Purchase Officer) can do this.', 'FORBIDDEN');
        }
    }

    /** Purchase, store or finance office. */
    private function assertPayablesReader(array $actor): void
    {
        if (!$this->isStore($actor) && !$this->isFinance($actor)) {
            throw new UniversityException(403, 'Receipts, invoices and payments are for the purchase, store and finance offices.', 'FORBIDDEN');
        }
    }

    /**
     * Per order line (milli): ordered, accepted, pending (on receipts not yet accepted), live (on live invoices) and approved (on approved invoices).
     * @return array<int, array{ordered:int, accepted:int, pending:int, live:int, approved:int, line:array}>
     */
    private function orderQuantities(int $orderId, int $exceptReceiptId = 0, int $exceptInvoiceId = 0): array
    {
        $received = $this->model->receivedByOrderLine($orderId, $exceptReceiptId);
        $invoiced = $this->model->invoicedByOrderLine($orderId, $exceptInvoiceId);
        $out = [];
        foreach ($this->model->orderLines($orderId) as $l) {
            $id = (int) $l['id'];
            $out[$id] = ['ordered' => self::dbMilli($l['quantity']), 'accepted' => self::dbMilli($received[$id]['accepted'] ?? '0'), 'pending' => self::dbMilli($received[$id]['pending'] ?? '0'),
                'live' => self::dbMilli($invoiced[$id]['live'] ?? '0'), 'approved' => self::dbMilli($invoiced[$id]['approved'] ?? '0'), 'line' => $l];
        }

        return $out;
    }

    /**
     * Order status from receipts, invoices and payments (M8b-Q9): approved -> partly received -> received (everything
     * accepted, or short-closed) -> closed (and everything accepted is on approved invoices that are fully paid).
     */
    private function refreshOrder(int $branchId, int $orderId): void
    {
        $o = $this->model->order($branchId, $orderId);
        if ($o === null || !in_array($o['status'], ['approved', 'partly_received', 'received', 'closed'], true)) {
            return;
        }
        $closed = $this->model->closure($orderId) !== null;
        $any = false;
        $all = true;
        $invoiced = true;
        foreach ($this->orderQuantities($orderId) as $q) {
            $any = $any || $q['accepted'] > 0;
            $all = $all && $q['accepted'] >= $q['ordered'];
            $invoiced = $invoiced && $q['approved'] >= $q['accepted'] && $q['live'] === $q['approved'];
        }
        $status = $any ? 'partly_received' : 'approved';
        if ($all || $closed) {
            $status = 'received';
            $open = $this->model->invoices($branchId, ['order_id' => $orderId, 'statuses' => ['approved'], 'payment_statuses' => ['unpaid', 'part_paid']], 1);
            if ($invoiced && $open === []) {
                $status = 'closed';
            }
        }
        if ($status !== $o['status']) {
            $this->model->updateOrder($orderId, ['status' => $status]);
        }
    }

    /** Recomputes what the order commits per requisition line (see the class comment) and brings the M6 commitments to it. Run inside a transaction. */
    private function recommitOrder(array $actor, int $branchId, int $orderId, string $stepKey): void
    {
        $closed = $this->model->closure($orderId) !== null;
        $quantities = $this->orderQuantities($orderId);
        $released = $this->model->approvedCharges($orderId);
        $rows = [];
        foreach ($quantities as $lineId => $q) {
            $expected = $closed ? $q['accepted'] : max($q['ordered'], $q['accepted']);
            $future = max(0, $expected - $q['approved']);
            foreach ($q['line']['sources'] as $s) {
                $reqLine = (int) $s['requisition_line_id'];
                $amount = self::dbPaise($s['amount']);
                $done = self::dbPaise($released[$lineId . ':' . $reqLine]['released'] ?? '0');
                $rows[$reqLine] = [$s['quantity'], self::rupees(min($amount, $done + self::mulDiv($amount, $future, $q['ordered'])))];
            }
        }
        $old = $this->model->replaceOrderCommitments($orderId, $rows);
        $all = array_values(array_unique(array_merge(array_keys($rows), $old)));
        $this->model->lockRequisitionLines($branchId, $all);
        $this->syncCommitments($actor, $branchId, $all, $stepKey);
    }

    /** Raising unit of university-wide approvals (the top of the org unit tree). */
    private function rootUnit(int $branchId): int
    {
        $root = $this->model->rootUnitId($branchId);
        if ($root === null) {
            throw UniversityException::conflict('Add the university unit (top of the org unit tree) first.', 'NO_UNIVERSITY_UNIT');
        }

        return $root;
    }

    /** Paise rounded to the nearest rupee (TDS, s.288B). */
    private static function wholeRupees(int $paise): int
    {
        return intdiv($paise + 50, 100) * 100;
    }

    /** A non-negative amount (paise) or null when not one; empty -> $default. */
    private static function moneyOrZero($value, ?int $default = 0): ?int
    {
        if ($value === null || $value === '') {
            return $default;
        }

        return self::paise($value);
    }
}
