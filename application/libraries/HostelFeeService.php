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
     * @param array{type?:string, reference_no?:?string, remarks?:?string} $options
     */
    public function collectPayment(int $branchID, int $userID, int $feeTransactionID, float $amount, ?string $paymentMode, ?string $paymentDate = null, array $options = []): array
    {
        if ($amount <= 0 || $feeTransactionID <= 0) {
            return $this->fail(REQUIRED_FIELD);
        }
        $receiptDate = $paymentDate ?: date('Y-m-d');
        if (!$this->isValidDate($receiptDate)) {
            return $this->fail('Invalid payment_date, expected YYYY-MM-DD');
        }

        $db = $this->ci->db;
        $db->trans_begin();
        try {
            $transaction = $db
                ->query('SELECT * FROM hostel_fee_transactions WHERE id = ? AND fk_branchID = ? FOR UPDATE', [$feeTransactionID, $branchID])
                ->row_array();
            if (!$transaction) {
                $db->trans_rollback();
                return $this->fail(NO_DATA_FOUND, 404);
            }
            if (in_array($transaction['status'], ['paid', 'waived', 'cancelled'], true)) {
                $db->trans_rollback();
                return $this->fail("Fee is already '{$transaction['status']}'");
            }

            $due = round((float) $transaction['amount'] - (float) $transaction['paid_amount'], 2);
            if ($amount > $due + 0.001) {
                $db->trans_rollback();
                return $this->fail('Payment exceeds due amount');
            }

            $newPaid = round((float) $transaction['paid_amount'] + $amount, 2);
            $status = $newPaid >= (float) $transaction['amount'] ? 'paid' : 'partial';
            $this->ci->HostelFeeTransactionModel->updatePayment($feeTransactionID, $newPaid, $status);

            $sequence = $this->ci->HostelFeeReceiptModel->nextSequence($branchID);
            $receiptNo = $this->ci->HostelFeeReceiptModel->formatReceiptNo($sequence);
            $receiptID = $this->ci->HostelFeeReceiptModel->insertReceipt([
                'fk_branchID' => $branchID,
                'receipt_seq' => $sequence,
                'receipt_no' => $receiptNo,
                'fee_transaction_id' => $feeTransactionID,
                'allocation_id' => (int) $transaction['allocation_id'],
                'student_id' => (int) $transaction['student_id'],
                'session_id' => (int) $transaction['session_id'],
                'amount' => $amount,
                'balance_after' => round((float) $transaction['amount'] - $newPaid, 2),
                'payment_mode' => $paymentMode,
                'payment_date' => $receiptDate,
                'reference_no' => $options['reference_no'] ?? null,
                'remarks' => $options['remarks'] ?? null,
                'received_by' => $userID,
                'received_by_type' => ($options['type'] ?? 'staff') === 'admin' ? 'admin' : 'staff',
            ]);

            if ($db->trans_status() === false || $receiptID <= 0) {
                $db->trans_rollback();
                return $this->fail(PLEASE_TRY_AGAIN, 500);
            }
            $db->trans_commit();
        } catch (Throwable $throwable) {
            $db->trans_rollback();
            log_message('error', 'HostelFeeService::collectPayment Error: ' . $throwable->getMessage());
            return $this->fail(PLEASE_TRY_AGAIN, 500);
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
            $feeTransactionID
        );
        if ($voucherID !== null) {
            $this->ci->CommonModel->data_update('hostel_fee_transactions', ['voucher_id' => $voucherID], ['id' => $feeTransactionID]);
            $this->ci->HostelFeeReceiptModel->setVoucher($receiptID, $voucherID);
        }

        return $this->ok('Payment recorded successfully', [
            'id' => $feeTransactionID,
            'paid_amount' => $newPaid,
            'status' => $status,
            'voucher_id' => $voucherID,
            'receipt_id' => $receiptID,
            'receipt_no' => $receiptNo,
            'receipt' => $this->buildReceipt($branchID, $receiptID),
        ]);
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

        $settings = $this->ci->db->select('name, address, logo')->from('settings')->where('fk_branchId', $branchID)->limit(1)->get()->row_array() ?: [];
        $branch = $this->ci->db->select('branch_name, email, conatct_number')->from('branch')->where('branch_id', $branchID)->limit(1)->get()->row_array() ?: [];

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
                'billing_period_start' => $row['billing_period_start'],
                'billing_period_end' => $row['billing_period_end'],
                'due_date' => $row['due_date'],
                'total_amount' => (float) $row['fee_amount'],
                'total_paid' => (float) $row['fee_paid_amount'],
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
}
