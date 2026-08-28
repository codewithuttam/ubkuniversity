<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Allocation / reallocation / return. Enforces exactly one active
 * allocation per asset and never overwrites historical rows - a
 * reallocation closes the current row and inserts a new one.
 */
final class AssetAllocationService
{
    private const VALID_TARGET_TYPES = ['staff', 'department', 'location', 'student'];

    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('CommonModel');
        $this->ci->load->model('AssetAllocationModel');
        $this->ci->load->library('AssetService');
        $this->ci->load->library('AssetHistoryService');
    }

    public function allocate(int $branchID, int $userID, string $userType, array $params): array
    {
        $assetID = (int) ($params['asset_id'] ?? 0);
        $targetType = (string) ($params['allocated_to_type'] ?? '');
        $allocatedDate = (string) ($params['allocated_date'] ?? date('Y-m-d'));

        if ($assetID <= 0 || !in_array($targetType, self::VALID_TARGET_TYPES, true)) {
            return $this->fail(REQUIRED_FIELD);
        }

        $assetRows = $this->ci->CommonModel->showalldata('assets', $assetID, $branchID);
        if (!$assetRows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $asset = $assetRows[0];

        if (!in_array($asset['status'], ['available'], true)) {
            return $this->fail("Asset is not available for allocation (current status: {$asset['status']})");
        }

        $targetIDs = $this->resolveTargetIDs($targetType, $params);
        if ($targetIDs === null) {
            return $this->fail(REQUIRED_FIELD);
        }
        $validation = $this->validateTargets($branchID, $targetType, $targetIDs);
        if (!$validation['success']) {
            return $validation;
        }

        $insert = array_merge([
            'fk_branchID' => $branchID,
            'asset_id' => $assetID,
            'allocated_to_type' => $targetType,
            'allocated_date' => $allocatedDate,
            'expected_return_date' => $params['expected_return_date'] ?? null,
            'condition_at_allocation' => $params['condition_at_allocation'] ?? $asset['condition_status'],
            'status' => 'active',
            'remarks' => trim((string) ($params['remarks'] ?? '')) ?: null,
            'allocated_by' => $userID,
        ], $targetIDs);

        $allocationID = $this->ci->AssetAllocationModel->insertAllocation($insert);

        $this->applyAssetHolder($assetID, $targetType, $targetIDs);
        $this->ci->assetservice->changeStatus($branchID, $assetID, 'allocated', $userID, $userType, 'allocated', 'Allocated: ' . $targetType);

        $insert['id'] = $allocationID;
        return $this->ok('Asset allocated successfully', $insert);
    }

    public function reallocate(int $branchID, int $userID, string $userType, array $params): array
    {
        $assetID = (int) ($params['asset_id'] ?? 0);
        $active = $assetID > 0 ? $this->ci->AssetAllocationModel->activeAllocation($branchID, $assetID) : null;
        if (!$active) {
            return $this->fail('Asset has no active allocation to reallocate');
        }

        $this->ci->AssetAllocationModel->closeAllocation(
            (int) $active['id'],
            (string) ($params['allocated_date'] ?? date('Y-m-d')),
            $params['condition_at_return'] ?? null,
            'Closed for reallocation'
        );

        $this->ci->assetservice->changeStatus($branchID, $assetID, 'available', $userID, $userType, 'returned', 'Returned for reallocation');

        return $this->allocate($branchID, $userID, $userType, $params);
    }

    public function returnAsset(int $branchID, int $userID, string $userType, array $params): array
    {
        $assetID = (int) ($params['asset_id'] ?? 0);
        if ($assetID <= 0) {
            return $this->fail(REQUIRED_FIELD);
        }

        $active = $this->ci->AssetAllocationModel->activeAllocation($branchID, $assetID);
        if (!$active) {
            return $this->fail('Asset has no active allocation');
        }

        $returnDate = (string) ($params['return_date'] ?? date('Y-m-d'));
        $condition = $params['condition_at_return'] ?? null;
        $remarks = trim((string) ($params['remarks'] ?? 'Returned successfully'));

        $this->ci->AssetAllocationModel->closeAllocation((int) $active['id'], $returnDate, $condition, $remarks);

        $update = ['current_staff_id' => null, 'current_student_id' => null];
        if ($condition !== null) {
            $update['condition_status'] = $condition;
        }
        $this->ci->CommonModel->data_update('assets', $update, ['id' => $assetID]);

        $this->ci->assetservice->changeStatus($branchID, $assetID, 'available', $userID, $userType, 'returned', $remarks);

        return $this->ok('Asset returned successfully', ['asset_id' => $assetID, 'return_date' => $returnDate]);
    }

    private function resolveTargetIDs(string $targetType, array $params): ?array
    {
        $ids = ['staff_id' => null, 'department_id' => null, 'location_id' => null, 'student_id' => null];
        switch ($targetType) {
            case 'staff':
                $ids['staff_id'] = (int) ($params['staff_id'] ?? 0) ?: null;
                return $ids['staff_id'] ? $ids : null;
            case 'department':
                $ids['department_id'] = (int) ($params['department_id'] ?? 0) ?: null;
                return $ids['department_id'] ? $ids : null;
            case 'location':
                $ids['location_id'] = (int) ($params['location_id'] ?? 0) ?: null;
                return $ids['location_id'] ? $ids : null;
            case 'student':
                $ids['student_id'] = (int) ($params['student_id'] ?? 0) ?: null;
                return $ids['student_id'] ? $ids : null;
            default:
                return null;
        }
    }

    private function validateTargets(int $branchID, string $targetType, array $targetIDs): array
    {
        if ($targetType === 'student') {
            if (!$this->ci->AssetAllocationModel->studentBelongsToBranch($branchID, (int) $targetIDs['student_id'])) {
                return $this->fail('Invalid student for this branch');
            }
            return $this->ok('valid', []);
        }

        $map = [
            'staff' => ['staff', $targetIDs['staff_id']],
            'department' => ['department', $targetIDs['department_id']],
            'location' => ['asset_locations', $targetIDs['location_id']],
        ];
        [$table, $id] = $map[$targetType];
        if (!$this->ci->CommonModel->showalldata($table, (int) $id, $branchID)) {
            return $this->fail('Invalid ' . $targetType . ' for this branch');
        }
        return $this->ok('valid', []);
    }

    private function applyAssetHolder(int $assetID, string $targetType, array $targetIDs): void
    {
        $update = [];
        if ($targetType === 'staff') {
            $update['current_staff_id'] = $targetIDs['staff_id'];
        } elseif ($targetType === 'student') {
            $update['current_student_id'] = $targetIDs['student_id'];
        } elseif ($targetType === 'department') {
            $update['department_id'] = $targetIDs['department_id'];
        } elseif ($targetType === 'location') {
            $update['location_id'] = $targetIDs['location_id'];
        }
        if (!empty($update)) {
            $this->ci->CommonModel->data_update('assets', $update, ['id' => $assetID]);
        }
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
