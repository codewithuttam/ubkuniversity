<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Leave request workflow: apply -> validate -> balance check -> pending ->
 * approve/reject/cancel. Only an approved (and not yet cancelled) leave
 * request affects staff_leave_balance or attendance; pending/declined
 * requests never do.
 */
class LeaveService
{
    /** @var CI_Controller */
    protected $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('StaffLeaveBalanceModel');
        $this->ci->load->model('LeaveTypeRuleModel');
        $this->ci->load->library('AttendanceService');
    }

    /**
     * Typed accessor for the CI query builder - CI_Controller doesn't
     * declare $db with a type, so a plain (non-CI_Model) class has no
     * other way to get IDE/static-analysis support for it.
     *
     * @return CI_DB_query_builder|CI_DB_driver|CI_DB_mysqli_driver
     */
    private function db()
    {
        return $this->ci->db;
    }

    /**
     * @param array<string,mixed> $data leave_type_id, leave_from, leave_to,
     *     employee_remark, document_file
     * @return array<string,mixed>
     */
    public function createLeaveRequest(int $staffId, int $branchId, array $data): array
    {
        $errors = $this->validateLeaveRequest($staffId, $branchId, $data);

        if ($errors !== []) {
            throw new InvalidArgumentException(implode(' ', $errors));
        }

        $totalDays = $this->calculateLeaveDays($data['leave_from'], $data['leave_to']);
        $leaveYear = (int) date('Y', strtotime($data['leave_from']));

        $balanceCheck = $this->checkLeaveBalance(
            $branchId,
            $staffId,
            (int) $data['leave_type_id'],
            $leaveYear,
            (float) $totalDays
        );

        if (!$balanceCheck['sufficient']) {
            throw new RuntimeException(
                sprintf('Insufficient leave balance. Available: %s, Requested: %s', $balanceCheck['balance'], $totalDays)
            );
        }

        $this->db()->insert('staff_leave_request', [
            'staff_id'        => $staffId,
            'leave_type_id'   => (int) $data['leave_type_id'],
            'leave_from'      => $data['leave_from'],
            'leave_to'        => $data['leave_to'],
            'leave_days'      => $totalDays,
            'date'            => date('Y-m-d'),
            'fk_branchID'     => (string) $branchId,
            'status'          => 'pending',
            'employee_remark' => (string) ($data['employee_remark'] ?? ''),
            'admin_remark'    => '',
            'document_file'   => (string) ($data['document_file'] ?? '')
        ]);

        return [
            'id'         => (int) $this->db()->insert_id(),
            'status'     => 'pending',
            'leave_days' => $totalDays
        ];
    }

    /**
     * @param array<string,mixed> $data
     * @return array<int,string> validation error messages
     */
    public function validateLeaveRequest(int $staffId, int $branchId, array $data): array
    {
        $errors = [];

        if (empty($data['leave_type_id'])) {
            $errors[] = 'Leave type is required.';
        }

        if (empty($data['leave_from']) || strtotime((string) $data['leave_from']) === false) {
            $errors[] = 'A valid from date is required.';
        }

        if (empty($data['leave_to']) || strtotime((string) $data['leave_to']) === false) {
            $errors[] = 'A valid to date is required.';
        }

        if ($errors !== []) {
            return $errors;
        }

        if (strtotime($data['leave_to']) < strtotime($data['leave_from'])) {
            $errors[] = 'leave_to cannot be before leave_from.';

            return $errors;
        }

        $overlap = $this->db()
            ->select('id')
            ->from('staff_leave_request')
            ->where('staff_id', $staffId)
            ->where('fk_branchID', (string) $branchId)
            ->where_in('status', ['pending', 'approved'])
            ->where('leave_from <=', $data['leave_to'])
            ->where('leave_to >=', $data['leave_from'])
            ->get()
            ->num_rows();

        if ($overlap > 0) {
            $errors[] = 'This date range overlaps an existing pending or approved leave request.';
        }

        return $errors;
    }

    /**
     * @return array{sufficient: bool, balance: float}
     */
    public function checkLeaveBalance(int $branchId, int $staffId, int $leaveTypeId, int $year, float $requestedDays): array
    {
        $rule = $this->ci->LeaveTypeRuleModel->getByLeaveType($branchId, $leaveTypeId);

        // No rule configured for this leave type => no quota enforced.
        if ($rule === null || (float) $rule['yearly_limit'] <= 0.0) {
            return ['sufficient' => true, 'balance' => null];
        }

        $this->ci->StaffLeaveBalanceModel->initializeYear($branchId, $staffId, $leaveTypeId, $year);
        $balance = $this->ci->StaffLeaveBalanceModel->getBalance($branchId, $staffId, $leaveTypeId, $year);
        $available = $balance !== null ? (float) $balance['balance_days'] : 0.0;

        return [
            'sufficient' => $available >= $requestedDays,
            'balance'    => $available
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function approveLeaveRequest(int $id, int $branchId, ?string $adminRemark = null): array
    {
        $request = $this->getRequestOrFail($id, $branchId);

        if ($request['status'] !== 'pending') {
            throw new RuntimeException('Only a pending leave request can be approved.');
        }

        $this->db()->trans_start();

        $this->db()->where('id', $id);
        $this->db()->update('staff_leave_request', [
            'status'       => 'approved',
            'admin_remark' => (string) ($adminRemark ?? '')
        ]);

        $leaveYear = (int) date('Y', strtotime($request['leave_from']));
        $leaveTypeId = (int) $request['leave_type_id'];
        $staffId = (int) $request['staff_id'];

        $this->ci->StaffLeaveBalanceModel->initializeYear($branchId, $staffId, $leaveTypeId, $leaveYear);
        $this->ci->StaffLeaveBalanceModel->adjustUsedDays($branchId, $staffId, $leaveTypeId, $leaveYear, (float) $request['leave_days']);

        $this->reprocessAttendanceForRange($staffId, $branchId, $request['leave_from'], $request['leave_to']);

        $this->db()->trans_complete();

        return ['id' => $id, 'status' => 'approved'];
    }

    /**
     * @return array<string,mixed>
     */
    public function rejectLeaveRequest(int $id, int $branchId, ?string $adminRemark = null): array
    {
        $request = $this->getRequestOrFail($id, $branchId);

        if ($request['status'] !== 'pending') {
            throw new RuntimeException('Only a pending leave request can be rejected.');
        }

        $this->db()->where('id', $id);
        $this->db()->update('staff_leave_request', [
            'status'       => 'declined',
            'admin_remark' => (string) ($adminRemark ?? '')
        ]);

        return ['id' => $id, 'status' => 'declined'];
    }

    /**
     * @return array<string,mixed>
     */
    public function cancelLeaveRequest(int $id, int $branchId): array
    {
        $request = $this->getRequestOrFail($id, $branchId);

        if (!in_array($request['status'], ['pending', 'approved'], true)) {
            throw new RuntimeException('Only a pending or approved leave request can be cancelled.');
        }

        $wasApproved = $request['status'] === 'approved';

        $this->db()->trans_start();

        $this->db()->where('id', $id);
        $this->db()->update('staff_leave_request', ['status' => 'cancelled']);

        if ($wasApproved) {
            $leaveYear = (int) date('Y', strtotime($request['leave_from']));
            $leaveTypeId = (int) $request['leave_type_id'];
            $staffId = (int) $request['staff_id'];

            $this->ci->StaffLeaveBalanceModel->adjustUsedDays($branchId, $staffId, $leaveTypeId, $leaveYear, -1 * (float) $request['leave_days']);
            $this->reprocessAttendanceForRange($staffId, $branchId, $request['leave_from'], $request['leave_to']);
        }

        $this->db()->trans_complete();

        return ['id' => $id, 'status' => 'cancelled'];
    }

    public function calculateLeaveDays(string $from, string $to): int
    {
        $start = new DateTime($from);
        $end = new DateTime($to);
        $interval = $start->diff($end);

        return $interval->days + 1;
    }

    /**
     * Manual balance adjustment (positive or negative), e.g. an admin
     * correction outside the normal approve/cancel flow.
     */
    public function updateLeaveBalance(int $branchId, int $staffId, int $leaveTypeId, int $year, float $delta): void
    {
        $this->ci->StaffLeaveBalanceModel->initializeYear($branchId, $staffId, $leaveTypeId, $year);
        $this->ci->StaffLeaveBalanceModel->adjust($branchId, $staffId, $leaveTypeId, $year, $delta);
    }

    public function creditMonthlyLeave(int $branchId, int $staffId, int $leaveTypeId, int $year): void
    {
        $rule = $this->ci->LeaveTypeRuleModel->getByLeaveType($branchId, $leaveTypeId);

        if ($rule === null || (float) $rule['monthly_credit'] <= 0.0) {
            return;
        }

        $this->ci->StaffLeaveBalanceModel->initializeYear($branchId, $staffId, $leaveTypeId, $year);
        $this->ci->StaffLeaveBalanceModel->creditMonthly(
            $branchId,
            $staffId,
            $leaveTypeId,
            $year,
            (float) $rule['monthly_credit'],
            (float) $rule['yearly_limit']
        );
    }

    public function initializeYearlyLeaveBalance(int $branchId, int $staffId, int $leaveTypeId, int $year, float $openingBalance = 0.0): int
    {
        return $this->ci->StaffLeaveBalanceModel->initializeYear($branchId, $staffId, $leaveTypeId, $year, $openingBalance);
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function getLeaveBalance(int $branchId, int $staffId, int $year): array
    {
        return $this->ci->StaffLeaveBalanceModel->getBalancesForStaff($branchId, $staffId, $year);
    }

    /**
     * Paginated leave balances for every active staff member in the branch,
     * for admin-facing "all staff" views.
     *
     * @return array{items: array<int,array<string,mixed>>, total: int}
     */
    public function getBranchLeaveBalances(int $branchId, int $year, int $page, int $limit): array
    {
        return $this->ci->StaffLeaveBalanceModel->getBranchBalances($branchId, $year, $page, $limit);
    }

    /**
     * @return array{items: array<int,array<string,mixed>>, total: int}
     */
    public function getLeaveHistory(int $branchId, int $staffId, int $page, int $limit): array
    {
        $total = $this->db()
            ->where('fk_branchID', (string) $branchId)
            ->where('staff_id', $staffId)
            ->from('staff_leave_request')
            ->count_all_results();

        $offset = ($page - 1) * $limit;

        $items = $this->db()
            ->where('fk_branchID', (string) $branchId)
            ->where('staff_id', $staffId)
            ->order_by('id', 'DESC')
            ->limit($limit, $offset)
            ->get('staff_leave_request')
            ->result_array();

        return ['items' => $items, 'total' => $total];
    }

    // ------------------------------------------------------------------
    // Internal helpers
    // ------------------------------------------------------------------

    /**
     * @return array<string,mixed>
     */
    private function getRequestOrFail(int $id, int $branchId): array
    {
        $request = $this->db()
            ->where('id', $id)
            ->where('fk_branchID', (string) $branchId)
            ->get('staff_leave_request')
            ->row_array();

        if (!$request) {
            throw new InvalidArgumentException('Leave request not found for this branch.');
        }

        return $request;
    }

    private function reprocessAttendanceForRange(int $staffId, int $branchId, string $from, string $to): void
    {
        $cursor = strtotime($from);
        $end = strtotime($to);

        while ($cursor <= $end) {
            $this->ci->attendanceservice->processAttendance($staffId, $branchId, date('Y-m-d', $cursor));
            $cursor += 86400;
        }
    }
}
