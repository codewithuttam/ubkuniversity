<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class AssetCategoryModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function nameExists(int $branchID, string $name, ?int $excludeID = null): bool
    {
        $this->db->select('id');
        $this->db->from('asset_categories');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('LOWER(name)', strtolower($name));
        if ($excludeID !== null) {
            $this->db->where('id !=', $excludeID);
        }
        return $this->db->get()->num_rows() > 0;
    }

    public function search(int $branchID, string $keyword, int $offset, int $perPage)
    {
        $this->db->select('*');
        $this->db->from('asset_categories');
        $this->db->where('fk_branchID', $branchID);
        if ($keyword !== '') {
            $this->db->group_start();
            $this->db->like('name', $keyword);
            $this->db->or_like('code', $keyword);
            $this->db->group_end();
        }
        $this->db->order_by('id', 'desc');
        $this->db->limit($perPage, $offset);
        return $this->db->get()->result_array();
    }

    public function countSearch(int $branchID, string $keyword): int
    {
        $this->db->select('id');
        $this->db->from('asset_categories');
        $this->db->where('fk_branchID', $branchID);
        if ($keyword !== '') {
            $this->db->group_start();
            $this->db->like('name', $keyword);
            $this->db->or_like('code', $keyword);
            $this->db->group_end();
        }
        return $this->db->get()->num_rows();
    }

    public function hasTypes(int $branchID, int $categoryID): bool
    {
        $this->db->select('id');
        $this->db->from('asset_types');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('category_id', $categoryID);
        return $this->db->get()->num_rows() > 0;
    }

    public function hasAssets(int $branchID, int $categoryID): bool
    {
        $this->db->select('id');
        $this->db->from('assets');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('asset_category_id', $categoryID);
        return $this->db->get()->num_rows() > 0;
    }
}
