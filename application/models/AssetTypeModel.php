<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class AssetTypeModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function nameExists(int $branchID, int $categoryID, string $name, ?int $excludeID = null): bool
    {
        $this->db->select('id');
        $this->db->from('asset_types');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('category_id', $categoryID);
        $this->db->where('LOWER(name)', strtolower($name));
        if ($excludeID !== null) {
            $this->db->where('id !=', $excludeID);
        }
        return $this->db->get()->num_rows() > 0;
    }

    public function search(int $branchID, ?int $categoryID, string $keyword, int $offset, int $perPage)
    {
        $this->applyFilters($branchID, $categoryID, $keyword);
        $this->db->order_by('asset_types.id', 'desc');
        $this->db->limit($perPage, $offset);
        return $this->db->get()->result_array();
    }

    public function countSearch(int $branchID, ?int $categoryID, string $keyword): int
    {
        $this->applyFilters($branchID, $categoryID, $keyword);
        return $this->db->get()->num_rows();
    }

    public function hasAssets(int $branchID, int $typeID): bool
    {
        $this->db->select('id');
        $this->db->from('assets');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('asset_type_id', $typeID);
        return $this->db->get()->num_rows() > 0;
    }

    public function listByCategory(int $branchID, int $categoryID): array
    {
        $this->db->select('id as value, name as label');
        $this->db->from('asset_types');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('category_id', $categoryID);
        $this->db->where('status', 'active');
        $this->db->order_by('name', 'ASC');
        return $this->db->get()->result_array();
    }

    private function applyFilters(int $branchID, ?int $categoryID, string $keyword): void
    {
        $this->db->select('asset_types.*, asset_categories.name as category_name');
        $this->db->from('asset_types');
        $this->db->join('asset_categories', 'asset_categories.id = asset_types.category_id', 'left');
        $this->db->where('asset_types.fk_branchID', $branchID);
        if ($categoryID !== null) {
            $this->db->where('asset_types.category_id', $categoryID);
        }
        if ($keyword !== '') {
            $this->db->group_start();
            $this->db->like('asset_types.name', $keyword);
            $this->db->or_like('asset_types.code', $keyword);
            $this->db->group_end();
        }
    }
}
