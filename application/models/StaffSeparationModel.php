<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Data access for the Staff Leaving / Final Settlement module
 * (database/staff_separation_migration.sql). Every query is scoped to the
 * branch taken from the validated JWT; the tenant schema is already
 * selected by the Db_switcher hook.
 *
 * Writes to staff / staff_payslip / staff_payroll_breakup / expenses /
 * transactions mirror the existing payroll payment path
 * (HumanResourceModel::addtopayslip) so settlement payments show up in the
 * existing payslip, payroll and expense reports.
 */
class StaffSeparationModel extends CI_Model
{
    public const TABLE = 'staff_separations';
    public const SETTLEMENT_TABLE = 'staff_separation_settlements';
    public const AUDIT_MODULE = 'staff_separation';

    private const DUPLICATE_KEY = 1062;
    private const JOIN_DEPARTMENT = 'department.id = staff.department';
    private const JOIN_DESIGNATION = 'staff_designation.id = staff.designation';

    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * Not cached: the same process can serve several tenants.
     */
    public function isAvailable(): bool
    {
        return $this->db->query('SHOW TABLES LIKE ' . $this->db->escape(self::TABLE))->num_rows() > 0
            && $this->db->query('SHOW TABLES LIKE ' . $this->db->escape(self::SETTLEMENT_TABLE))->num_rows() > 0;
    }

    // ------------------------------------------------------------------
    // Transactions / locks
    // ------------------------------------------------------------------

    public function begin(): void
    {
        $this->db->trans_begin();
    }

    public function commit(): bool
    {
        if ($this->db->trans_status() === false) {
            $this->db->trans_rollback();

            return false;
        }
        $this->db->trans_commit();

        return true;
    }

    public function rollback(): void
    {
        $this->db->trans_rollback();
    }

    /**
     * Row-locks the separation for the rest of the transaction, so two
     * admins acting on the same separation are serialised.
     */
    public function lockSeparation(int $branchID, int $id): ?array
    {
        $row = $this->db->query(
            'SELECT * FROM ' . self::TABLE . ' WHERE id = ? AND fk_branchID = ? FOR UPDATE',
            [$id, $branchID]
        )->row_array();

        return $row ?: null;
    }

    public function lockStaff(int $branchID, int $staffID): ?array
    {
        $row = $this->db->query(
            'SELECT id, date_of_leaving, status FROM staff WHERE id = ? AND fk_branchID = ? FOR UPDATE',
            [$staffID, $branchID]
        )->row_array();

        return $row ?: null;
    }

    // ------------------------------------------------------------------
    // Staff
    // ------------------------------------------------------------------

