<?php
declare(strict_types=1);

defined('BASEPATH') or exit('No direct script access allowed');

final class AccountsReportService
{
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

