-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Owner approved U13-Q1..Q12 as recommended on 2026-12-13 (docs/university/E7_U13_Legal_Cases_RTI_Design.html).
-- On approval: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline), after 20261212_030 (031, student panel services, is independent of it).
-- =====================================================================================================
-- @name: University legal cases (U13a): settings, courts, advocate panel, case register, parties, links, engagements, hearings, orders, tasks, fees, files, history
-- @module: ERP
-- @type: schema
-- @risk: low
-- @release: university-1.27
-- @description: Module U13a (phase E7). Position legal_officer (INSERT IGNORE). uni_legal_settings (per branch: internal number pattern and yearly counter, cause-list days, competent authority position and the alternate used when its holder is a party; the row is also the lock of every U13a write), uni_legal_courts (courts and tribunals kept by the legal office), uni_legal_advocates (advocate panel, optional M7 vendor to pay them), uni_legal_cases (court cases where the university is a party: court, case type, number and year, role, subject, relief, money at stake, department, nodal officer, sensitive flag, status, parent case for appeals and transfers, disposal, appeal decision), uni_legal_parties, uni_legal_links (student, staff or M18 / U12 case), uni_legal_engagements, uni_legal_hearings (diary with next date), uni_legal_orders, uni_legal_tasks (pleadings and compliance with due dates), uni_legal_fees (advocate fees with the M9 bill that pays them), uni_legal_files, uni_legal_events (append-only by triggers). No existing table is altered; staff, students, vendor, M2 units, M18 cases and M9 bills are only referenced.
-- @prerequisites: [{"type":"table_exists","table":"staff"},{"type":"table_exists","table":"students"},{"type":"table_exists","table":"vendor"},{"type":"table_exists","table":"uni_positions"},{"type":"table_exists","table":"uni_org_units"},{"type":"table_exists","table":"uni_user_scopes"},{"type":"table_exists","table":"uni_exp_bills"},{"type":"table_exists","table":"uni_cases"}]
-- @verify: [{"type":"table_exists","table":"uni_legal_settings"},{"type":"table_exists","table":"uni_legal_courts"},{"type":"table_exists","table":"uni_legal_advocates"},{"type":"table_exists","table":"uni_legal_cases"},{"type":"table_exists","table":"uni_legal_parties"},{"type":"table_exists","table":"uni_legal_links"},{"type":"table_exists","table":"uni_legal_engagements"},{"type":"table_exists","table":"uni_legal_hearings"},{"type":"table_exists","table":"uni_legal_orders"},{"type":"table_exists","table":"uni_legal_tasks"},{"type":"table_exists","table":"uni_legal_fees"},{"type":"table_exists","table":"uni_legal_files"},{"type":"table_exists","table":"uni_legal_events"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"uni_legal_settings"},{"type":"table_not_exists","table":"uni_legal_courts"},{"type":"table_not_exists","table":"uni_legal_advocates"},{"type":"table_not_exists","table":"uni_legal_cases"},{"type":"table_not_exists","table":"uni_legal_parties"},{"type":"table_not_exists","table":"uni_legal_links"},{"type":"table_not_exists","table":"uni_legal_engagements"},{"type":"table_not_exists","table":"uni_legal_hearings"},{"type":"table_not_exists","table":"uni_legal_orders"},{"type":"table_not_exists","table":"uni_legal_tasks"},{"type":"table_not_exists","table":"uni_legal_fees"},{"type":"table_not_exists","table":"uni_legal_files"},{"type":"table_not_exists","table":"uni_legal_events"}]
-- @recovery: Safe to retry in full: only CREATE TABLE IF NOT EXISTS, INSERT IGNORE, and each trigger is dropped (IF EXISTS) before it is created; no existing table is altered. errno 150 means staff / students / vendor are not INT InnoDB (checked on 2026-12-13 in the university tenant), or 001 / 003 / 018 / 028 has not run. Rollback drops the thirteen U13a tables and their triggers and keeps the legal_officer position (M3 scopes may name it); M9 bills linked to fees stay (they are ordinary bills). Roll back 032 before 028 and 018.
-- @up
INSERT IGNORE INTO `uni_positions` (`code`, `name`, `name_hi`, `level`, `is_system`, `sort_order`) VALUES
    ('legal_officer', 'Legal Officer', 'विधि अधिकारी', 'university', 1, 75);

