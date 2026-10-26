-- ---------------------------------------------------------
-- attendance_summary_details
-- Description: Day-level drill-down behind one attendance_summary row.
--
-- Written by AttendanceService during the same rebuild that fills
-- attendance_summary / attendance_penalties, i.e. by:
--   POST api/staff_attendance/attendance/report/monthly/generate (background job)
--   POST api/staff_attendance/attendance/rebuild-summary
--   POST api/staff_attendance/attendance/process
--   payroll (refreshMonthlyAttendance)
--
-- Read by:
--   GET api/staff_attendance/attendance-summary/staff/{id}/absent-details?month=&year=
--   GET api/staff_attendance/attendance-summary/staff/{id}/penalty-details?month=&year=
--
-- Purely derived/cache data (fully rebuildable). Run once per tenant
-- database. Existing tables are not altered. If this table is missing
-- the rebuild simply skips writing details, so existing flows keep working.
-- ---------------------------------------------------------

CREATE TABLE IF NOT EXISTS attendance_summary_details (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,
    staff_id INT NOT NULL,

    attendance_month TINYINT UNSIGNED NOT NULL,
    attendance_year SMALLINT UNSIGNED NOT NULL,

    -- [{date, day}]
    absent_details LONGTEXT NULL,
    -- [{date, day, intime, outtime, office_start_time, late_from_time, late_to_time}]
    late_details LONGTEXT NULL,
    -- [{date, day, intime, outtime, half_day_from_time}]
    half_day_details LONGTEXT NULL,
    -- [{date, day, intime, outtime, early_leave_before_time}]
    early_leave_details LONGTEXT NULL,
    -- [{date, day, leave_type_id, is_paid}]
    leave_details LONGTEXT NULL,
    -- {total_penalty_days, rules:[{rule_type, occurrence_count, deduction_days, applied_rules:[...], dates:[...]}]}
    penalty_details LONGTEXT NULL,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_staff_month_details (
        fk_branchID,
        staff_id,
        attendance_month,
        attendance_year
    ),

    KEY idx_branch_month (
        fk_branchID,
        attendance_month,
        attendance_year
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
