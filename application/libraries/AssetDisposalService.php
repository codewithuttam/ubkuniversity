<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Asset disposal - terminal lifecycle step. An asset can only be
 * disposed once (DB-unique-constraint backed) and, once disposed,
 * AssetService::STATUS_TRANSITIONS blocks every further transition
 * out of 'disposed', so a disposed asset can never be re-allocated.
 */
final class AssetDisposalService
{
    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('CommonModel');
        $this->ci->load->model('AssetDisposalModel');
        $this->ci->load->library('AssetService');
        $this->ci->load->library('AssetAccountingService');
    }

    public function dispose(int $branchID, int $userID, string $userType, array $params): array
    {
        $assetID = (int) ($params['asset_id'] ?? 0);
        $reason = (string) ($params['disposal_reason'] ?? '');
        $validReasons = ['damaged', 'expired', 'obsolete', 'sold', 'lost', 'scrapped', 'other'];

        if ($assetID <= 0 || !in_array($reason, $validReasons, true)) {
            return $this->fail(REQUIRED_FIELD);
        }

        $assetRows = $this->ci->CommonModel->showalldata('assets', $assetID, $branchID);
        if (!$assetRows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $asset = $assetRows[0];

        if ($asset['status'] === 'disposed' || $this->ci->AssetDisposalModel->isDisposed($branchID, $assetID)) {
            return $this->fail('Asset is already disposed');
        }
        if (!$this->ci->assetservice->canTransition($asset['status'], 'disposed')) {
            return $this->fail("Asset in status '{$asset['status']}' cannot be disposed");
        }

        $buyerVendorID = (int) ($params['buyer_vendor_id'] ?? 0) ?: null;
        if ($buyerVendorID !== null && !$this->ci->CommonModel->showalldata('vendor', $buyerVendorID, $branchID)) {
            return $this->fail('Invalid buyer vendor');
        }

        $disposalDate = (string) ($params['disposal_date'] ?? date('Y-m-d'));
        $disposalValue = (float) ($params['disposal_value'] ?? 0);

        $insert = [
            'fk_branchID' => $branchID,
            'asset_id' => $assetID,
            'disposal_date' => $disposalDate,
            'disposal_reason' => $reason,
            'disposal_value' => $disposalValue,
            'buyer_vendor_id' => $buyerVendorID,
            'buyer_name' => trim((string) ($params['buyer_name'] ?? '')) ?: null,
            'remarks' => trim((string) ($params['remarks'] ?? '')) ?: null,
            'approved_by' => (int) ($params['approved_by'] ?? 0) ?: null,
            'created_by' => $userID,
        ];
        $id = $this->ci->AssetDisposalModel->insert($insert);

        $this->ci->assetservice->changeStatus($branchID, $assetID, 'disposed', $userID, $userType, 'disposed', 'Disposal reason: ' . $reason);
        $this->ci->CommonModel->data_update('assets', ['current_staff_id' => null, 'current_student_id' => null], ['id' => $assetID]);

        $voucherID = $this->ci->assetaccountingservice->createDisposalVoucher($branchID, $userID, $disposalDate, $disposalValue, $id);
        if ($voucherID) {
            $this->ci->AssetDisposalModel->setVoucher($id, $voucherID);
        }

        $insert['id'] = $id;
        $insert['voucher_id'] = $voucherID;
        return $this->ok('Asset disposed successfully', $insert);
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
