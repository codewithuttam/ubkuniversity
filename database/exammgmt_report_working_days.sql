-- Exam module: "No of working days" set once per exam (report settings),
-- printed for every student via {{exam.workingDays}} and used as the
-- fallback / override for {{attendance.workingDays}}:
--   attendance_mode = manual -> a student's own working_days wins, else this
--   attendance_mode = auto   -> this replaces the register's working-day count
--   attendance_mode = none   -> this is printed on its own
-- Saved with PUT api/exammgmt/Exams/reportSettings/{id} {"report_working_days": 220}.
--
-- Run once per tenant (school_*) database. Safe to re-run. The code works
-- without it (the value reads as null and saving it returns a clear error).

SET @col_exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'exammgmt_exams'
      AND COLUMN_NAME = 'report_working_days'
);

SET @ddl := IF(
    @col_exists = 0,
    'ALTER TABLE exammgmt_exams ADD COLUMN report_working_days DECIMAL(5,1) NULL DEFAULT NULL AFTER report_issue_date',
    'SELECT ''report_working_days already exists'''
);

PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
