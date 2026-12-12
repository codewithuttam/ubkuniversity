-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Owner approved M18-Q1..Q12 as recommended on 2026-12-12 (docs/university/E7_M18_Grievance_Case_Management_Design.html).
-- On approval: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline), after 20261212_027.
-- =====================================================================================================
-- @name: University grievance and case management (M18): case types on M15 cells, routing, cases, parties, panel, inquiry, decisions, appeals, access log
-- @module: ERP
-- @type: schema
-- @risk: low
-- @release: university-1.23
-- @description: Module M18 (phase E7, second part). Position grievance_officer (INSERT IGNORE). uni_case_types (one per kind of complaint: handling M15 body, appellate body, competent authority position, who may complain and be a respondent, standard or strict confidentiality, decides or recommends, conciliation, deadline days, number pattern and yearly counter; the row is also the lock while a number is taken), uni_case_type_bodies (routing: unit -> body), uni_case_categories, uni_cases (number, type, category, handling body, subject, details encrypted for strict types, received date and channel, status, stage first / appeal, current due date, outcome), uni_case_parties (complainants and respondents: student, staff, outsider or unit; notice served and reply due), uni_case_panel (M15 seats per stage, presiding officer, recusal), uni_case_events (history, append-only by triggers), uni_case_hearings, uni_case_statements (complaint, notices, replies, statements, panel notes), uni_case_files, uni_case_interim (interim relief), uni_case_decisions (per stage: findings, outcome, relief or recommendation, issue), uni_case_actions (action by the competent authority), uni_case_appeals (one per case), uni_case_access_log (every opening of a case, file or letter; append-only by triggers), uni_case_awareness (awareness programmes for the annual reports). No existing table is altered; M15 bodies and seats are only referenced. Real foreign keys everywhere; actors have no FK, as in M4 and M15.
-- @prerequisites: [{"type":"table_exists","table":"staff"},{"type":"table_exists","table":"students"},{"type":"table_exists","table":"uni_positions"},{"type":"table_exists","table":"uni_org_units"},{"type":"table_exists","table":"uni_user_scopes"},{"type":"table_exists","table":"uni_gov_bodies"},{"type":"table_exists","table":"uni_gov_members"}]
-- @verify: [{"type":"table_exists","table":"uni_case_types"},{"type":"table_exists","table":"uni_case_type_bodies"},{"type":"table_exists","table":"uni_case_categories"},{"type":"table_exists","table":"uni_cases"},{"type":"table_exists","table":"uni_case_parties"},{"type":"table_exists","table":"uni_case_panel"},{"type":"table_exists","table":"uni_case_events"},{"type":"table_exists","table":"uni_case_hearings"},{"type":"table_exists","table":"uni_case_statements"},{"type":"table_exists","table":"uni_case_files"},{"type":"table_exists","table":"uni_case_interim"},{"type":"table_exists","table":"uni_case_decisions"},{"type":"table_exists","table":"uni_case_actions"},{"type":"table_exists","table":"uni_case_appeals"},{"type":"table_exists","table":"uni_case_access_log"},{"type":"table_exists","table":"uni_case_awareness"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"uni_case_types"},{"type":"table_not_exists","table":"uni_case_type_bodies"},{"type":"table_not_exists","table":"uni_case_categories"},{"type":"table_not_exists","table":"uni_cases"},{"type":"table_not_exists","table":"uni_case_parties"},{"type":"table_not_exists","table":"uni_case_panel"},{"type":"table_not_exists","table":"uni_case_events"},{"type":"table_not_exists","table":"uni_case_hearings"},{"type":"table_not_exists","table":"uni_case_statements"},{"type":"table_not_exists","table":"uni_case_files"},{"type":"table_not_exists","table":"uni_case_interim"},{"type":"table_not_exists","table":"uni_case_decisions"},{"type":"table_not_exists","table":"uni_case_actions"},{"type":"table_not_exists","table":"uni_case_appeals"},{"type":"table_not_exists","table":"uni_case_access_log"},{"type":"table_not_exists","table":"uni_case_awareness"}]
-- @recovery: Safe to retry in full: only CREATE TABLE IF NOT EXISTS, INSERT IGNORE, and each trigger is dropped (IF EXISTS) before it is created; no existing table is altered. errno 150 means staff / students are not INT InnoDB (checked on 2026-12-12 in the university tenant), or 002 / 003 / 027 has not run. Rollback drops the sixteen M18 tables and their triggers and keeps the grievance_officer position (M3 scopes may name it); encrypted files under secure/unicase/ stay. Roll back 028 before 027.
-- @up
INSERT IGNORE INTO `uni_positions` (`code`, `name`, `name_hi`, `level`, `is_system`, `sort_order`) VALUES
    ('grievance_officer', 'Grievance Officer', 'शिकायत अधिकारी', 'university', 1, 71);

