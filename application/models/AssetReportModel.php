<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class AssetReportModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function assetRegister(int $branchID, array $filters, int $offset, int $perPage): array
    {
        $this->applyRegisterFilters($branchID, $filters);
        $this->db->order_by('assets.id', 'desc');
        $this->db->limit($perPage, $offset);
        return $this->db->get()->result_array();
    }

    public function countAssetRegister(int $branchID, array $filters): int
    {
        $this->applyRegisterFilters($branchID, $filters);
        return $this->db->get()->num_rows();
    }

    private function applyRegisterFilters(int $branchID, array $filters): void
    {
        $this->db->select(
            'assets.id, assets.asset_code, assets.asset_name, asset_categories.name as category_name, ' .
            'asset_types.name as type_name, assets.purchase_date, assets.purchase_price, assets.current_value, ' .
            'asset_locations.name as location_name, assets.current_staff_id, assets.status'
        );
        $this->db->from('assets');
        $this->db->join('asset_categories', 'asset_categories.id = assets.asset_category_id', 'left');
        $this->db->join('asset_types', 'asset_types.id = assets.asset_type_id', 'left');
        $this->db->join('asset_locations', 'asset_locations.id = assets.location_id', 'left');
        $this->db->where('assets.fk_branchID', $branchID);

        if (!empty($filters['category_id'])) {
            $this->db->where('assets.asset_category_id', (int) $filters['category_id']);
        }
        if (!empty($filters['status'])) {
            $this->db->where('assets.status', $filters['status']);
        }
        if (!empty($filters['from_date'])) {
            $this->db->where('assets.purchase_date >=', $filters['from_date']);
        }
        if (!empty($filters['to_date'])) {
            $this->db->where('assets.purchase_date <=', $filters['to_date']);
        }
    }

    public function auditReport(int $branchID, array $filters, int $offset, int $perPage): array
    {
        $this->applyAuditFilters($branchID, $filters);
        $this->db->order_by('asset_audit_items.id', 'desc');
        $this->db->limit($perPage, $offset);
        return $this->db->get()->result_array();
    }

    public function countAuditReport(int $branchID, array $filters): int
    {
        $this->applyAuditFilters($branchID, $filters);
        return $this->db->get()->num_rows();
    }

    private function applyAuditFilters(int $branchID, array $filters): void
    {
        $this->db->select(
            'asset_audit_items.*, assets.asset_code, assets.asset_name, ' .
            'asset_audits.audit_name, asset_audits.audit_date'
        );
        $this->db->from('asset_audit_items');
        $this->db->join('assets', 'assets.id = asset_audit_items.asset_id', 'left');
        $this->db->join('asset_audits', 'asset_audits.id = asset_audit_items.audit_id', 'left');
        $this->db->where('asset_audit_items.fk_branchID', $branchID);

        if (!empty($filters['audit_id'])) {
            $this->db->where('asset_audit_items.audit_id', (int) $filters['audit_id']);
        }
        if (!empty($filters['audit_status'])) {
            $this->db->where('asset_audit_items.audit_status', $filters['audit_status']);
        }
    }
}
