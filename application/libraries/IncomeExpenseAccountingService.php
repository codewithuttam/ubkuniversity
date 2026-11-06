<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Posts branch Income / Expense entries (api/branchapi/income,
 * api/branchapi/expense) into the double-entry accounting module.
 *
 *   Income  -> Receipt voucher: Dr cash/bank ledger, Cr income ledger
 *   Expense -> Payment voucher: Dr expense ledger,   Cr cash/bank ledger
 *
 * The voucher is linked both ways: income/expenses.voucher_id and
 * account_vouchers.reference_module/reference_id. Editing the entry
 * rewrites the same voucher (voucher_no is kept); deleting it removes it.
 *
 * Ledgers are not filtered by branch - seeded ledgers carry branch_id = 1
 * in every school database, matching api/accounts/ledger/dropdown.
 */
final class IncomeExpenseAccountingService
{
    public const TYPE_INCOME = 'income';
    public const TYPE_EXPENSE = 'expense';

    /** account_groups.name values whose ledgers count as cash/bank */
    private const PAYMENT_GROUPS = ['Cash in Hand', 'Bank Accounts'];

    private const CONFIG = [
        self::TYPE_INCOME => [
            'table' => 'income',
            'nature' => 'income',
            'voucher_type' => 'Receipt',
            'reference_module' => 'branch_income',
        ],
        self::TYPE_EXPENSE => [
            'table' => 'expenses',
            'nature' => 'expense',
            'voucher_type' => 'Payment',
            'reference_module' => 'branch_expense',
        ],
    ];

    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('Account_model');
        $this->ci->load->library('AccountingService');
    }

    /**
     * Typed accessor for the CI query builder - CI_Controller doesn't
     * declare $db with a type, so the IDE can't resolve its methods
     * (same approach as LeaveService::db()).
     *
     * @return CI_DB_query_builder|CI_DB_driver|CI_DB_mysqli_driver
     */
    private function db()
    {
        return $this->ci->db;
    }

    /**
     * Dropdown data for the add/edit form.
     *
     * @return array{ledgers: array<int,array<string,mixed>>, payment_ledgers: array<int,array<string,mixed>>}
     */
    public function getLedgerOptions(string $type): array
    {
        $config = $this->config($type);
        // Resolved before the ledger queries - running it mid-chain would
        // leak into the shared query builder.
        $paymentGroupIds = $this->paymentGroupIds();

        $ledgers = $this->db()
            ->select('al.id, al.name, al.code, ag.name as group_name')
            ->from('account_ledgers al')
            ->join('account_groups ag', 'ag.id = al.group_id')
            ->where('ag.nature', $config['nature'])
            ->where('al.status', 'active')
            ->order_by('ag.name, al.name')
            ->get()
            ->result_array();

        $paymentLedgers = $this->db()
            ->select('al.id, al.name, al.code, ag.name as group_name')
            ->from('account_ledgers al')
            ->join('account_groups ag', 'ag.id = al.group_id')
            ->where_in('ag.id', $paymentGroupIds)
            ->where('al.status', 'active')
            ->order_by('ag.name, al.name')
            ->get()
            ->result_array();

        return ['ledgers' => $ledgers, 'payment_ledgers' => $paymentLedgers];
    }

    /**
     * Throws InvalidArgumentException with a user-facing message when the
     * ledgers are missing, inactive, or of the wrong kind, or when no
     * active academic year exists (createVoucher needs one).
     */
    public function validate(string $type, $ledgerId, $paymentLedgerId, $amount): void
    {
        $config = $this->config($type);
        $label = $type === self::TYPE_INCOME ? 'Income ledger' : 'Expense ledger';

        if ((int) $ledgerId < 1) {
            throw new InvalidArgumentException($label . ' (ledger_id) is required.');
        }
        if ((int) $paymentLedgerId < 1) {
            throw new InvalidArgumentException('Cash/Bank ledger (payment_ledger_id) is required.');
        }
        if ((float) $amount <= 0) {
            throw new InvalidArgumentException('Amount must be greater than zero.');
        }

        $ledger = $this->findActiveLedger((int) $ledgerId);
        if ($ledger === null || $ledger['nature'] !== $config['nature']) {
            throw new InvalidArgumentException($label . ' is invalid or inactive.');
        }

        $paymentLedger = $this->findActiveLedger((int) $paymentLedgerId);
        if ($paymentLedger === null || !in_array((int) $paymentLedger['group_id'], $this->paymentGroupIds(), true)) {
            throw new InvalidArgumentException('Cash/Bank ledger is invalid or inactive.');
        }

        if (!$this->ci->Account_model->get_active_academic_year()) {
            throw new InvalidArgumentException('No active academic year found. Activate one before posting to accounts.');
        }
    }

    /**
     * Ledgers picked on another collection screen (e.g. fee collection),
     * where both are optional: 0/empty means "use the module's default".
     * A ledger that is given must pass the same checks as validate().
     *
     * @return array{ledger_id: ?int, payment_ledger_id: ?int}
     * @throws InvalidArgumentException with a user-facing message
     */
    public function resolveOptionalLedgers(string $type, $ledgerId, $paymentLedgerId): array
    {
        $config = $this->config($type);
        $label = $type === self::TYPE_INCOME ? 'Income ledger' : 'Expense ledger';
        $ledgerId = is_numeric($ledgerId) ? (int) $ledgerId : 0;
        $paymentLedgerId = is_numeric($paymentLedgerId) ? (int) $paymentLedgerId : 0;

        if ($ledgerId > 0) {
            $ledger = $this->findActiveLedger($ledgerId);
            if ($ledger === null || $ledger['nature'] !== $config['nature']) {
                throw new InvalidArgumentException($label . ' is invalid or inactive.');
            }
        }

        if ($paymentLedgerId > 0) {
            $paymentLedger = $this->findActiveLedger($paymentLedgerId);
            if ($paymentLedger === null || !in_array((int) $paymentLedger['group_id'], $this->paymentGroupIds(), true)) {
                throw new InvalidArgumentException('Cash/Bank ledger is invalid or inactive.');
            }
        }

        return [
            'ledger_id' => $ledgerId > 0 ? $ledgerId : null,
            'payment_ledger_id' => $paymentLedgerId > 0 ? $paymentLedgerId : null,
        ];
    }

    /**
     * Creates the voucher for an income/expense row, or rewrites the one
     * already linked to it, and stores the ledger + voucher ids on the row.
     *
     * @param array<string,mixed> $row saved income/expenses row (needs id, date, amount, name, invoice_no)
     * @return int voucher id
     */
    public function post(string $type, array $row, int $ledgerId, int $paymentLedgerId, int $branchId, int $userId, ?string $paymentMode = null): int
    {
        $config = $this->config($type);
        $amount = round((float) $row['amount'], 2);
        $narration = sprintf(
            '%s: %s%s',
            $type === self::TYPE_INCOME ? 'Income' : 'Expense',
            (string) $row['name'],
            !empty($row['invoice_no']) ? ' (Invoice ' . $row['invoice_no'] . ')' : ''
        );

        $debitLedger = $type === self::TYPE_INCOME ? $paymentLedgerId : $ledgerId;
        $creditLedger = $type === self::TYPE_INCOME ? $ledgerId : $paymentLedgerId;
        $entries = [
            ['ledger_id' => $debitLedger, 'amount' => $amount, 'entry_type' => 'Dr', 'line_narration' => $narration],
            ['ledger_id' => $creditLedger, 'amount' => $amount, 'entry_type' => 'Cr', 'line_narration' => $narration],
        ];
        $paymentModeId = $paymentMode !== null && $paymentMode !== ''
            ? $this->ci->Account_model->get_payment_mode_id_by_name($paymentMode)
            : null;

        $voucherId = (int) ($row['voucher_id'] ?? 0);
        $existing = $voucherId > 0
            ? $this->db()->where('id', $voucherId)->get('account_vouchers')->row_array()
            : null;

        if ($existing) {
            $this->rewriteVoucher($voucherId, $existing, $row['date'], $narration, $paymentModeId, $entries, $userId);
        } else {
            $voucherId = (int) $this->ci->accountingservice->createVoucher([
                'voucher_type' => $config['voucher_type'],
                'date' => $row['date'],
                'branch_id' => $branchId,
                'created_by' => $userId,
                'reference_module' => $config['reference_module'],
                'reference_id' => (int) $row['id'],
                'payment_mode_id' => $paymentModeId,
                'narration' => $narration,
                'entries' => $entries,
            ]);
        }

        $this->db()->where('id', (int) $row['id'])->update($config['table'], [
            'ledger_id' => $ledgerId,
            'payment_ledger_id' => $paymentLedgerId,
            'voucher_id' => $voucherId,
        ]);

        return $voucherId;
    }

    /**
     * Removes the voucher linked to an income/expense row (if any).
     */
    public function deleteVoucher(?int $voucherId, int $userId): void
    {
        if ($voucherId === null || $voucherId < 1) {
            return;
        }

        $voucher = $this->db()->where('id', $voucherId)->get('account_vouchers')->row_array();
        if (!$voucher) {
            return;
        }

        $db = $this->db();
        $db->trans_start();
        $this->ci->Account_model->log_transaction([
            'voucher_id' => $voucherId,
            'action' => 'DELETE',
            'payload' => json_encode([
                'voucher' => $voucher,
                'entries' => $db->where('voucher_id', $voucherId)->get('voucher_entries')->result_array(),
            ]),
            'user_id' => $userId,
            'ip_address' => $this->ipAddress(),
        ]);
        $db->where('voucher_id', $voucherId)->delete('voucher_entries');
        $db->where('id', $voucherId)->delete('account_vouchers');
        $db->trans_complete();
    }

    /**
     * @param array<string,mixed> $existing
     * @param array<int,array<string,mixed>> $entries
     */
    private function rewriteVoucher(int $voucherId, array $existing, string $date, string $narration, ?int $paymentModeId, array $entries, int $userId): void
    {
        $db = $this->db();
        $before = [
            'voucher' => $existing,
            'entries' => $db->where('voucher_id', $voucherId)->get('voucher_entries')->result_array(),
        ];

        $db->trans_start();
        $db->where('id', $voucherId)->update('account_vouchers', [
            'transaction_date' => $date,
            'narration' => $narration,
            'payment_mode_id' => $paymentModeId,
        ]);
        $db->where('voucher_id', $voucherId)->delete('voucher_entries');
        $this->ci->Account_model->insert_entries($entries, $voucherId);
        $this->ci->Account_model->log_transaction([
            'voucher_id' => $voucherId,
            'action' => 'UPDATE',
            'payload' => json_encode(['before' => $before, 'after' => ['entries' => $entries]]),
            'user_id' => $userId,
            'ip_address' => $this->ipAddress(),
        ]);
        $db->trans_complete();

        if ($db->trans_status() === false) {
            throw new RuntimeException('Failed to update the accounting voucher.');
        }
    }

    /**
     * @return array<string,mixed>|null ledger row plus its group's nature
     */
    private function findActiveLedger(int $ledgerId): ?array
    {
        $row = $this->db()
            ->select('al.id, al.group_id, ag.nature')
            ->from('account_ledgers al')
            ->join('account_groups ag', 'ag.id = al.group_id')
            ->where('al.id', $ledgerId)
            ->where('al.status', 'active')
            ->get()
            ->row_array();

        return $row ?: null;
    }

    /**
     * Ids of the Cash in Hand / Bank Accounts groups and their direct sub-groups.
     *
     * @return array<int,int>
     */
    private function paymentGroupIds(): array
    {
        $roots = array_map('intval', array_column(
            $this->db()->select('id')->where_in('name', self::PAYMENT_GROUPS)->get('account_groups')->result_array(),
            'id'
        ));
        if ($roots === []) {
            return [0];
        }

        $children = array_map('intval', array_column(
            $this->db()->select('id')->where_in('parent_id', $roots)->get('account_groups')->result_array(),
            'id'
        ));

        return array_values(array_unique(array_merge($roots, $children)));
    }

    /**
     * CI's Input::ip_address() raises a deprecation notice on PHP 8.1+,
     * which corrupts the JSON response - read the server vars directly,
     * as AccountingService does.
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

    /**
     * @return array<string,string>
     */
    private function config(string $type): array
    {
        if (!isset(self::CONFIG[$type])) {
            throw new InvalidArgumentException('Unknown type: ' . $type);
        }

        return self::CONFIG[$type];
    }
}
