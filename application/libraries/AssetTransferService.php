<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Moves an asset between staff / department / location, logging a
 * permanent asset_transfers row and updating the asset's current
 * custody fields. Disposed assets can never be transferred.
 */
final class AssetTransferService
{
    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('CommonModel');
        $this->ci->load->model('AssetTransferModel');
        $this->ci->load->library('AssetHistoryService');
    }

    public function transfer(int $branchID, int $userID, string $userType, array $params): array
    {
        $assetID = (int) ($params['asset_id'] ?? 0);
        if ($assetID <= 0) {
            return $this->fail(REQUIRED_FIELD);
        }

        $assetRows = $this->ci->CommonModel->showalldata('assets', $assetID, $branchID);
        if (!$assetRows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $asset = $assetRows[0];

        if ($asset['status'] === 'disposed') {
            return $this->fail('Disposed assets cannot be transferred');
        }

        $toLocationID = (int) ($params['to_location_id'] ?? 0) ?: null;
        $toStaffID = (int) ($params['to_staff_id'] ?? 0) ?: null;
        $toDepartmentID = (int) ($params['to_department_id'] ?? 0) ?: null;

        if ($toLocationID === null && $toStaffID === null && $toDepartmentID === null) {
            return $this->fail('At least one destination (location, staff, or department) is required');
        }

        if ($toLocationID !== null && !$this->ci->CommonModel->showalldata('asset_locations', $toLocationID, $branchID)) {
            return $this->fail('Invalid destination location');
        }
        if ($toStaffID !== null && !$this->ci->CommonModel->showalldata('staff', $toStaffID, $branchID)) {
            return $this->fail('Invalid destination staff');
        }
        if ($toDepartmentID !== null && !$this->ci->CommonModel->showalldata('department', $toDepartmentID, $branchID)) {
            return $this->fail('Invalid destination department');
        }

        $transfer = [
            'fk_branchID' => $branchID,
            'asset_id' => $assetID,
            'from_location_id' => $asset['location_id'],
            'to_location_id' => $toLocationID,
            'from_staff_id' => $asset['current_staff_id'],
            'to_staff_id' => $toStaffID,
            'from_department_id' => $asset['department_id'],
            'to_department_id' => $toDepartmentID,
            'transfer_date' => (string) ($params['transfer_date'] ?? date('Y-m-d')),
            'reason' => trim((string) ($params['reason'] ?? '')) ?: null,
            'remarks' => trim((string) ($params['remarks'] ?? '')) ?: null,
            'transferred_by' => $userID,
        ];
        $transferID = $this->ci->AssetTransferModel->insertTransfer($transfer);

        $update = [];
        if ($toLocationID !== null) {
            $update['location_id'] = $toLocationID;
        }
        if ($toDepartmentID !== null) {
            $update['department_id'] = $toDepartmentID;
        }
        if ($toStaffID !== null) {
            $update['current_staff_id'] = $toStaffID;
        }
        $this->ci->CommonModel->data_update('assets', $update, ['id' => $assetID]);

        $this->ci->assethistoryservice->log(
            $branchID,
            $assetID,
            'transferred',
            ['location_id' => $asset['location_id'], 'staff_id' => $asset['current_staff_id'], 'department_id' => $asset['department_id']],
            ['location_id' => $toLocationID, 'staff_id' => $toStaffID, 'department_id' => $toDepartmentID],
            $userID,
            $userType,
            $transfer['reason'] ?? ''
        );

        $transfer['id'] = $transferID;
        return $this->ok('Asset transferred successfully', $transfer);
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
