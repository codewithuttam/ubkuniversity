-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Design approved 2026-12-08 (docs/university/E5_U5b_Question_Papers_Marks_Design.html, E5b-Q1..Q10).
-- On approval: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline), after 20261208_009.
-- =====================================================================================================
-- @name: University examinations part 2: examiners, question papers, exam-day attendance, unfair means, answer books, valuation, internal marks, moderation, locked marks
-- @module: ERP
-- @type: schema
-- @risk: low
-- @release: university-1.5
-- @description: Module U5b, the second part of the univexam domain (exammgmt_* is not touched, decision D6). univexam_examiners is one register of staff and external examiners; univexam_appointments appoints them per paper as setter, moderator, evaluator or practical examiner with a remuneration rate. univexam_question_sets holds question-paper sets as files encrypted at rest (AES-256-GCM with the environment key UNIVEXAM_SECRET_KEY; only the path and SHA-256 are stored), versioned, moderated, one chosen per paper; univexam_qp_access_log records every upload, view, download, choice and release (insert only). univexam_attendance is exam-day attendance per paper and student course (seat from U5a seating for theory) with the answer-book number; univexam_ufm_cases + univexam_ufm_evidence are unfair-means cases decided through the M4 approval chain uni_ufm_case. univexam_answer_books gives each present theory answer book a dummy number (unique per session); univexam_bundles groups books per valuation round and evaluator; univexam_valuations holds the marks of each round (1, 2 and a third when the first two differ too much); univexam_practical_marks the practical / viva marks. univexam_internal_sheets / _components / _marks are the internal marks per course, class section and term, approved through the M4 chain uni_internal_marks. univexam_moderations is paper-wide moderation through uni_marks_moderation. univexam_marks is the locked marks row per form course that U5c reads; univexam_mark_changes is the insert-only log of every change after a lock. Adds valuation, rounding, dummy-number, bundle, question-paper release and examiner-rate settings to univexam_sessions, and marks / attendance lock columns to univexam_papers (both created by 009, which has not run on any tenant yet; all new columns have defaults). Real foreign keys everywhere; history tables never cascade. No existing ERP table is altered.
-- @prerequisites: [{"type":"table_exists","table":"univexam_sessions"},{"type":"table_exists","table":"univexam_papers"},{"type":"table_exists","table":"univexam_form_courses"},{"type":"table_exists","table":"univexam_seating"},{"type":"table_exists","table":"uni_course_registrations"},{"type":"table_exists","table":"uni_workflow_instances"},{"type":"table_exists","table":"classes"},{"type":"table_exists","table":"sections"},{"type":"table_exists","table":"staff"}]
-- @verify: [{"type":"table_exists","table":"univexam_examiners"},{"type":"table_exists","table":"univexam_appointments"},{"type":"table_exists","table":"univexam_question_sets"},{"type":"table_exists","table":"univexam_qp_access_log"},{"type":"table_exists","table":"univexam_attendance"},{"type":"table_exists","table":"univexam_ufm_cases"},{"type":"table_exists","table":"univexam_ufm_evidence"},{"type":"table_exists","table":"univexam_bundles"},{"type":"table_exists","table":"univexam_answer_books"},{"type":"table_exists","table":"univexam_valuations"},{"type":"table_exists","table":"univexam_practical_marks"},{"type":"table_exists","table":"univexam_internal_sheets"},{"type":"table_exists","table":"univexam_internal_components"},{"type":"table_exists","table":"univexam_internal_marks"},{"type":"table_exists","table":"univexam_moderations"},{"type":"table_exists","table":"univexam_marks"},{"type":"table_exists","table":"univexam_mark_changes"},{"type":"column_exists","table":"univexam_sessions","column":"valuation_mode"},{"type":"column_exists","table":"univexam_papers","column":"marks_status"},{"type":"trigger_exists","name":"trg_uxqal_no_update"},{"type":"trigger_exists","name":"trg_uxmc_no_delete"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"univexam_examiners"},{"type":"table_not_exists","table":"univexam_marks"},{"type":"column_not_exists","table":"univexam_sessions","column":"valuation_mode"},{"type":"column_not_exists","table":"univexam_papers","column":"marks_status"}]
-- @recovery: CREATE TABLE uses IF NOT EXISTS and triggers are dropped before being created. The two ALTER TABLE statements (one per table, each atomic in MySQL 8) cannot be repeated, so after a partial failure retry with mode resume (continue from the failed statement), not full. errno 150 means classes, sections or staff in that tenant is not InnoDB / INT id. Rollback drops the U5b tables and the added columns; encrypted files under secure/univexam/ are not deleted by the rollback. Roll back 010 before 009. To clean test rows from univexam_qp_access_log or univexam_mark_changes an operator must drop their triggers by hand and recreate them afterwards.
-- @up
CREATE TABLE IF NOT EXISTS `univexam_examiners` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `staff_id` INT NULL DEFAULT NULL COMMENT 'Internal examiner; NULL = external person (no login)',
    `name` VARCHAR(150) NOT NULL,
    `institution` VARCHAR(200) NULL DEFAULT NULL,
    `designation` VARCHAR(100) NULL DEFAULT NULL,
    `email` VARCHAR(150) NULL DEFAULT NULL,
    `mobile` VARCHAR(20) NULL DEFAULT NULL,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uxe_staff` (`fk_branchID`, `staff_id`),
    KEY `idx_uxe_staff` (`staff_id`),
    KEY `idx_uxe_name` (`fk_branchID`, `status`, `name`),
    CONSTRAINT `fk_uxe_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Examiner register: staff and external examiners (U5b).';

