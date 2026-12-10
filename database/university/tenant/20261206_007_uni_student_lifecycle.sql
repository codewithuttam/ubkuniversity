-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Design approved 2026-12-06 (docs/university/E3_U3_Student_Lifecycle_Design.html, E3-Q1..Q7).
-- On approval: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline), after 20261206_006.
-- =====================================================================================================
-- @name: University student lifecycle (enrolment, semester and course registration, status, credit transfer, ABC)
-- @module: ERP
-- @type: schema
-- @risk: low
-- @release: university-1.2
-- @description: Module U3. uni_student_academic is the university record of an existing students row (1:1, RESTRICT): enrolment no / PRN from a pattern in uni_number_series + uni_number_counters (E3-Q1), ABC ID and APAAR ID, programme, scheme, batch year, entry type and semester, current semester and status. uni_student_status_history keeps every status event with reason, reference and effective date (E3-Q5). uni_semester_registrations holds one registration per student per academic year + term (odd / even), with the scheme semester, the class and section the student is placed in, attempt, kind, status and the recorded fee clearance (E3-Q4); a unique key on a generated column ignores cancelled rows. uni_course_registrations lists the courses of a semester registration (fixed, elective with seat caps, backlog, additional, audit). uni_credit_transfers (credits from another institution / MOOC / ABC / RPL / lateral entry, approved through the M4 engine) and uni_abc_transactions (ABC deposits / redemptions, CSV export, no live connection: E3-Q6). Real foreign keys everywhere: students, student_session (the row a registration placed the student in, so a cancel can undo it exactly), classes, sections, academy_years, programmes, schemes, scheme semesters, slots, baskets, courses and approval runs RESTRICT; history and counters CASCADE with their parent; course registrations CASCADE with their semester registration. Credits are DECIMAL(4,1) / (5,1). New tables only; students and student_session are not altered.
-- @prerequisites: [{"type":"table_exists","table":"uni_schemes"},{"type":"table_exists","table":"uni_scheme_slots"},{"type":"table_exists","table":"students"},{"type":"table_exists","table":"sections"},{"type":"table_exists","table":"student_session"},{"type":"table_exists","table":"classes"},{"type":"table_exists","table":"academy_years"}]
-- @verify: [{"type":"table_exists","table":"uni_number_series"},{"type":"table_exists","table":"uni_number_counters"},{"type":"table_exists","table":"uni_student_academic"},{"type":"table_exists","table":"uni_student_status_history"},{"type":"table_exists","table":"uni_semester_registrations"},{"type":"table_exists","table":"uni_course_registrations"},{"type":"table_exists","table":"uni_credit_transfers"},{"type":"table_exists","table":"uni_abc_transactions"},{"type":"index_exists","table":"uni_student_academic","index":"uk_usa_student"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"uni_student_academic"},{"type":"table_not_exists","table":"uni_semester_registrations"},{"type":"table_not_exists","table":"uni_course_registrations"}]
-- @recovery: All CREATEs use IF NOT EXISTS, so a failed job can be retried with mode full. errno 150 means students, student_session, sections, classes or academy_years in that tenant is not InnoDB / INT id (all 31 schemas checked on 2026-12-06: InnoDB INT). Rollback drops the U3 tables only; students, student_session and every other legacy table are unaffected. Roll back 007 before 006.
-- @up
CREATE TABLE IF NOT EXISTS `uni_number_series` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `series_key` VARCHAR(30) NOT NULL COMMENT 'enrolment',
    `pattern` VARCHAR(100) NOT NULL COMMENT 'Tokens {YYYY} {YY} {PROG} {UNIT} {SEQ3}..{SEQ6}, e.g. {YYYY}{PROG}{SEQ4}',
    `seq_scope` ENUM('branch','year','programme','programme_year') NOT NULL DEFAULT 'programme_year' COMMENT 'What restarts the counter',
    `updated_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uns_branch_key` (`fk_branchID`, `series_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Number patterns per branch, e.g. enrolment no / PRN (U3).';

CREATE TABLE IF NOT EXISTS `uni_number_counters` (
    `series_id` INT UNSIGNED NOT NULL,
    `scope_key` VARCHAR(80) NOT NULL COMMENT 'e.g. P12-Y30; locked FOR UPDATE while a number is taken',
    `last_number` INT UNSIGNED NOT NULL DEFAULT 0,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`series_id`, `scope_key`),
    CONSTRAINT `fk_unc_series` FOREIGN KEY (`series_id`) REFERENCES `uni_number_series` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Last number per series and scope (U3).';

CREATE TABLE IF NOT EXISTS `uni_student_academic` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `student_id` INT NOT NULL COMMENT 'Existing students.id (RESTRICT, one university record per student)',
    `enrolment_no` VARCHAR(40) NOT NULL COMMENT 'Enrolment no / PRN (E3-Q1); students.admission_no is not changed',
    `abc_id` CHAR(12) NULL DEFAULT NULL COMMENT 'Academic Bank of Credits ID, 12 digits',
    `apaar_id` CHAR(12) NULL DEFAULT NULL COMMENT 'APAAR ID, 12 digits',
    `programme_id` INT UNSIGNED NOT NULL,
    `scheme_id` INT UNSIGNED NOT NULL COMMENT 'Approved scheme the student follows',
    `batch_academy_year_id` INT NOT NULL COMMENT 'Admission batch (academy_years)',
    `entry_type` ENUM('regular','lateral','transfer_in') NOT NULL DEFAULT 'regular',
    `entry_semester_no` TINYINT UNSIGNED NOT NULL DEFAULT 1,
    `current_semester_no` TINYINT UNSIGNED NULL DEFAULT NULL COMMENT 'Semester of the latest registration; NULL before the first',
    `nep_track` ENUM('common','honours','research','minor','major') NOT NULL DEFAULT 'common',
    `status` ENUM('active','detained','year_back','dropped','transferred_out','migrated_out','passed_out','exited','cancelled') NOT NULL DEFAULT 'active',
    `status_date` DATE NULL DEFAULT NULL,
    `enrolled_by` INT NULL DEFAULT NULL,
    `updated_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_usa_student` (`student_id`),
    UNIQUE KEY `uk_usa_enrolment` (`fk_branchID`, `enrolment_no`),
    UNIQUE KEY `uk_usa_abc` (`fk_branchID`, `abc_id`),
    UNIQUE KEY `uk_usa_apaar` (`fk_branchID`, `apaar_id`),
    KEY `idx_usa_programme` (`programme_id`, `batch_academy_year_id`, `status`),
    KEY `idx_usa_scheme` (`scheme_id`),
    KEY `idx_usa_batch` (`batch_academy_year_id`),
    KEY `idx_usa_status` (`fk_branchID`, `status`),
    CONSTRAINT `fk_usa_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_usa_programme` FOREIGN KEY (`programme_id`) REFERENCES `uni_programmes` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_usa_scheme` FOREIGN KEY (`scheme_id`) REFERENCES `uni_schemes` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_usa_batch` FOREIGN KEY (`batch_academy_year_id`) REFERENCES `academy_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_usa_semesters` CHECK (`entry_semester_no` >= 1 AND (`current_semester_no` IS NULL OR `current_semester_no` >= 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='University record of a student: enrolment no, ABC / APAAR, programme, scheme, batch, status (U3).';

CREATE TABLE IF NOT EXISTS `uni_student_status_history` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `student_academic_id` INT UNSIGNED NOT NULL,
    `event` ENUM('enrolled','detained','year_back','dropped','readmitted','programme_transfer','transferred_out','migrated_out','passed_out','exited','cancelled','reinstated') NOT NULL,
    `from_status` VARCHAR(20) NULL DEFAULT NULL,
    `to_status` VARCHAR(20) NOT NULL,
    `effective_date` DATE NOT NULL,
    `reason` VARCHAR(500) NOT NULL,
    `reference_no` VARCHAR(100) NULL DEFAULT NULL COMMENT 'Order / letter number',
    `from_scheme_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Programme transfer: old scheme',
    `to_scheme_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Programme transfer: new scheme',
    `actor_id` INT NULL DEFAULT NULL,
    `actor_type` ENUM('admin','staff','system') NOT NULL DEFAULT 'admin',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_ussh_student` (`student_academic_id`, `id`),
    KEY `idx_ussh_from_scheme` (`from_scheme_id`),
    KEY `idx_ussh_to_scheme` (`to_scheme_id`),
    CONSTRAINT `fk_ussh_student` FOREIGN KEY (`student_academic_id`) REFERENCES `uni_student_academic` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ussh_from_scheme` FOREIGN KEY (`from_scheme_id`) REFERENCES `uni_schemes` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ussh_to_scheme` FOREIGN KEY (`to_scheme_id`) REFERENCES `uni_schemes` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Status events of a university student with reason and reference (U3).';

CREATE TABLE IF NOT EXISTS `uni_semester_registrations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `student_academic_id` INT UNSIGNED NOT NULL,
    `academy_year_id` INT NOT NULL,
    `term` ENUM('odd','even') NOT NULL,
    `semester_no` TINYINT UNSIGNED NOT NULL,
    `attempt` TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '2+ = repeating the semester',
    `kind` ENUM('regular','repeat','lateral','readmission') NOT NULL DEFAULT 'regular',
    `scheme_semester_id` INT UNSIGNED NOT NULL,
    `class_id` INT NOT NULL COMMENT 'Class the student is placed in (uni_structure_map)',
    `section_id` INT NULL DEFAULT NULL,
    `status` ENUM('provisional','registered','completed','cancelled') NOT NULL DEFAULT 'provisional' COMMENT 'provisional until fees are cleared or waived',
    `fee_status` ENUM('pending','cleared','waived') NOT NULL DEFAULT 'pending' COMMENT 'Recorded fee clearance (E3-Q4)',
    `fee_note` VARCHAR(255) NULL DEFAULT NULL,
    `fee_updated_by` INT NULL DEFAULT NULL,
    `fee_updated_at` DATETIME NULL DEFAULT NULL,
    `total_credits` DECIMAL(5,1) NOT NULL DEFAULT 0.0,
    `prev_semester_no` TINYINT UNSIGNED NULL DEFAULT NULL COMMENT 'Student current semester before this registration (restored on cancel)',
    `placement` ENUM('none','same_row','new_row') NOT NULL DEFAULT 'none' COMMENT 'How student_session was changed (E3-Q3)',
    `student_session_id` INT NULL DEFAULT NULL COMMENT 'student_session row the student is placed in',
    `prev_student_session_id` INT NULL DEFAULT NULL COMMENT 'new_row: the previous year row, set to Promoted',
    `prev_class_id` INT NULL DEFAULT NULL COMMENT 'same_row: class before the move',
    `prev_section_id` INT NULL DEFAULT NULL COMMENT 'same_row: section before the move',
    `student_history_id` INT NULL DEFAULT NULL COMMENT 'new_row: student_history row written (no FK: table missing in 2 tenants)',
    `overridden_checks` VARCHAR(255) NULL DEFAULT NULL COMMENT 'Comma list of eligibility checks the admin overrode',
    `override_reason` VARCHAR(500) NULL DEFAULT NULL,
    `cancel_reason` VARCHAR(500) NULL DEFAULT NULL,
    `registered_by` INT NULL DEFAULT NULL,
    `cancelled_by` INT NULL DEFAULT NULL,
    `cancelled_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `active_flag` TINYINT AS (IF(`status` = 'cancelled', NULL, 1)) VIRTUAL COMMENT 'NULL for cancelled rows, so they leave the unique keys',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_usr_term` (`student_academic_id`, `academy_year_id`, `term`, `active_flag`),
    UNIQUE KEY `uk_usr_attempt` (`student_academic_id`, `semester_no`, `attempt`, `active_flag`),
    KEY `idx_usr_class` (`academy_year_id`, `term`, `class_id`, `status`),
    KEY `idx_usr_class_fk` (`class_id`),
    KEY `idx_usr_section` (`section_id`),
    KEY `idx_usr_scheme_semester` (`scheme_semester_id`),
    KEY `idx_usr_fee` (`fk_branchID`, `fee_status`, `status`),
    KEY `idx_usr_session_row` (`student_session_id`),
    KEY `idx_usr_prev_session_row` (`prev_student_session_id`),
    KEY `idx_usr_prev_class` (`prev_class_id`),
    KEY `idx_usr_prev_section` (`prev_section_id`),
    CONSTRAINT `fk_usr_student` FOREIGN KEY (`student_academic_id`) REFERENCES `uni_student_academic` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_usr_year` FOREIGN KEY (`academy_year_id`) REFERENCES `academy_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_usr_scheme_semester` FOREIGN KEY (`scheme_semester_id`) REFERENCES `uni_scheme_semesters` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_usr_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_usr_section` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_usr_session_row` FOREIGN KEY (`student_session_id`) REFERENCES `student_session` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_usr_prev_session_row` FOREIGN KEY (`prev_student_session_id`) REFERENCES `student_session` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_usr_prev_class` FOREIGN KEY (`prev_class_id`) REFERENCES `classes` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_usr_prev_section` FOREIGN KEY (`prev_section_id`) REFERENCES `sections` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_usr_numbers` CHECK (`semester_no` >= 1 AND `attempt` >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Semester registration per student per academic year + term (U3).';

CREATE TABLE IF NOT EXISTS `uni_course_registrations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `semester_registration_id` INT UNSIGNED NOT NULL,
    `course_id` INT UNSIGNED NOT NULL,
    `scheme_slot_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Slot it fills; NULL for backlog / additional courses',
    `basket_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Elective basket it was chosen from (seat cap)',
    `kind` ENUM('core','elective','backlog','additional','audit') NOT NULL DEFAULT 'core',
    `credits` DECIMAL(4,1) NOT NULL COMMENT 'Course credits when registered',
    `status` ENUM('registered','dropped') NOT NULL DEFAULT 'registered',
    `drop_reason` VARCHAR(255) NULL DEFAULT NULL,
    `registered_by` INT NULL DEFAULT NULL,
    `dropped_by` INT NULL DEFAULT NULL,
    `dropped_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ucr_registration_course` (`semester_registration_id`, `course_id`),
    KEY `idx_ucr_course` (`course_id`, `status`),
    KEY `idx_ucr_basket` (`basket_id`, `course_id`, `status`),
    KEY `idx_ucr_slot` (`scheme_slot_id`),
    CONSTRAINT `fk_ucr_registration` FOREIGN KEY (`semester_registration_id`) REFERENCES `uni_semester_registrations` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ucr_course` FOREIGN KEY (`course_id`) REFERENCES `uni_courses` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ucr_slot` FOREIGN KEY (`scheme_slot_id`) REFERENCES `uni_scheme_slots` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ucr_basket` FOREIGN KEY (`basket_id`) REFERENCES `uni_elective_baskets` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Courses of a semester registration (U3).';

CREATE TABLE IF NOT EXISTS `uni_credit_transfers` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `student_academic_id` INT UNSIGNED NOT NULL,
    `source_type` ENUM('institution','mooc','abc','rpl','lateral_entry') NOT NULL,
    `source_institution` VARCHAR(200) NULL DEFAULT NULL COMMENT 'Institution / platform, e.g. SWAYAM',
    `source_course_code` VARCHAR(40) NULL DEFAULT NULL,
    `source_course_title` VARCHAR(200) NOT NULL,
    `credits` DECIMAL(4,1) NOT NULL,
    `grade` VARCHAR(5) NULL DEFAULT NULL,
    `grade_point` DECIMAL(4,2) NULL DEFAULT NULL,
    `mapped_course_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Course it replaces; NULL = free credits',
    `semester_no` TINYINT UNSIGNED NULL DEFAULT NULL COMMENT 'Semester it counts towards',
    `evidence_url` VARCHAR(500) NULL DEFAULT NULL,
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `status` ENUM('draft','in_approval','approved','rejected') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Latest approval run (M4)',
    `approved_at` DATETIME NULL DEFAULT NULL,
    `created_by` INT NULL DEFAULT NULL,
    `updated_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_uct_student` (`student_academic_id`, `status`),
    KEY `idx_uct_branch` (`fk_branchID`, `status`),
    KEY `idx_uct_course` (`mapped_course_id`),
    KEY `idx_uct_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_uct_student` FOREIGN KEY (`student_academic_id`) REFERENCES `uni_student_academic` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uct_course` FOREIGN KEY (`mapped_course_id`) REFERENCES `uni_courses` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uct_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uct_credits` CHECK (`credits` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Credit transfer / RPL / MOOC / lateral entry credits, approved through M4 (U3).';

CREATE TABLE IF NOT EXISTS `uni_abc_transactions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `student_academic_id` INT UNSIGNED NOT NULL,
    `txn_type` ENUM('deposit','redeem') NOT NULL,
    `credits` DECIMAL(5,1) NOT NULL,
    `academy_year_id` INT NULL DEFAULT NULL,
    `semester_no` TINYINT UNSIGNED NULL DEFAULT NULL,
    `credit_transfer_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Redemption backing an approved credit transfer',
    `abc_reference` VARCHAR(60) NULL DEFAULT NULL COMMENT 'Reference from the ABC portal',
    `status` ENUM('pending','uploaded','confirmed','failed') NOT NULL DEFAULT 'pending',
    `status_note` VARCHAR(255) NULL DEFAULT NULL,
    `upload_batch` VARCHAR(40) NULL DEFAULT NULL COMMENT 'CSV export batch',
    `created_by` INT NULL DEFAULT NULL,
    `updated_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_uabc_student` (`student_academic_id`),
    KEY `idx_uabc_status` (`fk_branchID`, `status`),
    KEY `idx_uabc_year` (`academy_year_id`),
    KEY `idx_uabc_transfer` (`credit_transfer_id`),
    CONSTRAINT `fk_uabc_student` FOREIGN KEY (`student_academic_id`) REFERENCES `uni_student_academic` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uabc_year` FOREIGN KEY (`academy_year_id`) REFERENCES `academy_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uabc_transfer` FOREIGN KEY (`credit_transfer_id`) REFERENCES `uni_credit_transfers` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uabc_credits` CHECK (`credits` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Academic Bank of Credits deposits / redemptions, recorded and exported as CSV (U3).';
-- @down
DROP TABLE IF EXISTS `uni_abc_transactions`;
DROP TABLE IF EXISTS `uni_credit_transfers`;
DROP TABLE IF EXISTS `uni_course_registrations`;
DROP TABLE IF EXISTS `uni_semester_registrations`;
DROP TABLE IF EXISTS `uni_student_status_history`;
DROP TABLE IF EXISTS `uni_student_academic`;
DROP TABLE IF EXISTS `uni_number_counters`;
DROP TABLE IF EXISTS `uni_number_series`;
