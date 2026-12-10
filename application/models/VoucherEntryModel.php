<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
class VoucherEntryModel extends CI_Model
{
   public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function createVoucher(array $payload, int $userId, string $ipAddress): int
    {
        $data = $this->validateVoucherPayload($payload, false);
        $this->assertUniversityAllows(null, [$data['transaction_date']]);
        $this->load->library('AccountingService');
        $service = $this->accountingservice;

        $voucherId = $service->createVoucher([
            'voucher_type' => $data['voucher_type'],
            'transaction_date' => $data['transaction_date'],
            'branch_id' => $data['branch_id'],
            'created_by' => $userId,
            'fiscal_year_id' => $data['fiscal_year_id'],
            'payment_mode_id' => $data['payment_mode_id'],
            'reference_module' => $data['reference_module'],
            'reference_id' => $data['reference_id'],
            'narration' => $data['narration'],
            'entries' => $data['entries'],
            'ip_address' => $ipAddress,
        ]);

        return (int) $voucherId;
    }

    public function updateVoucher(int $voucherId, array $payload, int $userId, string $ipAddress): bool
    {
        $data = $this->validateVoucherPayload($payload, true);

        $existing = $this->getVoucherById($voucherId);
        if ($existing === null) {
            return false;
        }
        $this->assertUniversityAllows($voucherId, [(string) ($existing['voucher']['transaction_date'] ?? ''), $data['transaction_date']]);

        $this->db->trans_begin();
        try {
            $voucherMaster = [
                'voucher_type' => $data['voucher_type'],
                'transaction_date' => $data['transaction_date'],
                'fiscal_year_id' => $data['fiscal_year_id'],
                'narration' => $data['narration'],
                'reference_module' => $data['reference_module'],
                'reference_id' => $data['reference_id'],
                'payment_mode_id' => $data['payment_mode_id'],
                'branch_id' => $data['branch_id'],
            ];

            $this->db->where('id', $voucherId);
            $this->db->update('account_vouchers', $voucherMaster);

            $this->replaceVoucherEntries($voucherId, $data['entries']);

            $this->insertTransactionLog($voucherId, 'UPDATE', [
                'before' => $existing,
                'after' => [
                    'voucher' => array_merge($existing['voucher'], $voucherMaster),
                    'entries' => $data['entries'],
                ],
            ], $userId, $ipAddress);

            $this->commitOrThrow();

            return true;
        } catch (Throwable $throwable) {
            $this->db->trans_rollback();
            throw $throwable;
        }
    }

    public function deleteVoucher(int $voucherId, int $userId, string $ipAddress): bool
    {
        $existing = $this->getVoucherById($voucherId);
        if ($existing === null) {
            return false;
        }
        $this->assertUniversityAllows($voucherId, [(string) ($existing['voucher']['transaction_date'] ?? '')]);

        $this->db->trans_begin();
        try {
            $this->insertTransactionLog($voucherId, 'DELETE', $existing, $userId, $ipAddress);

            $this->db->where('voucher_id', $voucherId);
            $this->db->delete('voucher_entries');

            $this->db->where('id', $voucherId);
            $this->db->delete('account_vouchers');

            $this->commitOrThrow();

            return true;
        } catch (Throwable $throwable) {
            $this->db->trans_rollback();
            throw $throwable;
        }
    }

    public function getVoucherById(int $voucherId): ?array
    {
        $this->db->from('account_vouchers');
        $this->db->where('id', $voucherId);
        $voucher = $this->db->get()->row_array();
        if (!$voucher) {
            return null;
        }

        $this->db->from('voucher_entries');
        $this->db->where('voucher_id', $voucherId);
        $this->db->order_by('id', 'ASC');
        $entries = $this->db->get()->result_array();

        return [
            'voucher' => $voucher,
            'entries' => $entries,
        ];
    }

