-- ---------------------------------------------------------
-- attendance_penalty_waivers
-- Description: Admin-removed penalty occurrences. One row = one
-- late / half day / early leave date that must no longer count
-- toward that rule type's penalty for the staff member.
--
-- Written by:
--   POST api/staff_attendance/attendance-summary/staff/{id}/penalty-remove
--
-- Read by AttendanceService::calculatePenalties() on every rebuild
-- (monthly generate, rebuild-summary, process, payroll), so a removal
-- survives recalculation.
--
-- Keyed by date + rule_type, never by group/block number: the date is
-- classified with the shift version in force on that date
-- (staff_shift_history -> shift_versions), so a staff member who moves
-- between shifts mid-month is handled per date. If a later shift/punch
-- change reclassifies the date to another type, the waiver simply stops
-- matching and the new penalty applies.
--
-- Run once per tenant database. Existing tables are not altered. If this
-- table is missing, penalties are calculated exactly as before.
-- ---------------------------------------------------------

CREATE TABLE IF NOT EXISTS attendance_penalty_waivers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,
    staff_id INT NOT NULL,

    attendance_month TINYINT UNSIGNED NOT NULL,
    attendance_year SMALLINT UNSIGNED NOT NULL,

    -- late | half_day | early_leave
    rule_type VARCHAR(20) NOT NULL,
    attendance_date DATE NOT NULL,

    -- the detail entry at removal time {date, day, intime, outtime, <shift window>}
    day_snapshot TEXT NULL,
    remarks VARCHAR(255) NULL DEFAULT NULL,

    removed_by INT NULL DEFAULT NULL,
    removed_by_role VARCHAR(20) NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_staff_rule_date (
        fk_branchID,
        staff_id,
        rule_type,
        attendance_date
    ),

    KEY idx_staff_month (
        fk_branchID,
        staff_id,
        attendance_month,
        attendance_year
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
