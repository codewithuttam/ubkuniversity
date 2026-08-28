<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Maintenance request -> record lifecycle. Starting maintenance
 * moves the asset to under_maintenance; completing it reverts the
 * asset to its natural prior state (allocated if it still has an
 * active allocation, otherwise available) and posts the cost to
 * accounting.
 */
final class AssetMaintenanceService
{
    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('CommonModel');
        $this->ci->load->model('AssetMaintenanceModel');
        $this->ci->load->model('AssetAllocationModel');
        $this->ci->load->library('AssetService');
        $this->ci->load->library('AssetAccountingService');
    }

    public function create(int $branchID, int $userID, string $userType, array $params): array
    {
        $assetID = (int) ($params['asset_id'] ?? 0);
        $title = trim((string) ($params['title'] ?? ''));
        $startDate = (string) ($params['start_date'] ?? '');
        if ($assetID <= 0 || $title === '' || $startDate === '') {
            return $this->fail(REQUIRED_FIELD);
        }

        $assetRows = $this->ci->CommonModel->showalldata('assets', $assetID, $branchID);
        if (!$assetRows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $asset = $assetRows[0];

        if ($asset['status'] === 'disposed') {
            return $this->fail('Disposed assets cannot go under maintenance');
        }

        $vendorID = (int) ($params['vendor_id'] ?? 0) ?: null;
        if ($vendorID !== null && !$this->ci->CommonModel->showalldata('vendor', $vendorID, $branchID)) {
            return $this->fail('Invalid vendor');
        }

        $status = in_array($params['status'] ?? 'pending', ['pending', 'in_progress'], true) ? $params['status'] : 'pending';

        $insert = [
            'fk_branchID' => $branchID,
            'asset_id' => $assetID,
            'vendor_id' => $vendorID,
            'title' => $title,
            'description' => trim((string) ($params['description'] ?? '')) ?: null,
            'start_date' => $startDate,
            'end_date' => null,
            'next_maintenance_date' => $params['next_maintenance_date'] ?? null,
            'cost' => (float) ($params['cost'] ?? 0),
            'invoice_number' => trim((string) ($params['invoice_number'] ?? '')) ?: null,
            'status' => $status,
            'created_by' => $userID,
        ];
        $id = $this->ci->AssetMaintenanceModel->insert($insert);

        if ($status === 'in_progress' && $asset['status'] !== 'under_maintenance') {
            $this->ci->assetservice->changeStatus($branchID, $assetID, 'under_maintenance', $userID, $userType, 'maintenance_started', $title);
        }

        $insert['id'] = $id;
        return $this->ok('Maintenance record created successfully', $insert);
    }

    public function complete(int $branchID, int $userID, string $userType, int $maintenanceID, array $params): array
    {
        $rows = $this->ci->CommonModel->showalldata('asset_maintenance', $maintenanceID, $branchID);
        if (!$rows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $record = $rows[0];
        if ($record['status'] === 'completed') {
            return $this->fail('Maintenance record is already completed');
        }

        $cost = array_key_exists('cost', $params) ? (float) $params['cost'] : (float) $record['cost'];
        $endDate = (string) ($params['end_date'] ?? date('Y-m-d'));

        $this->ci->AssetMaintenanceModel->update($maintenanceID, [
            'status' => 'completed',
            'end_date' => $endDate,
            'cost' => $cost,
            'next_maintenance_date' => $params['next_maintenance_date'] ?? $record['next_maintenance_date'],
            'invoice_number' => $params['invoice_number'] ?? $record['invoice_number'],
        ]);

        $assetID = (int) $record['asset_id'];
        $nextStatus = $this->ci->AssetAllocationModel->activeAllocation($branchID, $assetID) ? 'allocated' : 'available';
        $currentStatus = $this->ci->CommonModel->showalldata('assets', $assetID, $branchID)[0]['status'] ?? null;
        if ($currentStatus === 'under_maintenance') {
            $this->ci->assetservice->changeStatus($branchID, $assetID, $nextStatus, $userID, $userType, 'maintenance_completed', 'Maintenance completed');
        }

        $voucherID = null;
        if ($cost > 0) {
            $isVehicle = $this->ci->AssetMaintenanceModel->isVehicleCategory($branchID, $assetID);
            $voucherID = $this->ci->assetaccountingservice->createAssetMaintenanceVoucher(
                $branchID,
                $userID,
                $endDate,
                $cost,
                $isVehicle,
                $params['payment_mode'] ?? null,
                $maintenanceID
            );
            if ($voucherID) {
                $this->ci->AssetMaintenanceModel->update($maintenanceID, ['voucher_id' => $voucherID]);
            }
        }

        return $this->ok('Maintenance completed successfully', ['id' => $maintenanceID, 'status' => 'completed', 'voucher_id' => $voucherID]);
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
