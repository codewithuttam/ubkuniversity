<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Room inspection, typically run at exit. Its damage_amount is
 * informational context for the administrator deciding a security
 * deposit deduction - HostelSecurityDepositService::deduct() still
 * requires its own explicit amount and mandatory remark; this service
 * does not create deductions itself.
 */
final class HostelInspectionService
{
    private const CHECK_STATUSES = ['ok', 'issue'];

    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('CommonModel');
    }

    public function createInspection(int $branchID, int $userID, array $params): array
    {
        $allocationID = (int) ($params['allocation_id'] ?? 0);
        $roomID = (int) ($params['room_id'] ?? 0);
        $inspectionDate = trim((string) ($params['inspection_date'] ?? date('Y-m-d')));

        if ($allocationID <= 0 || $roomID <= 0) {
            return $this->fail(REQUIRED_FIELD);
        }
        if (!$this->ci->CommonModel->showalldata('hostel_allocations', $allocationID, $branchID)) {
            return $this->fail('Invalid allocation');
        }

        $checks = ['inventory_check_status', 'furniture_check_status', 'electrical_check_status', 'cleaning_check_status', 'damage_check_status'];
        $insert = [
            'fk_branchID' => $branchID,
            'allocation_id' => $allocationID,
            'room_id' => $roomID,
            'exit_id' => (int) ($params['exit_id'] ?? 0) ?: null,
            'inspection_date' => $inspectionDate,
            'damage_amount' => (float) ($params['damage_amount'] ?? 0),
            'status' => 'completed',
            'remarks' => trim((string) ($params['remarks'] ?? '')) ?: null,
            'inspector_id' => $userID,
        ];
        foreach ($checks as $check) {
            $value = $params[$check] ?? null;
            if ($value !== null && !in_array($value, self::CHECK_STATUSES, true)) {
                return $this->fail(REQUIRED_FIELD);
            }
            $insert[$check] = $value;
        }

        $id = $this->ci->CommonModel->data_insert('hostel_room_inspections', $insert);
        if (!$id) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }
        $insert['id'] = $id;
        return $this->ok('Room inspection recorded successfully', $insert);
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
