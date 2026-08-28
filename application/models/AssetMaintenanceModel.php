<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class AssetMaintenanceModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function insert(array $data): int
    {
        $this->db->insert('asset_maintenance', $data);
        return (int) $this->db->insert_id();
    }

    public function update(int $id, array $data): void
    {
        $this->db->where('id', $id);
        $this->db->update('asset_maintenance', $data);
    }

    public function isVehicleCategory(int $branchID, int $assetID): bool
    {
        $this->db->select('asset_categories.name');
        $this->db->from('assets');
        $this->db->join('asset_categories', 'asset_categories.id = assets.asset_category_id', 'left');
        $this->db->where('assets.fk_branchID', $branchID);
        $this->db->where('assets.id', $assetID);
        $row = $this->db->get()->row_array();
        return $row && stripos((string) $row['name'], 'vehicle') !== false;
    }

    public function report(int $branchID, array $filters, int $offset, int $perPage): array
    {
        $this->applyFilters($branchID, $filters);
        $this->db->order_by('asset_maintenance.id', 'desc');
        $this->db->limit($perPage, $offset);
        return $this->db->get()->result_array();
    }

    public function countReport(int $branchID, array $filters): int
    {
        $this->applyFilters($branchID, $filters);
        return $this->db->get()->num_rows();
    }

    private function applyFilters(int $branchID, array $filters): void
    {
        $this->db->select('asset_maintenance.*, assets.asset_code, assets.asset_name, vendor.name as vendor_name');
        $this->db->from('asset_maintenance');
        $this->db->join('assets', 'assets.id = asset_maintenance.asset_id', 'left');
        $this->db->join('vendor', 'vendor.id = asset_maintenance.vendor_id', 'left');
        $this->db->where('asset_maintenance.fk_branchID', $branchID);

        if (!empty($filters['asset_id'])) {
            $this->db->where('asset_maintenance.asset_id', (int) $filters['asset_id']);
        }
        if (!empty($filters['status'])) {
            $this->db->where('asset_maintenance.status', $filters['status']);
        }
    }
}
