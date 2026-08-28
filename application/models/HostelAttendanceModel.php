<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelAttendanceModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function findForAllocationDate(int $branchID, int $allocationID, string $date): ?array
    {
        $this->db->select('*');
        $this->db->from('hostel_attendance');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('allocation_id', $allocationID);
        $this->db->where('attendance_date', $date);
        $query = $this->db->get();
        return $query->num_rows() > 0 ? $query->row_array() : null;
    }

    public function insertAttendance(array $data): int
    {
        $this->db->insert('hostel_attendance', $data);
        return (int) $this->db->insert_id();
    }

    public function updateAttendance(int $id, string $status, ?string $remarks, int $markedBy): void
    {
        $this->db->where('id', $id);
        $this->db->update('hostel_attendance', ['status' => $status, 'remarks' => $remarks, 'marked_by' => $markedBy]);
    }

    public function search(int $branchID, array $filters, int $offset, int $perPage): array
    {
        $this->applyFilters($branchID, $filters);
        $this->db->order_by('hostel_attendance.attendance_date', 'desc');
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
        $this->db->select('hostel_attendance.*, students.firstname, students.lastname');
        $this->db->from('hostel_attendance');
        $this->db->join('students', 'students.id = hostel_attendance.student_id', 'left');
        $this->db->where('hostel_attendance.fk_branchID', $branchID);
        if (!empty($filters['student_id'])) {
            $this->db->where('hostel_attendance.student_id', (int) $filters['student_id']);
        }
        if (!empty($filters['room_id'])) {
            $this->db->where('hostel_attendance.room_id', (int) $filters['room_id']);
        }
        if (!empty($filters['attendance_date'])) {
            $this->db->where('hostel_attendance.attendance_date', $filters['attendance_date']);
        }
        if (!empty($filters['status'])) {
            $this->db->where('hostel_attendance.status', $filters['status']);
        }
    }
}
