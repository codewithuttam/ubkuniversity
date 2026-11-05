<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Posts online-admission application / registration fee receipts (and their
 * refunds) into the existing double-entry accounts via
 * AccountingService::createVoucher(), the same way HostelAccountingService
 * does: Dr Cash/Bank, Cr the fee's income ledger (ADM-APP / ADM-REG, added by
 * the Phase 8 SQL). Best effort: a failed posting is logged and never blocks
 * the payment (voucher_id stays null).
 *
 * The admission fee is NOT posted here - decision D4: it is entered through
 * the existing Step 3 fee screen after conversion, which posts it.
 * Called after the payment transaction has committed.
 */
final class AdmissionAccountingService
{
    private const LEDGERS = ['application' => 'ADM-APP', 'registration' => 'ADM-REG'];

    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
    }

    public static function posts(string $feeType): bool
    {
        return isset(self::LEDGERS[$feeType]);
    }

    public function receipt(int $branchID, int $createdBy, array $payment, string $applicationNo): ?int
    {
        return $this->post($branchID, $createdBy, $payment, $applicationNo, false);
    }

    public function refund(int $branchID, int $createdBy, array $payment, string $applicationNo, float $amount): ?int
    {
        return $this->post($branchID, $createdBy, ['amount' => $amount] + $payment, $applicationNo, true);
    }

    private function post(int $branchID, int $createdBy, array $payment, string $applicationNo, bool $isRefund): ?int
    {
        $feeType = (string) $payment['fee_type'];
        $amount = round((float) $payment['amount'], 2);
        if (!self::posts($feeType) || $amount <= 0) {
            return null;
        }
        try {
            $this->ci->load->library('AccountingService');
            $this->ci->load->model('Account_model');
            $income = $this->ci->db->select('id')->from('account_ledgers')->where('code', self::LEDGERS[$feeType])->limit(1)->get()->row_array();
            if (!$income) {
                throw new RuntimeException('Ledger ' . self::LEDGERS[$feeType] . ' is missing (run the Phase 8 SQL)');
            }
            $cash = $this->cashOrBank((string) $payment['payment_method']);
            $label = ucfirst($feeType) . ' fee';
            $entries = [
                ['ledger_id' => $cash, 'amount' => $amount, 'entry_type' => $isRefund ? 'Cr' : 'Dr', 'line_narration' => $isRefund ? 'Admission ' . $label . ' refunded' : 'Admission ' . $label . ' received'],
                ['ledger_id' => (int) $income['id'], 'amount' => $amount, 'entry_type' => $isRefund ? 'Dr' : 'Cr', 'line_narration' => 'Admission ' . $label . ' income'],
            ];
            return $this->ci->accountingservice->createVoucher([
                'voucher_type' => $isRefund ? 'Payment' : 'Receipt',
                'date' => date('Y-m-d', strtotime((string) ($isRefund ? 'now' : ($payment['paid_at'] ?? 'now')))),
                'branch_id' => $branchID,
                'created_by' => $createdBy > 0 ? $createdBy : $branchID,
                'reference_module' => $isRefund ? 'admission_fee_refund' : 'admission_' . $feeType . '_fee',
                'reference_id' => (int) $payment['id'],
                'narration' => ($isRefund ? 'Refund of admission ' : 'Online admission ') . $label . ' - application ' . $applicationNo . ' - receipt ' . ($payment['receipt_no'] ?? ''),
                'entries' => $entries,
            ]);
        } catch (Throwable $throwable) {
            log_message('error', 'AdmissionAccountingService: ' . $throwable->getMessage());
            return null;
        }
    }

    private function cashOrBank(string $method): int
    {
        $names = $method === 'cash' ? ['Main Cash Account', 'Cash Account'] : ['Main Bank Account', 'State Bank of India', 'Bank Account'];
        foreach ($names as $name) {
            $ledger = $this->ci->Account_model->get_ledger_by_name($name, 'asset');
            if (!empty($ledger)) {
                return (int) $ledger['id'];
            }
        }
        return $method === 'cash' ? 1 : 2;
    }
}
