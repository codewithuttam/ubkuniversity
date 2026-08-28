<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelAllocationModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function studentBelongsToBranch(int $branchID, int $studentID): bool
    {
        $this->db->select('id');
        $this->db->from('students');
        $this->db->where('created_by', $branchID);
        $this->db->where('id', $studentID);
        return $this->db->get()->num_rows() > 0;
    }

    public function activeAllocationForStudentSession(int $branchID, int $studentID, int $sessionID): ?array
    {
        $this->db->select('*');
        $this->db->from('hostel_allocations');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('student_id', $studentID);
        $this->db->where('session_id', $sessionID);
        $this->db->where('status', 'active');
        $query = $this->db->get();
        return $query->num_rows() > 0 ? $query->row_array() : null;
    }

    public function activeAllocationForBed(int $branchID, int $bedID): ?array
    {
        $this->db->select('*');
        $this->db->from('hostel_allocations');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('bed_id', $bedID);
        $this->db->where('status', 'active');
        $query = $this->db->get();
        return $query->num_rows() > 0 ? $query->row_array() : null;
    }

    public function insertAllocation(array $data): int
    {
        $this->db->insert('hostel_allocations', $data);
        return (int) $this->db->insert_id();
    }

    public function closeAllocation(int $allocationID, string $status, ?string $actualExitDate, string $remarks): void
    {
        $update = ['status' => $status, 'remarks' => $remarks];
        if ($actualExitDate !== null) {
            $update['actual_exit_date'] = $actualExitDate;
        }
        $this->db->where('id', $allocationID);
        $this->db->update('hostel_allocations', $update);
    }

    public function historyForStudent(int $branchID, int $studentID, ?int $sessionID = null): array
    {
        $this->db->select('hostel_allocations.*, hostels.name as hostel_name, hostel_buildings.name as building_name, hostel_floors.name as floor_name, hostel_rooms.room_number, hostel_beds.bed_number');
        $this->db->from('hostel_allocations');
        $this->db->join('hostels', 'hostels.id = hostel_allocations.hostel_id', 'left');
        $this->db->join('hostel_buildings', 'hostel_buildings.id = hostel_allocations.building_id', 'left');
        $this->db->join('hostel_floors', 'hostel_floors.id = hostel_allocations.floor_id', 'left');
        $this->db->join('hostel_rooms', 'hostel_rooms.id = hostel_allocations.room_id', 'left');
        $this->db->join('hostel_beds', 'hostel_beds.id = hostel_allocations.bed_id', 'left');
        $this->db->where('hostel_allocations.fk_branchID', $branchID);
        $this->db->where('hostel_allocations.student_id', $studentID);
        if ($sessionID !== null) {
            $this->db->where('hostel_allocations.session_id', $sessionID);
        }
        $this->db->order_by('hostel_allocations.allocation_date', 'desc');
        return $this->db->get()->result_array();
    }

    public function search(int $branchID, array $filters, int $offset, int $perPage): array
    {
        $this->applyFilters($branchID, $filters);
        $this->db->order_by('hostel_allocations.id', 'desc');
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
        $this->db->select('hostel_allocations.*, students.firstname, students.lastname, students.admission_no, hostels.name as hostel_name, hostel_rooms.room_number, hostel_beds.bed_number');
        $this->db->from('hostel_allocations');
        $this->db->join('students', 'students.id = hostel_allocations.student_id', 'left');
        $this->db->join('hostels', 'hostels.id = hostel_allocations.hostel_id', 'left');
        $this->db->join('hostel_rooms', 'hostel_rooms.id = hostel_allocations.room_id', 'left');
        $this->db->join('hostel_beds', 'hostel_beds.id = hostel_allocations.bed_id', 'left');
        $this->db->where('hostel_allocations.fk_branchID', $branchID);
        if (!empty($filters['student_id'])) {
            $this->db->where('hostel_allocations.student_id', (int) $filters['student_id']);
        }
        if (!empty($filters['session_id'])) {
            $this->db->where('hostel_allocations.session_id', (int) $filters['session_id']);
        }
        if (!empty($filters['hostel_id'])) {
            $this->db->where('hostel_allocations.hostel_id', (int) $filters['hostel_id']);
        }
        if (!empty($filters['status'])) {
            $this->db->where('hostel_allocations.status', $filters['status']);
        }
    }
}
