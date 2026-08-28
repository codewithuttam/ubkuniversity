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

    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('CommonModel');
        $this->ci->load->model('HostelFeeTypeModel');
        $this->ci->load->model('HostelFeeStructureModel');
        $this->ci->load->model('HostelFeeTransactionModel');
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

    public function collectPayment(int $branchID, int $userID, int $feeTransactionID, float $amount, ?string $paymentMode, ?string $paymentDate = null): array
    {
        if ($amount <= 0) {
            return $this->fail(REQUIRED_FIELD);
        }
        $rows = $this->ci->CommonModel->showalldata('hostel_fee_transactions', $feeTransactionID, $branchID);
        if (!$rows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $transaction = $rows[0];
        if (in_array($transaction['status'], ['paid', 'waived', 'cancelled'], true)) {
            return $this->fail("Fee is already '{$transaction['status']}'");
        }

        $due = round((float) $transaction['amount'] - (float) $transaction['paid_amount'], 2);
        if ($amount > $due + 0.001) {
            return $this->fail('Payment exceeds due amount');
        }

        $newPaid = round((float) $transaction['paid_amount'] + $amount, 2);
        $status = $newPaid >= (float) $transaction['amount'] ? 'paid' : 'partial';

        $db = $this->ci->db;
        $db->trans_start();
        $this->ci->HostelFeeTransactionModel->updatePayment($feeTransactionID, $newPaid, $status);
        $db->trans_complete();
        if ($db->trans_status() === false) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }

        $receiptDate = $paymentDate ?: date('Y-m-d');
        $voucherID = $this->ci->hostelaccountingservice->createFeeReceiptVoucher(
            $branchID,
            $userID,
            $receiptDate,
            $amount,
            (string) $transaction['category'],
            $paymentMode,
            $feeTransactionID
        );
        if ($voucherID !== null) {
            $this->ci->CommonModel->data_update('hostel_fee_transactions', ['voucher_id' => $voucherID], ['id' => $feeTransactionID]);
        }

        return $this->ok('Payment recorded successfully', [
            'id' => $feeTransactionID,
            'paid_amount' => $newPaid,
            'status' => $status,
            'voucher_id' => $voucherID,
        ]);
    }

    private function ok(string $message, $data, int $code = 200): array
    {
        return ['success' => true, 'code' => $code, 'message' => $message, 'data' => $data];
    }

    private function fail(string $message, int $code = 400): array
    {
        return ['success' => false, 'code' => $code, 'message' => $message, 'data' => []];
    }
}
