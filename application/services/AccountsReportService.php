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
        $totals = $this->sumTrialBalanceTotals($rows);

        return [
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'rows' => $this->formatTrialBalanceRows($rows),
            'totals' => $totals,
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

        return $this->buildLedgerStatementResponse($ledger, $openingNet, $entries, $fromDate, $toDate);
    }

    public function getProfitAndLoss(int $branchId, string $fromDate, string $toDate): array
    {
        $trialBalance = $this->accountsReportModel->getTrialBalanceTotals($branchId, $fromDate, $toDate);
        [$incomeTotal, $expenseTotal] = $this->calculateProfitLossTotals($trialBalance);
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

        $sections = $this->buildBalanceSheetSections($trialBalance);
        $profitAndLoss = $this->getProfitAndLoss($branchId, $fromDate, $asOnDate);
        $equityRows = $this->appendCurrentYearResult($sections['equity'], $profitAndLoss);

        return [
            'from_date' => $fromDate,
            'as_on_date' => $asOnDate,
            'assets' => $this->formatBalanceSheetSection($sections['assets']),
            'liabilities' => $this->formatBalanceSheetSection($sections['liabilities']),
            'equity' => $this->formatBalanceSheetSection($equityRows),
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

    private function sumTrialBalanceTotals(array $rows): array
    {
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($rows as $row) {
            $totalDebit += (float) ($row['debit_total'] ?? 0);
            $totalCredit += (float) ($row['credit_total'] ?? 0);
        }

        return [
            'debit' => round($totalDebit, 2),
            'credit' => round($totalCredit, 2),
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

    private function requireLedger(int $branchId, int $ledgerId): array
    {
        $ledger = $this->accountsReportModel->getLedgerById($branchId, $ledgerId);
        if (!is_array($ledger)) {
            throw new InvalidArgumentException('Ledger not found.');
        }

        return $ledger;
    }

    private function buildLedgerStatementResponse(
        array $ledger,
        float $openingNet,
        array $entries,
        string $fromDate,
        string $toDate
    ): array {
        [$rows, $closingNet] = $this->buildLedgerStatementRows($openingNet, $entries);

        return [
            'ledger' => $this->formatLedgerMeta($ledger),
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'opening_balance' => $this->formatNetBalance($openingNet),
            'closing_balance' => $this->formatNetBalance($closingNet),
            'rows' => $rows,
        ];
    }

    private function formatLedgerMeta(array $ledger): array
    {
        return [
            'id' => (int) $ledger['id'],
            'name' => (string) $ledger['name'],
            'group_nature' => (string) $ledger['group_nature'],
        ];
    }

    private function buildLedgerStatementRows(float $openingNet, array $entries): array
    {
        $runningNet = $openingNet;
        $rows = [];

        foreach ($entries as $entry) {
            [$row, $runningNet] = $this->buildLedgerStatementRow($entry, $runningNet);
            $rows[] = $row;
        }

        return [$rows, $runningNet];
    }

    private function buildLedgerStatementRow(array $entry, float $currentNet): array
    {
        $amount = (float) ($entry['amount'] ?? 0);
        $entryType = (string) ($entry['entry_type'] ?? '');

        $newNet = $this->applyEntryToNetBalance($currentNet, $entryType, $amount);

        return [
            [
                'date' => (string) $entry['transaction_date'],
                'voucher_no' => (string) $entry['voucher_no'],
                'voucher_type' => (string) $entry['voucher_type'],
                'narration' => (string) ($entry['narration'] ?? ''),
                'line_narration' => (string) ($entry['line_narration'] ?? ''),
                'debit' => $entryType === 'Dr' ? round($amount, 2) : 0.0,
                'credit' => $entryType === 'Cr' ? round($amount, 2) : 0.0,
                'running_balance' => $this->formatNetBalance($newNet),
            ],
            $newNet,
        ];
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

    private function calculateProfitLossTotals(array $trialBalance): array
    {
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

        return [$incomeTotal, $expenseTotal];
    }

    private function buildBalanceSheetSections(array $trialBalance): array
    {
        $assets = [];
        $liabilities = [];
        $equity = [];

        foreach ($trialBalance as $row) {
            $nature = (string) ($row['group_nature'] ?? '');
            $amount = $this->calculateBalanceSheetAmount($nature, $row);
            if ($amount <= 0) {
                continue;
            }

            $item = [
                'ledger_id' => (int) $row['ledger_id'],
                'ledger_name' => (string) $row['ledger_name'],
                'amount' => round($amount, 2),
            ];

            $this->pushBalanceSheetItem($assets, $liabilities, $equity, $nature, $item);
        }

        return [
            'assets' => $assets,
            'liabilities' => $liabilities,
            'equity' => $equity,
        ];
    }

    private function calculateBalanceSheetAmount(string $nature, array $row): float
    {
        if (in_array($nature, ['income', 'expense'], true)) {
            return 0.0;
        }

        return $this->calculateClosingBalanceForNature(
            $nature,
            (float) ($row['debit_total'] ?? 0),
            (float) ($row['credit_total'] ?? 0)
        );
    }

    private function pushBalanceSheetItem(
        array &$assets,
        array &$liabilities,
        array &$equity,
        string $nature,
        array $item
    ): void {
        if ($nature === 'asset') {
            $assets[] = $item;
            return;
        }

        if ($nature === 'liability') {
            $liabilities[] = $item;
            return;
        }

        if ($nature === 'equity') {
            $equity[] = $item;
        }
    }

    private function appendCurrentYearResult(array $equityRows, array $profitAndLoss): array
    {
        $net = (float) ($profitAndLoss['net_result']['amount'] ?? 0);
        if (($profitAndLoss['net_result']['type'] ?? 'profit') === 'loss') {
            $net = -$net;
        }

        $equityRows[] = [
            'ledger_id' => 0,
            'ledger_name' => 'Current Year Result',
            'amount' => round($net, 2),
        ];

        return $equityRows;
    }

    private function formatBalanceSheetSection(array $rows): array
    {
        return [
            'rows' => $rows,
            'total' => $this->sumItems($rows),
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
