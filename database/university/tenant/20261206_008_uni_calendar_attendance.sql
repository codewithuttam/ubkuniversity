-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Design approved 2026-12-06 (docs/university/E4_U4_Calendar_Timetable_Attendance_Design.html, E4-Q1..Q8).
-- On approval: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline), after 20261206_007.
-- =====================================================================================================
-- @name: University academic calendar, workload norms, attendance condonation and freeze
-- @module: ERP
-- @type: schema
-- @risk: low
-- @release: university-1.3
-- @description: Module U4. academic_terms (the semester filter of the existing lecture attendance) is created only where it is missing, with exactly its existing definition; where it exists it is not touched. uni_term_calendars holds one calendar per academic year + term (odd / even) for the whole university, plus optional rows for one programme that override its dates (E4-Q1): teaching, registration window, add/drop close, attendance cut-off and exam dates, draft or published; publishing the university-wide row creates or updates its academic_terms row. A unique key on a generated column treats "all programmes" as one value. uni_calendar_events lists exams, results, vacations and deadlines (holidays stay in holidays). uni_workload_norms keeps minimum / maximum weekly teaching hours per staff_designation or for one staff member (E4-Q5). uni_attendance_condonations are condonation requests approved through the M4 engine (document type uni_attendance_condonation, E4-Q7). uni_attendance_freezes + uni_attendance_summaries are the frozen attendance of one programme semester at the cut-off date, one row per course registration, which U5 exams read (E4-Q8). Real foreign keys everywhere: academy_years, uni_programmes, academic_terms, staff_designation, staff, registrations, course registrations, condonations and approval runs RESTRICT; summaries CASCADE with their freeze. Percentages are DECIMAL(5,2), hours DECIMAL(4,1). New tables only; no existing table is altered.
-- @prerequisites: [{"type":"table_exists","table":"uni_semester_registrations"},{"type":"table_exists","table":"uni_course_registrations"},{"type":"table_exists","table":"uni_programmes"},{"type":"table_exists","table":"uni_workflow_instances"},{"type":"table_exists","table":"academy_years"},{"type":"table_exists","table":"staff"},{"type":"table_exists","table":"staff_designation"}]
-- @verify: [{"type":"table_exists","table":"academic_terms"},{"type":"table_exists","table":"uni_term_calendars"},{"type":"table_exists","table":"uni_calendar_events"},{"type":"table_exists","table":"uni_workload_norms"},{"type":"table_exists","table":"uni_attendance_condonations"},{"type":"table_exists","table":"uni_attendance_freezes"},{"type":"table_exists","table":"uni_attendance_summaries"},{"type":"index_exists","table":"uni_term_calendars","index":"uk_utc_year_term_programme"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"uni_term_calendars"},{"type":"table_not_exists","table":"uni_attendance_freezes"},{"type":"table_not_exists","table":"uni_attendance_summaries"}]
-- @recovery: All CREATEs use IF NOT EXISTS, so a failed job can be retried with mode full. errno 150 means academy_years, staff or staff_designation in that tenant is not InnoDB / INT id (every tenant schema with a staff table checked on 2026-12-06: InnoDB INT, staff_designation present). Rollback drops the U4 tables only. academic_terms is never dropped: in tenants where it already existed it belongs to the lecture attendance module, and where 008 created it, it may by then hold semesters entered on the existing screen. Roll back 008 before 007.
-- @up
CREATE TABLE IF NOT EXISTS `academic_terms` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `session_id` INT NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `start_date` DATE NOT NULL,
    `end_date` DATE NOT NULL,
    `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    `created_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_at_name` (`fk_branchID`, `session_id`, `name`),
    KEY `idx_at_session` (`fk_branchID`, `session_id`, `start_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `uni_term_calendars` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `academy_year_id` INT NOT NULL,
    `term` ENUM('odd','even') NOT NULL,
    `programme_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'NULL = the whole university; set = dates of one programme (override)',
    `academic_term_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'academic_terms row kept in step when the university-wide row is published',
    `teaching_start` DATE NOT NULL,
    `teaching_end` DATE NOT NULL,
    `registration_open` DATE NULL DEFAULT NULL,
    `registration_close` DATE NULL DEFAULT NULL,
    `add_drop_close` DATE NULL DEFAULT NULL,
    `attendance_cutoff` DATE NULL DEFAULT NULL,
    `exam_start` DATE NULL DEFAULT NULL,
    `exam_end` DATE NULL DEFAULT NULL,
    `status` ENUM('draft','published') NOT NULL DEFAULT 'draft' COMMENT 'Registration windows are checked only when published (E4-Q2)',
    `notes` VARCHAR(500) NULL DEFAULT NULL,
    `published_by` INT NULL DEFAULT NULL,
    `published_at` DATETIME NULL DEFAULT NULL,
    `created_by` INT NULL DEFAULT NULL,
    `updated_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `programme_key` INT UNSIGNED AS (IFNULL(`programme_id`, 0)) VIRTUAL COMMENT '0 = all programmes, so the unique key also covers the university-wide row',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_utc_year_term_programme` (`fk_branchID`, `academy_year_id`, `term`, `programme_key`),
    UNIQUE KEY `uk_utc_academic_term` (`academic_term_id`),
    KEY `idx_utc_year` (`academy_year_id`),
    KEY `idx_utc_programme` (`programme_id`),
    CONSTRAINT `fk_utc_year` FOREIGN KEY (`academy_year_id`) REFERENCES `academy_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_utc_programme` FOREIGN KEY (`programme_id`) REFERENCES `uni_programmes` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_utc_academic_term` FOREIGN KEY (`academic_term_id`) REFERENCES `academic_terms` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_utc_dates` CHECK (
        `teaching_end` >= `teaching_start`
        AND (`registration_open` IS NULL OR `registration_close` IS NULL OR `registration_close` >= `registration_open`)
        AND (`registration_close` IS NULL OR `registration_close` <= `teaching_end`)
        AND (`add_drop_close` IS NULL OR (`add_drop_close` >= `teaching_start` AND `add_drop_close` <= `teaching_end`))
        AND (`attendance_cutoff` IS NULL OR (`attendance_cutoff` >= `teaching_start` AND `attendance_cutoff` <= `teaching_end`))
        AND (`exam_start` IS NULL OR `exam_end` IS NULL OR `exam_end` >= `exam_start`)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Term calendar per academic year + term, with programme overrides (U4).';

CREATE TABLE IF NOT EXISTS `uni_calendar_events` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `academy_year_id` INT NOT NULL,
    `term` ENUM('odd','even') NULL DEFAULT NULL COMMENT 'NULL = the whole year',
    `programme_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'NULL = all programmes',
    `event_type` ENUM('exam','result','vacation','deadline','event','other') NOT NULL,
    `title` VARCHAR(200) NOT NULL,
    `description` VARCHAR(500) NULL DEFAULT NULL,
    `start_date` DATE NOT NULL,
    `end_date` DATE NOT NULL,
    `created_by` INT NULL DEFAULT NULL,
    `updated_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_uce_year_date` (`fk_branchID`, `academy_year_id`, `start_date`),
    KEY `idx_uce_year` (`academy_year_id`),
    KEY `idx_uce_programme` (`programme_id`),
    CONSTRAINT `fk_uce_year` FOREIGN KEY (`academy_year_id`) REFERENCES `academy_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uce_programme` FOREIGN KEY (`programme_id`) REFERENCES `uni_programmes` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uce_dates` CHECK (`end_date` >= `start_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Academic calendar events: exams, results, vacations, deadlines (U4). Holidays stay in holidays.';

CREATE TABLE IF NOT EXISTS `uni_workload_norms` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `designation_id` INT NULL DEFAULT NULL COMMENT 'staff_designation.id (staff.designation holds this id)',
    `staff_id` INT NULL DEFAULT NULL COMMENT 'Limit for one staff member; wins over the designation norm',
    `min_hours` DECIMAL(4,1) NULL DEFAULT NULL COMMENT 'Weekly teaching hours',
    `max_hours` DECIMAL(4,1) NOT NULL,
    `notes` VARCHAR(255) NULL DEFAULT NULL,
    `updated_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uwn_designation` (`fk_branchID`, `designation_id`),
    UNIQUE KEY `uk_uwn_staff` (`fk_branchID`, `staff_id`),
    KEY `idx_uwn_designation_fk` (`designation_id`),
    KEY `idx_uwn_staff_fk` (`staff_id`),
    CONSTRAINT `fk_uwn_designation` FOREIGN KEY (`designation_id`) REFERENCES `staff_designation` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uwn_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uwn_target` CHECK ((`designation_id` IS NULL) <> (`staff_id` IS NULL)),
    CONSTRAINT `chk_uwn_hours` CHECK (`max_hours` > 0 AND (`min_hours` IS NULL OR `min_hours` <= `max_hours`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Weekly teaching hour norms per designation or staff member (U4, E4-Q5).';

CREATE TABLE IF NOT EXISTS `uni_attendance_condonations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `semester_registration_id` INT UNSIGNED NOT NULL,
    `course_registration_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'NULL = every short course of the registration',
    `reason_type` ENUM('medical','sports','ncc_nss','cultural','other') NOT NULL,
    `reason` VARCHAR(500) NOT NULL,
    `document_ref` VARCHAR(255) NOT NULL COMMENT 'Certificate / letter reference',
    `percent_at_request` DECIMAL(5,2) NULL DEFAULT NULL COMMENT 'Lowest attendance % of the courses covered, when submitted',
    `status` ENUM('draft','in_approval','approved','rejected') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Latest approval run (M4)',
    `approved_at` DATETIME NULL DEFAULT NULL,
    `created_by` INT NULL DEFAULT NULL,
    `updated_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_uac_registration` (`semester_registration_id`, `status`),
    KEY `idx_uac_course` (`course_registration_id`),
    KEY `idx_uac_branch` (`fk_branchID`, `status`),
    KEY `idx_uac_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_uac_registration` FOREIGN KEY (`semester_registration_id`) REFERENCES `uni_semester_registrations` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uac_course` FOREIGN KEY (`course_registration_id`) REFERENCES `uni_course_registrations` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uac_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Attendance condonation requests, approved through M4 (U4, E4-Q7).';

CREATE TABLE IF NOT EXISTS `uni_attendance_freezes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `programme_id` INT UNSIGNED NOT NULL,
    `semester_no` TINYINT UNSIGNED NOT NULL,
    `academy_year_id` INT NOT NULL,
    `term` ENUM('odd','even') NOT NULL,
    `from_date` DATE NOT NULL COMMENT 'Teaching start used',
    `cutoff_date` DATE NOT NULL,
    `status` ENUM('frozen','reopened') NOT NULL DEFAULT 'frozen' COMMENT 'Only frozen snapshots are read by U5',
    `row_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `frozen_by` INT NULL DEFAULT NULL,
    `frozen_at` DATETIME NULL DEFAULT NULL,
    `reopened_by` INT NULL DEFAULT NULL,
    `reopened_at` DATETIME NULL DEFAULT NULL,
    `reopen_reason` VARCHAR(500) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uaf_cohort` (`programme_id`, `semester_no`, `academy_year_id`, `term`),
    KEY `idx_uaf_year` (`academy_year_id`, `term`, `status`),
    KEY `idx_uaf_branch` (`fk_branchID`, `status`),
    CONSTRAINT `fk_uaf_programme` FOREIGN KEY (`programme_id`) REFERENCES `uni_programmes` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uaf_year` FOREIGN KEY (`academy_year_id`) REFERENCES `academy_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uaf_dates` CHECK (`cutoff_date` >= `from_date` AND `semester_no` >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Attendance freeze of one programme semester at the cut-off date (U4, E4-Q8).';

CREATE TABLE IF NOT EXISTS `uni_attendance_summaries` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `freeze_id` INT UNSIGNED NOT NULL,
    `semester_registration_id` INT UNSIGNED NOT NULL,
    `course_registration_id` INT UNSIGNED NOT NULL,
    `basis` ENUM('lecture','daily','exempt') NOT NULL,
    `exempt_reason` VARCHAR(30) NULL DEFAULT NULL COMMENT 'backlog / no_subject',
    `held` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Lectures held (lecture) or working days (daily)',
    `attended` DECIMAL(6,1) NOT NULL DEFAULT 0.0 COMMENT 'Daily basis counts a half day as 0.5',
    `percent` DECIMAL(5,2) NULL DEFAULT NULL,
    `required_pct` DECIMAL(5,2) NOT NULL,
    `condonation_pct` DECIMAL(5,2) NULL DEFAULT NULL,
    `result` ENUM('eligible','condoned','shortage','exempt','no_data') NOT NULL,
    `condonation_id` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uas_freeze_course` (`freeze_id`, `course_registration_id`),
    KEY `idx_uas_registration` (`semester_registration_id`),
    KEY `idx_uas_course` (`course_registration_id`),
    KEY `idx_uas_result` (`freeze_id`, `result`),
    KEY `idx_uas_condonation` (`condonation_id`),
    CONSTRAINT `fk_uas_freeze` FOREIGN KEY (`freeze_id`) REFERENCES `uni_attendance_freezes` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_uas_registration` FOREIGN KEY (`semester_registration_id`) REFERENCES `uni_semester_registrations` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uas_course` FOREIGN KEY (`course_registration_id`) REFERENCES `uni_course_registrations` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uas_condonation` FOREIGN KEY (`condonation_id`) REFERENCES `uni_attendance_condonations` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Frozen attendance per course registration, read by U5 exams (U4, E4-Q8).';
-- @down
DROP TABLE IF EXISTS `uni_attendance_summaries`;
DROP TABLE IF EXISTS `uni_attendance_freezes`;
DROP TABLE IF EXISTS `uni_attendance_condonations`;
DROP TABLE IF EXISTS `uni_workload_norms`;
DROP TABLE IF EXISTS `uni_calendar_events`;
DROP TABLE IF EXISTS `uni_term_calendars`;
