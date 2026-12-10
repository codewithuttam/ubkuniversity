-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Design approved 2026-12-08 (docs/university/E5_U5c_Results_Grade_Cards_Design.html, E5c-Q1..Q10).
-- On approval: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline), after 20261208_010.
-- =====================================================================================================
-- @name: University examinations part 3: results, semester standing, corrections, revaluation, grade cards
-- @module: ERP
-- @type: schema
-- @risk: low
-- @release: university-1.6
-- @description: Module U5c, the third part of the univexam domain (exammgmt_* is not touched, decision D6). uni_regulation_divisions holds the class / division bands of a regulation (minimum CGPA, first attempt only), edited while the regulation is a draft like its grade table. univexam_result_batches is one result batch per exam session + programme + semester (processed, in approval through the M4 chain uni_result_publication, published). univexam_results holds versions of a student's semester result (draft while the batch is processed; on publication one version per student and semester is current, the older one is superseded and kept): credits, SGPA, CGPA, percentage, pass / ATKT / fail / withheld / absent, promoted, backlogs, grace used, division. univexam_result_courses is the grade of each course in a version (internal, external, grace, total, grade or code AB / NE / WH / UFM / S / NS, grade point, credit points, attempt, the earlier entry it replaced). univexam_semester_standing is the current standing per student and semester that U6 reads. univexam_result_revisions are corrections through the M4 chain uni_result_revision. univexam_recheck_applications / _items / _payments are photocopy, re-totalling and revaluation requests with fees (each payment posts a Receipt voucher through the existing accounting where it is installed). univexam_grade_cards are grade cards with a serial number and a QR token stored only as a hash. Adds recheck window, recheck fees and the revaluation change limit to univexam_sessions (from 009) and the frozen top mark of scale moderation to univexam_moderations (from 010); neither has run on any tenant yet and all new columns have defaults. Real foreign keys everywhere except the accounting ledger / voucher ids (as in 009); history tables never cascade. No existing ERP table is altered.
-- @prerequisites: [{"type":"table_exists","table":"univexam_marks"},{"type":"table_exists","table":"univexam_answer_books"},{"type":"table_exists","table":"univexam_internal_components"},{"type":"table_exists","table":"univexam_moderations"},{"type":"table_exists","table":"uni_regulations"},{"type":"table_exists","table":"uni_semester_registrations"},{"type":"table_exists","table":"uni_workflow_instances"}]
-- @verify: [{"type":"table_exists","table":"uni_regulation_divisions"},{"type":"table_exists","table":"univexam_result_batches"},{"type":"table_exists","table":"univexam_results"},{"type":"table_exists","table":"univexam_result_courses"},{"type":"table_exists","table":"univexam_semester_standing"},{"type":"table_exists","table":"univexam_result_revisions"},{"type":"table_exists","table":"univexam_recheck_applications"},{"type":"table_exists","table":"univexam_recheck_items"},{"type":"table_exists","table":"univexam_recheck_payments"},{"type":"table_exists","table":"univexam_grade_cards"},{"type":"column_exists","table":"univexam_sessions","column":"recheck_window_days"},{"type":"column_exists","table":"univexam_moderations","column":"top_mark"},{"type":"index_exists","table":"univexam_results","index":"uk_uxres_current"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"uni_regulation_divisions"},{"type":"table_not_exists","table":"univexam_results"},{"type":"table_not_exists","table":"univexam_grade_cards"},{"type":"column_not_exists","table":"univexam_sessions","column":"recheck_window_days"},{"type":"column_not_exists","table":"univexam_moderations","column":"top_mark"}]
-- @recovery: CREATE TABLE uses IF NOT EXISTS. The two ALTER TABLE statements (one per table, each atomic in MySQL 8) cannot be repeated, so after a partial failure retry with mode resume (continue from the failed statement), not full. Rollback drops the U5c tables and the added columns. Vouchers already posted for recheck fees stay in the books (reference_module univexam_recheck_fee / univexam_recheck_fee_reversal); roll back only before results are published. Roll back 011 before 010.
-- @up
CREATE TABLE IF NOT EXISTS `uni_regulation_divisions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `regulation_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(60) NOT NULL COMMENT 'e.g. First class with distinction',
    `min_cgpa` DECIMAL(4,2) NOT NULL,
    `first_attempt_only` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = every course passed at the first attempt',
    `sort_order` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_urd_regulation_name` (`regulation_id`, `name`),
    CONSTRAINT `fk_urd_regulation` FOREIGN KEY (`regulation_id`) REFERENCES `uni_regulations` (`id`) ON DELETE CASCADE,
    CONSTRAINT `chk_urd_cgpa` CHECK (`min_cgpa` >= 0 AND `min_cgpa` <= 10)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Class / division bands of a regulation (U5c); edited while the regulation is a draft.';

CREATE TABLE IF NOT EXISTS `univexam_result_batches` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `session_id` INT UNSIGNED NOT NULL,
    `programme_id` INT UNSIGNED NOT NULL,
    `semester_no` TINYINT UNSIGNED NOT NULL COMMENT 'Semester on the exam forms',
    `status` ENUM('processed','in_approval','published') NOT NULL DEFAULT 'processed',
    `students` INT UNSIGNED NOT NULL DEFAULT 0,
    `passed` INT UNSIGNED NOT NULL DEFAULT 0,
    `atkt` INT UNSIGNED NOT NULL DEFAULT 0,
    `failed` INT UNSIGNED NOT NULL DEFAULT 0,
    `withheld` INT UNSIGNED NOT NULL DEFAULT 0,
    `absent` INT UNSIGNED NOT NULL DEFAULT 0,
    `pass_pct` DECIMAL(5,2) NULL DEFAULT NULL COMMENT 'Passed / (students - withheld - absent)',
    `marks_fingerprint` CHAR(64) NULL DEFAULT NULL COMMENT 'SHA-256 of the marks, cases and current versions read; submission and publication refuse a batch whose inputs changed',
    `processed_by` INT NULL DEFAULT NULL,
    `processed_at` DATETIME NULL DEFAULT NULL,
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Publication run (M4 uni_result_publication)',
    `published_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uxrb_batch` (`session_id`, `programme_id`, `semester_no`),
    KEY `idx_uxrb_list` (`fk_branchID`, `status`),
    KEY `idx_uxrb_programme` (`programme_id`),
    KEY `idx_uxrb_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_uxrb_session` FOREIGN KEY (`session_id`) REFERENCES `univexam_sessions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxrb_programme` FOREIGN KEY (`programme_id`) REFERENCES `uni_programmes` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxrb_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uxrb_values` CHECK (`semester_no` >= 1 AND (`pass_pct` IS NULL OR `pass_pct` BETWEEN 0 AND 100) AND (`status` <> 'published' OR `published_at` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Result batch per exam session, programme and semester; published through M4 uni_result_publication (U5c).';

CREATE TABLE IF NOT EXISTS `univexam_results` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `batch_id` INT UNSIGNED NOT NULL COMMENT 'Batch whose exam made this version',
    `form_id` INT UNSIGNED NOT NULL,
    `student_academic_id` INT UNSIGNED NOT NULL,
    `semester_no` TINYINT UNSIGNED NOT NULL COMMENT 'Semester the result is for (a backlog course updates its own semester)',
    `semester_registration_id` INT UNSIGNED NULL DEFAULT NULL,
    `regulation_id` INT UNSIGNED NOT NULL,
    `version` SMALLINT UNSIGNED NULL DEFAULT NULL COMMENT 'Given on publication: 1, 2 ... per student and semester',
    `status` ENUM('draft','published','superseded') NOT NULL DEFAULT 'draft' COMMENT 'published = the current version',
    `current_flag` TINYINT AS (IF(`status` = 'published', 1, NULL)) VIRTUAL COMMENT 'One current version per student and semester',
    `draft_flag` TINYINT AS (IF(`status` = 'draft', 1, NULL)) VIRTUAL COMMENT 'One draft per batch, student and semester',
    `base_result_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Current version when this one was made; publication refuses a stale draft',
    `credits_registered` DECIMAL(5,1) NOT NULL DEFAULT 0.0 COMMENT 'Credit-bearing courses',
    `credits_earned` DECIMAL(5,1) NOT NULL DEFAULT 0.0,
    `credit_points` DECIMAL(8,3) NOT NULL DEFAULT 0.000 COMMENT 'Sum of credits x grade point (half credits x 2-decimal points need 3 decimals)',
    `sgpa` DECIMAL(4,2) NULL DEFAULT NULL COMMENT 'NULL while withheld',
    `cgpa` DECIMAL(4,2) NULL DEFAULT NULL COMMENT 'Over every semester with a result, as at this version',
    `percentage` DECIMAL(5,2) NULL DEFAULT NULL COMMENT 'CGPA x regulation factor; NULL when the factor is not set',
    `result` ENUM('pass','atkt','fail','withheld','absent') NOT NULL,
    `promoted` TINYINT(1) NOT NULL DEFAULT 0,
    `backlogs` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Courses not passed',
    `grace_used` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `division_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Final semester, every course passed',
    `warnings` VARCHAR(500) NULL DEFAULT NULL,
    `reason` ENUM('processing','release','revision','revaluation','retotal') NOT NULL DEFAULT 'processing',
    `reason_note` VARCHAR(500) NULL DEFAULT NULL,
    `superseded_by` INT UNSIGNED NULL DEFAULT NULL,
    `superseded_at` DATETIME NULL DEFAULT NULL,
    `published_at` DATETIME NULL DEFAULT NULL,
    `created_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uxres_current` (`student_academic_id`, `semester_no`, `current_flag`),
    UNIQUE KEY `uk_uxres_draft` (`batch_id`, `student_academic_id`, `semester_no`, `draft_flag`),
    UNIQUE KEY `uk_uxres_version` (`student_academic_id`, `semester_no`, `version`),
    KEY `idx_uxres_batch` (`batch_id`, `status`),
    KEY `idx_uxres_form` (`form_id`),
    KEY `idx_uxres_registration` (`semester_registration_id`),
    KEY `idx_uxres_regulation` (`regulation_id`),
    KEY `idx_uxres_division` (`division_id`),
    KEY `idx_uxres_base` (`base_result_id`),
    KEY `idx_uxres_superseded_by` (`superseded_by`),
    CONSTRAINT `fk_uxres_batch` FOREIGN KEY (`batch_id`) REFERENCES `univexam_result_batches` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxres_form` FOREIGN KEY (`form_id`) REFERENCES `univexam_forms` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxres_student` FOREIGN KEY (`student_academic_id`) REFERENCES `uni_student_academic` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxres_registration` FOREIGN KEY (`semester_registration_id`) REFERENCES `uni_semester_registrations` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxres_regulation` FOREIGN KEY (`regulation_id`) REFERENCES `uni_regulations` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxres_division` FOREIGN KEY (`division_id`) REFERENCES `uni_regulation_divisions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxres_base` FOREIGN KEY (`base_result_id`) REFERENCES `univexam_results` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxres_superseded_by` FOREIGN KEY (`superseded_by`) REFERENCES `univexam_results` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uxres_values` CHECK (
        `semester_no` >= 1 AND (`status` = 'draft') = (`version` IS NULL)
        AND (`status` = 'superseded') = (`superseded_by` IS NOT NULL)
        AND (`promoted` = 0 OR `result` IN ('pass','atkt'))
        AND (`result` <> 'withheld' OR (`sgpa` IS NULL AND `promoted` = 0))
        AND `credits_earned` <= `credits_registered` AND `grace_used` >= 0
        AND (`sgpa` IS NULL OR `sgpa` BETWEEN 0 AND 10) AND (`cgpa` IS NULL OR `cgpa` BETWEEN 0 AND 10)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Versions of a student''s semester result; published = current, superseded versions are kept (U5c).';

CREATE TABLE IF NOT EXISTS `univexam_result_courses` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `result_id` INT UNSIGNED NOT NULL,
    `course_id` INT UNSIGNED NOT NULL,
    `course_registration_id` INT UNSIGNED NULL DEFAULT NULL,
    `form_course_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Exam attempt recorded here; NULL = course with internal marks only',
    `marks_id` INT UNSIGNED NULL DEFAULT NULL,
    `previous_entry_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Entry of the earlier attempt this one replaced or was compared with',
    `kept_previous` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Improvement not better: the earlier attempt''s marks and grade count',
    `attempt` TINYINT UNSIGNED NOT NULL DEFAULT 1,
    `credits` DECIMAL(4,1) NOT NULL,
    `is_credit_bearing` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '0 = audit / non-credit: S or NS, not in SGPA',
    `internal_marks` DECIMAL(6,2) NULL DEFAULT NULL,
    `internal_max` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    `external_marks` DECIMAL(6,2) NULL DEFAULT NULL COMMENT 'After moderation, before grace',
    `external_max` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    `grace` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `total` DECIMAL(6,2) NULL DEFAULT NULL COMMENT 'Internal + external + grace',
    `max_total` DECIMAL(6,2) NOT NULL,
    `percentage` DECIMAL(5,2) NULL DEFAULT NULL COMMENT 'Total / maximum x 100, cut (not rounded) to 2 decimals',
    `grade` VARCHAR(5) NOT NULL COMMENT 'From the grade table, S / NS, or AB / NE / WH / UFM',
    `grade_point` DECIMAL(4,2) NOT NULL DEFAULT 0.00,
    `credit_points` DECIMAL(7,3) NOT NULL DEFAULT 0.000,
    `passed` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uxrc_result_course` (`result_id`, `course_id`),
    KEY `idx_uxrc_course` (`course_id`),
    KEY `idx_uxrc_course_reg` (`course_registration_id`),
    KEY `idx_uxrc_form_course` (`form_course_id`),
    KEY `idx_uxrc_marks` (`marks_id`),
    KEY `idx_uxrc_previous` (`previous_entry_id`),
    CONSTRAINT `fk_uxrc_result` FOREIGN KEY (`result_id`) REFERENCES `univexam_results` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_uxrc_course` FOREIGN KEY (`course_id`) REFERENCES `uni_courses` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxrc_course_reg` FOREIGN KEY (`course_registration_id`) REFERENCES `uni_course_registrations` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxrc_form_course` FOREIGN KEY (`form_course_id`) REFERENCES `univexam_form_courses` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxrc_marks` FOREIGN KEY (`marks_id`) REFERENCES `univexam_marks` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxrc_previous` FOREIGN KEY (`previous_entry_id`) REFERENCES `univexam_result_courses` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uxrc_values` CHECK (
        `attempt` >= 1 AND `credits` >= 0 AND `grace` >= 0 AND `max_total` > 0
        AND (`percentage` IS NULL OR `percentage` BETWEEN 0 AND 100)
        AND `grade_point` >= 0 AND `credit_points` >= 0 AND (`passed` = 1 OR `grade_point` = 0)
        AND (`kept_previous` = 0 OR `previous_entry_id` IS NOT NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Grade of each course in a result version (U5c).';

CREATE TABLE IF NOT EXISTS `univexam_semester_standing` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `student_academic_id` INT UNSIGNED NOT NULL,
    `semester_no` TINYINT UNSIGNED NOT NULL,
    `result_id` INT UNSIGNED NOT NULL COMMENT 'Current (published) version',
    `result` ENUM('pass','atkt','fail','withheld','absent') NOT NULL,
    `sgpa` DECIMAL(4,2) NULL DEFAULT NULL,
    `credits_registered` DECIMAL(5,1) NOT NULL DEFAULT 0.0,
    `credits_earned` DECIMAL(5,1) NOT NULL DEFAULT 0.0,
    `credit_points` DECIMAL(8,3) NOT NULL DEFAULT 0.000,
    `cleared` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Every course passed',
    `first_attempt` TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Every course passed at the first attempt',
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uxss_student_semester` (`student_academic_id`, `semester_no`),
    UNIQUE KEY `uk_uxss_result` (`result_id`),
    CONSTRAINT `fk_uxss_student` FOREIGN KEY (`student_academic_id`) REFERENCES `uni_student_academic` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxss_result` FOREIGN KEY (`result_id`) REFERENCES `univexam_results` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uxss_values` CHECK (`semester_no` >= 1 AND `credits_earned` <= `credits_registered` AND (`sgpa` IS NULL OR `sgpa` BETWEEN 0 AND 10))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Current standing per student and semester, updated when a result version is published; read by U6 (U5c).';

CREATE TABLE IF NOT EXISTS `univexam_result_revisions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `result_id` INT UNSIGNED NOT NULL COMMENT 'Published version being corrected',
    `marks_id` INT UNSIGNED NOT NULL,
    `form_course_id` INT UNSIGNED NOT NULL,
    `field` ENUM('external','internal') NOT NULL,
    `paper_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'External: the paper whose mark changes',
    `component_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Internal: the component whose mark changes',
    `old_value` VARCHAR(20) NULL DEFAULT NULL,
    `new_value` DECIMAL(6,2) NOT NULL,
    `reason` VARCHAR(500) NOT NULL,
    `status` ENUM('draft','in_approval','applied','rejected','cancelled') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `new_result_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Version made when applied',
    `applied_at` DATETIME NULL DEFAULT NULL,
    `created_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_uxrv_list` (`fk_branchID`, `status`),
    KEY `idx_uxrv_result` (`result_id`),
    KEY `idx_uxrv_marks` (`marks_id`),
    KEY `idx_uxrv_form_course` (`form_course_id`, `status`),
    KEY `idx_uxrv_paper` (`paper_id`),
    KEY `idx_uxrv_component` (`component_id`),
    KEY `idx_uxrv_workflow` (`workflow_instance_id`),
    KEY `idx_uxrv_new_result` (`new_result_id`),
    CONSTRAINT `fk_uxrv_result` FOREIGN KEY (`result_id`) REFERENCES `univexam_results` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxrv_marks` FOREIGN KEY (`marks_id`) REFERENCES `univexam_marks` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxrv_form_course` FOREIGN KEY (`form_course_id`) REFERENCES `univexam_form_courses` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxrv_paper` FOREIGN KEY (`paper_id`) REFERENCES `univexam_papers` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxrv_component` FOREIGN KEY (`component_id`) REFERENCES `univexam_internal_components` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxrv_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxrv_new_result` FOREIGN KEY (`new_result_id`) REFERENCES `univexam_results` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uxrv_target` CHECK ((`field` = 'external') = (`paper_id` IS NOT NULL) AND (`field` = 'internal') = (`component_id` IS NOT NULL) AND `new_value` >= 0
        AND (`status` = 'applied') = (`new_result_id` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Corrections of published results through M4 uni_result_revision (U5c).';

CREATE TABLE IF NOT EXISTS `univexam_recheck_applications` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `form_id` INT UNSIGNED NOT NULL COMMENT 'Student and session',
    `fee_total` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `fee_paid` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `fee_status` ENUM('pending','paid','waived') NOT NULL DEFAULT 'pending',
    `waiver_reason` VARCHAR(255) NULL DEFAULT NULL,
    `created_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_uxra_form` (`form_id`),
    KEY `idx_uxra_list` (`fk_branchID`, `fee_status`),
    CONSTRAINT `fk_uxra_form` FOREIGN KEY (`form_id`) REFERENCES `univexam_forms` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uxra_fee` CHECK (`fee_total` >= 0 AND `fee_paid` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Photocopy / re-totalling / revaluation application of a student for a session (U5c).';

CREATE TABLE IF NOT EXISTS `univexam_recheck_items` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `application_id` INT UNSIGNED NOT NULL,
    `result_course_id` INT UNSIGNED NOT NULL COMMENT 'Published entry the request is about',
    `answer_book_id` INT UNSIGNED NOT NULL,
    `type` ENUM('photocopy','retotal','revaluation') NOT NULL,
    `fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `status` ENUM('pending','assigned','marked','issued','decided','cancelled') NOT NULL DEFAULT 'pending',
    `active_flag` TINYINT AS (IF(`status` = 'cancelled', NULL, 1)) VIRTUAL COMMENT 'One live request per entry and type',
    `original_marks` DECIMAL(6,2) NOT NULL COMMENT 'Answer-book final mark when applied (before moderation)',
    `appointment_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Revaluation: evaluator who has not valued the book before',
    `new_marks` DECIMAL(6,2) NULL DEFAULT NULL COMMENT 'Revaluation mark / re-totalled mark',
    `entered_by` INT NULL DEFAULT NULL,
    `on_behalf` TINYINT(1) NOT NULL DEFAULT 0,
    `entered_at` DATETIME NULL DEFAULT NULL,
    `outcome` ENUM('no_change','changed') NULL DEFAULT NULL,
    `final_marks` DECIMAL(6,2) NULL DEFAULT NULL COMMENT 'Answer-book mark after the decision',
    `new_result_id` INT UNSIGNED NULL DEFAULT NULL,
    `remarks` VARCHAR(255) NULL DEFAULT NULL,
    `decided_by` INT NULL DEFAULT NULL,
    `decided_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uxri_entry_type` (`result_course_id`, `type`, `active_flag`),
    KEY `idx_uxri_application` (`application_id`),
    KEY `idx_uxri_book` (`answer_book_id`, `status`),
    KEY `idx_uxri_appointment` (`appointment_id`, `status`),
    KEY `idx_uxri_new_result` (`new_result_id`),
    CONSTRAINT `fk_uxri_application` FOREIGN KEY (`application_id`) REFERENCES `univexam_recheck_applications` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_uxri_entry` FOREIGN KEY (`result_course_id`) REFERENCES `univexam_result_courses` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxri_book` FOREIGN KEY (`answer_book_id`) REFERENCES `univexam_answer_books` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxri_appointment` FOREIGN KEY (`appointment_id`) REFERENCES `univexam_appointments` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uxri_new_result` FOREIGN KEY (`new_result_id`) REFERENCES `univexam_results` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uxri_values` CHECK (`fee` >= 0 AND `original_marks` >= 0 AND (`new_marks` IS NULL OR `new_marks` >= 0)
        AND (`status` = 'decided') = (`outcome` IS NOT NULL) AND (`outcome` = 'changed') = (`new_result_id` IS NOT NULL)
        AND (`type` = 'revaluation' OR `appointment_id` IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Recheck requests per course: photocopy, re-totalling, revaluation (U5c).';

CREATE TABLE IF NOT EXISTS `univexam_recheck_payments` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `application_id` INT UNSIGNED NOT NULL,
    `amount` DECIMAL(10,2) NOT NULL,
    `paid_on` DATE NOT NULL,
    `mode` ENUM('cash','bank','online','dd','other') NOT NULL DEFAULT 'cash',
    `reference` VARCHAR(100) NULL DEFAULT NULL,
    `payment_ledger_id` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'account_ledgers.id debited (cash / bank)',
    `income_ledger_id` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'account_ledgers.id credited (the session exam-fee ledger)',
    `voucher_id` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'account_vouchers.id of the Receipt; NULL where accounting is not installed',
    `status` ENUM('active','cancelled') NOT NULL DEFAULT 'active',
    `cancel_reason` VARCHAR(255) NULL DEFAULT NULL,
    `reversal_voucher_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `cancelled_by` INT NULL DEFAULT NULL,
    `cancelled_at` DATETIME NULL DEFAULT NULL,
    `created_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_uxrp_application` (`application_id`, `status`),
    KEY `idx_uxrp_date` (`paid_on`),
    KEY `idx_uxrp_voucher` (`voucher_id`),
    KEY `idx_uxrp_reversal` (`reversal_voucher_id`),
    KEY `idx_uxrp_payment_ledger` (`payment_ledger_id`),
    KEY `idx_uxrp_income_ledger` (`income_ledger_id`),
    CONSTRAINT `fk_uxrp_application` FOREIGN KEY (`application_id`) REFERENCES `univexam_recheck_applications` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uxrp_amount` CHECK (`amount` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Recheck fee payments; each posts a Receipt voucher where accounting is installed (U5c).';

CREATE TABLE IF NOT EXISTS `univexam_grade_cards` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `result_id` INT UNSIGNED NOT NULL,
    `serial_no` VARCHAR(40) NOT NULL COMMENT 'From number series grade_card',
    `token_hash` CHAR(64) NOT NULL COMMENT 'SHA-256 of the random part of the QR token',
    `status` ENUM('valid','superseded','cancelled') NOT NULL DEFAULT 'valid',
    `valid_flag` TINYINT AS (IF(`status` = 'valid', 1, NULL)) VIRTUAL COMMENT 'One valid card per result version',
    `duplicates` SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Reprints, marked Duplicate',
    `issued_by` INT NULL DEFAULT NULL,
    `issued_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `last_printed_at` DATETIME NULL DEFAULT NULL,
    `status_changed_at` DATETIME NULL DEFAULT NULL,
    `cancel_reason` VARCHAR(255) NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uxgc_serial` (`fk_branchID`, `serial_no`),
    UNIQUE KEY `uk_uxgc_token` (`token_hash`),
    UNIQUE KEY `uk_uxgc_valid` (`result_id`, `valid_flag`),
    CONSTRAINT `fk_uxgc_result` FOREIGN KEY (`result_id`) REFERENCES `univexam_results` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uxgc_cancel` CHECK (`status` <> 'cancelled' OR `cancel_reason` IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Grade cards with serial number; the QR token is stored only as a hash (U5c).';

ALTER TABLE `univexam_sessions`
    ADD COLUMN `recheck_window_days` SMALLINT UNSIGNED NOT NULL DEFAULT 15 COMMENT 'U5c: recheck requests accepted this many days after the batch is published',
    ADD COLUMN `fee_photocopy` DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'U5c: per course',
    ADD COLUMN `fee_retotal` DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'U5c: per course',
    ADD COLUMN `fee_revaluation` DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'U5c: per course',
    ADD COLUMN `revaluation_change_pct` DECIMAL(5,2) NOT NULL DEFAULT 10.00 COMMENT 'U5c: revaluation replaces the mark when it differs by more than this % of the maximum',
    ADD CONSTRAINT `chk_uxs_recheck` CHECK (`recheck_window_days` <= 365 AND `fee_photocopy` >= 0 AND `fee_retotal` >= 0 AND `fee_revaluation` >= 0
        AND `revaluation_change_pct` >= 0 AND `revaluation_change_pct` <= 100);

ALTER TABLE `univexam_moderations`
    ADD COLUMN `top_mark` DECIMAL(6,2) NULL DEFAULT NULL COMMENT 'U5c: paper top mark frozen when the paper is locked, so scale moderation stays the same for later corrections';
-- @down
ALTER TABLE `univexam_moderations` DROP COLUMN `top_mark`;
ALTER TABLE `univexam_sessions` DROP CHECK `chk_uxs_recheck`, DROP COLUMN `revaluation_change_pct`, DROP COLUMN `fee_revaluation`, DROP COLUMN `fee_retotal`,
    DROP COLUMN `fee_photocopy`, DROP COLUMN `recheck_window_days`;
DROP TABLE IF EXISTS `univexam_grade_cards`;
DROP TABLE IF EXISTS `univexam_recheck_payments`;
DROP TABLE IF EXISTS `univexam_recheck_items`;
DROP TABLE IF EXISTS `univexam_recheck_applications`;
DROP TABLE IF EXISTS `univexam_result_revisions`;
DROP TABLE IF EXISTS `univexam_semester_standing`;
DROP TABLE IF EXISTS `univexam_result_courses`;
DROP TABLE IF EXISTS `univexam_results`;
DROP TABLE IF EXISTS `univexam_result_batches`;
DROP TABLE IF EXISTS `uni_regulation_divisions`;
