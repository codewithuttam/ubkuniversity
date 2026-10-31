<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

if (!class_exists('StockIssueException', false)) {
    /**
     * A business-rule failure (bad input, insufficient stock, missing
     * accounting mapping). Its message is safe to show the user.
     */
    class StockIssueException extends RuntimeException
    {
    }
}

/**
 * Posts consumable Stock Issues into the existing double-entry module
 * via AccountingService::createVoucher():
 *
 *     Dr  <product expense ledger>     (default EXP-STN Stationery Expense)
 *         Cr  <product inventory ledger>   (default INV-STORE Store Inventory)
 *
 * at COST price, and reverses it for consumables taken back by Stock
 * Return. Unlike AssetAccountingService / the Student Sale voucher,
 * this does NOT swallow errors: the caller runs it inside the same DB
 * transaction as the stock deduction, and any failure must roll both back.
 */
final class StockIssueAccountingService
{
    public const DEFAULT_EXPENSE_LEDGER_CODE = 'EXP-STN';
    public const DEFAULT_INVENTORY_LEDGER_CODE = 'INV-STORE';
    public const REFERENCE_MODULE = 'stock_issue';
    public const RETURN_REFERENCE_MODULE = 'stock_return';

    private CI_Controller $ci;
    private $issueModel;
    private AccountingService $accountingService;

    /** @var array<string,array|null> per-request ledger cache */
    private array $ledgerCache = [];

