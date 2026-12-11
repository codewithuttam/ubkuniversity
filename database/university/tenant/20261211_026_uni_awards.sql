-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Owner approved U6-Q1..Q12 as recommended on 2026-12-11 (docs/university/E6_U6_Degrees_Transcripts_Convocation_Design.html).
-- On approval: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline), after 20261211_025.
-- =====================================================================================================
-- @name: University degrees and convocation (U6): no-dues clearance, award lists and register, transcripts and certificates with QR, requests, convocation, medals, NAD
-- @module: ERP
-- @type: schema
-- @risk: low
-- @release: university-1.21
-- @description: Module U6 (phase E3, last part). uni_awd_settings (per branch; U6 live, university text, signatories, degree print mode and stationery positions, fees and U7 fee types per request kind, convocation guest limit, NAD column map, number sequences; the row is also the lock of every U6 write), uni_awd_clearance_sections (no-dues sections: fees and library checked automatically, the rest signed off by a position holder), uni_awd_clearances + _clearance_items (per student and purpose: award or migration), uni_awd_lists (award lists; M4 uni_award_list; notification), uni_awd_awards (the award register: level, values printed, eligibility check, name as printed; one live award per student and level; NEP exit awards and PhD awards from U8), uni_awd_documents (transcript, consolidated marksheet, provisional, degree, migration and medal certificates: serial, QR token hash, snapshot and hash, status), uni_awd_requests + _request_files (transcripts, migration, duplicates and corrections with U7 fees; M4 uni_document_request), uni_awd_withdrawals (M4 uni_award_withdrawal), uni_awd_convocations + _convocation_lists + _registrations (registration, fee, seating, attendance, degree handed over / posted / collected), uni_awd_medals + _medal_lists + _medal_winners (M4 uni_medal_list), uni_awd_nad_batches + _nad_items (NAD-DigiLocker export; only confirmed items count as uploaded), uni_awd_events (append-only; triggers block UPDATE and DELETE). Document serials come from uni_number_series (keys transcript, marksheet, provisional, degree, migration, medal). No existing table is altered. Real foreign keys everywhere; actors have no FK, as in M4.
-- @prerequisites: [{"type":"table_exists","table":"students"},{"type":"table_exists","table":"feetype"},{"type":"table_exists","table":"uni_positions"},{"type":"table_exists","table":"uni_org_units"},{"type":"table_exists","table":"uni_workflow_instances"},{"type":"table_exists","table":"uni_programmes"},{"type":"table_exists","table":"uni_courses"},{"type":"table_exists","table":"uni_schemes"},{"type":"table_exists","table":"uni_scheme_exit_awards"},{"type":"table_exists","table":"uni_student_academic"},{"type":"table_exists","table":"uni_number_series"},{"type":"table_exists","table":"univexam_results"},{"type":"table_exists","table":"uni_regulation_divisions"},{"type":"table_exists","table":"uni_fee_demands"},{"type":"table_exists","table":"uni_phd_awards"}]
-- @verify: [{"type":"table_exists","table":"uni_awd_settings"},{"type":"table_exists","table":"uni_awd_clearance_sections"},{"type":"table_exists","table":"uni_awd_clearances"},{"type":"table_exists","table":"uni_awd_clearance_items"},{"type":"table_exists","table":"uni_awd_lists"},{"type":"table_exists","table":"uni_awd_awards"},{"type":"table_exists","table":"uni_awd_documents"},{"type":"table_exists","table":"uni_awd_requests"},{"type":"table_exists","table":"uni_awd_request_files"},{"type":"table_exists","table":"uni_awd_withdrawals"},{"type":"table_exists","table":"uni_awd_convocations"},{"type":"table_exists","table":"uni_awd_convocation_lists"},{"type":"table_exists","table":"uni_awd_registrations"},{"type":"table_exists","table":"uni_awd_medals"},{"type":"table_exists","table":"uni_awd_medal_lists"},{"type":"table_exists","table":"uni_awd_medal_winners"},{"type":"table_exists","table":"uni_awd_nad_batches"},{"type":"table_exists","table":"uni_awd_nad_items"},{"type":"table_exists","table":"uni_awd_events"},{"type":"trigger_exists","name":"trg_awev_no_update"},{"type":"trigger_exists","name":"trg_awev_no_delete"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"uni_awd_settings"},{"type":"table_not_exists","table":"uni_awd_clearance_sections"},{"type":"table_not_exists","table":"uni_awd_clearances"},{"type":"table_not_exists","table":"uni_awd_clearance_items"},{"type":"table_not_exists","table":"uni_awd_lists"},{"type":"table_not_exists","table":"uni_awd_awards"},{"type":"table_not_exists","table":"uni_awd_documents"},{"type":"table_not_exists","table":"uni_awd_requests"},{"type":"table_not_exists","table":"uni_awd_request_files"},{"type":"table_not_exists","table":"uni_awd_withdrawals"},{"type":"table_not_exists","table":"uni_awd_convocations"},{"type":"table_not_exists","table":"uni_awd_convocation_lists"},{"type":"table_not_exists","table":"uni_awd_registrations"},{"type":"table_not_exists","table":"uni_awd_medals"},{"type":"table_not_exists","table":"uni_awd_medal_lists"},{"type":"table_not_exists","table":"uni_awd_medal_winners"},{"type":"table_not_exists","table":"uni_awd_nad_batches"},{"type":"table_not_exists","table":"uni_awd_nad_items"},{"type":"table_not_exists","table":"uni_awd_events"}]
-- @recovery: Safe to retry in full: only CREATE TABLE IF NOT EXISTS, and each trigger is dropped (IF EXISTS) before it is created; no existing table is altered and no row is written. errno 150 means students / feetype are not INT InnoDB (checked on 2026-12-11 in the university tenant), or 002 / 003 / 004 / 005 / 006 / 007 / 011 / 021 / 025 has not run. Rollback drops the nineteen U6 tables; U3 status changes made on award (passed out, exited), U7 fee demands raised for requests and convocation, uni_number_series rows of the document series and files under secure/uniawd/ stay. To clean test rows from uni_awd_events an operator must drop trg_awev_no_update / trg_awev_no_delete by hand and recreate them afterwards. Roll back 026 before 025.
-- @up
CREATE TABLE IF NOT EXISTS `uni_awd_settings` (
    `fk_branchID` INT NOT NULL,
    `is_live` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'U6 on: U3 passed_out / exited are set by U6 awards only (MANAGED_BY_U6)',
    `university_name` VARCHAR(200) NULL DEFAULT NULL COMMENT 'Printed heading; NULL = branch name',
    `address_line` VARCHAR(300) NULL DEFAULT NULL,
    `tagline` VARCHAR(300) NULL DEFAULT NULL COMMENT 'e.g. Established under the ... Act',
    `logo_file` VARCHAR(200) NULL DEFAULT NULL COMMENT 'Relative path under secure/uniawd/',
    `seal_file` VARCHAR(200) NULL DEFAULT NULL,
    `signatories` JSON NULL DEFAULT NULL COMMENT '{document kind: [{name, designation, signature_file?}]}',
    `degree_print_mode` ENUM('full','stationery') NOT NULL DEFAULT 'full',
    `stationery_layout` JSON NULL DEFAULT NULL COMMENT '{field: {x_mm, y_mm, font_pt?, width_mm?}} for pre-printed security paper',
    `name_confirmation` TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Degree printed only after the student (or staff) confirmed the name',
    `fee_transcript` DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Per copy',
    `feetype_transcript_id` INT NULL DEFAULT NULL,
    `fee_migration` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `feetype_migration_id` INT NULL DEFAULT NULL,
    `fee_duplicate` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `feetype_duplicate_id` INT NULL DEFAULT NULL,
    `fee_correction` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `feetype_correction_id` INT NULL DEFAULT NULL,
    `fee_absentia_degree` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `feetype_absentia_id` INT NULL DEFAULT NULL,
    `feetype_convocation_id` INT NULL DEFAULT NULL COMMENT 'Amounts are set per convocation',
    `guest_limit` TINYINT UNSIGNED NOT NULL DEFAULT 2,
    `nad_columns` JSON NULL DEFAULT NULL COMMENT '{CSV column: U6 field} for the NAD award-data template',
    `list_prefix` VARCHAR(10) NOT NULL DEFAULT 'AWL',
    `next_list_no` INT UNSIGNED NOT NULL DEFAULT 1,
    `notification_prefix` VARCHAR(10) NOT NULL DEFAULT 'AWN',
    `next_notification_no` INT UNSIGNED NOT NULL DEFAULT 1,
    `request_prefix` VARCHAR(10) NOT NULL DEFAULT 'DRQ',
    `next_request_no` INT UNSIGNED NOT NULL DEFAULT 1,
    `nad_prefix` VARCHAR(10) NOT NULL DEFAULT 'NAD',
    `next_nad_no` INT UNSIGNED NOT NULL DEFAULT 1,
    `live_by` INT NULL DEFAULT NULL,
    `live_at` DATETIME NULL DEFAULT NULL,
    `updated_by` INT NULL DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`fk_branchID`),
    KEY `idx_awset_ft_transcript` (`feetype_transcript_id`),
    KEY `idx_awset_ft_migration` (`feetype_migration_id`),
    KEY `idx_awset_ft_duplicate` (`feetype_duplicate_id`),
    KEY `idx_awset_ft_correction` (`feetype_correction_id`),
    KEY `idx_awset_ft_absentia` (`feetype_absentia_id`),
    KEY `idx_awset_ft_convocation` (`feetype_convocation_id`),
    CONSTRAINT `fk_awset_ft_transcript` FOREIGN KEY (`feetype_transcript_id`) REFERENCES `feetype` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awset_ft_migration` FOREIGN KEY (`feetype_migration_id`) REFERENCES `feetype` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awset_ft_duplicate` FOREIGN KEY (`feetype_duplicate_id`) REFERENCES `feetype` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awset_ft_correction` FOREIGN KEY (`feetype_correction_id`) REFERENCES `feetype` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awset_ft_absentia` FOREIGN KEY (`feetype_absentia_id`) REFERENCES `feetype` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awset_ft_convocation` FOREIGN KEY (`feetype_convocation_id`) REFERENCES `feetype` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_awset_fees` CHECK (`fee_transcript` >= 0 AND `fee_migration` >= 0 AND `fee_duplicate` >= 0 AND `fee_correction` >= 0 AND `fee_absentia_degree` >= 0
        AND (`fee_transcript` = 0 OR `feetype_transcript_id` IS NOT NULL) AND (`fee_migration` = 0 OR `feetype_migration_id` IS NOT NULL)
        AND (`fee_duplicate` = 0 OR `feetype_duplicate_id` IS NOT NULL) AND (`fee_correction` = 0 OR `feetype_correction_id` IS NOT NULL)
        AND (`fee_absentia_degree` = 0 OR `feetype_absentia_id` IS NOT NULL)),
    CONSTRAINT `chk_awset_guests` CHECK (`guest_limit` <= 10)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='U6 settings per branch. Every U6 write locks this row first.';

