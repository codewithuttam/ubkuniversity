<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Effective-dated rule history for one office_shifts row. office_shifts
 * itself always holds the *current* configuration; this table is the
 * append-only record of every configuration a shift has ever had, so
 * AttendanceService can resolve "which rule applied on date X" without
 * ever rewriting history when a shift is edited later.
 */
class ShiftVersionModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * The version in force on $date: the most recent effective_from
     * that is <= $date and whose effective_to (if any) is >= $date.
     *
     * @return array<string,mixed>|null
     */
    public function resolveApplicable(int $branchID, int $officeShiftID, string $date): ?array
    {
        $row = $this->db
            ->where('fk_branchID', $branchID)
            ->where('office_shift_id', $officeShiftID)
            ->where('effective_from <=', $date)
            ->group_start()
                ->where('effective_to IS NULL', null, false)
                ->or_where('effective_to >=', $date)
            ->group_end()
            ->order_by('effective_from', 'DESC')
            ->limit(1)
            ->get('shift_versions')
            ->row_array();

        return $row !== null && $row !== [] ? $row : null;
    }

    /**
     * The earliest recorded version for a shift - used as a best-effort
     * fallback when an attendance date predates every recorded version
     * (e.g. attendance older than this feature's rollout).
     *
     * @return array<string,mixed>|null
     */
    public function getEarliest(int $branchID, int $officeShiftID): ?array
    {
        $row = $this->db
            ->where('fk_branchID', $branchID)
            ->where('office_shift_id', $officeShiftID)
            ->order_by('effective_from', 'ASC')
            ->limit(1)
            ->get('shift_versions')
            ->row_array();

        return $row !== null && $row !== [] ? $row : null;
    }

    /**
     * The currently open (effective_to IS NULL) version, i.e. "what's
     * active right now" - used to diff against incoming edits.
     *
     * @return array<string,mixed>|null
     */
    public function getCurrentOpen(int $branchID, int $officeShiftID): ?array
    {
        $row = $this->db
            ->where('fk_branchID', $branchID)
            ->where('office_shift_id', $officeShiftID)
            ->where('effective_to IS NULL', null, false)
            ->order_by('effective_from', 'DESC')
            ->limit(1)
            ->get('shift_versions')
            ->row_array();

        return $row !== null && $row !== [] ? $row : null;
    }

    public function closeVersion(int $id, string $effectiveTo): void
    {
        $this->db->where('id', $id)->update('shift_versions', ['effective_to' => $effectiveTo]);
    }

    /**
     * @param array<string,mixed> $data
     */
    public function createVersion(array $data): int
    {
        $this->db->insert('shift_versions', $data);

        return (int) $this->db->insert_id();
    }

    /**
     * True when every rule-relevant column is identical - callers use
     * this to skip creating a no-op version. Compares by parsed
     * time-of-day rather than raw string so "09:00" (as typically
     * submitted by the edit form) and "09:00:00" (as MySQL normalizes
     * and returns a TIME column) are not treated as a change.
     *
     * @param array<string,mixed> $a
     * @param array<string,mixed> $b
     */
    public function isSameRule(array $a, array $b): bool
    {
        foreach (['start_time', 'end_time', 'late_from_time', 'late_to_time', 'half_day_from_time', 'early_leave_before_time'] as $field) {
            if ($this->normalizeTime($a[$field] ?? null) !== $this->normalizeTime($b[$field] ?? null)) {
                return false;
            }
        }

        return true;
    }

    private function normalizeTime(?string $time): ?string
    {
        if (empty($time)) {
            return null;
        }

        $timestamp = strtotime($time);

        return $timestamp === false ? $time : date('H:i:s', $timestamp);
    }
}
