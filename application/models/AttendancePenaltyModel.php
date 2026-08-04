<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Stores the resolved penalty (per rule_type, per staff/month) computed by
 * AttendanceService::calculatePenalties().
 */
class AttendancePenaltyModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function getByStaffMonth(int $branchID, int $staffID, int $month, int $year): array
    {
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('staff_id', $staffID);
        $this->db->where('attendance_month', $month);
        $this->db->where('attendance_year', $year);

        return $this->db->get('attendance_penalties')->result_array();
    }

    /**
     * Full overwrite of one staff/month/rule_type row.
     *
     * @param array<string,mixed> $data occurrence_count, deduction_days, remarks
     */
    public function upsertPenalty(
        int $branchID,
        int $staffID,
        int $month,
        int $year,
        string $ruleType,
        array $data
    ): void {
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('staff_id', $staffID);
        $this->db->where('attendance_month', $month);
        $this->db->where('attendance_year', $year);
        $this->db->where('rule_type', $ruleType);
        $existing = $this->db->get('attendance_penalties')->row_array();

        $row = array_merge($data, [
            'fk_branchID'      => $branchID,
            'staff_id'         => $staffID,
            'attendance_month' => $month,
            'attendance_year'  => $year,
            'rule_type'        => $ruleType
        ]);

        if ($existing) {
            $this->db->where('id', $existing['id']);
            $this->db->update('attendance_penalties', $row);

            return;
        }

        $this->db->insert('attendance_penalties', $row);
    }

    /**
     * Remove a rule_type row entirely (used when occurrences drop to 0
     * during a rebuild, so a stale penalty doesn't linger).
     */
    public function deletePenalty(int $branchID, int $staffID, int $month, int $year, string $ruleType): void
    {
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('staff_id', $staffID);
        $this->db->where('attendance_month', $month);
        $this->db->where('attendance_year', $year);
        $this->db->where('rule_type', $ruleType);
        $this->db->delete('attendance_penalties');
    }
}