CREATE TABLE IF NOT EXISTS `uni_awd_clearance_sections` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `code` VARCHAR(20) NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `check_kind` ENUM('fees','library','manual') NOT NULL,
    `for_award` TINYINT(1) NOT NULL DEFAULT 1,
    `for_migration` TINYINT(1) NOT NULL DEFAULT 1,
    `unit_mode` ENUM('fixed','student_department') NOT NULL DEFAULT 'fixed' COMMENT 'student_department = the owning unit of the student''s programme',
    `org_unit_id` INT UNSIGNED NULL DEFAULT NULL,
    `position_code` VARCHAR(30) NULL DEFAULT NULL COMMENT 'Who signs a manual section: holder of this position in the unit (or above it)',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_awcs_code` (`fk_branchID`, `code`),
    KEY `idx_awcs_unit` (`org_unit_id`),
    KEY `idx_awcs_position` (`position_code`),
    CONSTRAINT `fk_awcs_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awcs_position` FOREIGN KEY (`position_code`) REFERENCES `uni_positions` (`code`) ON DELETE RESTRICT,
    CONSTRAINT `chk_awcs_kind` CHECK ((`for_award` = 1 OR `for_migration` = 1)
        AND ((`check_kind` = 'manual' AND `position_code` IS NOT NULL AND (`unit_mode` = 'student_department') = (`org_unit_id` IS NULL))
            OR (`check_kind` <> 'manual' AND `position_code` IS NULL AND `org_unit_id` IS NULL AND `unit_mode` = 'fixed')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='No-dues sections (U6-Q3): fees and library automatic, the rest signed off.';

CREATE TABLE IF NOT EXISTS `uni_awd_clearances` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `student_academic_id` INT UNSIGNED NOT NULL,
    `purpose` ENUM('award','migration') NOT NULL,
    `status` ENUM('open','complete') NOT NULL DEFAULT 'open',
    `opened_by` INT NOT NULL,
    `opened_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `completed_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_awcl_student_purpose` (`student_academic_id`, `purpose`),
    KEY `idx_awcl_branch` (`fk_branchID`, `status`),
    CONSTRAINT `fk_awcl_student` FOREIGN KEY (`student_academic_id`) REFERENCES `uni_student_academic` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_awcl_complete` CHECK ((`status` = 'complete') = (`completed_at` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='No-dues clearance of a student for the award or a migration certificate.';

CREATE TABLE IF NOT EXISTS `uni_awd_clearance_items` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `clearance_id` INT UNSIGNED NOT NULL,
    `section_id` INT UNSIGNED NOT NULL,
    `org_unit_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Unit whose position holder signs (manual sections)',
    `status` ENUM('pending','cleared','objection') NOT NULL DEFAULT 'pending',
    `note` VARCHAR(500) NULL DEFAULT NULL,
    `amount_due` DECIMAL(10,2) NULL DEFAULT NULL,
    `acted_by` INT NULL DEFAULT NULL,
    `acted_by_type` ENUM('admin','staff','system') NULL DEFAULT NULL,
    `acted_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_awci_section` (`clearance_id`, `section_id`),
    KEY `idx_awci_section` (`section_id`, `status`),
    KEY `idx_awci_unit` (`org_unit_id`),
    CONSTRAINT `fk_awci_clearance` FOREIGN KEY (`clearance_id`) REFERENCES `uni_awd_clearances` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_awci_section` FOREIGN KEY (`section_id`) REFERENCES `uni_awd_clearance_sections` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awci_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_awci_values` CHECK ((`status` <> 'objection' OR `note` IS NOT NULL) AND (`amount_due` IS NULL OR `amount_due` >= 0)
        AND ((`status` = 'pending') = (`acted_at` IS NULL)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='One section of a clearance: pending, cleared, or objection with a note.';

CREATE TABLE IF NOT EXISTS `uni_awd_lists` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `list_no` VARCHAR(30) NOT NULL,
    `title` VARCHAR(200) NOT NULL,
    `kind` ENUM('degree','exit','phd','historic') NOT NULL,
    `status` ENUM('draft','in_approval','approved','rejected') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `notification_no` VARCHAR(60) NULL DEFAULT NULL,
    `notification_date` DATE NULL DEFAULT NULL,
    `approved_at` DATETIME NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_awls_no` (`fk_branchID`, `list_no`),
    UNIQUE KEY `uk_awls_notification` (`fk_branchID`, `notification_no`),
    KEY `idx_awls_status` (`fk_branchID`, `status`),
    KEY `idx_awls_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_awls_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_awls_approved` CHECK ((`status` = 'approved') = (`notification_no` IS NOT NULL AND `notification_date` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Award lists (U6-Q4); M4 uni_award_list; the notification on approval.';

CREATE TABLE IF NOT EXISTS `uni_awd_awards` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `list_id` INT UNSIGNED NOT NULL,
    `student_academic_id` INT UNSIGNED NOT NULL,
    `student_id` INT NOT NULL,
    `award_level` ENUM('certificate','diploma','degree','honours','honours_research','phd') NOT NULL,
    `award_name` VARCHAR(200) NOT NULL COMMENT 'Printed, e.g. Bachelor of Science (Honours)',
    `specialization` VARCHAR(150) NULL DEFAULT NULL,
    `programme_id` INT UNSIGNED NOT NULL,
    `scheme_id` INT UNSIGNED NULL DEFAULT NULL,
    `exit_award_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'U2 NEP award this follows',
    `phd_award_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'U8 award this follows',
    `result_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Last U5c result counted',
    `cgpa` DECIMAL(4,2) NULL DEFAULT NULL,
    `percentage` DECIMAL(5,2) NULL DEFAULT NULL,
    `division_id` INT UNSIGNED NULL DEFAULT NULL,
    `division_name` VARCHAR(100) NULL DEFAULT NULL,
    `credits_earned` DECIMAL(5,1) NULL DEFAULT NULL,
    `completed_on` DATE NULL DEFAULT NULL COMMENT 'Publication date of the result that completed the programme',
    `checks` JSON NULL DEFAULT NULL COMMENT 'Eligibility check when added (U6-Q2)',
    `overrides` JSON NULL DEFAULT NULL COMMENT '{check code: reason}',
    `name_printed` VARCHAR(150) NOT NULL,
    `name_hi` VARCHAR(150) NULL DEFAULT NULL,
    `father_name` VARCHAR(150) NULL DEFAULT NULL,
    `mother_name` VARCHAR(150) NULL DEFAULT NULL,
    `name_confirmed_at` DATETIME NULL DEFAULT NULL,
    `name_confirmed_by` INT NULL DEFAULT NULL,
    `name_confirmed_by_type` ENUM('admin','staff','student') NULL DEFAULT NULL,
    `status` ENUM('draft','awarded','withdrawn') NOT NULL DEFAULT 'draft',
    `live_flag` TINYINT AS (IF(`status` IN ('draft','awarded'), 1, NULL)) VIRTUAL COMMENT 'One live award per student and level',
    `awarded_on` DATE NULL DEFAULT NULL,
    `legacy_certificate_no` VARCHAR(60) NULL DEFAULT NULL COMMENT 'Historic awards: the number printed before U6',
    `result_changed` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'U6-Q8: a newer result was published after the award',
    `result_changed_at` DATETIME NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_awaw_live` (`student_academic_id`, `award_level`, `live_flag`),
    KEY `idx_awaw_list` (`list_id`, `status`),
    KEY `idx_awaw_branch` (`fk_branchID`, `status`),
    KEY `idx_awaw_student` (`student_id`),
    KEY `idx_awaw_programme` (`programme_id`),
    KEY `idx_awaw_scheme` (`scheme_id`),
    KEY `idx_awaw_exit` (`exit_award_id`),
    KEY `idx_awaw_phd` (`phd_award_id`),
    KEY `idx_awaw_result` (`result_id`),
    KEY `idx_awaw_division` (`division_id`),
    CONSTRAINT `fk_awaw_list` FOREIGN KEY (`list_id`) REFERENCES `uni_awd_lists` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awaw_academic` FOREIGN KEY (`student_academic_id`) REFERENCES `uni_student_academic` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awaw_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awaw_programme` FOREIGN KEY (`programme_id`) REFERENCES `uni_programmes` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awaw_scheme` FOREIGN KEY (`scheme_id`) REFERENCES `uni_schemes` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awaw_exit` FOREIGN KEY (`exit_award_id`) REFERENCES `uni_scheme_exit_awards` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awaw_phd` FOREIGN KEY (`phd_award_id`) REFERENCES `uni_phd_awards` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awaw_result` FOREIGN KEY (`result_id`) REFERENCES `univexam_results` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awaw_division` FOREIGN KEY (`division_id`) REFERENCES `uni_regulation_divisions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_awaw_values` CHECK ((`status` = 'draft') = (`awarded_on` IS NULL)
        AND (`cgpa` IS NULL OR `cgpa` BETWEEN 0 AND 10) AND (`percentage` IS NULL OR `percentage` BETWEEN 0 AND 100) AND (`credits_earned` IS NULL OR `credits_earned` >= 0)
        AND ((`award_level` = 'phd') = (`phd_award_id` IS NOT NULL)) AND (`exit_award_id` IS NULL OR `award_level` <> 'phd')
        AND (`name_confirmed_at` IS NULL) = (`name_confirmed_by_type` IS NULL) AND (`result_changed` = 0 OR `result_changed_at` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Award register (U6-Q4): the legal record of who holds which award.';

CREATE TABLE IF NOT EXISTS `uni_awd_documents` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `kind` ENUM('transcript','marksheet','provisional','degree','migration','medal') NOT NULL,
    `student_academic_id` INT UNSIGNED NOT NULL,
    `award_id` INT UNSIGNED NULL DEFAULT NULL,
    `award_scope` INT UNSIGNED AS (IFNULL(`award_id`, 0)) VIRTUAL,
    `serial_no` VARCHAR(40) NOT NULL,
    `paper_serial` VARCHAR(40) NULL DEFAULT NULL COMMENT 'Serial pre-printed on security paper',
    `token_hash` CHAR(64) NOT NULL COMMENT 'SHA-256 of the random part of the QR token',
    `snapshot` JSON NOT NULL COMMENT 'Every value printed',
    `snapshot_hash` CHAR(64) NOT NULL,
    `copies` TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Transcripts: sealed copies of this issue',
    `is_duplicate` TINYINT(1) NOT NULL DEFAULT 0,
    `replaces_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Document this duplicate or correction replaced',
    `superseded_by` INT UNSIGNED NULL DEFAULT NULL,
    `status` ENUM('valid','superseded','replaced','cancelled','withdrawn') NOT NULL DEFAULT 'valid',
    `single_flag` TINYINT AS (IF(`status` = 'valid' AND `kind` IN ('marksheet','provisional','degree','migration'), 1, NULL)) VIRTUAL COMMENT 'One valid per student, award and kind (not transcripts or medals)',
    `prints` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `digital_copies` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `last_printed_at` DATETIME NULL DEFAULT NULL,
    `issued_by` INT NOT NULL,
    `issued_by_type` ENUM('admin','staff','system') NOT NULL DEFAULT 'staff',
    `issued_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `status_changed_at` DATETIME NULL DEFAULT NULL,
    `cancel_reason` VARCHAR(255) NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_awdc_serial` (`fk_branchID`, `serial_no`),
    UNIQUE KEY `uk_awdc_token` (`token_hash`),
    UNIQUE KEY `uk_awdc_single` (`student_academic_id`, `award_scope`, `kind`, `single_flag`),
    KEY `idx_awdc_branch` (`fk_branchID`, `kind`, `status`),
    KEY `idx_awdc_award` (`award_id`),
    KEY `idx_awdc_replaces` (`replaces_id`),
    KEY `idx_awdc_superseded` (`superseded_by`),
    CONSTRAINT `fk_awdc_academic` FOREIGN KEY (`student_academic_id`) REFERENCES `uni_student_academic` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awdc_award` FOREIGN KEY (`award_id`) REFERENCES `uni_awd_awards` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awdc_replaces` FOREIGN KEY (`replaces_id`) REFERENCES `uni_awd_documents` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awdc_superseded` FOREIGN KEY (`superseded_by`) REFERENCES `uni_awd_documents` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_awdc_values` CHECK ((`kind` NOT IN ('marksheet','provisional','degree','medal') OR `award_id` IS NOT NULL)
        AND (`status` <> 'cancelled' OR `cancel_reason` IS NOT NULL) AND (`status` <> 'superseded' OR `superseded_by` IS NOT NULL)
        AND (`is_duplicate` = 0 OR `replaces_id` IS NOT NULL) AND `copies` BETWEEN 1 AND 20)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Issued transcripts, marksheets and certificates (U6-Q5): serial, QR token hash, snapshot.';

CREATE TABLE IF NOT EXISTS `uni_awd_requests` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `request_no` VARCHAR(30) NOT NULL,
    `kind` ENUM('transcript','migration','duplicate','correction','absentia_degree') NOT NULL,
    `student_academic_id` INT UNSIGNED NOT NULL,
    `award_id` INT UNSIGNED NULL DEFAULT NULL,
    `document_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Document a duplicate or correction concerns',
    `copies` TINYINT UNSIGNED NOT NULL DEFAULT 1,
    `purpose` VARCHAR(200) NULL DEFAULT NULL,
    `delivery` ENUM('collect','post','email') NOT NULL DEFAULT 'collect',
    `address` VARCHAR(500) NULL DEFAULT NULL,
    `email` VARCHAR(150) NULL DEFAULT NULL,
    `reason` VARCHAR(1000) NULL DEFAULT NULL,
    `correction` JSON NULL DEFAULT NULL COMMENT '{field: new value} for name_printed, father_name, mother_name, name_hi',
    `status` ENUM('draft','submitted','in_approval','approved','issued','rejected','cancelled') NOT NULL DEFAULT 'draft',
    `fee_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `fee_demand_id` INT UNSIGNED NULL DEFAULT NULL,
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `issued_document_id` INT UNSIGNED NULL DEFAULT NULL,
    `dispatched_on` DATE NULL DEFAULT NULL,
    `dispatch_ref` VARCHAR(100) NULL DEFAULT NULL COMMENT 'Post tracking no, or the email it was sent to',
    `created_by` INT NOT NULL,
    `created_by_type` ENUM('admin','staff','student') NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `submitted_at` DATETIME NULL DEFAULT NULL,
    `issued_at` DATETIME NULL DEFAULT NULL,
    `cancel_reason` VARCHAR(500) NULL DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_awrq_no` (`fk_branchID`, `request_no`),
    KEY `idx_awrq_status` (`fk_branchID`, `status`),
    KEY `idx_awrq_student` (`student_academic_id`),
    KEY `idx_awrq_award` (`award_id`),
    KEY `idx_awrq_document` (`document_id`),
    KEY `idx_awrq_demand` (`fee_demand_id`),
    KEY `idx_awrq_workflow` (`workflow_instance_id`),
    KEY `idx_awrq_issued` (`issued_document_id`),
    CONSTRAINT `fk_awrq_academic` FOREIGN KEY (`student_academic_id`) REFERENCES `uni_student_academic` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awrq_award` FOREIGN KEY (`award_id`) REFERENCES `uni_awd_awards` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awrq_document` FOREIGN KEY (`document_id`) REFERENCES `uni_awd_documents` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awrq_demand` FOREIGN KEY (`fee_demand_id`) REFERENCES `uni_fee_demands` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awrq_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awrq_issued` FOREIGN KEY (`issued_document_id`) REFERENCES `uni_awd_documents` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_awrq_values` CHECK (`copies` BETWEEN 1 AND 20 AND `fee_amount` >= 0
        AND (`delivery` <> 'post' OR `address` IS NOT NULL) AND (`delivery` <> 'email' OR `email` IS NOT NULL)
        AND (`kind` NOT IN ('duplicate','correction') OR (`document_id` IS NOT NULL AND `reason` IS NOT NULL))
        AND (`kind` <> 'correction' OR `correction` IS NOT NULL) AND (`kind` <> 'absentia_degree' OR `award_id` IS NOT NULL)
        AND ((`status` = 'issued') = (`issued_document_id` IS NOT NULL)) AND (`status` <> 'cancelled' OR `cancel_reason` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Document requests (U6-Q7); duplicates and corrections through M4 uni_document_request.';

CREATE TABLE IF NOT EXISTS `uni_awd_request_files` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `request_id` INT UNSIGNED NOT NULL,
    `file_kind` ENUM('affidavit','fir','id_proof','evidence','other') NOT NULL,
    `file_name` VARCHAR(150) NOT NULL,
    `file_path` VARCHAR(255) NOT NULL COMMENT 'Relative path under secure/uniawd/',
    `mime` VARCHAR(60) NOT NULL,
    `size_bytes` INT UNSIGNED NOT NULL,
    `sha256` CHAR(64) NOT NULL,
    `uploaded_by` INT NOT NULL,
    `uploaded_by_type` ENUM('admin','staff','student') NOT NULL,
    `uploaded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_awrf_request` (`request_id`),
    CONSTRAINT `fk_awrf_request` FOREIGN KEY (`request_id`) REFERENCES `uni_awd_requests` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Affidavit, FIR, ID proof and evidence attached to a request.';

CREATE TABLE IF NOT EXISTS `uni_awd_withdrawals` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `award_id` INT UNSIGNED NOT NULL,
    `reason` VARCHAR(1000) NOT NULL,
    `order_no` VARCHAR(60) NOT NULL,
    `order_date` DATE NOT NULL,
    `status` ENUM('draft','in_approval','approved','rejected','cancelled') NOT NULL DEFAULT 'draft',
    `live_flag` TINYINT AS (IF(`status` IN ('draft','in_approval','approved'), 1, NULL)) VIRTUAL,
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `decided_at` DATETIME NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_awwd_live` (`award_id`, `live_flag`),
    KEY `idx_awwd_branch` (`fk_branchID`, `status`),
    KEY `idx_awwd_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_awwd_award` FOREIGN KEY (`award_id`) REFERENCES `uni_awd_awards` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awwd_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Withdrawal of an award (U6-Q8); M4 uni_award_withdrawal.';

CREATE TABLE IF NOT EXISTS `uni_awd_convocations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `number` SMALLINT UNSIGNED NOT NULL COMMENT 'e.g. 12 for the 12th convocation',
    `title` VARCHAR(200) NOT NULL,
    `convocation_date` DATE NOT NULL,
    `venue` VARCHAR(200) NOT NULL,
    `chief_guest` VARCHAR(200) NULL DEFAULT NULL,
    `reg_from` DATE NOT NULL,
    `reg_to` DATE NOT NULL,
    `fee_in_person` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `fee_absentia` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `status` ENUM('planning','registration','closed','held','completed','cancelled') NOT NULL DEFAULT 'planning',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_awcv_number` (`fk_branchID`, `number`),
    KEY `idx_awcv_status` (`fk_branchID`, `status`),
    CONSTRAINT `chk_awcv_values` CHECK (`number` >= 1 AND `reg_from` <= `reg_to` AND `reg_to` <= `convocation_date` AND `fee_in_person` >= 0 AND `fee_absentia` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Convocations (U6-Q9).';

CREATE TABLE IF NOT EXISTS `uni_awd_convocation_lists` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `convocation_id` INT UNSIGNED NOT NULL,
    `list_id` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_awcvl_pair` (`convocation_id`, `list_id`),
    KEY `idx_awcvl_list` (`list_id`),
    CONSTRAINT `fk_awcvl_convocation` FOREIGN KEY (`convocation_id`) REFERENCES `uni_awd_convocations` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_awcvl_list` FOREIGN KEY (`list_id`) REFERENCES `uni_awd_lists` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Approved award lists a convocation covers.';

CREATE TABLE IF NOT EXISTS `uni_awd_registrations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `convocation_id` INT UNSIGNED NOT NULL,
    `award_id` INT UNSIGNED NOT NULL,
    `mode` ENUM('in_person','absentia') NOT NULL,
    `guests` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `gown_size` ENUM('S','M','L','XL','XXL') NULL DEFAULT NULL,
    `seat_no` VARCHAR(20) NULL DEFAULT NULL,
    `fee_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `fee_demand_id` INT UNSIGNED NULL DEFAULT NULL,
    `status` ENUM('registered','confirmed','cancelled') NOT NULL DEFAULT 'registered',
    `live_flag` TINYINT AS (IF(`status` <> 'cancelled', 1, NULL)) VIRTUAL,
    `attended` TINYINT(1) NULL DEFAULT NULL,
    `gown_issued_at` DATETIME NULL DEFAULT NULL,
    `gown_returned_at` DATETIME NULL DEFAULT NULL,
    `degree_status` ENUM('pending','handed_over','posted','collected') NOT NULL DEFAULT 'pending',
    `degree_document_id` INT UNSIGNED NULL DEFAULT NULL,
    `handed_at` DATETIME NULL DEFAULT NULL,
    `post_tracking` VARCHAR(60) NULL DEFAULT NULL,
    `posted_on` DATE NULL DEFAULT NULL,
    `collected_by` VARCHAR(150) NULL DEFAULT NULL,
    `collected_id_proof` VARCHAR(100) NULL DEFAULT NULL,
    `collected_on` DATE NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_by_type` ENUM('admin','staff','student') NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_awrg_live` (`convocation_id`, `award_id`, `live_flag`),
    UNIQUE KEY `uk_awrg_seat` (`convocation_id`, `seat_no`),
    KEY `idx_awrg_award` (`award_id`),
    KEY `idx_awrg_demand` (`fee_demand_id`),
    KEY `idx_awrg_document` (`degree_document_id`),
    CONSTRAINT `fk_awrg_convocation` FOREIGN KEY (`convocation_id`) REFERENCES `uni_awd_convocations` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awrg_award` FOREIGN KEY (`award_id`) REFERENCES `uni_awd_awards` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awrg_demand` FOREIGN KEY (`fee_demand_id`) REFERENCES `uni_fee_demands` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awrg_document` FOREIGN KEY (`degree_document_id`) REFERENCES `uni_awd_documents` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_awrg_values` CHECK (`guests` <= 10 AND `fee_amount` >= 0 AND (`mode` = 'in_person' OR (`guests` = 0 AND `seat_no` IS NULL))
        AND (`degree_status` = 'pending' OR `degree_document_id` IS NOT NULL)
        AND (`degree_status` <> 'posted' OR (`post_tracking` IS NOT NULL AND `posted_on` IS NOT NULL))
        AND (`degree_status` <> 'collected' OR (`collected_by` IS NOT NULL AND `collected_on` IS NOT NULL))
        AND (`degree_status` <> 'handed_over' OR `handed_at` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Convocation registration of an awardee: mode, fee, seat, attendance, gown, degree handed over / posted / collected.';

CREATE TABLE IF NOT EXISTS `uni_awd_medals` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `code` VARCHAR(20) NOT NULL,
    `name` VARCHAR(200) NOT NULL,
    `kind` ENUM('university','endowment') NOT NULL DEFAULT 'university',
    `donor_name` VARCHAR(200) NULL DEFAULT NULL,
    `citation` VARCHAR(500) NULL DEFAULT NULL,
    `programme_id` INT UNSIGNED NULL DEFAULT NULL,
    `level` ENUM('certificate','diploma','ug','pg','pg_diploma','integrated','mphil','phd') NULL DEFAULT NULL COMMENT 'When no programme: best of this level; both NULL = best of all',
    `basis` ENUM('cgpa','course') NOT NULL DEFAULT 'cgpa',
    `course_id` INT UNSIGNED NULL DEFAULT NULL,
    `first_attempt_only` TINYINT(1) NOT NULL DEFAULT 1,
    `min_cgpa` DECIMAL(4,2) NULL DEFAULT NULL,
    `winners` TINYINT UNSIGNED NOT NULL DEFAULT 1,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_awmd_code` (`fk_branchID`, `code`),
    KEY `idx_awmd_programme` (`programme_id`),
    KEY `idx_awmd_course` (`course_id`),
    CONSTRAINT `fk_awmd_programme` FOREIGN KEY (`programme_id`) REFERENCES `uni_programmes` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awmd_course` FOREIGN KEY (`course_id`) REFERENCES `uni_courses` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_awmd_values` CHECK (`winners` BETWEEN 1 AND 10 AND (`min_cgpa` IS NULL OR `min_cgpa` BETWEEN 0 AND 10)
        AND ((`basis` = 'course') = (`course_id` IS NOT NULL)) AND (`kind` <> 'endowment' OR `donor_name` IS NOT NULL)
        AND (`programme_id` IS NULL OR `level` IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='University and endowment medals with their rule (U6-Q10).';

CREATE TABLE IF NOT EXISTS `uni_awd_medal_lists` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `convocation_id` INT UNSIGNED NOT NULL,
    `medal_id` INT UNSIGNED NOT NULL,
    `status` ENUM('draft','in_approval','approved','rejected') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `generated_at` DATETIME NOT NULL,
    `approved_at` DATETIME NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_awml_pair` (`convocation_id`, `medal_id`),
    KEY `idx_awml_medal` (`medal_id`),
    KEY `idx_awml_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_awml_convocation` FOREIGN KEY (`convocation_id`) REFERENCES `uni_awd_convocations` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awml_medal` FOREIGN KEY (`medal_id`) REFERENCES `uni_awd_medals` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awml_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_awml_approved` CHECK ((`status` = 'approved') = (`approved_at` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Medal list per convocation and medal; M4 uni_medal_list.';

CREATE TABLE IF NOT EXISTS `uni_awd_medal_winners` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `medal_list_id` INT UNSIGNED NOT NULL,
    `award_id` INT UNSIGNED NOT NULL,
    `rank_no` TINYINT UNSIGNED NOT NULL,
    `score` DECIMAL(6,2) NOT NULL,
    `tie_break` JSON NULL DEFAULT NULL COMMENT '{percentage, credit_points, completed_on}',
    `tied` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Still tied after the tie-break: the approvers decide',
    `removed` TINYINT(1) NOT NULL DEFAULT 0,
    `removed_reason` VARCHAR(500) NULL DEFAULT NULL,
    `document_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Medal certificate',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_awmw_pair` (`medal_list_id`, `award_id`),
    KEY `idx_awmw_award` (`award_id`),
    KEY `idx_awmw_document` (`document_id`),
    CONSTRAINT `fk_awmw_list` FOREIGN KEY (`medal_list_id`) REFERENCES `uni_awd_medal_lists` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_awmw_award` FOREIGN KEY (`award_id`) REFERENCES `uni_awd_awards` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awmw_document` FOREIGN KEY (`document_id`) REFERENCES `uni_awd_documents` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_awmw_values` CHECK (`rank_no` >= 1 AND ((`removed` = 1) = (`removed_reason` IS NOT NULL)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Medal winners worked out by rule; removed rows keep their reason.';

CREATE TABLE IF NOT EXISTS `uni_awd_nad_batches` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `batch_no` VARCHAR(30) NOT NULL,
    `provider` ENUM('manual') NOT NULL DEFAULT 'manual',
    `list_id` INT UNSIGNED NULL DEFAULT NULL,
    `convocation_id` INT UNSIGNED NULL DEFAULT NULL,
    `status` ENUM('draft','exported','uploaded','closed') NOT NULL DEFAULT 'draft',
    `portal_reference` VARCHAR(100) NULL DEFAULT NULL,
    `exported_at` DATETIME NULL DEFAULT NULL,
    `uploaded_at` DATETIME NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_awnb_no` (`fk_branchID`, `batch_no`),
    KEY `idx_awnb_list` (`list_id`),
    KEY `idx_awnb_convocation` (`convocation_id`),
    CONSTRAINT `fk_awnb_list` FOREIGN KEY (`list_id`) REFERENCES `uni_awd_lists` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awnb_convocation` FOREIGN KEY (`convocation_id`) REFERENCES `uni_awd_convocations` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_awnb_source` CHECK ((`list_id` IS NULL) <> (`convocation_id` IS NULL) AND (`status` NOT IN ('uploaded','closed') OR `portal_reference` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='NAD-DigiLocker upload batches (U6-Q11); provider manual = export and upload by hand.';

CREATE TABLE IF NOT EXISTS `uni_awd_nad_items` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `batch_id` INT UNSIGNED NOT NULL,
    `award_id` INT UNSIGNED NOT NULL,
    `document_id` INT UNSIGNED NULL DEFAULT NULL,
    `status` ENUM('pending','exported','uploaded','confirmed','failed') NOT NULL DEFAULT 'pending',
    `error` VARCHAR(500) NULL DEFAULT NULL,
    `portal_ref` VARCHAR(100) NULL DEFAULT NULL,
    `confirmed_at` DATETIME NULL DEFAULT NULL,
    `updated_by` INT NULL DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_awni_pair` (`batch_id`, `award_id`),
    KEY `idx_awni_award` (`award_id`, `status`),
    KEY `idx_awni_document` (`document_id`),
    CONSTRAINT `fk_awni_batch` FOREIGN KEY (`batch_id`) REFERENCES `uni_awd_nad_batches` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_awni_award` FOREIGN KEY (`award_id`) REFERENCES `uni_awd_awards` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_awni_document` FOREIGN KEY (`document_id`) REFERENCES `uni_awd_documents` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_awni_values` CHECK ((`status` <> 'failed' OR `error` IS NOT NULL) AND ((`status` = 'confirmed') = (`confirmed_at` IS NOT NULL)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='One award in a NAD batch; only confirmed counts as in DigiLocker.';

CREATE TABLE IF NOT EXISTS `uni_awd_events` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `student_academic_id` INT UNSIGNED NULL DEFAULT NULL,
    `event` VARCHAR(40) NOT NULL,
    `ref_table` VARCHAR(40) NULL DEFAULT NULL,
    `ref_id` INT UNSIGNED NULL DEFAULT NULL,
    `details` JSON NULL DEFAULT NULL,
    `actor_id` INT NULL DEFAULT NULL,
    `actor_type` ENUM('admin','staff','student','system') NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_awev_student` (`student_academic_id`, `id`),
    KEY `idx_awev_ref` (`ref_table`, `ref_id`),
    CONSTRAINT `fk_awev_academic` FOREIGN KEY (`student_academic_id`) REFERENCES `uni_student_academic` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='U6 history (append-only: triggers block UPDATE and DELETE).';

DROP TRIGGER IF EXISTS `trg_awev_no_update`;
CREATE TRIGGER `trg_awev_no_update` BEFORE UPDATE ON `uni_awd_events` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_awd_events is append-only: rows cannot be changed';
DROP TRIGGER IF EXISTS `trg_awev_no_delete`;
CREATE TRIGGER `trg_awev_no_delete` BEFORE DELETE ON `uni_awd_events` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_awd_events is append-only: rows cannot be deleted';

-- @down
DROP TABLE IF EXISTS `uni_awd_events`;
DROP TABLE IF EXISTS `uni_awd_nad_items`;
DROP TABLE IF EXISTS `uni_awd_nad_batches`;
DROP TABLE IF EXISTS `uni_awd_medal_winners`;
DROP TABLE IF EXISTS `uni_awd_medal_lists`;
DROP TABLE IF EXISTS `uni_awd_medals`;
DROP TABLE IF EXISTS `uni_awd_registrations`;
DROP TABLE IF EXISTS `uni_awd_convocation_lists`;
DROP TABLE IF EXISTS `uni_awd_convocations`;
DROP TABLE IF EXISTS `uni_awd_withdrawals`;
DROP TABLE IF EXISTS `uni_awd_request_files`;
DROP TABLE IF EXISTS `uni_awd_requests`;
DROP TABLE IF EXISTS `uni_awd_documents`;
DROP TABLE IF EXISTS `uni_awd_awards`;
DROP TABLE IF EXISTS `uni_awd_lists`;
DROP TABLE IF EXISTS `uni_awd_clearance_items`;
DROP TABLE IF EXISTS `uni_awd_clearances`;
DROP TABLE IF EXISTS `uni_awd_clearance_sections`;
DROP TABLE IF EXISTS `uni_awd_settings`;
