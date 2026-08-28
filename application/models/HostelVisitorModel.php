<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelVisitorModel extends CI_Model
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

    public function listForStudent(int $branchID, int $studentID): array
    {
        $this->db->select('*');
        $this->db->from('hostel_visitors');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('student_id', $studentID);
        $this->db->order_by('visit_date', 'desc');
        return $this->db->get()->result_array();
    }

    public function search(int $branchID, array $filters, int $offset, int $perPage): array
    {
        $this->applyFilters($branchID, $filters);
        $this->db->order_by('hostel_visitors.id', 'desc');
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
        $this->db->select('hostel_visitors.*, students.firstname, students.lastname');
        $this->db->from('hostel_visitors');
        $this->db->join('students', 'students.id = hostel_visitors.student_id', 'left');
        $this->db->where('hostel_visitors.fk_branchID', $branchID);
        if (!empty($filters['student_id'])) {
            $this->db->where('hostel_visitors.student_id', (int) $filters['student_id']);
        }
    }
}
