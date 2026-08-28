<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Final settlement snapshot for a hostel exit: outstanding fees vs.
 * refundable security deposit. Outstanding fees and the deposit refund
 * are two independent cash movements (fees are paid by the student,
 * refund is paid by the school) - deliberately not netted against each
 * other, matching how sections 21/24 of the spec describe them as
 * separate figures with separate "cannot exceed" caps.
 */
final class HostelSettlementService
{
    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('CommonModel');
        $this->ci->load->model('HostelFeeTransactionModel');
        $this->ci->load->model('HostelSecurityDepositModel');
        $this->ci->load->model('HostelSettlementModel');
    }

    public function computeSettlement(int $branchID, int $exitID): array
    {
        $exitRows = $this->ci->CommonModel->showalldata('hostel_exits', $exitID, $branchID);
        if (!$exitRows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $exit = $exitRows[0];
        $allocationID = (int) $exit['allocation_id'];

        $outstanding = $this->ci->HostelFeeTransactionModel->outstandingByCategoryForAllocation($branchID, $allocationID);
        $pendingFee = round($outstanding['admission'] + $outstanding['recurring'], 2);
        $pendingMess = round($outstanding['mess'], 2);
        $otherCharges = round($outstanding['other'], 2);
        $totalOutstanding = round($pendingFee + $pendingMess + $otherCharges, 2);

        $deposit = $this->ci->HostelSecurityDepositModel->findByAllocation($branchID, $allocationID);
        $depositOriginal = $deposit ? (float) $deposit['original_amount'] : 0.0;
        $depositDeductions = $deposit ? (float) $deposit['total_deducted'] : 0.0;
        $depositRefunded = $deposit ? (float) $deposit['total_refunded'] : 0.0;
        $depositRefundable = round($depositOriginal - $depositDeductions - $depositRefunded, 2);

        $status = $this->deriveStatus($totalOutstanding, $depositRefundable);

        $data = [
            'fk_branchID' => $branchID,
            'exit_id' => $exitID,
            'allocation_id' => $allocationID,
            'student_id' => (int) $exit['student_id'],
            'session_id' => (int) $exit['session_id'],
            'pending_fee_amount' => $pendingFee,
            'pending_mess_amount' => $pendingMess,
            'other_charges' => $otherCharges,
            'total_outstanding' => $totalOutstanding,
            'deposit_original' => $depositOriginal,
            'deposit_deductions' => $depositDeductions,
            'deposit_refundable' => $depositRefundable,
            'final_payable' => $totalOutstanding,
            'final_refundable' => $depositRefundable,
            'status' => $status,
        ];

        $existing = $this->ci->HostelSettlementModel->findByExit($branchID, $exitID);
        if ($existing === null) {
            $id = $this->ci->HostelSettlementModel->insertSettlement($data);
        } else {
            $id = (int) $existing['id'];
            $this->ci->HostelSettlementModel->updateSettlement($id, $data);
        }

        $data['id'] = $id;
        return $this->ok('Settlement computed successfully', $data);
    }

    public function finalizeSettlement(int $branchID, int $userID, int $exitID, string $remarks = ''): array
    {
        $computed = $this->computeSettlement($branchID, $exitID);
        if (!$computed['success']) {
            return $computed;
        }

        $settlementID = (int) $computed['data']['id'];
        $update = [
            'status' => 'completed',
            'remarks' => $remarks !== '' ? $remarks : null,
            'settled_by' => $userID,
            'settled_at' => date('Y-m-d H:i:s'),
        ];
        $this->ci->HostelSettlementModel->updateSettlement($settlementID, $update);

        $result = array_merge($computed['data'], $update);
        return $this->ok('Settlement finalized successfully', $result);
    }

    /**
     * 'completed' when both sides are cleared, 'partially_settled' when
     * exactly one side is cleared, 'pending' when neither is.
     */
    private function deriveStatus(float $totalOutstanding, float $depositRefundable): string
    {
        $feesCleared = $totalOutstanding <= 0.001;
        $depositCleared = $depositRefundable <= 0.001;
        if ($feesCleared && $depositCleared) {
            return 'completed';
        }
        if ($feesCleared || $depositCleared) {
            return 'partially_settled';
        }
        return 'pending';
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
