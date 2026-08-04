<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * CRUD + threshold lookup for attendance_rule_penalties
 * ("N occurrences of X => deduct Y days").
 */
class AttendanceRulePenaltyModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function getRulesByBranch(int $branchID, ?string $ruleType = null): array
    {
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('is_active', 'yes');

        if ($ruleType !== null) {
            $this->db->where('rule_type', $ruleType);
        }

        $this->db->order_by('rule_type', 'ASC');
        $this->db->order_by('occurrence_count', 'ASC');

        return $this->db->get('attendance_rule_penalties')->result_array();
    }

    /**
     * @return array<string,mixed>|null
     */
    public function getById(int $id, int $branchID): ?array
    {
        $this->db->where('id', $id);
        $this->db->where('fk_branchID', $branchID);
        $row = $this->db->get('attendance_rule_penalties')->row_array();

        return $row !== [] ? $row : null;
    }

    /**
     * The highest configured threshold at or below the given occurrence
     * count. This is what makes penalties non-additive: 4 late marks with
     * thresholds (3=>0.5, 4=>1) resolve to 1.0, not 1.5.
     *
     * @return array<string,mixed>|null
     */
    public function findHighestThreshold(
        int $branchID,
        string $ruleType,
        int $occurrenceCount,
        string $periodType = 'monthly'
    ): ?array {
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('rule_type', $ruleType);
        $this->db->where('period_type', $periodType);
        $this->db->where('is_active', 'yes');
        $this->db->where('occurrence_count <=', $occurrenceCount);
        $this->db->order_by('occurrence_count', 'DESC');
        $this->db->limit(1);

        $row = $this->db->get('attendance_rule_penalties')->row_array();

        return $row !== [] ? $row : null;
    }

    /**
     * @param array<string,mixed> $data
     */
    public function create(int $branchID, array $data): int
    {
        $data['fk_branchID'] = $branchID;
        $this->db->insert('attendance_rule_penalties', $data);

        return (int) $this->db->insert_id();
    }

    /**
     * @param array<string,mixed> $data
     */
    public function update(int $id, int $branchID, array $data): bool
    {
        $this->db->where('id', $id);
        $this->db->where('fk_branchID', $branchID);
        $this->db->update('attendance_rule_penalties', $data);

        return $this->db->affected_rows() > 0;
    }

    public function delete(int $id, int $branchID): bool
    {
        $this->db->where('id', $id);
        $this->db->where('fk_branchID', $branchID);
        $this->db->delete('attendance_rule_penalties');

        return $this->db->affected_rows() > 0;
    }
}
