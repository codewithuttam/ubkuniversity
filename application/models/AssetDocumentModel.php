<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class AssetDocumentModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function insert(array $data): int
    {
        $this->db->insert('asset_documents', $data);
        return (int) $this->db->insert_id();
    }

    public function listForAsset(int $branchID, int $assetID): array
    {
        $this->db->select('*');
        $this->db->from('asset_documents');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('asset_id', $assetID);
        $this->db->order_by('id', 'desc');
        return $this->db->get()->result_array();
    }
}