CREATE TABLE IF NOT EXISTS `univexam_appointments` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `paper_id` INT UNSIGNED NOT NULL,
    `examiner_id` INT UNSIGNED NOT NULL,
    `role` ENUM('setter','moderator','evaluator','practical_internal','practical_external') NOT NULL,
    `rate` DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Per set (setter), per paper (moderator), per answer book (evaluator), per student (practical)',
    `status` ENUM('active','withdrawn') NOT NULL DEFAULT 'active',
    `confirmed_at` DATETIME NULL DEFAULT NULL COMMENT 'Practical examiners: marks sheet confirmed',
    `remarks` VARCHAR(255) NULL DEFAULT NULL,
    `created_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uxa_paper_examiner_role` (`paper_id`, `examiner_id`, `role`),
    KEY `idx_uxa_examiner` (`examiner_id`, `status`),
    CONSTRAINT `fk_uxa_paper` FOREIGN KEY (`paper_id`) REFERENCES `univexam_papers` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxa_examiner` FOREIGN KEY (`examiner_id`) REFERENCES `univexam_examiners` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uxa_rate` CHECK (`rate` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Examiner appointments per paper and role (U5b).';

CREATE TABLE IF NOT EXISTS `univexam_question_sets` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `paper_id` INT UNSIGNED NOT NULL,
    `set_code` VARCHAR(5) NOT NULL COMMENT 'A, B, C ...',
    `version` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    `setter_appointment_id` INT UNSIGNED NOT NULL,
    `file_path` VARCHAR(255) NOT NULL COMMENT 'Encrypted file, relative to the exam vault (secure/univexam/)',
    `file_name` VARCHAR(150) NOT NULL COMMENT 'Original file name',
    `sha256` CHAR(64) NOT NULL COMMENT 'Of the plain PDF',
    `size_bytes` INT UNSIGNED NOT NULL,
    `status` ENUM('uploaded','approved','returned','superseded') NOT NULL DEFAULT 'uploaded',
    `moderator_appointment_id` INT UNSIGNED NULL DEFAULT NULL,
    `moderator_notes` VARCHAR(1000) NULL DEFAULT NULL,
    `moderated_at` DATETIME NULL DEFAULT NULL,
    `is_chosen` TINYINT(1) NOT NULL DEFAULT 0,
    `chosen_flag` TINYINT AS (IF(`is_chosen` = 1, 1, NULL)) VIRTUAL COMMENT 'One chosen set per paper',
    `chosen_by` INT NULL DEFAULT NULL,
    `chosen_at` DATETIME NULL DEFAULT NULL,
    `released_at` DATETIME NULL DEFAULT NULL COMMENT 'Released early by the exam office; otherwise it opens before the slot',
    `uploaded_by` INT NULL DEFAULT NULL,
    `on_behalf` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = uploaded by the exam office for an external setter',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uxqs_paper_set_version` (`paper_id`, `set_code`, `version`),
    UNIQUE KEY `uk_uxqs_chosen` (`paper_id`, `chosen_flag`),
    KEY `idx_uxqs_setter` (`setter_appointment_id`),
    KEY `idx_uxqs_moderator` (`moderator_appointment_id`),
    CONSTRAINT `fk_uxqs_paper` FOREIGN KEY (`paper_id`) REFERENCES `univexam_papers` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxqs_setter` FOREIGN KEY (`setter_appointment_id`) REFERENCES `univexam_appointments` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxqs_moderator` FOREIGN KEY (`moderator_appointment_id`) REFERENCES `univexam_appointments` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uxqs_chosen` CHECK (`is_chosen` = 0 OR `status` = 'approved')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Question-paper sets, encrypted at rest (U5b).';

CREATE TABLE IF NOT EXISTS `univexam_qp_access_log` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `question_set_id` INT UNSIGNED NOT NULL,
    `action` ENUM('upload','view','download','approve','return','choose','release') NOT NULL,
    `user_id` INT NOT NULL,
    `user_type` ENUM('admin','staff') NOT NULL,
    `centre_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Download by a chief superintendent',
    `ip` VARCHAR(45) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_uxqal_set` (`question_set_id`, `created_at`),
    KEY `idx_uxqal_centre` (`centre_id`),
    CONSTRAINT `fk_uxqal_set` FOREIGN KEY (`question_set_id`) REFERENCES `univexam_question_sets` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxqal_centre` FOREIGN KEY (`centre_id`) REFERENCES `univexam_centres` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Question-paper access log (U5b). Insert only: triggers refuse UPDATE and DELETE.';

DROP TRIGGER IF EXISTS `trg_uxqal_no_update`;
CREATE TRIGGER `trg_uxqal_no_update` BEFORE UPDATE ON `univexam_qp_access_log` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'univexam_qp_access_log is an audit trail: rows cannot be changed';
DROP TRIGGER IF EXISTS `trg_uxqal_no_delete`;
CREATE TRIGGER `trg_uxqal_no_delete` BEFORE DELETE ON `univexam_qp_access_log` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'univexam_qp_access_log is an audit trail: rows cannot be deleted';

CREATE TABLE IF NOT EXISTS `univexam_attendance` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `session_id` INT UNSIGNED NOT NULL,
    `paper_id` INT UNSIGNED NOT NULL,
    `form_course_id` INT UNSIGNED NOT NULL,
    `seating_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Theory: the U5a seat; NULL for practicals',
    `status` ENUM('present','absent') NOT NULL,
    `answer_book_no` VARCHAR(30) NULL DEFAULT NULL COMMENT 'Printed serial of the answer book (theory, present)',
    `supplements` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Supplementary sheets attached',
    `marked_by` INT NULL DEFAULT NULL,
    `marked_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uxat_paper_student` (`paper_id`, `form_course_id`),
    UNIQUE KEY `uk_uxat_book` (`session_id`, `answer_book_no`),
    KEY `idx_uxat_form_course` (`form_course_id`),
    KEY `idx_uxat_seating` (`seating_id`),
    CONSTRAINT `fk_uxat_session` FOREIGN KEY (`session_id`) REFERENCES `univexam_sessions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxat_paper` FOREIGN KEY (`paper_id`) REFERENCES `univexam_papers` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxat_form_course` FOREIGN KEY (`form_course_id`) REFERENCES `univexam_form_courses` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxat_seating` FOREIGN KEY (`seating_id`) REFERENCES `univexam_seating` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uxat_book` CHECK (`status` = 'present' OR (`answer_book_no` IS NULL AND `supplements` = 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Exam-day attendance per paper and student course (U5b).';

CREATE TABLE IF NOT EXISTS `univexam_ufm_cases` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `session_id` INT UNSIGNED NOT NULL,
    `paper_id` INT UNSIGNED NOT NULL,
    `form_course_id` INT UNSIGNED NOT NULL,
    `reported_by_staff_id` INT NULL DEFAULT NULL COMMENT 'Invigilator / squad; NULL when the administrator reported it',
    `reported_by` INT NOT NULL,
    `description` TEXT NOT NULL,
    `material_seized` VARCHAR(500) NULL DEFAULT NULL,
    `status` ENUM('reported','hearing','in_approval','decided','dropped') NOT NULL DEFAULT 'reported',
    `hearing_date` DATE NULL DEFAULT NULL,
    `penalty` ENUM('none','warning','cancel_paper','cancel_session','debar') NULL DEFAULT NULL COMMENT 'Proposed, then decided; none = dropped',
    `debar_sessions` TINYINT UNSIGNED NULL DEFAULT NULL,
    `decision_notes` VARCHAR(1000) NULL DEFAULT NULL,
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `decided_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_uxu_session` (`session_id`, `status`),
    KEY `idx_uxu_paper` (`paper_id`),
    KEY `idx_uxu_form_course` (`form_course_id`, `status`),
    KEY `idx_uxu_staff` (`reported_by_staff_id`),
    KEY `idx_uxu_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_uxu_session` FOREIGN KEY (`session_id`) REFERENCES `univexam_sessions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxu_paper` FOREIGN KEY (`paper_id`) REFERENCES `univexam_papers` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxu_form_course` FOREIGN KEY (`form_course_id`) REFERENCES `univexam_form_courses` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxu_staff` FOREIGN KEY (`reported_by_staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxu_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uxu_debar` CHECK (`penalty` IS NULL OR (`penalty` = 'debar') = (IFNULL(`debar_sessions`, 0) > 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Unfair-means cases, decided through M4 uni_ufm_case (U5b).';

CREATE TABLE IF NOT EXISTS `univexam_ufm_evidence` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `case_id` INT UNSIGNED NOT NULL,
    `file_path` VARCHAR(255) NOT NULL COMMENT 'Encrypted file, relative to the exam vault',
    `file_name` VARCHAR(150) NOT NULL,
    `mime_type` VARCHAR(100) NOT NULL,
    `sha256` CHAR(64) NOT NULL,
    `size_bytes` INT UNSIGNED NOT NULL,
    `uploaded_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_uxue_case` (`case_id`),
    CONSTRAINT `fk_uxue_case` FOREIGN KEY (`case_id`) REFERENCES `univexam_ufm_cases` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Unfair-means evidence files, encrypted at rest (U5b).';

CREATE TABLE IF NOT EXISTS `univexam_bundles` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `paper_id` INT UNSIGNED NOT NULL,
    `bundle_no` SMALLINT UNSIGNED NOT NULL,
    `round` TINYINT UNSIGNED NOT NULL COMMENT '1, 2 (double valuation) or 3 (third valuation)',
    `appointment_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Evaluator',
    `status` ENUM('open','assigned','submitted') NOT NULL DEFAULT 'open',
    `assigned_at` DATETIME NULL DEFAULT NULL,
    `submitted_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uxb_paper_round_no` (`paper_id`, `round`, `bundle_no`),
    KEY `idx_uxb_appointment` (`appointment_id`, `status`),
    CONSTRAINT `fk_uxb_paper` FOREIGN KEY (`paper_id`) REFERENCES `univexam_papers` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxb_appointment` FOREIGN KEY (`appointment_id`) REFERENCES `univexam_appointments` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uxb_round` CHECK (`round` BETWEEN 1 AND 3 AND `bundle_no` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Answer-book bundles per valuation round and evaluator (U5b).';

CREATE TABLE IF NOT EXISTS `univexam_answer_books` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `session_id` INT UNSIGNED NOT NULL,
    `paper_id` INT UNSIGNED NOT NULL,
    `attendance_id` INT UNSIGNED NOT NULL,
    `dummy_no` VARCHAR(60) NOT NULL COMMENT 'Random 7 digits, or seat number/paper when dummy numbers are off',
    `bundle_no` SMALLINT UNSIGNED NOT NULL COMMENT 'Physical bundle (rounds 1 and 2)',
    `final_marks` DECIMAL(6,2) NULL DEFAULT NULL COMMENT 'After valuation rules and rounding, before moderation',
    `status` ENUM('pending','third_needed','final') NOT NULL DEFAULT 'pending',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uxab_attendance` (`attendance_id`),
    UNIQUE KEY `uk_uxab_dummy` (`session_id`, `dummy_no`),
    KEY `idx_uxab_paper` (`paper_id`, `bundle_no`),
    CONSTRAINT `fk_uxab_session` FOREIGN KEY (`session_id`) REFERENCES `univexam_sessions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxab_paper` FOREIGN KEY (`paper_id`) REFERENCES `univexam_papers` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxab_attendance` FOREIGN KEY (`attendance_id`) REFERENCES `univexam_attendance` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uxab_marks` CHECK (`final_marks` IS NULL OR `final_marks` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Theory answer books with their dummy numbers (U5b). The dummy-to-student key is only shown to the exam office.';

CREATE TABLE IF NOT EXISTS `univexam_valuations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `answer_book_id` INT UNSIGNED NOT NULL,
    `round` TINYINT UNSIGNED NOT NULL,
    `bundle_id` INT UNSIGNED NOT NULL,
    `marks` DECIMAL(6,2) NULL DEFAULT NULL,
    `entered_by` INT NULL DEFAULT NULL,
    `on_behalf` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = entered by the exam office for the evaluator',
    `entered_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uxv_book_round` (`answer_book_id`, `round`),
    KEY `idx_uxv_bundle` (`bundle_id`),
    CONSTRAINT `fk_uxv_book` FOREIGN KEY (`answer_book_id`) REFERENCES `univexam_answer_books` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_uxv_bundle` FOREIGN KEY (`bundle_id`) REFERENCES `univexam_bundles` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uxv_values` CHECK (`round` BETWEEN 1 AND 3 AND (`marks` IS NULL OR `marks` >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Marks of each valuation round per answer book (U5b).';

CREATE TABLE IF NOT EXISTS `univexam_practical_marks` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `paper_id` INT UNSIGNED NOT NULL,
    `form_course_id` INT UNSIGNED NOT NULL,
    `marks` DECIMAL(6,2) NOT NULL,
    `entered_by` INT NULL DEFAULT NULL,
    `on_behalf` TINYINT(1) NOT NULL DEFAULT 0,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uxpm_paper_student` (`paper_id`, `form_course_id`),
    KEY `idx_uxpm_form_course` (`form_course_id`),
    CONSTRAINT `fk_uxpm_paper` FOREIGN KEY (`paper_id`) REFERENCES `univexam_papers` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxpm_form_course` FOREIGN KEY (`form_course_id`) REFERENCES `univexam_form_courses` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uxpm_marks` CHECK (`marks` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Practical / viva marks of present students (attendance in univexam_attendance) (U5b).';

CREATE TABLE IF NOT EXISTS `univexam_internal_sheets` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `course_id` INT UNSIGNED NOT NULL,
    `academy_year_id` INT NOT NULL,
    `term` ENUM('odd','even') NOT NULL,
    `class_id` INT NOT NULL,
    `section_id` INT NULL DEFAULT NULL,
    `section_key` INT AS (IFNULL(`section_id`, 0)) STORED COMMENT 'Unique key part: NULL section = 0',
    `teacher_staff_id` INT NULL DEFAULT NULL,
    `max_total` DECIMAL(6,2) NOT NULL COMMENT 'The course max_internal when the sheet was made',
    `status` ENUM('draft','in_approval','approved') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `approved_at` DATETIME NULL DEFAULT NULL,
    `unlock_reason` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NULL DEFAULT NULL,
    `updated_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uxis_sheet` (`course_id`, `academy_year_id`, `term`, `class_id`, `section_key`),
    KEY `idx_uxis_list` (`fk_branchID`, `academy_year_id`, `term`, `status`),
    KEY `idx_uxis_year` (`academy_year_id`),
    KEY `idx_uxis_class` (`class_id`),
    KEY `idx_uxis_section` (`section_id`),
    KEY `idx_uxis_teacher` (`teacher_staff_id`),
    KEY `idx_uxis_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_uxis_course` FOREIGN KEY (`course_id`) REFERENCES `uni_courses` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxis_year` FOREIGN KEY (`academy_year_id`) REFERENCES `academy_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxis_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxis_section` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxis_teacher` FOREIGN KEY (`teacher_staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxis_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uxis_max` CHECK (`max_total` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Internal-marks sheet per course, class section and term; approved through M4 uni_internal_marks (U5b).';

CREATE TABLE IF NOT EXISTS `univexam_internal_components` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `sheet_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(60) NOT NULL,
    `max_marks` DECIMAL(6,2) NOT NULL,
    `sort_order` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uxic_sheet_name` (`sheet_id`, `name`),
    CONSTRAINT `fk_uxic_sheet` FOREIGN KEY (`sheet_id`) REFERENCES `univexam_internal_sheets` (`id`) ON DELETE CASCADE,
    CONSTRAINT `chk_uxic_max` CHECK (`max_marks` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Components of an internal-marks sheet; maximums add up to the sheet total (U5b).';

CREATE TABLE IF NOT EXISTS `univexam_internal_marks` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `sheet_id` INT UNSIGNED NOT NULL,
    `component_id` INT UNSIGNED NOT NULL,
    `course_registration_id` INT UNSIGNED NOT NULL,
    `marks` DECIMAL(6,2) NULL DEFAULT NULL,
    `status` ENUM('marked','absent','exempt') NOT NULL DEFAULT 'marked',
    `entered_by` INT NULL DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uxim_component_student` (`component_id`, `course_registration_id`),
    KEY `idx_uxim_sheet` (`sheet_id`),
    KEY `idx_uxim_course_reg` (`course_registration_id`),
    CONSTRAINT `fk_uxim_sheet` FOREIGN KEY (`sheet_id`) REFERENCES `univexam_internal_sheets` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_uxim_component` FOREIGN KEY (`component_id`) REFERENCES `univexam_internal_components` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_uxim_course_reg` FOREIGN KEY (`course_registration_id`) REFERENCES `uni_course_registrations` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uxim_marks` CHECK ((`status` = 'marked' AND `marks` IS NOT NULL AND `marks` >= 0) OR (`status` <> 'marked' AND `marks` IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Internal marks per student and component (U5b).';

CREATE TABLE IF NOT EXISTS `univexam_moderations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `paper_id` INT UNSIGNED NOT NULL,
    `method` ENUM('add','scale') NOT NULL COMMENT 'add: value marks to everyone (capped at the maximum); scale: linear so the top mark becomes value',
    `value` DECIMAL(6,2) NOT NULL,
    `reason` VARCHAR(500) NOT NULL,
    `status` ENUM('draft','in_approval','approved','rejected','cancelled') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `approved_at` DATETIME NULL DEFAULT NULL,
    `created_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_uxmo_paper` (`paper_id`, `status`),
    KEY `idx_uxmo_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_uxmo_paper` FOREIGN KEY (`paper_id`) REFERENCES `univexam_papers` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxmo_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uxmo_value` CHECK (`value` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Paper-wide moderation of external marks, through M4 uni_marks_moderation (U5b).';

CREATE TABLE IF NOT EXISTS `univexam_marks` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `session_id` INT UNSIGNED NOT NULL,
    `form_course_id` INT UNSIGNED NOT NULL,
    `course_id` INT UNSIGNED NOT NULL,
    `internal_marks` DECIMAL(6,2) NULL DEFAULT NULL,
    `internal_max` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    `internal_status` ENUM('none','pending','marked','absent','exempt') NOT NULL DEFAULT 'pending' COMMENT 'none = course has no internal marks; pending = sheet not approved',
    `external_raw` DECIMAL(6,2) NULL DEFAULT NULL COMMENT 'Sum of locked papers before moderation',
    `moderation` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    `external_final` DECIMAL(6,2) NULL DEFAULT NULL,
    `external_max` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    `external_status` ENUM('pending','present','absent','not_eligible') NOT NULL DEFAULT 'pending' COMMENT 'pending = a paper of the course is not locked yet',
    `ufm_case_id` INT UNSIGNED NULL DEFAULT NULL,
    `status` ENUM('pending','complete','withheld','not_eligible') NOT NULL DEFAULT 'pending',
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uxm_form_course` (`form_course_id`),
    KEY `idx_uxm_session` (`session_id`, `status`),
    KEY `idx_uxm_course` (`course_id`),
    KEY `idx_uxm_ufm` (`ufm_case_id`),
    CONSTRAINT `fk_uxm_session` FOREIGN KEY (`session_id`) REFERENCES `univexam_sessions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxm_form_course` FOREIGN KEY (`form_course_id`) REFERENCES `univexam_form_courses` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxm_course` FOREIGN KEY (`course_id`) REFERENCES `uni_courses` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxm_ufm` FOREIGN KEY (`ufm_case_id`) REFERENCES `univexam_ufm_cases` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Locked marks per student course, rebuilt from locked papers and approved internal sheets; read by U5c (U5b).';

CREATE TABLE IF NOT EXISTS `univexam_mark_changes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `session_id` INT UNSIGNED NOT NULL,
    `entity` ENUM('attendance','valuation','practical','internal','marks') NOT NULL,
    `entity_id` INT UNSIGNED NOT NULL,
    `form_course_id` INT UNSIGNED NULL DEFAULT NULL,
    `field` VARCHAR(40) NOT NULL,
    `old_value` VARCHAR(60) NULL DEFAULT NULL,
    `new_value` VARCHAR(60) NULL DEFAULT NULL,
    `reason` VARCHAR(500) NOT NULL,
    `changed_by` INT NOT NULL,
    `changed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_uxmc_session` (`session_id`, `changed_at`),
    KEY `idx_uxmc_form_course` (`form_course_id`),
    CONSTRAINT `fk_uxmc_session` FOREIGN KEY (`session_id`) REFERENCES `univexam_sessions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxmc_form_course` FOREIGN KEY (`form_course_id`) REFERENCES `univexam_form_courses` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Change log of exam marks after a lock (U5b). Insert only: triggers refuse UPDATE and DELETE.';

DROP TRIGGER IF EXISTS `trg_uxmc_no_update`;
CREATE TRIGGER `trg_uxmc_no_update` BEFORE UPDATE ON `univexam_mark_changes` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'univexam_mark_changes is an audit trail: rows cannot be changed';
DROP TRIGGER IF EXISTS `trg_uxmc_no_delete`;
CREATE TRIGGER `trg_uxmc_no_delete` BEFORE DELETE ON `univexam_mark_changes` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'univexam_mark_changes is an audit trail: rows cannot be deleted';

ALTER TABLE `univexam_sessions`
    ADD COLUMN `valuation_mode` ENUM('single','double') NOT NULL DEFAULT 'single' COMMENT 'U5b: valuations per answer book',
    ADD COLUMN `third_valuation_pct` DECIMAL(5,2) NOT NULL DEFAULT 15.00 COMMENT 'U5b: third valuation when the first two differ by more than this % of the maximum',
    ADD COLUMN `rounding` ENUM('up','nearest','none') NOT NULL DEFAULT 'up' COMMENT 'U5b: final external mark of an answer book',
    ADD COLUMN `dummy_numbers` TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'U5b: 0 = answer books are known by seat number',
    ADD COLUMN `bundle_size` SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    ADD COLUMN `qp_release_minutes` SMALLINT UNSIGNED NOT NULL DEFAULT 60 COMMENT 'U5b: chosen set opens to chief superintendents this long before the slot',
    ADD COLUMN `rate_setter` DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'U5b: per set',
    ADD COLUMN `rate_moderator` DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'U5b: per paper',
    ADD COLUMN `rate_evaluator` DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'U5b: per answer book',
    ADD COLUMN `rate_practical` DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'U5b: per student',
    ADD CONSTRAINT `chk_uxs_marks` CHECK (`third_valuation_pct` > 0 AND `third_valuation_pct` <= 100 AND `bundle_size` BETWEEN 1 AND 500 AND `qp_release_minutes` <= 720
        AND `rate_setter` >= 0 AND `rate_moderator` >= 0 AND `rate_evaluator` >= 0 AND `rate_practical` >= 0);

ALTER TABLE `univexam_papers`
    ADD COLUMN `marks_status` ENUM('open','evaluating','locked') NOT NULL DEFAULT 'open' COMMENT 'U5b: evaluating once answer books are coded',
    ADD COLUMN `attendance_locked_at` DATETIME NULL DEFAULT NULL COMMENT 'U5b',
    ADD COLUMN `coded_at` DATETIME NULL DEFAULT NULL COMMENT 'U5b: answer books given dummy numbers',
    ADD COLUMN `locked_at` DATETIME NULL DEFAULT NULL COMMENT 'U5b: marks locked',
    ADD COLUMN `locked_by` INT NULL DEFAULT NULL;
-- @down
ALTER TABLE `univexam_papers` DROP COLUMN `locked_by`, DROP COLUMN `locked_at`, DROP COLUMN `coded_at`, DROP COLUMN `attendance_locked_at`, DROP COLUMN `marks_status`;
ALTER TABLE `univexam_sessions` DROP CHECK `chk_uxs_marks`, DROP COLUMN `rate_practical`, DROP COLUMN `rate_evaluator`, DROP COLUMN `rate_moderator`, DROP COLUMN `rate_setter`,
    DROP COLUMN `qp_release_minutes`, DROP COLUMN `bundle_size`, DROP COLUMN `dummy_numbers`, DROP COLUMN `rounding`, DROP COLUMN `third_valuation_pct`, DROP COLUMN `valuation_mode`;
DROP TABLE IF EXISTS `univexam_mark_changes`;
DROP TABLE IF EXISTS `univexam_marks`;
DROP TABLE IF EXISTS `univexam_moderations`;
DROP TABLE IF EXISTS `univexam_internal_marks`;
DROP TABLE IF EXISTS `univexam_internal_components`;
DROP TABLE IF EXISTS `univexam_internal_sheets`;
DROP TABLE IF EXISTS `univexam_practical_marks`;
DROP TABLE IF EXISTS `univexam_valuations`;
DROP TABLE IF EXISTS `univexam_answer_books`;
DROP TABLE IF EXISTS `univexam_bundles`;
DROP TABLE IF EXISTS `univexam_ufm_evidence`;
DROP TABLE IF EXISTS `univexam_ufm_cases`;
DROP TABLE IF EXISTS `univexam_attendance`;
DROP TABLE IF EXISTS `univexam_qp_access_log`;
DROP TABLE IF EXISTS `univexam_question_sets`;
DROP TABLE IF EXISTS `univexam_appointments`;
DROP TABLE IF EXISTS `univexam_examiners`;
