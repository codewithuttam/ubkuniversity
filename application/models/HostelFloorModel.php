<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelFloorModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function nameExists(int $branchID, int $buildingID, string $name, ?int $excludeID = null): bool
    {
        $this->db->select('id');
        $this->db->from('hostel_floors');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('building_id', $buildingID);
        $this->db->where('LOWER(name)', strtolower($name));
        if ($excludeID !== null) {
            $this->db->where('id !=', $excludeID);
        }
        return $this->db->get()->num_rows() > 0;
    }

    public function search(int $branchID, ?int $buildingID, string $keyword, int $offset, int $perPage): array
    {
        $this->applyFilters($branchID, $buildingID, $keyword);
        $this->db->order_by('hostel_floors.floor_number', 'asc');
        $this->db->limit($perPage, $offset);
        return $this->db->get()->result_array();
    }

    public function countSearch(int $branchID, ?int $buildingID, string $keyword): int
    {
        $this->applyFilters($branchID, $buildingID, $keyword);
        return $this->db->get()->num_rows();
    }

    public function hasRooms(int $branchID, int $floorID): bool
    {
        $this->db->select('id');
        $this->db->from('hostel_rooms');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('floor_id', $floorID);
        return $this->db->get()->num_rows() > 0;
    }

    public function listByBuilding(int $branchID, ?int $buildingID): array
    {
        $this->db->select('id as value, name as label');
        $this->db->from('hostel_floors');
        $this->db->where('fk_branchID', $branchID);
        if ($buildingID !== null) {
            $this->db->where('building_id', $buildingID);
        }
        $this->db->where('status', 'active');
        $this->db->order_by('floor_number', 'ASC');
        return $this->db->get()->result_array();
    }

    private function applyFilters(int $branchID, ?int $buildingID, string $keyword): void
    {
        $this->db->select('hostel_floors.*, hostel_buildings.name as building_name');
        $this->db->from('hostel_floors');
        $this->db->join('hostel_buildings', 'hostel_buildings.id = hostel_floors.building_id', 'left');
        $this->db->where('hostel_floors.fk_branchID', $branchID);
        if ($buildingID !== null) {
            $this->db->where('hostel_floors.building_id', $buildingID);
        }
        if ($keyword !== '') {
            $this->db->like('hostel_floors.name', $keyword);
        }
    }
}