CREATE TABLE IF NOT EXISTS `uni_case_types` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `code` VARCHAR(20) NOT NULL COMMENT '{CODE} in the number pattern, e.g. SGRC, ICC',
    `name` VARCHAR(150) NOT NULL,
    `template_key` VARCHAR(30) NULL DEFAULT NULL COMMENT 'sgrc, icc, scst, equal_opportunity, general; U12 / U13 add their own',
    `body_id` INT UNSIGNED NOT NULL COMMENT 'Default handling M15 body',
    `appellate_body_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'M15 body that hears appeals (Ombudsperson); NULL = no appeal',
    `competent_position_code` VARCHAR(30) NULL DEFAULT NULL COMMENT 'M3 position that acts on a recommendation and decides interim relief',
    `complainant_kinds` SET('student','staff','external') NOT NULL DEFAULT 'student',
    `respondent_kinds` SET('student','staff','external','unit') NOT NULL DEFAULT 'staff,unit',
    `confidentiality` ENUM('standard','strict') NOT NULL DEFAULT 'standard',
    `outcome_mode` ENUM('decides','recommends') NOT NULL DEFAULT 'decides',
    `allows_conciliation` TINYINT(1) NOT NULL DEFAULT 0,
    `allows_self_filing` TINYINT(1) NOT NULL DEFAULT 1,
    `filing_days` SMALLINT UNSIGNED NULL DEFAULT NULL COMMENT 'Days after the incident to complain; NULL = no limit',
    `filing_extension_days` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `ack_days` SMALLINT UNSIGNED NOT NULL DEFAULT 3,
    `notice_days` SMALLINT UNSIGNED NOT NULL DEFAULT 7 COMMENT 'Notice to a respondent, days after acknowledgement',
    `reply_days` SMALLINT UNSIGNED NOT NULL DEFAULT 10,
    `decision_days` SMALLINT UNSIGNED NOT NULL DEFAULT 15 COMMENT 'Decision or report, days after receipt',
    `report_days` SMALLINT UNSIGNED NOT NULL DEFAULT 10 COMMENT 'Issue to the parties / competent authority, days after the decision',
    `action_days` SMALLINT UNSIGNED NOT NULL DEFAULT 60 COMMENT 'Competent authority acts, days after the report',
    `appeal_days` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `appeal_decision_days` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `number_pattern` VARCHAR(60) NOT NULL DEFAULT '{CODE}/{YYYY}/{SEQ4}',
    `seq_year` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `next_seq` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_by` INT NULL DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_cty_code` (`fk_branchID`, `code`),
    KEY `idx_cty_body` (`body_id`),
    KEY `idx_cty_appellate` (`appellate_body_id`),
    KEY `idx_cty_position` (`competent_position_code`),
    KEY `idx_cty_template` (`fk_branchID`, `template_key`),
    CONSTRAINT `fk_cty_body` FOREIGN KEY (`body_id`) REFERENCES `uni_gov_bodies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_cty_appellate` FOREIGN KEY (`appellate_body_id`) REFERENCES `uni_gov_bodies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_cty_position` FOREIGN KEY (`competent_position_code`) REFERENCES `uni_positions` (`code`) ON DELETE RESTRICT,
    CONSTRAINT `chk_cty_values` CHECK ((`appellate_body_id` IS NULL OR `appellate_body_id` <> `body_id`)
        AND ((`appeal_days` IS NULL) = (`appellate_body_id` IS NULL)) AND ((`appeal_days` IS NULL) = (`appeal_decision_days` IS NULL))
        AND (`outcome_mode` = 'decides' OR `competent_position_code` IS NOT NULL)
        AND `complainant_kinds` <> '' AND `respondent_kinds` <> ''
        AND (`filing_days` IS NULL OR `filing_days` BETWEEN 1 AND 3650) AND `filing_extension_days` <= 3650
        AND `ack_days` <= 365 AND `notice_days` <= 365 AND `reply_days` <= 365 AND `decision_days` BETWEEN 1 AND 730 AND `report_days` <= 365 AND `action_days` <= 365
        AND (`appeal_days` IS NULL OR `appeal_days` BETWEEN 1 AND 365) AND (`appeal_decision_days` IS NULL OR `appeal_decision_days` BETWEEN 1 AND 730) AND `next_seq` >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Kinds of complaint (M18-Q2) on M15 cells.';

CREATE TABLE IF NOT EXISTS `uni_case_type_bodies` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `type_id` INT UNSIGNED NOT NULL,
    `org_unit_id` INT UNSIGNED NOT NULL,
    `body_id` INT UNSIGNED NOT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ctb_type_unit` (`type_id`, `org_unit_id`),
    KEY `idx_ctb_unit` (`org_unit_id`),
    KEY `idx_ctb_body` (`body_id`),
    CONSTRAINT `fk_ctb_type` FOREIGN KEY (`type_id`) REFERENCES `uni_case_types` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ctb_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ctb_body` FOREIGN KEY (`body_id`) REFERENCES `uni_gov_bodies` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Routing (M18-Q3): a campus or faculty cell for complainants of that unit and below.';

CREATE TABLE IF NOT EXISTS `uni_case_categories` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `type_id` INT UNSIGNED NOT NULL,
    `code` VARCHAR(30) NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ccat_code` (`type_id`, `code`),
    CONSTRAINT `fk_ccat_type` FOREIGN KEY (`type_id`) REFERENCES `uni_case_types` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Categories per case type (UGC 2023 list for SGRC).';

