<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelOutpassModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function search(int $branchID, array $filters, int $offset, int $perPage): array
    {
        $this->applyFilters($branchID, $filters);
        $this->db->order_by('hostel_outpasses.id', 'desc');
        $this->db->limit($perPage, $offset);
        return $this->db->get()->result_array();
    }

    public function countSearch(int $branchID, array $filters): int
    {
        $this->applyFilters($branchID, $filters);
        return $this->db->get()->num_rows();
    }

    public function findOverdue(int $branchID): array
    {
        $this->db->select('*');
        $this->db->from('hostel_outpasses');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('status', 'approved');
        $this->db->where('expected_return <', date('Y-m-d H:i:s'));
        $this->db->where('actual_return', null);
        return $this->db->get()->result_array();
    }

    private function applyFilters(int $branchID, array $filters): void
    {
        $this->db->select('hostel_outpasses.*, students.firstname, students.lastname');
        $this->db->from('hostel_outpasses');
        $this->db->join('students', 'students.id = hostel_outpasses.student_id', 'left');
        $this->db->where('hostel_outpasses.fk_branchID', $branchID);
        if (!empty($filters['student_id'])) {
            $this->db->where('hostel_outpasses.student_id', (int) $filters['student_id']);
        }
        if (!empty($filters['status'])) {
            $this->db->where('hostel_outpasses.status', $filters['status']);
        }
    }
}
