<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Leave request workflow: apply -> validate -> balance check -> pending ->
 * approve/reject/cancel. An admin may approve/reject/cancel/edit a request
 * in any status; changeStatus() keeps balance + attendance consistent. Only an approved (and not yet cancelled) leave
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
     * Admin edit of a leave request in ANY status. No status, overlap or
     * balance checks - only the dates must be valid. Unsent fields keep
     * their stored value; leave_days is recalculated.
     *
     * If the request is approved, its effects move with it: the old
     * days/type/year are given back, the new ones are charged, and
     * attendance is reprocessed for both the old and new date ranges.
     *
     * @param array<string,mixed> $data any of leave_type_id, leave_from,
     *     leave_to, employee_remark, document_file, admin_remark
     * @return array<string,mixed> the updated row
     */
    public function updateLeaveRequest(int $id, int $branchId, array $data): array
    {
        $request = $this->getRequestOrFail($id, $branchId);

        $editable = ['leave_type_id', 'leave_from', 'leave_to', 'employee_remark', 'document_file', 'admin_remark'];
        $merged = array_merge(
            array_intersect_key($request, array_flip($editable)),
            array_intersect_key($data, array_flip($editable))
        );

        if (strtotime((string) $merged['leave_from']) === false || strtotime((string) $merged['leave_to']) === false) {
            throw new InvalidArgumentException('leave_from and leave_to must be valid dates.');
        }
        if (strtotime($merged['leave_to']) < strtotime($merged['leave_from'])) {
            throw new InvalidArgumentException('leave_to cannot be before leave_from.');
        }

        $merged['leave_type_id'] = (int) $merged['leave_type_id'];
        $merged['leave_days'] = $this->calculateLeaveDays($merged['leave_from'], $merged['leave_to']);
        $merged['employee_remark'] = (string) ($merged['employee_remark'] ?? '');
        $merged['document_file'] = (string) ($merged['document_file'] ?? '');
        $merged['admin_remark'] = (string) ($merged['admin_remark'] ?? '');

        $this->db()->trans_start();

        $this->db()->where('id', $id);
        $this->db()->update('staff_leave_request', $merged);

        if ($request['status'] === 'approved') {
            $updated = array_merge($request, $merged);
            $this->adjustBalanceFor($request, -1);
            $this->adjustBalanceFor($updated, 1);
            $this->reprocessAttendanceForRange((int) $request['staff_id'], $branchId, $request['leave_from'], $request['leave_to']);
            $this->reprocessAttendanceForRange((int) $request['staff_id'], $branchId, $updated['leave_from'], $updated['leave_to']);
        }

        $this->db()->trans_complete();

        return $this->getRequestOrFail($id, $branchId);
    }

    /**
     * @param array<string,mixed> $data
     * @param int|null $excludeId request being edited, skipped in the overlap check
     * @return array<int,string> validation error messages
     */
    public function validateLeaveRequest(int $staffId, int $branchId, array $data, ?int $excludeId = null): array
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

        $this->db()
            ->select('id')
            ->from('staff_leave_request')
            ->where('staff_id', $staffId)
            ->where('fk_branchID', (string) $branchId)
            ->where_in('status', ['pending', 'approved'])
            ->where('leave_from <=', $data['leave_to'])
            ->where('leave_to >=', $data['leave_from']);

        if ($excludeId !== null) {
            $this->db()->where('id !=', $excludeId);
        }

        $overlap = $this->db()->get()->num_rows();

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

        return $this->changeStatus($request, $branchId, 'approved', ['admin_remark' => (string) ($adminRemark ?? '')]);
    }

    /**
     * Allowed from any status. Rejecting an approved request gives the
     * days back and reprocesses attendance.
     *
     * @return array<string,mixed>
     */
    public function rejectLeaveRequest(int $id, int $branchId, ?string $adminRemark = null): array
    {
        $request = $this->getRequestOrFail($id, $branchId);

        return $this->changeStatus($request, $branchId, 'declined', ['admin_remark' => (string) ($adminRemark ?? '')]);
    }

    /**
     * Admin: allowed from any status. Staff ($byAdmin = false): only from
     * pending or approved. Cancelling an approved request gives the days
     * back and reprocesses attendance.
     *
     * @return array<string,mixed>
     */
    public function cancelLeaveRequest(int $id, int $branchId, bool $byAdmin = false): array
    {
        $request = $this->getRequestOrFail($id, $branchId);

        if (!$byAdmin && !in_array($request['status'], ['pending', 'approved'], true)) {
            throw new RuntimeException('Only a pending or approved leave request can be cancelled.');
        }

        return $this->changeStatus($request, $branchId, 'cancelled');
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
     * Moves a request to $newStatus from whatever status it is in, keeping
     * staff_leave_balance and attendance in step: only the transition
     * into or out of 'approved' touches them, so repeating an action
     * (e.g. approving an approved request) never double-counts.
     *
     * @param array<string,mixed> $request
     * @param array<string,mixed> $extra extra columns to save (admin_remark)
     * @return array<string,mixed>
     */
    private function changeStatus(array $request, int $branchId, string $newStatus, array $extra = []): array
    {
        $id = (int) $request['id'];
        $wasApproved = $request['status'] === 'approved';
        $isApproved = $newStatus === 'approved';

        $this->db()->trans_start();

        $this->db()->where('id', $id);
        $this->db()->update('staff_leave_request', array_merge(['status' => $newStatus], $extra));

        if ($wasApproved !== $isApproved) {
            $this->adjustBalanceFor($request, $isApproved ? 1 : -1);
            $this->reprocessAttendanceForRange((int) $request['staff_id'], $branchId, $request['leave_from'], $request['leave_to']);
        }

        $this->db()->trans_complete();

        return ['id' => $id, 'status' => $newStatus];
    }

    /**
     * Charges (+1) or gives back (-1) a request's leave_days on its
     * type/year balance row.
     *
     * @param array<string,mixed> $request
     */
    private function adjustBalanceFor(array $request, int $sign): void
    {
        $branchId = (int) $request['fk_branchID'];
        $staffId = (int) $request['staff_id'];
        $leaveTypeId = (int) $request['leave_type_id'];
        $leaveYear = (int) date('Y', strtotime($request['leave_from']));

        $this->ci->StaffLeaveBalanceModel->initializeYear($branchId, $staffId, $leaveTypeId, $leaveYear);
        $this->ci->StaffLeaveBalanceModel->adjustUsedDays($branchId, $staffId, $leaveTypeId, $leaveYear, $sign * (float) $request['leave_days']);
    }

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
