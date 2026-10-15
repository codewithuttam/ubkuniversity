<?php
declare(strict_types=1);

defined('BASEPATH') or exit('No direct script access allowed');

final class AccountsReportModel extends CI_Model
{
    private const DEFAULT_VOUCHER_SELECT = 'id, voucher_no, voucher_type, transaction_date, narration';

    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function getActiveAcademicYear(): ?array
    {
        $row = $this->db
            ->select('*')
            ->from('academy_years')
            ->where('status', 'Active')
            ->order_by('id', 'DESC')
            ->get()
            ->row_array();

        return is_array($row) ? $row : null;
    }

    public function getLedgerById(int $branchId, int $ledgerId): ?array
    {
        $row = $this->db
            ->select('al.*, ag.name as group_name, ag.nature as group_nature')
            ->from('account_ledgers al')
            ->join('account_groups ag', 'ag.id = al.group_id')
            ->where('al.id', $ledgerId)
            ->get()
            ->row_array();
        return is_array($row) ? $row : null;
    }

    public function getLedgerOpeningNetBalance(int $branchId, int $ledgerId, string $fromDate): float
    {
        $ledger = $this->db
            ->select('opening_balance, opening_balance_type')
            ->from('account_ledgers')
            ->where('id', $ledgerId)
            ->get()
            ->row_array();

        $openingBalance = is_array($ledger) ? (float) ($ledger['opening_balance'] ?? 0) : 0.0;
        $openingType = is_array($ledger) ? (string) ($ledger['opening_balance_type'] ?? 'Dr') : 'Dr';

        $openingNet = $openingType === 'Cr' ? -$openingBalance : $openingBalance;

        $sums = $this->db
            ->select("SUM(CASE WHEN ve.entry_type = 'Dr' THEN ve.amount ELSE 0 END) as debit_total", false)
            ->select("SUM(CASE WHEN ve.entry_type = 'Cr' THEN ve.amount ELSE 0 END) as credit_total", false)
            ->from('voucher_entries ve')
            ->join('account_vouchers av', 'av.id = ve.voucher_id')
            ->where('ve.ledger_id', $ledgerId)
            ->where('av.transaction_date <', $fromDate)
            ->get()
            ->row_array();

        $debitTotal = is_array($sums) ? (float) ($sums['debit_total'] ?? 0) : 0.0;
        $creditTotal = is_array($sums) ? (float) ($sums['credit_total'] ?? 0) : 0.0;

        return $openingNet + ($debitTotal - $creditTotal);
    }

    public function getLedgerEntries(
        int $branchId,
        int $ledgerId,
        string $fromDate,
        string $toDate
    ): array {
        return $this->db
            ->select(
                'av.id as voucher_id, av.voucher_no, av.voucher_type, av.transaction_date, av.narration,' .
                ' ve.id as entry_id, ve.amount, ve.entry_type, ve.line_narration'
            )
            ->from('voucher_entries ve')
            ->join('account_vouchers av', 'av.id = ve.voucher_id')
            ->where('ve.ledger_id', $ledgerId)
            ->where('av.transaction_date >=', $fromDate)
            ->where('av.transaction_date <=', $toDate)
            ->order_by('av.transaction_date', 'ASC')
            ->order_by('av.id', 'ASC')
            ->order_by('ve.id', 'ASC')
            ->get()
            ->result_array();
    }

    public function getTrialBalanceTotals(int $branchId, string $fromDate, string $toDate): array
    {
        return $this->db
            ->select('al.id as ledger_id, al.name as ledger_name, ag.nature as group_nature')
            ->select("SUM(CASE WHEN ve.entry_type = 'Dr' THEN ve.amount ELSE 0 END) as debit_total", false)
            ->select("SUM(CASE WHEN ve.entry_type = 'Cr' THEN ve.amount ELSE 0 END) as credit_total", false)
            ->from('account_ledgers al')
            ->join('account_groups ag', 'ag.id = al.group_id')
            ->join('voucher_entries ve', 've.ledger_id = al.id', 'left')
            ->join('account_vouchers av', 'av.id = ve.voucher_id', 'left')
            ->group_start()
            ->where('av.id IS NULL', null, false)
            ->or_group_start()
            ->where('av.transaction_date >=', $fromDate)
            ->where('av.transaction_date <=', $toDate)
            ->group_end()
            ->group_end()
            ->group_by(['al.id', 'al.name', 'ag.nature'])
            ->order_by('al.name', 'ASC')
            ->get()
            ->result_array();
    }

