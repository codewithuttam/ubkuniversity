<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * staff_leave_balance CRUD. Balance math (opening + credited + adjustment -
 * used) is always done in the same SQL statement, not read-modify-write in
 * PHP, so concurrent approvals can't race each other.
 */
class StaffLeaveBalanceModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * @return array<string,mixed>|null
     */
    public function getBalance(int $branchID, int $staffID, int $leaveTypeID, int $year): ?array
    {
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('staff_id', $staffID);
        $this->db->where('leave_type_id', $leaveTypeID);
        $this->db->where('leave_year', $year);

        $row = $this->db->get('staff_leave_balance')->row_array();

        return $row !== [] ? $row : null;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function getBalancesForStaff(int $branchID, int $staffID, int $year): array
    {
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('staff_id', $staffID);
        $this->db->where('leave_year', $year);

        return $this->db->get('staff_leave_balance')->result_array();
    }

    /**
     * Paginated leave balances for every active staff member in a branch for
     * a given year, one entry per staff with a nested 'leave_balances' list.
     *
     * @return array{items: array<int,array<string,mixed>>, total: int}
     */
    public function getBranchBalances(
        int $branchID,
        int $year,
        int $page,
        int $limit
    ): array {
        $page = max(1, $page);
        $limit = max(1, $limit);

        // Total active staff
        $total = $this->db
            ->where('fk_branchID', $branchID)
            ->where('status', 'active')
            ->from('staff')
            ->count_all_results();

        // Pagination offset
        $offset = ($page - 1) * $limit;

        // Get active staff
        $staff = $this->db
            ->select('id, employee_id, name, surname')
            ->where('fk_branchID', $branchID)
            ->where('status', 'active')
            ->order_by('name', 'ASC')
            ->limit($limit, $offset)
            ->get('staff')
            ->result_array();

        $staffIds = array_column($staff, 'id');

        // Get leave balances with leave type
        $balances = [];

        if ($staffIds !== []) {
            $balances = $this->db
                ->select('
                staff_leave_balance.*,
                leave_types.type AS leave_type
            ')
                ->from('staff_leave_balance')
                ->join(
                    'leave_types',
                    'leave_types.id = staff_leave_balance.leave_type_id',
                    'inner'
                )
                ->where('staff_leave_balance.fk_branchID', $branchID)
                ->where('staff_leave_balance.leave_year', $year)
                ->where_in('staff_leave_balance.staff_id', $staffIds)
                ->get()
                ->result_array();
        }

        // Group balances by staff ID
        $balancesByStaffId = [];

        foreach ($balances as $balance) {
            $balancesByStaffId[(int) $balance['staff_id']][] = $balance;
        }

        // Attach balances to each staff member
        $items = array_map(
            static function (array $row) use ($balancesByStaffId): array {
                $row['leave_balances'] =
                    $balancesByStaffId[(int) $row['id']] ?? [];

                return $row;
            },
            $staff
        );

        return [
            'items' => $items,
            'total' => $total,
        ];
    }

    /**
     * Create the yearly balance row if it doesn't exist yet.
     */
    public function initializeYear(
        int $branchID,
        int $staffID,
        int $leaveTypeID,
        int $year,
        float $openingBalance = 0.0
    ): int {
        $existing = $this->getBalance($branchID, $staffID, $leaveTypeID, $year);

        if ($existing !== null) {
            return (int) $existing['id'];
        }

        $this->db->insert('staff_leave_balance', [
            'fk_branchID'     => $branchID,
            'staff_id'        => $staffID,
            'leave_type_id'   => $leaveTypeID,
            'leave_year'      => $year,
            'opening_balance' => $openingBalance,
            'balance_days'    => $openingBalance
        ]);

        return (int) $this->db->insert_id();
    }

    /**
     * Add credited_days, capped so total credited never exceeds
     * $yearlyLimit for the year (skips silently once the cap is reached).
     */
    public function creditMonthly(
        int $branchID,
        int $staffID,
        int $leaveTypeID,
        int $year,
        float $monthlyCredit,
        float $yearlyLimit
    ): void {
        $this->db->set(
            'credited_days',
            'LEAST(credited_days + ' . (float) $monthlyCredit . ', ' . (float) $yearlyLimit . ')',
            false
        );
        $this->db->set('balance_days', 'opening_balance + credited_days + adjustment_days - used_days', false);
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('staff_id', $staffID);
        $this->db->where('leave_type_id', $leaveTypeID);
        $this->db->where('leave_year', $year);
        $this->db->update('staff_leave_balance');
    }

    /**
     * Increase/decrease used_days by a signed delta (positive = consume
     * balance on approval, negative = restore balance on cancellation).
     */
    public function adjustUsedDays(int $branchID, int $staffID, int $leaveTypeID, int $year, float $delta): void
    {
        $this->db->set('used_days', 'used_days + (' . (float) $delta . ')', false);
        $this->db->set('balance_days', 'opening_balance + credited_days + adjustment_days - used_days', false);
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('staff_id', $staffID);
        $this->db->where('leave_type_id', $leaveTypeID);
        $this->db->where('leave_year', $year);
        $this->db->update('staff_leave_balance');
    }

    /**
     * Manual balance adjustment (positive or negative).
     */
    public function adjust(int $branchID, int $staffID, int $leaveTypeID, int $year, float $delta): void
    {
        $this->db->set('adjustment_days', 'adjustment_days + (' . (float) $delta . ')', false);
        $this->db->set('balance_days', 'opening_balance + credited_days + adjustment_days - used_days', false);
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('staff_id', $staffID);
        $this->db->where('leave_type_id', $leaveTypeID);
        $this->db->where('leave_year', $year);
        $this->db->update('staff_leave_balance');
    }
}
