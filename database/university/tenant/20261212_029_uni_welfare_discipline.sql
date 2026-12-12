-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Owner approved U12-Q1..Q12 as recommended on 2026-12-12 (docs/university/E7_U12_Student_Welfare_Discipline_Design.html).
-- On approval: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline), after 20261212_028.
-- =====================================================================================================
-- @name: University student discipline and anti-ragging (U12a): settings, ragging FIR details, squad visits, student penalties with effects, affidavits
-- @module: ERP
-- @type: schema
-- @risk: low
-- @release: university-1.24
-- @description: Module U12a (phase E7). Positions dean_students, proctor and counsellor (INSERT IGNORE). uni_wel_settings (per branch: penalty effects live, affidavit blocks registration, fine fee type; the row is also the lock of U12 writes), uni_wel_ragging_details (per M18 ragging case: cognizable, police intimation, FIR), uni_wel_squad_visits + uni_wel_squad_visit_members (Anti-Ragging Squad surprise visits, M15 seats present), uni_wel_penalties (penalties imposed by the competent authority on a decided M18 case per respondent student: kind, period, exam session, amount, order, status, U3 status event and U7 fee demand made by the effect), uni_wel_penalty_events (append-only by triggers), uni_wel_affidavits (anti-ragging affidavits per student and academic year with the antiragging.in reference numbers and a copy). No existing table is altered; M18, M15, U3, U5a and U7 tables are only referenced.
-- @prerequisites: [{"type":"table_exists","table":"students"},{"type":"table_exists","table":"academy_years"},{"type":"table_exists","table":"feetype"},{"type":"table_exists","table":"uni_positions"},{"type":"table_exists","table":"uni_student_academic"},{"type":"table_exists","table":"uni_student_status_history"},{"type":"table_exists","table":"univexam_sessions"},{"type":"table_exists","table":"uni_fee_demands"},{"type":"table_exists","table":"uni_gov_bodies"},{"type":"table_exists","table":"uni_gov_members"},{"type":"table_exists","table":"uni_cases"},{"type":"table_exists","table":"uni_case_actions"}]
-- @verify: [{"type":"table_exists","table":"uni_wel_settings"},{"type":"table_exists","table":"uni_wel_ragging_details"},{"type":"table_exists","table":"uni_wel_squad_visits"},{"type":"table_exists","table":"uni_wel_squad_visit_members"},{"type":"table_exists","table":"uni_wel_penalties"},{"type":"table_exists","table":"uni_wel_penalty_events"},{"type":"table_exists","table":"uni_wel_affidavits"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"uni_wel_settings"},{"type":"table_not_exists","table":"uni_wel_ragging_details"},{"type":"table_not_exists","table":"uni_wel_squad_visits"},{"type":"table_not_exists","table":"uni_wel_squad_visit_members"},{"type":"table_not_exists","table":"uni_wel_penalties"},{"type":"table_not_exists","table":"uni_wel_penalty_events"},{"type":"table_not_exists","table":"uni_wel_affidavits"}]
-- @recovery: Safe to retry in full: only CREATE TABLE IF NOT EXISTS, INSERT IGNORE, and each trigger is dropped (IF EXISTS) before it is created; no existing table is altered. errno 150 means students / academy_years / feetype are not INT InnoDB (checked on 2026-12-12 in the university tenant), or 007 / 009 / 021 / 027 / 028 has not run. Rollback drops the seven U12a tables and their triggers and keeps the three positions (M3 scopes may name them); U3 status events and U7 fee demands made by penalties stay (they are ordinary records there). Roll back 029 before 028.
-- @up
INSERT IGNORE INTO `uni_positions` (`code`, `name`, `name_hi`, `level`, `is_system`, `sort_order`) VALUES
    ('dean_students', 'Dean of Students'' Welfare', 'छात्र कल्याण अधिष्ठाता', 'university', 1, 72),
    ('proctor', 'Proctor', 'प्रॉक्टर', 'university', 1, 73),
    ('counsellor', 'Student Counsellor', 'छात्र परामर्शदाता', 'university', 1, 74);

