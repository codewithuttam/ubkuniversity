-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Owner approved U8-Q1..Q11 as recommended on 2026-12-11 (docs/university/E6_U8_PhD_Scholars_Design.html).
-- On approval: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline), after 20261210_024.
-- =====================================================================================================
-- @name: University PhD scholars (U8): supervisors and quota, DRC / RAC, scholars, coursework, proposal, progress, requests, thesis, examiners, viva, award, fellowships
-- @module: ERP
-- @type: schema
-- @risk: low
-- @release: university-1.20
-- @description: Module U8 (phase E6). uni_phd_settings (per branch; U8 live, UGC limits, quotas, fees, honorarium rates, number sequences; the row is also the lock of every U8 write), uni_phd_supervisors + _supervisor_areas (recognised supervisors, staff or external), uni_phd_drcs + _drc_members (departmental research committees), uni_phd_scholars (1:1 with uni_student_academic: route, mode, department, title, dates, stage), uni_phd_supervisions (supervisor history; M4 uni_phd_supervision), uni_phd_rac_members, uni_phd_meetings + _meeting_items (DRC / RAC meetings and decisions), uni_phd_documents (files under secure/uniphd/), uni_phd_proposals (M4 uni_phd_proposal), uni_phd_progress_reports, uni_phd_requests (M4 uni_phd_request), uni_phd_seminars, uni_phd_plagiarism_checks, uni_phd_theses (versions; examiner panel M4 uni_phd_panel), uni_phd_examiners, uni_phd_panel, uni_phd_vivas, uni_phd_awards (M4 uni_phd_award), uni_phd_fellowship_schemes + _scheme_rates, uni_phd_fellowships + _fellowship_events (university-paid fellowships run as M13 engagements), uni_phd_continuations, uni_phd_contingency_claims + _contingency_lines (M4 uni_phd_contingency), uni_phd_examiner_pays (M4 uni_phd_examiner_pay), uni_phd_events (append-only; triggers block UPDATE and DELETE). Money is posted through the M5 adapter. Adds the M3 positions phd_cell and phd_coordinator. No existing table is altered. Real foreign keys everywhere; actors have no FK, as in M4.
-- @prerequisites: [{"type":"table_exists","table":"staff"},{"type":"table_exists","table":"students"},{"type":"table_exists","table":"feetype"},{"type":"table_exists","table":"admission_applications"},{"type":"table_exists","table":"uni_positions"},{"type":"table_exists","table":"uni_org_units"},{"type":"table_exists","table":"uni_workflow_instances"},{"type":"table_exists","table":"uni_programmes"},{"type":"table_exists","table":"uni_student_academic"},{"type":"table_exists","table":"univexam_results"},{"type":"table_exists","table":"uni_fin_postings"},{"type":"table_exists","table":"uni_fee_demands"},{"type":"table_exists","table":"uni_research_outputs"},{"type":"table_exists","table":"uni_rsh_agencies"},{"type":"table_exists","table":"uni_rsh_projects"},{"type":"table_exists","table":"uni_rsh_engagements"}]
-- @verify: [{"type":"table_exists","table":"uni_phd_settings"},{"type":"table_exists","table":"uni_phd_supervisors"},{"type":"table_exists","table":"uni_phd_supervisor_areas"},{"type":"table_exists","table":"uni_phd_drcs"},{"type":"table_exists","table":"uni_phd_drc_members"},{"type":"table_exists","table":"uni_phd_scholars"},{"type":"table_exists","table":"uni_phd_supervisions"},{"type":"table_exists","table":"uni_phd_rac_members"},{"type":"table_exists","table":"uni_phd_meetings"},{"type":"table_exists","table":"uni_phd_meeting_items"},{"type":"table_exists","table":"uni_phd_documents"},{"type":"table_exists","table":"uni_phd_proposals"},{"type":"table_exists","table":"uni_phd_progress_reports"},{"type":"table_exists","table":"uni_phd_requests"},{"type":"table_exists","table":"uni_phd_seminars"},{"type":"table_exists","table":"uni_phd_plagiarism_checks"},{"type":"table_exists","table":"uni_phd_theses"},{"type":"table_exists","table":"uni_phd_examiners"},{"type":"table_exists","table":"uni_phd_panel"},{"type":"table_exists","table":"uni_phd_vivas"},{"type":"table_exists","table":"uni_phd_awards"},{"type":"table_exists","table":"uni_phd_fellowship_schemes"},{"type":"table_exists","table":"uni_phd_scheme_rates"},{"type":"table_exists","table":"uni_phd_fellowships"},{"type":"table_exists","table":"uni_phd_fellowship_events"},{"type":"table_exists","table":"uni_phd_continuations"},{"type":"table_exists","table":"uni_phd_contingency_claims"},{"type":"table_exists","table":"uni_phd_contingency_lines"},{"type":"table_exists","table":"uni_phd_examiner_pays"},{"type":"table_exists","table":"uni_phd_events"},{"type":"trigger_exists","name":"trg_phev_no_update"},{"type":"trigger_exists","name":"trg_phev_no_delete"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"uni_phd_settings"},{"type":"table_not_exists","table":"uni_phd_supervisors"},{"type":"table_not_exists","table":"uni_phd_supervisor_areas"},{"type":"table_not_exists","table":"uni_phd_drcs"},{"type":"table_not_exists","table":"uni_phd_drc_members"},{"type":"table_not_exists","table":"uni_phd_scholars"},{"type":"table_not_exists","table":"uni_phd_supervisions"},{"type":"table_not_exists","table":"uni_phd_rac_members"},{"type":"table_not_exists","table":"uni_phd_meetings"},{"type":"table_not_exists","table":"uni_phd_meeting_items"},{"type":"table_not_exists","table":"uni_phd_documents"},{"type":"table_not_exists","table":"uni_phd_proposals"},{"type":"table_not_exists","table":"uni_phd_progress_reports"},{"type":"table_not_exists","table":"uni_phd_requests"},{"type":"table_not_exists","table":"uni_phd_seminars"},{"type":"table_not_exists","table":"uni_phd_plagiarism_checks"},{"type":"table_not_exists","table":"uni_phd_theses"},{"type":"table_not_exists","table":"uni_phd_examiners"},{"type":"table_not_exists","table":"uni_phd_panel"},{"type":"table_not_exists","table":"uni_phd_vivas"},{"type":"table_not_exists","table":"uni_phd_awards"},{"type":"table_not_exists","table":"uni_phd_fellowship_schemes"},{"type":"table_not_exists","table":"uni_phd_scheme_rates"},{"type":"table_not_exists","table":"uni_phd_fellowships"},{"type":"table_not_exists","table":"uni_phd_fellowship_events"},{"type":"table_not_exists","table":"uni_phd_continuations"},{"type":"table_not_exists","table":"uni_phd_contingency_claims"},{"type":"table_not_exists","table":"uni_phd_contingency_lines"},{"type":"table_not_exists","table":"uni_phd_examiner_pays"},{"type":"table_not_exists","table":"uni_phd_events"}]
-- @recovery: Safe to retry in full: only CREATE TABLE IF NOT EXISTS, INSERT IGNORE, and each trigger is dropped (IF EXISTS) before it is created; no existing table is altered. errno 150 means staff / students / feetype are not INT InnoDB or admission_applications is not INT UNSIGNED InnoDB (checked on 2026-12-11 in the university tenant), or 002 / 004 / 005 / 007 / 011 / 013 / 021 / 022 / 024 has not run. Rollback drops the thirty U8 tables and removes the phd_cell and phd_coordinator positions; vouchers posted for contingency and examiner payments stay as plain vouchers, M13 engagements made for fellowships stay as M13 engagements, U11a phd_guided outputs made on award stay as ordinary outputs, U3 status changes and U7 thesis-fee demands stay, files under secure/uniphd/ are not deleted. To clean test rows from uni_phd_events an operator must drop trg_phev_no_update / trg_phev_no_delete by hand and recreate them afterwards. Roll back 025 before 024.
-- @up
INSERT IGNORE INTO `uni_positions` (`code`, `name`, `name_hi`, `level`, `is_system`, `sort_order`) VALUES
    ('phd_cell', 'PhD Section', 'पीएच.डी. अनुभाग', 'university', 1, 69),
    ('phd_coordinator', 'PhD Coordinator (DRC Convener)', 'पीएच.डी. समन्वयक', 'department', 1, 70);

