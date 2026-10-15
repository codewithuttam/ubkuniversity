<?php
declare(strict_types=1);

defined('BASEPATH') or exit('No direct script access allowed');

final class AccountsReportService
{
    private const DEFAULT_PAGE = 1;
    private const DEFAULT_PER_PAGE = 20;
    private const MAX_PER_PAGE = 100;

    private AccountsReportModel $accountsReportModel;

    public function __construct(array $params = [])
    {
        $model = $params['accountsReportModel'] ?? null;

        if ($model instanceof AccountsReportModel) {
            $this->accountsReportModel = $model;
            return;
        }

        $ci = get_instance();
        $ci->load->model('AccountsReportModel');
        $this->accountsReportModel = $ci->AccountsReportModel;
    }

    public function getTrialBalance(int $branchId, string $fromDate, string $toDate): array
    {
        $rows = $this->accountsReportModel->getTrialBalanceTotals($branchId, $fromDate, $toDate);

        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($rows as $row) {
            $totalDebit += (float) ($row['debit_total'] ?? 0);
            $totalCredit += (float) ($row['credit_total'] ?? 0);
        }

        return [
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'rows' => $this->formatTrialBalanceRows($rows),
            'totals' => [
                'debit' => round($totalDebit, 2),
                'credit' => round($totalCredit, 2),
            ],
        ];
    }

    public function getLedgerStatement(
        int $branchId,
        int $ledgerId,
        string $fromDate,
        string $toDate
    ): array {
        $ledger = $this->requireLedger($branchId, $ledgerId);
        $openingNet = $this->accountsReportModel->getLedgerOpeningNetBalance($branchId, $ledgerId, $fromDate);
        $entries = $this->accountsReportModel->getLedgerEntries($branchId, $ledgerId, $fromDate, $toDate);

        $runningNet = $openingNet;
        $rows = [];

        foreach ($entries as $entry) {
            $amount = (float) ($entry['amount'] ?? 0);
            $entryType = (string) ($entry['entry_type'] ?? '');

            $runningNet = $this->applyEntryToNetBalance($runningNet, $entryType, $amount);

            $rows[] = [
                'date' => (string) $entry['transaction_date'],
                'voucher_no' => (string) $entry['voucher_no'],
                'voucher_type' => (string) $entry['voucher_type'],
                'narration' => (string) ($entry['narration'] ?? ''),
                'line_narration' => (string) ($entry['line_narration'] ?? ''),
                'debit' => $entryType === 'Dr' ? round($amount, 2) : 0.0,
                'credit' => $entryType === 'Cr' ? round($amount, 2) : 0.0,
                'running_balance' => $this->formatNetBalance($runningNet),
            ];
        }

        return [
            'ledger' => [
                'id' => (int) $ledger['id'],
                'name' => (string) $ledger['name'],
                'group_nature' => (string) $ledger['group_nature'],
            ],
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'opening_balance' => $this->formatNetBalance($openingNet),
            'closing_balance' => $this->formatNetBalance($runningNet),
            'rows' => $rows,
        ];
    }

    public function getProfitAndLoss(int $branchId, string $fromDate, string $toDate): array
    {
        $trialBalance = $this->accountsReportModel->getTrialBalanceTotals($branchId, $fromDate, $toDate);

        $incomeTotal = 0.0;
        $expenseTotal = 0.0;

        foreach ($trialBalance as $row) {
            $nature = (string) ($row['group_nature'] ?? '');
            $debit = (float) ($row['debit_total'] ?? 0);
            $credit = (float) ($row['credit_total'] ?? 0);

            if ($nature === 'income') {
                $incomeTotal += max(0.0, $credit - $debit);
                continue;
            }

            if ($nature === 'expense') {
                $expenseTotal += max(0.0, $debit - $credit);
            }
        }

        $netProfit = round($incomeTotal - $expenseTotal, 2);

        return [
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'income_total' => round($incomeTotal, 2),
            'expense_total' => round($expenseTotal, 2),
            'net_result' => [
                'type' => $netProfit >= 0 ? 'profit' : 'loss',
                'amount' => abs($netProfit),
            ],
        ];
    }

