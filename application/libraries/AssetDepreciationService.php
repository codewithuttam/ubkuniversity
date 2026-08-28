<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Straight Line and Written Down Value depreciation. One entry per
 * asset per financial year (DB-unique-constraint backed), always
 * appended as history - never recalculated in place.
 */
final class AssetDepreciationService
{
    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('CommonModel');
        $this->ci->load->model('AssetDepreciationModel');
        $this->ci->load->model('Account_model');
        $this->ci->load->library('AssetAccountingService');
        $this->ci->load->library('AssetHistoryService');
    }

    public function run(int $branchID, int $userID, string $userType, array $params): array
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

        if ($asset['depreciation_method'] === 'none') {
            return $this->fail('Asset is not configured for depreciation');
        }
        if ($asset['status'] === 'disposed') {
            return $this->fail('Disposed assets cannot be depreciated');
        }

        $financialYearID = (int) ($params['financial_year_id'] ?? 0);
        if ($financialYearID <= 0) {
            $year = $this->ci->Account_model->get_active_academic_year($branchID);
            if (!$year) {
                return $this->fail('No active financial year found');
            }
            $financialYearID = (int) $year['id'];
        }

        if ($this->ci->AssetDepreciationModel->existsForYear($branchID, $assetID, $financialYearID)) {
            return $this->fail('Depreciation for this asset and financial year already exists');
        }

        $last = $this->ci->AssetDepreciationModel->lastEntry($branchID, $assetID);
        $openingValue = $last ? (float) $last['closing_value'] : (float) $asset['purchase_price'];
        $salvageValue = (float) $asset['salvage_value'];

        $depreciationAmount = $asset['depreciation_method'] === 'straight_line'
            ? $this->straightLine((float) $asset['purchase_price'], $salvageValue, (float) $asset['useful_life_years'])
            : $this->writtenDownValue($openingValue, (float) $asset['depreciation_rate']);

        $maxDepreciable = max(0.0, round($openingValue - $salvageValue, 2));
        $depreciationAmount = min(round($depreciationAmount, 2), $maxDepreciable);
        if ($depreciationAmount <= 0) {
            return $this->fail('No depreciable value remaining for this asset');
        }

        $closingValue = round($openingValue - $depreciationAmount, 2);
        $depreciationDate = (string) ($params['depreciation_date'] ?? date('Y-m-d'));

        $insert = [
            'fk_branchID' => $branchID,
            'asset_id' => $assetID,
            'financial_year_id' => $financialYearID,
            'depreciation_date' => $depreciationDate,
            'opening_value' => $openingValue,
            'depreciation_amount' => $depreciationAmount,
            'closing_value' => $closingValue,
            'method' => $asset['depreciation_method'],
            'created_by' => $userID,
        ];
        $id = $this->ci->AssetDepreciationModel->insert($insert);

        $this->ci->CommonModel->data_update('assets', ['current_value' => $closingValue], ['id' => $assetID]);

        $voucherID = $this->ci->assetaccountingservice->createDepreciationVoucher($branchID, $userID, $depreciationDate, $depreciationAmount, $id);
        if ($voucherID) {
            $this->ci->AssetDepreciationModel->setVoucher($id, $voucherID);
        }

        $this->ci->assethistoryservice->log(
            $branchID,
            $assetID,
            'depreciated',
            ['current_value' => $openingValue],
            ['current_value' => $closingValue],
            $userID,
            $userType,
            'Depreciation posted for financial year ' . $financialYearID
        );

        $insert['id'] = $id;
        $insert['voucher_id'] = $voucherID;
        return $this->ok('Depreciation posted successfully', $insert);
    }

    private function straightLine(float $cost, float $salvage, float $usefulLifeYears): float
    {
        if ($usefulLifeYears <= 0) {
            return 0.0;
        }
        return round(($cost - $salvage) / $usefulLifeYears, 2);
    }

    private function writtenDownValue(float $openingValue, float $ratePercent): float
    {
        if ($ratePercent <= 0) {
            return 0.0;
        }
        return round($openingValue * $ratePercent / 100, 2);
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
