<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

final class HostelLeaveService
{
    private const DECIDABLE_STATUSES = ['approved', 'rejected'];

    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('CommonModel');
        $this->ci->load->model('HostelLeaveModel');
    }

    public function applyLeave(int $branchID, int $userID, array $params): array
    {
        $allocationID = (int) ($params['allocation_id'] ?? 0);
        $leaveTypeID = (int) ($params['leave_type_id'] ?? 0);
        $fromDate = trim((string) ($params['from_date'] ?? ''));
        $toDate = trim((string) ($params['to_date'] ?? ''));

        if ($allocationID <= 0 || $leaveTypeID <= 0 || $fromDate === '' || $toDate === '') {
            return $this->fail(REQUIRED_FIELD);
        }
        if (strtotime($toDate) < strtotime($fromDate)) {
            return $this->fail('To date cannot be before from date');
        }
        $allocationRows = $this->ci->CommonModel->showalldata('hostel_allocations', $allocationID, $branchID);
        if (!$allocationRows || $allocationRows[0]['status'] !== 'active') {
            return $this->fail('Allocation is not active');
        }
        if (!$this->ci->CommonModel->showalldata('hostel_leave_types', $leaveTypeID, $branchID)) {
            return $this->fail('Invalid leave type');
        }

        $insert = [
            'fk_branchID' => $branchID,
            'student_id' => (int) $allocationRows[0]['student_id'],
            'allocation_id' => $allocationID,
            'leave_type_id' => $leaveTypeID,
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'reason' => trim((string) ($params['reason'] ?? '')) ?: null,
            'destination' => trim((string) ($params['destination'] ?? '')) ?: null,
            'parent_contact' => trim((string) ($params['parent_contact'] ?? '')) ?: null,
            'expected_return' => $params['expected_return'] ?? null,
            'status' => 'pending',
            'created_by' => $userID,
        ];
        $id = $this->ci->CommonModel->data_insert('hostel_leaves', $insert);
        if (!$id) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }
        $insert['id'] = $id;
        return $this->ok('Leave request submitted successfully', $insert);
    }

    public function decideLeave(int $branchID, int $userID, int $leaveID, string $status, string $remarks = ''): array
    {
        if (!in_array($status, self::DECIDABLE_STATUSES, true)) {
            return $this->fail(REQUIRED_FIELD);
        }
        $rows = $this->ci->CommonModel->showalldata('hostel_leaves', $leaveID, $branchID);
        if (!$rows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        if ($rows[0]['status'] !== 'pending') {
            return $this->fail("Leave is already '{$rows[0]['status']}'");
        }
        $this->ci->CommonModel->data_update('hostel_leaves', [
            'status' => $status,
            'approved_by' => $userID,
            'approved_at' => date('Y-m-d H:i:s'),
            'remarks' => $remarks !== '' ? $remarks : null,
        ], ['id' => $leaveID]);
        return $this->ok('Leave ' . $status . ' successfully', ['id' => $leaveID, 'status' => $status]);
    }

    public function markReturn(int $branchID, int $leaveID, ?string $actualReturn = null): array
    {
        $rows = $this->ci->CommonModel->showalldata('hostel_leaves', $leaveID, $branchID);
        if (!$rows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        if (!in_array($rows[0]['status'], ['approved', 'overdue'], true)) {
            return $this->fail("Leave is '{$rows[0]['status']}' and cannot be marked returned");
        }
        $this->ci->CommonModel->data_update('hostel_leaves', [
            'status' => 'returned',
            'actual_return' => $actualReturn ?: date('Y-m-d H:i:s'),
        ], ['id' => $leaveID]);
        return $this->ok('Return marked successfully', ['id' => $leaveID, 'status' => 'returned']);
    }

    /**
     * Flags approved leaves past their expected_return with no
     * actual_return as 'overdue'. Intended to be called by a scheduled
     * job; also safe to call on demand.
     */
    public function flagOverdue(int $branchID): array
    {
        $overdue = $this->ci->HostelLeaveModel->findOverdue($branchID);
        foreach ($overdue as $leave) {
            $this->ci->CommonModel->data_update('hostel_leaves', ['status' => 'overdue'], ['id' => (int) $leave['id']]);
        }
        return $this->ok(count($overdue) . ' leave(s) flagged overdue', $overdue);
    }

    private function ok(string $message, $data, int $code = 200): array
    {
        return ['success' => true, 'code' => $code, 'message' => $message, 'data' => $data];
    }

    private function fail(string $message, int $code = 400): array
    {
        return ['success' => false, 'code' => $code, 'message' => $message, 'data' => []];
    }
}
