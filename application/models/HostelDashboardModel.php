<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelDashboardModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function counts(int $branchID): array
    {
        return [
            'total_hostels' => $this->countRows('hostels', $branchID),
            'total_buildings' => $this->countRows('hostel_buildings', $branchID),
            'total_floors' => $this->countRows('hostel_floors', $branchID),
            'total_rooms' => $this->countRows('hostel_rooms', $branchID),
            'total_beds' => $this->countRows('hostel_beds', $branchID),
        ];
    }

    public function bedStatusBreakdown(int $branchID): array
    {
        $this->db->select('status, COUNT(*) as total');
        $this->db->from('hostel_beds');
        $this->db->where('fk_branchID', $branchID);
        $this->db->group_by('status');
        $rows = $this->db->get()->result_array();

        $breakdown = ['available' => 0, 'occupied' => 0, 'reserved' => 0, 'maintenance' => 0, 'blocked' => 0];
        foreach ($rows as $row) {
            $breakdown[$row['status']] = (int) $row['total'];
        }
        return $breakdown;
    }

    public function allocationCounts(int $branchID, int $sessionID): array
    {
        $this->db->select('status, COUNT(*) as total');
        $this->db->from('hostel_allocations');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('session_id', $sessionID);
        $this->db->group_by('status');
        $rows = $this->db->get()->result_array();

        $counts = ['active' => 0, 'transferred' => 0, 'vacated' => 0, 'cancelled' => 0, 'completed' => 0];
        foreach ($rows as $row) {
            $counts[$row['status']] = (int) $row['total'];
        }
        return $counts;
    }

    public function newAllocationsSince(int $branchID, int $sessionID, string $sinceDate): int
    {
        $this->db->select('id');
        $this->db->from('hostel_allocations');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('session_id', $sessionID);
        $this->db->where('allocation_date >=', $sinceDate);
        return $this->db->get()->num_rows();
    }

    public function studentsOnLeaveCount(int $branchID): int
    {
        $this->db->select('id');
        $this->db->from('hostel_leaves');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('status', 'approved');
        $this->db->where('from_date <=', date('Y-m-d'));
        $this->db->where('to_date >=', date('Y-m-d'));
        return $this->db->get()->num_rows();
    }

    public function overdueStudentsCount(int $branchID): int
    {
        $this->db->select('id');
        $this->db->from('hostel_leaves');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('status', 'overdue');
        $leaves = $this->db->get()->num_rows();

        $this->db->select('id');
        $this->db->from('hostel_outpasses');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('status', 'overdue');
        $outpasses = $this->db->get()->num_rows();

        return $leaves + $outpasses;
    }

    public function feeCollection(int $branchID, int $sessionID): array
    {
        $this->db->select('hostel_fee_types.category, SUM(hostel_fee_transactions.paid_amount) as collected', false);
        $this->db->from('hostel_fee_transactions');
        $this->db->join('hostel_fee_types', 'hostel_fee_types.id = hostel_fee_transactions.fee_type_id', 'left');
        $this->db->where('hostel_fee_transactions.fk_branchID', $branchID);
        $this->db->where('hostel_fee_transactions.session_id', $sessionID);
        $this->db->group_by('hostel_fee_types.category');
        $rows = $this->db->get()->result_array();

        $collection = ['admission' => 0.0, 'recurring' => 0.0, 'mess' => 0.0, 'other' => 0.0];
        foreach ($rows as $row) {
            $collection[$row['category']] = (float) $row['collected'];
        }
        return $collection;
    }

    public function depositTotals(int $branchID, int $sessionID): array
    {
        $this->db->select('SUM(original_amount) as total_received, SUM(GREATEST(original_amount - total_deducted - total_refunded, 0)) as pending_refunds', false);
        $this->db->from('hostel_security_deposits');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('session_id', $sessionID);
        $row = $this->db->get()->row_array();

        return [
            'total_received' => (float) ($row['total_received'] ?? 0),
            'pending_refunds' => (float) ($row['pending_refunds'] ?? 0),
        ];
    }

    public function pendingApplicationsCount(int $branchID): int
    {
        $this->db->select('id');
        $this->db->from('hostel_applications');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('status', 'pending');
        return $this->db->get()->num_rows();
    }

    public function pendingComplaintsCount(int $branchID): int
    {
        $this->db->select('id');
        $this->db->from('hostel_complaints');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where_not_in('status', ['resolved', 'closed', 'rejected']);
        return $this->db->get()->num_rows();
    }

    public function pendingFeesTotal(int $branchID, int $sessionID): float
    {
        $this->db->select('SUM(amount - paid_amount - discount_amount) as due', false);
        $this->db->from('hostel_fee_transactions');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('session_id', $sessionID);
        $this->db->where_in('status', ['pending', 'partial']);
        $row = $this->db->get()->row_array();
        return (float) ($row['due'] ?? 0);
    }

    private function countRows(string $table, int $branchID): int
    {
        $this->db->select('id');
        $this->db->from($table);
        $this->db->where('fk_branchID', $branchID);
        return $this->db->get()->num_rows();
    }
}