    public function getBalanceSheet(int $branchId, string $asOnDate): array
    {
        $academicYear = $this->accountsReportModel->getActiveAcademicYear();
        if (!is_array($academicYear) || empty($academicYear['start_date'])) {
            throw new RuntimeException('Active academic year not found.');
        }

        $fromDate = (string) $academicYear['start_date'];
        $trialBalance = $this->accountsReportModel->getTrialBalanceTotals($branchId, $fromDate, $asOnDate);

        $assets = [];
        $liabilities = [];
        $equity = [];

        foreach ($trialBalance as $row) {
            $nature = (string) ($row['group_nature'] ?? '');
            $balance = $this->calculateClosingBalanceForNature(
                $nature,
                (float) ($row['debit_total'] ?? 0),
                (float) ($row['credit_total'] ?? 0)
            );

            if ($balance <= 0 || in_array($nature, ['income', 'expense'], true)) {
                continue;
            }

            $item = [
                'ledger_id' => (int) $row['ledger_id'],
                'ledger_name' => (string) $row['ledger_name'],
                'amount' => round($balance, 2),
            ];

            if ($nature === 'asset') {
                $assets[] = $item;
                continue;
            }

            if ($nature === 'liability') {
                $liabilities[] = $item;
                continue;
            }

            if ($nature === 'equity') {
                $equity[] = $item;
            }
        }

        $profitAndLoss = $this->getProfitAndLoss($branchId, $fromDate, $asOnDate);
        $netProfit = (float) ($profitAndLoss['net_result']['amount'] ?? 0);
        if (($profitAndLoss['net_result']['type'] ?? 'profit') === 'loss') {
            $netProfit = -$netProfit;
        }

        $equity[] = [
            'ledger_id' => 0,
            'ledger_name' => 'Current Year Result',
            'amount' => round($netProfit, 2),
        ];

        return [
            'from_date' => $fromDate,
            'as_on_date' => $asOnDate,
            'assets' => [
                'rows' => $assets,
                'total' => $this->sumItems($assets),
            ],
            'liabilities' => [
                'rows' => $liabilities,
                'total' => $this->sumItems($liabilities),
            ],
            'equity' => [
                'rows' => $equity,
                'total' => $this->sumItems($equity),
            ],
            'profit_and_loss' => $profitAndLoss,
        ];
    }

    public function getDayBook(
        int $branchId,
        string $fromDate,
        string $toDate,
        ?string $voucherType,
        ?string $search,
        int $page,
        int $perPage
    ): array {
        [$page, $perPage, $offset] = $this->sanitizePagination($page, $perPage);

        $totalRows = $this->accountsReportModel->countVouchers($branchId, $fromDate, $toDate, $voucherType, $search);
        $vouchers = $this->accountsReportModel->getVouchers($branchId, $fromDate, $toDate, $voucherType, $search, $perPage, $offset);
        $voucherIds = $this->extractVoucherIds($vouchers);
        $entries = $this->accountsReportModel->getVoucherEntriesByVoucherIds($branchId, $voucherIds);

        return [
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'voucher_type' => $voucherType,
            'search' => $search,
            'pagination' => $this->formatPagination($page, $perPage, $totalRows),
            'grand_total' => $this->accountsReportModel->getVoucherTotals($fromDate, $toDate, $voucherType, $search),
            'data' => $this->formatDayBook($vouchers, $entries),
        ];
    }

    /**
     * Unpaginated day book for the print view: every voucher in the range.
     */
    public function getDayBookForPrint(
        int $branchId,
        string $fromDate,
        string $toDate,
        ?string $voucherType,
        ?string $search
    ): array {
        $vouchers = $this->accountsReportModel->getVouchers($branchId, $fromDate, $toDate, $voucherType, $search, null, 0);
        $entries = $this->accountsReportModel->getVoucherEntriesByVoucherIds($branchId, $this->extractVoucherIds($vouchers));

        return [
            'school_name' => $this->accountsReportModel->getBranchName($branchId),
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'voucher_type' => $voucherType,
            'search' => $search,
            'grand_total' => $this->accountsReportModel->getVoucherTotals($fromDate, $toDate, $voucherType, $search),
            'data' => $this->formatDayBook($vouchers, $entries),
        ];
    }

