<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class AssetTransferModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function insertTransfer(array $data): int
    {
        $this->db->insert('asset_transfers', $data);
        return (int) $this->db->insert_id();
    }

    public function historyForAsset(int $branchID, int $assetID): array
    {
        $this->db->select('*');
        $this->db->from('asset_transfers');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('asset_id', $assetID);
        $this->db->order_by('id', 'desc');
        return $this->db->get()->result_array();
    }

    public function search(int $branchID, int $offset, int $perPage): array
    {
        $this->db->select('asset_transfers.*, assets.asset_code, assets.asset_name');
        $this->db->from('asset_transfers');
        $this->db->join('assets', 'assets.id = asset_transfers.asset_id', 'left');
        $this->db->where('asset_transfers.fk_branchID', $branchID);
        $this->db->order_by('asset_transfers.id', 'desc');
        $this->db->limit($perPage, $offset);
        return $this->db->get()->result_array();
    }

    public function countAll(int $branchID): int
    {
        $this->db->select('id');
        $this->db->from('asset_transfers');
        $this->db->where('fk_branchID', $branchID);
        return $this->db->get()->num_rows();
    }
}
