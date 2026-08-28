<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelSettlementModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function findByExit(int $branchID, int $exitID): ?array
    {
        $this->db->select('*');
        $this->db->from('hostel_settlements');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('exit_id', $exitID);
        $query = $this->db->get();
        return $query->num_rows() > 0 ? $query->row_array() : null;
    }

    public function insertSettlement(array $data): int
    {
        $this->db->insert('hostel_settlements', $data);
        return (int) $this->db->insert_id();
    }

    public function updateSettlement(int $id, array $data): void
    {
        $this->db->where('id', $id);
        $this->db->update('hostel_settlements', $data);
    }

    public function search(int $branchID, array $filters, int $offset, int $perPage): array
    {
        $this->applyFilters($branchID, $filters);
        $this->db->order_by('hostel_settlements.id', 'desc');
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
        $this->db->select('hostel_settlements.*, students.firstname, students.lastname, students.admission_no');
        $this->db->from('hostel_settlements');
        $this->db->join('students', 'students.id = hostel_settlements.student_id', 'left');
        $this->db->where('hostel_settlements.fk_branchID', $branchID);
        if (!empty($filters['student_id'])) {
            $this->db->where('hostel_settlements.student_id', (int) $filters['student_id']);
        }
        if (!empty($filters['status'])) {
            $this->db->where('hostel_settlements.status', $filters['status']);
        }
    }
}