CREATE TABLE IF NOT EXISTS `uni_phd_settings` (
    `fk_branchID` INT NOT NULL,
    `is_live` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'U8 on: U11a self entry of phd_guided stops; U3 status changes of PhD scholars go through U8',
    `quota_professor` TINYINT UNSIGNED NOT NULL DEFAULT 8 COMMENT 'UGC 2022: scholars per Professor (main supervisor)',
    `quota_associate` TINYINT UNSIGNED NOT NULL DEFAULT 6,
    `quota_assistant` TINYINT UNSIGNED NOT NULL DEFAULT 4,
    `min_years` TINYINT UNSIGNED NOT NULL DEFAULT 3 COMMENT 'From admission to the earliest thesis submission',
    `max_years` TINYINT UNSIGNED NOT NULL DEFAULT 6,
    `extension_years` TINYINT UNSIGNED NOT NULL DEFAULT 2 COMMENT 'Most extension by re-registration',
    `extra_years` TINYINT UNSIGNED NOT NULL DEFAULT 2 COMMENT 'Women and PwD (above 40%) scholars',
    `leave_days_max` SMALLINT UNSIGNED NOT NULL DEFAULT 240 COMMENT 'Maternity / child-care leave in the whole PhD; moves the maximum date',
    `coursework_semesters` TINYINT UNSIGNED NOT NULL DEFAULT 2 COMMENT 'Coursework must be cleared within these semesters, else flagged',
    `coursework_min_pct` DECIMAL(5,2) NOT NULL DEFAULT 55.00,
    `coursework_min_cgpa` DECIMAL(4,2) NOT NULL DEFAULT 5.50,
    `progress_months` TINYINT UNSIGNED NOT NULL DEFAULT 6,
    `rac_min_others` TINYINT UNSIGNED NOT NULL DEFAULT 2 COMMENT 'RAC members besides the supervisors',
    `plagiarism_max_pct` DECIMAL(5,2) NOT NULL DEFAULT 10.00 COMMENT 'UGC 2018 level 0',
    `plagiarism_valid_months` TINYINT UNSIGNED NOT NULL DEFAULT 6,
    `panel_min_suggested` TINYINT UNSIGNED NOT NULL DEFAULT 6,
    `examiners_min` TINYINT UNSIGNED NOT NULL DEFAULT 2 COMMENT 'External examiners appointed per thesis',
    `foreign_examiner_required` TINYINT(1) NOT NULL DEFAULT 0,
    `report_days` SMALLINT UNSIGNED NOT NULL DEFAULT 60 COMMENT 'Days an examiner has for the report',
    `co_supervisor_age` TINYINT UNSIGNED NOT NULL DEFAULT 70 COMMENT 'A retired supervisor may continue as co-supervisor up to this age',
    `shodhganga_days` SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    `thesis_fee` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Raised as a U7 manual demand on thesis submission; 0 = none',
    `thesis_feetype_id` INT NULL DEFAULT NULL,
    `honorarium_thesis` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `honorarium_viva` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `tds_threshold` DECIMAL(20,2) NOT NULL DEFAULT 30000.00 COMMENT 'Section 194J: TDS when the year''s payments to the examiner exceed this',
    `tds_pct` DECIMAL(5,2) NOT NULL DEFAULT 10.00,
    `continuation_interval` ENUM('monthly','quarterly') NOT NULL DEFAULT 'monthly',
    `scholar_prefix` VARCHAR(10) NOT NULL DEFAULT 'PHD',
    `next_scholar_no` INT UNSIGNED NOT NULL DEFAULT 1,
    `notification_prefix` VARCHAR(10) NOT NULL DEFAULT 'PHDN',
    `next_notification_no` INT UNSIGNED NOT NULL DEFAULT 1,
    `certificate_prefix` VARCHAR(10) NOT NULL DEFAULT 'PHDC',
    `next_certificate_no` INT UNSIGNED NOT NULL DEFAULT 1,
    `continuation_prefix` VARCHAR(10) NOT NULL DEFAULT 'FCC',
    `next_continuation_no` INT UNSIGNED NOT NULL DEFAULT 1,
    `claim_prefix` VARCHAR(10) NOT NULL DEFAULT 'PCC',
    `next_claim_no` INT UNSIGNED NOT NULL DEFAULT 1,
    `pay_prefix` VARCHAR(10) NOT NULL DEFAULT 'PEP',
    `next_pay_no` INT UNSIGNED NOT NULL DEFAULT 1,
    `live_by` INT NULL DEFAULT NULL,
    `live_at` DATETIME NULL DEFAULT NULL,
    `updated_by` INT NULL DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`fk_branchID`),
    KEY `idx_phset_feetype` (`thesis_feetype_id`),
    CONSTRAINT `fk_phset_feetype` FOREIGN KEY (`thesis_feetype_id`) REFERENCES `feetype` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_phset_years` CHECK (`min_years` BETWEEN 1 AND 10 AND `max_years` BETWEEN `min_years` AND 15 AND `extension_years` <= 5 AND `extra_years` <= 5),
    CONSTRAINT `chk_phset_quota` CHECK (`quota_professor` BETWEEN 1 AND 30 AND `quota_associate` BETWEEN 1 AND 30 AND `quota_assistant` BETWEEN 1 AND 30),
    CONSTRAINT `chk_phset_pct` CHECK (`coursework_min_pct` BETWEEN 0 AND 100 AND `coursework_min_cgpa` BETWEEN 0 AND 10 AND `plagiarism_max_pct` BETWEEN 0 AND 100 AND `tds_pct` BETWEEN 0 AND 100),
    CONSTRAINT `chk_phset_limits` CHECK (`coursework_semesters` BETWEEN 1 AND 6 AND `progress_months` BETWEEN 1 AND 12 AND `plagiarism_valid_months` BETWEEN 1 AND 36
        AND `examiners_min` BETWEEN 1 AND 5 AND `panel_min_suggested` >= `examiners_min` AND `report_days` BETWEEN 7 AND 365 AND `rac_min_others` <= 6 AND `leave_days_max` <= 730),
    CONSTRAINT `chk_phset_money` CHECK (`thesis_fee` >= 0 AND `honorarium_thesis` >= 0 AND `honorarium_viva` >= 0 AND `tds_threshold` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='U8 settings per branch. Every U8 write locks this row first.';

CREATE TABLE IF NOT EXISTS `uni_phd_supervisors` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `kind` ENUM('staff','external') NOT NULL COMMENT 'External: co-supervisor from another institution',
    `staff_id` INT NULL DEFAULT NULL,
    `name` VARCHAR(150) NULL DEFAULT NULL COMMENT 'External only',
    `designation` VARCHAR(100) NULL DEFAULT NULL,
    `institution` VARCHAR(200) NULL DEFAULT NULL,
    `email` VARCHAR(150) NULL DEFAULT NULL,
    `org_unit_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Department of a staff supervisor',
    `recognised_on` DATE NOT NULL,
    `recognition_ref` VARCHAR(100) NULL DEFAULT NULL COMMENT 'DRC decision / order number',
    `rank_override` ENUM('professor','associate','assistant') NULL DEFAULT NULL COMMENT 'Else from U11a academic_stage',
    `quota_override` TINYINT UNSIGNED NULL DEFAULT NULL,
    `override_reason` VARCHAR(300) NULL DEFAULT NULL,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `inactive_reason` VARCHAR(300) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_phsup_staff` (`fk_branchID`, `staff_id`),
    KEY `idx_phsup_staff` (`staff_id`),
    KEY `idx_phsup_unit` (`org_unit_id`),
    CONSTRAINT `fk_phsup_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phsup_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_phsup_kind` CHECK ((`kind` = 'staff' AND `staff_id` IS NOT NULL) OR (`kind` = 'external' AND `staff_id` IS NULL AND `name` IS NOT NULL)),
    CONSTRAINT `chk_phsup_override` CHECK ((`rank_override` IS NULL AND `quota_override` IS NULL) OR `override_reason` IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Recognised PhD supervisors (U8-Q4).';

CREATE TABLE IF NOT EXISTS `uni_phd_supervisor_areas` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `supervisor_id` INT UNSIGNED NOT NULL,
    `area` VARCHAR(200) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_phsa_area` (`supervisor_id`, `area`),
    CONSTRAINT `fk_phsa_supervisor` FOREIGN KEY (`supervisor_id`) REFERENCES `uni_phd_supervisors` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Research areas of a supervisor (vacancy notice).';

