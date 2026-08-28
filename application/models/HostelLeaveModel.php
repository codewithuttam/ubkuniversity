<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelLeaveModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function search(int $branchID, array $filters, int $offset, int $perPage): array
    {
        $this->applyFilters($branchID, $filters);
        $this->db->order_by('hostel_leaves.id', 'desc');
        $this->db->limit($perPage, $offset);
        return $this->db->get()->result_array();
    }

    public function countSearch(int $branchID, array $filters): int
    {
        $this->applyFilters($branchID, $filters);
        return $this->db->get()->num_rows();
    }

    /**
     * Approved leaves whose expected_return has passed and no
     * actual_return has been recorded yet - used to flag/mark overdue.
     */
    public function findOverdue(int $branchID): array
    {
        $this->db->select('*');
        $this->db->from('hostel_leaves');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('status', 'approved');
        $this->db->where('expected_return <', date('Y-m-d H:i:s'));
        $this->db->where('actual_return', null);
        return $this->db->get()->result_array();
    }

    private function applyFilters(int $branchID, array $filters): void
    {
        $this->db->select('hostel_leaves.*, students.firstname, students.lastname, hostel_leave_types.name as leave_type_name');
        $this->db->from('hostel_leaves');
        $this->db->join('students', 'students.id = hostel_leaves.student_id', 'left');
        $this->db->join('hostel_leave_types', 'hostel_leave_types.id = hostel_leaves.leave_type_id', 'left');
        $this->db->where('hostel_leaves.fk_branchID', $branchID);
        if (!empty($filters['student_id'])) {
            $this->db->where('hostel_leaves.student_id', (int) $filters['student_id']);
        }
        if (!empty($filters['status'])) {
            $this->db->where('hostel_leaves.status', $filters['status']);
        }
    }
}
