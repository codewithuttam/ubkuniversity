<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class AssetAuditModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function insertAudit(array $data): int
    {
        $this->db->insert('asset_audits', $data);
        return (int) $this->db->insert_id();
    }

    public function updateAudit(int $id, array $data): void
    {
        $this->db->where('id', $id);
        $this->db->update('asset_audits', $data);
    }

    public function itemExists(int $auditID, int $assetID): bool
    {
        $this->db->select('id');
        $this->db->from('asset_audit_items');
        $this->db->where('audit_id', $auditID);
        $this->db->where('asset_id', $assetID);
        return $this->db->get()->num_rows() > 0;
    }

    public function upsertItem(array $data): int
    {
        $auditID = (int) $data['audit_id'];
        $assetID = (int) $data['asset_id'];

        if ($this->itemExists($auditID, $assetID)) {
            unset($data['fk_branchID'], $data['audit_id'], $data['asset_id']);
            $this->db->where('audit_id', $auditID);
            $this->db->where('asset_id', $assetID);
            $this->db->update('asset_audit_items', $data);
            return 0;
        }
        $this->db->insert('asset_audit_items', $data);
        return (int) $this->db->insert_id();
    }

    public function itemsForAudit(int $branchID, int $auditID): array
    {
        $this->db->select('asset_audit_items.*, assets.asset_code, assets.asset_name');
        $this->db->from('asset_audit_items');
        $this->db->join('assets', 'assets.id = asset_audit_items.asset_id', 'left');
        $this->db->where('asset_audit_items.fk_branchID', $branchID);
        $this->db->where('asset_audit_items.audit_id', $auditID);
        return $this->db->get()->result_array();
    }

    public function search(int $branchID, int $offset, int $perPage): array
    {
        $this->db->select('*');
        $this->db->from('asset_audits');
        $this->db->where('fk_branchID', $branchID);
        $this->db->order_by('id', 'desc');
        $this->db->limit($perPage, $offset);
        return $this->db->get()->result_array();
    }

    public function countAll(int $branchID): int
    {
        $this->db->select('id');
        $this->db->from('asset_audits');
        $this->db->where('fk_branchID', $branchID);
        return $this->db->get()->num_rows();
    }
}
