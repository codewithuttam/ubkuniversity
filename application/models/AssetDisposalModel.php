<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class AssetDisposalModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function isDisposed(int $branchID, int $assetID): bool
    {
        $this->db->select('id');
        $this->db->from('asset_disposals');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('asset_id', $assetID);
        return $this->db->get()->num_rows() > 0;
    }

    public function insert(array $data): int
    {
        $this->db->insert('asset_disposals', $data);
        return (int) $this->db->insert_id();
    }

    public function setVoucher(int $id, int $voucherID): void
    {
        $this->db->where('id', $id);
        $this->db->update('asset_disposals', ['voucher_id' => $voucherID]);
    }

    public function report(int $branchID, int $offset, int $perPage): array
    {
        $this->db->select('asset_disposals.*, assets.asset_code, assets.asset_name, assets.purchase_price, assets.current_value');
        $this->db->from('asset_disposals');
        $this->db->join('assets', 'assets.id = asset_disposals.asset_id', 'left');
        $this->db->where('asset_disposals.fk_branchID', $branchID);
        $this->db->order_by('asset_disposals.id', 'desc');
        $this->db->limit($perPage, $offset);
        return $this->db->get()->result_array();
    }

    public function countAll(int $branchID): int
    {
        $this->db->select('id');
        $this->db->from('asset_disposals');
        $this->db->where('fk_branchID', $branchID);
        return $this->db->get()->num_rows();
    }
}
