<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Assigns an EXISTING staff record (staff.id) to a hostel/building role
 * (warden, caretaker, etc.). No duplicate employee records are created.
 */
final class HostelStaffService
{
    private const ROLES = ['warden', 'assistant_warden', 'supervisor', 'caretaker', 'security', 'mess_manager', 'other'];

    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('CommonModel');
        $this->ci->load->model('HostelStaffModel');
    }

    public function assignStaff(int $branchID, int $userID, array $params): array
    {
        $staffID = (int) ($params['staff_id'] ?? 0);
        $hostelID = (int) ($params['hostel_id'] ?? 0);
        $role = (string) ($params['role'] ?? '');
        $assignedFrom = trim((string) ($params['assigned_from'] ?? date('Y-m-d')));

        if ($staffID <= 0 || $hostelID <= 0 || !in_array($role, self::ROLES, true)) {
            return $this->fail(REQUIRED_FIELD);
        }
        if (!$this->ci->HostelStaffModel->staffBelongsToBranch($branchID, $staffID)) {
            return $this->fail('Invalid staff for this branch');
        }
        if (!$this->ci->CommonModel->showalldata('hostels', $hostelID, $branchID)) {
            return $this->fail('Invalid hostel');
        }
        $buildingID = (int) ($params['building_id'] ?? 0) ?: null;
        if ($buildingID !== null && !$this->ci->CommonModel->showalldata('hostel_buildings', $buildingID, $branchID)) {
            return $this->fail('Invalid building');
        }

        $insert = [
            'fk_branchID' => $branchID,
            'staff_id' => $staffID,
            'hostel_id' => $hostelID,
            'building_id' => $buildingID,
            'role' => $role,
            'status' => 'active',
            'assigned_from' => $assignedFrom,
            'created_by' => $userID,
        ];
        $id = $this->ci->CommonModel->data_insert('hostel_staff_assignments', $insert);
        if (!$id) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }
        $insert['id'] = $id;
        return $this->ok('Staff assigned successfully', $insert);
    }

    public function endAssignment(int $branchID, int $assignmentID, string $assignedTo): array
    {
        $rows = $this->ci->CommonModel->showalldata('hostel_staff_assignments', $assignmentID, $branchID);
        if (!$rows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $this->ci->CommonModel->data_update('hostel_staff_assignments', [
            'status' => 'inactive',
            'assigned_to' => $assignedTo,
        ], ['id' => $assignmentID]);
        return $this->ok('Assignment ended successfully', ['id' => $assignmentID, 'status' => 'inactive']);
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