CREATE TABLE IF NOT EXISTS `uni_wel_settings` (
    `fk_branchID` INT NOT NULL,
    `penalty_effects_live` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'U12-Q1: penalties act on U3 / U5a / U7 only when on',
    `affidavit_blocks_registration` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'U12-Q5: AFFIDAVIT_MISSING at U3 semester registration (overridable)',
    `fine_feetype_id` INT NULL DEFAULT NULL COMMENT 'Fee type of the U7 demand made for a fine',
    `updated_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`fk_branchID`),
    KEY `idx_wset_feetype` (`fine_feetype_id`),
    CONSTRAINT `fk_wset_feetype` FOREIGN KEY (`fine_feetype_id`) REFERENCES `feetype` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='U12 settings per branch; the row is the lock of every U12 write.';

CREATE TABLE IF NOT EXISTS `uni_wel_ragging_details` (
    `case_id` INT UNSIGNED NOT NULL,
    `is_cognizable` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Act is a cognizable offence: police to be told within 24 hours of receipt',
    `police_informed_at` DATETIME NULL DEFAULT NULL,
    `police_station` VARCHAR(150) NULL DEFAULT NULL,
    `fir_no` VARCHAR(60) NULL DEFAULT NULL,
    `fir_date` DATE NULL DEFAULT NULL,
    `collective` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Offenders not identified: collective punishment considered',
    `updated_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`case_id`),
    CONSTRAINT `fk_wrag_case` FOREIGN KEY (`case_id`) REFERENCES `uni_cases` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_wrag_values` CHECK ((`fir_no` IS NULL OR `police_informed_at` IS NOT NULL) AND ((`fir_no` IS NULL) = (`fir_date` IS NULL)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Ragging case extras (U12-Q3): police intimation and FIR.';

CREATE TABLE IF NOT EXISTS `uni_wel_squad_visits` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `body_id` INT UNSIGNED NOT NULL COMMENT 'The Anti-Ragging Squad (M15)',
    `visit_date` DATE NOT NULL,
    `visit_time` TIME NULL DEFAULT NULL,
    `places` VARCHAR(500) NOT NULL,
    `findings` TEXT NOT NULL,
    `case_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Ragging case raised from this visit',
    `recorded_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_wsqv_body` (`body_id`, `visit_date`),
    KEY `idx_wsqv_case` (`case_id`),
    CONSTRAINT `fk_wsqv_body` FOREIGN KEY (`body_id`) REFERENCES `uni_gov_bodies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_wsqv_case` FOREIGN KEY (`case_id`) REFERENCES `uni_cases` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Anti-Ragging Squad surprise visits (U12-Q3).';

