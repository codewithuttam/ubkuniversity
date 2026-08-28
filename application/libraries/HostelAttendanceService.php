<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Daily hostel attendance, one row per allocation per date (enforced by
 * the unique key on hostel_attendance). Marking the same allocation/date
 * twice updates the existing row rather than creating a duplicate.
 */
final class HostelAttendanceService
{
    private const STATUSES = ['present', 'absent', 'leave', 'outing', 'late_return'];

    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('CommonModel');
        $this->ci->load->model('HostelAttendanceModel');
    }

    public function markAttendance(int $branchID, int $userID, array $params): array
    {
        $allocationID = (int) ($params['allocation_id'] ?? 0);
        $status = (string) ($params['status'] ?? '');
        $date = trim((string) ($params['attendance_date'] ?? date('Y-m-d')));

        if ($allocationID <= 0 || !in_array($status, self::STATUSES, true)) {
            return $this->fail(REQUIRED_FIELD);
        }
        $allocationRows = $this->ci->CommonModel->showalldata('hostel_allocations', $allocationID, $branchID);
        if (!$allocationRows || $allocationRows[0]['status'] !== 'active') {
            return $this->fail('Allocation is not active');
        }
        $allocation = $allocationRows[0];
        $remarks = trim((string) ($params['remarks'] ?? '')) ?: null;

        $existing = $this->ci->HostelAttendanceModel->findForAllocationDate($branchID, $allocationID, $date);
        if ($existing !== null) {
            $this->ci->HostelAttendanceModel->updateAttendance((int) $existing['id'], $status, $remarks, $userID);
            return $this->ok('Attendance updated successfully', ['id' => $existing['id'], 'status' => $status]);
        }

        $insert = [
            'fk_branchID' => $branchID,
            'allocation_id' => $allocationID,
            'student_id' => (int) $allocation['student_id'],
            'room_id' => (int) $allocation['room_id'],
            'bed_id' => (int) $allocation['bed_id'],
            'attendance_date' => $date,
            'status' => $status,
            'remarks' => $remarks,
            'marked_by' => $userID,
        ];
        $id = $this->ci->HostelAttendanceModel->insertAttendance($insert);
        $insert['id'] = $id;
        return $this->ok('Attendance marked successfully', $insert);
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
