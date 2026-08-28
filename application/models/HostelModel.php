<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function nameExists(int $branchID, string $name, ?int $excludeID = null): bool
    {
        $this->db->select('id');
        $this->db->from('hostels');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('LOWER(name)', strtolower($name));
        if ($excludeID !== null) {
            $this->db->where('id !=', $excludeID);
        }
        return $this->db->get()->num_rows() > 0;
    }

    public function search(int $branchID, string $keyword, int $offset, int $perPage): array
    {
        $this->applyFilters($branchID, $keyword);
        $this->db->order_by('id', 'desc');
        $this->db->limit($perPage, $offset);
        return $this->db->get()->result_array();
    }

    public function countSearch(int $branchID, string $keyword): int
    {
        $this->applyFilters($branchID, $keyword);
        return $this->db->get()->num_rows();
    }

    public function hasBuildings(int $branchID, int $hostelID): bool
    {
        $this->db->select('id');
        $this->db->from('hostel_buildings');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('hostel_id', $hostelID);
        return $this->db->get()->num_rows() > 0;
    }

    public function listActive(int $branchID): array
    {
        $this->db->select('id as value, name as label, gender');
        $this->db->from('hostels');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('status', 'active');
        $this->db->order_by('name', 'ASC');
        return $this->db->get()->result_array();
    }

    private function applyFilters(int $branchID, string $keyword): void
    {
        $this->db->select('*');
        $this->db->from('hostels');
        $this->db->where('fk_branchID', $branchID);
        if ($keyword !== '') {
            $this->db->group_start();
            $this->db->like('name', $keyword);
            $this->db->or_like('code', $keyword);
            $this->db->group_end();
        }
    }
}
