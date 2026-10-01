<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Hostel bed allocation. Enforces: at most one active allocation per
 * student per session, at most one active allocation per bed, and that
 * the target hostel/building/room/bed are all active/available. Every
 * allocation - including a rejoin after a prior exit - inserts a brand
 * new row; nothing here is ever overwritten, so hostel_allocations is
 * itself the full stay history.
 *
 * resolveAllocatableBed() and applyAllocation() are also called by
 * HostelTransferService so the "is this bed allocatable" check and the
 * "write the allocation + occupy the bed" write path exist in exactly
 * one place.
 */
final class HostelAllocationService
{
    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('CommonModel');
        $this->ci->load->model('HostelAllocationModel');
        $this->ci->load->model('HostelRoomModel');
        $this->ci->load->library('HostelApplicationService');
    }

    /**
     * Allocates a bed to a student for a session. Covers both a fresh
     * allocation and a rejoin (the prior stay simply has status='vacated'
     * or 'cancelled', so the "no active allocation" check passes).
     */
    public function allocate(int $branchID, int $userID, array $params): array
    {
        $studentID = (int) ($params['student_id'] ?? 0);
        $sessionID = (int) ($params['session_id'] ?? 0);
        $bedID = (int) ($params['bed_id'] ?? 0);

        if ($studentID <= 0 || $sessionID <= 0 || $bedID <= 0) {
            return $this->fail(REQUIRED_FIELD);
        }
        if (!$this->ci->HostelAllocationModel->studentBelongsToBranch($branchID, $studentID)) {
            return $this->fail('Invalid student for this branch');
        }

        $bedResult = $this->resolveAllocatableBed($branchID, $bedID);
        if (!$bedResult['success']) {
            return $bedResult;
        }
        $bed = $bedResult['data'];

        if ($this->ci->HostelAllocationModel->activeAllocationForStudentSession($branchID, $studentID, $sessionID)) {
            return $this->fail('Student already has an active hostel allocation for this session');
        }

        $applicationID = (int) ($params['application_id'] ?? 0) ?: null;
        if ($applicationID !== null) {
            $appRows = $this->ci->CommonModel->showalldata('hostel_applications', $applicationID, $branchID);
            if (!$appRows || (int) $appRows[0]['student_id'] !== $studentID || (int) $appRows[0]['session_id'] !== $sessionID) {
                return $this->fail('Invalid application for this student/session');
            }
            if ($appRows[0]['status'] !== 'approved') {
                return $this->fail("Application must be 'approved' before allocation (current status: {$appRows[0]['status']})");
            }
        }

        /** @var CI_DB_driver $db */
        $db = $this->ci->db;
        $db->trans_start();

        $allocationID = $this->applyAllocation(
            $branchID,
            $userID,
            $studentID,
            $sessionID,
            $bed,
            (string) ($params['allocation_date'] ?? date('Y-m-d')),
            $params['expected_exit_date'] ?? null,
            trim((string) ($params['remarks'] ?? '')) ?: null,
            $applicationID
        );

        $db->trans_complete();
        if ($db->trans_status() === false) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }

        $created = $this->ci->CommonModel->showalldata('hostel_allocations', $allocationID, $branchID);
        return $this->ok('Bed allocated successfully', $created ? $created[0] : ['id' => $allocationID]);
    }

    /**
     * Validates that a bed can be allocated right now: exists in this
     * branch, is 'available', and its room/building/hostel are all
     * active. Does not check per-student/per-session uniqueness - callers
     * decide whether that check applies (a transfer intentionally skips
     * it for the student being moved).
     */
    public function resolveAllocatableBed(int $branchID, int $bedID): array
    {
        $bedRows = $this->ci->CommonModel->showalldata('hostel_beds', $bedID, $branchID);
        if (!$bedRows) {
            return $this->fail('Invalid bed');
        }
        $bed = $bedRows[0];
        if ($bed['status'] !== 'available') {
            return $this->fail("Bed is not available (current status: {$bed['status']})");
        }
        if ($this->ci->HostelAllocationModel->activeAllocationForBed($branchID, $bedID)) {
            return $this->fail('Bed is already allocated to another student');
        }

        $roomRows = $this->ci->CommonModel->showalldata('hostel_rooms', (int) $bed['room_id'], $branchID);
        if (!$roomRows || $roomRows[0]['status'] !== 'active') {
            return $this->fail('Room is not active');
        }
        $hostelRows = $this->ci->CommonModel->showalldata('hostels', (int) $bed['hostel_id'], $branchID);
        if (!$hostelRows || $hostelRows[0]['status'] !== 'active') {
            return $this->fail('Hostel is not active');
        }
        $buildingRows = $this->ci->CommonModel->showalldata('hostel_buildings', (int) $bed['building_id'], $branchID);
        if (!$buildingRows || $buildingRows[0]['status'] !== 'active') {
            return $this->fail('Building is not active');
        }

        return $this->ok('Bed is allocatable', $bed);
    }

    /**
     * Writes the allocation row and occupies the bed. Assumes $bed has
     * already passed resolveAllocatableBed() and the caller is managing
     * the enclosing db transaction.
     */
    public function applyAllocation(
        int $branchID,
        int $userID,
        int $studentID,
        int $sessionID,
        array $bed,
        string $allocationDate,
        ?string $expectedExitDate,
        ?string $remarks,
        ?int $applicationID
    ): int {
        $insert = [
            'fk_branchID' => $branchID,
            'student_id' => $studentID,
            'session_id' => $sessionID,
            'application_id' => $applicationID,
            'hostel_id' => (int) $bed['hostel_id'],
            'building_id' => (int) $bed['building_id'],
            'floor_id' => (int) $bed['floor_id'],
            'room_id' => (int) $bed['room_id'],
            'bed_id' => (int) $bed['id'],
            'allocation_date' => $allocationDate,
            'expected_exit_date' => $expectedExitDate,
            'status' => 'active',
            'remarks' => $remarks,
            'allocated_by' => $userID,
        ];
        $allocationID = $this->ci->HostelAllocationModel->insertAllocation($insert);

        $this->ci->CommonModel->data_update('hostel_beds', ['status' => 'occupied'], ['id' => (int) $bed['id']]);
        $this->ci->HostelRoomModel->adjustOccupancy((int) $bed['room_id'], 1);
        if ($applicationID !== null) {
            $this->ci->hostelapplicationservice->markAllocated($applicationID);
        }

        return $allocationID;
    }

    /**
     * Resolves the allocation a transfer/exit request is acting on: either
     * an explicit allocation_id (must still be active), or the student's
     * current active allocation for the given session. Shared by
     * HostelTransferService and HostelExitService.
     */
    public function resolveActiveAllocation(int $branchID, array $params): ?array
    {
        $allocationID = (int) ($params['allocation_id'] ?? 0);
        if ($allocationID > 0) {
            $rows = $this->ci->CommonModel->showalldata('hostel_allocations', $allocationID, $branchID);
            return ($rows && $rows[0]['status'] === 'active') ? $rows[0] : null;
        }

        $studentID = (int) ($params['student_id'] ?? 0);
        $sessionID = (int) ($params['session_id'] ?? 0);
        if ($studentID <= 0 || $sessionID <= 0) {
            return null;
        }
        return $this->ci->HostelAllocationModel->activeAllocationForStudentSession($branchID, $studentID, $sessionID);
    }

    public function ok(string $message, $data, int $code = 200): array
    {
        return ['success' => true, 'code' => $code, 'message' => $message, 'data' => $data];
    }

    public function fail(string $message, int $code = 400): array
    {
        return ['success' => false, 'code' => $code, 'message' => $message, 'data' => []];
    }
}