CREATE TABLE IF NOT EXISTS `uni_wel_squad_visit_members` (
    `visit_id` INT UNSIGNED NOT NULL,
    `seat_id` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`visit_id`, `seat_id`),
    KEY `idx_wsqm_seat` (`seat_id`),
    CONSTRAINT `fk_wsqm_visit` FOREIGN KEY (`visit_id`) REFERENCES `uni_wel_squad_visits` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_wsqm_seat` FOREIGN KEY (`seat_id`) REFERENCES `uni_gov_members` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Squad members present on a visit.';

CREATE TABLE IF NOT EXISTS `uni_wel_penalties` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `case_id` INT UNSIGNED NOT NULL,
    `case_action_id` INT UNSIGNED NOT NULL COMMENT 'The M18 action row written with the penalty',
    `party_id` INT UNSIGNED NOT NULL COMMENT 'The respondent party (a student)',
    `student_id` INT NOT NULL,
    `student_academic_id` INT UNSIGNED NULL DEFAULT NULL,
    `kind` ENUM('warning','apology','community_service','counselling','fine','suspension','debar_exam','withhold_result','withhold_scholarship','hostel_suspension',
        'hostel_expulsion','debar_representation','rustication','expulsion') NOT NULL,
    `details` VARCHAR(2000) NOT NULL,
    `amount` DECIMAL(12,2) NULL DEFAULT NULL COMMENT 'Fine',
    `from_date` DATE NOT NULL,
    `to_date` DATE NULL DEFAULT NULL COMMENT 'End of a suspension / rustication / hostel suspension',
    `semesters` TINYINT UNSIGNED NULL DEFAULT NULL COMMENT 'Rustication: 1-4 semesters (to_date gives the end)',
    `exam_session_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Debarment from this U5 exam session',
    `order_no` VARCHAR(60) NULL DEFAULT NULL,
    `order_date` DATE NOT NULL,
    `status` ENUM('in_force','served','lifted','revoked') NOT NULL DEFAULT 'in_force',
    `effect_status` ENUM('none','applied','pending','listed') NOT NULL DEFAULT 'none' COMMENT 'applied = done in U3/U5a/U7; pending = effects off at imposition; listed = for an office to act on',
    `status_event_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'U3 status event made (rustication, expulsion)',
    `fee_demand_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'U7 demand made for a fine',
    `imposed_by` INT NOT NULL,
    `imposed_by_type` ENUM('admin','staff') NOT NULL,
    `ended_on` DATE NULL DEFAULT NULL,
    `end_reason` VARCHAR(500) NULL DEFAULT NULL,
    `ended_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_wpen_case` (`case_id`),
    KEY `idx_wpen_action` (`case_action_id`),
    KEY `idx_wpen_party` (`party_id`),
    KEY `idx_wpen_student` (`student_id`, `status`),
    KEY `idx_wpen_academic` (`student_academic_id`, `status`),
    KEY `idx_wpen_session` (`exam_session_id`),
    KEY `idx_wpen_event` (`status_event_id`),
    KEY `idx_wpen_demand` (`fee_demand_id`),
    KEY `idx_wpen_branch` (`fk_branchID`, `status`, `kind`),
    CONSTRAINT `fk_wpen_case` FOREIGN KEY (`case_id`) REFERENCES `uni_cases` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_wpen_action` FOREIGN KEY (`case_action_id`) REFERENCES `uni_case_actions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_wpen_party` FOREIGN KEY (`party_id`) REFERENCES `uni_case_parties` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_wpen_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_wpen_academic` FOREIGN KEY (`student_academic_id`) REFERENCES `uni_student_academic` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_wpen_session` FOREIGN KEY (`exam_session_id`) REFERENCES `univexam_sessions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_wpen_event` FOREIGN KEY (`status_event_id`) REFERENCES `uni_student_status_history` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_wpen_demand` FOREIGN KEY (`fee_demand_id`) REFERENCES `uni_fee_demands` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_wpen_values` CHECK ((`to_date` IS NULL OR `to_date` >= `from_date`)
        AND (`kind` <> 'fine' OR (`amount` IS NOT NULL AND `amount` > 0)) AND (`kind` = 'fine' OR `amount` IS NULL)
        AND (`kind` NOT IN ('suspension','hostel_suspension','rustication') OR `to_date` IS NOT NULL)
        AND (`kind` <> 'rustication' OR (`semesters` IS NOT NULL AND `semesters` BETWEEN 1 AND 4)) AND (`kind` = 'rustication' OR `semesters` IS NULL)
        AND (`kind` <> 'debar_exam' OR `exam_session_id` IS NOT NULL) AND (`kind` = 'debar_exam' OR `exam_session_id` IS NULL)
        AND ((`status` IN ('lifted','revoked')) = (`ended_on` IS NOT NULL)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Student penalties on decided M18 cases (U12-Q4).';

CREATE TABLE IF NOT EXISTS `uni_wel_penalty_events` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `penalty_id` INT UNSIGNED NOT NULL,
    `event` VARCHAR(40) NOT NULL,
    `note` VARCHAR(1000) NULL DEFAULT NULL,
    `actor_id` INT NULL DEFAULT NULL,
    `actor_type` ENUM('admin','staff','system') NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_wpev_penalty` (`penalty_id`, `id`),
    CONSTRAINT `fk_wpev_penalty` FOREIGN KEY (`penalty_id`) REFERENCES `uni_wel_penalties` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Penalty history (append-only: triggers block UPDATE and DELETE).';

