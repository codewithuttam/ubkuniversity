<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelBuildingModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function nameExists(int $branchID, int $hostelID, string $name, ?int $excludeID = null): bool
    {
        $this->db->select('id');
        $this->db->from('hostel_buildings');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('hostel_id', $hostelID);
        $this->db->where('LOWER(name)', strtolower($name));
        if ($excludeID !== null) {
            $this->db->where('id !=', $excludeID);
        }
        return $this->db->get()->num_rows() > 0;
    }

    public function search(int $branchID, ?int $hostelID, string $keyword, int $offset, int $perPage): array
    {
        $this->applyFilters($branchID, $hostelID, $keyword);
        $this->db->order_by('hostel_buildings.id', 'desc');
        $this->db->limit($perPage, $offset);
        return $this->db->get()->result_array();
    }

    public function countSearch(int $branchID, ?int $hostelID, string $keyword): int
    {
        $this->applyFilters($branchID, $hostelID, $keyword);
        return $this->db->get()->num_rows();
    }

    public function hasFloors(int $branchID, int $buildingID): bool
    {
        $this->db->select('id');
        $this->db->from('hostel_floors');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('building_id', $buildingID);
        return $this->db->get()->num_rows() > 0;
    }

    public function listByHostel(int $branchID, ?int $hostelID): array
    {
        $this->db->select('id as value, name as label');
        $this->db->from('hostel_buildings');
        $this->db->where('fk_branchID', $branchID);
        if ($hostelID !== null) {
            $this->db->where('hostel_id', $hostelID);
        }
        $this->db->where('status', 'active');
        $this->db->order_by('name', 'ASC');
        return $this->db->get()->result_array();
    }

    private function applyFilters(int $branchID, ?int $hostelID, string $keyword): void
    {
        $this->db->select('hostel_buildings.*, hostels.name as hostel_name');
        $this->db->from('hostel_buildings');
        $this->db->join('hostels', 'hostels.id = hostel_buildings.hostel_id', 'left');
        $this->db->where('hostel_buildings.fk_branchID', $branchID);
        if ($hostelID !== null) {
            $this->db->where('hostel_buildings.hostel_id', $hostelID);
        }
        if ($keyword !== '') {
            $this->db->group_start();
            $this->db->like('hostel_buildings.name', $keyword);
            $this->db->or_like('hostel_buildings.code', $keyword);
            $this->db->group_end();
        }
    }
}
