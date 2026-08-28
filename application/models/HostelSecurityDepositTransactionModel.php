<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelSecurityDepositTransactionModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function insertTransaction(array $data): int
    {
        $this->db->insert('hostel_security_deposit_transactions', $data);
        return (int) $this->db->insert_id();
    }

    public function listForDeposit(int $branchID, int $depositID): array
    {
        $this->db->select('*');
        $this->db->from('hostel_security_deposit_transactions');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('deposit_id', $depositID);
        $this->db->order_by('id', 'asc');
        return $this->db->get()->result_array();
    }
}
