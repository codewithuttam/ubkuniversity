<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelExitModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function insertExit(array $data): int
    {
        $this->db->insert('hostel_exits', $data);
        return (int) $this->db->insert_id();
    }

    public function listForStudent(int $branchID, int $studentID): array
    {
        $this->db->select('*');
        $this->db->from('hostel_exits');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('student_id', $studentID);
        $this->db->order_by('exit_date', 'desc');
        return $this->db->get()->result_array();
    }

    public function findByAllocation(int $branchID, int $allocationID): ?array
    {
        $this->db->select('*');
        $this->db->from('hostel_exits');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('allocation_id', $allocationID);
        $this->db->order_by('id', 'desc');
        $this->db->limit(1);
        $query = $this->db->get();
        return $query->num_rows() > 0 ? $query->row_array() : null;
    }
}