CREATE TABLE IF NOT EXISTS `uni_wel_affidavits` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `student_id` INT NOT NULL,
    `academy_year_id` INT NOT NULL,
    `student_ref_no` VARCHAR(60) NULL DEFAULT NULL COMMENT 'antiragging.in reference of the student affidavit',
    `parent_ref_no` VARCHAR(60) NULL DEFAULT NULL COMMENT 'antiragging.in reference of the parent affidavit',
    `submitted_on` DATE NULL DEFAULT NULL,
    `file_path` VARCHAR(255) NULL DEFAULT NULL,
    `file_name` VARCHAR(150) NULL DEFAULT NULL,
    `mime_type` VARCHAR(100) NULL DEFAULT NULL,
    `size_bytes` INT UNSIGNED NULL DEFAULT NULL,
    `sha256` CHAR(64) NULL DEFAULT NULL,
    `status` ENUM('pending','submitted','verified','rejected') NOT NULL DEFAULT 'pending',
    `verified_by` INT NULL DEFAULT NULL,
    `verified_at` DATETIME NULL DEFAULT NULL,
    `reject_reason` VARCHAR(500) NULL DEFAULT NULL,
    `entered_by` INT NOT NULL,
    `entered_by_type` ENUM('admin','staff','student') NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_waff_student_year` (`student_id`, `academy_year_id`),
    KEY `idx_waff_year` (`fk_branchID`, `academy_year_id`, `status`),
    CONSTRAINT `fk_waff_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_waff_year` FOREIGN KEY (`academy_year_id`) REFERENCES `academy_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_waff_values` CHECK ((`status` = 'pending' OR (`student_ref_no` IS NOT NULL AND `parent_ref_no` IS NOT NULL AND `submitted_on` IS NOT NULL))
        AND ((`status` = 'verified') = (`verified_at` IS NOT NULL)) AND ((`status` = 'rejected') = (`reject_reason` IS NOT NULL))
        AND ((`file_path` IS NULL) = (`sha256` IS NULL)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Anti-ragging affidavits per student and academic year (U12-Q5).';

DROP TRIGGER IF EXISTS `trg_wpev_no_update`;
CREATE TRIGGER `trg_wpev_no_update` BEFORE UPDATE ON `uni_wel_penalty_events` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_wel_penalty_events is append-only: rows cannot be changed';
DROP TRIGGER IF EXISTS `trg_wpev_no_delete`;
CREATE TRIGGER `trg_wpev_no_delete` BEFORE DELETE ON `uni_wel_penalty_events` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_wel_penalty_events is append-only: rows cannot be deleted';
-- @down
DROP TRIGGER IF EXISTS `trg_wpev_no_delete`;
DROP TRIGGER IF EXISTS `trg_wpev_no_update`;
DROP TABLE IF EXISTS `uni_wel_affidavits`;
DROP TABLE IF EXISTS `uni_wel_penalty_events`;
DROP TABLE IF EXISTS `uni_wel_penalties`;
DROP TABLE IF EXISTS `uni_wel_squad_visit_members`;
DROP TABLE IF EXISTS `uni_wel_squad_visits`;
DROP TABLE IF EXISTS `uni_wel_ragging_details`;
DROP TABLE IF EXISTS `uni_wel_settings`;
