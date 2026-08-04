<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * attendance_summary is a derived/cache table, never the source of truth.
 * upsertSummary() always overwrites the full row for a staff/month rather
 * than incrementing counters, so it stays recoverable from staff_attendance.
 */
class AttendanceSummaryModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * @return array<string,mixed>|null
     */
    public function getByStaffMonth(int $branchID, int $staffID, int $month, int $year): ?array
    {
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('staff_id', $staffID);
        $this->db->where('attendance_month', $month);
        $this->db->where('attendance_year', $year);

        $row = $this->db->get('attendance_summary')->row_array();

        return $row !== [] ? $row : null;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function getByBranchMonth(int $branchID, int $month, int $year): array
    {
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('attendance_month', $month);
        $this->db->where('attendance_year', $year);

        return $this->db->get('attendance_summary')->result_array();
    }

    /**
     * Full overwrite of one staff/month row.
     *
     * @param array<string,mixed> $counts present_days, absent_days,
     *     paid_leave_days, unpaid_leave_days, late_count, halfday_count,
     *     early_leave_count, penalty_days
     */
    public function upsertSummary(int $branchID, int $staffID, int $month, int $year, array $counts): void
    {
        $row = array_merge($counts, [
            'fk_branchID'      => $branchID,
            'staff_id'         => $staffID,
            'attendance_month' => $month,
            'attendance_year'  => $year
        ]);

        $existing = $this->getByStaffMonth($branchID, $staffID, $month, $year);

        if ($existing !== null) {
            $this->db->where('id', $existing['id']);
            $this->db->update('attendance_summary', $row);

            return;
        }

        $this->db->insert('attendance_summary', $row);
    }
}
