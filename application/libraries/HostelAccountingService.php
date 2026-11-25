<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Posts Hostel Management transactions (fee receipt, security deposit
 * receipt/deduction/refund) into the existing double-entry accounting
 * module via AccountingService::createVoucher(). Modeled directly on
 * AssetAccountingService.php - same ledger-resolution and
 * best-effort-with-logging pattern (a failed posting never blocks the
 * hostel-side transaction; it's logged and the voucher_id stays null).
 */
final class HostelAccountingService
{
    private CI_Controller $ci;
    private Account_model $accountModel;
    private AccountingService $accountingService;

    public function __construct(array $params = [])
    {
        $this->ci = get_instance();

        $accountModel = $params['accountModel'] ?? null;
        if ($accountModel instanceof Account_model) {
            $this->accountModel = $accountModel;
        } else {
            $this->ci->load->model('Account_model');
            $this->accountModel = $this->ci->Account_model;
        }

        $accountingService = $params['accountingService'] ?? null;
        if ($accountingService instanceof AccountingService) {
            $this->accountingService = $accountingService;
        } else {
            $this->ci->load->library('AccountingService');
            $this->accountingService = $this->ci->accountingservice;
        }
    }

    /**
     * Dr Cash/Bank, Cr the fee-category income ledger.
     */
    public function createFeeReceiptVoucher(
        int $branchId,
        int $createdBy,
        string $receiptDate,
        float $amount,
        string $feeCategory,
        ?string $paymentMode,
        int $feeTransactionId,
        ?string $receiptNo = null,
        int $paymentLedgerId = 0
    ): ?int {
        if ($amount <= 0) {
            return null;
        }

        $receiptNo = trim((string) $receiptNo);
        $narration = $receiptNo !== ''
            ? 'Hostel fee receipt ' . $receiptNo
            : 'Hostel fee receipt #' . $feeTransactionId;

        try {
            $incomeCode = $this->incomeLedgerCodeForCategory($feeCategory);
            $debitEntry = $this->buildCashOrBankEntry($paymentMode, $amount, 'Dr', 'Hostel fee receipt', $paymentLedgerId);
            $creditEntry = $this->buildEntry($incomeCode, $amount, 'Cr', 'Hostel fee income');

            return $this->accountingService->createVoucher([
                'voucher_type' => 'Receipt',
                'date' => $receiptDate,
                'branch_id' => $branchId,
                'created_by' => $createdBy,
                'reference_module' => 'hostel_fee',
                'reference_id' => $feeTransactionId,
                'narration' => $narration,
                'entries' => [$debitEntry, $creditEntry],
            ]);
        } catch (Throwable $throwable) {
            log_message('error', 'HostelAccountingService::createFeeReceiptVoucher Error: ' . $throwable->getMessage());
            return null;
        }
    }

    /**
     * Brings an edited fee receipt's voucher in line with the receipt: same
     * voucher id and number, new date / narration / amount, and the Cash/Bank
     * side moved when the payment mode or ledger changed. The income ledger
     * stays as it was. Logged as UPDATE (before/after) in
     * account_transaction_logs.
     *
     * Unlike the create methods this one throws: it runs inside the caller's
     * transaction so a failed posting rolls the receipt edit back too.
     */
    public function updateFeeReceiptVoucher(
        int $voucherId,
        int $userId,
        string $receiptDate,
        float $amount,
        ?string $paymentMode,
        bool $paymentModeChanged,
        int $paymentLedgerId,
        string $narration
    ): void {
        $db = $this->ci->db;
        $voucher = $db->query('SELECT * FROM account_vouchers WHERE id = ? FOR UPDATE', [$voucherId])->row_array();
        if (!$voucher) {
            throw new RuntimeException('Accounting voucher #' . $voucherId . ' not found');
        }
        $entries = $db->where('voucher_id', $voucherId)->order_by('id', 'ASC')->get('voucher_entries')->result_array();

        $debit = array_values(array_filter($entries, static fn (array $e) => $e['entry_type'] === 'Dr'));
        $credit = array_values(array_filter($entries, static fn (array $e) => $e['entry_type'] === 'Cr'));
        if (count($debit) !== 1 || count($credit) !== 1) {
            // Changed by hand in Accounts - do not guess how to rebuild it.
            throw new RuntimeException(
                'Accounting voucher #' . $voucherId . ' has been modified in Accounts; edit it there'
            );
        }

        if ($paymentLedgerId > 0 || $paymentModeChanged) {
            $debitEntry = $this->buildCashOrBankEntry(
                $paymentMode,
                $amount,
                'Dr',
                'Hostel fee receipt',
                $paymentLedgerId
            );
        } else {
            $debitEntry = [
                'ledger_id' => (int) $debit[0]['ledger_id'],
                'amount' => round($amount, 2),
                'entry_type' => 'Dr',
                'line_narration' => (string) $debit[0]['line_narration'],
            ];
        }
        $creditEntry = [
            'ledger_id' => (int) $credit[0]['ledger_id'],
            'amount' => round($amount, 2),
            'entry_type' => 'Cr',
            'line_narration' => (string) $credit[0]['line_narration'],
        ];

        $master = ['transaction_date' => $receiptDate, 'narration' => $narration];
        $db->where('id', $voucherId)->update('account_vouchers', $master);
        $db->where('voucher_id', $voucherId)->delete('voucher_entries');
        $this->accountModel->insert_entries([$debitEntry, $creditEntry], $voucherId);

        $this->accountModel->log_transaction([
            'voucher_id' => $voucherId,
            'action' => 'UPDATE',
            'payload' => json_encode([
                'before' => ['voucher' => $voucher, 'entries' => $entries],
                'after' => [
                    'voucher' => array_merge($voucher, $master),
                    'entries' => [$debitEntry, $creditEntry],
                ],
                'source' => 'hostel_fee_receipt_edit',
            ]),
            'user_id' => $userId,
            'ip_address' => $this->ipAddress(),
        ]);

        if ($db->trans_status() === false) {
            throw new RuntimeException('Accounting voucher #' . $voucherId . ' could not be updated');
        }
    }

    /**
     * Dr Cash/Bank, Cr Hostel Security Deposit Payable (liability).
     */
    public function createDepositReceiptVoucher(
        int $branchId,
        int $createdBy,
        string $receiptDate,
        float $amount,
        ?string $paymentMode,
        int $depositTransactionId
    ): ?int {
        if ($amount <= 0) {
            return null;
        }

        try {
            $debitEntry = $this->buildCashOrBankEntry($paymentMode, $amount, 'Dr', 'Hostel security deposit received');
            $creditEntry = $this->buildEntry('HST-DEP', $amount, 'Cr', 'Hostel security deposit liability');

            return $this->accountingService->createVoucher([
                'voucher_type' => 'Receipt',
                'date' => $receiptDate,
                'branch_id' => $branchId,
                'created_by' => $createdBy,
                'reference_module' => 'hostel_deposit_receipt',
                'reference_id' => $depositTransactionId,
                'narration' => 'Hostel security deposit receipt #' . $depositTransactionId,
                'entries' => [$debitEntry, $creditEntry],
            ]);
        } catch (Throwable $throwable) {
            log_message('error', 'HostelAccountingService::createDepositReceiptVoucher Error: ' . $throwable->getMessage());
            return null;
        }
    }

    /**
     * Dr Hostel Security Deposit Payable (liability released),
     * Cr Hostel Deposit Forfeiture Income (recognized as income).
     */
    public function createDepositDeductionVoucher(
        int $branchId,
        int $createdBy,
        string $deductionDate,
        float $amount,
        int $depositTransactionId
    ): ?int {
        if ($amount <= 0) {
            return null;
        }

        try {
            $debitEntry = $this->buildEntry('HST-DEP', $amount, 'Dr', 'Hostel security deposit deduction');
            $creditEntry = $this->buildEntry('HST-DEDN', $amount, 'Cr', 'Hostel deposit forfeiture income');

            return $this->accountingService->createVoucher([
                'voucher_type' => 'Journal',
                'date' => $deductionDate,
                'branch_id' => $branchId,
                'created_by' => $createdBy,
                'reference_module' => 'hostel_deposit_deduction',
                'reference_id' => $depositTransactionId,
                'narration' => 'Hostel security deposit deduction #' . $depositTransactionId,
                'entries' => [$debitEntry, $creditEntry],
            ]);
        } catch (Throwable $throwable) {
            log_message('error', 'HostelAccountingService::createDepositDeductionVoucher Error: ' . $throwable->getMessage());
            return null;
        }
    }

    /**
     * Dr Hostel Security Deposit Payable (liability released), Cr Cash/Bank.
     */
    public function createDepositRefundVoucher(
        int $branchId,
        int $createdBy,
        string $refundDate,
        float $amount,
        ?string $paymentMode,
        int $depositTransactionId
    ): ?int {
        if ($amount <= 0) {
            return null;
        }

        try {
            $debitEntry = $this->buildEntry('HST-DEP', $amount, 'Dr', 'Hostel security deposit refund');
            $creditEntry = $this->buildCashOrBankEntry($paymentMode, $amount, 'Cr', 'Hostel security deposit refund payment');

            return $this->accountingService->createVoucher([
                'voucher_type' => 'Payment',
                'date' => $refundDate,
                'branch_id' => $branchId,
                'created_by' => $createdBy,
                'reference_module' => 'hostel_deposit_refund',
                'reference_id' => $depositTransactionId,
                'narration' => 'Hostel security deposit refund #' . $depositTransactionId,
                'entries' => [$debitEntry, $creditEntry],
            ]);
        } catch (Throwable $throwable) {
            log_message('error', 'HostelAccountingService::createDepositRefundVoucher Error: ' . $throwable->getMessage());
            return null;
        }
    }

    /**
     * CI's Input::ip_address() raises a deprecation notice on PHP 8.1+,
     * which corrupts the JSON response - read the server vars directly,
     * as IncomeExpenseAccountingService does.
     */
    private function ipAddress(): string
    {
        foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_CLIENT_IP', 'REMOTE_ADDR'] as $key) {
            if (!empty($_SERVER[$key])) {
                return (string) $_SERVER[$key];
            }
        }

        return '';
    }

    private function incomeLedgerCodeForCategory(string $feeCategory): string
    {
        return match ($feeCategory) {
            'mess' => 'HST-MESS',
            'admission' => 'HST-ADM',
            default => 'HST-FEE',
        };
    }

    private function buildEntry(string $code, float $amount, string $entryType, string $narration): array
    {
        $ledger = $this->findLedgerByCode($code);
        $ledgerId = $ledger ? (int) $ledger['id'] : 0;

        return [
            'ledger_id' => $ledgerId,
            'amount' => round($amount, 2),
            'entry_type' => $entryType,
            'line_narration' => $narration,
        ];
    }

    private function findLedgerByCode(string $code): ?array
    {
        $ci = $this->ci;
        $ci->db->select('*');
        $ci->db->from('account_ledgers');
        $ci->db->where('code', $code);
        $row = $ci->db->get()->row_array();
        return $row ?: null;
    }

    /**
     * $paymentLedgerId is the Cash/Bank ledger picked on the collection
     * screen (already validated by the controller); 0 falls back to the
     * default ledger for the payment mode.
     */
    private function buildCashOrBankEntry(?string $paymentMode, float $amount, string $entryType, string $narration, int $paymentLedgerId = 0): array
    {
        if ($paymentLedgerId > 0) {
            return [
                'ledger_id' => $paymentLedgerId,
                'amount' => round($amount, 2),
                'entry_type' => $entryType,
                'line_narration' => $narration,
            ];
        }

        $mode = strtolower(trim((string) $paymentMode));
        $names = ($mode === 'bank' || $mode === 'cheque' || $mode === 'online' || $mode === 'upi')
            ? ['Main Bank Account', 'State Bank of India', 'Bank Account']
            : ['Main Cash Account', 'Cash Account'];

        // Second argument is the account group nature, not a module name.
        $ledger = null;
        foreach ($names as $name) {
            $ledger = $this->accountModel->get_ledger_by_name($name, 'asset');
            if (is_array($ledger) && !empty($ledger)) {
                break;
            }
        }

        return [
            'ledger_id' => $ledger ? (int) $ledger['id'] : 1,
            'amount' => round($amount, 2),
            'entry_type' => $entryType,
            'line_narration' => $narration,
        ];
    }
}
