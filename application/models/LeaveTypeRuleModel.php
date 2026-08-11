<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Per-branch configuration for a leave_types row (yearly limit, monthly
 * credit, carry forward, approval, paid/unpaid). Kept separate from
 * leave_types itself.
 */
class LeaveTypeRuleModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * @return array<string,mixed>|null
     */
    public function getByLeaveType(int $branchID, int $leaveTypeID): ?array
    {
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('leave_type_id', $leaveTypeID);

        $row = $this->db->get('leave_type_rules')->row_array();

        return $row !== [] ? $row : null;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function getByBranch(int $branchID): array
    {
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('is_active', 'yes');

        return $this->db->get('leave_type_rules')->result_array();
    }

    /**
     * @param array<string,mixed> $data
     */
    public function upsert(int $branchID, int $leaveTypeID, array $data): int
    {
        $existing = $this->getByLeaveType($branchID, $leaveTypeID);

        $data['fk_branchID'] = $branchID;
        $data['leave_type_id'] = $leaveTypeID;

        if ($existing !== null) {
            $this->db->where('id', $existing['id']);
            $this->db->update('leave_type_rules', $data);

            return (int) $existing['id'];
        }

        $this->db->insert('leave_type_rules', $data);

        return (int) $this->db->insert_id();
    }

    public function delete(int $branchID, int $leaveTypeID): bool
    {
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('leave_type_id', $leaveTypeID);
        $this->db->delete('leave_type_rules');

        return $this->db->affected_rows() > 0;
    }
}
