-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Owner approved U11-Q1..Q10 as recommended on 2026-12-10 (docs/university/E6_U11_Faculty_Career_Design.html).
-- On approval: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline), after 20261210_021.
-- =====================================================================================================
-- @name: University faculty career (U11a): profiles, pay matrix and increments, service book, research outputs, appraisal, CAS promotion, long leave, pension fields
-- @module: ERP
-- @type: schema
-- @risk: low
-- @release: university-1.17
-- @description: Module U11a (phase E6). uni_fac_settings (U11 live per branch, increment rule, superannuation ages, CAS window, sabbatical rules, NPS rates; the row is also the lock of every U11 write), uni_fac_pay_levels + uni_fac_pay_cells (pay matrix by version), uni_fac_da_rates, uni_fac_designation_map (old staff_designation -> cadre, academic stage, default level), uni_fac_profiles (one per staff member: cadre, employment type, home unit, level, cell, basic pay, next increment date, qualifications summary, research IDs, pension scheme fields, retirement date), uni_fac_documents, uni_fac_qualifications, uni_fac_nominees, uni_fac_increment_runs + uni_fac_pay_changes (M4 uni_fac_increment_run, uni_fac_pay_change; an applied change writes staff_payroll.basic_pay, staff.payscale and staff.designation), uni_research_outputs + uni_research_output_authors (shared with M13 later), uni_fac_appraisal_forms + uni_fac_appraisal_items + uni_fac_appraisals + uni_fac_appraisal_scores (M4 uni_fac_appraisal), uni_fac_cas_rules + uni_fac_cas_applications + uni_fac_cas_panel (M4 uni_fac_cas), uni_fac_special_leaves (M4 uni_fac_special_leave), uni_fac_service_events (the service book; append-only, triggers block UPDATE and DELETE). Adds the M3 positions hr_officer and iqac_coordinator. No existing table is altered. Real foreign keys everywhere; actors have no FK, as in M4.
-- @prerequisites: [{"type":"table_exists","table":"staff"},{"type":"table_exists","table":"staff_designation"},{"type":"table_exists","table":"staff_payroll"},{"type":"table_exists","table":"uni_positions"},{"type":"table_exists","table":"uni_org_units"},{"type":"table_exists","table":"uni_user_scopes"},{"type":"table_exists","table":"uni_workflow_instances"}]
-- @verify: [{"type":"table_exists","table":"uni_fac_settings"},{"type":"table_exists","table":"uni_fac_pay_levels"},{"type":"table_exists","table":"uni_fac_pay_cells"},{"type":"table_exists","table":"uni_fac_da_rates"},{"type":"table_exists","table":"uni_fac_designation_map"},{"type":"table_exists","table":"uni_fac_profiles"},{"type":"table_exists","table":"uni_fac_documents"},{"type":"table_exists","table":"uni_fac_qualifications"},{"type":"table_exists","table":"uni_fac_nominees"},{"type":"table_exists","table":"uni_fac_increment_runs"},{"type":"table_exists","table":"uni_fac_cas_rules"},{"type":"table_exists","table":"uni_fac_cas_applications"},{"type":"table_exists","table":"uni_fac_cas_panel"},{"type":"table_exists","table":"uni_fac_pay_changes"},{"type":"table_exists","table":"uni_fac_special_leaves"},{"type":"table_exists","table":"uni_research_outputs"},{"type":"table_exists","table":"uni_research_output_authors"},{"type":"table_exists","table":"uni_fac_appraisal_forms"},{"type":"table_exists","table":"uni_fac_appraisal_items"},{"type":"table_exists","table":"uni_fac_appraisals"},{"type":"table_exists","table":"uni_fac_appraisal_scores"},{"type":"table_exists","table":"uni_fac_service_events"},{"type":"trigger_exists","name":"trg_ufse_no_update"},{"type":"trigger_exists","name":"trg_ufse_no_delete"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"uni_fac_settings"},{"type":"table_not_exists","table":"uni_fac_pay_levels"},{"type":"table_not_exists","table":"uni_fac_pay_cells"},{"type":"table_not_exists","table":"uni_fac_da_rates"},{"type":"table_not_exists","table":"uni_fac_designation_map"},{"type":"table_not_exists","table":"uni_fac_profiles"},{"type":"table_not_exists","table":"uni_fac_documents"},{"type":"table_not_exists","table":"uni_fac_qualifications"},{"type":"table_not_exists","table":"uni_fac_nominees"},{"type":"table_not_exists","table":"uni_fac_increment_runs"},{"type":"table_not_exists","table":"uni_fac_cas_rules"},{"type":"table_not_exists","table":"uni_fac_cas_applications"},{"type":"table_not_exists","table":"uni_fac_cas_panel"},{"type":"table_not_exists","table":"uni_fac_pay_changes"},{"type":"table_not_exists","table":"uni_fac_special_leaves"},{"type":"table_not_exists","table":"uni_research_outputs"},{"type":"table_not_exists","table":"uni_research_output_authors"},{"type":"table_not_exists","table":"uni_fac_appraisal_forms"},{"type":"table_not_exists","table":"uni_fac_appraisal_items"},{"type":"table_not_exists","table":"uni_fac_appraisals"},{"type":"table_not_exists","table":"uni_fac_appraisal_scores"},{"type":"table_not_exists","table":"uni_fac_service_events"}]
-- @recovery: Safe to retry in full: only CREATE TABLE IF NOT EXISTS, INSERT IGNORE, and each trigger is dropped (IF EXISTS) before it is created; no existing table is altered. errno 150 means staff or staff_designation has another id type or engine than INT / InnoDB (checked on 2026-12-10: INT InnoDB in the university tenant), or 002 / 003 / 004 has not run. Rollback drops the twenty-two U11 tables and removes the hr_officer and iqac_coordinator positions; values U11 wrote into staff_payroll.basic_pay, staff.payscale and staff.designation stay (they are the current pay and designation). Roll back 022 before 021.
-- @up
INSERT IGNORE INTO `uni_positions` (`code`, `name`, `name_hi`, `level`, `is_system`, `sort_order`) VALUES
    ('hr_officer', 'HR / Establishment Officer', 'स्थापना अधिकारी', 'university', 1, 64),
    ('iqac_coordinator', 'IQAC Coordinator', 'आईक्यूएसी समन्वयक', 'university', 1, 66);

