<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Posts Asset Management transactions (purchase, maintenance,
 * depreciation, disposal) into the existing double-entry
 * accounting module via AccountingService::createVoucher().
 * Modeled on FeesAccountingService.php - same ledger-resolution
 * and best-effort-with-logging pattern.
 */
final class AssetAccountingService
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
     * Dr Fixed Assets (+ Dr Input Tax Credit if tax > 0),
     * Cr Vendor Payable (credit purchase) or Cr Cash/Bank (paid).
     */
    public function createAssetPurchaseVoucher(
        int $branchId,
        int $createdBy,
        string $purchaseDate,
        float $totalAmount,
        float $taxAmount,
        ?string $paymentMode,
        int $purchaseId
    ): ?int {
        $assetAmount = round($totalAmount - $taxAmount, 2);
        if ($assetAmount <= 0 && $taxAmount <= 0) {
            return null;
        }

        try {
            $debitEntries = [];
            if ($assetAmount > 0) {
                $debitEntries[] = $this->buildEntry('AST-FIXED', $assetAmount, 'Dr', 'Fixed asset purchase');
            }
            if ($taxAmount > 0) {
                $debitEntries[] = $this->buildEntry('ITC-AST', $taxAmount, 'Dr', 'Input tax on asset purchase');
            }

            $isCredit = $this->isCreditPayment($paymentMode);
            $creditEntry = $isCredit
                ? $this->buildEntry('LIAB-VND', $totalAmount, 'Cr', 'Vendor payable for asset purchase')
                : $this->buildCashOrBankEntry($paymentMode, $totalAmount, 'Cr', 'Payment for asset purchase');

            $entries = array_merge($debitEntries, [$creditEntry]);
            if (count($entries) < 2) {
                return null;
            }

            return $this->accountingService->createVoucher([
                'voucher_type' => 'Journal',
                'date' => $purchaseDate,
                'branch_id' => $branchId,
                'created_by' => $createdBy,
                'reference_module' => 'asset_purchase',
                'reference_id' => $purchaseId,
                'narration' => 'Asset purchase #' . $purchaseId,
                'entries' => $entries,
            ]);
        } catch (Throwable $throwable) {
            log_message('error', 'AssetAccountingService::createAssetPurchaseVoucher Error: ' . $throwable->getMessage());
            return null;
        }
    }

    /**
     * Dr Maintenance Expense (or Vehicle Maintenance), Cr Cash/Bank/Vendor Payable.
     */
    public function createAssetMaintenanceVoucher(
        int $branchId,
        int $createdBy,
        string $maintenanceDate,
        float $cost,
        bool $isVehicle,
        ?string $paymentMode,
        int $maintenanceId
    ): ?int {
        if ($cost <= 0) {
            return null;
        }

        try {
            $expenseCode = $isVehicle ? 'EXP-VMNT' : 'EXP-MNT';
            $debitEntry = $this->buildEntry($expenseCode, $cost, 'Dr', 'Asset maintenance cost');

            $isCredit = $this->isCreditPayment($paymentMode);
            $creditEntry = $isCredit
                ? $this->buildEntry('LIAB-VND', $cost, 'Cr', 'Vendor payable for maintenance')
                : $this->buildCashOrBankEntry($paymentMode, $cost, 'Cr', 'Payment for asset maintenance');

            return $this->accountingService->createVoucher([
                'voucher_type' => 'Journal',
                'date' => $maintenanceDate,
                'branch_id' => $branchId,
                'created_by' => $createdBy,
                'reference_module' => 'asset_maintenance',
                'reference_id' => $maintenanceId,
                'narration' => 'Asset maintenance #' . $maintenanceId,
                'entries' => [$debitEntry, $creditEntry],
            ]);
        } catch (Throwable $throwable) {
            log_message('error', 'AssetAccountingService::createAssetMaintenanceVoucher Error: ' . $throwable->getMessage());
            return null;
        }
    }

    /**
     * Dr Depreciation Expense, Cr Accumulated Depreciation.
     */
    public function createDepreciationVoucher(
        int $branchId,
        int $createdBy,
        string $depreciationDate,
        float $depreciationAmount,
        int $depreciationId
    ): ?int {
        if ($depreciationAmount <= 0) {
            return null;
        }

        try {
            $debitEntry = $this->buildEntry('EXP-DEPR', $depreciationAmount, 'Dr', 'Depreciation expense');
            $creditEntry = $this->buildEntry('AST-ACCDEP', $depreciationAmount, 'Cr', 'Accumulated depreciation');

            return $this->accountingService->createVoucher([
                'voucher_type' => 'Journal',
                'date' => $depreciationDate,
                'branch_id' => $branchId,
                'created_by' => $createdBy,
                'reference_module' => 'asset_depreciation',
                'reference_id' => $depreciationId,
                'narration' => 'Asset depreciation #' . $depreciationId,
                'entries' => [$debitEntry, $creditEntry],
            ]);
        } catch (Throwable $throwable) {
            log_message('error', 'AssetAccountingService::createDepreciationVoucher Error: ' . $throwable->getMessage());
            return null;
        }
    }

    /**
     * Writes off the asset's remaining book value and books any
     * gain/loss against disposal proceeds:
     * Dr Accumulated Depreciation, Dr Loss on Disposal (if any),
     * Cr Fixed Assets (at original cost), Cr Gain on Disposal (if any).
     * Kept simple: only the disposal-proceeds leg is posted when
     * proceeds are received (Dr Cash/Bank, Cr Fixed Assets),
     * matching the granularity already used elsewhere in this
     * module (no separate gain/loss ledger exists yet).
     */
    public function createDisposalVoucher(
        int $branchId,
        int $createdBy,
        string $disposalDate,
        float $disposalValue,
        int $disposalId
    ): ?int {
        if ($disposalValue <= 0) {
            return null;
        }

        try {
            $debitEntry = $this->buildCashOrBankEntry(null, $disposalValue, 'Dr', 'Proceeds from asset disposal');
            $creditEntry = $this->buildEntry('AST-FIXED', $disposalValue, 'Cr', 'Asset disposal');

            return $this->accountingService->createVoucher([
                'voucher_type' => 'Journal',
                'date' => $disposalDate,
                'branch_id' => $branchId,
                'created_by' => $createdBy,
                'reference_module' => 'asset_disposal',
                'reference_id' => $disposalId,
                'narration' => 'Asset disposal #' . $disposalId,
                'entries' => [$debitEntry, $creditEntry],
            ]);
        } catch (Throwable $throwable) {
            log_message('error', 'AssetAccountingService::createDisposalVoucher Error: ' . $throwable->getMessage());
            return null;
        }
    }

    private function isCreditPayment(?string $paymentMode): bool
    {
        $mode = strtolower(trim((string) $paymentMode));
        return $mode === '' || $mode === 'credit' || $mode === 'on_account' || $mode === 'vendor_credit';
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

    private function buildCashOrBankEntry(?string $paymentMode, float $amount, string $entryType, string $narration): array
    {
        $mode = strtolower(trim((string) $paymentMode));
        $names = ($mode === 'bank' || $mode === 'cheque' || $mode === 'online' || $mode === 'upi')
            ? ['Main Bank Account', 'State Bank of India', 'Bank Account']
            : ['Main Cash Account', 'Cash Account'];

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
