-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Owner approved U11b-Q1..Q10 as recommended on 2026-12-10 (docs/university/E6_U11b_Recruitment_Design.html).
-- On approval: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline), after 20261210_022.
-- =====================================================================================================
-- @name: University recruitment (U11b): sanctioned posts, reservation roster, requisitions, advertisements, public applications, scrutiny, screening, selection committee, merit list, offer and joining
-- @module: ERP
-- @type: schema
-- @risk: low
-- @release: university-1.18
-- @description: Module U11b (phase E6). uni_rec_settings (per branch; the row is also the lock of every U11b write and holds the application number sequence), uni_rec_categories (reservation categories, vertical and horizontal), uni_rec_sanctioned_posts + uni_rec_post_changes (sanction register by unit, designation and pay level), uni_rec_rosters + uni_rec_roster_points (post-based roster register per cadre; vertical and PwD), uni_rec_requisitions (M4 uni_rec_requisition), uni_rec_criteria_sets + uni_rec_criteria (eligibility templates), uni_rec_screening_schemes + uni_rec_screening_items (screening score templates), uni_rec_adverts + uni_rec_advert_lines + uni_rec_line_seats + uni_rec_advert_fees + uni_rec_corrigenda (M4 uni_rec_advertisement; corrigenda append-only), uni_rec_candidates + uni_rec_otps + uni_rec_tokens + uni_rec_cand_qualifications + uni_rec_cand_experience + uni_rec_cand_outputs + uni_rec_cand_documents (public candidate account, own OTP and tokens), uni_rec_applications + uni_rec_app_checks + uni_rec_objections + uni_rec_payments (fee orders "URC" through PaymentService, posted through the M5 adapter) + uni_rec_screening_scores, uni_rec_committee_members + uni_rec_interview_scores, uni_rec_selections + uni_rec_merit_entries (M4 uni_rec_selection), uni_rec_offers (joining creates the staff row, payroll row and the U11a profile). No existing table is altered. Real foreign keys everywhere; actors have no FK, as in M4.
-- @prerequisites: [{"type":"table_exists","table":"staff"},{"type":"table_exists","table":"staff_designation"},{"type":"table_exists","table":"uni_org_units"},{"type":"table_exists","table":"uni_workflow_instances"},{"type":"table_exists","table":"uni_fin_postings"},{"type":"table_exists","table":"uni_fac_pay_levels"},{"type":"table_exists","table":"uni_fac_pay_cells"},{"type":"table_exists","table":"uni_fac_profiles"}]
-- @verify: [{"type":"table_exists","table":"uni_rec_settings"},{"type":"table_exists","table":"uni_rec_categories"},{"type":"table_exists","table":"uni_rec_sanctioned_posts"},{"type":"table_exists","table":"uni_rec_post_changes"},{"type":"table_exists","table":"uni_rec_rosters"},{"type":"table_exists","table":"uni_rec_roster_points"},{"type":"table_exists","table":"uni_rec_requisitions"},{"type":"table_exists","table":"uni_rec_criteria_sets"},{"type":"table_exists","table":"uni_rec_criteria"},{"type":"table_exists","table":"uni_rec_screening_schemes"},{"type":"table_exists","table":"uni_rec_screening_items"},{"type":"table_exists","table":"uni_rec_adverts"},{"type":"table_exists","table":"uni_rec_advert_lines"},{"type":"table_exists","table":"uni_rec_line_seats"},{"type":"table_exists","table":"uni_rec_advert_fees"},{"type":"table_exists","table":"uni_rec_corrigenda"},{"type":"table_exists","table":"uni_rec_candidates"},{"type":"table_exists","table":"uni_rec_otps"},{"type":"table_exists","table":"uni_rec_tokens"},{"type":"table_exists","table":"uni_rec_cand_qualifications"},{"type":"table_exists","table":"uni_rec_cand_experience"},{"type":"table_exists","table":"uni_rec_cand_outputs"},{"type":"table_exists","table":"uni_rec_cand_documents"},{"type":"table_exists","table":"uni_rec_applications"},{"type":"table_exists","table":"uni_rec_app_checks"},{"type":"table_exists","table":"uni_rec_objections"},{"type":"table_exists","table":"uni_rec_payments"},{"type":"table_exists","table":"uni_rec_screening_scores"},{"type":"table_exists","table":"uni_rec_committee_members"},{"type":"table_exists","table":"uni_rec_interview_scores"},{"type":"table_exists","table":"uni_rec_selections"},{"type":"table_exists","table":"uni_rec_merit_entries"},{"type":"table_exists","table":"uni_rec_offers"},{"type":"trigger_exists","name":"trg_urcg_no_update"},{"type":"trigger_exists","name":"trg_urcg_no_delete"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"uni_rec_settings"},{"type":"table_not_exists","table":"uni_rec_categories"},{"type":"table_not_exists","table":"uni_rec_sanctioned_posts"},{"type":"table_not_exists","table":"uni_rec_post_changes"},{"type":"table_not_exists","table":"uni_rec_rosters"},{"type":"table_not_exists","table":"uni_rec_roster_points"},{"type":"table_not_exists","table":"uni_rec_requisitions"},{"type":"table_not_exists","table":"uni_rec_criteria_sets"},{"type":"table_not_exists","table":"uni_rec_criteria"},{"type":"table_not_exists","table":"uni_rec_screening_schemes"},{"type":"table_not_exists","table":"uni_rec_screening_items"},{"type":"table_not_exists","table":"uni_rec_adverts"},{"type":"table_not_exists","table":"uni_rec_advert_lines"},{"type":"table_not_exists","table":"uni_rec_line_seats"},{"type":"table_not_exists","table":"uni_rec_advert_fees"},{"type":"table_not_exists","table":"uni_rec_corrigenda"},{"type":"table_not_exists","table":"uni_rec_candidates"},{"type":"table_not_exists","table":"uni_rec_otps"},{"type":"table_not_exists","table":"uni_rec_tokens"},{"type":"table_not_exists","table":"uni_rec_cand_qualifications"},{"type":"table_not_exists","table":"uni_rec_cand_experience"},{"type":"table_not_exists","table":"uni_rec_cand_outputs"},{"type":"table_not_exists","table":"uni_rec_cand_documents"},{"type":"table_not_exists","table":"uni_rec_applications"},{"type":"table_not_exists","table":"uni_rec_app_checks"},{"type":"table_not_exists","table":"uni_rec_objections"},{"type":"table_not_exists","table":"uni_rec_payments"},{"type":"table_not_exists","table":"uni_rec_screening_scores"},{"type":"table_not_exists","table":"uni_rec_committee_members"},{"type":"table_not_exists","table":"uni_rec_interview_scores"},{"type":"table_not_exists","table":"uni_rec_selections"},{"type":"table_not_exists","table":"uni_rec_merit_entries"},{"type":"table_not_exists","table":"uni_rec_offers"}]
-- @recovery: Safe to retry in full: only CREATE TABLE IF NOT EXISTS, and each trigger is dropped (IF EXISTS) before it is created; no existing table is altered. errno 150 means staff or staff_designation has another id type or engine than INT / InnoDB (checked on 2026-12-10: INT InnoDB in the university tenant), or 002 / 004 / 013 / 022 has not run. Rollback drops the thirty-three U11b tables; staff rows, payroll rows and U11a profiles made by joining stay (they are real staff now). Roll back 023 before 022.
-- @up
CREATE TABLE IF NOT EXISTS `uni_rec_settings` (
    `fk_branchID` INT NOT NULL,
    `roster_unit` ENUM('university','department') NOT NULL DEFAULT 'university' COMMENT 'U11b-Q3: cadre across the university (2019 Act) or department-wise rosters',
    `objection_days` TINYINT UNSIGNED NOT NULL DEFAULT 7 COMMENT 'U11b-Q7: days after the provisional list for an objection',
    `waitlist_months` TINYINT UNSIGNED NOT NULL DEFAULT 12 COMMENT 'U11b-Q9: wait list validity after the merit list is approved',
    `retention_years` TINYINT UNSIGNED NOT NULL DEFAULT 3 COMMENT 'U11b-Q5: documents of candidates not selected may be removed after this (no automatic deletion)',
    `quorum` TINYINT UNSIGNED NOT NULL DEFAULT 4 COMMENT 'U11b-Q9: committee members present for the marks to count',
    `min_external_experts` TINYINT UNSIGNED NOT NULL DEFAULT 2,
    `online_account_role` VARCHAR(40) NOT NULL DEFAULT 'bank_online' COMMENT 'M5 posting role receiving online fees',
    `application_prefix` VARCHAR(10) NOT NULL DEFAULT 'REC',
    `next_application_no` INT UNSIGNED NOT NULL DEFAULT 1,
    `updated_by` INT NULL DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`fk_branchID`),
    CONSTRAINT `chk_urset_days` CHECK (`objection_days` BETWEEN 1 AND 60 AND `waitlist_months` BETWEEN 1 AND 36 AND `quorum` BETWEEN 1 AND 20)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='U11b settings per branch. Every U11b write locks this row first.';

