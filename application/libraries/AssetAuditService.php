<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Physical asset audit sessions. Each recorded item can flip the
 * asset's live status (found -> available, missing -> missing,
 * damaged -> damaged) through AssetService's transition guard, so
 * an audit can never silently corrupt the asset lifecycle.
 */
final class AssetAuditService
{
    private const STATUS_TO_ASSET_STATUS = [
        'missing' => 'missing',
        'damaged' => 'damaged',
    ];

    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('CommonModel');
        $this->ci->load->model('AssetAuditModel');
        $this->ci->load->library('AssetService');
        $this->ci->load->library('AssetHistoryService');
    }

    public function startAudit(int $branchID, int $userID, array $params): array
    {
        $auditName = trim((string) ($params['audit_name'] ?? ''));
        $auditDate = (string) ($params['audit_date'] ?? date('Y-m-d'));
        if ($auditName === '') {
            return $this->fail(REQUIRED_FIELD);
        }

        $insert = [
            'fk_branchID' => $branchID,
            'audit_name' => $auditName,
            'audit_date' => $auditDate,
            'location_id' => (int) ($params['location_id'] ?? 0) ?: null,
            'department_id' => (int) ($params['department_id'] ?? 0) ?: null,
            'status' => 'in_progress',
            'remarks' => trim((string) ($params['remarks'] ?? '')) ?: null,
            'created_by' => $userID,
        ];
        $id = $this->ci->AssetAuditModel->insertAudit($insert);
        $insert['id'] = $id;
        return $this->ok('Audit started successfully', $insert);
    }

    public function recordItem(int $branchID, int $userID, string $userType, array $params): array
    {
        $auditID = (int) ($params['audit_id'] ?? 0);
        $assetID = (int) ($params['asset_id'] ?? 0);
        $auditStatus = (string) ($params['audit_status'] ?? '');
        $validStatuses = ['found', 'missing', 'damaged', 'transferred', 'disposed'];

        if ($auditID <= 0 || $assetID <= 0 || !in_array($auditStatus, $validStatuses, true)) {
            return $this->fail(REQUIRED_FIELD);
        }
        if (!$this->ci->CommonModel->showalldata('asset_audits', $auditID, $branchID)) {
            return $this->fail('Invalid audit session');
        }
        $assetRows = $this->ci->CommonModel->showalldata('assets', $assetID, $branchID);
        if (!$assetRows) {
            return $this->fail('Invalid asset');
        }

        $item = [
            'fk_branchID' => $branchID,
            'audit_id' => $auditID,
            'asset_id' => $assetID,
            'expected_location_id' => (int) ($params['expected_location_id'] ?? 0) ?: null,
            'actual_location_id' => (int) ($params['actual_location_id'] ?? 0) ?: null,
            'audit_status' => $auditStatus,
            'condition_status' => $params['condition_status'] ?? null,
            'remarks' => trim((string) ($params['remarks'] ?? '')) ?: null,
        ];
        $this->ci->AssetAuditModel->upsertItem($item);

        $currentAssetStatus = $assetRows[0]['status'];
        if ($auditStatus === 'found' && in_array($currentAssetStatus, ['missing', 'damaged'], true)) {
            $this->ci->assetservice->changeStatus($branchID, $assetID, 'available', $userID, $userType, 'audited', 'Found during audit #' . $auditID);
        } elseif (isset(self::STATUS_TO_ASSET_STATUS[$auditStatus]) && $this->ci->assetservice->canTransition($currentAssetStatus, self::STATUS_TO_ASSET_STATUS[$auditStatus])) {
            $this->ci->assetservice->changeStatus($branchID, $assetID, self::STATUS_TO_ASSET_STATUS[$auditStatus], $userID, $userType, 'audited', 'Marked ' . $auditStatus . ' during audit #' . $auditID);
        } else {
            $this->ci->assethistoryservice->log($branchID, $assetID, 'audited', ['status' => $currentAssetStatus], ['audit_status' => $auditStatus], $userID, $userType, 'Audit #' . $auditID);
        }

        return $this->ok('Audit item recorded successfully', $item);
    }

    public function completeAudit(int $branchID, int $auditID, ?int $verifiedBy = null): array
    {
        if (!$this->ci->CommonModel->showalldata('asset_audits', $auditID, $branchID)) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $this->ci->AssetAuditModel->updateAudit($auditID, ['status' => 'completed', 'verified_by' => $verifiedBy]);
        return $this->ok('Audit completed successfully', ['id' => $auditID, 'status' => 'completed']);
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