CREATE TABLE IF NOT EXISTS `uni_cases` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `type_id` INT UNSIGNED NOT NULL,
    `case_no` VARCHAR(60) NOT NULL,
    `category_id` INT UNSIGNED NULL DEFAULT NULL,
    `body_id` INT UNSIGNED NOT NULL COMMENT 'Handling body (routed, or moved by the office before the inquiry)',
    `subject` VARCHAR(200) NOT NULL COMMENT 'Short neutral title; never encrypted',
    `details` MEDIUMTEXT NOT NULL COMMENT 'Encrypted (base64 AES-256-GCM) when is_encrypted = 1',
    `is_encrypted` TINYINT(1) NOT NULL DEFAULT 0,
    `incident_date` DATE NULL DEFAULT NULL,
    `received_on` DATE NOT NULL,
    `channel` ENUM('portal','paper','email','ugc_portal','referred') NOT NULL,
    `external_ref` VARCHAR(100) NULL DEFAULT NULL COMMENT 'UGC portal (e-Samadhan) or other reference',
    `on_behalf` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Entered by the office for the complainant',
    `filed_by` INT NOT NULL,
    `filed_by_type` ENUM('admin','staff','student') NOT NULL,
    `related_case_id` INT UNSIGNED NULL DEFAULT NULL,
    `late_reason` VARCHAR(1000) NULL DEFAULT NULL COMMENT 'Why a complaint after the filing window was admitted',
    `status` ENUM('received','acknowledged','under_inquiry','decided','reported','action_taken','appealed','appeal_decided','closed','conciliated','withdrawn') NOT NULL DEFAULT 'received',
    `stage` ENUM('first','appeal') NOT NULL DEFAULT 'first',
    `due_on` DATE NULL DEFAULT NULL,
    `due_what` VARCHAR(30) NULL DEFAULT NULL COMMENT 'acknowledge, decision, issue, action, appeal_decision',
    `acknowledged_on` DATE NULL DEFAULT NULL,
    `outcome` ENUM('upheld','partly_upheld','dismissed','not_maintainable','false_complaint','conciliated','withdrawn') NULL DEFAULT NULL,
    `appeal_until` DATE NULL DEFAULT NULL,
    `withdraw_requested_on` DATE NULL DEFAULT NULL,
    `conciliation_requested_on` DATE NULL DEFAULT NULL,
    `closed_on` DATE NULL DEFAULT NULL,
    `close_note` VARCHAR(500) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_case_no` (`fk_branchID`, `case_no`),
    KEY `idx_case_type` (`type_id`, `status`),
    KEY `idx_case_body` (`body_id`, `status`),
    KEY `idx_case_category` (`category_id`),
    KEY `idx_case_related` (`related_case_id`),
    KEY `idx_case_due` (`fk_branchID`, `due_on`),
    CONSTRAINT `fk_case_type` FOREIGN KEY (`type_id`) REFERENCES `uni_case_types` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_case_category` FOREIGN KEY (`category_id`) REFERENCES `uni_case_categories` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_case_body` FOREIGN KEY (`body_id`) REFERENCES `uni_gov_bodies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_case_related` FOREIGN KEY (`related_case_id`) REFERENCES `uni_cases` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_case_values` CHECK (((`closed_on` IS NOT NULL) = (`status` IN ('closed','conciliated','withdrawn')))
        AND (`stage` = 'first' OR `status` IN ('appealed','appeal_decided','action_taken','closed'))
        AND (`incident_date` IS NULL OR `incident_date` <= `received_on`)
        AND (`acknowledged_on` IS NULL OR `acknowledged_on` >= `received_on`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Cases (M18-Q4); the row is the lock of every write about the case.';

CREATE TABLE IF NOT EXISTS `uni_case_parties` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `case_id` INT UNSIGNED NOT NULL,
    `role` ENUM('complainant','respondent') NOT NULL,
    `party_kind` ENUM('student','staff','external','unit') NOT NULL,
    `student_id` INT NULL DEFAULT NULL,
    `staff_id` INT NULL DEFAULT NULL,
    `org_unit_id` INT UNSIGNED NULL DEFAULT NULL,
    `ext_name` VARCHAR(150) NULL DEFAULT NULL,
    `ext_contact` VARCHAR(150) NULL DEFAULT NULL,
    `ext_address` VARCHAR(300) NULL DEFAULT NULL,
    `served_on` DATE NULL DEFAULT NULL COMMENT 'Respondent: notice served; the respondent sees the case from this day',
    `reply_due` DATE NULL DEFAULT NULL,
    `added_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_cpty_case` (`case_id`, `role`),
    KEY `idx_cpty_student` (`student_id`),
    KEY `idx_cpty_staff` (`staff_id`),
    KEY `idx_cpty_unit` (`org_unit_id`),
    CONSTRAINT `fk_cpty_case` FOREIGN KEY (`case_id`) REFERENCES `uni_cases` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_cpty_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_cpty_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_cpty_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_cpty_kind` CHECK (
        (`party_kind` = 'student' AND `student_id` IS NOT NULL AND `staff_id` IS NULL AND `org_unit_id` IS NULL AND `ext_name` IS NULL)
        OR (`party_kind` = 'staff' AND `staff_id` IS NOT NULL AND `student_id` IS NULL AND `org_unit_id` IS NULL AND `ext_name` IS NULL)
        OR (`party_kind` = 'unit' AND `org_unit_id` IS NOT NULL AND `student_id` IS NULL AND `staff_id` IS NULL AND `ext_name` IS NULL)
        OR (`party_kind` = 'external' AND `ext_name` IS NOT NULL AND `student_id` IS NULL AND `staff_id` IS NULL AND `org_unit_id` IS NULL)),
    CONSTRAINT `chk_cpty_values` CHECK ((`role` = 'respondent' OR (`served_on` IS NULL AND `reply_due` IS NULL))
        AND (`party_kind` <> 'unit' OR `role` = 'respondent') AND (`reply_due` IS NULL OR (`served_on` IS NOT NULL AND `reply_due` >= `served_on`)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Complainants and respondents (M18-Q4).';

CREATE TABLE IF NOT EXISTS `uni_case_panel` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `case_id` INT UNSIGNED NOT NULL,
    `stage` ENUM('first','appeal') NOT NULL,
    `body_id` INT UNSIGNED NOT NULL,
    `seat_id` INT UNSIGNED NOT NULL,
    `role` ENUM('presiding','member','external_member') NOT NULL DEFAULT 'member',
    `is_woman` TINYINT(1) NULL DEFAULT NULL COMMENT 'For the ICC composition check; from staff / student gender, or given for an outsider',
    `recused_on` DATE NULL DEFAULT NULL,
    `recusal_reason` VARCHAR(500) NULL DEFAULT NULL,
    `added_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_cpnl_seat` (`case_id`, `stage`, `seat_id`),
    KEY `idx_cpnl_body` (`body_id`),
    KEY `idx_cpnl_seat` (`seat_id`),
    CONSTRAINT `fk_cpnl_case` FOREIGN KEY (`case_id`) REFERENCES `uni_cases` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_cpnl_body` FOREIGN KEY (`body_id`) REFERENCES `uni_gov_bodies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_cpnl_seat` FOREIGN KEY (`seat_id`) REFERENCES `uni_gov_members` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_cpnl_values` CHECK ((`recused_on` IS NULL) = (`recusal_reason` IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Inquiry panel per stage (M18-Q5): M15 seats, recusals kept.';

CREATE TABLE IF NOT EXISTS `uni_case_events` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `case_id` INT UNSIGNED NOT NULL,
    `event` VARCHAR(40) NOT NULL,
    `from_status` VARCHAR(20) NULL DEFAULT NULL,
    `to_status` VARCHAR(20) NULL DEFAULT NULL,
    `old_due` DATE NULL DEFAULT NULL,
    `new_due` DATE NULL DEFAULT NULL,
    `note` VARCHAR(1000) NULL DEFAULT NULL,
    `actor_id` INT NULL DEFAULT NULL,
    `actor_type` ENUM('admin','staff','student','system') NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_cev_case` (`case_id`, `id`),
    CONSTRAINT `fk_cev_case` FOREIGN KEY (`case_id`) REFERENCES `uni_cases` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Case history (append-only: triggers block UPDATE and DELETE).';

CREATE TABLE IF NOT EXISTS `uni_case_hearings` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `case_id` INT UNSIGNED NOT NULL,
    `stage` ENUM('first','appeal') NOT NULL,
    `hearing_date` DATE NOT NULL,
    `mode` ENUM('in_person','online','hybrid') NOT NULL DEFAULT 'in_person',
    `venue` VARCHAR(200) NULL DEFAULT NULL,
    `attendees` VARCHAR(1000) NULL DEFAULT NULL,
    `proceedings` MEDIUMTEXT NULL DEFAULT NULL COMMENT 'Encrypted when is_encrypted = 1',
    `is_encrypted` TINYINT(1) NOT NULL DEFAULT 0,
    `adjourned` TINYINT(1) NOT NULL DEFAULT 0,
    `next_date` DATE NULL DEFAULT NULL,
    `recorded_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_chr_case` (`case_id`, `hearing_date`),
    CONSTRAINT `fk_chr_case` FOREIGN KEY (`case_id`) REFERENCES `uni_cases` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_chr_values` CHECK (`next_date` IS NULL OR `next_date` > `hearing_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Hearings (M18-Q5).';

CREATE TABLE IF NOT EXISTS `uni_case_statements` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `case_id` INT UNSIGNED NOT NULL,
    `stage` ENUM('first','appeal') NOT NULL,
    `party_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'From the party (reply, statement) or, for a notice, to the party; NULL for a panel note',
    `kind` ENUM('notice','reply','statement','submission','note') NOT NULL,
    `body` MEDIUMTEXT NOT NULL COMMENT 'Encrypted when is_encrypted = 1',
    `is_encrypted` TINYINT(1) NOT NULL DEFAULT 0,
    `via` ENUM('portal','panel','office') NOT NULL,
    `submitted_by` INT NOT NULL,
    `submitted_by_type` ENUM('admin','staff','student') NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_cst_case` (`case_id`, `id`),
    KEY `idx_cst_party` (`party_id`),
    CONSTRAINT `fk_cst_case` FOREIGN KEY (`case_id`) REFERENCES `uni_cases` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_cst_party` FOREIGN KEY (`party_id`) REFERENCES `uni_case_parties` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_cst_values` CHECK ((`kind` = 'note') = (`party_id` IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Notices, replies, statements, submissions and panel notes (M18-Q5).';

CREATE TABLE IF NOT EXISTS `uni_case_files` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `case_id` INT UNSIGNED NOT NULL,
    `stage` ENUM('first','appeal') NOT NULL,
    `statement_id` INT UNSIGNED NULL DEFAULT NULL,
    `kind` ENUM('evidence','reply','signed_decision','letter','other') NOT NULL DEFAULT 'evidence',
    `file_path` VARCHAR(255) NOT NULL,
    `file_name` VARCHAR(150) NOT NULL,
    `mime_type` VARCHAR(100) NOT NULL,
    `size_bytes` INT UNSIGNED NOT NULL,
    `sha256` CHAR(64) NOT NULL,
    `is_encrypted` TINYINT(1) NOT NULL DEFAULT 0,
    `party_visible` TINYINT(1) NOT NULL DEFAULT 0,
    `uploaded_by` INT NOT NULL,
    `uploaded_by_type` ENUM('admin','staff','student') NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_cfl_case` (`case_id`),
    KEY `idx_cfl_statement` (`statement_id`),
    CONSTRAINT `fk_cfl_case` FOREIGN KEY (`case_id`) REFERENCES `uni_cases` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_cfl_statement` FOREIGN KEY (`statement_id`) REFERENCES `uni_case_statements` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_cfl_values` CHECK (`size_bytes` > 0 AND `size_bytes` <= 20971520)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Evidence and signed copies; outside the web root, encrypted for strict types (M18-Q8).';

CREATE TABLE IF NOT EXISTS `uni_case_interim` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `case_id` INT UNSIGNED NOT NULL,
    `measure` VARCHAR(500) NOT NULL,
    `requested_on` DATE NOT NULL,
    `requested_by_party_id` INT UNSIGNED NULL DEFAULT NULL,
    `status` ENUM('requested','recommended','granted','refused','withdrawn') NOT NULL DEFAULT 'requested',
    `recommendation` VARCHAR(1000) NULL DEFAULT NULL,
    `recommended_on` DATE NULL DEFAULT NULL,
    `decided_by` INT NULL DEFAULT NULL,
    `decided_on` DATE NULL DEFAULT NULL,
    `decision_note` VARCHAR(1000) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_cint_case` (`case_id`),
    KEY `idx_cint_party` (`requested_by_party_id`),
    CONSTRAINT `fk_cint_case` FOREIGN KEY (`case_id`) REFERENCES `uni_cases` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_cint_party` FOREIGN KEY (`requested_by_party_id`) REFERENCES `uni_case_parties` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_cint_values` CHECK ((`status` IN ('granted','refused')) = (`decided_on` IS NOT NULL)
        AND (`status` <> 'recommended' OR `recommended_on` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Interim relief (M18-Q5, POSH section 12).';

CREATE TABLE IF NOT EXISTS `uni_case_decisions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `case_id` INT UNSIGNED NOT NULL,
    `stage` ENUM('first','appeal') NOT NULL,
    `outcome` ENUM('upheld','partly_upheld','dismissed','not_maintainable','false_complaint','conciliated','withdrawn') NOT NULL,
    `findings` MEDIUMTEXT NOT NULL COMMENT 'Findings, conciliation terms or withdrawal note; encrypted when is_encrypted = 1',
    `is_encrypted` TINYINT(1) NOT NULL DEFAULT 0,
    `relief` VARCHAR(2000) NULL DEFAULT NULL COMMENT 'Relief ordered (decides) or action recommended (recommends)',
    `dissent` VARCHAR(2000) NULL DEFAULT NULL,
    `decided_on` DATE NOT NULL,
    `decided_by` INT NOT NULL,
    `decided_by_type` ENUM('admin','staff') NOT NULL,
    `letter_no` VARCHAR(60) NULL DEFAULT NULL,
    `issued_on` DATE NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_cdec_stage` (`case_id`, `stage`),
    CONSTRAINT `fk_cdec_case` FOREIGN KEY (`case_id`) REFERENCES `uni_cases` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_cdec_values` CHECK ((`issued_on` IS NULL OR `issued_on` >= `decided_on`) AND ((`issued_on` IS NULL) = (`letter_no` IS NULL)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Decision or recommendation per stage (M18-Q6).';

CREATE TABLE IF NOT EXISTS `uni_case_actions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `case_id` INT UNSIGNED NOT NULL,
    `decision_id` INT UNSIGNED NOT NULL,
    `action_kind` ENUM('warning','apology','withhold_increment','suspension','termination','debarment','counselling','compensation','none','other') NOT NULL,
    `details` VARCHAR(2000) NOT NULL,
    `order_no` VARCHAR(60) NULL DEFAULT NULL,
    `order_date` DATE NOT NULL,
    `taken_by` INT NOT NULL,
    `taken_by_type` ENUM('admin','staff') NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_cact_case` (`case_id`),
    KEY `idx_cact_decision` (`decision_id`),
    CONSTRAINT `fk_cact_case` FOREIGN KEY (`case_id`) REFERENCES `uni_cases` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_cact_decision` FOREIGN KEY (`decision_id`) REFERENCES `uni_case_decisions` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Action by the competent authority on a recommendation (M18-Q6). M18 changes no staff or student record.';

CREATE TABLE IF NOT EXISTS `uni_case_appeals` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `case_id` INT UNSIGNED NOT NULL,
    `party_id` INT UNSIGNED NOT NULL,
    `grounds` MEDIUMTEXT NOT NULL COMMENT 'Encrypted when is_encrypted = 1',
    `is_encrypted` TINYINT(1) NOT NULL DEFAULT 0,
    `filed_on` DATE NOT NULL,
    `appellate_body_id` INT UNSIGNED NOT NULL,
    `due_on` DATE NOT NULL,
    `status` ENUM('filed','decided') NOT NULL DEFAULT 'filed',
    `filed_by` INT NOT NULL,
    `filed_by_type` ENUM('admin','staff','student') NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_capp_case` (`case_id`),
    KEY `idx_capp_party` (`party_id`),
    KEY `idx_capp_body` (`appellate_body_id`),
    CONSTRAINT `fk_capp_case` FOREIGN KEY (`case_id`) REFERENCES `uni_cases` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_capp_party` FOREIGN KEY (`party_id`) REFERENCES `uni_case_parties` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_capp_body` FOREIGN KEY (`appellate_body_id`) REFERENCES `uni_gov_bodies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_capp_values` CHECK (`due_on` >= `filed_on`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='One appeal per case (M18-Q6).';

CREATE TABLE IF NOT EXISTS `uni_case_access_log` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `case_id` INT UNSIGNED NOT NULL,
    `what` ENUM('case','file','letter') NOT NULL,
    `ref_id` INT UNSIGNED NULL DEFAULT NULL,
    `access_as` VARCHAR(30) NOT NULL COMMENT 'office, panel, body, competent, appellate, complainant, respondent',
    `actor_id` INT NOT NULL,
    `actor_type` ENUM('admin','staff','student') NOT NULL,
    `ip` VARCHAR(45) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_cal_case` (`case_id`, `id`),
    KEY `idx_cal_actor` (`fk_branchID`, `actor_type`, `actor_id`),
    CONSTRAINT `fk_cal_case` FOREIGN KEY (`case_id`) REFERENCES `uni_cases` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Who opened which case, file or letter (M18-Q7; append-only: triggers block UPDATE and DELETE).';

CREATE TABLE IF NOT EXISTS `uni_case_awareness` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `body_id` INT UNSIGNED NOT NULL,
    `held_on` DATE NOT NULL,
    `title` VARCHAR(200) NOT NULL,
    `audience` VARCHAR(200) NULL DEFAULT NULL,
    `participants` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_caw_body` (`body_id`, `held_on`),
    CONSTRAINT `fk_caw_body` FOREIGN KEY (`body_id`) REFERENCES `uni_gov_bodies` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Awareness programmes per cell for the annual reports (M18-Q10).';

DROP TRIGGER IF EXISTS `trg_cev_no_update`;
CREATE TRIGGER `trg_cev_no_update` BEFORE UPDATE ON `uni_case_events` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_case_events is append-only: rows cannot be changed';
DROP TRIGGER IF EXISTS `trg_cev_no_delete`;
CREATE TRIGGER `trg_cev_no_delete` BEFORE DELETE ON `uni_case_events` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_case_events is append-only: rows cannot be deleted';
DROP TRIGGER IF EXISTS `trg_cal_no_update`;
CREATE TRIGGER `trg_cal_no_update` BEFORE UPDATE ON `uni_case_access_log` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_case_access_log is append-only: rows cannot be changed';
DROP TRIGGER IF EXISTS `trg_cal_no_delete`;
CREATE TRIGGER `trg_cal_no_delete` BEFORE DELETE ON `uni_case_access_log` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_case_access_log is append-only: rows cannot be deleted';
-- @down
DROP TRIGGER IF EXISTS `trg_cal_no_delete`;
DROP TRIGGER IF EXISTS `trg_cal_no_update`;
DROP TRIGGER IF EXISTS `trg_cev_no_delete`;
DROP TRIGGER IF EXISTS `trg_cev_no_update`;
DROP TABLE IF EXISTS `uni_case_awareness`;
DROP TABLE IF EXISTS `uni_case_access_log`;
DROP TABLE IF EXISTS `uni_case_appeals`;
DROP TABLE IF EXISTS `uni_case_actions`;
DROP TABLE IF EXISTS `uni_case_decisions`;
DROP TABLE IF EXISTS `uni_case_interim`;
DROP TABLE IF EXISTS `uni_case_files`;
DROP TABLE IF EXISTS `uni_case_statements`;
DROP TABLE IF EXISTS `uni_case_hearings`;
DROP TABLE IF EXISTS `uni_case_events`;
DROP TABLE IF EXISTS `uni_case_panel`;
DROP TABLE IF EXISTS `uni_case_parties`;
DROP TABLE IF EXISTS `uni_cases`;
DROP TABLE IF EXISTS `uni_case_categories`;
DROP TABLE IF EXISTS `uni_case_type_bodies`;
DROP TABLE IF EXISTS `uni_case_types`;
