<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * attendance_summary_details holds the day-level drill-down (absent dates,
 * late/half-day/early-leave punches, applied penalty rules) behind one
 * attendance_summary row. Derived data, rebuilt alongside the summary by
 * AttendanceService - never edited directly. JSON columns are stored as
 * text and decoded on read.
 */
class AttendanceSummaryDetailModel extends CI_Model
{
    private const TABLE = 'attendance_summary_details';

    private const JSON_COLUMNS = [
        'absent_details', 'late_details', 'half_day_details',
        'early_leave_details', 'leave_details', 'penalty_details'
    ];

    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * Lets the rebuild skip detail writes on a tenant database where the
     * migration hasn't been run yet, instead of failing the summary rebuild.
     * Not cached: the background worker switches tenant databases on the
     * same connection, and CI's table_exists() caches the table list.
     */
    public function isAvailable(): bool
    {
        return $this->db->query('SHOW TABLES LIKE ' . $this->db->escape(self::TABLE))->num_rows() > 0;
    }

    /**
     * @return array<string,mixed>|null JSON columns decoded to arrays
     */
    public function getByStaffMonth(int $branchID, int $staffID, int $month, int $year): ?array
    {
        $row = $this->findRow($branchID, $staffID, $month, $year);

        if ($row === null) {
            return null;
        }

        foreach (self::JSON_COLUMNS as $column) {
            $decoded = $row[$column] !== null ? json_decode($row[$column], true) : null;
            $row[$column] = is_array($decoded) ? $decoded : [];
        }

        return $row;
    }

    /**
     * Upsert of the given JSON columns for one staff/month. Columns not
     * passed are left untouched, so the summary rebuild and the penalty
     * calculation can each write their own columns independently.
     *
     * @param array<string,array<mixed>> $details column => value to JSON-encode
     */
    public function upsertDetails(int $branchID, int $staffID, int $month, int $year, array $details): void
    {
        $row = [];
        foreach (array_intersect_key($details, array_flip(self::JSON_COLUMNS)) as $column => $value) {
            $row[$column] = json_encode($value);
        }

        $existing = $this->findRow($branchID, $staffID, $month, $year);

        if ($existing !== null) {
            $this->db->where('id', $existing['id']);
            $this->db->update(self::TABLE, $row);

            return;
        }

        $this->db->insert(self::TABLE, array_merge($row, [
            'fk_branchID'      => $branchID,
            'staff_id'         => $staffID,
            'attendance_month' => $month,
            'attendance_year'  => $year
        ]));
    }

    /**
     * @return array<string,mixed>|null
     */
    private function findRow(int $branchID, int $staffID, int $month, int $year): ?array
    {
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('staff_id', $staffID);
        $this->db->where('attendance_month', $month);
        $this->db->where('attendance_year', $year);
        $row = $this->db->get(self::TABLE)->row_array();

        return $row !== [] && $row !== null ? $row : null;
    }
}
