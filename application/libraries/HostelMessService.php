<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Optional mess enrollment for a hostel stay. Independent of the hostel
 * allocation itself (a student can be Hostel=YES, Mess=NO), and never
 * auto-enrolled - an explicit enrollStudent() call is required. Mess fee
 * billing reuses HostelFeeService (fee_type.category = 'mess'), not a
 * second billing mechanism.
 */
final class HostelMessService
{
    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('CommonModel');
        $this->ci->load->model('HostelMessModel');
    }

    public function enrollStudent(int $branchID, int $userID, array $params): array
    {
        $allocationID = (int) ($params['allocation_id'] ?? 0);
        $messID = (int) ($params['mess_id'] ?? 0);
        $planID = (int) ($params['plan_id'] ?? 0);
        $startDate = trim((string) ($params['start_date'] ?? ''));

        if ($allocationID <= 0 || $messID <= 0 || $planID <= 0 || $startDate === '') {
            return $this->fail(REQUIRED_FIELD);
        }
        $allocationRows = $this->ci->CommonModel->showalldata('hostel_allocations', $allocationID, $branchID);
        if (!$allocationRows || $allocationRows[0]['status'] !== 'active') {
            return $this->fail('Allocation is not active');
        }
        if (!$this->ci->CommonModel->showalldata('hostel_mess', $messID, $branchID)) {
            return $this->fail('Invalid mess');
        }
        if (!$this->ci->CommonModel->showalldata('hostel_mess_plans', $planID, $branchID)) {
            return $this->fail('Invalid mess plan');
        }
        if ($this->ci->HostelMessModel->activeEnrollmentForAllocation($branchID, $allocationID) !== null) {
            return $this->fail('Student already has an active mess enrollment for this stay');
        }

        $allocation = $allocationRows[0];
        $insert = [
            'fk_branchID' => $branchID,
            'student_id' => (int) $allocation['student_id'],
            'session_id' => (int) $allocation['session_id'],
            'allocation_id' => $allocationID,
            'mess_id' => $messID,
            'plan_id' => $planID,
            'start_date' => $startDate,
            'status' => 'active',
            'created_by' => $userID,
        ];
        $id = $this->ci->CommonModel->data_insert('hostel_mess_enrollments', $insert);
        if (!$id) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }
        $insert['id'] = $id;
        return $this->ok('Mess enrollment added successfully', $insert);
    }

    public function cancelEnrollment(int $branchID, int $enrollmentID, string $endDate, string $remarks = ''): array
    {
        $rows = $this->ci->CommonModel->showalldata('hostel_mess_enrollments', $enrollmentID, $branchID);
        if (!$rows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        if ($rows[0]['status'] !== 'active') {
            return $this->fail("Enrollment is already '{$rows[0]['status']}'");
        }
        $this->ci->CommonModel->data_update('hostel_mess_enrollments', [
            'status' => 'cancelled',
            'end_date' => $endDate,
            'remarks' => $remarks !== '' ? $remarks : null,
        ], ['id' => $enrollmentID]);
        return $this->ok('Mess enrollment cancelled successfully', ['id' => $enrollmentID, 'status' => 'cancelled']);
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
