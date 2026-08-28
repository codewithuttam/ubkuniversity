<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class AssetDepreciationModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function existsForYear(int $branchID, int $assetID, int $financialYearID): bool
    {
        $this->db->select('id');
        $this->db->from('asset_depreciation');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('asset_id', $assetID);
        $this->db->where('financial_year_id', $financialYearID);
        return $this->db->get()->num_rows() > 0;
    }

    public function lastEntry(int $branchID, int $assetID): ?array
    {
        $this->db->select('*');
        $this->db->from('asset_depreciation');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('asset_id', $assetID);
        $this->db->order_by('depreciation_date', 'desc');
        $this->db->order_by('id', 'desc');
        $row = $this->db->get()->row_array();
        return $row ?: null;
    }

    public function insert(array $data): int
    {
        $this->db->insert('asset_depreciation', $data);
        return (int) $this->db->insert_id();
    }

    public function setVoucher(int $id, int $voucherID): void
    {
        $this->db->where('id', $id);
        $this->db->update('asset_depreciation', ['voucher_id' => $voucherID]);
    }

    public function report(int $branchID, array $filters, int $offset, int $perPage): array
    {
        $this->applyFilters($branchID, $filters);
        $this->db->order_by('asset_depreciation.id', 'desc');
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
        $this->db->select('asset_depreciation.*, assets.asset_code, assets.asset_name');
        $this->db->from('asset_depreciation');
        $this->db->join('assets', 'assets.id = asset_depreciation.asset_id', 'left');
        $this->db->where('asset_depreciation.fk_branchID', $branchID);

        if (!empty($filters['asset_id'])) {
            $this->db->where('asset_depreciation.asset_id', (int) $filters['asset_id']);
        }
        if (!empty($filters['financial_year_id'])) {
            $this->db->where('asset_depreciation.financial_year_id', (int) $filters['financial_year_id']);
        }
    }
}