CREATE TABLE IF NOT EXISTS `uni_rec_categories` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `code` VARCHAR(20) NOT NULL COMMENT 'UR, SC, ST, OBC, EWS, PWD ...',
    `name` VARCHAR(100) NOT NULL,
    `kind` ENUM('vertical','horizontal') NOT NULL DEFAULT 'vertical',
    `is_unreserved` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'The open category (UR) takes the points no reserved category takes',
    `percent` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `age_relaxation_years` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `marks_relaxation` DECIMAL(5,2) NOT NULL DEFAULT 0.00 COMMENT 'Percentage points below the general minimum (e.g. 5.00: 55% -> 50%)',
    `fee_exempt` TINYINT(1) NOT NULL DEFAULT 0,
    `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 100,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_urcat_code` (`fk_branchID`, `code`),
    CONSTRAINT `chk_urcat_percent` CHECK (`percent` >= 0 AND `percent` <= 100 AND `marks_relaxation` >= 0 AND `marks_relaxation` <= 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Reservation categories (U11b-Q3), seeded by the service with the central sample.';

CREATE TABLE IF NOT EXISTS `uni_rec_sanctioned_posts` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `org_unit_id` INT UNSIGNED NOT NULL,
    `designation_id` INT NOT NULL,
    `level_id` INT UNSIGNED NULL DEFAULT NULL,
    `cadre` ENUM('teaching','non_teaching','other') NOT NULL,
    `sanctioned` SMALLINT UNSIGNED NOT NULL,
    `order_no` VARCHAR(100) NOT NULL,
    `order_date` DATE NOT NULL,
    `pwd_identified` TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Post identified as suitable for persons with disabilities',
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_urpost_unit_designation` (`fk_branchID`, `org_unit_id`, `designation_id`),
    KEY `idx_urpost_unit` (`org_unit_id`),
    KEY `idx_urpost_designation` (`designation_id`),
    KEY `idx_urpost_level` (`level_id`),
    CONSTRAINT `fk_urpost_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_urpost_designation` FOREIGN KEY (`designation_id`) REFERENCES `staff_designation` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_urpost_level` FOREIGN KEY (`level_id`) REFERENCES `uni_fac_pay_levels` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Sanctioned posts per unit and designation (U11b-Q2); filled = active regular U11a profiles of that unit and designation.';

CREATE TABLE IF NOT EXISTS `uni_rec_post_changes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `post_id` INT UNSIGNED NOT NULL,
    `old_count` SMALLINT UNSIGNED NOT NULL,
    `new_count` SMALLINT UNSIGNED NOT NULL,
    `order_no` VARCHAR(100) NOT NULL,
    `order_date` DATE NOT NULL,
    `reason` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_urpch_post` (`post_id`, `id`),
    CONSTRAINT `fk_urpch_post` FOREIGN KEY (`post_id`) REFERENCES `uni_rec_sanctioned_posts` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Every change of a sanction (order, date, old and new count).';

CREATE TABLE IF NOT EXISTS `uni_rec_rosters` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `designation_id` INT NOT NULL COMMENT 'The cadre',
    `org_unit_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Department-wise rosters only (settings.roster_unit = department)',
    `roster_kind` ENUM('vertical','pwd') NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `point_count` SMALLINT UNSIGNED NOT NULL,
    `status` ENUM('draft','opening','locked') NOT NULL DEFAULT 'draft' COMMENT 'draft: points editable; opening: HR enters points used by present staff; locked: in use',
    `opening_done_by` INT NULL DEFAULT NULL,
    `opening_done_at` DATETIME NULL DEFAULT NULL,
    `scope_key` VARCHAR(60) GENERATED ALWAYS AS (CONCAT(`fk_branchID`, ':', `designation_id`, ':', IFNULL(`org_unit_id`, 0), ':', `roster_kind`)) STORED,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_urros_scope` (`scope_key`),
    KEY `idx_urros_designation` (`designation_id`),
    KEY `idx_urros_unit` (`org_unit_id`),
    CONSTRAINT `fk_urros_designation` FOREIGN KEY (`designation_id`) REFERENCES `staff_designation` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_urros_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_urros_points` CHECK (`point_count` BETWEEN 1 AND 1000)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Post-based roster register per cadre (U11b-Q3); one vertical and one PwD roster per scope.';

CREATE TABLE IF NOT EXISTS `uni_rec_requisitions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `org_unit_id` INT UNSIGNED NOT NULL,
    `designation_id` INT NOT NULL,
    `post_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Regular engagement: the sanctioned post',
    `engagement` ENUM('regular','contract','guest') NOT NULL DEFAULT 'regular',
    `posts_count` SMALLINT UNSIGNED NOT NULL,
    `specialisation` VARCHAR(200) NULL DEFAULT NULL,
    `justification` VARCHAR(2000) NOT NULL,
    `status` ENUM('draft','in_approval','approved','rejected','cancelled','advertised') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `decided_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_urreq_branch` (`fk_branchID`, `status`),
    KEY `idx_urreq_unit` (`org_unit_id`),
    KEY `idx_urreq_designation` (`designation_id`),
    KEY `idx_urreq_post` (`post_id`),
    KEY `idx_urreq_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_urreq_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_urreq_designation` FOREIGN KEY (`designation_id`) REFERENCES `staff_designation` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_urreq_post` FOREIGN KEY (`post_id`) REFERENCES `uni_rec_sanctioned_posts` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_urreq_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_urreq_count` CHECK (`posts_count` BETWEEN 1 AND 500)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Recruitment requisitions (U11b-Q4), approved through M4 uni_rec_requisition.';

CREATE TABLE IF NOT EXISTS `uni_rec_criteria_sets` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `code` VARCHAR(30) NOT NULL,
    `name` VARCHAR(200) NOT NULL,
    `cadre` ENUM('teaching','non_teaching','other') NOT NULL DEFAULT 'teaching',
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_urcs_code` (`fk_branchID`, `code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Eligibility templates (U11b-Q7); copied into an advertisement line when it is published.';

CREATE TABLE IF NOT EXISTS `uni_rec_criteria` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `set_id` INT UNSIGNED NOT NULL,
    `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 100,
    `kind` ENUM('degree_percent','one_of','phd','experience_years','publications','research_score','max_age','manual') NOT NULL,
    `label` VARCHAR(255) NOT NULL,
    `params` JSON NOT NULL COMMENT 'degree_percent {degree_level, min, relaxed?}; one_of {any:[net,set,phd,jrf,slet]}; experience_years {years}; publications {count}; research_score {min}; max_age {age}',
    PRIMARY KEY (`id`),
    KEY `idx_urcr_set` (`set_id`, `sort_order`),
    CONSTRAINT `fk_urcr_set` FOREIGN KEY (`set_id`) REFERENCES `uni_rec_criteria_sets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Conditions of an eligibility template.';

CREATE TABLE IF NOT EXISTS `uni_rec_screening_schemes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `code` VARCHAR(30) NOT NULL,
    `name` VARCHAR(200) NOT NULL,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_urss_code` (`fk_branchID`, `code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Screening score templates (U11b-Q8); copied into an advertisement line when it is published.';

CREATE TABLE IF NOT EXISTS `uni_rec_screening_items` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `scheme_id` INT UNSIGNED NOT NULL,
    `code` VARCHAR(30) NOT NULL,
    `label` VARCHAR(255) NOT NULL,
    `max_points` DECIMAL(6,2) NOT NULL,
    `source` ENUM('manual','degree_percent','phd','tests','publications','experience_years','awards') NOT NULL DEFAULT 'manual',
    `params` JSON NULL COMMENT 'degree_percent {degree_level, bands:[{min, points}]}; phd {points}; tests {jrf, net, set}; publications/awards/experience_years {per_unit}',
    `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 100,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ursi_code` (`scheme_id`, `code`),
    CONSTRAINT `fk_ursi_scheme` FOREIGN KEY (`scheme_id`) REFERENCES `uni_rec_screening_schemes` (`id`) ON DELETE CASCADE,
    CONSTRAINT `chk_ursi_max` CHECK (`max_points` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Items of a screening scheme: computed from the application or entered by the screening committee.';

CREATE TABLE IF NOT EXISTS `uni_rec_adverts` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `advert_no` VARCHAR(40) NOT NULL,
    `title` VARCHAR(255) NOT NULL,
    `description` TEXT NULL,
    `opens_on` DATE NOT NULL,
    `closes_at` DATETIME NOT NULL,
    `hardcopy_by` DATE NULL DEFAULT NULL,
    `status` ENUM('draft','in_approval','approved','rejected','published','closed','cancelled') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `org_unit_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Unit used to route the approval (default: university root)',
    `published_by` INT NULL DEFAULT NULL,
    `published_at` DATETIME NULL DEFAULT NULL,
    `closed_at` DATETIME NULL DEFAULT NULL,
    `cancel_reason` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uradv_no` (`fk_branchID`, `advert_no`),
    KEY `idx_uradv_status` (`fk_branchID`, `status`, `closes_at`),
    KEY `idx_uradv_workflow` (`workflow_instance_id`),
    KEY `idx_uradv_unit` (`org_unit_id`),
    CONSTRAINT `fk_uradv_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uradv_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Advertisements (U11b-Q4), approved through M4 uni_rec_advertisement, then published by HR.';

CREATE TABLE IF NOT EXISTS `uni_rec_advert_lines` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `advert_id` INT UNSIGNED NOT NULL,
    `line_no` SMALLINT UNSIGNED NOT NULL,
    `requisition_id` INT UNSIGNED NULL DEFAULT NULL,
    `org_unit_id` INT UNSIGNED NOT NULL,
    `designation_id` INT NOT NULL,
    `post_id` INT UNSIGNED NULL DEFAULT NULL,
    `level_id` INT UNSIGNED NULL DEFAULT NULL,
    `engagement` ENUM('regular','contract','guest') NOT NULL DEFAULT 'regular',
    `specialisation` VARCHAR(200) NULL DEFAULT NULL,
    `posts_count` SMALLINT UNSIGNED NOT NULL,
    `pwd_identified` TINYINT(1) NOT NULL DEFAULT 1,
    `criteria_set_id` INT UNSIGNED NULL DEFAULT NULL,
    `criteria_snapshot` JSON NULL COMMENT 'Copied from the criteria set when published',
    `scheme_id` INT UNSIGNED NULL DEFAULT NULL,
    `scheme_snapshot` JSON NULL COMMENT 'Copied from the screening scheme when published',
    `screening_weight` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `interview_weight` DECIMAL(5,2) NOT NULL DEFAULT 100.00,
    `shortlist_rule` ENUM('all','cutoff','ratio') NOT NULL DEFAULT 'all',
    `shortlist_value` DECIMAL(7,2) NULL DEFAULT NULL COMMENT 'cutoff: minimum screening score; ratio: candidates per seat',
    `stage` ENUM('open','provisional','final','shortlisted','selection','closed','cancelled') NOT NULL DEFAULT 'open',
    `objections_until` DATE NULL DEFAULT NULL,
    `provisional_at` DATETIME NULL DEFAULT NULL,
    `final_at` DATETIME NULL DEFAULT NULL,
    `shortlisted_at` DATETIME NULL DEFAULT NULL,
    `shortlisted_by` INT NULL DEFAULT NULL,
    `cancel_reason` VARCHAR(500) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_urlin_no` (`advert_id`, `line_no`),
    KEY `idx_urlin_requisition` (`requisition_id`),
    KEY `idx_urlin_unit` (`org_unit_id`),
    KEY `idx_urlin_designation` (`designation_id`),
    KEY `idx_urlin_post` (`post_id`),
    KEY `idx_urlin_level` (`level_id`),
    KEY `idx_urlin_criteria` (`criteria_set_id`),
    KEY `idx_urlin_scheme` (`scheme_id`),
    CONSTRAINT `fk_urlin_advert` FOREIGN KEY (`advert_id`) REFERENCES `uni_rec_adverts` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_urlin_requisition` FOREIGN KEY (`requisition_id`) REFERENCES `uni_rec_requisitions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_urlin_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_urlin_designation` FOREIGN KEY (`designation_id`) REFERENCES `staff_designation` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_urlin_post` FOREIGN KEY (`post_id`) REFERENCES `uni_rec_sanctioned_posts` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_urlin_level` FOREIGN KEY (`level_id`) REFERENCES `uni_fac_pay_levels` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_urlin_criteria` FOREIGN KEY (`criteria_set_id`) REFERENCES `uni_rec_criteria_sets` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_urlin_scheme` FOREIGN KEY (`scheme_id`) REFERENCES `uni_rec_screening_schemes` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_urlin_count` CHECK (`posts_count` BETWEEN 1 AND 500),
    CONSTRAINT `chk_urlin_weights` CHECK (`screening_weight` + `interview_weight` = 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Posts advertised (one line per unit, designation and specialisation) with the copied criteria, scheme and weights.';

CREATE TABLE IF NOT EXISTS `uni_rec_line_seats` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `line_id` INT UNSIGNED NOT NULL,
    `category_id` INT UNSIGNED NOT NULL,
    `seats` SMALLINT UNSIGNED NOT NULL,
    `pwd_seats` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_urseat_line_category` (`line_id`, `category_id`),
    KEY `idx_urseat_category` (`category_id`),
    CONSTRAINT `fk_urseat_line` FOREIGN KEY (`line_id`) REFERENCES `uni_rec_advert_lines` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_urseat_category` FOREIGN KEY (`category_id`) REFERENCES `uni_rec_categories` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Seats of a line by category (from the roster points for regular posts).';

CREATE TABLE IF NOT EXISTS `uni_rec_roster_points` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `roster_id` INT UNSIGNED NOT NULL,
    `point_no` SMALLINT UNSIGNED NOT NULL,
    `category_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Vertical: the category; PwD roster: the PwD category on reserved points, NULL otherwise',
    `status` ENUM('open','earmarked','filled','backlog') NOT NULL DEFAULT 'open',
    `line_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Earmarked for this advertisement line',
    `prior_status` ENUM('open','backlog') NULL DEFAULT NULL COMMENT 'Status before the earmark (restored when an advertisement is returned or rejected)',
    `staff_id` INT NULL DEFAULT NULL,
    `filled_on` DATE NULL DEFAULT NULL,
    `is_opening` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Entered by HR for present staff',
    `remarks` VARCHAR(255) NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_urpt_point` (`roster_id`, `point_no`),
    KEY `idx_urpt_category` (`category_id`),
    KEY `idx_urpt_line` (`line_id`),
    KEY `idx_urpt_staff` (`staff_id`),
    CONSTRAINT `fk_urpt_roster` FOREIGN KEY (`roster_id`) REFERENCES `uni_rec_rosters` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_urpt_category` FOREIGN KEY (`category_id`) REFERENCES `uni_rec_categories` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_urpt_line` FOREIGN KEY (`line_id`) REFERENCES `uni_rec_advert_lines` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_urpt_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Roster points: open, earmarked for a line, filled by a staff member, or backlog (reserved, advertised, not filled).';

CREATE TABLE IF NOT EXISTS `uni_rec_advert_fees` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `advert_id` INT UNSIGNED NOT NULL,
    `category_id` INT UNSIGNED NOT NULL,
    `amount` DECIMAL(12,2) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_urfee_advert_category` (`advert_id`, `category_id`),
    KEY `idx_urfee_category` (`category_id`),
    CONSTRAINT `fk_urfee_advert` FOREIGN KEY (`advert_id`) REFERENCES `uni_rec_adverts` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_urfee_category` FOREIGN KEY (`category_id`) REFERENCES `uni_rec_categories` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_urfee_amount` CHECK (`amount` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Application fee per category (U11b-Q6); a PwD candidate pays the lower of the category and PwD fee.';

CREATE TABLE IF NOT EXISTS `uni_rec_corrigenda` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `advert_id` INT UNSIGNED NOT NULL,
    `corrigendum_no` SMALLINT UNSIGNED NOT NULL,
    `issued_on` DATE NOT NULL,
    `text` VARCHAR(4000) NOT NULL,
    `changes` JSON NULL COMMENT 'What changed: closes_at, added line, cancelled line',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_urcg_no` (`advert_id`, `corrigendum_no`),
    CONSTRAINT `fk_urcg_advert` FOREIGN KEY (`advert_id`) REFERENCES `uni_rec_adverts` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Corrigenda of a published advertisement (U11b-Q4): append-only (triggers).';

CREATE TABLE IF NOT EXISTS `uni_rec_candidates` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `mobile` VARCHAR(15) NOT NULL,
    `name` VARCHAR(150) NULL DEFAULT NULL,
    `father_name` VARCHAR(150) NULL DEFAULT NULL,
    `dob` DATE NULL DEFAULT NULL,
    `gender` ENUM('male','female','other') NULL DEFAULT NULL,
    `email` VARCHAR(150) NULL DEFAULT NULL,
    `address` VARCHAR(500) NULL DEFAULT NULL,
    `nationality` VARCHAR(50) NULL DEFAULT NULL,
    `category_id` INT UNSIGNED NULL DEFAULT NULL,
    `category_certificate_no` VARCHAR(100) NULL DEFAULT NULL,
    `is_pwd` TINYINT(1) NOT NULL DEFAULT 0,
    `pwd_kind` VARCHAR(100) NULL DEFAULT NULL,
    `pwd_percent` TINYINT UNSIGNED NULL DEFAULT NULL,
    `net_qualified` TINYINT(1) NOT NULL DEFAULT 0,
    `jrf_qualified` TINYINT(1) NOT NULL DEFAULT 0,
    `set_qualified` TINYINT(1) NOT NULL DEFAULT 0,
    `phd_awarded_on` DATE NULL DEFAULT NULL,
    `phd_subject` VARCHAR(200) NULL DEFAULT NULL,
    `awards` VARCHAR(1000) NULL DEFAULT NULL,
    `award_count` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_urcand_mobile` (`fk_branchID`, `mobile`),
    KEY `idx_urcand_category` (`category_id`),
    CONSTRAINT `fk_urcand_category` FOREIGN KEY (`category_id`) REFERENCES `uni_rec_categories` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='One candidate per mobile and branch (U11b-Q5); the profile is reused, each application freezes a snapshot.';

CREATE TABLE IF NOT EXISTS `uni_rec_otps` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `mobile` VARCHAR(15) NOT NULL,
    `salt` CHAR(32) NOT NULL,
    `code_hash` CHAR(64) NOT NULL,
    `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `expires_at` DATETIME NOT NULL,
    `verified_at` DATETIME NULL DEFAULT NULL,
    `ip` VARCHAR(45) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_urotp_mobile` (`fk_branchID`, `mobile`, `id`),
    KEY `idx_urotp_ip` (`ip`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Recruitment login OTPs (hashed); separate from admission OTPs.';

CREATE TABLE IF NOT EXISTS `uni_rec_tokens` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `candidate_id` INT UNSIGNED NOT NULL,
    `token_hash` CHAR(64) NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `revoked_at` DATETIME NULL DEFAULT NULL,
    `ip` VARCHAR(45) NULL DEFAULT NULL,
    `user_agent` VARCHAR(255) NULL DEFAULT NULL,
    `last_used_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_urtok_hash` (`token_hash`),
    KEY `idx_urtok_candidate` (`candidate_id`),
    CONSTRAINT `fk_urtok_candidate` FOREIGN KEY (`candidate_id`) REFERENCES `uni_rec_candidates` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Recruitment portal tokens (hashed), header X-Candidate-Token.';

CREATE TABLE IF NOT EXISTS `uni_rec_cand_documents` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `candidate_id` INT UNSIGNED NOT NULL,
    `doc_kind` ENUM('photo','signature','id_proof','category_certificate','pwd_certificate','degree','marksheet','net_set','phd','experience','publication','other') NOT NULL,
    `title` VARCHAR(200) NULL DEFAULT NULL,
    `file_name` VARCHAR(150) NOT NULL,
    `mime` VARCHAR(50) NOT NULL,
    `size_bytes` INT UNSIGNED NOT NULL,
    `stored_path` VARCHAR(255) NOT NULL,
    `sha256` CHAR(64) NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_urdoc_candidate` (`candidate_id`, `doc_kind`),
    CONSTRAINT `fk_urdoc_candidate` FOREIGN KEY (`candidate_id`) REFERENCES `uni_rec_candidates` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Candidate documents under secure/unirec/ with SHA-256; a document in a submitted application cannot be removed.';

CREATE TABLE IF NOT EXISTS `uni_rec_cand_qualifications` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `candidate_id` INT UNSIGNED NOT NULL,
    `degree_level` ENUM('phd','mphil','pg_professional','pg','ug','diploma','school','other') NOT NULL,
    `degree` VARCHAR(150) NOT NULL,
    `subject` VARCHAR(150) NULL DEFAULT NULL,
    `university` VARCHAR(200) NULL DEFAULT NULL,
    `year` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `percent` DECIMAL(5,2) NULL DEFAULT NULL COMMENT 'Marks % (or CGPA converted by the candidate)',
    `document_id` INT UNSIGNED NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_urcq_candidate` (`candidate_id`),
    KEY `idx_urcq_document` (`document_id`),
    CONSTRAINT `fk_urcq_candidate` FOREIGN KEY (`candidate_id`) REFERENCES `uni_rec_candidates` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_urcq_document` FOREIGN KEY (`document_id`) REFERENCES `uni_rec_cand_documents` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Qualifications in the candidate profile.';

CREATE TABLE IF NOT EXISTS `uni_rec_cand_experience` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `candidate_id` INT UNSIGNED NOT NULL,
    `employer` VARCHAR(200) NOT NULL,
    `post` VARCHAR(150) NOT NULL,
    `level` ENUM('assistant_professor','associate_professor','professor','research','industry','other') NOT NULL DEFAULT 'other',
    `from_date` DATE NOT NULL,
    `to_date` DATE NULL DEFAULT NULL COMMENT 'NULL: still working there',
    `pay` VARCHAR(100) NULL DEFAULT NULL,
    `document_id` INT UNSIGNED NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_urce_candidate` (`candidate_id`),
    KEY `idx_urce_document` (`document_id`),
    CONSTRAINT `fk_urce_candidate` FOREIGN KEY (`candidate_id`) REFERENCES `uni_rec_candidates` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_urce_document` FOREIGN KEY (`document_id`) REFERENCES `uni_rec_cand_documents` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Experience in the candidate profile.';

CREATE TABLE IF NOT EXISTS `uni_rec_cand_outputs` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `candidate_id` INT UNSIGNED NOT NULL,
    `output_kind` ENUM('journal_paper','book','chapter','conference_paper','patent','other') NOT NULL,
    `title` VARCHAR(500) NOT NULL,
    `venue` VARCHAR(300) NULL DEFAULT NULL,
    `year` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `doi_or_isbn` VARCHAR(100) NULL DEFAULT NULL,
    `peer_reviewed` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Peer-reviewed or UGC-listed journal',
    `claimed_points` DECIMAL(6,2) NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_urco_candidate` (`candidate_id`),
    CONSTRAINT `fk_urco_candidate` FOREIGN KEY (`candidate_id`) REFERENCES `uni_rec_candidates` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Publications claimed by the candidate (research score claim).';

CREATE TABLE IF NOT EXISTS `uni_rec_applications` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `application_no` VARCHAR(30) NULL DEFAULT NULL COMMENT 'Given on submission',
    `candidate_id` INT UNSIGNED NOT NULL,
    `line_id` INT UNSIGNED NOT NULL,
    `category_id` INT UNSIGNED NOT NULL COMMENT 'Vertical category claimed',
    `is_pwd` TINYINT(1) NOT NULL DEFAULT 0,
    `status` ENUM('draft','submitted','eligible','not_eligible','shortlisted','not_shortlisted','selected','waitlisted','not_selected','withdrawn','cancelled') NOT NULL DEFAULT 'draft',
    `snapshot` JSON NULL COMMENT 'The candidate profile frozen on submission',
    `fee_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `fee_status` ENUM('due','paid','exempt','refunded') NOT NULL DEFAULT 'due',
    `submitted_at` DATETIME NULL DEFAULT NULL,
    `eligibility_reason` VARCHAR(1000) NULL DEFAULT NULL,
    `eligibility_by` INT NULL DEFAULT NULL,
    `eligibility_at` DATETIME NULL DEFAULT NULL,
    `screening_score` DECIMAL(7,2) NULL DEFAULT NULL,
    `interview_score` DECIMAL(7,2) NULL DEFAULT NULL,
    `final_score` DECIMAL(7,2) NULL DEFAULT NULL,
    `interview_at` DATETIME NULL DEFAULT NULL,
    `interview_venue` VARCHAR(255) NULL DEFAULT NULL,
    `call_letter_at` DATETIME NULL DEFAULT NULL,
    `attended` TINYINT(1) NULL DEFAULT NULL,
    `withdrawn_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_urapp_candidate_line` (`candidate_id`, `line_id`),
    UNIQUE KEY `uk_urapp_no` (`fk_branchID`, `application_no`),
    KEY `idx_urapp_line` (`line_id`, `status`),
    KEY `idx_urapp_category` (`category_id`),
    CONSTRAINT `fk_urapp_candidate` FOREIGN KEY (`candidate_id`) REFERENCES `uni_rec_candidates` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_urapp_line` FOREIGN KEY (`line_id`) REFERENCES `uni_rec_advert_lines` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_urapp_category` FOREIGN KEY (`category_id`) REFERENCES `uni_rec_categories` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='One application per candidate and advertisement line (U11b-Q5), through scrutiny, screening and selection.';

CREATE TABLE IF NOT EXISTS `uni_rec_app_checks` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `application_id` INT UNSIGNED NOT NULL,
    `criterion_no` SMALLINT UNSIGNED NOT NULL,
    `label` VARCHAR(255) NOT NULL,
    `result` ENUM('met','not_met','check') NOT NULL,
    `detail` VARCHAR(255) NULL DEFAULT NULL,
    `checked_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_urchk_criterion` (`application_id`, `criterion_no`),
    CONSTRAINT `fk_urchk_application` FOREIGN KEY (`application_id`) REFERENCES `uni_rec_applications` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Automatic eligibility result per condition (U11b-Q7); the decision is on the application.';

CREATE TABLE IF NOT EXISTS `uni_rec_objections` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `application_id` INT UNSIGNED NOT NULL,
    `text` VARCHAR(2000) NOT NULL,
    `status` ENUM('open','accepted','rejected') NOT NULL DEFAULT 'open',
    `decision_remarks` VARCHAR(1000) NULL DEFAULT NULL,
    `decided_by` INT NULL DEFAULT NULL,
    `decided_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_urobj_application` (`application_id`),
    CONSTRAINT `fk_urobj_application` FOREIGN KEY (`application_id`) REFERENCES `uni_rec_applications` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='One objection per application against the provisional list (U11b-Q7).';

CREATE TABLE IF NOT EXISTS `uni_rec_payments` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `application_id` INT UNSIGNED NOT NULL,
    `order_id` VARCHAR(60) NULL DEFAULT NULL COMMENT 'Online: URC...',
    `mode` ENUM('online','dd','challan','cash','bank_transfer') NOT NULL,
    `gateway` VARCHAR(30) NULL DEFAULT NULL,
    `amount` DECIMAL(12,2) NOT NULL,
    `status` ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending',
    `gateway_status` VARCHAR(60) NULL DEFAULT NULL,
    `gateway_txn_id` VARCHAR(100) NULL DEFAULT NULL,
    `reference_no` VARCHAR(100) NULL DEFAULT NULL COMMENT 'DD / challan / transfer reference',
    `receipt_no` VARCHAR(40) NULL DEFAULT NULL,
    `account_role` VARCHAR(40) NULL DEFAULT NULL,
    `paid_at` DATETIME NULL DEFAULT NULL,
    `received_by` INT NULL DEFAULT NULL,
    `posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `refund_amount` DECIMAL(12,2) NULL DEFAULT NULL,
    `refund_ref` VARCHAR(100) NULL DEFAULT NULL,
    `refunded_at` DATETIME NULL DEFAULT NULL,
    `refunded_by` INT NULL DEFAULT NULL,
    `refund_posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_urpay_order` (`order_id`),
    KEY `idx_urpay_application` (`application_id`, `status`),
    KEY `idx_urpay_branch` (`fk_branchID`, `status`, `paid_at`),
    KEY `idx_urpay_posting` (`posting_id`),
    KEY `idx_urpay_refund_posting` (`refund_posting_id`),
    CONSTRAINT `fk_urpay_application` FOREIGN KEY (`application_id`) REFERENCES `uni_rec_applications` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_urpay_posting` FOREIGN KEY (`posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_urpay_refund_posting` FOREIGN KEY (`refund_posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_urpay_amount` CHECK (`amount` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Application fee payments (U11b-Q6): online URC orders finalised by PaymentService, offline recorded by HR; posted through the M5 adapter.';

CREATE TABLE IF NOT EXISTS `uni_rec_screening_scores` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `application_id` INT UNSIGNED NOT NULL,
    `item_code` VARCHAR(30) NOT NULL,
    `points` DECIMAL(6,2) NOT NULL,
    `source` ENUM('auto','committee') NOT NULL,
    `entered_by` INT NULL DEFAULT NULL,
    `entered_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ursc_item` (`application_id`, `item_code`),
    CONSTRAINT `fk_ursc_application` FOREIGN KEY (`application_id`) REFERENCES `uni_rec_applications` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Screening score per application and item (U11b-Q8).';

CREATE TABLE IF NOT EXISTS `uni_rec_committee_members` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `line_id` INT UNSIGNED NOT NULL,
    `member_kind` ENUM('staff','external') NOT NULL,
    `staff_id` INT NULL DEFAULT NULL,
    `external_name` VARCHAR(150) NULL DEFAULT NULL,
    `external_affiliation` VARCHAR(255) NULL DEFAULT NULL,
    `role` ENUM('chair','chancellor_nominee','subject_expert','dean','hod','category_representative','other') NOT NULL,
    `is_external_expert` TINYINT(1) NOT NULL DEFAULT 0,
    `represents` VARCHAR(100) NULL DEFAULT NULL COMMENT 'Comma list of sc, st, obc, minority, women, pwd',
    `coi_declared` TINYINT(1) NOT NULL DEFAULT 0,
    `coi_conflict` TINYINT(1) NOT NULL DEFAULT 0,
    `coi_remarks` VARCHAR(500) NULL DEFAULT NULL,
    `present` TINYINT(1) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `member_key` VARCHAR(160) GENERATED ALWAYS AS (IF(`member_kind` = 'staff', CONCAT('s', `staff_id`), CONCAT('x', LOWER(`external_name`)))) STORED,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_urcm_member` (`line_id`, `member_key`),
    KEY `idx_urcm_staff` (`staff_id`),
    CONSTRAINT `fk_urcm_line` FOREIGN KEY (`line_id`) REFERENCES `uni_rec_advert_lines` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_urcm_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Selection committee per advertisement line (U11b-Q9), with conflict-of-interest declarations.';

CREATE TABLE IF NOT EXISTS `uni_rec_interview_scores` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `application_id` INT UNSIGNED NOT NULL,
    `member_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'NULL: one consolidated sheet entered by HR',
    `marks` DECIMAL(6,2) NOT NULL,
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `entered_by` INT NOT NULL,
    `entered_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `member_key` INT UNSIGNED GENERATED ALWAYS AS (IFNULL(`member_id`, 0)) STORED,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uris_member` (`application_id`, `member_key`),
    KEY `idx_uris_member` (`member_id`),
    CONSTRAINT `fk_uris_application` FOREIGN KEY (`application_id`) REFERENCES `uni_rec_applications` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_uris_member` FOREIGN KEY (`member_id`) REFERENCES `uni_rec_committee_members` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uris_marks` CHECK (`marks` >= 0 AND `marks` <= 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Interview marks out of 100, per member or consolidated.';

CREATE TABLE IF NOT EXISTS `uni_rec_selections` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `line_id` INT UNSIGNED NOT NULL,
    `status` ENUM('draft','in_approval','approved','rejected','published') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `waitlist_until` DATE NULL DEFAULT NULL,
    `composition_override` VARCHAR(500) NULL DEFAULT NULL,
    `published_at` DATETIME NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `decided_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ursel_line` (`line_id`),
    KEY `idx_ursel_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_ursel_line` FOREIGN KEY (`line_id`) REFERENCES `uni_rec_advert_lines` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ursel_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Merit list of a line (U11b-Q9), approved through M4 uni_rec_selection, then published.';

CREATE TABLE IF NOT EXISTS `uni_rec_merit_entries` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `selection_id` INT UNSIGNED NOT NULL,
    `application_id` INT UNSIGNED NOT NULL,
    `category_id` INT UNSIGNED NOT NULL COMMENT 'Seat category the candidate is placed against',
    `list_kind` ENUM('select','wait') NOT NULL,
    `rank_no` SMALLINT UNSIGNED NOT NULL,
    `roster_point_id` INT UNSIGNED NULL DEFAULT NULL,
    `final_score` DECIMAL(7,2) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_urme_application` (`selection_id`, `application_id`),
    KEY `idx_urme_application` (`application_id`),
    KEY `idx_urme_category` (`category_id`),
    KEY `idx_urme_point` (`roster_point_id`),
    CONSTRAINT `fk_urme_selection` FOREIGN KEY (`selection_id`) REFERENCES `uni_rec_selections` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_urme_application` FOREIGN KEY (`application_id`) REFERENCES `uni_rec_applications` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_urme_category` FOREIGN KEY (`category_id`) REFERENCES `uni_rec_categories` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_urme_point` FOREIGN KEY (`roster_point_id`) REFERENCES `uni_rec_roster_points` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Select list and wait list per category.';

CREATE TABLE IF NOT EXISTS `uni_rec_offers` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `application_id` INT UNSIGNED NOT NULL,
    `merit_entry_id` INT UNSIGNED NOT NULL,
    `roster_point_id` INT UNSIGNED NULL DEFAULT NULL,
    `letter_no` VARCHAR(60) NOT NULL,
    `issued_on` DATE NOT NULL,
    `level_id` INT UNSIGNED NULL DEFAULT NULL,
    `cell_id` INT UNSIGNED NULL DEFAULT NULL,
    `basic_pay` DECIMAL(12,2) NOT NULL,
    `cell_reason` VARCHAR(500) NULL DEFAULT NULL COMMENT 'Required when the cell is above the first',
    `probation_months` TINYINT UNSIGNED NOT NULL DEFAULT 12,
    `join_by` DATE NOT NULL,
    `status` ENUM('issued','accepted','declined','lapsed','joined','withdrawn') NOT NULL DEFAULT 'issued',
    `responded_at` DATETIME NULL DEFAULT NULL,
    `joined_on` DATE NULL DEFAULT NULL,
    `staff_id` INT NULL DEFAULT NULL,
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `live_key` INT UNSIGNED GENERATED ALWAYS AS (IF(`status` IN ('issued','accepted','joined'), `merit_entry_id`, NULL)) STORED,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uroff_letter` (`fk_branchID`, `letter_no`),
    UNIQUE KEY `uk_uroff_live` (`live_key`),
    KEY `idx_uroff_application` (`application_id`),
    KEY `idx_uroff_merit` (`merit_entry_id`),
    KEY `idx_uroff_point` (`roster_point_id`),
    KEY `idx_uroff_level` (`level_id`),
    KEY `idx_uroff_cell` (`cell_id`),
    KEY `idx_uroff_staff` (`staff_id`),
    CONSTRAINT `fk_uroff_application` FOREIGN KEY (`application_id`) REFERENCES `uni_rec_applications` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uroff_merit` FOREIGN KEY (`merit_entry_id`) REFERENCES `uni_rec_merit_entries` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uroff_point` FOREIGN KEY (`roster_point_id`) REFERENCES `uni_rec_roster_points` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uroff_level` FOREIGN KEY (`level_id`) REFERENCES `uni_fac_pay_levels` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uroff_cell` FOREIGN KEY (`cell_id`) REFERENCES `uni_fac_pay_cells` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uroff_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uroff_basic` CHECK (`basic_pay` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Offers (U11b-Q10); joining creates the staff row, payroll row and U11a profile. One live offer per merit entry.';

DROP TRIGGER IF EXISTS `trg_urcg_no_update`;
CREATE TRIGGER `trg_urcg_no_update` BEFORE UPDATE ON `uni_rec_corrigenda` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_rec_corrigenda is append-only: rows cannot be changed';
DROP TRIGGER IF EXISTS `trg_urcg_no_delete`;
CREATE TRIGGER `trg_urcg_no_delete` BEFORE DELETE ON `uni_rec_corrigenda` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_rec_corrigenda is append-only: rows cannot be deleted';

-- @down
DROP TABLE IF EXISTS `uni_rec_offers`;
DROP TABLE IF EXISTS `uni_rec_merit_entries`;
DROP TABLE IF EXISTS `uni_rec_selections`;
DROP TABLE IF EXISTS `uni_rec_interview_scores`;
DROP TABLE IF EXISTS `uni_rec_committee_members`;
DROP TABLE IF EXISTS `uni_rec_screening_scores`;
DROP TABLE IF EXISTS `uni_rec_payments`;
DROP TABLE IF EXISTS `uni_rec_objections`;
DROP TABLE IF EXISTS `uni_rec_app_checks`;
DROP TABLE IF EXISTS `uni_rec_applications`;
DROP TABLE IF EXISTS `uni_rec_cand_outputs`;
DROP TABLE IF EXISTS `uni_rec_cand_experience`;
DROP TABLE IF EXISTS `uni_rec_cand_qualifications`;
DROP TABLE IF EXISTS `uni_rec_cand_documents`;
DROP TABLE IF EXISTS `uni_rec_tokens`;
DROP TABLE IF EXISTS `uni_rec_otps`;
DROP TABLE IF EXISTS `uni_rec_candidates`;
DROP TABLE IF EXISTS `uni_rec_corrigenda`;
DROP TABLE IF EXISTS `uni_rec_advert_fees`;
DROP TABLE IF EXISTS `uni_rec_roster_points`;
DROP TABLE IF EXISTS `uni_rec_line_seats`;
DROP TABLE IF EXISTS `uni_rec_advert_lines`;
DROP TABLE IF EXISTS `uni_rec_adverts`;
DROP TABLE IF EXISTS `uni_rec_screening_items`;
DROP TABLE IF EXISTS `uni_rec_screening_schemes`;
DROP TABLE IF EXISTS `uni_rec_criteria`;
DROP TABLE IF EXISTS `uni_rec_criteria_sets`;
DROP TABLE IF EXISTS `uni_rec_requisitions`;
DROP TABLE IF EXISTS `uni_rec_rosters`;
DROP TABLE IF EXISTS `uni_rec_post_changes`;
DROP TABLE IF EXISTS `uni_rec_sanctioned_posts`;
DROP TABLE IF EXISTS `uni_rec_categories`;
DROP TABLE IF EXISTS `uni_rec_settings`;
