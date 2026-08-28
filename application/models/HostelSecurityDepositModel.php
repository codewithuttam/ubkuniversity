<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelSecurityDepositModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function findByAllocation(int $branchID, int $allocationID): ?array
    {
        $this->db->select('*');
        $this->db->from('hostel_security_deposits');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('allocation_id', $allocationID);
        $query = $this->db->get();
        return $query->num_rows() > 0 ? $query->row_array() : null;
    }

    public function insertDeposit(array $data): int
    {
        $this->db->insert('hostel_security_deposits', $data);
        return (int) $this->db->insert_id();
    }

    public function applyTransaction(int $depositID, string $type, float $amount, string $status): void
    {
        if ($type === 'deduction') {
            $this->db->set('total_deducted', 'total_deducted + ' . (float) $amount, false);
        } elseif ($type === 'refund') {
            $this->db->set('total_refunded', 'total_refunded + ' . (float) $amount, false);
        } elseif ($type === 'receipt') {
            $this->db->set('original_amount', 'original_amount + ' . (float) $amount, false);
        }
        $this->db->set('status', $status);
        $this->db->where('id', $depositID);
        $this->db->update('hostel_security_deposits');
    }

    public function search(int $branchID, array $filters, int $offset, int $perPage): array
    {
        $this->applyFilters($branchID, $filters);
        $this->db->order_by('hostel_security_deposits.id', 'desc');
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
        $this->db->select('hostel_security_deposits.*, students.firstname, students.lastname, students.admission_no');
        $this->db->from('hostel_security_deposits');
        $this->db->join('students', 'students.id = hostel_security_deposits.student_id', 'left');
        $this->db->where('hostel_security_deposits.fk_branchID', $branchID);
        if (!empty($filters['student_id'])) {
            $this->db->where('hostel_security_deposits.student_id', (int) $filters['student_id']);
        }
        if (!empty($filters['status'])) {
            $this->db->where('hostel_security_deposits.status', $filters['status']);
        }
    }
}
