<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelApplicationModel extends CI_Model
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

    public function hasPendingApplication(int $branchID, int $studentID, int $sessionID): bool
    {
        $this->db->select('id');
        $this->db->from('hostel_applications');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('student_id', $studentID);
        $this->db->where('session_id', $sessionID);
        $this->db->where('status', 'pending');
        return $this->db->get()->num_rows() > 0;
    }

    public function search(int $branchID, array $filters, int $offset, int $perPage): array
    {
        $this->applyFilters($branchID, $filters);
        $this->db->order_by('hostel_applications.id', 'desc');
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
        $this->db->select('hostel_applications.*, students.firstname, students.lastname, students.admission_no');
        $this->db->from('hostel_applications');
        $this->db->join('students', 'students.id = hostel_applications.student_id', 'left');
        $this->db->where('hostel_applications.fk_branchID', $branchID);
        if (!empty($filters['student_id'])) {
            $this->db->where('hostel_applications.student_id', (int) $filters['student_id']);
        }
        if (!empty($filters['session_id'])) {
            $this->db->where('hostel_applications.session_id', (int) $filters['session_id']);
        }
        if (!empty($filters['status'])) {
            $this->db->where('hostel_applications.status', $filters['status']);
        }
    }
}
