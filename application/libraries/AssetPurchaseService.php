<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Asset Purchase: header + line items in a single DB transaction,
 * followed by best-effort posting to the accounting module. Also
 * handles "Asset Registration" - converting purchased-item
 * quantities into individual serialized assets.
 */
final class AssetPurchaseService
{
    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('CommonModel');
        $this->ci->load->model('AssetPurchaseModel');
        $this->ci->load->library('AssetService');
        $this->ci->load->library('AssetAccountingService');
    }

    public function createPurchase(int $branchID, int $userID, array $params): array
    {
        $items = $params['items'] ?? [];
        if (!is_array($items) || count($items) === 0) {
            return $this->fail(REQUIRED_FIELD);
        }

        $vendorID = (int) ($params['vendor_id'] ?? 0) ?: null;
        if ($vendorID !== null && !$this->ci->CommonModel->showalldata('vendor', $vendorID, $branchID)) {
            return $this->fail('Invalid vendor');
        }

        $purchaseDate = (string) ($params['purchase_date'] ?? '');
        if ($purchaseDate === '') {
            return $this->fail(REQUIRED_FIELD);
        }

        [$normalizedItems, $subtotal, $taxAmount, $discountAmount, $itemsValid] = $this->normalizeItems($branchID, $items);
        if (!$itemsValid) {
            return $this->fail('One or more purchase items are invalid');
        }
        $totalAmount = round($subtotal + $taxAmount - $discountAmount, 2);

        $db = $this->ci->db;
        $db->trans_start();

        $purchaseNo = $this->generatePurchaseNo($branchID);
        $header = [
            'fk_branchID' => $branchID,
            'purchase_no' => $purchaseNo,
            'vendor_id' => $vendorID,
            'invoice_number' => trim((string) ($params['invoice_number'] ?? '')) ?: null,
            'invoice_date' => $params['invoice_date'] ?? null,
            'purchase_date' => $purchaseDate,
            'subtotal' => $subtotal,
            'tax_amount' => $taxAmount,
            'discount_amount' => $discountAmount,
            'total_amount' => $totalAmount,
            'payment_status' => $params['payment_status'] ?? 'unpaid',
            'payment_mode' => $params['payment_mode'] ?? null,
            'remarks' => trim((string) ($params['remarks'] ?? '')) ?: null,
            'created_by' => $userID,
        ];
        $purchaseID = $this->ci->AssetPurchaseModel->insertPurchase($header);

        foreach ($normalizedItems as &$item) {
            $item['fk_branchID'] = $branchID;
            $item['purchase_id'] = $purchaseID;
        }
        unset($item);
        $this->ci->AssetPurchaseModel->insertItems($normalizedItems);

        $db->trans_complete();
        if ($db->trans_status() === false) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }

        $voucherID = $this->ci->assetaccountingservice->createAssetPurchaseVoucher(
            $branchID,
            $userID,
            $purchaseDate,
            $totalAmount,
            $taxAmount,
            $header['payment_mode'],
            $purchaseID
        );
        if ($voucherID) {
            $this->ci->AssetPurchaseModel->setVoucher($purchaseID, $voucherID);
        }

        $header['id'] = $purchaseID;
        $header['voucher_id'] = $voucherID;
        $header['items'] = $normalizedItems;

        return $this->ok('Purchase created successfully', $header);
    }

    /**
     * Registers up to $quantity individual asset rows from one
     * purchase item, respecting the item's remaining un-registered
     * quantity.
     */
    public function registerAssetsFromItem(int $branchID, int $userID, string $userType, int $itemID, int $quantity, array $assetDefaults = []): array
    {
        $item = $this->ci->AssetPurchaseModel->getItem($branchID, $itemID);
        if (!$item) {
            return $this->fail(NO_DATA_FOUND, 404);
        }

        $remaining = (int) $item['quantity'] - (int) $item['registered_quantity'];
        if ($quantity <= 0 || $quantity > $remaining) {
            return $this->fail("Cannot register {$quantity} unit(s); only {$remaining} remaining");
        }

        $purchase = $this->ci->CommonModel->showalldata('asset_purchases', (int) $item['purchase_id'], $branchID);
        $purchaseRow = $purchase ? $purchase[0] : [];

        $created = [];
        for ($i = 0; $i < $quantity; $i++) {
            $params = array_merge([
                'asset_category_id' => $item['asset_category_id'],
                'asset_type_id' => $item['asset_type_id'],
                'asset_name' => $item['item_name'],
                'purchase_price' => $item['unit_price'],
                'purchase_date' => $purchaseRow['purchase_date'] ?? null,
                'vendor_id' => $purchaseRow['vendor_id'] ?? null,
                'invoice_number' => $purchaseRow['invoice_number'] ?? null,
                'invoice_date' => $purchaseRow['invoice_date'] ?? null,
                'purchase_item_id' => $itemID,
            ], $assetDefaults);

            $result = $this->ci->assetservice->createAsset($branchID, $userID, $userType, $params);
            if (!$result['success']) {
                return $result;
            }
            $created[] = $result['data'];
        }

        $this->ci->AssetPurchaseModel->incrementRegisteredQuantity($itemID, $quantity);

        return $this->ok('Registered ' . $quantity . ' asset(s) successfully', $created);
    }

    private function normalizeItems(int $branchID, array $items): array
    {
        $normalized = [];
        $subtotal = 0.0;
        $tax = 0.0;
        $discount = 0.0;

        foreach ($items as $item) {
            $categoryID = (int) ($item['asset_category_id'] ?? 0);
            $itemName = trim((string) ($item['item_name'] ?? ''));
            $quantity = (int) ($item['quantity'] ?? 0);
            if ($categoryID <= 0 || $itemName === '' || $quantity <= 0) {
                return [[], 0, 0, 0, false];
            }
            if (!$this->ci->CommonModel->showalldata('asset_categories', $categoryID, $branchID)) {
                return [[], 0, 0, 0, false];
            }

            $unitPrice = round((float) ($item['unit_price'] ?? 0), 2);
            $taxPercent = round((float) ($item['tax_percent'] ?? 0), 2);
            $lineSubtotal = round($unitPrice * $quantity, 2);
            $lineTax = round($lineSubtotal * $taxPercent / 100, 2);
            $lineDiscount = round((float) ($item['discount_amount'] ?? 0), 2);
            $lineTotal = round($lineSubtotal + $lineTax - $lineDiscount, 2);

            $normalized[] = [
                'asset_category_id' => $categoryID,
                'asset_type_id' => (int) ($item['asset_type_id'] ?? 0) ?: null,
                'item_name' => $itemName,
                'quantity' => $quantity,
                'registered_quantity' => 0,
                'unit_price' => $unitPrice,
                'tax_percent' => $taxPercent,
                'tax_amount' => $lineTax,
                'discount_amount' => $lineDiscount,
                'total_amount' => $lineTotal,
            ];

            $subtotal += $lineSubtotal;
            $tax += $lineTax;
            $discount += $lineDiscount;
        }

        return [$normalized, round($subtotal, 2), round($tax, 2), round($discount, 2), true];
    }

    private function generatePurchaseNo(int $branchID): string
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $next = $this->ci->AssetPurchaseModel->nextPurchaseSequence($branchID);
            $no = 'PUR-' . str_pad((string) $next, 6, '0', STR_PAD_LEFT);
            if (!$this->ci->AssetPurchaseModel->purchaseNoExists($branchID, $no)) {
                return $no;
            }
        }
        return 'PUR-' . time();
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