    public function __construct(array $params = [])
    {
        $this->ci = get_instance();

        $issueModel = $params['issueModel'] ?? null;
        if ($issueModel !== null) {
            $this->issueModel = $issueModel;
        } else {
            $this->ci->load->model('StockIssueModel');
            $this->issueModel = $this->ci->StockIssueModel;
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
     * Resolves and validates the ledgers a consumable product posts to.
     *
     * @return array{expense_ledger_id:int, expense_ledger_name:string, inventory_ledger_id:int}
     * @throws StockIssueException
     */
    public function resolveConsumableLedgers(array $product): array
    {
        $name = (string) ($product['name'] ?? ('#' . ($product['id'] ?? '')));

        $expense = $this->resolveLedger((int) ($product['expense_ledger_id'] ?? 0), self::DEFAULT_EXPENSE_LEDGER_CODE);
        if ($expense === null || $expense['nature'] !== 'expense' || ($expense['status'] ?? 'active') !== 'active') {
            throw new StockIssueException("Expense account is not configured for consumable product '{$name}'");
        }

        $inventory = $this->resolveLedger((int) ($product['inventory_ledger_id'] ?? 0), self::DEFAULT_INVENTORY_LEDGER_CODE);
        if ($inventory === null || $inventory['nature'] !== 'asset' || ($inventory['status'] ?? 'active') !== 'active') {
            throw new StockIssueException("Inventory account is not configured for consumable product '{$name}'");
        }

        return [
            'expense_ledger_id' => (int) $expense['id'],
            'expense_ledger_name' => (string) $expense['name'],
            'inventory_ledger_id' => (int) $inventory['id'],
        ];
    }

    /**
     * One Journal voucher per issue; lines are summed per ledger.
     *
     * @param array $lines each: expense_ledger_id, inventory_ledger_id, total_cost, product_name
     * @return int|null voucher id, or null when there is nothing to post
     * @throws StockIssueException when the voucher cannot be created
     */
    public function createConsumableIssueVoucher(
        int $branchID,
        int $createdBy,
        string $issueDate,
        int $issueID,
        string $issueNo,
        string $issuedToLabel,
        array $lines
    ): ?int {
        return $this->postJournal($branchID, $createdBy, $issueDate, self::REFERENCE_MODULE, $issueID, $lines, [
            'debit_side' => 'expense_ledger_id',
            'credit_side' => 'inventory_ledger_id',
            'debit_narration' => 'Consumables issued (' . $issueNo . ')',
            'credit_narration' => 'Store stock issued (' . $issueNo . ')',
            'narration' => 'Stock issue ' . $issueNo . ' to ' . $issuedToLabel,
        ]);
    }

    /**
     * Reverses the issue entry for the returned consumable lines, at the
     * cost and ledgers stored on the original issue line:
     *
     *     Dr  <inventory ledger>
     *         Cr  <expense ledger>
     *
     * @param array $lines each: expense_ledger_id, inventory_ledger_id, total_cost, product_name
     * @return int|null voucher id, or null when there is nothing to post
     * @throws StockIssueException when the voucher cannot be created
     */
    public function createConsumableReturnVoucher(
        int $branchID,
        int $createdBy,
        string $returnDate,
        int $returnID,
        string $returnNo,
        string $issueNo,
        string $returnedByLabel,
        array $lines
    ): ?int {
        return $this->postJournal($branchID, $createdBy, $returnDate, self::RETURN_REFERENCE_MODULE, $returnID, $lines, [
            'debit_side' => 'inventory_ledger_id',
            'credit_side' => 'expense_ledger_id',
            'debit_narration' => 'Store stock returned (' . $returnNo . ')',
            'credit_narration' => 'Consumables returned (' . $returnNo . ')',
            'narration' => 'Stock return ' . $returnNo . ' from ' . $returnedByLabel . ' against ' . $issueNo,
        ]);
    }

    /**
     * @param array $spec debit_side / credit_side (line keys holding the ledger ids), debit_narration,
     *                    credit_narration, narration
     */
    private function postJournal(int $branchID, int $createdBy, string $date, string $module, int $referenceID, array $lines, array $spec): ?int
    {
        $debits = [];
        $credits = [];
        $productNames = [];
        foreach ($lines as $line) {
            $amount = round((float) ($line['total_cost'] ?? 0), 2);
            if ($amount <= 0) {
                continue;
            }
            $debitID = (int) $line[$spec['debit_side']];
            $creditID = (int) $line[$spec['credit_side']];
            $debits[$debitID] = round(($debits[$debitID] ?? 0) + $amount, 2);
            $credits[$creditID] = round(($credits[$creditID] ?? 0) + $amount, 2);
            $productNames[] = (string) ($line['product_name'] ?? '');
        }
        if ($debits === []) {
            return null;
        }

        $entries = [];
        foreach ($debits as $ledgerID => $amount) {
            $entries[] = [
                'ledger_id' => $ledgerID,
                'amount' => $amount,
                'entry_type' => 'Dr',
                'line_narration' => $spec['debit_narration'],
            ];
        }
        foreach ($credits as $ledgerID => $amount) {
            $entries[] = [
                'ledger_id' => $ledgerID,
                'amount' => $amount,
                'entry_type' => 'Cr',
                'line_narration' => $spec['credit_narration'],
            ];
        }

        $productNames = array_values(array_unique(array_filter($productNames)));
        $narration = $spec['narration'];
        if ($productNames !== []) {
            $narration .= ' - Items: ' . implode(', ', array_slice($productNames, 0, 5));
        }

        try {
            $voucherID = $this->accountingService->createVoucher([
                'voucher_type' => 'Journal',
                'date' => $date,
                'branch_id' => $branchID,
                'created_by' => $createdBy,
                'reference_module' => $module,
                'reference_id' => $referenceID,
                'narration' => $narration,
                'entries' => $entries,
            ]);
        } catch (Throwable $throwable) {
            throw new StockIssueException('Accounting voucher could not be created: ' . $throwable->getMessage(), 0, $throwable);
        }

        if (empty($voucherID)) {
            throw new StockIssueException('Accounting voucher could not be created');
        }
        return (int) $voucherID;
    }

    private function resolveLedger(int $ledgerID, string $defaultCode): ?array
    {
        $key = $ledgerID > 0 ? 'id:' . $ledgerID : 'code:' . $defaultCode;
        if (!array_key_exists($key, $this->ledgerCache)) {
            $this->ledgerCache[$key] = $ledgerID > 0
                ? $this->issueModel->getLedger($ledgerID)
                : $this->issueModel->getLedgerByCode($defaultCode);
        }
        return $this->ledgerCache[$key];
    }
}
