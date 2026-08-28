<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Hostel exit: closes the active allocation, frees the bed, decrements
 * room occupancy, and records an immutable exit event. This is what stops
 * future recurring hostel/mess fees (Phase 3's fee generator only bills
 * allocations with status='active') and is what makes the student
 * eligible for final settlement (also Phase 3).
 */
final class HostelExitService
{
    private const EXIT_TYPES = ['permanent_exit', 'temporary_exit', 'transfer', 'academic_year_completed', 'disciplinary_exit', 'other'];

    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('CommonModel');
        $this->ci->load->model('HostelAllocationModel');
        $this->ci->load->model('HostelRoomModel');
        $this->ci->load->model('HostelExitModel');
        $this->ci->load->library('HostelAllocationService');
    }

    public function exitStudent(int $branchID, int $userID, array $params): array
    {
        $exitDate = (string) ($params['exit_date'] ?? date('Y-m-d'));
        $exitType = (string) ($params['exit_type'] ?? 'permanent_exit');
        if (!in_array($exitType, self::EXIT_TYPES, true)) {
            return $this->fail(REQUIRED_FIELD);
        }

        $allocation = $this->ci->hostelallocationservice->resolveActiveAllocation($branchID, $params);
        if ($allocation === null) {
            return $this->fail('Student has no active hostel allocation to exit');
        }
        if (strtotime($exitDate) < strtotime((string) $allocation['allocation_date'])) {
            return $this->fail('Exit date cannot be before the allocation date');
        }

        $db = $this->ci->db;
        $db->trans_start();

        $remarks = trim((string) ($params['remarks'] ?? ''));
        $this->ci->HostelAllocationModel->closeAllocation((int) $allocation['id'], 'vacated', $exitDate, $remarks);
        $this->ci->CommonModel->data_update('hostel_beds', ['status' => 'available'], ['id' => (int) $allocation['bed_id']]);
        $this->ci->HostelRoomModel->adjustOccupancy((int) $allocation['room_id'], -1);

        $exitInsert = [
            'fk_branchID' => $branchID,
            'student_id' => (int) $allocation['student_id'],
            'session_id' => (int) $allocation['session_id'],
            'allocation_id' => (int) $allocation['id'],
            'exit_date' => $exitDate,
            'exit_type' => $exitType,
            'exit_reason' => trim((string) ($params['exit_reason'] ?? '')) ?: null,
            'remarks' => $remarks ?: null,
            'approved_by' => $userID,
            'approval_date' => date('Y-m-d H:i:s'),
            'created_by' => $userID,
        ];
        $exitID = $this->ci->HostelExitModel->insertExit($exitInsert);

        $db->trans_complete();
        if ($db->trans_status() === false) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }

        $exitInsert['id'] = $exitID;
        $exitInsert['allocation'] = $allocation;
        return $this->ok('Student exited from hostel successfully', $exitInsert);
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