CREATE TABLE IF NOT EXISTS `uni_phd_drcs` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `org_unit_id` INT UNSIGNED NOT NULL,
    `constituted_on` DATE NOT NULL,
    `ref_no` VARCHAR(100) NULL DEFAULT NULL,
    `valid_until` DATE NULL DEFAULT NULL,
    `status` ENUM('active','dissolved') NOT NULL DEFAULT 'active',
    `active_unit` INT UNSIGNED GENERATED ALWAYS AS (IF(`status` = 'active', `org_unit_id`, NULL)) STORED COMMENT 'One active DRC per department',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_phdrc_active` (`active_unit`),
    KEY `idx_phdrc_unit` (`org_unit_id`),
    CONSTRAINT `fk_phdrc_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_phdrc_dates` CHECK (`valid_until` IS NULL OR `valid_until` >= `constituted_on`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Departmental Research Committees (U8-Q5).';

CREATE TABLE IF NOT EXISTS `uni_phd_drc_members` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `drc_id` INT UNSIGNED NOT NULL,
    `role` ENUM('convener','member','external') NOT NULL,
    `staff_id` INT NULL DEFAULT NULL,
    `external_name` VARCHAR(150) NULL DEFAULT NULL,
    `external_institution` VARCHAR(200) NULL DEFAULT NULL,
    `from_date` DATE NOT NULL,
    `to_date` DATE NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_phdm_drc` (`drc_id`),
    KEY `idx_phdm_staff` (`staff_id`),
    CONSTRAINT `fk_phdm_drc` FOREIGN KEY (`drc_id`) REFERENCES `uni_phd_drcs` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_phdm_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_phdm_person` CHECK ((`staff_id` IS NOT NULL) <> (`external_name` IS NOT NULL) AND (`role` <> 'convener' OR `staff_id` IS NOT NULL)),
    CONSTRAINT `chk_phdm_dates` CHECK (`to_date` IS NULL OR `to_date` >= `from_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='DRC members with dates.';

