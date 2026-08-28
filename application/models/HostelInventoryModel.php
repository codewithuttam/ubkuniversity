<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelInventoryModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function issuedQuantityForItem(int $branchID, int $itemID): int
    {
        $this->db->select_sum('quantity');
        $this->db->from('hostel_inventory_assignments');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('item_id', $itemID);
        $this->db->where('status', 'issued');
        $row = $this->db->get()->row_array();
        return (int) ($row['quantity'] ?? 0);
    }

    public function pendingForAllocation(int $branchID, int $allocationID): array
    {
        $this->db->select('hostel_inventory_assignments.*, hostel_inventory_items.name as item_name');
        $this->db->from('hostel_inventory_assignments');
        $this->db->join('hostel_inventory_items', 'hostel_inventory_items.id = hostel_inventory_assignments.item_id', 'left');
        $this->db->where('hostel_inventory_assignments.fk_branchID', $branchID);
        $this->db->where('hostel_inventory_assignments.allocation_id', $allocationID);
        $this->db->where('hostel_inventory_assignments.status', 'issued');
        return $this->db->get()->result_array();
    }

    public function search(int $branchID, array $filters, int $offset, int $perPage): array
    {
        $this->applyFilters($branchID, $filters);
        $this->db->order_by('hostel_inventory_assignments.id', 'desc');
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
        $this->db->select('hostel_inventory_assignments.*, hostel_inventory_items.name as item_name');
        $this->db->from('hostel_inventory_assignments');
        $this->db->join('hostel_inventory_items', 'hostel_inventory_items.id = hostel_inventory_assignments.item_id', 'left');
        $this->db->where('hostel_inventory_assignments.fk_branchID', $branchID);
        if (!empty($filters['room_id'])) {
            $this->db->where('hostel_inventory_assignments.room_id', (int) $filters['room_id']);
        }
        if (!empty($filters['student_id'])) {
            $this->db->where('hostel_inventory_assignments.student_id', (int) $filters['student_id']);
        }
        if (!empty($filters['status'])) {
            $this->db->where('hostel_inventory_assignments.status', $filters['status']);
        }
    }
}