    public function findStaff(int $branchID, int $staffID): ?array
    {
        $row = $this->db
            ->select("staff.id, staff.employee_id, CONCAT(staff.name, ' ', staff.surname) AS full_name,
                staff.fk_roleid, staff.department AS department_id, staff.designation AS designation_id,
                department.department_name, staff_designation.designation AS designation_name,
                staff.date_of_joining, staff.date_of_leaving, staff.status, staff.steps", false)
            ->from('staff')
            ->join('department', self::JOIN_DEPARTMENT, 'left')
            ->join('staff_designation', self::JOIN_DESIGNATION, 'left')
            ->where('staff.id', $staffID)
            ->where('staff.fk_branchID', $branchID)
            ->limit(1)
            ->get()
            ->row_array();

        return $row ?: null;
    }

    public function staffPayroll(int $branchID, int $staffID): ?array
    {
        $row = $this->db
            ->select('id, basic_pay, net_amount, salary_type')
            ->from('staff_payroll')
            ->where('fk_staffID', $staffID)
            ->where('fk_branchID', $branchID)
            ->order_by('id', 'DESC')
            ->limit(1)
            ->get()
            ->row_array();

        return $row ?: null;
    }

    /**
     * Active staff of the branch without an open separation.
     */
    public function eligibleStaff(int $branchID, string $search, int $limit): array
    {
        $this->db
            ->select("staff.id, staff.employee_id, CONCAT(staff.name, ' ', staff.surname) AS full_name,
                department.department_name, staff_designation.designation AS designation_name,
                staff.date_of_joining", false)
            ->from('staff')
            ->join('department', self::JOIN_DEPARTMENT, 'left')
            ->join('staff_designation', self::JOIN_DESIGNATION, 'left')
            ->join(self::TABLE . ' open_sep', 'open_sep.open_staff_id = staff.id', 'left')
            ->where('staff.fk_branchID', $branchID)
            ->where('staff.status', 'Active')
            ->where('open_sep.id IS NULL', null, false);
        if ($search !== '') {
            $this->db->group_start()
                ->like('staff.name', $search)
                ->or_like('staff.surname', $search)
                ->or_like('staff.employee_id', $search)
                ->or_like("CONCAT(staff.name, ' ', staff.surname)", $search, 'both', false)
                ->group_end();
        }

        return $this->db->order_by('staff.name', 'ASC')->limit($limit)->get()->result_array();
    }

    public function setStaffDateOfLeaving(int $branchID, int $staffID, ?string $date): void
    {
        $this->db->set('date_of_leaving', $date)
            ->where('id', $staffID)
            ->where('fk_branchID', $branchID)
            ->update('staff');
        // University faculty career (U11a): keep the career profile and service book in step; no-op for schools and colleges.
        require_once APPPATH . 'helpers/university_usage_helper.php';
        university_faculty_separation($this->db, $branchID, $staffID, $date);
    }

    public function setStaffStatus(int $branchID, int $staffID, string $status): void
    {
        $this->db->set('status', $status)
            ->where('id', $staffID)
            ->where('fk_branchID', $branchID)
            ->update('staff');
    }

    // ------------------------------------------------------------------
    // Separations
    // ------------------------------------------------------------------

    /**
     * @return int|null new id, or null when the employee already has an
     *                  open separation (unique open_staff_id)
     */
    public function insertSeparation(array $data): ?int
    {
        return $this->insertUnique(self::TABLE, $data);
    }

    public function updateSeparation(int $id, array $data): void
    {
        $this->db->where('id', $id)->update(self::TABLE, $data);
    }

    public function findSeparation(int $branchID, int $id): ?array
    {
        $this->selectSeparationColumns();
        $row = $this->db->where('sep.id', $id)->where('sep.fk_branchID', $branchID)->limit(1)->get()->row_array();

        return $row ?: null;
    }

    /**
     * Open (not rejected / cancelled) separation of one employee.
     */
    public function openSeparationForStaff(int $branchID, int $staffID): ?array
    {
        $row = $this->db->from(self::TABLE)
            ->where('open_staff_id', $staffID)
            ->where('fk_branchID', $branchID)
            ->limit(1)
            ->get()
            ->row_array();

        return $row ?: null;
    }

    /**
     * @param array<string,string> $filters status, separation_type, department, from, to, search
     * @return array{rows:list<array<string,mixed>>,total:int}
     */
    public function listSeparations(int $branchID, array $filters, int $offset, int $limit): array
    {
        $this->selectSeparationColumns();
        $this->applyListFilters($branchID, $filters);
        $total = (int) $this->db->count_all_results('', false);
        $rows = $this->db->order_by('sep.id', 'DESC')->limit($limit, $offset)->get()->result_array();

        return ['rows' => $rows, 'total' => $total];
    }

    private function selectSeparationColumns(): void
    {
        // Latest non-void settlement per separation.
        $latest = '(SELECT s1.* FROM ' . self::SETTLEMENT_TABLE . ' s1 WHERE s1.status <> \'void\' AND s1.id = ('
            . 'SELECT MAX(s2.id) FROM ' . self::SETTLEMENT_TABLE . ' s2 WHERE s2.separation_id = s1.separation_id AND s2.status <> \'void\'))';

        $this->db
            ->select("sep.*, staff.employee_id, CONCAT(staff.name, ' ', staff.surname) AS full_name,
                staff.date_of_joining, staff.date_of_leaving, staff.status AS staff_status,
                department.department_name, staff_designation.designation AS designation_name,
                settle.id AS settlement_id, settle.net_amount AS settlement_amount,
                settle.status AS settlement_status, settle.kind AS settlement_kind", false)
            ->from(self::TABLE . ' sep')
            ->join('staff', 'staff.id = sep.staff_id', 'inner')
            ->join('department', self::JOIN_DEPARTMENT, 'left')
            ->join('staff_designation', self::JOIN_DESIGNATION, 'left')
            ->join($latest . ' settle', 'settle.separation_id = sep.id', 'left', false);
    }

    private function applyListFilters(int $branchID, array $filters): void
    {
        $this->db->where('sep.fk_branchID', $branchID);
        if (!empty($filters['status'])) {
            $this->db->where('sep.status', $filters['status']);
        }
        if (!empty($filters['separation_type'])) {
            $this->db->where('sep.separation_type', $filters['separation_type']);
        }
        if (!empty($filters['department'])) {
            $this->db->where('staff.department', $filters['department']);
        }
        if (!empty($filters['settlement_status'])) {
            $this->db->where('settle.status', $filters['settlement_status']);
        }
        if (!empty($filters['from'])) {
            $this->db->where('sep.last_working_day >=', $filters['from']);
        }
        if (!empty($filters['to'])) {
            $this->db->where('sep.last_working_day <=', $filters['to']);
        }
        if (!empty($filters['search'])) {
            $this->db->group_start()
                ->like('staff.employee_id', $filters['search'])
                ->or_like("CONCAT(staff.name, ' ', staff.surname)", $filters['search'], 'both', false)
                ->group_end();
        }
    }

    // ------------------------------------------------------------------
    // Settlements
    // ------------------------------------------------------------------

    /**
     * @return list<array<string,mixed>> oldest first
     */
    public function settlements(int $branchID, int $separationID): array
    {
        return $this->db->from(self::SETTLEMENT_TABLE)
            ->where('separation_id', $separationID)
            ->where('fk_branchID', $branchID)
            ->order_by('sequence_no', 'ASC')
            ->get()
            ->result_array();
    }

    public function insertSettlement(array $data): ?int
    {
        return $this->insertUnique(self::SETTLEMENT_TABLE, $data);
    }

    public function updateSettlement(int $id, array $data): void
    {
        $this->db->where('id', $id)->update(self::SETTLEMENT_TABLE, $data);
    }

    // ------------------------------------------------------------------
    // Existing payroll tables
    // ------------------------------------------------------------------

    /**
     * Every payslip of the employee (any session), month/year as ints.
     *
     * @return list<array{id:int,month:int,year:int,amount:float}>
     */
    public function payslips(int $branchID, int $staffID): array
    {
        $rows = $this->db
            ->select('id, month, year, Total_Payable_Amount')
            ->from('staff_payslip')
            ->where('staff_id', $staffID)
            ->where('fk_branchID', $branchID)
            ->get()
            ->result_array();

        return array_map(static function (array $row): array {
            return [
                'id'     => (int) $row['id'],
                'month'  => (int) $row['month'],
                'year'   => (int) $row['year'],
                'amount' => (float) $row['Total_Payable_Amount'],
            ];
        }, $rows);
    }

    public function sessionStart(int $branchID, int $sessionID): ?string
    {
        $row = $this->db->select('start_date')->from('academy_years')
            ->where('id', $sessionID)
            ->where('fk_branchID', $branchID)
            ->limit(1)
            ->get()
            ->row_array();

        return $row ? (string) $row['start_date'] : null;
    }

    /**
     * Inserts one paid payslip + its allowance/deduction breakup rows, as
     * HumanResourceModel::addtopayslip() does. Caller owns the transaction.
     */
    public function insertPayslip(array $payslip): int
    {
        $breakups = $this->db
            ->select('setting_payroll_allowances_dedection.*, staff_payroll_allowances_dedection.amount AS total_amount, staff_payroll.fk_staffID')
            ->from('staff_payroll')
            ->join('staff_payroll_allowances_dedection', 'staff_payroll_allowances_dedection.fk_staff_payroll_id = staff_payroll.id')
            ->join('setting_payroll_allowances_dedection', 'setting_payroll_allowances_dedection.id = staff_payroll_allowances_dedection.fk_allowances_dedection_id')
            ->where('staff_payroll.fk_staffID', $payslip['staff_id'])
            ->get()
            ->result_array();

        $this->db->insert('staff_payslip', $payslip);
        $payslipID = (int) $this->db->insert_id();
        if ($payslipID <= 0) {
            throw new RuntimeException('Payslip insert failed.');
        }

        foreach ($breakups as $breakup) {
            $this->db->insert('staff_payroll_breakup', [
                'title'               => $breakup['title'],
                'amount'              => $breakup['Amount'],
                'total_amount'        => $breakup['total_amount'],
                'amount_type'         => $breakup['amount_type'],
                'type'                => $breakup['type'],
                'staff_id'            => $breakup['fk_staffID'],
                'fk_staff_payslip_id' => $payslipID,
            ]);
        }

        return $payslipID;
    }

    public function expenseHeadID(): int
    {
        $row = $this->db->select('id')->from('expense_head')->where('is_system', '1')->limit(1)->get()->row_array();

        return $row ? (int) $row['id'] : 0;
    }

    /**
     * expenses + transactions + transaction_expense, as addtopayslip() does.
     *
     * @return array{0:int,1:int} [expense id, transaction id]
     */
    public function insertExpense(array $expense, array $transaction): array
    {
        $this->db->insert('expenses', $expense);
        $expenseID = (int) $this->db->insert_id();
        $this->db->insert('transactions', $transaction);
        $transactionID = (int) $this->db->insert_id();
        if ($expenseID <= 0 || $transactionID <= 0) {
            throw new RuntimeException('Expense insert failed.');
        }
        $this->db->insert('transaction_expense', [
            'fk_transaction_id'  => $transactionID,
            'fk_expense_id'      => $expenseID,
            'expense_voucher_id' => 1,
        ]);

        return [$expenseID, $transactionID];
    }

    // ------------------------------------------------------------------
    // Audit (existing activity_logs table)
    // ------------------------------------------------------------------

    /**
     * @param 'CREATE'|'UPDATE'|'PAYMENT' $actionType
     * @param array<string,mixed>         $details
     */
    public function audit(int $userID, int $separationID, string $actionType, string $event, array $details, string $remarks, ?string $ip): void
    {
        $this->db->insert('activity_logs', [
            'user_id'     => $userID,
            'user_type'   => 'admin',
            'module'      => self::AUDIT_MODULE,
            'action_type' => $actionType,
            'record_id'   => $separationID,
            'changes'     => json_encode(['event' => $event] + $details),
            'remarks'     => $remarks,
            'ip_address'  => $ip ?? '',
            'created_at'  => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function auditHistory(int $separationID): array
    {
        $rows = $this->db
            ->select('id, user_id, user_type, action_type, changes, remarks, created_at')
            ->from('activity_logs')
            ->where('module', self::AUDIT_MODULE)
            ->where('record_id', $separationID)
            ->order_by('id', 'ASC')
            ->get()
            ->result_array();
        foreach ($rows as &$row) {
            $row['changes'] = json_decode((string) $row['changes'], true) ?: [];
        }

        return $rows;
    }

    // ------------------------------------------------------------------

    /**
     * Insert that reports a unique-key collision as null instead of an
     * error page (db_debug is on outside production) or a
     * mysqli_sql_exception (PHP 8.1+ mysqli default error mode).
     */
    private function insertUnique(string $table, array $data): ?int
    {
        $debug = $this->db->db_debug;
        $this->db->db_debug = false;
        try {
            $ok = $this->db->insert($table, $data);
            $error = $this->db->error();
        } catch (mysqli_sql_exception $exception) {
            $ok = false;
            $error = ['code' => $exception->getCode(), 'message' => $exception->getMessage()];
        } finally {
            $this->db->db_debug = $debug;
        }
        if ($ok) {
            return (int) $this->db->insert_id();
        }
        if ((int) ($error['code'] ?? 0) === self::DUPLICATE_KEY) {
            return null;
        }

        throw new RuntimeException('Insert into ' . $table . ' failed: ' . ($error['message'] ?? 'unknown error'));
    }
}
