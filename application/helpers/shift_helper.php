<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * staff.shift_id can legally hold a comma-separated list (multi-shift
 * assignment used by the legacy api/staff/Attendence.php punch flow),
 * but AttendanceService/staff_shift_history only ever resolve a single
 * "primary" shift per staff/date - the same one already implied
 * elsewhere by (int) casting the raw column. Centralised here so
 * every caller collapses a comma list the same way.
 */
if (!function_exists('primary_shift_id')) {
    function primary_shift_id(?string $rawShiftId): ?int
    {
        if ($rawShiftId === null || $rawShiftId === '') {
            return null;
        }

        $first = explode(',', $rawShiftId)[0];
        $id = (int) trim($first);

        return $id > 0 ? $id : null;
    }
}