CREATE TABLE IF NOT EXISTS `uni_legal_settings` (
    `fk_branchID` INT NOT NULL,
    `number_pattern` VARCHAR(60) NOT NULL DEFAULT 'LEG/{YYYY}/{SEQ4}' COMMENT 'Internal file number; tokens {YYYY}, {YY}, {SEQ3}-{SEQ6}',
    `seq_year` SMALLINT UNSIGNED NULL DEFAULT NULL COMMENT 'Year of the counter below',
    `seq_no` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Last number taken in seq_year',
    `cause_list_days` TINYINT UNSIGNED NOT NULL DEFAULT 7,
    `competent_position_code` VARCHAR(30) NOT NULL DEFAULT 'registrar' COMMENT 'U13-Q2: decides appeal / accept and settlements',
    `alternate_position_code` VARCHAR(30) NOT NULL DEFAULT 'vc' COMMENT 'Decides instead when a holder of the competent position is a party to the case',
    `updated_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`fk_branchID`),
    KEY `idx_lset_competent` (`competent_position_code`),
    KEY `idx_lset_alternate` (`alternate_position_code`),
    CONSTRAINT `fk_lset_competent` FOREIGN KEY (`competent_position_code`) REFERENCES `uni_positions` (`code`) ON DELETE RESTRICT,
    CONSTRAINT `fk_lset_alternate` FOREIGN KEY (`alternate_position_code`) REFERENCES `uni_positions` (`code`) ON DELETE RESTRICT,
    CONSTRAINT `chk_lset_values` CHECK (`cause_list_days` BETWEEN 1 AND 60 AND `competent_position_code` <> `alternate_position_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='U13a settings per branch; the row is the lock of every U13a write.';

CREATE TABLE IF NOT EXISTS `uni_legal_courts` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `name` VARCHAR(200) NOT NULL,
    `level` ENUM('supreme','high','district','tribunal','commission','other') NOT NULL,
    `place` VARCHAR(100) NULL DEFAULT NULL,
    `bench` VARCHAR(100) NOT NULL DEFAULT '' COMMENT 'Bench of a High Court or tribunal; empty when none',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_lcrt_name` (`fk_branchID`, `name`, `bench`),
    KEY `idx_lcrt_level` (`fk_branchID`, `level`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Courts, tribunals and forums (U13-Q3), kept by the legal office.';

CREATE TABLE IF NOT EXISTS `uni_legal_advocates` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `enrolment_no` VARCHAR(40) NOT NULL COMMENT 'Bar Council enrolment number',
    `phone` VARCHAR(20) NULL DEFAULT NULL,
    `email` VARCHAR(150) NULL DEFAULT NULL,
    `address` VARCHAR(500) NULL DEFAULT NULL,
    `courts` VARCHAR(500) NULL DEFAULT NULL COMMENT 'Courts where the advocate practises (text)',
    `vendor_id` INT NULL DEFAULT NULL COMMENT 'M7 vendor used to pay the advocate through M9 bills',
    `panel_from` DATE NULL DEFAULT NULL,
    `panel_to` DATE NULL DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ladv_enrolment` (`fk_branchID`, `enrolment_no`),
    KEY `idx_ladv_vendor` (`vendor_id`),
    CONSTRAINT `fk_ladv_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendor` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ladv_values` CHECK (`panel_to` IS NULL OR `panel_from` IS NULL OR `panel_to` >= `panel_from`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Advocate panel (U13-Q6).';

CREATE TABLE IF NOT EXISTS `uni_legal_cases` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `case_no` VARCHAR(40) NOT NULL COMMENT 'Internal file number (pattern in settings)',
    `court_id` INT UNSIGNED NOT NULL,
    `case_type` VARCHAR(80) NOT NULL COMMENT 'e.g. Writ Petition (Civil), Original Application, Consumer Complaint',
    `court_case_no` VARCHAR(60) NULL DEFAULT NULL COMMENT 'Number given by the court; empty until it is registered',
    `case_year` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `title` VARCHAR(300) NOT NULL COMMENT 'Cause title, e.g. A. Kumar v. UBK University',
    `filed_on` DATE NULL DEFAULT NULL,
    `notice_on` DATE NULL DEFAULT NULL COMMENT 'Date the university received notice',
    `university_role` ENUM('petitioner','respondent','appellant','third_party') NOT NULL,
    `subject` ENUM('service','admission','examination','fees','discipline','contract','property','recovery','consumer','criminal','other') NOT NULL,
    `relief_claimed` TEXT NULL,
    `claim_amount` DECIMAL(15,2) NULL DEFAULT NULL,
    `costs_claimed` DECIMAL(15,2) NULL DEFAULT NULL,
    `claim_direction` ENUM('payable','receivable') NULL DEFAULT NULL COMMENT 'payable = the university may have to pay (contingent liability)',
    `org_unit_id` INT UNSIGNED NOT NULL COMMENT 'Department in charge',
    `nodal_staff_id` INT NULL DEFAULT NULL COMMENT 'Nodal officer: sees the case, records hearings',
    `is_sensitive` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Seen by the legal office and the competent authority only; files encrypted',
    `status` ENUM('pending','disposed','withdrawn','transferred') NOT NULL DEFAULT 'pending',
    `parent_case_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Case this one continues (appeal, transfer, revision, review)',
    `parent_relation` ENUM('appeal','transfer','revision','review','other') NULL DEFAULT NULL,
    `disposed_on` DATE NULL DEFAULT NULL COMMENT 'Judgment date, or the date it was withdrawn or transferred',
    `result` ENUM('in_favour','against','partly','dismissed','withdrawn','settled') NULL DEFAULT NULL,
    `costs_awarded` DECIMAL(15,2) NULL DEFAULT NULL,
    `costs_direction` ENUM('for','against') NULL DEFAULT NULL COMMENT 'Costs awarded for or against the university',
    `judgment_summary` TEXT NULL,
    `closed_reason` VARCHAR(500) NULL DEFAULT NULL COMMENT 'Why withdrawn or transferred',
    `limitation_date` DATE NULL DEFAULT NULL COMMENT 'Last date to appeal, entered by the legal office',
    `appeal_decision` ENUM('appeal','accept') NULL DEFAULT NULL,
    `appeal_reason` VARCHAR(1000) NULL DEFAULT NULL,
    `appeal_decided_by` INT NULL DEFAULT NULL,
    `appeal_decided_by_type` ENUM('admin','staff') NULL DEFAULT NULL,
    `appeal_decided_at` DATETIME NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_by_type` ENUM('admin','staff') NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_lcas_no` (`fk_branchID`, `case_no`),
    UNIQUE KEY `uk_lcas_court_no` (`court_id`, `case_type`, `court_case_no`, `case_year`),
    KEY `idx_lcas_status` (`fk_branchID`, `status`, `subject`),
    KEY `idx_lcas_unit` (`org_unit_id`, `status`),
    KEY `idx_lcas_nodal` (`nodal_staff_id`, `status`),
    KEY `idx_lcas_parent` (`parent_case_id`),
    CONSTRAINT `fk_lcas_court` FOREIGN KEY (`court_id`) REFERENCES `uni_legal_courts` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_lcas_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_lcas_nodal` FOREIGN KEY (`nodal_staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_lcas_parent` FOREIGN KEY (`parent_case_id`) REFERENCES `uni_legal_cases` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_lcas_values` CHECK ((`case_year` IS NULL OR `case_year` BETWEEN 1950 AND 2100)
        AND (`claim_amount` IS NULL OR `claim_amount` >= 0) AND (`costs_claimed` IS NULL OR `costs_claimed` >= 0) AND (`costs_awarded` IS NULL OR `costs_awarded` >= 0)
        AND ((`claim_direction` IS NULL) = (`claim_amount` IS NULL AND `costs_claimed` IS NULL))
        AND ((`parent_case_id` IS NULL) = (`parent_relation` IS NULL))
        AND ((`status` = 'pending') = (`disposed_on` IS NULL))
        AND ((`status` = 'disposed') = (`result` IS NOT NULL))
        AND ((`status` IN ('withdrawn','transferred')) = (`closed_reason` IS NOT NULL))
        AND ((`costs_awarded` IS NULL) = (`costs_direction` IS NULL))
        AND (`appeal_decision` IS NULL OR `status` = 'disposed')
        AND ((`appeal_decision` IS NULL) = (`appeal_decided_at` IS NULL)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Legal case register (U13-Q3, Q7).';

CREATE TABLE IF NOT EXISTS `uni_legal_parties` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `case_id` INT UNSIGNED NOT NULL,
    `side` ENUM('petitioner','respondent','other') NOT NULL COMMENT 'Side in the cause title',
    `name` VARCHAR(200) NOT NULL,
    `party_kind` ENUM('person','organisation','government') NOT NULL DEFAULT 'person',
    `student_id` INT NULL DEFAULT NULL,
    `staff_id` INT NULL DEFAULT NULL,
    `address` VARCHAR(500) NULL DEFAULT NULL,
    `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_lpar_case` (`case_id`, `sort_order`),
    KEY `idx_lpar_student` (`student_id`),
    KEY `idx_lpar_staff` (`staff_id`),
    CONSTRAINT `fk_lpar_case` FOREIGN KEY (`case_id`) REFERENCES `uni_legal_cases` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_lpar_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_lpar_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_lpar_values` CHECK (`student_id` IS NULL OR `staff_id` IS NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Other parties of a legal case, optionally a student or staff member.';

CREATE TABLE IF NOT EXISTS `uni_legal_links` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `case_id` INT UNSIGNED NOT NULL,
    `link_kind` ENUM('student','staff','grievance_case') NOT NULL,
    `student_id` INT NULL DEFAULT NULL,
    `staff_id` INT NULL DEFAULT NULL,
    `grievance_case_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'M18 / U12 case that led to the litigation',
    `note` VARCHAR(300) NULL DEFAULT NULL,
    `link_ref` BIGINT AS (COALESCE(`student_id`, `staff_id`, `grievance_case_id`)) STORED,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_llnk_ref` (`case_id`, `link_kind`, `link_ref`),
    KEY `idx_llnk_student` (`student_id`),
    KEY `idx_llnk_staff` (`staff_id`),
    KEY `idx_llnk_grievance` (`grievance_case_id`),
    CONSTRAINT `fk_llnk_case` FOREIGN KEY (`case_id`) REFERENCES `uni_legal_cases` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_llnk_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_llnk_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_llnk_grievance` FOREIGN KEY (`grievance_case_id`) REFERENCES `uni_cases` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_llnk_values` CHECK (((`link_kind` = 'student') = (`student_id` IS NOT NULL)) AND ((`link_kind` = 'staff') = (`staff_id` IS NOT NULL))
        AND ((`link_kind` = 'grievance_case') = (`grievance_case_id` IS NOT NULL)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Records a legal case is about: a student, a staff member, an M18 or U12 case.';

CREATE TABLE IF NOT EXISTS `uni_legal_engagements` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `case_id` INT UNSIGNED NOT NULL,
    `advocate_id` INT UNSIGNED NOT NULL,
    `role` ENUM('lead','associate','senior_counsel') NOT NULL DEFAULT 'lead',
    `from_date` DATE NOT NULL,
    `to_date` DATE NULL DEFAULT NULL,
    `end_note` VARCHAR(500) NULL DEFAULT NULL,
    `open_key` TINYINT AS (IF(`to_date` IS NULL, 1, NULL)) STORED COMMENT 'One open engagement per advocate and case',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_leng_open` (`case_id`, `advocate_id`, `open_key`),
    KEY `idx_leng_advocate` (`advocate_id`),
    CONSTRAINT `fk_leng_case` FOREIGN KEY (`case_id`) REFERENCES `uni_legal_cases` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_leng_advocate` FOREIGN KEY (`advocate_id`) REFERENCES `uni_legal_advocates` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_leng_values` CHECK (`to_date` IS NULL OR `to_date` >= `from_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Advocates engaged on a case (U13-Q6).';

CREATE TABLE IF NOT EXISTS `uni_legal_hearings` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `case_id` INT UNSIGNED NOT NULL,
    `hearing_date` DATE NOT NULL,
    `stage` ENUM('admission','notice','pleadings','evidence','arguments','reserved','judgment','other') NOT NULL,
    `purpose` VARCHAR(300) NULL DEFAULT NULL COMMENT 'What the hearing is listed for',
    `outcome` ENUM('held','adjourned','not_taken_up') NULL DEFAULT NULL COMMENT 'NULL until recorded',
    `proceedings` TEXT NULL,
    `advocate_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Advocate who appeared',
    `next_date` DATE NULL DEFAULT NULL,
    `next_hearing_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Row made for the next date',
    `recorded_by` INT NULL DEFAULT NULL,
    `recorded_at` DATETIME NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_lhea_date` (`case_id`, `hearing_date`),
    KEY `idx_lhea_date` (`hearing_date`, `outcome`),
    KEY `idx_lhea_advocate` (`advocate_id`),
    KEY `idx_lhea_next` (`next_hearing_id`),
    CONSTRAINT `fk_lhea_case` FOREIGN KEY (`case_id`) REFERENCES `uni_legal_cases` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_lhea_advocate` FOREIGN KEY (`advocate_id`) REFERENCES `uni_legal_advocates` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_lhea_next` FOREIGN KEY (`next_hearing_id`) REFERENCES `uni_legal_hearings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_lhea_values` CHECK (((`outcome` IS NULL) = (`recorded_at` IS NULL))
        AND (`outcome` IS NOT NULL OR (`proceedings` IS NULL AND `next_date` IS NULL AND `advocate_id` IS NULL))
        AND (`next_date` IS NULL OR `next_date` > `hearing_date`) AND (`next_hearing_id` IS NULL OR `next_date` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Hearings diary (U13-Q4).';

CREATE TABLE IF NOT EXISTS `uni_legal_orders` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `case_id` INT UNSIGNED NOT NULL,
    `hearing_id` INT UNSIGNED NULL DEFAULT NULL,
    `order_date` DATE NOT NULL,
    `kind` ENUM('interim','final','other') NOT NULL,
    `summary` TEXT NOT NULL,
    `compliance_due` DATE NULL DEFAULT NULL COMMENT 'Date by which the university must comply',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_lord_case` (`case_id`, `order_date`),
    KEY `idx_lord_hearing` (`hearing_id`),
    CONSTRAINT `fk_lord_case` FOREIGN KEY (`case_id`) REFERENCES `uni_legal_cases` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_lord_hearing` FOREIGN KEY (`hearing_id`) REFERENCES `uni_legal_hearings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_lord_values` CHECK (`compliance_due` IS NULL OR `compliance_due` >= `order_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Interim and final orders (U13-Q7).';

CREATE TABLE IF NOT EXISTS `uni_legal_tasks` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `case_id` INT UNSIGNED NOT NULL,
    `order_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Order to comply with',
    `kind` ENUM('counter_affidavit','written_statement','reply','rejoinder','documents','compliance','other') NOT NULL,
    `title` VARCHAR(300) NOT NULL,
    `due_on` DATE NOT NULL,
    `responsible_staff_id` INT NOT NULL,
    `status` ENUM('open','done','dropped') NOT NULL DEFAULT 'open',
    `closed_on` DATE NULL DEFAULT NULL,
    `note` VARCHAR(1000) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_by_type` ENUM('admin','staff') NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_ltsk_case` (`case_id`, `status`),
    KEY `idx_ltsk_order` (`order_id`),
    KEY `idx_ltsk_staff` (`responsible_staff_id`, `status`, `due_on`),
    KEY `idx_ltsk_due` (`status`, `due_on`),
    CONSTRAINT `fk_ltsk_case` FOREIGN KEY (`case_id`) REFERENCES `uni_legal_cases` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ltsk_order` FOREIGN KEY (`order_id`) REFERENCES `uni_legal_orders` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ltsk_staff` FOREIGN KEY (`responsible_staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ltsk_values` CHECK (((`status` = 'open') = (`closed_on` IS NULL)) AND (`kind` = 'compliance' OR `order_id` IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Pleadings and compliance tasks with due dates (U13-Q5).';

CREATE TABLE IF NOT EXISTS `uni_legal_fees` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `case_id` INT UNSIGNED NOT NULL,
    `advocate_id` INT UNSIGNED NOT NULL,
    `fee_date` DATE NOT NULL,
    `kind` ENUM('retainer','appearance','drafting','clerkage','other') NOT NULL,
    `amount` DECIMAL(12,2) NOT NULL,
    `hearing_id` INT UNSIGNED NULL DEFAULT NULL,
    `note` VARCHAR(500) NULL DEFAULT NULL,
    `bill_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'M9 vendor bill that pays this fee',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_lfee_case` (`case_id`),
    KEY `idx_lfee_advocate` (`advocate_id`, `fee_date`),
    KEY `idx_lfee_hearing` (`hearing_id`),
    KEY `idx_lfee_bill` (`bill_id`),
    CONSTRAINT `fk_lfee_case` FOREIGN KEY (`case_id`) REFERENCES `uni_legal_cases` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_lfee_advocate` FOREIGN KEY (`advocate_id`) REFERENCES `uni_legal_advocates` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_lfee_hearing` FOREIGN KEY (`hearing_id`) REFERENCES `uni_legal_hearings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_lfee_bill` FOREIGN KEY (`bill_id`) REFERENCES `uni_exp_bills` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_lfee_values` CHECK (`amount` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Advocate fees per case (U13-Q6); paid only through M9 bills.';

CREATE TABLE IF NOT EXISTS `uni_legal_files` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `case_id` INT UNSIGNED NOT NULL,
    `order_id` INT UNSIGNED NULL DEFAULT NULL,
    `hearing_id` INT UNSIGNED NULL DEFAULT NULL,
    `kind` ENUM('pleading','notice','order','judgment','evidence','correspondence','other') NOT NULL,
    `title` VARCHAR(200) NOT NULL,
    `file_path` VARCHAR(255) NOT NULL,
    `file_name` VARCHAR(150) NOT NULL,
    `mime_type` VARCHAR(100) NOT NULL,
    `size_bytes` INT UNSIGNED NOT NULL,
    `sha256` CHAR(64) NOT NULL COMMENT 'Of the plain file',
    `is_encrypted` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = in the M18 vault (sensitive case)',
    `uploaded_by` INT NOT NULL,
    `uploaded_by_type` ENUM('admin','staff') NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_lfil_case` (`case_id`),
    KEY `idx_lfil_order` (`order_id`),
    KEY `idx_lfil_hearing` (`hearing_id`),
    CONSTRAINT `fk_lfil_case` FOREIGN KEY (`case_id`) REFERENCES `uni_legal_cases` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_lfil_order` FOREIGN KEY (`order_id`) REFERENCES `uni_legal_orders` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_lfil_hearing` FOREIGN KEY (`hearing_id`) REFERENCES `uni_legal_hearings` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Case files (U13-Q11): secure/unilegal/, or the M18 vault for sensitive cases.';

CREATE TABLE IF NOT EXISTS `uni_legal_events` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `case_id` INT UNSIGNED NOT NULL,
    `event` VARCHAR(40) NOT NULL,
    `note` VARCHAR(1000) NULL DEFAULT NULL,
    `actor_id` INT NULL DEFAULT NULL,
    `actor_type` ENUM('admin','staff','system') NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_lev_case` (`case_id`, `id`),
    CONSTRAINT `fk_lev_case` FOREIGN KEY (`case_id`) REFERENCES `uni_legal_cases` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Legal case history (append-only: triggers block UPDATE and DELETE).';

DROP TRIGGER IF EXISTS `trg_lev_no_update`;
CREATE TRIGGER `trg_lev_no_update` BEFORE UPDATE ON `uni_legal_events` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_legal_events is append-only: rows cannot be changed';
DROP TRIGGER IF EXISTS `trg_lev_no_delete`;
CREATE TRIGGER `trg_lev_no_delete` BEFORE DELETE ON `uni_legal_events` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_legal_events is append-only: rows cannot be deleted';
-- @down
DROP TRIGGER IF EXISTS `trg_lev_no_delete`;
DROP TRIGGER IF EXISTS `trg_lev_no_update`;
DROP TABLE IF EXISTS `uni_legal_events`;
DROP TABLE IF EXISTS `uni_legal_files`;
DROP TABLE IF EXISTS `uni_legal_fees`;
DROP TABLE IF EXISTS `uni_legal_tasks`;
DROP TABLE IF EXISTS `uni_legal_orders`;
DROP TABLE IF EXISTS `uni_legal_hearings`;
DROP TABLE IF EXISTS `uni_legal_engagements`;
DROP TABLE IF EXISTS `uni_legal_links`;
DROP TABLE IF EXISTS `uni_legal_parties`;
DROP TABLE IF EXISTS `uni_legal_cases`;
DROP TABLE IF EXISTS `uni_legal_advocates`;
DROP TABLE IF EXISTS `uni_legal_courts`;
DROP TABLE IF EXISTS `uni_legal_settings`;
