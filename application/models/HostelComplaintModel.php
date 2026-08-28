<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelComplaintModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function search(int $branchID, array $filters, int $offset, int $perPage): array
    {
        $this->applyFilters($branchID, $filters);
        $this->db->order_by('hostel_complaints.id', 'desc');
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
        $this->db->select('*');
        $this->db->from('hostel_complaints');
        $this->db->where('fk_branchID', $branchID);
        if (!empty($filters['hostel_id'])) {
            $this->db->where('hostel_id', (int) $filters['hostel_id']);
        }
        if (!empty($filters['status'])) {
            $this->db->where('status', $filters['status']);
        }
        if (!empty($filters['category'])) {
            $this->db->where('category', $filters['category']);
        }
    }
}