    public function countVouchers(
        int $branchId,
        string $fromDate,
        string $toDate,
        ?string $voucherType,
        ?string $search
    ): int {
        $builder = $this->buildVouchersQuery($fromDate, $toDate, $voucherType, $search);
        $row = $builder
            ->select('COUNT(*) as total_rows', false)
            ->get()
            ->row_array();

        return is_array($row) ? (int) ($row['total_rows'] ?? 0) : 0;
    }

    public function getVouchers(
        int $branchId,
        string $fromDate,
        string $toDate,
        ?string $voucherType,
        ?string $search,
        ?int $limit,
        int $offset
    ): array {
        $builder = $this->buildVouchersQuery($fromDate, $toDate, $voucherType, $search)
            ->select(self::DEFAULT_VOUCHER_SELECT)
            ->order_by('transaction_date', 'ASC')
            ->order_by('id', 'ASC');

        // null limit = all rows (print view)
        if ($limit !== null) {
            $builder->limit($limit, $offset);
        }

        return $builder->get()->result_array();
    }

    public function getBranchName(int $branchId): string
    {
        $row = $this->db
            ->select('branch_name')
            ->where('branch_id', $branchId)
            ->get('branch')
            ->row_array();

        return $row['branch_name'] ?? '';
    }

    public function getVoucherTotals(
        string $fromDate,
        string $toDate,
        ?string $voucherType,
        ?string $search
    ): array {
        $row = $this->buildVouchersQuery($fromDate, $toDate, $voucherType, $search)
            ->select("COALESCE(SUM(CASE WHEN ve.entry_type = 'Dr' THEN ve.amount ELSE 0 END), 0) as total_debit", false)
            ->select("COALESCE(SUM(CASE WHEN ve.entry_type = 'Cr' THEN ve.amount ELSE 0 END), 0) as total_credit", false)
            ->join('voucher_entries ve', 've.voucher_id = account_vouchers.id')
            ->get()
            ->row_array();

        return [
            'total_debit' => round((float) ($row['total_debit'] ?? 0), 2),
            'total_credit' => round((float) ($row['total_credit'] ?? 0), 2),
        ];
    }

    public function getVoucherEntriesByVoucherIds(int $branchId, array $voucherIds): array
    {
        $voucherIds = array_values(array_filter($voucherIds, static fn ($id) => (int) $id > 0));
        if ($voucherIds === []) {
            return [];
        }

        return $this->db
            ->select('ve.voucher_id, ve.amount, ve.entry_type, al.name as ledger_name')
            ->from('voucher_entries ve')
            ->join('account_ledgers al', 'al.id = ve.ledger_id')
            ->where_in('ve.voucher_id', $voucherIds)
            ->order_by('ve.voucher_id', 'ASC')
            ->order_by('ve.id', 'ASC')
            ->get()
            ->result_array();
    }

    public function getLedgerIdByNames(int $branchId, array $names, ?string $nature = null): int
    {
        $names = array_values(array_filter($names, static fn ($name) => trim((string) $name) !== ''));
        if ($names === []) {
            return 0;
        }

        $builder = $this->db
            ->select('al.id')
            ->from('account_ledgers al')
            ->where_in('al.name', $names)
            ->limit(1);

        if ($nature !== null && $nature !== '') {
            $builder
                ->join('account_groups ag', 'ag.id = al.group_id')
                ->where('ag.nature', $nature);
        }

        $row = $builder->get()->row_array();

        return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
    }

    private function buildVouchersQuery(
        string $fromDate,
        string $toDate,
        ?string $voucherType,
        ?string $search
    ): CI_DB_query_builder {
        $builder = $this->db
            ->from('account_vouchers')
            ->where('transaction_date >=', $fromDate)
            ->where('transaction_date <=', $toDate);

        if ($voucherType !== null && $voucherType !== '') {
            $builder->where('voucher_type', $voucherType);
        }

        if ($search !== null && trim($search) !== '') {
            $builder
                ->group_start()
                ->like('voucher_no', $search)
                ->or_like('narration', $search)
                ->group_end();
        }

        return $builder;
    }
}