    public function listVouchers(array $filters, int $page, int $perPage): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(200, $perPage));
        $offset = ($page - 1) * $perPage;

        $queryBuilder = $this->buildVoucherListQuery($filters);
        $total = (int) $queryBuilder->count_all_results('', false);

        $sortBy = (string) ($filters['sort_by'] ?? 'id');
        $sortDir = strtoupper((string) ($filters['sort_dir'] ?? 'DESC'));
        $allowedSort = ['id', 'voucher_no', 'transaction_date', 'voucher_type'];
        if (!in_array($sortBy, $allowedSort, true)) {
            $sortBy = 'id';
        }
        if (!in_array($sortDir, ['ASC', 'DESC'], true)) {
            $sortDir = 'DESC';
        }

        $queryBuilder->order_by('account_vouchers.' . $sortBy, $sortDir);
        $queryBuilder->limit($perPage, $offset);
        $rows = $queryBuilder->get()->result_array();

        return [
            'rows' => $rows,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total_rows' => $total,
                'total_pages' => (int) ceil($total / $perPage),
            ],
        ];
    }

    public function getNextVoucherNumber(string $voucherType, int $branchId): string
    {
        return $this->generateVoucherNumber($voucherType, $branchId);
    }

    public function searchLedgers(string $keyword, int $limit = 20): array
    {
        $keyword = trim($keyword);
        if ($keyword === '') {
            return [];
        }

        $limit = max(1, min(100, $limit));

        $this->db->select('id, name');
        $this->db->from('account_ledgers');
        $this->db->where('status', 'active');
        $this->db->like('name', $keyword);
        $this->db->order_by('name', 'ASC');
        $this->db->limit($limit);
        return $this->db->get()->result_array();
    }

    public function getPaymentModes(bool $activeOnly = true): array
    {
        $this->db->from('payment_modes');
        if ($activeOnly) {
            $this->db->where('status', 'active');
        }
        $this->db->order_by('name', 'ASC');

        return $this->db->get()->result_array();
    }

    private function validateVoucherPayload(array $payload, bool $isUpdate): array
    {
        $voucherType = trim((string) ($payload['voucher_type'] ?? ''));
        $transactionDate = trim((string) ($payload['transaction_date'] ?? ''));
        $branchId = (int) ($payload['branch_id'] ?? 0);
        $fiscalYearId = (int) ($payload['fiscal_year_id'] ?? 0);
        $paymentModeId = $payload['payment_mode_id'] ?? null;
        $referenceModule = $payload['reference_module'] ?? null;
        $referenceId = $payload['reference_id'] ?? null;
        $narration = (string) ($payload['narration'] ?? '');
        $entries = $payload['entries'] ?? null;

        if ($voucherType === '') {
            throw new InvalidArgumentException('voucher_type is required');
        }

        $allowedTypes = ['Payment', 'Receipt', 'Journal', 'Contra'];
        if (!in_array($voucherType, $allowedTypes, true)) {
            throw new InvalidArgumentException('voucher_type is invalid');
        }

        if ($transactionDate === '') {
            throw new InvalidArgumentException('transaction_date is required');
        }

        $date = DateTime::createFromFormat('Y-m-d', $transactionDate);
        if (!$date || $date->format('Y-m-d') !== $transactionDate) {
            throw new InvalidArgumentException('transaction_date must be in Y-m-d format');
        }

        if ($branchId <= 0) {
            throw new InvalidArgumentException('branch_id is required');
        }

        if ($fiscalYearId <= 0) {
            throw new InvalidArgumentException('fiscal_year_id is required');
        }

        $fiscalYear = $this->getFiscalYearById($fiscalYearId);
        if ($fiscalYear === null) {
            throw new InvalidArgumentException('fiscal_year_id is invalid');
        }
        $this->assertDateInFiscalYear($transactionDate, $fiscalYear);

        if (in_array($voucherType, ['Payment', 'Receipt'], true)) {
            if ($paymentModeId === null || (int) $paymentModeId <= 0) {
                throw new InvalidArgumentException('payment_mode_id is required');
            }
        }

        if (!is_array($entries)) {
            throw new InvalidArgumentException('entries is required');
        }
        if (count($entries) < 2) {
            throw new InvalidArgumentException('Voucher must have at least two entries');
        }

        $normalizedEntries = [];
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                throw new InvalidArgumentException('entries is invalid');
            }

            $ledgerId = (int) ($entry['ledger_id'] ?? 0);
            $entryType = strtoupper(trim((string) ($entry['entry_type'] ?? '')));
            $amount = (float) ($entry['amount'] ?? 0);
            $lineNarration = (string) ($entry['line_narration'] ?? '');

            if ($ledgerId <= 0) {
                throw new InvalidArgumentException('ledger_id is required');
            }
            if (!in_array($entryType, ['DR', 'CR'], true)) {
                throw new InvalidArgumentException('entry_type must be Dr or Cr');
            }
            if ($amount <= 0) {
                throw new InvalidArgumentException('amount must be greater than zero');
            }

            $entryTypeNormalized = $entryType === 'DR' ? 'Dr' : 'Cr';
            if ($entryTypeNormalized === 'Dr') {
                $totalDebit += $amount;
            } else {
                $totalCredit += $amount;
            }

            $normalizedEntries[] = [
                'ledger_id' => $ledgerId,
                'entry_type' => $entryTypeNormalized,
                'amount' => round($amount, 2),
                'line_narration' => $lineNarration,
            ];
        }

        if (abs($totalDebit - $totalCredit) > 0.001) {
            throw new InvalidArgumentException('Debit and Credit totals do not match');
        }

        $this->assertLedgersActive($normalizedEntries);

        return [
            'voucher_type' => $voucherType,
            'transaction_date' => $transactionDate,
            'payment_mode_id' => $paymentModeId === null ? null : (int) $paymentModeId,
            'branch_id' => $branchId,
            'fiscal_year_id' => $fiscalYearId,
            'reference_module' => $referenceModule === null ? null : (string) $referenceModule,
            'reference_id' => $referenceId === null ? null : (int) $referenceId,
            'narration' => $narration,
            'entries' => $normalizedEntries,
        ];
    }

    private function replaceVoucherEntries(int $voucherId, array $entries): void
    {
        $this->db->where('voucher_id', $voucherId);
        $this->db->delete('voucher_entries');

        $rows = [];
        foreach ($entries as $entry) {
            $rows[] = [
                'voucher_id' => $voucherId,
                'ledger_id' => (int) $entry['ledger_id'],
                'amount' => (float) $entry['amount'],
                'entry_type' => (string) $entry['entry_type'],
                'line_narration' => (string) ($entry['line_narration'] ?? ''),
            ];
        }

        $this->db->insert_batch('voucher_entries', $rows);
    }

    private function insertTransactionLog(
        int $voucherId,
        string $action,
        array $payload,
        int $userId,
        string $ipAddress
    ): void {
        $row = [
            'voucher_id' => $voucherId,
            'action' => $action,
            'payload' => json_encode($payload),
            'user_id' => $userId,
            'ip_address' => $ipAddress,
        ];

        $this->db->insert('account_transaction_logs', $row);
    }

    private function commitOrThrow(): void
    {
        $this->db->trans_complete();
        if ($this->db->trans_status() === false) {
            throw new RuntimeException('Database transaction failed');
        }
    }

    private function buildVoucherListQuery(array $filters)
    {
        $this->db->from('account_vouchers');

        if (!empty($filters['voucher_type'])) {
            $this->db->where('account_vouchers.voucher_type', (string) $filters['voucher_type']);
        }
        if (!empty($filters['branch_id'])) {
            $this->db->where('account_vouchers.branch_id', (int) $filters['branch_id']);
        }
        if (!empty($filters['fiscal_year_id'])) {
            $this->db->where('account_vouchers.fiscal_year_id', (int) $filters['fiscal_year_id']);
        }
        if (!empty($filters['voucher_no'])) {
            $this->db->like('account_vouchers.voucher_no', (string) $filters['voucher_no']);
        }
        if (!empty($filters['date_from'])) {
            $this->db->where('account_vouchers.transaction_date >=', (string) $filters['date_from']);
        }
        if (!empty($filters['date_to'])) {
            $this->db->where('account_vouchers.transaction_date <=', (string) $filters['date_to']);
        }
        if (!empty($filters['search'])) {
            $this->db->group_start();
            $this->db->like('account_vouchers.voucher_no', (string) $filters['search']);
            $this->db->or_like('account_vouchers.narration', (string) $filters['search']);
            $this->db->group_end();
        }
        if (!empty($filters['ledger_id'])) {
            $this->db->join('voucher_entries', 'voucher_entries.voucher_id = account_vouchers.id', 'inner');
            $this->db->where('voucher_entries.ledger_id', (int) $filters['ledger_id']);
            $this->db->group_by('account_vouchers.id');
        }

        return $this->db;
    }

    private function generateVoucherNumber(string $voucherType, int $branchId): string
    {
        $this->load->model('Account_model');
        return (string) $this->Account_model->generate_voucher_no($voucherType, $branchId);
    }

    /**
     * University finance (M5) refuses changes to vouchers made by a university
     * posting and to vouchers dated in a closed university month. No effect
     * where the university finance tables do not exist.
     *
     * @throws UniversityVoucherLockedException
     */
    private function assertUniversityAllows(?int $voucherId, array $dates): void
    {
        $this->load->helper('university_usage');
        $reason = university_voucher_lock($this->db, $voucherId, $dates);
        if ($reason !== null) {
            throw new UniversityVoucherLockedException($reason);
        }
    }

    private function getFiscalYearById(int $fiscalYearId): ?array
    {
        $this->db->from('academy_years');
        $this->db->where('id', $fiscalYearId);
        $row = $this->db->get()->row_array();

        return $row ?: null;
    }

    private function assertDateInFiscalYear(string $transactionDate, array $fiscalYear): void
    {
        $start = isset($fiscalYear['start_date']) ? (string) $fiscalYear['start_date'] : '';
        $end = isset($fiscalYear['end_date']) ? (string) $fiscalYear['end_date'] : '';

        if ($start === '' || $end === '') {
            return;
        }

        if ($transactionDate < $start || $transactionDate > $end) {
            throw new InvalidArgumentException('Voucher date must be inside fiscal year');
        }
    }

    private function assertLedgersActive(array $entries): void
    {
        $ledgerIds = array_values(array_unique(array_map(
            static fn(array $entry): int => (int) $entry['ledger_id'],
            $entries
        )));

        if ($ledgerIds === []) {
            throw new InvalidArgumentException('ledger_id is required');
        }

        $this->db->select('id');
        $this->db->from('account_ledgers');
        $this->db->where('status', 'active');
        $this->db->where_in('id', $ledgerIds);
        $rows = $this->db->get()->result_array();

        $found = array_map(static fn(array $row): int => (int) $row['id'], $rows);
        sort($found);
        $expected = $ledgerIds;
        sort($expected);

        if ($found !== $expected) {
            throw new InvalidArgumentException('Ledger is invalid or inactive');
        }
    }
}
