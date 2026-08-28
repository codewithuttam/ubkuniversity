<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelInspectionModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function findByAllocation(int $branchID, int $allocationID): ?array
    {
        $this->db->select('*');
        $this->db->from('hostel_room_inspections');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('allocation_id', $allocationID);
        $this->db->order_by('id', 'desc');
        $this->db->limit(1);
        $query = $this->db->get();
        return $query->num_rows() > 0 ? $query->row_array() : null;
    }
}
