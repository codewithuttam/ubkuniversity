-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Design approved 2026-12-08 (docs/university/E5_U5a_Exam_Forms_Hall_Tickets_Design.html, E5-Q1..Q9).
-- On approval: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline), after 20261206_008.
-- =====================================================================================================
-- @name: University examinations part 1: sessions, timetable, exam forms and fees, centres, seating, invigilation, hall tickets
-- @module: ERP
-- @type: schema
-- @risk: low
-- @release: university-1.4
-- @description: Module U5a, the first part of the univexam domain next to the school exam module exammgmt_*, which is not touched (decision D6). univexam_sessions is one exam session per academic year + term and type (regular, supplementary, backlog, improvement) with its form window, exam dates, fee rule (DECIMAL(10,2)), exam-fee income ledger and invigilation rates; univexam_session_programmes the programme semesters it covers (optional fee override). univexam_slots (date + shift) and univexam_papers (one paper per course and paper type, in a slot or, for practicals, a date range) are the exam timetable. univexam_forms is one exam form per student per session with its seat number, status (draft, submitted, verified, approved, rejected) and fee; univexam_form_courses the courses on it with the eligibility found (attendance from the U4 freeze, registration, fees, student status) and any override. univexam_fee_payments records payments; each posts a Receipt voucher through the existing accounting where it is installed, and a cancel posts a reversal. univexam_centres + univexam_rooms (capacity and layout until M16), univexam_seating (seat per slot, room, row, column), univexam_invigilation (duty per slot and staff member with role and rate) and univexam_hall_tickets (versioned, QR token stored as a SHA-256 hash). Real foreign keys everywhere except the accounting ledger / voucher ids: account_ledgers and account_vouchers exist only in tenants with the accounting module (17 of 39 schemas on 2026-12-08), so those are indexed columns checked by the service. Session children are RESTRICT (a draft session is emptied by the service before it is deleted); form courses CASCADE with their form. New tables only; no existing table is altered.
-- @prerequisites: [{"type":"table_exists","table":"uni_attendance_summaries"},{"type":"table_exists","table":"uni_semester_registrations"},{"type":"table_exists","table":"uni_course_registrations"},{"type":"table_exists","table":"uni_courses"},{"type":"table_exists","table":"uni_programmes"},{"type":"table_exists","table":"uni_term_calendars"},{"type":"table_exists","table":"uni_org_units"},{"type":"table_exists","table":"academy_years"},{"type":"table_exists","table":"staff"}]
-- @verify: [{"type":"table_exists","table":"univexam_sessions"},{"type":"table_exists","table":"univexam_session_programmes"},{"type":"table_exists","table":"univexam_slots"},{"type":"table_exists","table":"univexam_papers"},{"type":"table_exists","table":"univexam_forms"},{"type":"table_exists","table":"univexam_form_courses"},{"type":"table_exists","table":"univexam_fee_payments"},{"type":"table_exists","table":"univexam_centres"},{"type":"table_exists","table":"univexam_rooms"},{"type":"table_exists","table":"univexam_seating"},{"type":"table_exists","table":"univexam_invigilation"},{"type":"table_exists","table":"univexam_hall_tickets"},{"type":"index_exists","table":"univexam_forms","index":"uk_uxf_session_student"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"univexam_sessions"},{"type":"table_not_exists","table":"univexam_forms"},{"type":"table_not_exists","table":"univexam_hall_tickets"}]
-- @recovery: All CREATEs use IF NOT EXISTS, so a failed job can be retried with mode full. errno 150 means academy_years or staff in that tenant is not InnoDB / INT id (all tenant schemas with a staff table checked on 2026-12-08: InnoDB INT). Rollback drops the U5a tables only. Vouchers already posted for exam fees stay in the books (reference_module univexam_fee / univexam_fee_reversal); roll back only before any fee is collected. Roll back 009 before 008.
-- @up
CREATE TABLE IF NOT EXISTS `univexam_sessions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `academy_year_id` INT NOT NULL,
    `term` ENUM('odd','even') NOT NULL,
    `exam_type` ENUM('regular','supplementary','backlog','improvement') NOT NULL DEFAULT 'regular',
    `code` VARCHAR(30) NOT NULL COMMENT 'e.g. 2025-ODD-REG',
    `name` VARCHAR(150) NOT NULL,
    `term_calendar_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'University term calendar whose exam window it follows',
    `status` ENUM('draft','forms_open','forms_closed','tickets_issued') NOT NULL DEFAULT 'draft',
    `forms_open_date` DATE NULL DEFAULT NULL,
    `forms_close_date` DATE NULL DEFAULT NULL,
    `late_close_date` DATE NULL DEFAULT NULL COMMENT 'Forms accepted with the late fee until this date',
    `exam_start` DATE NULL DEFAULT NULL,
    `exam_end` DATE NULL DEFAULT NULL,
    `timetable_published_at` DATETIME NULL DEFAULT NULL,
    `form_fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `course_fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Per course on the form',
    `late_fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `income_ledger_id` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'account_ledgers.id credited by exam fees (no FK: accounting is not installed in every tenant)',
    `rate_chief` DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Remuneration per duty',
    `rate_invigilator` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `rate_reliever` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `rate_squad` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `students_per_invigilator` SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    `notes` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NULL DEFAULT NULL,
    `updated_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uxs_code` (`fk_branchID`, `code`),
    KEY `idx_uxs_year` (`academy_year_id`, `term`, `exam_type`),
    KEY `idx_uxs_calendar` (`term_calendar_id`),
    KEY `idx_uxs_ledger` (`income_ledger_id`),
    CONSTRAINT `fk_uxs_year` FOREIGN KEY (`academy_year_id`) REFERENCES `academy_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxs_calendar` FOREIGN KEY (`term_calendar_id`) REFERENCES `uni_term_calendars` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uxs_dates` CHECK (
        (`forms_open_date` IS NULL OR `forms_close_date` IS NULL OR `forms_close_date` >= `forms_open_date`)
        AND (`late_close_date` IS NULL OR `forms_close_date` IS NULL OR `late_close_date` >= `forms_close_date`)
        AND (`exam_start` IS NULL OR `exam_end` IS NULL OR `exam_end` >= `exam_start`)
    ),
    CONSTRAINT `chk_uxs_money` CHECK (`form_fee` >= 0 AND `course_fee` >= 0 AND `late_fee` >= 0 AND `rate_chief` >= 0 AND `rate_invigilator` >= 0 AND `rate_reliever` >= 0 AND `rate_squad` >= 0 AND `students_per_invigilator` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='University exam session per academic year + term and type (U5a).';

CREATE TABLE IF NOT EXISTS `univexam_session_programmes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `session_id` INT UNSIGNED NOT NULL,
    `programme_id` INT UNSIGNED NOT NULL,
    `semester_no` TINYINT UNSIGNED NOT NULL,
    `form_fee` DECIMAL(10,2) NULL DEFAULT NULL COMMENT 'NULL = the session fee',
    `course_fee` DECIMAL(10,2) NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uxsp_session_programme` (`session_id`, `programme_id`, `semester_no`),
    KEY `idx_uxsp_programme` (`programme_id`),
    CONSTRAINT `fk_uxsp_session` FOREIGN KEY (`session_id`) REFERENCES `univexam_sessions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxsp_programme` FOREIGN KEY (`programme_id`) REFERENCES `uni_programmes` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uxsp_values` CHECK (`semester_no` >= 1 AND (`form_fee` IS NULL OR `form_fee` >= 0) AND (`course_fee` IS NULL OR `course_fee` >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Programme semesters an exam session covers (U5a).';

CREATE TABLE IF NOT EXISTS `univexam_slots` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `session_id` INT UNSIGNED NOT NULL,
    `exam_date` DATE NOT NULL,
    `shift` VARCHAR(30) NOT NULL COMMENT 'e.g. Morning',
    `start_time` TIME NOT NULL,
    `end_time` TIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uxsl_session_start` (`session_id`, `exam_date`, `start_time`),
    CONSTRAINT `fk_uxsl_session` FOREIGN KEY (`session_id`) REFERENCES `univexam_sessions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uxsl_time` CHECK (`end_time` > `start_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Exam timetable slots: date + shift (U5a).';

CREATE TABLE IF NOT EXISTS `univexam_papers` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `session_id` INT UNSIGNED NOT NULL,
    `course_id` INT UNSIGNED NOT NULL,
    `paper_type` ENUM('theory','practical') NOT NULL DEFAULT 'theory',
    `slot_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'NULL only for a practical held over a date range',
    `practical_from` DATE NULL DEFAULT NULL,
    `practical_to` DATE NULL DEFAULT NULL,
    `max_marks` DECIMAL(6,2) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uxp_session_course` (`session_id`, `course_id`, `paper_type`),
    KEY `idx_uxp_slot` (`slot_id`),
    KEY `idx_uxp_course` (`course_id`),
    CONSTRAINT `fk_uxp_session` FOREIGN KEY (`session_id`) REFERENCES `univexam_sessions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxp_course` FOREIGN KEY (`course_id`) REFERENCES `uni_courses` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxp_slot` FOREIGN KEY (`slot_id`) REFERENCES `univexam_slots` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uxp_when` CHECK (
        `max_marks` > 0
        AND (`slot_id` IS NOT NULL OR (`paper_type` = 'practical' AND `practical_from` IS NOT NULL AND `practical_to` IS NOT NULL AND `practical_to` >= `practical_from`))
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Exam papers: one per course and paper type in a session (U5a).';

CREATE TABLE IF NOT EXISTS `univexam_forms` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `session_id` INT UNSIGNED NOT NULL,
    `student_academic_id` INT UNSIGNED NOT NULL,
    `semester_registration_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Regular sessions: the registration it was made from',
    `programme_id` INT UNSIGNED NOT NULL,
    `semester_no` TINYINT UNSIGNED NOT NULL,
    `seat_no` VARCHAR(40) NULL DEFAULT NULL COMMENT 'Given on approval from number series exam_seat',
    `status` ENUM('draft','submitted','verified','approved','rejected') NOT NULL DEFAULT 'draft',
    `fee_form` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `fee_courses` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `fee_late` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `fee_total` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `fee_paid` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `fee_status` ENUM('pending','paid','waived') NOT NULL DEFAULT 'pending',
    `waiver_reason` VARCHAR(255) NULL DEFAULT NULL,
    `reject_reason` VARCHAR(500) NULL DEFAULT NULL,
    `submitted_by` INT NULL DEFAULT NULL,
    `submitted_at` DATETIME NULL DEFAULT NULL,
    `verified_by` INT NULL DEFAULT NULL,
    `verified_at` DATETIME NULL DEFAULT NULL,
    `approved_by` INT NULL DEFAULT NULL,
    `approved_at` DATETIME NULL DEFAULT NULL,
    `created_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uxf_session_student` (`session_id`, `student_academic_id`),
    UNIQUE KEY `uk_uxf_seat` (`session_id`, `seat_no`),
    KEY `idx_uxf_list` (`session_id`, `programme_id`, `semester_no`, `status`),
    KEY `idx_uxf_student` (`student_academic_id`),
    KEY `idx_uxf_registration` (`semester_registration_id`),
    KEY `idx_uxf_programme` (`programme_id`),
    CONSTRAINT `fk_uxf_session` FOREIGN KEY (`session_id`) REFERENCES `univexam_sessions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxf_student` FOREIGN KEY (`student_academic_id`) REFERENCES `uni_student_academic` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxf_registration` FOREIGN KEY (`semester_registration_id`) REFERENCES `uni_semester_registrations` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxf_programme` FOREIGN KEY (`programme_id`) REFERENCES `uni_programmes` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uxf_fee` CHECK (`fee_form` >= 0 AND `fee_courses` >= 0 AND `fee_late` >= 0 AND `fee_total` = `fee_form` + `fee_courses` + `fee_late` AND `fee_paid` >= 0 AND `semester_no` >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Exam form of a student for an exam session (U5a).';

CREATE TABLE IF NOT EXISTS `univexam_form_courses` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `form_id` INT UNSIGNED NOT NULL,
    `course_id` INT UNSIGNED NOT NULL,
    `course_registration_id` INT UNSIGNED NULL DEFAULT NULL,
    `kind` ENUM('regular','backlog','improvement') NOT NULL DEFAULT 'regular',
    `attendance_summary_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Frozen attendance row used (U4)',
    `attendance_result` VARCHAR(20) NULL DEFAULT NULL,
    `eligible` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'After any override',
    `reasons` VARCHAR(255) NULL DEFAULT NULL COMMENT 'Comma list of failed checks, e.g. ATTENDANCE_SHORTAGE,FEES_PENDING',
    `override_reason` VARCHAR(500) NULL DEFAULT NULL,
    `overridden_by` INT NULL DEFAULT NULL,
    `overridden_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uxfc_form_course` (`form_id`, `course_id`),
    KEY `idx_uxfc_course` (`course_id`, `eligible`),
    KEY `idx_uxfc_course_reg` (`course_registration_id`),
    KEY `idx_uxfc_summary` (`attendance_summary_id`),
    CONSTRAINT `fk_uxfc_form` FOREIGN KEY (`form_id`) REFERENCES `univexam_forms` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_uxfc_course` FOREIGN KEY (`course_id`) REFERENCES `uni_courses` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxfc_course_reg` FOREIGN KEY (`course_registration_id`) REFERENCES `uni_course_registrations` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxfc_summary` FOREIGN KEY (`attendance_summary_id`) REFERENCES `uni_attendance_summaries` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Courses on an exam form with their eligibility (U5a).';

CREATE TABLE IF NOT EXISTS `univexam_fee_payments` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `form_id` INT UNSIGNED NOT NULL,
    `amount` DECIMAL(10,2) NOT NULL,
    `paid_on` DATE NOT NULL,
    `mode` ENUM('cash','bank','online','dd','other') NOT NULL DEFAULT 'cash',
    `reference` VARCHAR(100) NULL DEFAULT NULL COMMENT 'Bank / online reference, DD number',
    `payment_ledger_id` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'account_ledgers.id debited (cash / bank)',
    `income_ledger_id` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'account_ledgers.id credited',
    `voucher_id` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'account_vouchers.id of the Receipt; NULL where accounting is not installed',
    `status` ENUM('active','cancelled') NOT NULL DEFAULT 'active',
    `cancel_reason` VARCHAR(255) NULL DEFAULT NULL,
    `reversal_voucher_id` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'account_vouchers.id of the reversing Payment voucher',
    `cancelled_by` INT NULL DEFAULT NULL,
    `cancelled_at` DATETIME NULL DEFAULT NULL,
    `created_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_uxfp_form` (`form_id`, `status`),
    KEY `idx_uxfp_date` (`paid_on`),
    KEY `idx_uxfp_voucher` (`voucher_id`),
    KEY `idx_uxfp_reversal` (`reversal_voucher_id`),
    KEY `idx_uxfp_payment_ledger` (`payment_ledger_id`),
    KEY `idx_uxfp_income_ledger` (`income_ledger_id`),
    CONSTRAINT `fk_uxfp_form` FOREIGN KEY (`form_id`) REFERENCES `univexam_forms` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uxfp_amount` CHECK (`amount` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Exam fee payments; each posts a Receipt voucher where accounting is installed (U5a).';

CREATE TABLE IF NOT EXISTS `univexam_centres` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `code` VARCHAR(20) NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `org_unit_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Campus it is on; NULL = outside venue',
    `address` VARCHAR(300) NULL DEFAULT NULL,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uxc_code` (`fk_branchID`, `code`),
    KEY `idx_uxc_unit` (`org_unit_id`),
    CONSTRAINT `fk_uxc_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Exam centres (U5a).';

CREATE TABLE IF NOT EXISTS `univexam_rooms` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `centre_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(60) NOT NULL,
    `seat_rows` TINYINT UNSIGNED NOT NULL,
    `seat_cols` TINYINT UNSIGNED NOT NULL,
    `capacity` SMALLINT UNSIGNED NOT NULL COMMENT 'Seats used, at most rows x columns',
    `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Order rooms are filled in',
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uxr_centre_name` (`centre_id`, `name`),
    CONSTRAINT `fk_uxr_centre` FOREIGN KEY (`centre_id`) REFERENCES `univexam_centres` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uxr_size` CHECK (`seat_rows` > 0 AND `seat_cols` > 0 AND `capacity` > 0 AND `capacity` <= `seat_rows` * `seat_cols`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Exam rooms with capacity and layout, until M16 (U5a).';

CREATE TABLE IF NOT EXISTS `univexam_seating` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `session_id` INT UNSIGNED NOT NULL,
    `slot_id` INT UNSIGNED NOT NULL,
    `room_id` INT UNSIGNED NOT NULL,
    `seat_row` TINYINT UNSIGNED NOT NULL,
    `seat_col` TINYINT UNSIGNED NOT NULL,
    `form_course_id` INT UNSIGNED NOT NULL,
    `paper_id` INT UNSIGNED NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uxst_seat` (`slot_id`, `room_id`, `seat_row`, `seat_col`),
    UNIQUE KEY `uk_uxst_student` (`slot_id`, `form_course_id`),
    KEY `idx_uxst_session` (`session_id`),
    KEY `idx_uxst_room` (`room_id`),
    KEY `idx_uxst_form_course` (`form_course_id`),
    KEY `idx_uxst_paper` (`paper_id`),
    CONSTRAINT `fk_uxst_session` FOREIGN KEY (`session_id`) REFERENCES `univexam_sessions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxst_slot` FOREIGN KEY (`slot_id`) REFERENCES `univexam_slots` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxst_room` FOREIGN KEY (`room_id`) REFERENCES `univexam_rooms` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxst_form_course` FOREIGN KEY (`form_course_id`) REFERENCES `univexam_form_courses` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxst_paper` FOREIGN KEY (`paper_id`) REFERENCES `univexam_papers` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uxst_seat` CHECK (`seat_row` > 0 AND `seat_col` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Seating plan: seat per slot, room, row and column (U5a).';

CREATE TABLE IF NOT EXISTS `univexam_invigilation` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `session_id` INT UNSIGNED NOT NULL,
    `slot_id` INT UNSIGNED NOT NULL,
    `centre_id` INT UNSIGNED NOT NULL,
    `room_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'NULL = whole centre (chief superintendent, squad)',
    `staff_id` INT NOT NULL,
    `role` ENUM('chief','invigilator','reliever','squad') NOT NULL DEFAULT 'invigilator',
    `rate` DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Remuneration for this duty (from the session rate)',
    `status` ENUM('assigned','done','absent') NOT NULL DEFAULT 'assigned',
    `remarks` VARCHAR(255) NULL DEFAULT NULL,
    `created_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uxi_slot_staff` (`slot_id`, `staff_id`),
    KEY `idx_uxi_session` (`session_id`, `staff_id`),
    KEY `idx_uxi_centre` (`centre_id`),
    KEY `idx_uxi_room` (`room_id`),
    KEY `idx_uxi_staff` (`staff_id`),
    CONSTRAINT `fk_uxi_session` FOREIGN KEY (`session_id`) REFERENCES `univexam_sessions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxi_slot` FOREIGN KEY (`slot_id`) REFERENCES `univexam_slots` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxi_centre` FOREIGN KEY (`centre_id`) REFERENCES `univexam_centres` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxi_room` FOREIGN KEY (`room_id`) REFERENCES `univexam_rooms` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxi_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uxi_rate` CHECK (`rate` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Invigilation duties with role and remuneration rate (U5a).';

CREATE TABLE IF NOT EXISTS `univexam_hall_tickets` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `form_id` INT UNSIGNED NOT NULL,
    `version` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    `token_hash` CHAR(64) NOT NULL COMMENT 'SHA-256 of the random part of the QR token',
    `issued_by` INT NULL DEFAULT NULL,
    `issued_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `cancelled_at` DATETIME NULL DEFAULT NULL,
    `cancel_reason` VARCHAR(255) NULL DEFAULT NULL,
    `active_flag` TINYINT AS (IF(`cancelled_at` IS NULL, 1, NULL)) VIRTUAL COMMENT 'One valid hall ticket per form',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uxh_token` (`token_hash`),
    UNIQUE KEY `uk_uxh_form_version` (`form_id`, `version`),
    UNIQUE KEY `uk_uxh_active` (`form_id`, `active_flag`),
    CONSTRAINT `fk_uxh_form` FOREIGN KEY (`form_id`) REFERENCES `univexam_forms` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Hall tickets, versioned; the QR token is stored only as a hash (U5a).';
-- @down
DROP TABLE IF EXISTS `univexam_hall_tickets`;
DROP TABLE IF EXISTS `univexam_invigilation`;
DROP TABLE IF EXISTS `univexam_seating`;
DROP TABLE IF EXISTS `univexam_rooms`;
DROP TABLE IF EXISTS `univexam_centres`;
DROP TABLE IF EXISTS `univexam_fee_payments`;
DROP TABLE IF EXISTS `univexam_form_courses`;
DROP TABLE IF EXISTS `univexam_forms`;
DROP TABLE IF EXISTS `univexam_papers`;
DROP TABLE IF EXISTS `univexam_slots`;
DROP TABLE IF EXISTS `univexam_session_programmes`;
DROP TABLE IF EXISTS `univexam_sessions`;