    public function getCashBook(int $branchId, string $fromDate, string $toDate): array
    {
        $cashLedgerId = $this->accountsReportModel->getLedgerIdByNames($branchId, ['Main Cash Account', 'Cash Account']);
        if ($cashLedgerId <= 0) {
            throw new RuntimeException('Cash ledger not found.');
        }

        $book = $this->getBookByLedger($branchId, $cashLedgerId, $fromDate, $toDate);

        return [
            'opening_balance' => (float) ($book['opening_balance'] ?? 0),
            'closing_balance' => (float) ($book['closing_balance'] ?? 0),
            'transactions' => (array) ($book['transactions'] ?? []),
        ];
    }

    public function getBankBook(int $branchId, int $ledgerId, string $fromDate, string $toDate): array
    {
        return $this->getBookByLedger($branchId, $ledgerId, $fromDate, $toDate);
    }

    private function requireLedger(int $branchId, int $ledgerId): array
    {
        $ledger = $this->accountsReportModel->getLedgerById($branchId, $ledgerId);
        if (!is_array($ledger)) {
            throw new InvalidArgumentException('Ledger not found.');
        }

        return $ledger;
    }

    private function applyEntryToNetBalance(float $currentNet, string $entryType, float $amount): float
    {
        if ($entryType === 'Dr') {
            return $currentNet + $amount;
        }

        if ($entryType === 'Cr') {
            return $currentNet - $amount;
        }

        return $currentNet;
    }

    private function formatNetBalance(float $net): array
    {
        return [
            'amount' => round(abs($net), 2),
            'type' => $net >= 0 ? 'Dr' : 'Cr',
        ];
    }

    private function formatTrialBalanceRows(array $rows): array
    {
        $formatted = [];

        foreach ($rows as $row) {
            $formatted[] = [
                'ledger_id' => (int) $row['ledger_id'],
                'ledger_name' => (string) $row['ledger_name'],
                'group_nature' => (string) $row['group_nature'],
                'debit' => round((float) ($row['debit_total'] ?? 0), 2),
                'credit' => round((float) ($row['credit_total'] ?? 0), 2),
            ];
        }

        return $formatted;
    }

    private function getBookByLedger(int $branchId, int $ledgerId, string $fromDate, string $toDate): array
    {
        $ledger = $this->requireLedger($branchId, $ledgerId);
        $openingNet = $this->accountsReportModel->getLedgerOpeningNetBalance($branchId, $ledgerId, $fromDate);
        $entries = $this->accountsReportModel->getLedgerEntries($branchId, $ledgerId, $fromDate, $toDate);

        return $this->formatBookResponse($ledger, $openingNet, $entries);
    }

    private function formatBookResponse(array $ledger, float $openingNet, array $entries): array
    {
        [$rows, $closingNet] = $this->buildBookTransactions($openingNet, $entries);

        return [
            'ledger_id' => (int) $ledger['id'],
            'ledger_name' => (string) $ledger['name'],
            'opening_balance' => round($openingNet, 2),
            'closing_balance' => round($closingNet, 2),
            'transactions' => $rows,
        ];
    }

    private function buildBookTransactions(float $openingNet, array $entries): array
    {
        $runningNet = $openingNet;
        $rows = [];

        foreach ($entries as $entry) {
            [$row, $runningNet] = $this->buildBookTransactionRow($entry, $runningNet);
            $rows[] = $row;
        }

        return [$rows, $runningNet];
    }

    private function buildBookTransactionRow(array $entry, float $currentNet): array
    {
        $amount = (float) ($entry['amount'] ?? 0);
        $entryType = (string) ($entry['entry_type'] ?? '');

        $debit = $entryType === 'Dr' ? $amount : 0.0;
        $credit = $entryType === 'Cr' ? $amount : 0.0;
        $newNet = $currentNet + $debit - $credit;

        return [
            [
                'date' => (string) $entry['transaction_date'],
                'voucher_no' => (string) $entry['voucher_no'],
                'voucher_type' => (string) $entry['voucher_type'],
                'particulars' => (string) ($entry['narration'] ?? ''),
                'debit' => round($debit, 2),
                'credit' => round($credit, 2),
                'running_balance' => round($newNet, 2),
            ],
            $newNet,
        ];
    }

