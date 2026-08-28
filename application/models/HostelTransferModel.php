<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelTransferModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function insertTransfer(array $data): int
    {
        $this->db->insert('hostel_transfers', $data);
        return (int) $this->db->insert_id();
    }

    public function listForStudent(int $branchID, int $studentID): array
    {
        $this->db->select('*');
        $this->db->from('hostel_transfers');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('student_id', $studentID);
        $this->db->order_by('transfer_date', 'desc');
        return $this->db->get()->result_array();
    }
}