CREATE TABLE IF NOT EXISTS `uni_fac_settings` (
    `fk_branchID` INT NOT NULL,
    `is_live` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'U11 on: U11 is the only writer of basic pay and designation for staff with a profile',
    `matrix_version` VARCHAR(20) NOT NULL DEFAULT '7CPC' COMMENT 'Pay matrix version in force',
    `increment_rule` ENUM('cpc7','single') NOT NULL DEFAULT 'cpc7' COMMENT 'cpc7: 1 January or 1 July by date of appointment / promotion; single: one date a year',
    `single_increment_md` CHAR(5) NOT NULL DEFAULT '07-01' COMMENT 'MM-DD of the single increment date',
    `min_qualifying_months` TINYINT UNSIGNED NOT NULL DEFAULT 6,
    `superannuation_teaching` TINYINT UNSIGNED NOT NULL DEFAULT 65,
    `superannuation_other` TINYINT UNSIGNED NOT NULL DEFAULT 60,
    `cas_window_months` TINYINT UNSIGNED NOT NULL DEFAULT 3 COMMENT 'Applied within this many months of eligibility -> promotion from the eligibility date',
    `cas_reapply_months` TINYINT UNSIGNED NOT NULL DEFAULT 12,
    `sabbatical_min_years` TINYINT UNSIGNED NOT NULL DEFAULT 7,
    `sabbatical_gap_years` TINYINT UNSIGNED NOT NULL DEFAULT 5,
    `nps_employee_percent` DECIMAL(5,2) NOT NULL DEFAULT 10.00,
    `nps_employer_percent` DECIMAL(5,2) NOT NULL DEFAULT 14.00,
    `gpf_min_percent` DECIMAL(5,2) NOT NULL DEFAULT 6.00,
    `live_by` INT NULL DEFAULT NULL,
    `live_at` DATETIME NULL DEFAULT NULL,
    `updated_by` INT NULL DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`fk_branchID`),
    CONSTRAINT `chk_ufset_md` CHECK (`single_increment_md` REGEXP '^(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])$'),
    CONSTRAINT `chk_ufset_ages` CHECK (`superannuation_teaching` BETWEEN 50 AND 75 AND `superannuation_other` BETWEEN 50 AND 75)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='U11 settings per branch (U11-Q3/Q5/Q8/Q9/Q10). Every U11 write locks this row first.';