    private function formatDayBook(array $vouchers, array $entries): array
    {
        $entriesByVoucher = $this->groupEntriesByVoucher($entries);
        $result = [];

        foreach ($vouchers as $voucher) {
            $voucherId = (int) ($voucher['id'] ?? 0);
            $voucherEntries = $entriesByVoucher[$voucherId] ?? [];

            $result[] = [
                'transaction_date' => (string) $voucher['transaction_date'],
                'voucher_no' => (string) $voucher['voucher_no'],
                'voucher_type' => (string) $voucher['voucher_type'],
                'narration' => (string) ($voucher['narration'] ?? ''),
                'amount' => $this->sumVoucherDebit($voucherEntries),
                'total_debit' => $this->sumVoucherDebit($voucherEntries),
                'total_credit' => $this->sumVoucherCredit($voucherEntries),
                'entries' => $this->formatVoucherEntries($voucherEntries),
            ];
        }

        return $result;
    }

    private function formatVoucherEntries(array $entries): array
    {
        $formatted = [];

        foreach ($entries as $entry) {
            $amount = (float) ($entry['amount'] ?? 0);
            $entryType = (string) ($entry['entry_type'] ?? '');

            $formatted[] = [
                'ledger_name' => (string) ($entry['ledger_name'] ?? ''),
                'debit' => $entryType === 'Dr' ? round($amount, 2) : 0.0,
                'credit' => $entryType === 'Cr' ? round($amount, 2) : 0.0,
            ];
        }

        return $formatted;
    }

    private function sumVoucherCredit(array $entries): float
    {
        $sum = 0.0;
        foreach ($entries as $entry) {
            if (($entry['entry_type'] ?? '') === 'Cr') {
                $sum += (float) ($entry['amount'] ?? 0);
            }
        }

        return round($sum, 2);
    }

    private function sumVoucherDebit(array $entries): float
    {
        $sum = 0.0;
        foreach ($entries as $entry) {
            if (($entry['entry_type'] ?? '') === 'Dr') {
                $sum += (float) ($entry['amount'] ?? 0);
            }
        }

        return round($sum, 2);
    }

    private function groupEntriesByVoucher(array $entries): array
    {
        $grouped = [];
        foreach ($entries as $entry) {
            $voucherId = (int) ($entry['voucher_id'] ?? 0);
            if ($voucherId <= 0) {
                continue;
            }
            $grouped[$voucherId][] = $entry;
        }

        return $grouped;
    }

    private function extractVoucherIds(array $vouchers): array
    {
        $ids = [];
        foreach ($vouchers as $voucher) {
            $id = (int) ($voucher['id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        return $ids;
    }

    private function sanitizePagination(int $page, int $perPage): array
    {
        $page = $page > 0 ? $page : self::DEFAULT_PAGE;
        $perPage = $perPage > 0 ? $perPage : self::DEFAULT_PER_PAGE;
        $perPage = min($perPage, self::MAX_PER_PAGE);
        $offset = ($page - 1) * $perPage;

        return [$page, $perPage, $offset];
    }

    private function formatPagination(int $page, int $perPage, int $totalRows): array
    {
        return [
            'current_page' => $page,
            'per_page' => $perPage,
            'total_rows' => $totalRows,
            'total_pages' => (int) ceil($totalRows / $perPage),
        ];
    }

    private function calculateClosingBalanceForNature(string $nature, float $debit, float $credit): float
    {
        if (in_array($nature, ['liability', 'equity', 'income'], true)) {
            return max(0.0, $credit - $debit);
        }

        return max(0.0, $debit - $credit);
    }

    private function sumItems(array $items): float
    {
        $sum = 0.0;
        foreach ($items as $item) {
            $sum += (float) ($item['amount'] ?? 0);
        }

        return round($sum, 2);
    }
}

