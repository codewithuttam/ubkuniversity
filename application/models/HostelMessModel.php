<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelMessModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function activeEnrollmentForAllocation(int $branchID, int $allocationID): ?array
    {
        $this->db->select('*');
        $this->db->from('hostel_mess_enrollments');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('allocation_id', $allocationID);
        $this->db->where('status', 'active');
        $query = $this->db->get();
        return $query->num_rows() > 0 ? $query->row_array() : null;
    }

    public function listForStudent(int $branchID, int $studentID): array
    {
        $this->db->select('hostel_mess_enrollments.*, hostel_mess.name as mess_name, hostel_mess_plans.name as plan_name');
        $this->db->from('hostel_mess_enrollments');
        $this->db->join('hostel_mess', 'hostel_mess.id = hostel_mess_enrollments.mess_id', 'left');
        $this->db->join('hostel_mess_plans', 'hostel_mess_plans.id = hostel_mess_enrollments.plan_id', 'left');
        $this->db->where('hostel_mess_enrollments.fk_branchID', $branchID);
        $this->db->where('hostel_mess_enrollments.student_id', $studentID);
        $this->db->order_by('hostel_mess_enrollments.start_date', 'desc');
        return $this->db->get()->result_array();
    }
}