CREATE TABLE IF NOT EXISTS `uni_phd_scholars` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `student_academic_id` INT UNSIGNED NOT NULL,
    `student_id` INT NOT NULL,
    `scholar_no` VARCHAR(30) NOT NULL,
    `programme_id` INT UNSIGNED NOT NULL,
    `org_unit_id` INT UNSIGNED NOT NULL COMMENT 'Department',
    `admission_application_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Online Admission application, when linked',
    `route` ENUM('net_jrf','entrance','other') NOT NULL,
    `route_note` VARCHAR(300) NULL DEFAULT NULL,
    `mode` ENUM('full_time','part_time') NOT NULL DEFAULT 'full_time',
    `employer` VARCHAR(200) NULL DEFAULT NULL COMMENT 'Part-time: employer that gave the NOC',
    `research_area` VARCHAR(200) NULL DEFAULT NULL,
    `title` VARCHAR(500) NULL DEFAULT NULL,
    `title_approved_on` DATE NULL DEFAULT NULL,
    `admission_date` DATE NOT NULL,
    `registration_date` DATE NULL DEFAULT NULL COMMENT 'Set when the research proposal is approved',
    `coursework_cleared_on` DATE NULL DEFAULT NULL,
    `coursework_basis` ENUM('result','exemption') NULL DEFAULT NULL,
    `coursework_result_id` INT UNSIGNED NULL DEFAULT NULL,
    `coursework_note` VARCHAR(300) NULL DEFAULT NULL,
    `extra_basis` ENUM('none','woman','pwd') NOT NULL DEFAULT 'none' COMMENT 'Extra years (U8-Q7)',
    `leave_days` SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Approved maternity / child-care leave',
    `extension_months` SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Approved extensions',
    `min_date` DATE NOT NULL,
    `max_date` DATE NOT NULL,
    `stage` ENUM('coursework','proposal','research','pre_submission','submitted','under_evaluation','viva','awarded','withdrawn','cancelled') NOT NULL DEFAULT 'coursework',
    `stage_date` DATE NOT NULL,
    `flagged` TINYINT(1) NOT NULL DEFAULT 0,
    `flag_reason` VARCHAR(300) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_phsc_academic` (`student_academic_id`),
    UNIQUE KEY `uk_phsc_no` (`fk_branchID`, `scholar_no`),
    KEY `idx_phsc_student` (`student_id`),
    KEY `idx_phsc_programme` (`programme_id`),
    KEY `idx_phsc_unit` (`org_unit_id`, `stage`),
    KEY `idx_phsc_application` (`admission_application_id`),
    KEY `idx_phsc_result` (`coursework_result_id`),
    CONSTRAINT `fk_phsc_academic` FOREIGN KEY (`student_academic_id`) REFERENCES `uni_student_academic` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phsc_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phsc_programme` FOREIGN KEY (`programme_id`) REFERENCES `uni_programmes` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phsc_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phsc_application` FOREIGN KEY (`admission_application_id`) REFERENCES `admission_applications` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phsc_result` FOREIGN KEY (`coursework_result_id`) REFERENCES `univexam_results` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_phsc_dates` CHECK (`max_date` >= `min_date` AND `min_date` > `admission_date`),
    CONSTRAINT `chk_phsc_coursework` CHECK ((`coursework_cleared_on` IS NULL) = (`coursework_basis` IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='PhD scholar (U8-Q3), 1:1 with the U3 academic record.';

CREATE TABLE IF NOT EXISTS `uni_phd_supervisions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `scholar_id` INT UNSIGNED NOT NULL,
    `supervisor_id` INT UNSIGNED NOT NULL,
    `role` ENUM('supervisor','co_supervisor') NOT NULL,
    `from_date` DATE NOT NULL,
    `to_date` DATE NULL DEFAULT NULL,
    `status` ENUM('draft','in_approval','active','ended','rejected','cancelled') NOT NULL DEFAULT 'draft',
    `previous_becomes_co` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Change of main supervisor: the previous one continues as co-supervisor',
    `reason` VARCHAR(500) NULL DEFAULT NULL,
    `end_reason` VARCHAR(300) NULL DEFAULT NULL,
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_phsv_scholar` (`scholar_id`, `status`),
    KEY `idx_phsv_supervisor` (`supervisor_id`, `role`, `status`),
    KEY `idx_phsv_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_phsv_scholar` FOREIGN KEY (`scholar_id`) REFERENCES `uni_phd_scholars` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phsv_supervisor` FOREIGN KEY (`supervisor_id`) REFERENCES `uni_phd_supervisors` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phsv_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_phsv_dates` CHECK (`to_date` IS NULL OR `to_date` >= `from_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Supervisor and co-supervisor history (U8-Q4); M4 uni_phd_supervision.';

CREATE TABLE IF NOT EXISTS `uni_phd_rac_members` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `scholar_id` INT UNSIGNED NOT NULL,
    `role` ENUM('chair','member','external') NOT NULL COMMENT 'The supervisors are members through uni_phd_supervisions',
    `staff_id` INT NULL DEFAULT NULL,
    `external_name` VARCHAR(150) NULL DEFAULT NULL,
    `external_institution` VARCHAR(200) NULL DEFAULT NULL,
    `from_date` DATE NOT NULL,
    `to_date` DATE NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_phrac_scholar` (`scholar_id`),
    KEY `idx_phrac_staff` (`staff_id`),
    CONSTRAINT `fk_phrac_scholar` FOREIGN KEY (`scholar_id`) REFERENCES `uni_phd_scholars` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phrac_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_phrac_person` CHECK ((`staff_id` IS NOT NULL) <> (`external_name` IS NOT NULL)),
    CONSTRAINT `chk_phrac_dates` CHECK (`to_date` IS NULL OR `to_date` >= `from_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Research Advisory Committee of a scholar (U8-Q5), with history.';

CREATE TABLE IF NOT EXISTS `uni_phd_meetings` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `body` ENUM('drc','rac') NOT NULL,
    `drc_id` INT UNSIGNED NULL DEFAULT NULL,
    `scholar_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'RAC meetings: the scholar',
    `meeting_date` DATE NOT NULL,
    `mode` ENUM('in_person','online','hybrid') NOT NULL DEFAULT 'in_person',
    `present` VARCHAR(1000) NULL DEFAULT NULL COMMENT 'Members present',
    `remarks` VARCHAR(1000) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_phmt_drc` (`drc_id`, `meeting_date`),
    KEY `idx_phmt_scholar` (`scholar_id`, `meeting_date`),
    CONSTRAINT `fk_phmt_drc` FOREIGN KEY (`drc_id`) REFERENCES `uni_phd_drcs` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phmt_scholar` FOREIGN KEY (`scholar_id`) REFERENCES `uni_phd_scholars` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_phmt_body` CHECK ((`body` = 'drc' AND `drc_id` IS NOT NULL AND `scholar_id` IS NULL) OR (`body` = 'rac' AND `scholar_id` IS NOT NULL AND `drc_id` IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='DRC / RAC meetings (U8-Q5); full agendas belong to M15 later.';

CREATE TABLE IF NOT EXISTS `uni_phd_meeting_items` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `meeting_id` INT UNSIGNED NOT NULL,
    `subject` ENUM('supervisor_recognition','supervisor_allocation','proposal','progress','request','pre_submission','coursework_exemption','cancellation','other') NOT NULL,
    `scholar_id` INT UNSIGNED NULL DEFAULT NULL,
    `supervisor_id` INT UNSIGNED NULL DEFAULT NULL,
    `decision` VARCHAR(1000) NOT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_phmi_meeting` (`meeting_id`),
    KEY `idx_phmi_scholar` (`scholar_id`),
    KEY `idx_phmi_supervisor` (`supervisor_id`),
    CONSTRAINT `fk_phmi_meeting` FOREIGN KEY (`meeting_id`) REFERENCES `uni_phd_meetings` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_phmi_scholar` FOREIGN KEY (`scholar_id`) REFERENCES `uni_phd_scholars` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phmi_supervisor` FOREIGN KEY (`supervisor_id`) REFERENCES `uni_phd_supervisors` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Decision of a meeting about a scholar or supervisor.';

CREATE TABLE IF NOT EXISTS `uni_phd_documents` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `scholar_id` INT UNSIGNED NULL DEFAULT NULL,
    `meeting_id` INT UNSIGNED NULL DEFAULT NULL,
    `supervisor_id` INT UNSIGNED NULL DEFAULT NULL,
    `doc_kind` VARCHAR(40) NOT NULL COMMENT 'noc, synopsis, progress_report, thesis, abstract, supervisor_certificate, plagiarism_report, examiner_report, minutes, award_letter, bill, other ...',
    `confidential` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Examiner reports: never shown to the scholar or supervisor (U8-Q1)',
    `title` VARCHAR(200) NULL DEFAULT NULL,
    `file_name` VARCHAR(200) NOT NULL,
    `file_path` VARCHAR(200) NOT NULL COMMENT 'Relative to secure/uniphd/',
    `mime` VARCHAR(100) NOT NULL,
    `size_bytes` INT UNSIGNED NOT NULL,
    `sha256` CHAR(64) NOT NULL,
    `uploaded_by` INT NOT NULL,
    `uploaded_by_type` ENUM('admin','staff','student') NOT NULL,
    `uploaded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_phdc_path` (`file_path`),
    KEY `idx_phdc_scholar` (`scholar_id`),
    KEY `idx_phdc_meeting` (`meeting_id`),
    KEY `idx_phdc_supervisor` (`supervisor_id`),
    CONSTRAINT `fk_phdc_scholar` FOREIGN KEY (`scholar_id`) REFERENCES `uni_phd_scholars` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phdc_meeting` FOREIGN KEY (`meeting_id`) REFERENCES `uni_phd_meetings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phdc_supervisor` FOREIGN KEY (`supervisor_id`) REFERENCES `uni_phd_supervisors` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_phdc_owner` CHECK ((`scholar_id` IS NOT NULL) + (`meeting_id` IS NOT NULL) + (`supervisor_id` IS NOT NULL) = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='U8 files (exactly one owner); never served directly.';

CREATE TABLE IF NOT EXISTS `uni_phd_proposals` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `scholar_id` INT UNSIGNED NOT NULL,
    `version` SMALLINT UNSIGNED NOT NULL,
    `title` VARCHAR(500) NOT NULL,
    `abstract` TEXT NULL,
    `synopsis_document_id` INT UNSIGNED NULL DEFAULT NULL,
    `status` ENUM('draft','submitted','in_approval','approved','rejected','withdrawn') NOT NULL DEFAULT 'draft' COMMENT 'submitted = with the supervisor, who forwards it into M4',
    `rac_meeting_id` INT UNSIGNED NULL DEFAULT NULL,
    `drc_meeting_id` INT UNSIGNED NULL DEFAULT NULL,
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `decided_on` DATE NULL DEFAULT NULL,
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_by_type` ENUM('admin','staff','student') NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_phpr_version` (`scholar_id`, `version`),
    KEY `idx_phpr_document` (`synopsis_document_id`),
    KEY `idx_phpr_rac` (`rac_meeting_id`),
    KEY `idx_phpr_drc` (`drc_meeting_id`),
    KEY `idx_phpr_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_phpr_scholar` FOREIGN KEY (`scholar_id`) REFERENCES `uni_phd_scholars` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phpr_document` FOREIGN KEY (`synopsis_document_id`) REFERENCES `uni_phd_documents` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phpr_rac` FOREIGN KEY (`rac_meeting_id`) REFERENCES `uni_phd_meetings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phpr_drc` FOREIGN KEY (`drc_meeting_id`) REFERENCES `uni_phd_meetings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phpr_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Research proposal / synopsis (U8-Q6); M4 uni_phd_proposal.';

CREATE TABLE IF NOT EXISTS `uni_phd_progress_reports` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `scholar_id` INT UNSIGNED NOT NULL,
    `period_from` DATE NOT NULL,
    `period_to` DATE NOT NULL,
    `report_text` TEXT NULL,
    `document_id` INT UNSIGNED NULL DEFAULT NULL,
    `status` ENUM('draft','submitted','reviewed','rated') NOT NULL DEFAULT 'draft',
    `submitted_at` DATETIME NULL DEFAULT NULL,
    `supervisor_remarks` VARCHAR(1000) NULL DEFAULT NULL,
    `reviewed_by` INT NULL DEFAULT NULL,
    `reviewed_at` DATETIME NULL DEFAULT NULL,
    `rac_meeting_id` INT UNSIGNED NULL DEFAULT NULL,
    `rating` ENUM('satisfactory','not_satisfactory') NULL DEFAULT NULL,
    `recommendation` ENUM('continue','upgrade_fellowship','warning','cancellation') NULL DEFAULT NULL,
    `rated_by` INT NULL DEFAULT NULL,
    `rated_at` DATETIME NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_by_type` ENUM('admin','staff','student') NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_phpg_period` (`scholar_id`, `period_from`),
    KEY `idx_phpg_document` (`document_id`),
    KEY `idx_phpg_rac` (`rac_meeting_id`),
    CONSTRAINT `fk_phpg_scholar` FOREIGN KEY (`scholar_id`) REFERENCES `uni_phd_scholars` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phpg_document` FOREIGN KEY (`document_id`) REFERENCES `uni_phd_documents` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phpg_rac` FOREIGN KEY (`rac_meeting_id`) REFERENCES `uni_phd_meetings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_phpg_period` CHECK (`period_to` >= `period_from`),
    CONSTRAINT `chk_phpg_rating` CHECK ((`status` = 'rated') = (`rating` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Six-monthly progress report: scholar, supervisor, RAC rating (U8-Q7).';

CREATE TABLE IF NOT EXISTS `uni_phd_requests` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `scholar_id` INT UNSIGNED NOT NULL,
    `kind` ENUM('extension','maternity_leave','child_care_leave','medical_leave','other_leave','mode_change','title_change','withdrawal','cancellation') NOT NULL,
    `from_date` DATE NULL DEFAULT NULL,
    `to_date` DATE NULL DEFAULT NULL,
    `months` TINYINT UNSIGNED NULL DEFAULT NULL COMMENT 'Extension',
    `new_mode` ENUM('full_time','part_time') NULL DEFAULT NULL,
    `employer` VARCHAR(200) NULL DEFAULT NULL,
    `new_title` VARCHAR(500) NULL DEFAULT NULL,
    `reason` VARCHAR(1000) NOT NULL,
    `document_id` INT UNSIGNED NULL DEFAULT NULL,
    `status` ENUM('draft','submitted','in_approval','approved','rejected','cancelled') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `applied_effect` VARCHAR(300) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_by_type` ENUM('admin','staff','student') NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_phrq_scholar` (`scholar_id`, `kind`, `status`),
    KEY `idx_phrq_document` (`document_id`),
    KEY `idx_phrq_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_phrq_scholar` FOREIGN KEY (`scholar_id`) REFERENCES `uni_phd_scholars` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phrq_document` FOREIGN KEY (`document_id`) REFERENCES `uni_phd_documents` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phrq_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_phrq_dates` CHECK (`to_date` IS NULL OR (`from_date` IS NOT NULL AND `to_date` >= `from_date`)),
    CONSTRAINT `chk_phrq_kind` CHECK ((`kind` <> 'extension' OR `months` BETWEEN 1 AND 60) AND (`kind` <> 'mode_change' OR `new_mode` IS NOT NULL)
        AND (`kind` <> 'title_change' OR `new_title` IS NOT NULL) AND (`kind` NOT LIKE '%leave' OR `to_date` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Extension, leave, mode / title change, withdrawal, cancellation (U8-Q7); M4 uni_phd_request.';

CREATE TABLE IF NOT EXISTS `uni_phd_seminars` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `scholar_id` INT UNSIGNED NOT NULL,
    `seminar_date` DATE NOT NULL,
    `venue` VARCHAR(200) NULL DEFAULT NULL,
    `attendees` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `outcome` ENUM('go_ahead','revise') NOT NULL,
    `rac_meeting_id` INT UNSIGNED NULL DEFAULT NULL,
    `document_id` INT UNSIGNED NULL DEFAULT NULL,
    `remarks` VARCHAR(1000) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_phsm_scholar` (`scholar_id`, `seminar_date`),
    KEY `idx_phsm_rac` (`rac_meeting_id`),
    KEY `idx_phsm_document` (`document_id`),
    CONSTRAINT `fk_phsm_scholar` FOREIGN KEY (`scholar_id`) REFERENCES `uni_phd_scholars` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phsm_rac` FOREIGN KEY (`rac_meeting_id`) REFERENCES `uni_phd_meetings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phsm_document` FOREIGN KEY (`document_id`) REFERENCES `uni_phd_documents` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Pre-submission seminar (U8-Q8).';

CREATE TABLE IF NOT EXISTS `uni_phd_plagiarism_checks` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `scholar_id` INT UNSIGNED NOT NULL,
    `subject` ENUM('synopsis','thesis') NOT NULL,
    `tool` VARCHAR(60) NOT NULL,
    `checked_on` DATE NOT NULL,
    `similarity_pct` DECIMAL(5,2) NOT NULL COMMENT 'After excluding common knowledge, quotations and references',
    `level` TINYINT UNSIGNED NOT NULL COMMENT 'UGC 2018: 0 up to the limit (10%), 1 up to 40%, 2 up to 60%, 3 above',
    `document_id` INT UNSIGNED NULL DEFAULT NULL,
    `action_taken` VARCHAR(500) NULL DEFAULT NULL,
    `checked_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_phpl_scholar` (`scholar_id`, `subject`, `checked_on`),
    KEY `idx_phpl_document` (`document_id`),
    CONSTRAINT `fk_phpl_scholar` FOREIGN KEY (`scholar_id`) REFERENCES `uni_phd_scholars` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phpl_document` FOREIGN KEY (`document_id`) REFERENCES `uni_phd_documents` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_phpl_values` CHECK (`similarity_pct` BETWEEN 0 AND 100 AND `level` <= 3 AND (`level` = 0 OR `action_taken` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Plagiarism check results (U8-Q8); no live tool integration.';

CREATE TABLE IF NOT EXISTS `uni_phd_theses` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `scholar_id` INT UNSIGNED NOT NULL,
    `version` SMALLINT UNSIGNED NOT NULL,
    `title` VARCHAR(500) NOT NULL,
    `submitted_on` DATE NOT NULL,
    `thesis_document_id` INT UNSIGNED NOT NULL,
    `abstract_document_id` INT UNSIGNED NULL DEFAULT NULL,
    `certificate_document_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Supervisor certificate',
    `plagiarism_check_id` INT UNSIGNED NOT NULL,
    `fee_demand_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'U7 manual demand of the thesis fee',
    `no_dues_on` DATE NULL DEFAULT NULL,
    `no_dues_by` INT NULL DEFAULT NULL,
    `status` ENUM('submitted','accepted','under_evaluation','revise','evaluated','viva_done','awarded','returned','rejected') NOT NULL DEFAULT 'submitted',
    `panel_status` ENUM('none','suggested','in_approval','approved') NOT NULL DEFAULT 'none',
    `panel_workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `accepted_by` INT NULL DEFAULT NULL,
    `accepted_at` DATETIME NULL DEFAULT NULL,
    `return_reason` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_by_type` ENUM('admin','staff','student') NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_phth_version` (`scholar_id`, `version`),
    KEY `idx_phth_thesis_doc` (`thesis_document_id`),
    KEY `idx_phth_abstract_doc` (`abstract_document_id`),
    KEY `idx_phth_certificate_doc` (`certificate_document_id`),
    KEY `idx_phth_check` (`plagiarism_check_id`),
    KEY `idx_phth_demand` (`fee_demand_id`),
    KEY `idx_phth_workflow` (`panel_workflow_instance_id`),
    CONSTRAINT `fk_phth_scholar` FOREIGN KEY (`scholar_id`) REFERENCES `uni_phd_scholars` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phth_thesis_doc` FOREIGN KEY (`thesis_document_id`) REFERENCES `uni_phd_documents` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phth_abstract_doc` FOREIGN KEY (`abstract_document_id`) REFERENCES `uni_phd_documents` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phth_certificate_doc` FOREIGN KEY (`certificate_document_id`) REFERENCES `uni_phd_documents` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phth_check` FOREIGN KEY (`plagiarism_check_id`) REFERENCES `uni_phd_plagiarism_checks` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phth_demand` FOREIGN KEY (`fee_demand_id`) REFERENCES `uni_fee_demands` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phth_workflow` FOREIGN KEY (`panel_workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Thesis submissions, every version kept (U8-Q8); examiner panel M4 uni_phd_panel.';

CREATE TABLE IF NOT EXISTS `uni_phd_examiners` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `designation` VARCHAR(100) NULL DEFAULT NULL,
    `institution` VARCHAR(200) NOT NULL,
    `country` VARCHAR(60) NOT NULL DEFAULT 'India',
    `is_foreign` TINYINT(1) NOT NULL DEFAULT 0,
    `email` VARCHAR(150) NOT NULL,
    `mobile` VARCHAR(20) NULL DEFAULT NULL,
    `area` VARCHAR(200) NULL DEFAULT NULL,
    `pan` VARCHAR(10) NULL DEFAULT NULL,
    `bank_account` VARCHAR(30) NULL DEFAULT NULL,
    `ifsc` VARCHAR(11) NULL DEFAULT NULL,
    `bank_name` VARCHAR(100) NULL DEFAULT NULL,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_phex_email` (`fk_branchID`, `email`),
    CONSTRAINT `chk_phex_pan` CHECK (`pan` IS NULL OR `pan` REGEXP '^[A-Z]{5}[0-9]{4}[A-Z]$'),
    CONSTRAINT `chk_phex_ifsc` CHECK (`ifsc` IS NULL OR `ifsc` REGEXP '^[A-Z]{4}0[A-Z0-9]{6}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Thesis examiners (external); confidential (U8-Q1).';

CREATE TABLE IF NOT EXISTS `uni_phd_panel` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `thesis_id` INT UNSIGNED NOT NULL,
    `examiner_id` INT UNSIGNED NOT NULL,
    `role` ENUM('suggested','appointed','reserve','dropped') NOT NULL DEFAULT 'suggested',
    `preference` TINYINT UNSIGNED NULL DEFAULT NULL COMMENT 'Order among the appointed / reserve examiners',
    `suggested_by` INT NOT NULL,
    `sent_on` DATE NULL DEFAULT NULL,
    `due_on` DATE NULL DEFAULT NULL,
    `report_received_on` DATE NULL DEFAULT NULL,
    `recommendation` ENUM('accept','minor_changes','revise_resubmit','reject') NULL DEFAULT NULL,
    `report_document_id` INT UNSIGNED NULL DEFAULT NULL,
    `dropped_reason` VARCHAR(300) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_phpn_examiner` (`thesis_id`, `examiner_id`),
    KEY `idx_phpn_examiner` (`examiner_id`),
    KEY `idx_phpn_document` (`report_document_id`),
    CONSTRAINT `fk_phpn_thesis` FOREIGN KEY (`thesis_id`) REFERENCES `uni_phd_theses` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phpn_examiner` FOREIGN KEY (`examiner_id`) REFERENCES `uni_phd_examiners` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phpn_document` FOREIGN KEY (`report_document_id`) REFERENCES `uni_phd_documents` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_phpn_report` CHECK ((`recommendation` IS NULL) = (`report_received_on` IS NULL) AND (`report_received_on` IS NULL OR `role` = 'appointed'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Examiner panel of a thesis and the reports (U8-Q9); confidential.';

CREATE TABLE IF NOT EXISTS `uni_phd_vivas` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `thesis_id` INT UNSIGNED NOT NULL,
    `viva_date` DATE NOT NULL,
    `mode` ENUM('in_person','online','hybrid') NOT NULL DEFAULT 'in_person',
    `venue` VARCHAR(200) NULL DEFAULT NULL,
    `external_examiner_id` INT UNSIGNED NOT NULL,
    `board` VARCHAR(1000) NULL DEFAULT NULL COMMENT 'Other board members',
    `outcome` ENUM('scheduled','passed','not_passed','postponed') NOT NULL DEFAULT 'scheduled',
    `minutes_document_id` INT UNSIGNED NULL DEFAULT NULL,
    `remarks` VARCHAR(1000) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_phvv_thesis` (`thesis_id`),
    KEY `idx_phvv_examiner` (`external_examiner_id`),
    KEY `idx_phvv_document` (`minutes_document_id`),
    CONSTRAINT `fk_phvv_thesis` FOREIGN KEY (`thesis_id`) REFERENCES `uni_phd_theses` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phvv_examiner` FOREIGN KEY (`external_examiner_id`) REFERENCES `uni_phd_examiners` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phvv_document` FOREIGN KEY (`minutes_document_id`) REFERENCES `uni_phd_documents` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Viva-voce (U8-Q9).';

CREATE TABLE IF NOT EXISTS `uni_phd_awards` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `scholar_id` INT UNSIGNED NOT NULL,
    `thesis_id` INT UNSIGNED NOT NULL,
    `viva_id` INT UNSIGNED NOT NULL,
    `status` ENUM('draft','in_approval','approved','rejected') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `notification_no` VARCHAR(30) NULL DEFAULT NULL,
    `notification_date` DATE NULL DEFAULT NULL,
    `certificate_no` VARCHAR(30) NULL DEFAULT NULL,
    `shodhganga_sent_on` DATE NULL DEFAULT NULL,
    `shodhganga_handle` VARCHAR(300) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_phaw_scholar` (`scholar_id`),
    UNIQUE KEY `uk_phaw_notification` (`fk_branchID`, `notification_no`),
    KEY `idx_phaw_thesis` (`thesis_id`),
    KEY `idx_phaw_viva` (`viva_id`),
    KEY `idx_phaw_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_phaw_scholar` FOREIGN KEY (`scholar_id`) REFERENCES `uni_phd_scholars` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phaw_thesis` FOREIGN KEY (`thesis_id`) REFERENCES `uni_phd_theses` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phaw_viva` FOREIGN KEY (`viva_id`) REFERENCES `uni_phd_vivas` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phaw_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_phaw_approved` CHECK ((`status` = 'approved') = (`notification_no` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Award of the degree (U8-Q9); M4 uni_phd_award; provisional certificate; Shodhganga deposit.';

CREATE TABLE IF NOT EXISTS `uni_phd_fellowship_schemes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `code` VARCHAR(30) NOT NULL,
    `name` VARCHAR(200) NOT NULL,
    `agency_id` INT UNSIGNED NULL DEFAULT NULL,
    `payer` ENUM('agency_direct','university') NOT NULL COMMENT 'university: paid through the M13 project as engagements (U8-Q10)',
    `project_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'M13 project that pays (university)',
    `hra_allowed` TINYINT(1) NOT NULL DEFAULT 1,
    `jrf_years` TINYINT UNSIGNED NOT NULL DEFAULT 2,
    `tenure_years` TINYINT UNSIGNED NOT NULL DEFAULT 5,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_phfs_code` (`fk_branchID`, `code`),
    KEY `idx_phfs_agency` (`agency_id`),
    KEY `idx_phfs_project` (`project_id`),
    CONSTRAINT `fk_phfs_agency` FOREIGN KEY (`agency_id`) REFERENCES `uni_rsh_agencies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phfs_project` FOREIGN KEY (`project_id`) REFERENCES `uni_rsh_projects` (`project_id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_phfs_payer` CHECK (`payer` = 'university' OR `project_id` IS NULL),
    CONSTRAINT `chk_phfs_years` CHECK (`jrf_years` <= `tenure_years` AND `tenure_years` BETWEEN 1 AND 8)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Fellowship schemes and who pays (U8-Q10).';

CREATE TABLE IF NOT EXISTS `uni_phd_scheme_rates` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `scheme_id` INT UNSIGNED NOT NULL,
    `effective_from` DATE NOT NULL,
    `jrf_monthly` DECIMAL(20,2) NOT NULL,
    `srf_monthly` DECIMAL(20,2) NOT NULL,
    `hra_pct` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `contingency_yearly` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_phsr_date` (`scheme_id`, `effective_from`),
    CONSTRAINT `fk_phsr_scheme` FOREIGN KEY (`scheme_id`) REFERENCES `uni_phd_fellowship_schemes` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_phsr_values` CHECK (`jrf_monthly` > 0 AND `srf_monthly` >= `jrf_monthly` AND `hra_pct` BETWEEN 0 AND 100 AND `contingency_yearly` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='JRF / SRF amounts and contingency of a scheme from a date; never changed, a later row is added.';

CREATE TABLE IF NOT EXISTS `uni_phd_fellowships` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `scholar_id` INT UNSIGNED NOT NULL,
    `scheme_id` INT UNSIGNED NOT NULL,
    `award_ref` VARCHAR(100) NULL DEFAULT NULL,
    `award_date` DATE NULL DEFAULT NULL,
    `from_date` DATE NOT NULL,
    `to_date` DATE NOT NULL,
    `level` ENUM('jrf','srf') NOT NULL DEFAULT 'jrf',
    `status` ENUM('active','suspended','ended') NOT NULL DEFAULT 'active',
    `engagement_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Current M13 engagement (university-paid)',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_phfw_scholar` (`scholar_id`, `status`),
    KEY `idx_phfw_scheme` (`scheme_id`),
    KEY `idx_phfw_engagement` (`engagement_id`),
    CONSTRAINT `fk_phfw_scholar` FOREIGN KEY (`scholar_id`) REFERENCES `uni_phd_scholars` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phfw_scheme` FOREIGN KEY (`scheme_id`) REFERENCES `uni_phd_fellowship_schemes` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phfw_engagement` FOREIGN KEY (`engagement_id`) REFERENCES `uni_rsh_engagements` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_phfw_dates` CHECK (`to_date` >= `from_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Fellowship of a scholar (U8-Q10).';

CREATE TABLE IF NOT EXISTS `uni_phd_fellowship_events` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fellowship_id` INT UNSIGNED NOT NULL,
    `event` ENUM('awarded','upgraded','suspended','resumed','ended','engagement') NOT NULL,
    `event_date` DATE NOT NULL,
    `engagement_id` INT UNSIGNED NULL DEFAULT NULL,
    `document_id` INT UNSIGNED NULL DEFAULT NULL,
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_phfe_fellowship` (`fellowship_id`, `event_date`),
    KEY `idx_phfe_engagement` (`engagement_id`),
    KEY `idx_phfe_document` (`document_id`),
    CONSTRAINT `fk_phfe_fellowship` FOREIGN KEY (`fellowship_id`) REFERENCES `uni_phd_fellowships` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phfe_engagement` FOREIGN KEY (`engagement_id`) REFERENCES `uni_rsh_engagements` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phfe_document` FOREIGN KEY (`document_id`) REFERENCES `uni_phd_documents` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Fellowship history: award, JRF-to-SRF upgrade, suspension, resumption, end, M13 engagement made.';

CREATE TABLE IF NOT EXISTS `uni_phd_continuations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `fellowship_id` INT UNSIGNED NOT NULL,
    `period_from` DATE NOT NULL,
    `period_to` DATE NOT NULL,
    `attendance_ok` TINYINT(1) NOT NULL,
    `progress_ok` TINYINT(1) NOT NULL,
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `certificate_no` VARCHAR(30) NOT NULL,
    `confirmed_by` INT NOT NULL,
    `confirmed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_phcc_period` (`fellowship_id`, `period_from`),
    UNIQUE KEY `uk_phcc_no` (`fk_branchID`, `certificate_no`),
    CONSTRAINT `fk_phcc_fellowship` FOREIGN KEY (`fellowship_id`) REFERENCES `uni_phd_fellowships` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_phcc_period` CHECK (`period_to` >= `period_from`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Fellowship continuation certificates confirmed by the supervisor (U8-Q10).';

CREATE TABLE IF NOT EXISTS `uni_phd_contingency_claims` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `claim_no` VARCHAR(30) NOT NULL,
    `scholar_id` INT UNSIGNED NOT NULL,
    `fellowship_id` INT UNSIGNED NOT NULL,
    `fin_year` CHAR(7) NOT NULL COMMENT 'e.g. 2026-27',
    `total` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `status` ENUM('draft','submitted','in_approval','posted','rejected','cancelled') NOT NULL DEFAULT 'draft' COMMENT 'submitted = with the supervisor, who forwards it into M4',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `posted_on` DATE NULL DEFAULT NULL,
    `payment_ref` VARCHAR(60) NULL DEFAULT NULL,
    `paid_on` DATE NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_by_type` ENUM('admin','staff','student') NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_phcl_no` (`fk_branchID`, `claim_no`),
    KEY `idx_phcl_scholar` (`scholar_id`, `fin_year`),
    KEY `idx_phcl_fellowship` (`fellowship_id`),
    KEY `idx_phcl_workflow` (`workflow_instance_id`),
    KEY `idx_phcl_posting` (`posting_id`),
    CONSTRAINT `fk_phcl_scholar` FOREIGN KEY (`scholar_id`) REFERENCES `uni_phd_scholars` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phcl_fellowship` FOREIGN KEY (`fellowship_id`) REFERENCES `uni_phd_fellowships` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phcl_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phcl_posting` FOREIGN KEY (`posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_phcl_year` CHECK (`fin_year` REGEXP '^[0-9]{4}-[0-9]{2}$'),
    CONSTRAINT `chk_phcl_total` CHECK (`total` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Contingency claims of fellows (U8-Q10); M4 uni_phd_contingency, posted on approval.';

CREATE TABLE IF NOT EXISTS `uni_phd_contingency_lines` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `claim_id` INT UNSIGNED NOT NULL,
    `bill_no` VARCHAR(60) NULL DEFAULT NULL,
    `bill_date` DATE NOT NULL,
    `description` VARCHAR(300) NOT NULL,
    `amount` DECIMAL(20,2) NOT NULL,
    `document_id` INT UNSIGNED NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_phcn_claim` (`claim_id`),
    KEY `idx_phcn_document` (`document_id`),
    CONSTRAINT `fk_phcn_claim` FOREIGN KEY (`claim_id`) REFERENCES `uni_phd_contingency_claims` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_phcn_document` FOREIGN KEY (`document_id`) REFERENCES `uni_phd_documents` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_phcn_amount` CHECK (`amount` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Bills of a contingency claim.';

CREATE TABLE IF NOT EXISTS `uni_phd_examiner_pays` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `pay_no` VARCHAR(30) NOT NULL,
    `thesis_id` INT UNSIGNED NOT NULL,
    `examiner_id` INT UNSIGNED NOT NULL,
    `honorarium_thesis` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `honorarium_viva` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `travel` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `gross` DECIMAL(20,2) NOT NULL,
    `tds` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `net` DECIMAL(20,2) NOT NULL,
    `override_reason` VARCHAR(300) NULL DEFAULT NULL COMMENT 'Honorarium differs from the settings',
    `status` ENUM('draft','in_approval','posted','rejected','cancelled') NOT NULL DEFAULT 'draft',
    `live_key` VARCHAR(24) GENERATED ALWAYS AS (IF(`status` IN ('rejected','cancelled'), NULL, CONCAT(`thesis_id`, ':', `examiner_id`))) STORED COMMENT 'One live payment per examiner and thesis',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `posted_on` DATE NULL DEFAULT NULL,
    `payment_ref` VARCHAR(60) NULL DEFAULT NULL,
    `paid_on` DATE NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_phep_no` (`fk_branchID`, `pay_no`),
    UNIQUE KEY `uk_phep_live` (`live_key`),
    KEY `idx_phep_thesis` (`thesis_id`),
    KEY `idx_phep_examiner` (`examiner_id`),
    KEY `idx_phep_workflow` (`workflow_instance_id`),
    KEY `idx_phep_posting` (`posting_id`),
    CONSTRAINT `fk_phep_thesis` FOREIGN KEY (`thesis_id`) REFERENCES `uni_phd_theses` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phep_examiner` FOREIGN KEY (`examiner_id`) REFERENCES `uni_phd_examiners` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phep_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_phep_posting` FOREIGN KEY (`posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_phep_amounts` CHECK (`honorarium_thesis` >= 0 AND `honorarium_viva` >= 0 AND `travel` >= 0 AND `tds` >= 0
        AND `gross` = `honorarium_thesis` + `honorarium_viva` + `travel` AND `gross` > 0 AND `net` = `gross` - `tds` AND `tds` <= `gross`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Examiner honorarium and travel (U8-Q11); M4 uni_phd_examiner_pay, posted on approval.';

CREATE TABLE IF NOT EXISTS `uni_phd_events` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `scholar_id` INT UNSIGNED NOT NULL,
    `event` VARCHAR(40) NOT NULL,
    `event_date` DATE NOT NULL,
    `from_stage` VARCHAR(20) NULL DEFAULT NULL,
    `to_stage` VARCHAR(20) NULL DEFAULT NULL,
    `ref_table` VARCHAR(40) NULL DEFAULT NULL,
    `ref_id` INT UNSIGNED NULL DEFAULT NULL,
    `remarks` VARCHAR(1000) NULL DEFAULT NULL,
    `actor_id` INT NULL DEFAULT NULL,
    `actor_type` ENUM('admin','staff','student','system') NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_phev_scholar` (`scholar_id`, `id`),
    CONSTRAINT `fk_phev_scholar` FOREIGN KEY (`scholar_id`) REFERENCES `uni_phd_scholars` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Scholar history (append-only: triggers block UPDATE and DELETE).';

DROP TRIGGER IF EXISTS `trg_phev_no_update`;
CREATE TRIGGER `trg_phev_no_update` BEFORE UPDATE ON `uni_phd_events` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_phd_events is append-only: rows cannot be changed';
DROP TRIGGER IF EXISTS `trg_phev_no_delete`;
CREATE TRIGGER `trg_phev_no_delete` BEFORE DELETE ON `uni_phd_events` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_phd_events is append-only: rows cannot be deleted';

-- @down
DROP TABLE IF EXISTS `uni_phd_events`;
DROP TABLE IF EXISTS `uni_phd_examiner_pays`;
DROP TABLE IF EXISTS `uni_phd_contingency_lines`;
DROP TABLE IF EXISTS `uni_phd_contingency_claims`;
DROP TABLE IF EXISTS `uni_phd_continuations`;
DROP TABLE IF EXISTS `uni_phd_fellowship_events`;
DROP TABLE IF EXISTS `uni_phd_fellowships`;
DROP TABLE IF EXISTS `uni_phd_scheme_rates`;
DROP TABLE IF EXISTS `uni_phd_fellowship_schemes`;
DROP TABLE IF EXISTS `uni_phd_awards`;
DROP TABLE IF EXISTS `uni_phd_vivas`;
DROP TABLE IF EXISTS `uni_phd_panel`;
DROP TABLE IF EXISTS `uni_phd_examiners`;
DROP TABLE IF EXISTS `uni_phd_theses`;
DROP TABLE IF EXISTS `uni_phd_plagiarism_checks`;
DROP TABLE IF EXISTS `uni_phd_seminars`;
DROP TABLE IF EXISTS `uni_phd_requests`;
DROP TABLE IF EXISTS `uni_phd_progress_reports`;
DROP TABLE IF EXISTS `uni_phd_proposals`;
DROP TABLE IF EXISTS `uni_phd_documents`;
DROP TABLE IF EXISTS `uni_phd_meeting_items`;
DROP TABLE IF EXISTS `uni_phd_meetings`;
DROP TABLE IF EXISTS `uni_phd_rac_members`;
DROP TABLE IF EXISTS `uni_phd_supervisions`;
DROP TABLE IF EXISTS `uni_phd_scholars`;
DROP TABLE IF EXISTS `uni_phd_drc_members`;
DROP TABLE IF EXISTS `uni_phd_drcs`;
DROP TABLE IF EXISTS `uni_phd_supervisor_areas`;
DROP TABLE IF EXISTS `uni_phd_supervisors`;
DROP TABLE IF EXISTS `uni_phd_settings`;
DELETE IGNORE FROM `uni_positions` WHERE `code` IN ('phd_cell', 'phd_coordinator');
