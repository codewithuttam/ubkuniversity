<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Room/bed transfer: closes the student's current active allocation and
 * opens a brand new one on the target bed, inside a single db transaction.
 * The old allocation row is never deleted or mutated beyond its status -
 * it plus the hostel_transfers log row together are the full transfer
 * history. Bed/room validity for the new bed is delegated to
 * HostelAllocationService::resolveAllocatableBed()/applyAllocation() so
 * that logic exists in exactly one place.
 */
final class HostelTransferService
{
    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('CommonModel');
        $this->ci->load->model('HostelAllocationModel');
        $this->ci->load->model('HostelRoomModel');
        $this->ci->load->model('HostelTransferModel');
        $this->ci->load->library('HostelAllocationService');
    }

    public function transfer(int $branchID, int $userID, array $params): array
    {
        $newBedID = (int) ($params['new_bed_id'] ?? 0);
        $transferDate = (string) ($params['transfer_date'] ?? date('Y-m-d'));
        if ($newBedID <= 0) {
            return $this->fail(REQUIRED_FIELD);
        }

        $oldAllocation = $this->ci->hostelallocationservice->resolveActiveAllocation($branchID, $params);
        if ($oldAllocation === null) {
            return $this->fail('Student has no active hostel allocation to transfer');
        }
        if ((int) $oldAllocation['bed_id'] === $newBedID) {
            return $this->fail('Student is already allocated to this bed');
        }

        $bedResult = $this->ci->hostelallocationservice->resolveAllocatableBed($branchID, $newBedID);
        if (!$bedResult['success']) {
            return $bedResult;
        }
        $newBed = $bedResult['data'];

        $db = $this->ci->db;
        $db->trans_start();

        $reason = trim((string) ($params['reason'] ?? ''));
        $remarks = trim((string) ($params['remarks'] ?? ''));

        $this->ci->HostelAllocationModel->closeAllocation((int) $oldAllocation['id'], 'transferred', $transferDate, $remarks !== '' ? $remarks : ('Transferred: ' . $reason));
        $this->ci->CommonModel->data_update('hostel_beds', ['status' => 'available'], ['id' => (int) $oldAllocation['bed_id']]);
        $this->ci->HostelRoomModel->adjustOccupancy((int) $oldAllocation['room_id'], -1);

        $newAllocationID = $this->ci->hostelallocationservice->applyAllocation(
            $branchID,
            $userID,
            (int) $oldAllocation['student_id'],
            (int) $oldAllocation['session_id'],
            $newBed,
            $transferDate,
            $oldAllocation['expected_exit_date'] ?? null,
            $remarks !== '' ? $remarks : null,
            null
        );

        $transferInsert = [
            'fk_branchID' => $branchID,
            'student_id' => (int) $oldAllocation['student_id'],
            'session_id' => (int) $oldAllocation['session_id'],
            'old_allocation_id' => (int) $oldAllocation['id'],
            'new_allocation_id' => $newAllocationID,
            'old_hostel_id' => (int) $oldAllocation['hostel_id'],
            'old_building_id' => (int) $oldAllocation['building_id'],
            'old_floor_id' => (int) $oldAllocation['floor_id'],
            'old_room_id' => (int) $oldAllocation['room_id'],
            'old_bed_id' => (int) $oldAllocation['bed_id'],
            'new_hostel_id' => (int) $newBed['hostel_id'],
            'new_building_id' => (int) $newBed['building_id'],
            'new_floor_id' => (int) $newBed['floor_id'],
            'new_room_id' => (int) $newBed['room_id'],
            'new_bed_id' => (int) $newBed['id'],
            'transfer_date' => $transferDate,
            'reason' => $reason ?: null,
            'remarks' => $remarks ?: null,
            'transferred_by' => $userID,
        ];
        $transferID = $this->ci->HostelTransferModel->insertTransfer($transferInsert);

        $db->trans_complete();
        if ($db->trans_status() === false) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }

        $transferInsert['id'] = $transferID;
        return $this->ok('Student transferred successfully', $transferInsert);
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
