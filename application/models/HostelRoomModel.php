<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelRoomModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function roomNumberExists(int $branchID, int $buildingID, string $roomNumber, ?int $excludeID = null): bool
    {
        $this->db->select('id');
        $this->db->from('hostel_rooms');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('building_id', $buildingID);
        $this->db->where('LOWER(room_number)', strtolower($roomNumber));
        if ($excludeID !== null) {
            $this->db->where('id !=', $excludeID);
        }
        return $this->db->get()->num_rows() > 0;
    }

    public function search(int $branchID, array $filters, int $offset, int $perPage): array
    {
        $this->applyFilters($branchID, $filters);
        $this->db->order_by('hostel_rooms.id', 'desc');
        $this->db->limit($perPage, $offset);
        return $this->db->get()->result_array();
    }

    public function countSearch(int $branchID, array $filters): int
    {
        $this->applyFilters($branchID, $filters);
        return $this->db->get()->num_rows();
    }

    public function hasBeds(int $branchID, int $roomID): bool
    {
        $this->db->select('id');
        $this->db->from('hostel_beds');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('room_id', $roomID);
        return $this->db->get()->num_rows() > 0;
    }

    public function listByFloor(int $branchID, ?int $floorID): array
    {
        $this->db->select('id as value, room_number as label, capacity, occupancy');
        $this->db->from('hostel_rooms');
        $this->db->where('fk_branchID', $branchID);
        if ($floorID !== null) {
            $this->db->where('floor_id', $floorID);
        }
        $this->db->where('status', 'active');
        $this->db->order_by('room_number', 'ASC');
        return $this->db->get()->result_array();
    }

    /**
     * Atomically adjusts the denormalized occupancy counter and clamps it
     * within [0, capacity] so a race between two allocation requests can
     * never push it out of bounds.
     */
    public function adjustOccupancy(int $roomID, int $delta): void
    {
        if ($delta > 0) {
            $this->db->set('occupancy', 'LEAST(occupancy + ' . (int) $delta . ', capacity)', false);
        } else {
            $this->db->set('occupancy', 'GREATEST(occupancy + (' . (int) $delta . '), 0)', false);
        }
        $this->db->where('id', $roomID);
        $this->db->update('hostel_rooms');
    }

    private function applyFilters(int $branchID, array $filters): void
    {
        $this->db->select('hostel_rooms.*, hostel_floors.name as floor_name, hostel_buildings.name as building_name, hostels.name as hostel_name');
        $this->db->from('hostel_rooms');
        $this->db->join('hostel_floors', 'hostel_floors.id = hostel_rooms.floor_id', 'left');
        $this->db->join('hostel_buildings', 'hostel_buildings.id = hostel_rooms.building_id', 'left');
        $this->db->join('hostels', 'hostels.id = hostel_rooms.hostel_id', 'left');
        $this->db->where('hostel_rooms.fk_branchID', $branchID);
        if (!empty($filters['hostel_id'])) {
            $this->db->where('hostel_rooms.hostel_id', (int) $filters['hostel_id']);
        }
        if (!empty($filters['building_id'])) {
            $this->db->where('hostel_rooms.building_id', (int) $filters['building_id']);
        }
        if (!empty($filters['floor_id'])) {
            $this->db->where('hostel_rooms.floor_id', (int) $filters['floor_id']);
        }
        if (!empty($filters['room_type'])) {
            $this->db->where('hostel_rooms.room_type', $filters['room_type']);
        }
        if (!empty($filters['status'])) {
            $this->db->where('hostel_rooms.status', $filters['status']);
        }
        if (!empty($filters['keyword'])) {
            $this->db->like('hostel_rooms.room_number', $filters['keyword']);
        }
    }
}
