<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Hostel Application intake and approval workflow. A student applies for
 * hostel accommodation for a specific academic session; once approved the
 * application is consumed by HostelAllocationService::allocate() (which
 * flips it to 'allocated'). Allocation can also happen without a prior
 * application (e.g. a walk-in admin allocation), so application_id on
 * hostel_allocations is nullable.
 */
final class HostelApplicationService
{
    private const ROOM_TYPES = ['single', 'double', 'triple', 'four_bed', 'dormitory'];
    private const DECIDABLE_STATUSES = ['approved', 'rejected'];

    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('CommonModel');
        $this->ci->load->model('HostelApplicationModel');
    }

    public function createApplication(int $branchID, int $userID, array $params): array
    {
        $studentID = (int) ($params['student_id'] ?? 0);
        $sessionID = (int) ($params['session_id'] ?? 0);
        $requiredFrom = trim((string) ($params['required_from'] ?? ''));

        if ($studentID <= 0 || $sessionID <= 0 || $requiredFrom === '') {
            return $this->fail(REQUIRED_FIELD);
        }
        if (!$this->ci->HostelApplicationModel->studentBelongsToBranch($branchID, $studentID)) {
            return $this->fail('Invalid student for this branch');
        }

        $roomType = $params['preferred_room_type'] ?? null;
        if ($roomType !== null && !in_array($roomType, self::ROOM_TYPES, true)) {
            return $this->fail(REQUIRED_FIELD);
        }

        $preferredHostelID = (int) ($params['preferred_hostel_id'] ?? 0) ?: null;
        if ($preferredHostelID !== null && !$this->ci->CommonModel->showalldata('hostels', $preferredHostelID, $branchID)) {
            return $this->fail('Invalid hostel');
        }

        if ($this->ci->HostelApplicationModel->hasPendingApplication($branchID, $studentID, $sessionID)) {
            return $this->fail('A pending hostel application already exists for this student and session');
        }

        $insert = [
            'fk_branchID' => $branchID,
            'student_id' => $studentID,
            'session_id' => $sessionID,
            'preferred_hostel_id' => $preferredHostelID,
            'preferred_room_type' => $roomType,
            'application_date' => (string) ($params['application_date'] ?? date('Y-m-d')),
            'required_from' => $requiredFrom,
            'expected_duration' => trim((string) ($params['expected_duration'] ?? '')) ?: null,
            'remarks' => trim((string) ($params['remarks'] ?? '')) ?: null,
            'status' => 'pending',
            'created_by' => $userID,
        ];

        $id = $this->ci->CommonModel->data_insert('hostel_applications', $insert);
        if (!$id) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }
        $insert['id'] = $id;
        return $this->ok('Hostel application submitted successfully', $insert);
    }

    public function decideApplication(int $branchID, int $userID, int $applicationID, string $status, string $remarks = ''): array
    {
        if (!in_array($status, self::DECIDABLE_STATUSES, true)) {
            return $this->fail(REQUIRED_FIELD);
        }
        $rows = $this->ci->CommonModel->showalldata('hostel_applications', $applicationID, $branchID);
        if (!$rows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        if ($rows[0]['status'] !== 'pending') {
            return $this->fail("Application is already '{$rows[0]['status']}' and cannot be decided again");
        }

        $update = [
            'status' => $status,
            'decided_by' => $userID,
            'decided_at' => date('Y-m-d H:i:s'),
        ];
        if ($remarks !== '') {
            $update['remarks'] = $remarks;
        }
        $this->ci->CommonModel->data_update('hostel_applications', $update, ['id' => $applicationID]);
        $update['id'] = $applicationID;
        return $this->ok('Application ' . $status . ' successfully', $update);
    }

    public function cancelApplication(int $branchID, int $applicationID): array
    {
        $rows = $this->ci->CommonModel->showalldata('hostel_applications', $applicationID, $branchID);
        if (!$rows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        if (!in_array($rows[0]['status'], ['pending', 'approved'], true)) {
            return $this->fail("Application is '{$rows[0]['status']}' and cannot be cancelled");
        }
        $this->ci->CommonModel->data_update('hostel_applications', ['status' => 'cancelled'], ['id' => $applicationID]);
        return $this->ok('Application cancelled successfully', ['id' => $applicationID, 'status' => 'cancelled']);
    }

    /**
     * Marks an approved application as consumed once HostelAllocationService
     * has created the allocation. Not exposed as an endpoint - called
     * internally by HostelAllocationService::allocate().
     */
    public function markAllocated(int $applicationID): void
    {
        $this->ci->CommonModel->data_update('hostel_applications', ['status' => 'allocated'], ['id' => $applicationID]);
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
