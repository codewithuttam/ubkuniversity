<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelFeeTypeModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function nameExists(int $branchID, string $name, ?int $excludeID = null): bool
    {
        $this->db->select('id');
        $this->db->from('hostel_fee_types');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('LOWER(name)', strtolower($name));
        if ($excludeID !== null) {
            $this->db->where('id !=', $excludeID);
        }
        return $this->db->get()->num_rows() > 0;
    }

    public function findByName(int $branchID, string $name): ?array
    {
        $this->db->from('hostel_fee_types');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('LOWER(name)', strtolower($name));
        $this->db->limit(1);
        $row = $this->db->get()->row_array();
        return $row ?: null;
    }

    public function search(int $branchID, array $filters, int $offset, int $perPage): array
    {
        $this->applyFilters($branchID, $filters);
        $this->db->order_by('id', 'desc');
        $this->db->limit($perPage, $offset);
        return $this->db->get()->result_array();
    }

    public function countSearch(int $branchID, array $filters): int
    {
        $this->applyFilters($branchID, $filters);
        return $this->db->get()->num_rows();
    }

    public function listActive(int $branchID): array
    {
        $this->db->select('*');
        $this->db->from('hostel_fee_types');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('status', 'active');
        $this->db->order_by('name', 'ASC');
        return $this->db->get()->result_array();
    }

    private function applyFilters(int $branchID, array $filters): void
    {
        $this->db->select('*');
        $this->db->from('hostel_fee_types');
        $this->db->where('fk_branchID', $branchID);
        if (!empty($filters['category'])) {
            $this->db->where('category', $filters['category']);
        }
        if (!empty($filters['status'])) {
            $this->db->where('status', $filters['status']);
        }
    }
}
