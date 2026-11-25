<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Hostel fee master (fee types + the configurable rate card) and fee
 * generation/collection. Fee generation is idempotent - the unique key on
 * (allocation_id, fee_type_id, billing_period_start) means running it
 * twice for the same period is a no-op, not a duplicate charge - and it
 * never generates a period starting after the allocation's exit date
 * (the "fee stop" rule). Billing policy is deliberately isolated in
 * resolveBillingPeriods() so a different policy (proration, etc.) can
 * replace the current "full period per cycle" default without touching
 * the rest of the service.
 */
final class HostelFeeService
{
    private const CATEGORIES = ['admission', 'recurring', 'mess', 'other'];
    private const FREQUENCIES = ['one_time', 'monthly', 'quarterly', 'half_yearly', 'annual', 'custom'];
    public const OPENING_BALANCE_FEE_TYPE = 'Opening Balance';

    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('CommonModel');
        $this->ci->load->model('HostelFeeTypeModel');
        $this->ci->load->model('HostelFeeStructureModel');
        $this->ci->load->model('HostelFeeTransactionModel');
        $this->ci->load->model('HostelFeeReceiptModel');
        $this->ci->load->library('HostelAccountingService');
    }

    // ----------------------------------------------------------------
    // Fee types
    // ----------------------------------------------------------------

    public function createFeeType(int $branchID, int $userID, array $params): array
    {
        $name = trim((string) ($params['name'] ?? ''));
        $category = (string) ($params['category'] ?? '');
        $frequency = (string) ($params['frequency'] ?? 'one_time');

        if ($name === '' || !in_array($category, self::CATEGORIES, true)) {
            return $this->fail(REQUIRED_FIELD);
        }
        if (!in_array($frequency, self::FREQUENCIES, true)) {
            return $this->fail(REQUIRED_FIELD);
        }
        if ($this->ci->HostelFeeTypeModel->nameExists($branchID, $name)) {
            return $this->fail('Fee type already exists');
        }

        $insert = [
            'fk_branchID' => $branchID,
            'name' => $name,
            'category' => $category,
            'frequency' => $frequency,
            'status' => 'active',
            'created_by' => $userID,
        ];
        $id = $this->ci->CommonModel->data_insert('hostel_fee_types', $insert);
        if (!$id) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }
        $insert['id'] = $id;
        return $this->ok('Fee type added successfully', $insert);
    }

    // ----------------------------------------------------------------
    // Fee structures (rate card)
    // ----------------------------------------------------------------

    public function createFeeStructure(int $branchID, int $userID, array $params): array
    {
        $feeTypeID = (int) ($params['fee_type_id'] ?? 0);
        $sessionID = (int) ($params['session_id'] ?? 0);
        $amount = (float) ($params['amount'] ?? -1);
        $effectiveFrom = trim((string) ($params['effective_from'] ?? ''));

        if ($feeTypeID <= 0 || $sessionID <= 0 || $amount < 0 || $effectiveFrom === '') {
            return $this->fail(REQUIRED_FIELD);
        }
        if (!$this->ci->CommonModel->showalldata('hostel_fee_types', $feeTypeID, $branchID)) {
            return $this->fail('Invalid fee type');
        }
        $hostelID = (int) ($params['hostel_id'] ?? 0) ?: null;
        if ($hostelID !== null && !$this->ci->CommonModel->showalldata('hostels', $hostelID, $branchID)) {
            return $this->fail('Invalid hostel');
        }

        $insert = [
            'fk_branchID' => $branchID,
            'fee_type_id' => $feeTypeID,
            'session_id' => $sessionID,
            'hostel_id' => $hostelID,
            'room_type' => $params['room_type'] ?? null,
            'student_category' => trim((string) ($params['student_category'] ?? '')) ?: null,
            'amount' => $amount,
            'effective_from' => $effectiveFrom,
            'status' => 'active',
            'created_by' => $userID,
        ];
        $id = $this->ci->CommonModel->data_insert('hostel_fee_structures', $insert);
        if (!$id) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }
        $insert['id'] = $id;
        return $this->ok('Fee structure added successfully', $insert);
    }

    // ----------------------------------------------------------------
    // Fee generation
    // ----------------------------------------------------------------

    public function generateFees(int $branchID, int $userID, int $allocationID, int $feeTypeID, string $asOfDate): array
    {
        $allocationRows = $this->ci->CommonModel->showalldata('hostel_allocations', $allocationID, $branchID);
        if (!$allocationRows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $allocation = $allocationRows[0];

        $feeTypeRows = $this->ci->CommonModel->showalldata('hostel_fee_types', $feeTypeID, $branchID);
        if (!$feeTypeRows) {
            return $this->fail('Invalid fee type');
        }
        $feeType = $feeTypeRows[0];

        $roomRows = $this->ci->CommonModel->showalldata('hostel_rooms', (int) $allocation['room_id'], $branchID);
        $roomType = $roomRows ? $roomRows[0]['room_type'] : null;

        $structure = $this->ci->HostelFeeStructureModel->resolveApplicable(
            $branchID,
            $feeTypeID,
            (int) $allocation['session_id'],
            (int) $allocation['hostel_id'],
            $roomType,
            $asOfDate
        );
        if ($structure === null) {
            return $this->fail('No applicable fee structure found for this hostel/session');
        }

        $billingCap = $allocation['actual_exit_date'] ?? $asOfDate;
        $effectiveAsOf = min(strtotime($asOfDate), strtotime((string) $billingCap));

        $periods = $this->resolveBillingPeriods(
            $feeType['category'],
            $feeType['frequency'],
            (string) $allocation['allocation_date'],
            date('Y-m-d', $effectiveAsOf)
        );

        $created = [];
        foreach ($periods as $period) {
            if ($this->ci->HostelFeeTransactionModel->periodExists($allocationID, $feeTypeID, $period['start'])) {
                continue;
            }
            $insert = [
                'fk_branchID' => $branchID,
                'allocation_id' => $allocationID,
                'student_id' => (int) $allocation['student_id'],
                'session_id' => (int) $allocation['session_id'],
                'fee_type_id' => $feeTypeID,
                'fee_structure_id' => (int) $structure['id'],
                'billing_period_start' => $period['start'],
                'billing_period_end' => $period['end'],
                'due_date' => $period['start'],
                'amount' => (float) $structure['amount'],
                'paid_amount' => 0,
                'status' => 'pending',
                'created_by' => $userID,
            ];
            $id = $this->ci->HostelFeeTransactionModel->insertTransaction($insert);
            $insert['id'] = $id;
            $created[] = $insert;
        }

        return $this->ok(count($created) . ' fee transaction(s) generated', $created);
    }

    /**
     * Billing policy: admission fees bill exactly once (allocation_date).
     * Recurring/mess fees bill one full period per cycle, cycles aligned
     * to the allocation's start date rather than the calendar month, from
     * allocation_date through $asOfDate inclusive. No period is generated
     * whose start is after $asOfDate (which the caller has already capped
     * at the allocation's actual_exit_date when one exists).
     *
     * @return array<int, array{start: string, end: ?string}>
     */
    private function resolveBillingPeriods(string $category, string $frequency, string $allocationDate, string $asOfDate): array
    {
        if ($category === 'admission' || $frequency === 'one_time') {
            return [['start' => $allocationDate, 'end' => null]];
        }

        $interval = match ($frequency) {
            'monthly' => '+1 month',
            'quarterly' => '+3 months',
            'half_yearly' => '+6 months',
            'annual' => '+1 year',
            default => '+1 month',
        };

        $periods = [];
        $cursor = strtotime($allocationDate);
        $asOfTs = strtotime($asOfDate);
        $guard = 0;
        while ($cursor <= $asOfTs && $guard < 600) {
            $start = date('Y-m-d', $cursor);
            $next = strtotime($interval, $cursor);
            $end = date('Y-m-d', strtotime('-1 day', $next));
            $periods[] = ['start' => $start, 'end' => $end];
            $cursor = $next;
            $guard++;
        }
        return $periods;
    }

    // ----------------------------------------------------------------
    // Payment collection
    // ----------------------------------------------------------------

    /**
     * Records a payment against one fee row and issues a receipt for it.
     * The fee row is locked FOR UPDATE so two concurrent collections cannot
     * both pass the "exceeds due" check, and the receipt number is taken
     * inside the same transaction.
     *
     * An optional discount can be given in the same collection: it is added
     * to the fee row's discount_amount and recorded on the receipt. With
     * amount = 0 and a discount, only the discount is applied (no receipt,
     * no voucher - nothing was received).
     *
     * payment_ledger_id is the Cash/Bank ledger picked on the screen (e.g.
     * HDFC Bank), validated by the controller; 0 uses the payment mode's default.
     *
     * @param array{type?:string, reference_no?:?string, remarks?:?string, discount_amount?:float, discount_remarks?:?string, payment_ledger_id?:int} $options
     */
    public function collectPayment(int $branchID, int $userID, int $feeTransactionID, float $amount, ?string $paymentMode, ?string $paymentDate = null, array $options = []): array
    {
        $discount = round((float) ($options['discount_amount'] ?? 0), 2);
        if ($feeTransactionID <= 0 || $amount < 0 || $discount < 0 || ($amount <= 0 && $discount <= 0)) {
            return $this->fail(REQUIRED_FIELD);
        }
        if ($amount <= 0) {
            return $this->applyDiscountOnly($branchID, $userID, $feeTransactionID, $discount, $options['discount_remarks'] ?? null);
        }
        $receiptDate = $paymentDate ?: date('Y-m-d');
        if (!$this->isValidDate($receiptDate)) {
            return $this->fail('Invalid payment_date, expected YYYY-MM-DD');
        }

        /** @var CI_DB_driver $db */
        $db = $this->ci->db;
        $db->trans_begin();
        try {
            $transaction = $this->lockTransaction($branchID, $feeTransactionID);
            if (!$transaction) {
                $db->trans_rollback();
                return $this->fail(NO_DATA_FOUND, 404);
            }
            if (in_array($transaction['status'], ['paid', 'waived', 'cancelled'], true)) {
                $db->trans_rollback();
                return $this->fail("Fee is already '{$transaction['status']}'");
            }

            $due = $this->dueOf($transaction);
            if ($amount + $discount > $due + 0.001) {
                $db->trans_rollback();
                return $this->fail($discount > 0 ? 'Payment plus discount exceeds due amount' : 'Payment exceeds due amount');
            }

            $newPaid = round((float) $transaction['paid_amount'] + $amount, 2);
            $newDiscount = round((float) $transaction['discount_amount'] + $discount, 2);
            $status = $this->resolveStatus((float) $transaction['amount'], $newPaid, $newDiscount);
            $this->ci->HostelFeeTransactionModel->updatePayment(
                $feeTransactionID,
                $newPaid,
                $status,
                $discount > 0 ? $this->discountAudit($userID, $newDiscount, $options['discount_remarks'] ?? null) : []
            );

            $sequence = $this->ci->HostelFeeReceiptModel->nextSequence($branchID);
            $receiptNo = $this->ci->HostelFeeReceiptModel->formatReceiptNo($sequence, $branchID);
            $receiptID = $this->ci->HostelFeeReceiptModel->insertReceipt([
                'fk_branchID' => $branchID,
                'receipt_seq' => $sequence,
                'receipt_no' => $receiptNo,
                'fee_transaction_id' => $feeTransactionID,
                'allocation_id' => (int) $transaction['allocation_id'],
                'student_id' => (int) $transaction['student_id'],
                'session_id' => (int) $transaction['session_id'],
                'amount' => $amount,
                'discount_amount' => $discount,
                'balance_after' => round((float) $transaction['amount'] - $newPaid - $newDiscount, 2),
                'payment_mode' => $paymentMode,
                'payment_date' => $receiptDate,
                'reference_no' => $options['reference_no'] ?? null,
                'remarks' => $options['remarks'] ?? null,
                'received_by' => $userID,
                'received_by_type' => ($options['type'] ?? 'staff') === 'admin' ? 'admin' : 'staff',
            ]);

            if ($db->trans_status() === false || $receiptID <= 0) {
                $dbError = $db->error();
                $db->trans_rollback();
                return $this->failWithDetail(
                    'HostelFeeService::collectPayment',
                    'DB error [' . ($dbError['code'] ?? '') . '] ' . ($dbError['message'] ?? '') . ' | receipt_id=' . $receiptID . ' | last_query=' . $db->last_query()
                );
            }
            $db->trans_commit();
        } catch (Throwable $throwable) {
            $db->trans_rollback();
            return $this->failWithDetail(
                'HostelFeeService::collectPayment',
                get_class($throwable) . ': ' . $throwable->getMessage() . ' in ' . $throwable->getFile() . ':' . $throwable->getLine()
            );
        }

        // category lives on the fee type, not on the transaction row.
        $feeTypeRows = $this->ci->CommonModel->showalldata('hostel_fee_types', (int) $transaction['fee_type_id'], $branchID);
        $category = $feeTypeRows ? (string) $feeTypeRows[0]['category'] : 'other';

        $voucherID = $this->ci->hostelaccountingservice->createFeeReceiptVoucher(
            $branchID,
            $userID,
            $receiptDate,
            $amount,
            $category,
            $paymentMode,
            $feeTransactionID,
            $receiptNo,
            (int) ($options['payment_ledger_id'] ?? 0)
        );
        if ($voucherID !== null) {
            $this->ci->CommonModel->data_update('hostel_fee_transactions', ['voucher_id' => $voucherID], ['id' => $feeTransactionID]);
            $this->ci->HostelFeeReceiptModel->setVoucher($receiptID, $voucherID);
        }

        return $this->ok('Payment recorded successfully', [
            'id' => $feeTransactionID,
            'paid_amount' => $newPaid,
            'discount_amount' => $newDiscount,
            'due_amount' => round((float) $transaction['amount'] - $newPaid - $newDiscount, 2),
            'status' => $status,
            'voucher_id' => $voucherID,
            'receipt_id' => $receiptID,
            'receipt_no' => $receiptNo,
            'receipt' => $this->buildReceipt($branchID, $receiptID),
        ]);
    }

    // ----------------------------------------------------------------
    // Receipt edit (Google Authenticator protected - config/two_factor.php)
    // ----------------------------------------------------------------

    /**
     * Corrects a receipt entered by mistake. Takes the same fields as
     * collectPayment(); a field that is not sent keeps its current value.
     * Everything moves together in one transaction:
     *  - the receipt row,
     *  - the fee row's paid/discount totals and status,
     *  - balance_after on this and later receipts of the same fee,
     *  - the linked accounting voucher (same voucher no, new amount/date/ledger),
     *  - an audit row in hostel_fee_receipt_edits.
     *
     * @param array{amount?:mixed, payment_mode?:?string, payment_date?:?string, reference_no?:?string,
     *     remarks?:?string, discount_amount?:mixed, discount_remarks?:?string, payment_ledger_id?:int} $changes
     */
    public function editReceipt(
        int $branchID,
        int $userID,
        string $userType,
        int $receiptID,
        array $changes,
        string $reason
    ): array {
        $reason = trim($reason);
        if ($receiptID <= 0 || $reason === '') {
            return $this->fail('receipt_id and reason are required');
        }

        /** @var CI_DB_driver $db */
        $db = $this->ci->db;
        $db->trans_begin();
        try {
            $receipt = $db->query(
                'SELECT * FROM hostel_fee_receipts WHERE id = ? AND fk_branchID = ? FOR UPDATE',
                [$receiptID, $branchID]
            )->row_array();
            if (!$receipt) {
                $db->trans_rollback();
                return $this->fail(NO_DATA_FOUND, 404);
            }
            $feeTransactionID = (int) $receipt['fee_transaction_id'];
            $transaction = $this->lockTransaction($branchID, $feeTransactionID);
            if (!$transaction) {
                $db->trans_rollback();
                return $this->fail(NO_DATA_FOUND, 404);
            }
            if ($transaction['status'] === 'cancelled') {
                $db->trans_rollback();
                return $this->fail("Fee is already 'cancelled'");
            }

            // A field not sent keeps the receipt's current value.
            $pick = static fn (string $key) => array_key_exists($key, $changes) ? $changes[$key] : $receipt[$key];
            $new = [
                'amount' => round((float) $pick('amount'), 2),
                'discount_amount' => round((float) $pick('discount_amount'), 2),
                'payment_mode' => $pick('payment_mode'),
                'payment_date' => (string) $pick('payment_date'),
                'reference_no' => $pick('reference_no'),
                'remarks' => $pick('remarks'),
            ];
            if ($new['amount'] <= 0 || $new['discount_amount'] < 0) {
                $db->trans_rollback();
                return $this->fail('Amount must be greater than 0 and discount cannot be negative');
            }
            if (!$this->isValidDate((string) $new['payment_date'])) {
                $db->trans_rollback();
                return $this->fail('Invalid payment_date, expected YYYY-MM-DD');
            }

            $amountDelta = round($new['amount'] - (float) $receipt['amount'], 2);
            $discountDelta = round($new['discount_amount'] - (float) $receipt['discount_amount'], 2);
            $newPaid = round((float) $transaction['paid_amount'] + $amountDelta, 2);
            $newDiscount = round((float) $transaction['discount_amount'] + $discountDelta, 2);
            if ($newPaid < 0 || $newDiscount < 0) {
                $db->trans_rollback();
                return $this->fail(PLEASE_TRY_AGAIN);
            }
            if ($newPaid + $newDiscount > (float) $transaction['amount'] + 0.001) {
                $paidByOthers = (float) $transaction['paid_amount'] - (float) $receipt['amount'];
                $maxAmount = round((float) $transaction['amount'] - $paidByOthers - $newDiscount, 2);
                $db->trans_rollback();
                return $this->fail('Payment plus discount exceeds fee amount (maximum amount for this receipt: '
                    . number_format(max(0, $maxAmount), 2, '.', '') . ')');
            }

            $old = array_intersect_key($receipt, $new + ['balance_after' => 0, 'voucher_id' => 0]);
            $modeChanged = strtolower(trim((string) $new['payment_mode']))
                !== strtolower(trim((string) $receipt['payment_mode']));
            $ledgerID = (int) ($changes['payment_ledger_id'] ?? 0);
            $nothingChanged = $amountDelta == 0 && $discountDelta == 0 && !$modeChanged && $ledgerID <= 0
                && $new['payment_date'] === $receipt['payment_date']
                && (string) $new['reference_no'] === (string) $receipt['reference_no']
                && (string) $new['remarks'] === (string) $receipt['remarks'];
            if ($nothingChanged) {
                $db->trans_rollback();
                return $this->fail('Nothing to update');
            }

            // Fee row: totals + status (discount audit only when the discount moved).
            $status = $this->resolveStatus((float) $transaction['amount'], $newPaid, $newDiscount);
            $this->ci->HostelFeeTransactionModel->updatePayment(
                $feeTransactionID,
                $newPaid,
                $status,
                $discountDelta != 0
                    ? $this->discountAudit($userID, $newDiscount, $changes['discount_remarks'] ?? null)
                    : []
            );

            // This receipt, and the running balance printed on it and on later receipts of this fee.
            $db->where('id', $receiptID)->update('hostel_fee_receipts', $new);
            $balanceDelta = $amountDelta + $discountDelta;
            if ($balanceDelta != 0) {
                $db->set('balance_after', 'balance_after - ' . $db->escape($balanceDelta), false)
                    ->where('fee_transaction_id', $feeTransactionID)
                    ->where('id >=', $receiptID)
                    ->update('hostel_fee_receipts');
            }

            // Accounts.
            $voucherID = $receipt['voucher_id'] !== null ? (int) $receipt['voucher_id'] : 0;
            if ($voucherID > 0) {
                $this->ci->hostelaccountingservice->updateFeeReceiptVoucher(
                    $voucherID,
                    $userID,
                    (string) $new['payment_date'],
                    $new['amount'],
                    $new['payment_mode'],
                    $modeChanged,
                    $ledgerID,
                    'Hostel fee receipt ' . $receipt['receipt_no'] . ' (edited)'
                );
            }

            $saved = $db->where('id', $receiptID)->get('hostel_fee_receipts')->row_array();
            $this->ci->CommonModel->data_insert('hostel_fee_receipt_edits', [
                'fk_branchID' => $branchID,
                'receipt_id' => $receiptID,
                'fee_transaction_id' => $feeTransactionID,
                'reason' => mb_substr($reason, 0, 500),
                'old_values' => json_encode($old),
                'new_values' => json_encode(
                    array_intersect_key($saved, $old) + ['payment_ledger_id' => $ledgerID ?: null]
                ),
                'voucher_id' => $voucherID ?: null,
                'edited_by' => $userID,
                'edited_by_type' => $userType === 'admin' ? 'admin' : 'staff',
            ]);

            if ($db->trans_status() === false) {
                $dbError = $db->error();
                $db->trans_rollback();
                return $this->failWithDetail(
                    'HostelFeeService::editReceipt',
                    'DB error [' . ($dbError['code'] ?? '') . '] ' . ($dbError['message'] ?? '')
                        . ' | last_query=' . $db->last_query()
                );
            }
            $db->trans_commit();
        } catch (Throwable $throwable) {
            $db->trans_rollback();
            log_message('error', 'HostelFeeService::editReceipt Error: ' . $throwable->getMessage());
            return $this->fail('Receipt not updated: ' . $throwable->getMessage(), 500);
        }

        // A receipt whose voucher was never posted (posting failed at collection) gets one now.
        if ($voucherID <= 0) {
            $feeTypeRows = $this->ci->CommonModel->showalldata(
                'hostel_fee_types',
                (int) $transaction['fee_type_id'],
                $branchID
            );
            $newVoucherID = $this->ci->hostelaccountingservice->createFeeReceiptVoucher(
                $branchID,
                $userID,
                (string) $new['payment_date'],
                $new['amount'],
                $feeTypeRows ? (string) $feeTypeRows[0]['category'] : 'other',
                $new['payment_mode'],
                $feeTransactionID,
                (string) $receipt['receipt_no'],
                $ledgerID
            );
            if ($newVoucherID !== null) {
                $this->ci->HostelFeeReceiptModel->setVoucher($receiptID, $newVoucherID);
            }
        }

        log_message('info', 'Hostel receipt ' . $receipt['receipt_no'] . ' edited by ' . $userType . ' ' . $userID
            . ' (branch ' . $branchID . ')');
        return $this->ok('Receipt updated successfully', [
            'receipt' => $this->buildReceipt($branchID, $receiptID),
            'fee' => $this->feeSummary($branchID, $feeTransactionID),
        ]);
    }

    // ----------------------------------------------------------------
    // Delete (admin only - enforced by the controller and api_access)
    // ----------------------------------------------------------------

    /**
     * Hard-deletes generated fee rows (regular fees or an opening balance)
     * that have no money collected against them: paid_amount = 0 and no
     * receipt. Anything with a payment is skipped, because its receipts
     * and accounting vouchers would be orphaned. Deleting frees the
     * billing period, so the fee can be generated again.
     *
     * Rows that can be deleted are deleted; the rest come back in
     * 'skipped' with a reason. All deletes run in one transaction.
     *
     * @param int[] $ids
     */
    public function deleteFees(int $branchID, int $userID, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id) => $id > 0)));
        if (!$ids) {
            return $this->fail(REQUIRED_FIELD);
        }
        if (count($ids) > 500) {
            return $this->fail('Maximum 500 fees can be deleted at once');
        }

        /** @var CI_DB_driver $db */
        $db = $this->ci->db;
        $deleted = [];
        $skipped = [];
        $db->trans_begin();
        try {
            foreach ($ids as $id) {
                $row = $this->lockTransaction($branchID, $id);
                if (!$row) {
                    $skipped[] = ['id' => $id, 'reason' => 'Fee not found'];
                    continue;
                }
                if ((float) $row['paid_amount'] > 0 || $this->ci->HostelFeeReceiptModel->countForFee($id) > 0) {
                    $skipped[] = ['id' => $id, 'reason' => 'Payment already collected - cannot delete'];
                    continue;
                }
                $this->ci->CommonModel->data_remove('hostel_fee_transactions', ['id' => $id, 'fk_branchID' => $branchID]);
                $deleted[] = [
                    'id' => $id,
                    'allocation_id' => (int) $row['allocation_id'],
                    'student_id' => (int) $row['student_id'],
                    'entry_type' => $row['entry_type'],
                    'amount' => (float) $row['amount'],
                    'billing_period_start' => $row['billing_period_start'],
                ];
            }
            if ($db->trans_status() === false) {
                $db->trans_rollback();
                return $this->fail(PLEASE_TRY_AGAIN, 500);
            }
            $db->trans_commit();
        } catch (Throwable $throwable) {
            $db->trans_rollback();
            log_message('error', 'HostelFeeService::deleteFees Error: ' . $throwable->getMessage());
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }

        if ($deleted) {
            log_message('info', 'Hostel fees deleted by admin ' . $userID . ' (branch ' . $branchID . '): ' . json_encode($deleted));
        }
        $data = ['deleted' => $deleted, 'skipped' => $skipped, 'deleted_count' => count($deleted), 'skipped_count' => count($skipped)];
        if (!$deleted) {
            return ['success' => false, 'code' => 400, 'message' => 'No fee deleted - ' . $skipped[0]['reason'], 'data' => $data];
        }
        return $this->ok(count($deleted) . ' fee(s) deleted' . ($skipped ? ', ' . count($skipped) . ' skipped' : ''), $data);
    }

    // ----------------------------------------------------------------
    // Discount
    // ----------------------------------------------------------------

    /**
     * Sets the total discount on a fee row (replaces, not adds - send 0 to
     * remove it). It can never exceed what is still unpaid
     * (amount - paid_amount), and the status is recomputed from it.
     */
    public function updateDiscount(int $branchID, int $userID, int $feeTransactionID, float $discountAmount, ?string $remarks): array
    {
        $discountAmount = round($discountAmount, 2);
        if ($feeTransactionID <= 0 || $discountAmount < 0) {
            return $this->fail(REQUIRED_FIELD);
        }

        /** @var CI_DB_driver $db */
        $db = $this->ci->db;
        $db->trans_begin();
        try {
            $transaction = $this->lockTransaction($branchID, $feeTransactionID);
            if (!$transaction) {
                $db->trans_rollback();
                return $this->fail(NO_DATA_FOUND, 404);
            }
            if ($transaction['status'] === 'cancelled') {
                $db->trans_rollback();
                return $this->fail("Fee is already 'cancelled'");
            }
            $maxDiscount = round((float) $transaction['amount'] - (float) $transaction['paid_amount'], 2);
            if ($discountAmount > $maxDiscount + 0.001) {
                $db->trans_rollback();
                return $this->fail('Discount cannot exceed unpaid amount (' . number_format($maxDiscount, 2, '.', '') . ')');
            }

            $status = $this->resolveStatus((float) $transaction['amount'], (float) $transaction['paid_amount'], $discountAmount);
            $this->ci->HostelFeeTransactionModel->updatePayment(
                $feeTransactionID,
                (float) $transaction['paid_amount'],
                $status,
                $this->discountAudit($userID, $discountAmount, $remarks)
            );
            if ($db->trans_status() === false) {
                $db->trans_rollback();
                return $this->fail(PLEASE_TRY_AGAIN, 500);
            }
            $db->trans_commit();
        } catch (Throwable $throwable) {
            $db->trans_rollback();
            log_message('error', 'HostelFeeService::updateDiscount Error: ' . $throwable->getMessage());
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }

        return $this->ok('Discount updated successfully', $this->feeSummary($branchID, $feeTransactionID));
    }

    /**
     * Discount given from the collect screen with no money received: added
     * on top of the fee's existing discount.
     */
    private function applyDiscountOnly(int $branchID, int $userID, int $feeTransactionID, float $discount, ?string $remarks): array
    {
        $rows = $this->ci->CommonModel->showalldata('hostel_fee_transactions', $feeTransactionID, $branchID);
        if (!$rows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        if (in_array($rows[0]['status'], ['paid', 'waived', 'cancelled'], true)) {
            return $this->fail("Fee is already '{$rows[0]['status']}'");
        }
        if ($discount > $this->dueOf($rows[0]) + 0.001) {
            return $this->fail('Discount exceeds due amount');
        }
        $result = $this->updateDiscount($branchID, $userID, $feeTransactionID, (float) $rows[0]['discount_amount'] + $discount, $remarks);
        if ($result['success']) {
            $result['message'] = 'Discount applied successfully';
            $result['data'] += ['receipt_id' => null, 'receipt_no' => null, 'receipt' => null, 'voucher_id' => null];
        }
        return $result;
    }

    // ----------------------------------------------------------------
    // Opening balance (previous dues carried in at allocation)
    // ----------------------------------------------------------------

    /**
     * Creates or updates the allocation's single opening-balance fee row.
     * It is an ordinary hostel_fee_transactions row (fee type "Opening
     * Balance", category 'other', entry_type 'opening_balance'), so it
     * shows in the pending fee list and is collected/discounted like any
     * other fee. Must run inside the caller's db transaction.
     *
     * On update the amount cannot go below what is already paid +
     * discounted; amount 0 on a row with nothing settled cancels it.
     */
    public function saveOpeningBalance(int $branchID, int $userID, array $allocation, float $amount, ?string $remarks, ?string $dueDate = null): array
    {
        $amount = round($amount, 2);
        if ($amount < 0) {
            return $this->fail('Opening balance cannot be negative');
        }
        $dueDate = $dueDate ?: (string) $allocation['allocation_date'];
        if (!$this->isValidDate($dueDate)) {
            return $this->fail('Invalid opening_balance_due_date, expected YYYY-MM-DD');
        }
        $remarks = trim((string) $remarks) !== '' ? mb_substr(trim((string) $remarks), 0, 500) : null;

        $existing = $this->ci->HostelFeeTransactionModel->openingBalanceForAllocation($branchID, (int) $allocation['id']);
        if (!$existing) {
            if ($amount <= 0) {
                return $this->ok('No opening balance', null);
            }
            $feeTypeID = $this->openingBalanceFeeTypeID($branchID, $userID);
            if ($feeTypeID <= 0) {
                return $this->fail(PLEASE_TRY_AGAIN, 500);
            }
            $id = $this->ci->HostelFeeTransactionModel->insertTransaction([
                'fk_branchID' => $branchID,
                'allocation_id' => (int) $allocation['id'],
                'student_id' => (int) $allocation['student_id'],
                'session_id' => (int) $allocation['session_id'],
                'fee_type_id' => $feeTypeID,
                'fee_structure_id' => null,
                'entry_type' => 'opening_balance',
                'billing_period_start' => (string) $allocation['allocation_date'],
                'billing_period_end' => null,
                'due_date' => $dueDate,
                'amount' => $amount,
                'paid_amount' => 0,
                'discount_amount' => 0,
                'status' => 'pending',
                'remarks' => $remarks,
                'created_by' => $userID,
            ]);
            if ($id <= 0) {
                return $this->fail(PLEASE_TRY_AGAIN, 500);
            }
            return $this->ok('Opening balance added successfully', $this->feeSummary($branchID, $id));
        }

        $settled = round((float) $existing['paid_amount'] + (float) $existing['discount_amount'], 2);
        if ($amount + 0.001 < $settled) {
            return $this->fail('Opening balance cannot be less than amount already paid/discounted (' . number_format($settled, 2, '.', '') . ')');
        }
        $status = $amount <= 0 ? 'cancelled' : $this->resolveStatus($amount, (float) $existing['paid_amount'], (float) $existing['discount_amount']);
        $this->ci->CommonModel->data_update('hostel_fee_transactions', [
            'amount' => $amount,
            'status' => $status,
            'due_date' => $dueDate,
            'remarks' => $remarks ?? $existing['remarks'],
        ], ['id' => (int) $existing['id']]);

        return $this->ok('Opening balance updated successfully', $this->feeSummary($branchID, (int) $existing['id']));
    }

    public function openingBalanceSummary(int $branchID, int $allocationID): ?array
    {
        $rows = $this->ci->HostelFeeTransactionModel->search($branchID, ['allocation_id' => $allocationID, 'entry_type' => 'opening_balance'], 0, 1);
        return $rows ? $this->summaryFromRow($rows[0]) : null;
    }

    private function openingBalanceFeeTypeID(int $branchID, int $userID): int
    {
        $feeType = $this->ci->HostelFeeTypeModel->findByName($branchID, self::OPENING_BALANCE_FEE_TYPE);
        if ($feeType) {
            return (int) $feeType['id'];
        }
        return (int) $this->ci->CommonModel->data_insert('hostel_fee_types', [
            'fk_branchID' => $branchID,
            'name' => self::OPENING_BALANCE_FEE_TYPE,
            'category' => 'other',
            'frequency' => 'one_time',
            'status' => 'active',
            'created_by' => $userID,
        ]);
    }

    // ----------------------------------------------------------------
    // Shared helpers
    // ----------------------------------------------------------------

    private function lockTransaction(int $branchID, int $feeTransactionID): ?array
    {
        /** @var CI_DB_driver $db */
        $db = $this->ci->db;
        $row = $db
            ->query('SELECT * FROM hostel_fee_transactions WHERE id = ? AND fk_branchID = ? FOR UPDATE', [$feeTransactionID, $branchID])
            ->row_array();
        return $row ?: null;
    }

    private function dueOf(array $transaction): float
    {
        return round((float) $transaction['amount'] - (float) $transaction['paid_amount'] - (float) ($transaction['discount_amount'] ?? 0), 2);
    }

    /**
     * Fully settled with no money received = 'waived'; otherwise paid /
     * partial / pending by what is left.
     */
    private function resolveStatus(float $amount, float $paid, float $discount): string
    {
        if ($paid + $discount + 0.001 >= $amount) {
            return $paid <= 0 && $discount > 0 ? 'waived' : 'paid';
        }
        return $paid > 0 || $discount > 0 ? 'partial' : 'pending';
    }

    private function discountAudit(int $userID, float $totalDiscount, ?string $remarks): array
    {
        $audit = [
            'discount_amount' => $totalDiscount,
            'discount_by' => $userID,
            'discount_at' => date('Y-m-d H:i:s'),
        ];
        // No new remark keeps the previous one; removing the discount clears it.
        $remarks = trim((string) $remarks);
        if ($remarks !== '') {
            $audit['discount_remarks'] = mb_substr($remarks, 0, 255);
        } elseif ($totalDiscount <= 0) {
            $audit['discount_remarks'] = null;
        }
        return $audit;
    }

    private function feeSummary(int $branchID, int $feeTransactionID): array
    {
        $rows = $this->ci->CommonModel->showalldata('hostel_fee_transactions', $feeTransactionID, $branchID);
        return $rows ? $this->summaryFromRow($rows[0]) : ['id' => $feeTransactionID];
    }

    private function summaryFromRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'allocation_id' => (int) $row['allocation_id'],
            'student_id' => (int) $row['student_id'],
            'entry_type' => $row['entry_type'],
            'amount' => (float) $row['amount'],
            'paid_amount' => (float) $row['paid_amount'],
            'discount_amount' => (float) $row['discount_amount'],
            'due_amount' => $this->dueOf($row),
            'status' => $row['status'],
            'due_date' => $row['due_date'],
            'discount_remarks' => $row['discount_remarks'],
            'remarks' => $row['remarks'],
        ];
    }

    /**
     * Printable receipt payload: school header + receipt + student + fee.
     */
    public function buildReceipt(int $branchID, int $receiptID = 0, string $receiptNo = ''): ?array
    {
        $row = $this->ci->HostelFeeReceiptModel->getReceipt($branchID, $receiptID, $receiptNo);
        if (!$row) {
            return null;
        }

        /** @var CI_DB_query_builder $db */
        $db = $this->ci->db;
        $settings = $db->select('name, address, logo')->from('settings')->where('fk_branchId', $branchID)->limit(1)->get()->row_array() ?: [];
        $branch = $db->select('branch_name, email, conatct_number')->from('branch')->where('branch_id', $branchID)->limit(1)->get()->row_array() ?: [];

        $amount = (float) $row['amount'];
        $rupees = (int) floor($amount);
        $paise = (int) round(($amount - $rupees) * 100);
        $words = $this->amountFormatter()->numberInWords($rupees) . ' Rupees';
        if ($paise > 0) {
            $words .= ' and ' . $this->amountFormatter()->numberInWords($paise) . ' Paise';
        }

        return [
            'school' => [
                'name' => $settings['name'] ?? ($branch['branch_name'] ?? ''),
                'address' => $settings['address'] ?? '',
                'phone' => $branch['conatct_number'] ?? '',
                'email' => $branch['email'] ?? '',
                'logo' => !empty($settings['logo']) ? base_url('uploads/branch/logo/' . $settings['logo']) : '',
            ],
            'receipt' => [
                'id' => (int) $row['id'],
                'receipt_no' => $row['receipt_no'],
                'payment_date' => $row['payment_date'],
                'payment_mode' => $row['payment_mode'],
                'reference_no' => $row['reference_no'],
                'remarks' => $row['remarks'],
                'amount' => $amount,
                'discount_amount' => (float) $row['discount_amount'],
                'amount_in_words' => $words . ' Only',
                'balance_after' => (float) $row['balance_after'],
                'voucher_id' => $row['voucher_id'] !== null ? (int) $row['voucher_id'] : null,
                'received_by' => $row['received_by_name'],
                'created_at' => $row['created_at'],
            ],
            'student' => [
                'id' => (int) $row['student_id'],
                'name' => $row['student_name'],
                'admission_no' => $row['admission_no'],
                'roll_no' => $row['roll_no'],
                'father_name' => $row['father_name'],
                'mobileno' => $row['mobileno'],
                'class_id' => $row['class_id'] !== null ? (int) $row['class_id'] : null,
                'class_name' => $row['class_name'],
                'section_id' => $row['section_id'] !== null ? (int) $row['section_id'] : null,
                'section_name' => $row['section_name'],
                'session_id' => (int) $row['session_id'],
            ],
            'hostel' => [
                'allocation_id' => (int) $row['allocation_id'],
                'hostel_name' => $row['hostel_name'],
                'building_name' => $row['building_name'],
                'floor_name' => $row['floor_name'],
                'room_number' => $row['room_number'],
                'bed_number' => $row['bed_number'],
            ],
            'fee' => [
                'fee_transaction_id' => (int) $row['fee_transaction_id'],
                'fee_type_name' => $row['fee_type_name'],
                'category' => $row['category'],
                'entry_type' => $row['entry_type'],
                'billing_period_start' => $row['billing_period_start'],
                'billing_period_end' => $row['billing_period_end'],
                'due_date' => $row['due_date'],
                'total_amount' => (float) $row['fee_amount'],
                'total_paid' => (float) $row['fee_paid_amount'],
                'total_discount' => (float) $row['fee_discount_amount'],
                'due_amount' => round((float) $row['fee_amount'] - (float) $row['fee_paid_amount'] - (float) $row['fee_discount_amount'], 2),
                'status' => $row['fee_status'],
            ],
        ];
    }

    private function amountFormatter(): CertificateValueFormatter
    {
        if (!class_exists('CertificateValueFormatter', false)) {
            require_once APPPATH . 'libraries/certificates/CertificateValueFormatter.php';
        }
        return new CertificateValueFormatter();
    }

    private function isValidDate(string $date): bool
    {
        $parsed = DateTime::createFromFormat('!Y-m-d', $date);
        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }

    private function ok(string $message, $data, int $code = 200): array
    {
        return ['success' => true, 'code' => $code, 'message' => $message, 'data' => $data];
    }

    private function fail(string $message, int $code = 400): array
    {
        return ['success' => false, 'code' => $code, 'message' => $message, 'data' => []];
    }

    /**
     * Logs the real failure and returns the generic 500. Outside production
     * the detail is also returned in data.error so it can be seen directly.
     */
    private function failWithDetail(string $context, string $detail): array
    {
        log_message('error', $context . ' Error: ' . $detail);
        // log_threshold is 0 in config.php, so also write to PHP's error log.
        error_log($context . ' Error: ' . $detail);
        $result = $this->fail(PLEASE_TRY_AGAIN, 500);
        // TEMP DEBUG: returned in every environment to diagnose the live
        // HostelFee/collect failure. Restore the ENVIRONMENT !== 'production'
        // guard once fixed - this exposes SQL in the API response.
        $result['data'] = ['error' => $detail];
        return $result;
    }
}
