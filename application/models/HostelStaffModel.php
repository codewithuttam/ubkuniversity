<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelStaffModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function staffBelongsToBranch(int $branchID, int $staffID): bool
    {
        $this->db->select('id');
        $this->db->from('staff');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('id', $staffID);
        return $this->db->get()->num_rows() > 0;
    }

    public function listByHostel(int $branchID, int $hostelID): array
    {
        $this->db->select('hostel_staff_assignments.*, staff.name, staff.surname');
        $this->db->from('hostel_staff_assignments');
        $this->db->join('staff', 'staff.id = hostel_staff_assignments.staff_id', 'left');
        $this->db->where('hostel_staff_assignments.fk_branchID', $branchID);
        $this->db->where('hostel_staff_assignments.hostel_id', $hostelID);
        $this->db->where('hostel_staff_assignments.status', 'active');
        return $this->db->get()->result_array();
    }

    public function search(int $branchID, array $filters, int $offset, int $perPage): array
    {
        $this->applyFilters($branchID, $filters);
        $this->db->order_by('hostel_staff_assignments.id', 'desc');
        $this->db->limit($perPage, $offset);
        return $this->db->get()->result_array();
    }

    public function countSearch(int $branchID, array $filters): int
    {
        $this->applyFilters($branchID, $filters);
        return $this->db->get()->num_rows();
    }

    private function applyFilters(int $branchID, array $filters): void
    {
        $this->db->select('hostel_staff_assignments.*, staff.name, staff.surname, hostels.name as hostel_name, hostel_buildings.name as building_name');
        $this->db->from('hostel_staff_assignments');
        $this->db->join('staff', 'staff.id = hostel_staff_assignments.staff_id', 'left');
        $this->db->join('hostels', 'hostels.id = hostel_staff_assignments.hostel_id', 'left');
        $this->db->join('hostel_buildings', 'hostel_buildings.id = hostel_staff_assignments.building_id', 'left');
        $this->db->where('hostel_staff_assignments.fk_branchID', $branchID);
        if (!empty($filters['hostel_id'])) {
            $this->db->where('hostel_staff_assignments.hostel_id', (int) $filters['hostel_id']);
        }
        if (!empty($filters['building_id'])) {
            $this->db->where('hostel_staff_assignments.building_id', (int) $filters['building_id']);
        }
        if (!empty($filters['role'])) {
            $this->db->where('hostel_staff_assignments.role', $filters['role']);
        }
        if (!empty($filters['status'])) {
            $this->db->where('hostel_staff_assignments.status', $filters['status']);
        }
        if (!empty($filters['keyword'])) {
            $this->db->group_start();
            $this->db->like('staff.name', $filters['keyword']);
            $this->db->or_like('staff.surname', $filters['keyword']);
            $this->db->group_end();
        }
    }
}
