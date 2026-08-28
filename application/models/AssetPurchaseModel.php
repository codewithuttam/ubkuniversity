<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class AssetPurchaseModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function nextPurchaseSequence(int $branchID): int
    {
        $this->db->select("MAX(CAST(SUBSTRING(purchase_no, 5) AS UNSIGNED)) as max_num");
        $this->db->from('asset_purchases');
        $this->db->where('fk_branchID', $branchID);
        $this->db->like('purchase_no', 'PUR-', 'after');
        $row = $this->db->get()->row_array();
        return (int) ($row['max_num'] ?? 0) + 1;
    }

    public function purchaseNoExists(int $branchID, string $purchaseNo): bool
    {
        $this->db->select('id');
        $this->db->from('asset_purchases');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('purchase_no', $purchaseNo);
        return $this->db->get()->num_rows() > 0;
    }

    public function insertPurchase(array $data): int
    {
        $this->db->insert('asset_purchases', $data);
        return (int) $this->db->insert_id();
    }

    public function insertItems(array $items): void
    {
        if (empty($items)) {
            return;
        }
        $this->db->insert_batch('asset_purchase_items', $items);
    }

    public function setVoucher(int $purchaseID, int $voucherID): void
    {
        $this->db->where('id', $purchaseID);
        $this->db->update('asset_purchases', ['voucher_id' => $voucherID]);
    }

    public function getItem(int $branchID, int $itemID): ?array
    {
        $this->db->select('*');
        $this->db->from('asset_purchase_items');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('id', $itemID);
        $row = $this->db->get()->row_array();
        return $row ?: null;
    }

    public function incrementRegisteredQuantity(int $itemID, int $count): void
    {
        $this->db->set('registered_quantity', 'registered_quantity + ' . (int) $count, false);
        $this->db->where('id', $itemID);
        $this->db->update('asset_purchase_items');
    }

    public function itemsForPurchase(int $branchID, int $purchaseID): array
    {
        $this->db->select('asset_purchase_items.*, asset_categories.name as category_name, asset_types.name as type_name');
        $this->db->from('asset_purchase_items');
        $this->db->join('asset_categories', 'asset_categories.id = asset_purchase_items.asset_category_id', 'left');
        $this->db->join('asset_types', 'asset_types.id = asset_purchase_items.asset_type_id', 'left');
        $this->db->where('asset_purchase_items.fk_branchID', $branchID);
        $this->db->where('asset_purchase_items.purchase_id', $purchaseID);
        return $this->db->get()->result_array();
    }

    public function search(int $branchID, int $offset, int $perPage): array
    {
        $this->db->select('asset_purchases.*, vendor.name as vendor_name');
        $this->db->from('asset_purchases');
        $this->db->join('vendor', 'vendor.id = asset_purchases.vendor_id', 'left');
        $this->db->where('asset_purchases.fk_branchID', $branchID);
        $this->db->order_by('asset_purchases.id', 'desc');
        $this->db->limit($perPage, $offset);
        return $this->db->get()->result_array();
    }

    public function countAll(int $branchID): int
    {
        $this->db->select('id');
        $this->db->from('asset_purchases');
        $this->db->where('fk_branchID', $branchID);
        return $this->db->get()->num_rows();
    }
}