CREATE TABLE IF NOT EXISTS `uni_fac_pay_levels` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `matrix_version` VARCHAR(20) NOT NULL,
    `code` VARCHAR(10) NOT NULL COMMENT 'Level code, e.g. 10, 13A',
    `name` VARCHAR(150) NOT NULL,
    `cadre` ENUM('teaching','non_teaching','any') NOT NULL DEFAULT 'any',
    `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 100,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ufpl_code` (`fk_branchID`, `matrix_version`, `code`),
    KEY `idx_ufpl_sort` (`fk_branchID`, `matrix_version`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Pay matrix levels (U11-Q4). A pay revision is a new matrix_version.';

CREATE TABLE IF NOT EXISTS `uni_fac_pay_cells` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `level_id` INT UNSIGNED NOT NULL,
    `cell_no` TINYINT UNSIGNED NOT NULL,
    `amount` DECIMAL(12,2) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ufpc_cell` (`level_id`, `cell_no`),
    CONSTRAINT `fk_ufpc_level` FOREIGN KEY (`level_id`) REFERENCES `uni_fac_pay_levels` (`id`) ON DELETE CASCADE,
    CONSTRAINT `chk_ufpc_values` CHECK (`cell_no` > 0 AND `amount` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Cells of a pay level. Cells used by a profile or pay change cannot be changed (RESTRICT from those tables).';

CREATE TABLE IF NOT EXISTS `uni_fac_da_rates` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `from_date` DATE NOT NULL,
    `percent` DECIMAL(6,2) NOT NULL,
    `order_ref` VARCHAR(100) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ufda_date` (`fk_branchID`, `from_date`),
    CONSTRAINT `chk_ufda_percent` CHECK (`percent` >= 0 AND `percent` <= 1000)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Dearness allowance from a date; used for arrears and pension contribution statements only (U11-Q4).';

CREATE TABLE IF NOT EXISTS `uni_fac_designation_map` (
    `designation_id` INT NOT NULL,
    `fk_branchID` INT NOT NULL,
    `cadre` ENUM('teaching','non_teaching','other') NOT NULL,
    `academic_stage` TINYINT UNSIGNED NULL DEFAULT NULL COMMENT 'UGC CAS stage 1-6 for teaching designations',
    `default_level_id` INT UNSIGNED NULL DEFAULT NULL,
    `updated_by` INT NOT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`designation_id`),
    KEY `idx_ufdm_branch` (`fk_branchID`, `cadre`),
    KEY `idx_ufdm_level` (`default_level_id`),
    CONSTRAINT `fk_ufdm_designation` FOREIGN KEY (`designation_id`) REFERENCES `staff_designation` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufdm_level` FOREIGN KEY (`default_level_id`) REFERENCES `uni_fac_pay_levels` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ufdm_stage` CHECK (`academic_stage` IS NULL OR `academic_stage` BETWEEN 1 AND 6)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Old designation -> cadre, CAS stage and default pay level (U11-Q2).';

CREATE TABLE IF NOT EXISTS `uni_fac_profiles` (
    `staff_id` INT NOT NULL,
    `fk_branchID` INT NOT NULL,
    `cadre` ENUM('teaching','non_teaching','other') NOT NULL,
    `employment_type` ENUM('regular','contract','guest','adhoc') NOT NULL DEFAULT 'regular',
    `org_unit_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Home department / unit',
    `appointment_date` DATE NOT NULL,
    `probation_end` DATE NULL DEFAULT NULL,
    `confirmation_date` DATE NULL DEFAULT NULL,
    `level_id` INT UNSIGNED NULL DEFAULT NULL,
    `cell_id` INT UNSIGNED NULL DEFAULT NULL,
    `basic_pay` DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Cell amount, or consolidated pay when there is no cell',
    `level_since` DATE NULL DEFAULT NULL COMMENT 'Date the person entered the current level (CAS years)',
    `academic_stage` TINYINT UNSIGNED NULL DEFAULT NULL,
    `next_increment_date` DATE NULL DEFAULT NULL,
    `highest_qualification` ENUM('phd','mphil','pg_professional','pg','ug','other') NULL DEFAULT NULL,
    `phd_awarded_on` DATE NULL DEFAULT NULL,
    `net_set` ENUM('none','net','set','slet','jrf') NOT NULL DEFAULT 'none',
    `vidwan_id` VARCHAR(60) NULL DEFAULT NULL,
    `irins_id` VARCHAR(60) NULL DEFAULT NULL,
    `orcid` VARCHAR(30) NULL DEFAULT NULL,
    `scopus_id` VARCHAR(30) NULL DEFAULT NULL,
    `google_scholar` VARCHAR(100) NULL DEFAULT NULL,
    `pension_scheme` ENUM('nps','ops_gpf','cpf','epf','none') NOT NULL DEFAULT 'none',
    `pran` VARCHAR(20) NULL DEFAULT NULL,
    `gpf_no` VARCHAR(30) NULL DEFAULT NULL,
    `cpf_epf_no` VARCHAR(30) NULL DEFAULT NULL,
    `superannuation_age` TINYINT UNSIGNED NOT NULL,
    `retirement_date` DATE NULL DEFAULT NULL,
    `status` ENUM('active','separated') NOT NULL DEFAULT 'active',
    `separated_on` DATE NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `updated_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`staff_id`),
    KEY `idx_ufpf_branch` (`fk_branchID`, `status`, `cadre`),
    KEY `idx_ufpf_unit` (`org_unit_id`),
    KEY `idx_ufpf_level` (`level_id`),
    KEY `idx_ufpf_cell` (`cell_id`),
    KEY `idx_ufpf_increment` (`fk_branchID`, `next_increment_date`),
    KEY `idx_ufpf_retire` (`fk_branchID`, `retirement_date`),
    CONSTRAINT `fk_ufpf_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufpf_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufpf_level` FOREIGN KEY (`level_id`) REFERENCES `uni_fac_pay_levels` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufpf_cell` FOREIGN KEY (`cell_id`) REFERENCES `uni_fac_pay_cells` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ufpf_pay` CHECK (`basic_pay` >= 0 AND (`cell_id` IS NULL OR `level_id` IS NOT NULL)),
    CONSTRAINT `chk_ufpf_age` CHECK (`superannuation_age` BETWEEN 50 AND 75)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Career profile of a staff member (U11-Q2). Pay, level and designation change only through applied pay changes once U11 is live.';

CREATE TABLE IF NOT EXISTS `uni_fac_documents` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `staff_id` INT NOT NULL,
    `kind` ENUM('order','certificate','evidence','other') NOT NULL,
    `title` VARCHAR(200) NULL DEFAULT NULL,
    `original_name` VARCHAR(150) NOT NULL,
    `mime_type` VARCHAR(50) NOT NULL,
    `size_bytes` INT UNSIGNED NOT NULL,
    `file_path` VARCHAR(255) NOT NULL COMMENT 'Relative to secure/unifac/',
    `sha256` CHAR(64) NOT NULL,
    `uploaded_by` INT NOT NULL,
    `uploaded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_ufdoc_staff` (`staff_id`, `kind`),
    CONSTRAINT `fk_ufdoc_profile` FOREIGN KEY (`staff_id`) REFERENCES `uni_fac_profiles` (`staff_id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Orders, certificates and evidence files of a profile.';

CREATE TABLE IF NOT EXISTS `uni_fac_qualifications` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `staff_id` INT NOT NULL,
    `degree_level` ENUM('phd','mphil','pg_professional','pg','ug','diploma','net_set','other') NOT NULL,
    `degree` VARCHAR(150) NOT NULL,
    `subject` VARCHAR(150) NULL DEFAULT NULL,
    `university` VARCHAR(200) NULL DEFAULT NULL,
    `year` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `result` VARCHAR(50) NULL DEFAULT NULL,
    `document_id` INT UNSIGNED NULL DEFAULT NULL,
    `verified_by` INT NULL DEFAULT NULL,
    `verified_at` DATETIME NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_ufq_staff` (`staff_id`),
    KEY `idx_ufq_document` (`document_id`),
    CONSTRAINT `fk_ufq_profile` FOREIGN KEY (`staff_id`) REFERENCES `uni_fac_profiles` (`staff_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ufq_document` FOREIGN KEY (`document_id`) REFERENCES `uni_fac_documents` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Qualifications of a profile, verified by HR.';

CREATE TABLE IF NOT EXISTS `uni_fac_nominees` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `staff_id` INT NOT NULL,
    `purpose` ENUM('gpf','nps','cpf','gratuity','other') NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `relation` VARCHAR(50) NOT NULL,
    `birth_date` DATE NULL DEFAULT NULL,
    `share_percent` DECIMAL(5,2) NOT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_ufn_staff` (`staff_id`, `purpose`),
    CONSTRAINT `fk_ufn_profile` FOREIGN KEY (`staff_id`) REFERENCES `uni_fac_profiles` (`staff_id`) ON DELETE CASCADE,
    CONSTRAINT `chk_ufn_share` CHECK (`share_percent` > 0 AND `share_percent` <= 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Nominees per purpose; the shares of a purpose total 100 (checked by the service).';

CREATE TABLE IF NOT EXISTS `uni_fac_increment_runs` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `run_kind` ENUM('increment','revision') NOT NULL,
    `run_date` DATE NOT NULL,
    `matrix_version_to` VARCHAR(20) NULL DEFAULT NULL COMMENT 'Revision: the new matrix version',
    `fitment_factor` DECIMAL(6,3) NULL DEFAULT NULL COMMENT 'Revision: old basic x factor, then the next cell not lower',
    `status` ENUM('draft','in_approval','approved','rejected','cancelled') NOT NULL DEFAULT 'draft',
    `item_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `live_key` VARCHAR(60) GENERATED ALWAYS AS (IF(`status` IN ('draft','in_approval','approved'), CONCAT(`fk_branchID`, ':', `run_kind`, ':', `run_date`), NULL)) STORED,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `decided_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ufir_live` (`live_key`),
    KEY `idx_ufir_branch` (`fk_branchID`, `run_kind`, `run_date`),
    KEY `idx_ufir_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_ufir_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Increment and pay revision runs (U11-Q5), approved through M4 uni_fac_increment_run; one live run per kind and date.';

CREATE TABLE IF NOT EXISTS `uni_fac_cas_rules` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `code` VARCHAR(30) NOT NULL,
    `name` VARCHAR(200) NOT NULL,
    `from_level_id` INT UNSIGNED NOT NULL,
    `to_level_id` INT UNSIGNED NOT NULL,
    `to_designation_id` INT NULL DEFAULT NULL,
    `from_stage` TINYINT UNSIGNED NOT NULL,
    `to_stage` TINYINT UNSIGNED NOT NULL,
    `min_years_phd` DECIMAL(4,1) NOT NULL,
    `min_years_mphil` DECIMAL(4,1) NOT NULL COMMENT 'MPhil or PG professional degree',
    `min_years_other` DECIMAL(4,1) NOT NULL,
    `phd_required` TINYINT(1) NOT NULL DEFAULT 0,
    `min_research_score` DECIMAL(7,2) NULL DEFAULT NULL,
    `min_publications` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `min_phd_guided` TINYINT UNSIGNED NULL DEFAULT NULL,
    `grade_rule` ENUM('none','satisfactory_all','good_2_of_3') NOT NULL DEFAULT 'satisfactory_all',
    `courses_rule` JSON NULL COMMENT 'List of {kinds:[training kinds], count} that must be met',
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ufcr_code` (`fk_branchID`, `code`),
    KEY `idx_ufcr_from` (`from_level_id`),
    KEY `idx_ufcr_to` (`to_level_id`),
    KEY `idx_ufcr_designation` (`to_designation_id`),
    CONSTRAINT `fk_ufcr_from` FOREIGN KEY (`from_level_id`) REFERENCES `uni_fac_pay_levels` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufcr_to` FOREIGN KEY (`to_level_id`) REFERENCES `uni_fac_pay_levels` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufcr_designation` FOREIGN KEY (`to_designation_id`) REFERENCES `staff_designation` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ufcr_stages` CHECK (`from_stage` BETWEEN 1 AND 6 AND `to_stage` BETWEEN 1 AND 6 AND `to_stage` > `from_stage`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='CAS promotion rules (U11-Q8), sample from UGC Regulations 2018.';

CREATE TABLE IF NOT EXISTS `uni_fac_cas_applications` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `staff_id` INT NOT NULL,
    `rule_id` INT UNSIGNED NOT NULL,
    `eligibility_date` DATE NOT NULL,
    `applied_on` DATE NOT NULL,
    `period_from` DATE NOT NULL,
    `period_to` DATE NOT NULL,
    `eligibility` JSON NOT NULL COMMENT 'Snapshot of the eligibility check when applied',
    `research_score` DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    `status` ENUM('draft','scrutiny','committee','in_approval','approved','not_recommended','rejected','withdrawn') NOT NULL DEFAULT 'draft',
    `scrutiny_remarks` VARCHAR(500) NULL DEFAULT NULL,
    `scrutiny_by` INT NULL DEFAULT NULL,
    `scrutiny_at` DATETIME NULL DEFAULT NULL,
    `committee_date` DATE NULL DEFAULT NULL,
    `recommendation` ENUM('recommended','not_recommended') NULL DEFAULT NULL,
    `committee_remarks` VARCHAR(1000) NULL DEFAULT NULL,
    `effective_date` DATE NULL DEFAULT NULL,
    `fixation_option` ENUM('promotion_date','next_increment') NOT NULL DEFAULT 'promotion_date',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `live_key` INT GENERATED ALWAYS AS (IF(`status` IN ('draft','scrutiny','committee','in_approval'), `staff_id`, NULL)) STORED,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ufca_live` (`live_key`),
    KEY `idx_ufca_staff` (`staff_id`, `status`),
    KEY `idx_ufca_branch` (`fk_branchID`, `status`),
    KEY `idx_ufca_rule` (`rule_id`),
    KEY `idx_ufca_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_ufca_profile` FOREIGN KEY (`staff_id`) REFERENCES `uni_fac_profiles` (`staff_id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufca_rule` FOREIGN KEY (`rule_id`) REFERENCES `uni_fac_cas_rules` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufca_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ufca_period` CHECK (`period_to` >= `period_from`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='CAS applications (U11-Q8), final approval through M4 uni_fac_cas; one live application per person.';

CREATE TABLE IF NOT EXISTS `uni_fac_cas_panel` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `application_id` INT UNSIGNED NOT NULL,
    `staff_id` INT NULL DEFAULT NULL,
    `external_name` VARCHAR(200) NULL DEFAULT NULL,
    `designation_text` VARCHAR(200) NULL DEFAULT NULL,
    `panel_role` ENUM('chair','vc_nominee','subject_expert','member','observer') NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_ufcp_application` (`application_id`),
    KEY `idx_ufcp_staff` (`staff_id`),
    CONSTRAINT `fk_ufcp_application` FOREIGN KEY (`application_id`) REFERENCES `uni_fac_cas_applications` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ufcp_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ufcp_who` CHECK (`staff_id` IS NOT NULL OR `external_name` IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Screening / selection committee of a CAS application.';

CREATE TABLE IF NOT EXISTS `uni_fac_pay_changes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `staff_id` INT NOT NULL,
    `change_kind` ENUM('increment','promotion','fixation','revision','manual','stepping_up') NOT NULL,
    `effective_date` DATE NOT NULL,
    `from_level_id` INT UNSIGNED NULL DEFAULT NULL,
    `from_cell_id` INT UNSIGNED NULL DEFAULT NULL,
    `from_basic` DECIMAL(12,2) NOT NULL,
    `to_level_id` INT UNSIGNED NULL DEFAULT NULL,
    `to_cell_id` INT UNSIGNED NULL DEFAULT NULL,
    `to_basic` DECIMAL(12,2) NOT NULL,
    `to_designation_id` INT NULL DEFAULT NULL,
    `to_stage` TINYINT UNSIGNED NULL DEFAULT NULL,
    `next_increment_date` DATE NULL DEFAULT NULL COMMENT 'Set on the profile when applied',
    `reason` VARCHAR(500) NULL DEFAULT NULL,
    `order_no` VARCHAR(100) NULL DEFAULT NULL,
    `order_date` DATE NULL DEFAULT NULL,
    `status` ENUM('draft','in_approval','approved','applied','cancelled','rejected') NOT NULL DEFAULT 'draft',
    `run_id` INT UNSIGNED NULL DEFAULT NULL,
    `cas_application_id` INT UNSIGNED NULL DEFAULT NULL,
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `applied_at` DATETIME NULL DEFAULT NULL,
    `applied_by` INT NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_ufpch_due` (`fk_branchID`, `status`, `effective_date`),
    KEY `idx_ufpch_staff` (`staff_id`, `status`),
    KEY `idx_ufpch_from_level` (`from_level_id`),
    KEY `idx_ufpch_from_cell` (`from_cell_id`),
    KEY `idx_ufpch_to_level` (`to_level_id`),
    KEY `idx_ufpch_to_cell` (`to_cell_id`),
    KEY `idx_ufpch_designation` (`to_designation_id`),
    KEY `idx_ufpch_run` (`run_id`),
    KEY `idx_ufpch_cas` (`cas_application_id`),
    KEY `idx_ufpch_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_ufpch_profile` FOREIGN KEY (`staff_id`) REFERENCES `uni_fac_profiles` (`staff_id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufpch_from_level` FOREIGN KEY (`from_level_id`) REFERENCES `uni_fac_pay_levels` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufpch_from_cell` FOREIGN KEY (`from_cell_id`) REFERENCES `uni_fac_pay_cells` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufpch_to_level` FOREIGN KEY (`to_level_id`) REFERENCES `uni_fac_pay_levels` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufpch_to_cell` FOREIGN KEY (`to_cell_id`) REFERENCES `uni_fac_pay_cells` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufpch_designation` FOREIGN KEY (`to_designation_id`) REFERENCES `staff_designation` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufpch_run` FOREIGN KEY (`run_id`) REFERENCES `uni_fac_increment_runs` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufpch_cas` FOREIGN KEY (`cas_application_id`) REFERENCES `uni_fac_cas_applications` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufpch_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ufpch_basic` CHECK (`from_basic` >= 0 AND `to_basic` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Every change of basic pay (U11-Q3). Applied on its effective date: writes the profile, staff_payroll.basic_pay, staff.payscale, staff.designation and a service book entry.';

CREATE TABLE IF NOT EXISTS `uni_fac_special_leaves` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `staff_id` INT NOT NULL,
    `leave_kind` ENUM('study','sabbatical','eol_mc','eol','deputation','lien') NOT NULL,
    `from_date` DATE NOT NULL,
    `to_date` DATE NOT NULL,
    `purpose` VARCHAR(500) NOT NULL,
    `host_institution` VARCHAR(200) NULL DEFAULT NULL,
    `bond_amount` DECIMAL(12,2) NULL DEFAULT NULL,
    `bond_years` DECIMAL(3,1) NULL DEFAULT NULL,
    `counts_increment` TINYINT(1) NOT NULL DEFAULT 1,
    `counts_seniority` TINYINT(1) NOT NULL DEFAULT 1,
    `counts_pension` TINYINT(1) NOT NULL DEFAULT 1,
    `increment_shift_days` SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Days the next increment was moved by this leave',
    `status` ENUM('draft','in_approval','approved','rejected','cancelled','returned_to_duty') NOT NULL DEFAULT 'draft',
    `actual_return` DATE NULL DEFAULT NULL,
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_ufsl_staff` (`staff_id`, `status`, `from_date`),
    KEY `idx_ufsl_branch` (`fk_branchID`, `status`, `from_date`),
    KEY `idx_ufsl_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_ufsl_profile` FOREIGN KEY (`staff_id`) REFERENCES `uni_fac_profiles` (`staff_id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufsl_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ufsl_dates` CHECK (`to_date` >= `from_date` AND (`actual_return` IS NULL OR `actual_return` >= `from_date`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Study leave, sabbatical, extraordinary leave, deputation and lien (U11-Q9), approved through M4 uni_fac_special_leave.';

CREATE TABLE IF NOT EXISTS `uni_research_outputs` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `output_kind` ENUM('journal_paper','book','chapter','edited_book','conference_paper','patent','e_content','phd_guided','mphil_guided','research_project','consultancy','award','invited_lecture','other') NOT NULL,
    `title` VARCHAR(500) NOT NULL,
    `venue` VARCHAR(300) NULL DEFAULT NULL COMMENT 'Journal, publisher, conference, funding agency, awarding body',
    `published_on` DATE NOT NULL,
    `output_level` ENUM('international','national','state','university') NULL DEFAULT NULL,
    `doi` VARCHAR(150) NULL DEFAULT NULL,
    `isbn` VARCHAR(20) NULL DEFAULT NULL,
    `issn` VARCHAR(20) NULL DEFAULT NULL,
    `is_ugc_care` TINYINT(1) NOT NULL DEFAULT 0,
    `is_scopus` TINYINT(1) NOT NULL DEFAULT 0,
    `is_wos` TINYINT(1) NOT NULL DEFAULT 0,
    `impact_factor` DECIMAL(6,3) NULL DEFAULT NULL,
    `amount` DECIMAL(14,2) NULL DEFAULT NULL COMMENT 'Project / consultancy value',
    `status` ENUM('draft','submitted','verified','rejected') NOT NULL DEFAULT 'draft',
    `document_id` INT UNSIGNED NULL DEFAULT NULL,
    `verified_by` INT NULL DEFAULT NULL,
    `verified_at` DATETIME NULL DEFAULT NULL,
    `verify_remarks` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uro_doi` (`fk_branchID`, `doi`),
    KEY `idx_uro_branch` (`fk_branchID`, `status`, `published_on`),
    KEY `idx_uro_document` (`document_id`),
    CONSTRAINT `fk_uro_document` FOREIGN KEY (`document_id`) REFERENCES `uni_fac_documents` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Research outputs (U11-Q7); M13 will extend these tables. Only verified outputs count in appraisal and CAS.';

CREATE TABLE IF NOT EXISTS `uni_research_output_authors` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `output_id` INT UNSIGNED NOT NULL,
    `staff_id` INT NULL DEFAULT NULL,
    `external_name` VARCHAR(200) NULL DEFAULT NULL,
    `author_order` TINYINT UNSIGNED NOT NULL,
    `author_role` ENUM('sole','first','corresponding','co','supervisor') NOT NULL DEFAULT 'co',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uroa_order` (`output_id`, `author_order`),
    UNIQUE KEY `uk_uroa_staff` (`output_id`, `staff_id`),
    KEY `idx_uroa_staff` (`staff_id`),
    CONSTRAINT `fk_uroa_output` FOREIGN KEY (`output_id`) REFERENCES `uni_research_outputs` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_uroa_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uroa_who` CHECK ((`staff_id` IS NOT NULL OR `external_name` IS NOT NULL) AND `author_order` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Authors of a research output: university staff or external names, in order.';

CREATE TABLE IF NOT EXISTS `uni_fac_appraisal_forms` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `code` VARCHAR(30) NOT NULL,
    `version` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    `name` VARCHAR(200) NOT NULL,
    `cadre` ENUM('teaching','non_teaching','other') NOT NULL DEFAULT 'teaching',
    `method` ENUM('ugc2018','points') NOT NULL DEFAULT 'ugc2018',
    `grade_bands` JSON NULL COMMENT 'points method: list of {grade, min_points}, highest first',
    `status` ENUM('draft','active','retired') NOT NULL DEFAULT 'draft',
    `active_key` VARCHAR(40) GENERATED ALWAYS AS (IF(`status` = 'active', CONCAT(`fk_branchID`, ':', `cadre`), NULL)) STORED,
    `activated_by` INT NULL DEFAULT NULL,
    `activated_at` DATETIME NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ufaf_version` (`fk_branchID`, `code`, `version`),
    UNIQUE KEY `uk_ufaf_active` (`active_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Appraisal proformas, versioned (U11-Q6); one active per cadre; an active version cannot be edited.';

CREATE TABLE IF NOT EXISTS `uni_fac_appraisal_items` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `form_id` INT UNSIGNED NOT NULL,
    `section` ENUM('teaching','student_activities','research','other') NOT NULL,
    `code` VARCHAR(40) NOT NULL,
    `label` VARCHAR(300) NOT NULL,
    `max_points` DECIMAL(8,2) NULL DEFAULT NULL,
    `unit_points` DECIMAL(7,2) NULL DEFAULT NULL COMMENT 'research_outputs: points per output (before the joint-author share)',
    `auto_source` ENUM('none','teaching_hours','research_outputs') NOT NULL DEFAULT 'none',
    `output_kinds` VARCHAR(300) NULL DEFAULT NULL COMMENT 'research_outputs: comma list of output kinds',
    `output_levels` VARCHAR(100) NULL DEFAULT NULL COMMENT 'research_outputs: comma list of levels, empty = any',
    `evidence_required` TINYINT(1) NOT NULL DEFAULT 0,
    `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 100,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ufai_code` (`form_id`, `code`),
    CONSTRAINT `fk_ufai_form` FOREIGN KEY (`form_id`) REFERENCES `uni_fac_appraisal_forms` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Items of a proforma; research items score verified outputs automatically.';

CREATE TABLE IF NOT EXISTS `uni_fac_appraisals` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `staff_id` INT NOT NULL,
    `academic_year` CHAR(7) NOT NULL COMMENT 'e.g. 2025-26',
    `period_from` DATE NOT NULL,
    `period_to` DATE NOT NULL,
    `form_id` INT UNSIGNED NOT NULL,
    `status` ENUM('draft','in_approval','approved','rejected') NOT NULL DEFAULT 'draft',
    `self_total` DECIMAL(9,2) NOT NULL DEFAULT 0.00,
    `reviewed_total` DECIMAL(9,2) NULL DEFAULT NULL,
    `research_score` DECIMAL(9,2) NULL DEFAULT NULL,
    `grade` VARCHAR(30) NULL DEFAULT NULL,
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `submitted_at` DATETIME NULL DEFAULT NULL,
    `approved_at` DATETIME NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ufa_year` (`staff_id`, `academic_year`),
    KEY `idx_ufa_branch` (`fk_branchID`, `academic_year`, `status`),
    KEY `idx_ufa_form` (`form_id`),
    KEY `idx_ufa_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_ufa_profile` FOREIGN KEY (`staff_id`) REFERENCES `uni_fac_profiles` (`staff_id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufa_form` FOREIGN KEY (`form_id`) REFERENCES `uni_fac_appraisal_forms` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufa_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ufa_period` CHECK (`period_to` >= `period_from`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Annual appraisal per person and academic year (U11-Q6), approved through M4 uni_fac_appraisal.';

CREATE TABLE IF NOT EXISTS `uni_fac_appraisal_scores` (
    `appraisal_id` INT UNSIGNED NOT NULL,
    `item_id` INT UNSIGNED NOT NULL,
    `claimed` DECIMAL(9,2) NOT NULL DEFAULT 0.00,
    `reviewed` DECIMAL(9,2) NULL DEFAULT NULL,
    `auto_value` DECIMAL(9,2) NULL DEFAULT NULL,
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `document_id` INT UNSIGNED NULL DEFAULT NULL,
    PRIMARY KEY (`appraisal_id`, `item_id`),
    KEY `idx_ufas_item` (`item_id`),
    KEY `idx_ufas_document` (`document_id`),
    CONSTRAINT `fk_ufas_appraisal` FOREIGN KEY (`appraisal_id`) REFERENCES `uni_fac_appraisals` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ufas_item` FOREIGN KEY (`item_id`) REFERENCES `uni_fac_appraisal_items` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufas_document` FOREIGN KEY (`document_id`) REFERENCES `uni_fac_documents` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ufas_values` CHECK (`claimed` >= 0 AND (`reviewed` IS NULL OR `reviewed` >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Claimed and reviewed value per appraisal item.';

CREATE TABLE IF NOT EXISTS `uni_fac_service_events` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `staff_id` INT NOT NULL,
    `event_kind` ENUM('opening','appointment','confirmation','increment','promotion','pay_fixation','pay_revision','pay_change','designation_change','transfer','training','long_leave','leave_return','penalty','qualification','separation','rejoined','correction','other') NOT NULL,
    `effective_date` DATE NOT NULL,
    `order_no` VARCHAR(100) NULL DEFAULT NULL,
    `order_date` DATE NULL DEFAULT NULL,
    `from_level_id` INT UNSIGNED NULL DEFAULT NULL,
    `from_cell_no` TINYINT UNSIGNED NULL DEFAULT NULL,
    `from_basic` DECIMAL(12,2) NULL DEFAULT NULL,
    `to_level_id` INT UNSIGNED NULL DEFAULT NULL,
    `to_cell_no` TINYINT UNSIGNED NULL DEFAULT NULL,
    `to_basic` DECIMAL(12,2) NULL DEFAULT NULL,
    `from_designation_id` INT NULL DEFAULT NULL,
    `to_designation_id` INT NULL DEFAULT NULL,
    `from_unit_id` INT UNSIGNED NULL DEFAULT NULL,
    `to_unit_id` INT UNSIGNED NULL DEFAULT NULL,
    `training_kind` ENUM('orientation','refresher','fdp','research_methodology','mooc','other') NULL DEFAULT NULL,
    `penalty_kind` ENUM('withhold_increment','censure','recovery','other') NULL DEFAULT NULL,
    `penalty_until` DATE NULL DEFAULT NULL COMMENT 'withhold_increment: increments are withheld up to this date',
    `detail` VARCHAR(1000) NULL DEFAULT NULL,
    `corrects_event_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `pay_change_id` INT UNSIGNED NULL DEFAULT NULL,
    `special_leave_id` INT UNSIGNED NULL DEFAULT NULL,
    `cas_application_id` INT UNSIGNED NULL DEFAULT NULL,
    `document_id` INT UNSIGNED NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_ufse_staff` (`staff_id`, `effective_date`, `id`),
    KEY `idx_ufse_kind` (`fk_branchID`, `event_kind`, `effective_date`),
    KEY `idx_ufse_from_level` (`from_level_id`),
    KEY `idx_ufse_to_level` (`to_level_id`),
    KEY `idx_ufse_from_designation` (`from_designation_id`),
    KEY `idx_ufse_to_designation` (`to_designation_id`),
    KEY `idx_ufse_from_unit` (`from_unit_id`),
    KEY `idx_ufse_to_unit` (`to_unit_id`),
    KEY `idx_ufse_corrects` (`corrects_event_id`),
    KEY `idx_ufse_pay_change` (`pay_change_id`),
    KEY `idx_ufse_leave` (`special_leave_id`),
    KEY `idx_ufse_cas` (`cas_application_id`),
    KEY `idx_ufse_document` (`document_id`),
    CONSTRAINT `fk_ufse_profile` FOREIGN KEY (`staff_id`) REFERENCES `uni_fac_profiles` (`staff_id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufse_from_level` FOREIGN KEY (`from_level_id`) REFERENCES `uni_fac_pay_levels` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufse_to_level` FOREIGN KEY (`to_level_id`) REFERENCES `uni_fac_pay_levels` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufse_from_designation` FOREIGN KEY (`from_designation_id`) REFERENCES `staff_designation` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufse_to_designation` FOREIGN KEY (`to_designation_id`) REFERENCES `staff_designation` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufse_from_unit` FOREIGN KEY (`from_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufse_to_unit` FOREIGN KEY (`to_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufse_corrects` FOREIGN KEY (`corrects_event_id`) REFERENCES `uni_fac_service_events` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufse_pay_change` FOREIGN KEY (`pay_change_id`) REFERENCES `uni_fac_pay_changes` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufse_leave` FOREIGN KEY (`special_leave_id`) REFERENCES `uni_fac_special_leaves` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufse_cas` FOREIGN KEY (`cas_application_id`) REFERENCES `uni_fac_cas_applications` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufse_document` FOREIGN KEY (`document_id`) REFERENCES `uni_fac_documents` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='The service book (U11-Q3): append-only; a mistake is fixed by a correction entry pointing to it.';

DROP TRIGGER IF EXISTS `trg_ufse_no_update`;
CREATE TRIGGER `trg_ufse_no_update` BEFORE UPDATE ON `uni_fac_service_events` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_fac_service_events is append-only: rows cannot be changed';
DROP TRIGGER IF EXISTS `trg_ufse_no_delete`;
CREATE TRIGGER `trg_ufse_no_delete` BEFORE DELETE ON `uni_fac_service_events` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_fac_service_events is append-only: rows cannot be deleted';

-- @down
DROP TABLE IF EXISTS `uni_fac_service_events`;
DROP TABLE IF EXISTS `uni_fac_appraisal_scores`;
DROP TABLE IF EXISTS `uni_fac_appraisals`;
DROP TABLE IF EXISTS `uni_fac_appraisal_items`;
DROP TABLE IF EXISTS `uni_fac_appraisal_forms`;
DROP TABLE IF EXISTS `uni_research_output_authors`;
DROP TABLE IF EXISTS `uni_research_outputs`;
DROP TABLE IF EXISTS `uni_fac_special_leaves`;
DROP TABLE IF EXISTS `uni_fac_pay_changes`;
DROP TABLE IF EXISTS `uni_fac_cas_panel`;
DROP TABLE IF EXISTS `uni_fac_cas_applications`;
DROP TABLE IF EXISTS `uni_fac_cas_rules`;
DROP TABLE IF EXISTS `uni_fac_increment_runs`;
DROP TABLE IF EXISTS `uni_fac_nominees`;
DROP TABLE IF EXISTS `uni_fac_qualifications`;
DROP TABLE IF EXISTS `uni_fac_documents`;
DROP TABLE IF EXISTS `uni_fac_profiles`;
DROP TABLE IF EXISTS `uni_fac_designation_map`;
DROP TABLE IF EXISTS `uni_fac_da_rates`;
DROP TABLE IF EXISTS `uni_fac_pay_cells`;
DROP TABLE IF EXISTS `uni_fac_pay_levels`;
DROP TABLE IF EXISTS `uni_fac_settings`;
DELETE IGNORE FROM `uni_positions` WHERE `code` IN ('hr_officer', 'iqac_coordinator');
