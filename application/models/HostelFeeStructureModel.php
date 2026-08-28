<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelFeeStructureModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    /**
     * Picks the single best-matching active rate for a fee type/session as
     * of a given date: an exact hostel+room_type match outranks a
     * hostel-only match, which outranks a "applies to all hostels" match;
     * ties broken by the most recent effective_from that is still <= asOf.
     */
    public function resolveApplicable(int $branchID, int $feeTypeID, int $sessionID, int $hostelID, ?string $roomType, string $asOfDate): ?array
    {
        $this->db->select('*, (
            (CASE WHEN hostel_id = ' . (int) $hostelID . ' THEN 2 WHEN hostel_id IS NULL THEN 0 ELSE -1 END) +
            (CASE WHEN room_type = ' . $this->db->escape((string) $roomType) . ' THEN 1 WHEN room_type IS NULL THEN 0 ELSE -1 END)
        ) as specificity', false);
        $this->db->from('hostel_fee_structures');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('fee_type_id', $feeTypeID);
        $this->db->where('session_id', $sessionID);
        $this->db->where('status', 'active');
        $this->db->where('effective_from <=', $asOfDate);
        $this->db->group_start();
        $this->db->where('hostel_id', $hostelID);
        $this->db->or_where('hostel_id', null);
        $this->db->group_end();
        $this->db->having('specificity >=', 0);
        $this->db->order_by('specificity', 'desc');
        $this->db->order_by('effective_from', 'desc');
        $this->db->limit(1);
        $query = $this->db->get();
        return $query->num_rows() > 0 ? $query->row_array() : null;
    }

    public function search(int $branchID, array $filters, int $offset, int $perPage): array
    {
        $this->applyFilters($branchID, $filters);
        $this->db->order_by('hostel_fee_structures.id', 'desc');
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
        $this->db->select('hostel_fee_structures.*, hostel_fee_types.name as fee_type_name, hostel_fee_types.category');
        $this->db->from('hostel_fee_structures');
        $this->db->join('hostel_fee_types', 'hostel_fee_types.id = hostel_fee_structures.fee_type_id', 'left');
        $this->db->where('hostel_fee_structures.fk_branchID', $branchID);
        if (!empty($filters['fee_type_id'])) {
            $this->db->where('hostel_fee_structures.fee_type_id', (int) $filters['fee_type_id']);
        }
        if (!empty($filters['session_id'])) {
            $this->db->where('hostel_fee_structures.session_id', (int) $filters['session_id']);
        }
        if (!empty($filters['hostel_id'])) {
            $this->db->where('hostel_fee_structures.hostel_id', (int) $filters['hostel_id']);
        }
    }
}
