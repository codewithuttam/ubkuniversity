<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class AssetLocationModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function nameExists(int $branchID, string $name, ?int $excludeID = null): bool
    {
        $this->db->select('id');
        $this->db->from('asset_locations');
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
        $this->db->from('asset_locations');
        $this->db->where('fk_branchID', $branchID);
        if ($keyword !== '') {
            $this->db->like('name', $keyword);
        }
        $this->db->order_by('id', 'desc');
        $this->db->limit($perPage, $offset);
        return $this->db->get()->result_array();
    }

    public function countSearch(int $branchID, string $keyword): int
    {
        $this->db->select('id');
        $this->db->from('asset_locations');
        $this->db->where('fk_branchID', $branchID);
        if ($keyword !== '') {
            $this->db->like('name', $keyword);
        }
        return $this->db->get()->num_rows();
    }

    public function isInUse(int $branchID, int $locationID): bool
    {
        $this->db->select('id');
        $this->db->from('assets');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('location_id', $locationID);
        return $this->db->get()->num_rows() > 0;
    }
}
