<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelBedModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function bedNumberExists(int $branchID, int $roomID, string $bedNumber, ?int $excludeID = null): bool
    {
        $this->db->select('id');
        $this->db->from('hostel_beds');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('room_id', $roomID);
        $this->db->where('LOWER(bed_number)', strtolower($bedNumber));
        if ($excludeID !== null) {
            $this->db->where('id !=', $excludeID);
        }
        return $this->db->get()->num_rows() > 0;
    }

    public function countBedsForRoom(int $branchID, int $roomID): int
    {
        $this->db->select('id');
        $this->db->from('hostel_beds');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('room_id', $roomID);
        return $this->db->get()->num_rows();
    }

    public function search(int $branchID, array $filters, int $offset, int $perPage): array
    {
        $this->applyFilters($branchID, $filters);
        $this->db->order_by('hostel_beds.id', 'desc');
        $this->db->limit($perPage, $offset);
        return $this->db->get()->result_array();
    }

    public function countSearch(int $branchID, array $filters): int
    {
        $this->applyFilters($branchID, $filters);
        return $this->db->get()->num_rows();
    }

    public function listByRoom(int $branchID, int $roomID): array
    {
        $this->db->select('*');
        $this->db->from('hostel_beds');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('room_id', $roomID);
        $this->db->order_by('bed_number', 'ASC');
        return $this->db->get()->result_array();
    }

    public function listAvailableByRoom(int $branchID, int $roomID): array
    {
        $this->db->select('id as value, bed_number as label');
        $this->db->from('hostel_beds');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('room_id', $roomID);
        $this->db->where('status', 'available');
        $this->db->order_by('bed_number', 'ASC');
        return $this->db->get()->result_array();
    }

    private function applyFilters(int $branchID, array $filters): void
    {
        $this->db->select('hostel_beds.*, hostel_rooms.room_number, hostel_floors.name as floor_name, hostel_buildings.name as building_name, hostels.name as hostel_name');
        $this->db->from('hostel_beds');
        $this->db->join('hostel_rooms', 'hostel_rooms.id = hostel_beds.room_id', 'left');
        $this->db->join('hostel_floors', 'hostel_floors.id = hostel_beds.floor_id', 'left');
        $this->db->join('hostel_buildings', 'hostel_buildings.id = hostel_beds.building_id', 'left');
        $this->db->join('hostels', 'hostels.id = hostel_beds.hostel_id', 'left');
        $this->db->where('hostel_beds.fk_branchID', $branchID);
        if (!empty($filters['hostel_id'])) {
            $this->db->where('hostel_beds.hostel_id', (int) $filters['hostel_id']);
        }
        if (!empty($filters['building_id'])) {
            $this->db->where('hostel_beds.building_id', (int) $filters['building_id']);
        }
        if (!empty($filters['room_id'])) {
            $this->db->where('hostel_beds.room_id', (int) $filters['room_id']);
        }
        if (!empty($filters['status'])) {
            $this->db->where('hostel_beds.status', $filters['status']);
        }
    }
}
