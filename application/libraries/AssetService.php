<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Categories, Types, Locations, and Asset Master orchestration:
 * validation, duplicate/branch-ownership checks, asset-code
 * generation, and status-transition guarding. Trivial CRUD is
 * delegated to CommonModel; domain-specific queries live in the
 * dedicated Asset*Model classes.
 */
final class AssetService
{
    /** @var array<string,string[]> allowed next statuses per current status */
    private const STATUS_TRANSITIONS = [
        'available' => ['allocated', 'under_maintenance', 'missing', 'damaged', 'disposed'],
        'allocated' => ['available', 'under_maintenance', 'missing', 'damaged', 'disposed'],
        'under_maintenance' => ['available', 'allocated', 'disposed'],
        'missing' => ['available', 'disposed'],
        'damaged' => ['under_maintenance', 'available', 'disposed'],
        'disposed' => [],
    ];

    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('CommonModel');
        $this->ci->load->model('AssetCategoryModel');
        $this->ci->load->model('AssetTypeModel');
        $this->ci->load->model('AssetLocationModel');
        $this->ci->load->model('AssetModel');
        $this->ci->load->model('AssetDocumentModel');
        $this->ci->load->library('AssetHistoryService');
    }

    // ----------------------------------------------------------------
    // Categories
    // ----------------------------------------------------------------

    public function createCategory(int $branchID, int $userID, array $params): array
    {
        $name = trim((string) ($params['name'] ?? ''));
        if ($name === '') {
            return $this->fail(REQUIRED_FIELD);
        }
        if ($this->ci->AssetCategoryModel->nameExists($branchID, $name)) {
            return $this->fail('Category already exists');
        }

        $insert = [
            'fk_branchID' => $branchID,
            'name' => $name,
            'code' => trim((string) ($params['code'] ?? '')) ?: null,
            'description' => trim((string) ($params['description'] ?? '')) ?: null,
            'status' => 'active',
            'created_by' => $userID,
        ];

        $id = $this->ci->CommonModel->data_insert('asset_categories', $insert);
        if (!$id) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }

        $insert['id'] = $id;
        return $this->ok('Category added successfully', $insert);
    }

    public function updateCategory(int $branchID, int $categoryID, array $params): array
    {
        $existing = $this->ci->CommonModel->showalldata('asset_categories', $categoryID, $branchID);
        if (!$existing) {
            return $this->fail(NO_DATA_FOUND, 404);
        }

        $name = trim((string) ($params['name'] ?? ''));
        if ($name === '') {
            return $this->fail(REQUIRED_FIELD);
        }
        if ($this->ci->AssetCategoryModel->nameExists($branchID, $name, $categoryID)) {
            return $this->fail('Category already exists');
        }

        $update = [
            'name' => $name,
            'code' => trim((string) ($params['code'] ?? '')) ?: null,
            'description' => trim((string) ($params['description'] ?? '')) ?: null,
        ];

        $this->ci->CommonModel->data_update('asset_categories', $update, ['id' => $categoryID]);
        $update['id'] = $categoryID;
        return $this->ok('Category updated successfully', $update);
    }

    public function toggleCategoryStatus(int $branchID, int $categoryID, string $status): array
    {
        if (!in_array($status, ['active', 'inactive'], true)) {
            return $this->fail(REQUIRED_FIELD);
        }
        $existing = $this->ci->CommonModel->showalldata('asset_categories', $categoryID, $branchID);
        if (!$existing) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $this->ci->CommonModel->data_update('asset_categories', ['status' => $status], ['id' => $categoryID]);
        return $this->ok('Category status updated successfully', ['id' => $categoryID, 'status' => $status]);
    }

    public function deleteCategory(int $branchID, int $categoryID): array
    {
        $existing = $this->ci->CommonModel->showalldata('asset_categories', $categoryID, $branchID);
        if (!$existing) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        if ($this->ci->AssetCategoryModel->hasTypes($branchID, $categoryID) || $this->ci->AssetCategoryModel->hasAssets($branchID, $categoryID)) {
            return $this->fail('Category is in use by asset types or assets and cannot be deleted');
        }
        $this->ci->CommonModel->data_remove('asset_categories', ['id' => $categoryID]);
        return $this->ok(DELETE_SUCCESSFULL, []);
    }

    // ----------------------------------------------------------------
    // Types
    // ----------------------------------------------------------------

    public function createType(int $branchID, int $userID, array $params): array
    {
        $categoryID = (int) ($params['category_id'] ?? 0);
        $name = trim((string) ($params['name'] ?? ''));
        if ($categoryID <= 0 || $name === '') {
            return $this->fail(REQUIRED_FIELD);
        }
        if (!$this->ci->CommonModel->showalldata('asset_categories', $categoryID, $branchID)) {
            return $this->fail('Invalid category');
        }
        if ($this->ci->AssetTypeModel->nameExists($branchID, $categoryID, $name)) {
            return $this->fail('Asset type already exists in this category');
        }

        $insert = [
            'fk_branchID' => $branchID,
            'category_id' => $categoryID,
            'name' => $name,
            'code' => trim((string) ($params['code'] ?? '')) ?: null,
            'status' => 'active',
            'created_by' => $userID,
        ];

        $id = $this->ci->CommonModel->data_insert('asset_types', $insert);
        if (!$id) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }
        $insert['id'] = $id;
        return $this->ok('Asset type added successfully', $insert);
    }

    public function updateType(int $branchID, int $typeID, array $params): array
    {
        $existing = $this->ci->CommonModel->showalldata('asset_types', $typeID, $branchID);
        if (!$existing) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $categoryID = (int) ($params['category_id'] ?? $existing[0]['category_id']);
        $name = trim((string) ($params['name'] ?? ''));
        if ($name === '') {
            return $this->fail(REQUIRED_FIELD);
        }
        if (!$this->ci->CommonModel->showalldata('asset_categories', $categoryID, $branchID)) {
            return $this->fail('Invalid category');
        }
        if ($this->ci->AssetTypeModel->nameExists($branchID, $categoryID, $name, $typeID)) {
            return $this->fail('Asset type already exists in this category');
        }

        $update = [
            'category_id' => $categoryID,
            'name' => $name,
            'code' => trim((string) ($params['code'] ?? '')) ?: null,
        ];
        $this->ci->CommonModel->data_update('asset_types', $update, ['id' => $typeID]);
        $update['id'] = $typeID;
        return $this->ok('Asset type updated successfully', $update);
    }

    public function toggleTypeStatus(int $branchID, int $typeID, string $status): array
    {
        if (!in_array($status, ['active', 'inactive'], true)) {
            return $this->fail(REQUIRED_FIELD);
        }
        if (!$this->ci->CommonModel->showalldata('asset_types', $typeID, $branchID)) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $this->ci->CommonModel->data_update('asset_types', ['status' => $status], ['id' => $typeID]);
        return $this->ok('Asset type status updated successfully', ['id' => $typeID, 'status' => $status]);
    }

    public function deleteType(int $branchID, int $typeID): array
    {
        if (!$this->ci->CommonModel->showalldata('asset_types', $typeID, $branchID)) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        if ($this->ci->AssetTypeModel->hasAssets($branchID, $typeID)) {
            return $this->fail('Asset type is in use by assets and cannot be deleted');
        }
        $this->ci->CommonModel->data_remove('asset_types', ['id' => $typeID]);
        return $this->ok(DELETE_SUCCESSFULL, []);
    }

    // ----------------------------------------------------------------
    // Locations
    // ----------------------------------------------------------------

    public function createLocation(int $branchID, int $userID, array $params): array
    {
        $name = trim((string) ($params['name'] ?? ''));
        if ($name === '') {
            return $this->fail(REQUIRED_FIELD);
        }
        if ($this->ci->AssetLocationModel->nameExists($branchID, $name)) {
            return $this->fail('Location already exists');
        }
        $insert = [
            'fk_branchID' => $branchID,
            'name' => $name,
            'description' => trim((string) ($params['description'] ?? '')) ?: null,
            'status' => 'active',
            'created_by' => $userID,
        ];
        $id = $this->ci->CommonModel->data_insert('asset_locations', $insert);
        if (!$id) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }
        $insert['id'] = $id;
        return $this->ok('Location added successfully', $insert);
    }

    public function updateLocation(int $branchID, int $locationID, array $params): array
    {
        if (!$this->ci->CommonModel->showalldata('asset_locations', $locationID, $branchID)) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $name = trim((string) ($params['name'] ?? ''));
        if ($name === '') {
            return $this->fail(REQUIRED_FIELD);
        }
        if ($this->ci->AssetLocationModel->nameExists($branchID, $name, $locationID)) {
            return $this->fail('Location already exists');
        }
        $update = [
            'name' => $name,
            'description' => trim((string) ($params['description'] ?? '')) ?: null,
        ];
        $this->ci->CommonModel->data_update('asset_locations', $update, ['id' => $locationID]);
        $update['id'] = $locationID;
        return $this->ok('Location updated successfully', $update);
    }

    public function toggleLocationStatus(int $branchID, int $locationID, string $status): array
    {
        if (!in_array($status, ['active', 'inactive'], true)) {
            return $this->fail(REQUIRED_FIELD);
        }
        if (!$this->ci->CommonModel->showalldata('asset_locations', $locationID, $branchID)) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $this->ci->CommonModel->data_update('asset_locations', ['status' => $status], ['id' => $locationID]);
        return $this->ok('Location status updated successfully', ['id' => $locationID, 'status' => $status]);
    }

    public function deleteLocation(int $branchID, int $locationID): array
    {
        if (!$this->ci->CommonModel->showalldata('asset_locations', $locationID, $branchID)) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        if ($this->ci->AssetLocationModel->isInUse($branchID, $locationID)) {
            return $this->fail('Location is in use by assets and cannot be deleted');
        }
        $this->ci->CommonModel->data_remove('asset_locations', ['id' => $locationID]);
        return $this->ok(DELETE_SUCCESSFULL, []);
    }

    // ----------------------------------------------------------------
    // Asset master
    // ----------------------------------------------------------------

    public function createAsset(int $branchID, int $userID, string $userType, array $params): array
    {
        $categoryID = (int) ($params['asset_category_id'] ?? 0);
        $name = trim((string) ($params['asset_name'] ?? ''));
        if ($categoryID <= 0 || $name === '') {
            return $this->fail(REQUIRED_FIELD);
        }
        if (!$this->ci->CommonModel->showalldata('asset_categories', $categoryID, $branchID)) {
            return $this->fail('Invalid category');
        }

        $typeID = (int) ($params['asset_type_id'] ?? 0) ?: null;
        if ($typeID !== null && !$this->ci->CommonModel->showalldata('asset_types', $typeID, $branchID)) {
            return $this->fail('Invalid asset type');
        }

        $serialNumber = trim((string) ($params['serial_number'] ?? ''));
        if ($serialNumber !== '' && $this->ci->AssetModel->serialNumberExists($branchID, $serialNumber)) {
            return $this->fail('Serial number already exists');
        }

        $purchasePrice = (float) ($params['purchase_price'] ?? 0);
        $salvageValue = (float) ($params['salvage_value'] ?? 0);

        $code = $this->generateAssetCode($branchID);
        if ($code === null) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }

        $insert = [
            'fk_branchID' => $branchID,
            'asset_category_id' => $categoryID,
            'asset_type_id' => $typeID,
            'asset_code' => $code,
            'asset_name' => $name,
            'serial_number' => $serialNumber ?: null,
            'model_number' => trim((string) ($params['model_number'] ?? '')) ?: null,
            'manufacturer' => trim((string) ($params['manufacturer'] ?? '')) ?: null,
            'purchase_date' => $params['purchase_date'] ?? null,
            'purchase_price' => $purchasePrice,
            'current_value' => $purchasePrice,
            'salvage_value' => $salvageValue,
            'depreciation_method' => $params['depreciation_method'] ?? 'none',
            'useful_life_years' => (float) ($params['useful_life_years'] ?? 0),
            'depreciation_rate' => (float) ($params['depreciation_rate'] ?? 0),
            'warranty_start_date' => $params['warranty_start_date'] ?? null,
            'warranty_end_date' => $params['warranty_end_date'] ?? null,
            'vendor_id' => (int) ($params['vendor_id'] ?? 0) ?: null,
            'invoice_number' => trim((string) ($params['invoice_number'] ?? '')) ?: null,
            'invoice_date' => $params['invoice_date'] ?? null,
            'location_id' => (int) ($params['location_id'] ?? 0) ?: null,
            'department_id' => (int) ($params['department_id'] ?? 0) ?: null,
            'purchase_item_id' => (int) ($params['purchase_item_id'] ?? 0) ?: null,
            'status' => 'available',
            'condition_status' => $params['condition_status'] ?? 'new',
            'description' => trim((string) ($params['description'] ?? '')) ?: null,
            'created_by' => $userID,
        ];

        $id = $this->ci->CommonModel->data_insert('assets', $insert);
        if (!$id) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }
        $insert['id'] = $id;

        $this->ci->assethistoryservice->log($branchID, $id, 'created', [], $insert, $userID, $userType, 'Asset created');

        return $this->ok('Asset added successfully', $insert);
    }

    public function updateAsset(int $branchID, int $assetID, array $params): array
    {
        $existingRows = $this->ci->CommonModel->showalldata('assets', $assetID, $branchID);
        if (!$existingRows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $existing = $existingRows[0];

        $name = trim((string) ($params['asset_name'] ?? $existing['asset_name']));
        if ($name === '') {
            return $this->fail(REQUIRED_FIELD);
        }

        $serialNumber = trim((string) ($params['serial_number'] ?? ($existing['serial_number'] ?? '')));
        if ($serialNumber !== '' && $this->ci->AssetModel->serialNumberExists($branchID, $serialNumber, $assetID)) {
            return $this->fail('Serial number already exists');
        }

        $update = [
            'asset_name' => $name,
            'serial_number' => $serialNumber ?: null,
            'model_number' => trim((string) ($params['model_number'] ?? $existing['model_number'] ?? '')) ?: null,
            'manufacturer' => trim((string) ($params['manufacturer'] ?? $existing['manufacturer'] ?? '')) ?: null,
            'warranty_start_date' => $params['warranty_start_date'] ?? $existing['warranty_start_date'],
            'warranty_end_date' => $params['warranty_end_date'] ?? $existing['warranty_end_date'],
            'location_id' => array_key_exists('location_id', $params) ? ((int) $params['location_id'] ?: null) : $existing['location_id'],
            'department_id' => array_key_exists('department_id', $params) ? ((int) $params['department_id'] ?: null) : $existing['department_id'],
            'condition_status' => $params['condition_status'] ?? $existing['condition_status'],
            'description' => trim((string) ($params['description'] ?? $existing['description'] ?? '')) ?: null,
        ];

        $this->ci->CommonModel->data_update('assets', $update, ['id' => $assetID]);
        $update['id'] = $assetID;
        return $this->ok('Asset updated successfully', $update);
    }

    /**
     * Validates and applies a status transition. Used internally by
     * allocation/maintenance/audit/disposal services so the allowed
     * lifecycle graph is enforced in exactly one place.
     */
    public function changeStatus(int $branchID, int $assetID, string $newStatus, int $userID, string $userType, string $action, string $remarks = ''): array
    {
        $rows = $this->ci->CommonModel->showalldata('assets', $assetID, $branchID);
        if (!$rows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $current = $rows[0]['status'];
        if ($current === $newStatus) {
            return $this->ok('No status change needed', $rows[0]);
        }
        if (!$this->canTransition($current, $newStatus)) {
            return $this->fail("Invalid status transition from '{$current}' to '{$newStatus}'");
        }

        $this->ci->CommonModel->data_update('assets', ['status' => $newStatus], ['id' => $assetID]);
        $this->ci->assethistoryservice->log(
            $branchID,
            $assetID,
            $action,
            ['status' => $current],
            ['status' => $newStatus],
            $userID,
            $userType,
            $remarks
        );

        return $this->ok('Status updated successfully', ['id' => $assetID, 'status' => $newStatus]);
    }

    public function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::STATUS_TRANSITIONS[$from] ?? [], true);
    }

    // ----------------------------------------------------------------
    // Documents
    // ----------------------------------------------------------------

    public function addDocument(int $branchID, int $userID, array $params): array
    {
        $assetID = (int) ($params['asset_id'] ?? 0);
        $fileName = trim((string) ($params['file_name'] ?? ''));
        $validTypes = ['invoice', 'warranty', 'maintenance_invoice', 'insurance', 'ownership', 'other'];

        if ($assetID <= 0 || $fileName === '') {
            return $this->fail(REQUIRED_FIELD);
        }
        if (!$this->ci->CommonModel->showalldata('assets', $assetID, $branchID)) {
            return $this->fail(NO_DATA_FOUND, 404);
        }

        $insert = [
            'fk_branchID' => $branchID,
            'asset_id' => $assetID,
            'document_type' => in_array($params['document_type'] ?? 'other', $validTypes, true) ? $params['document_type'] : 'other',
            'file_name' => $fileName,
            'file_url' => trim((string) ($params['file_url'] ?? '')) ?: null,
            'uploaded_by' => $userID,
        ];
        $id = $this->ci->AssetDocumentModel->insert($insert);
        $insert['id'] = $id;
        return $this->ok('Document added successfully', $insert);
    }

    public function listDocuments(int $branchID, int $assetID): array
    {
        return $this->ci->AssetDocumentModel->listForAsset($branchID, $assetID);
    }

    public function generateAssetCode(int $branchID): ?string
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $nextNumber = $this->ci->AssetModel->nextCodeSequence($branchID);
            $code = 'AST-' . str_pad((string) $nextNumber, 6, '0', STR_PAD_LEFT);
            if (!$this->ci->AssetModel->codeExists($branchID, $code)) {
                return $code;
            }
        }
        return null;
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
