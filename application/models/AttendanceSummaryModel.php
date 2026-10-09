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
        $this->db->select("
        attendance_summary.*, staff.employee_id,
        CONCAT(staff.name, ' ', staff.surname) AS staff_name,
        staff.designation as staff_designation_id,
        staff_designation.designation,
        staff.employee_id
       ");
        $this->db->from('attendance_summary');
        $this->db->join(
            'staff',
            'staff.id = attendance_summary.staff_id',
            'inner'
        );
        $this->db->join(
            'staff_designation',
            'staff_designation.id = staff.designation',
            'left'
        );
        $this->db->where('staff_id', $staffID);
        $this->db->where('attendance_summary.fk_branchID', $branchID);
        $this->db->where('attendance_summary.attendance_month', $month);
        $this->db->where('attendance_summary.attendance_year', $year);
        $row = $this->db->get()->row_array();
        return $row !== [] ? $row : null;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function getByBranchMonth(int $branchID, int $month, int $year): array
    {
        $this->db->select("
        attendance_summary.*, staff.employee_id,
        CONCAT(staff.name, ' ', staff.surname) AS staff_name,
        staff.designation as staff_designation_id,
        staff_designation.designation,
        staff.employee_id
       ");

        $this->db->from('attendance_summary');

        $this->db->join(
            'staff',
            'staff.id = attendance_summary.staff_id',
            'inner'
        );

        $this->db->join(
            'staff_designation',
            'staff_designation.id = staff.designation',
            'left'
        );

        $this->db->where('attendance_summary.fk_branchID', $branchID);
        $this->db->where('attendance_summary.attendance_month', $month);
        $this->db->where('attendance_summary.attendance_year', $year);
        // Only staff with a completed profile (same filter as the attendance list).
        $this->db->where('staff.status', 'Active');
        $this->db->where('staff.steps', 3);

        return $this->db->get()->result_array();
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

        // Plain lookup, not getByStaffMonth(): its inner joins on staff /
        // staff_designation hide the row for staff without a valid
        // designation, which made this insert a duplicate (uk_staff_month).
        $existing = $this->findRow($branchID, $staffID, $month, $year);

        if ($existing !== null) {
            $this->db->where('id', $existing['id']);
            $this->db->update('attendance_summary', $row);

            return;
        }

        $this->db->insert('attendance_summary', $row);
    }

    /**
     * @return array<string,mixed>|null
     */
    private function findRow(int $branchID, int $staffID, int $month, int $year): ?array
    {
        $this->db->select('id');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('staff_id', $staffID);
        $this->db->where('attendance_month', $month);
        $this->db->where('attendance_year', $year);
        $row = $this->db->get('attendance_summary')->row_array();

        return $row !== [] && $row !== null ? $row : null;
    }
}
