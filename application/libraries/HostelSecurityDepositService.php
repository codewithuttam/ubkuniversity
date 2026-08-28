<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Refundable hostel security deposit: receipt, deduction (remarks
 * mandatory), and refund (remarks mandatory, capped at the remaining
 * refundable balance, supports multiple partial refunds). All money
 * movements are appended to hostel_security_deposit_transactions and
 * never edited or deleted; hostel_security_deposits carries only the
 * running totals so refundable = original - deducted - refunded is
 * always a single-row read.
 */
final class HostelSecurityDepositService
{
    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('CommonModel');
        $this->ci->load->model('HostelSecurityDepositModel');
        $this->ci->load->model('HostelSecurityDepositTransactionModel');
        $this->ci->load->library('HostelAccountingService');
    }

    public function receiveDeposit(int $branchID, int $userID, int $allocationID, float $amount, ?string $paymentMode, ?string $referenceNo, string $remarks): array
    {
        if ($amount <= 0) {
            return $this->fail(REQUIRED_FIELD);
        }
        $allocationRows = $this->ci->CommonModel->showalldata('hostel_allocations', $allocationID, $branchID);
        if (!$allocationRows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $allocation = $allocationRows[0];

        $deposit = $this->ci->HostelSecurityDepositModel->findByAllocation($branchID, $allocationID);

        $db = $this->ci->db;
        $db->trans_start();

        if ($deposit === null) {
            $depositID = $this->ci->HostelSecurityDepositModel->insertDeposit([
                'fk_branchID' => $branchID,
                'allocation_id' => $allocationID,
                'student_id' => (int) $allocation['student_id'],
                'session_id' => (int) $allocation['session_id'],
                'original_amount' => 0,
                'total_deducted' => 0,
                'total_refunded' => 0,
                'status' => 'pending',
                'created_by' => $userID,
            ]);
        } else {
            $depositID = (int) $deposit['id'];
        }

        $txID = $this->ci->HostelSecurityDepositTransactionModel->insertTransaction([
            'fk_branchID' => $branchID,
            'deposit_id' => $depositID,
            'type' => 'receipt',
            'amount' => $amount,
            'payment_mode' => $paymentMode,
            'reference_no' => $referenceNo,
            'remarks' => $remarks !== '' ? $remarks : 'Security deposit received',
            'created_by' => $userID,
        ]);
        $this->ci->HostelSecurityDepositModel->applyTransaction($depositID, 'receipt', $amount, 'received');

        $db->trans_complete();
        if ($db->trans_status() === false) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }

        $voucherID = $this->ci->hostelaccountingservice->createDepositReceiptVoucher($branchID, $userID, date('Y-m-d'), $amount, $paymentMode, $txID);
        if ($voucherID !== null) {
            $this->ci->CommonModel->data_update('hostel_security_deposit_transactions', ['voucher_id' => $voucherID], ['id' => $txID]);
        }

        return $this->ok('Security deposit received successfully', $this->summary($branchID, $depositID));
    }

    public function deduct(int $branchID, int $userID, int $allocationID, float $amount, string $deductionType, string $remarks): array
    {
        if (trim($remarks) === '') {
            return $this->fail('A remark is mandatory for a security deposit deduction');
        }
        if ($amount <= 0 || trim($deductionType) === '') {
            return $this->fail(REQUIRED_FIELD);
        }

        $deposit = $this->ci->HostelSecurityDepositModel->findByAllocation($branchID, $allocationID);
        if ($deposit === null) {
            return $this->fail('No security deposit found for this allocation');
        }

        $remaining = round((float) $deposit['original_amount'] - (float) $deposit['total_deducted'] - (float) $deposit['total_refunded'], 2);
        if ($amount > $remaining + 0.001) {
            return $this->fail('Deduction exceeds the remaining deposit balance (' . $remaining . ')');
        }

        $depositID = (int) $deposit['id'];
        $newStatus = $this->deriveStatus((float) $deposit['original_amount'], (float) $deposit['total_deducted'] + $amount, (float) $deposit['total_refunded']);

        $db = $this->ci->db;
        $db->trans_start();

        $txID = $this->ci->HostelSecurityDepositTransactionModel->insertTransaction([
            'fk_branchID' => $branchID,
            'deposit_id' => $depositID,
            'type' => 'deduction',
            'amount' => $amount,
            'deduction_type' => $deductionType,
            'remarks' => $remarks,
            'created_by' => $userID,
        ]);
        $this->ci->HostelSecurityDepositModel->applyTransaction($depositID, 'deduction', $amount, $newStatus);

        $db->trans_complete();
        if ($db->trans_status() === false) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }

        $voucherID = $this->ci->hostelaccountingservice->createDepositDeductionVoucher($branchID, $userID, date('Y-m-d'), $amount, $txID);
        if ($voucherID !== null) {
            $this->ci->CommonModel->data_update('hostel_security_deposit_transactions', ['voucher_id' => $voucherID], ['id' => $txID]);
        }

        return $this->ok('Deduction recorded successfully', $this->summary($branchID, $depositID));
    }

    public function refund(int $branchID, int $userID, int $allocationID, float $amount, ?string $paymentMode, ?string $referenceNo, string $remarks): array
    {
        if (trim($remarks) === '') {
            return $this->fail('A remark is mandatory for a security deposit refund');
        }
        if ($amount <= 0) {
            return $this->fail(REQUIRED_FIELD);
        }

        $deposit = $this->ci->HostelSecurityDepositModel->findByAllocation($branchID, $allocationID);
        if ($deposit === null) {
            return $this->fail('No security deposit found for this allocation');
        }

        $remaining = round((float) $deposit['original_amount'] - (float) $deposit['total_deducted'] - (float) $deposit['total_refunded'], 2);
        if ($amount > $remaining + 0.001) {
            return $this->fail('Refund exceeds the remaining refundable balance (' . $remaining . ')');
        }

        $depositID = (int) $deposit['id'];
        $newStatus = $this->deriveStatus((float) $deposit['original_amount'], (float) $deposit['total_deducted'], (float) $deposit['total_refunded'] + $amount);

        $db = $this->ci->db;
        $db->trans_start();

        $txID = $this->ci->HostelSecurityDepositTransactionModel->insertTransaction([
            'fk_branchID' => $branchID,
            'deposit_id' => $depositID,
            'type' => 'refund',
            'amount' => $amount,
            'payment_mode' => $paymentMode,
            'reference_no' => $referenceNo,
            'remarks' => $remarks,
            'created_by' => $userID,
        ]);
        $this->ci->HostelSecurityDepositModel->applyTransaction($depositID, 'refund', $amount, $newStatus);

        $db->trans_complete();
        if ($db->trans_status() === false) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }

        $voucherID = $this->ci->hostelaccountingservice->createDepositRefundVoucher($branchID, $userID, date('Y-m-d'), $amount, $paymentMode, $txID);
        if ($voucherID !== null) {
            $this->ci->CommonModel->data_update('hostel_security_deposit_transactions', ['voucher_id' => $voucherID], ['id' => $txID]);
        }

        return $this->ok('Refund recorded successfully', $this->summary($branchID, $depositID));
    }

    public function summary(int $branchID, int $depositID): array
    {
        $rows = $this->ci->CommonModel->showalldata('hostel_security_deposits', $depositID, $branchID);
        $deposit = $rows ? $rows[0] : [];
        $refundable = round((float) ($deposit['original_amount'] ?? 0) - (float) ($deposit['total_deducted'] ?? 0) - (float) ($deposit['total_refunded'] ?? 0), 2);
        $deposit['refundable_amount'] = $refundable;
        return $deposit;
    }

    /**
     * Deterministic status from the three running totals: fully consumed
     * (remaining <= 0) is 'fully_refunded' if any refund contributed to
     * emptying it, otherwise 'forfeited' (consumed entirely by
     * deductions). Not yet fully consumed but touched by a refund is
     * 'partially_refunded'; touched only by deductions is
     * 'partially_deducted'; untouched is 'received'.
     */
    private function deriveStatus(float $originalAmount, float $totalDeducted, float $totalRefunded): string
    {
        $remaining = round($originalAmount - $totalDeducted - $totalRefunded, 2);
        if ($remaining <= 0.001) {
            return $totalRefunded > 0 ? 'fully_refunded' : 'forfeited';
        }
        if ($totalRefunded > 0) {
            return 'partially_refunded';
        }
        if ($totalDeducted > 0) {
            return 'partially_deducted';
        }
        return 'received';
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
