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
}
