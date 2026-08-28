<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Writes the asset-specific lifecycle log (asset_history) and
 * mirrors the entry into the ERP-wide activity_logs trail via the
 * existing ActivityLog library, exactly like every other module.
 */
final class AssetHistoryService
{
    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('AssetHistoryModel');
    }

    public function log(
        int $branchID,
        int $assetID,
        string $action,
        array $oldValue,
        array $newValue,
        int $userID,
        string $userType,
        string $remarks = ''
    ): void {
        $this->ci->AssetHistoryModel->record($branchID, $assetID, $action, $oldValue, $newValue, $userID, $remarks);

        $this->ci->activitylog->save([
            'user_id' => $userID,
            'user_type' => $userType,
            'module' => 'Asset',
            'action_type' => $this->mapActionType($action),
            'record_id' => $assetID,
            'old_data' => $oldValue,
            'new_data' => $newValue,
            'remarks' => $remarks !== '' ? $remarks : ucfirst(str_replace('_', ' ', $action)),
        ]);
    }

    private function mapActionType(string $action): string
    {
        if ($action === 'created' || $action === 'purchased' || $action === 'registered') {
            return 'CREATE';
        }
        if ($action === 'disposed') {
            return 'DELETE';
        }
        return 'UPDATE';
    }
}
