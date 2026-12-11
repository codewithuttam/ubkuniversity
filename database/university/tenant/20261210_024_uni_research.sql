-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Owner approved M13-Q1..Q10 as recommended on 2026-12-10 (docs/university/E6_M13_Research_Projects_Design.html).
-- On approval: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline), after 20261210_023.
-- =====================================================================================================
-- @name: University research projects and grants (M13): proposals, sponsored projects, receipts, project staff, UC / SE, closure, consultancy, IPR, publications, research centres
-- @module: ERP
-- @type: schema
-- @risk: low
-- @release: university-1.19
-- @description: Module M13 (phase E6). uni_rsh_settings (per branch; M13 live, shares, limits, number sequences; the row is also the lock of every M13 write), uni_rsh_agencies (funding agencies and clients), uni_rsh_head_types + uni_rsh_head_type_budget_heads (agency heads and the M5 budget heads they cover), uni_rsh_proposals + _proposal_people + _proposal_heads (M4 uni_rsh_proposal), uni_rsh_projects (1:1 detail of uni_fin_projects, which stays the one project master) + _project_people + _project_heads (sanction per head and project year), uni_rsh_receipts (instalments, interest; overhead share posted), uni_rsh_revisions + _revision_lines (M4 uni_rsh_revision: re-appropriation, additional grant, cut, extension, PI change), uni_rsh_clearances, uni_rsh_documents (files under secure/unirsh/), uni_rsh_fellowship_rates, uni_rsh_engagements (project staff; M4 uni_rsh_engagement), uni_rsh_pay_sheets + _pay_lines (M4 uni_rsh_pay_sheet), uni_rsh_utilisation_runs (monthly grant utilisation journal), uni_rsh_ucs + _uc_lines (UC / SE; M4 uni_rsh_utilisation), uni_rsh_refunds, uni_rsh_consultancies + _consultants + _cons_invoices + _cons_receipts (M4 uni_rsh_consultancy), uni_rsh_distributions + _distribution_lines (consultancy and royalty shares; M4 uni_rsh_distribution), uni_rsh_iprs + _ipr_inventors + _ipr_events (append-only; triggers block UPDATE and DELETE) + _ipr_licences + _royalty_receipts, uni_rsh_output_ids + _author_students + _output_links (side tables of the U11a output register), uni_rsh_imports + _import_rows (CSV import), uni_rsh_centres + _centre_members + _centre_assets, proc_requisition_line_projects (project tag of an M8 requisition line). Money is posted through the M5 adapter. Adds the M3 positions dean_research and research_officer. No existing table is altered. Real foreign keys everywhere; actors have no FK, as in M4.
-- @prerequisites: [{"type":"table_exists","table":"staff"},{"type":"table_exists","table":"students"},{"type":"table_exists","table":"assets"},{"type":"table_exists","table":"uni_positions"},{"type":"table_exists","table":"uni_org_units"},{"type":"table_exists","table":"uni_workflow_instances"},{"type":"table_exists","table":"uni_fin_projects"},{"type":"table_exists","table":"uni_fin_postings"},{"type":"table_exists","table":"uni_fin_budget_heads"},{"type":"table_exists","table":"proc_requisition_lines"},{"type":"table_exists","table":"uni_exp_claims"},{"type":"table_exists","table":"uni_research_outputs"},{"type":"table_exists","table":"uni_research_output_authors"}]
-- @verify: [{"type":"table_exists","table":"uni_rsh_settings"},{"type":"table_exists","table":"uni_rsh_agencies"},{"type":"table_exists","table":"uni_rsh_head_types"},{"type":"table_exists","table":"uni_rsh_head_type_budget_heads"},{"type":"table_exists","table":"uni_rsh_proposals"},{"type":"table_exists","table":"uni_rsh_proposal_people"},{"type":"table_exists","table":"uni_rsh_proposal_heads"},{"type":"table_exists","table":"uni_rsh_projects"},{"type":"table_exists","table":"uni_rsh_project_people"},{"type":"table_exists","table":"uni_rsh_project_heads"},{"type":"table_exists","table":"uni_rsh_receipts"},{"type":"table_exists","table":"uni_rsh_revisions"},{"type":"table_exists","table":"uni_rsh_revision_lines"},{"type":"table_exists","table":"uni_rsh_clearances"},{"type":"table_exists","table":"uni_rsh_documents"},{"type":"table_exists","table":"uni_rsh_fellowship_rates"},{"type":"table_exists","table":"uni_rsh_engagements"},{"type":"table_exists","table":"uni_rsh_pay_sheets"},{"type":"table_exists","table":"uni_rsh_pay_lines"},{"type":"table_exists","table":"uni_rsh_utilisation_runs"},{"type":"table_exists","table":"uni_rsh_ucs"},{"type":"table_exists","table":"uni_rsh_uc_lines"},{"type":"table_exists","table":"uni_rsh_refunds"},{"type":"table_exists","table":"uni_rsh_consultancies"},{"type":"table_exists","table":"uni_rsh_consultants"},{"type":"table_exists","table":"uni_rsh_cons_invoices"},{"type":"table_exists","table":"uni_rsh_cons_receipts"},{"type":"table_exists","table":"uni_rsh_distributions"},{"type":"table_exists","table":"uni_rsh_distribution_lines"},{"type":"table_exists","table":"uni_rsh_iprs"},{"type":"table_exists","table":"uni_rsh_ipr_inventors"},{"type":"table_exists","table":"uni_rsh_ipr_events"},{"type":"table_exists","table":"uni_rsh_ipr_licences"},{"type":"table_exists","table":"uni_rsh_royalty_receipts"},{"type":"table_exists","table":"uni_rsh_output_ids"},{"type":"table_exists","table":"uni_rsh_author_students"},{"type":"table_exists","table":"uni_rsh_output_links"},{"type":"table_exists","table":"uni_rsh_imports"},{"type":"table_exists","table":"uni_rsh_import_rows"},{"type":"table_exists","table":"uni_rsh_centres"},{"type":"table_exists","table":"uni_rsh_centre_members"},{"type":"table_exists","table":"uni_rsh_centre_assets"},{"type":"table_exists","table":"proc_requisition_line_projects"},{"type":"trigger_exists","name":"trg_rsie_no_update"},{"type":"trigger_exists","name":"trg_rsie_no_delete"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"uni_rsh_settings"},{"type":"table_not_exists","table":"uni_rsh_agencies"},{"type":"table_not_exists","table":"uni_rsh_head_types"},{"type":"table_not_exists","table":"uni_rsh_head_type_budget_heads"},{"type":"table_not_exists","table":"uni_rsh_proposals"},{"type":"table_not_exists","table":"uni_rsh_proposal_people"},{"type":"table_not_exists","table":"uni_rsh_proposal_heads"},{"type":"table_not_exists","table":"uni_rsh_projects"},{"type":"table_not_exists","table":"uni_rsh_project_people"},{"type":"table_not_exists","table":"uni_rsh_project_heads"},{"type":"table_not_exists","table":"uni_rsh_receipts"},{"type":"table_not_exists","table":"uni_rsh_revisions"},{"type":"table_not_exists","table":"uni_rsh_revision_lines"},{"type":"table_not_exists","table":"uni_rsh_clearances"},{"type":"table_not_exists","table":"uni_rsh_documents"},{"type":"table_not_exists","table":"uni_rsh_fellowship_rates"},{"type":"table_not_exists","table":"uni_rsh_engagements"},{"type":"table_not_exists","table":"uni_rsh_pay_sheets"},{"type":"table_not_exists","table":"uni_rsh_pay_lines"},{"type":"table_not_exists","table":"uni_rsh_utilisation_runs"},{"type":"table_not_exists","table":"uni_rsh_ucs"},{"type":"table_not_exists","table":"uni_rsh_uc_lines"},{"type":"table_not_exists","table":"uni_rsh_refunds"},{"type":"table_not_exists","table":"uni_rsh_consultancies"},{"type":"table_not_exists","table":"uni_rsh_consultants"},{"type":"table_not_exists","table":"uni_rsh_cons_invoices"},{"type":"table_not_exists","table":"uni_rsh_cons_receipts"},{"type":"table_not_exists","table":"uni_rsh_distributions"},{"type":"table_not_exists","table":"uni_rsh_distribution_lines"},{"type":"table_not_exists","table":"uni_rsh_iprs"},{"type":"table_not_exists","table":"uni_rsh_ipr_inventors"},{"type":"table_not_exists","table":"uni_rsh_ipr_events"},{"type":"table_not_exists","table":"uni_rsh_ipr_licences"},{"type":"table_not_exists","table":"uni_rsh_royalty_receipts"},{"type":"table_not_exists","table":"uni_rsh_output_ids"},{"type":"table_not_exists","table":"uni_rsh_author_students"},{"type":"table_not_exists","table":"uni_rsh_output_links"},{"type":"table_not_exists","table":"uni_rsh_imports"},{"type":"table_not_exists","table":"uni_rsh_import_rows"},{"type":"table_not_exists","table":"uni_rsh_centres"},{"type":"table_not_exists","table":"uni_rsh_centre_members"},{"type":"table_not_exists","table":"uni_rsh_centre_assets"},{"type":"table_not_exists","table":"proc_requisition_line_projects"}]
-- @recovery: Safe to retry in full: only CREATE TABLE IF NOT EXISTS, INSERT IGNORE, and each trigger is dropped (IF EXISTS) before it is created; no existing table is altered. errno 150 means staff / students are not INT InnoDB or assets is not INT UNSIGNED InnoDB (checked on 2026-12-10 in the university tenant), or 002 / 003 / 004 / 013 / 015 / 018 / 020 / 022 has not run. Rollback drops the forty-three M13 tables and removes the dean_research and research_officer positions; vouchers posted for receipts, overhead, pay sheets, utilisation, refunds, consultancy and royalty stay as plain vouchers, uni_fin_projects rows (the project master, M5) stay, U11a outputs made by M13 stay as ordinary outputs, M8 requisition lines lose only their project tag, files under secure/unirsh/ are not deleted. To clean test rows from uni_rsh_ipr_events an operator must drop trg_rsie_no_update / trg_rsie_no_delete by hand and recreate them afterwards. Roll back 024 before 023.
-- @up
INSERT IGNORE INTO `uni_positions` (`code`, `name`, `name_hi`, `level`, `is_system`, `sort_order`) VALUES
    ('dean_research', 'Dean, Research and Development', 'अधिष्ठाता, अनुसंधान एवं विकास', 'university', 1, 67),
    ('research_officer', 'Research Officer', 'अनुसंधान अधिकारी', 'university', 1, 68);

CREATE TABLE IF NOT EXISTS `uni_rsh_settings` (
    `fk_branchID` INT NOT NULL,
    `is_live` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'M13 on: research / grant / consultancy projects are kept only in M13; U11a self entry of projects, consultancy and patents stops',
    `overhead_basis` ENUM('receipt','sanction') NOT NULL DEFAULT 'receipt' COMMENT 'Default of new projects (M13-Q5)',
    `available_basis` ENUM('released','sanctioned') NOT NULL DEFAULT 'released' COMMENT 'Default of new projects (M13-Q4)',
    `consultancy_institution_pct` DECIMAL(5,2) NOT NULL DEFAULT 30.00 COMMENT 'M13-Q8 sample',
    `royalty_inventor_pct` DECIMAL(5,2) NOT NULL DEFAULT 50.00 COMMENT 'M13-Q9 sample',
    `reappropriation_free_pct` DECIMAL(5,2) NOT NULL DEFAULT 10.00 COMMENT 'M13-Q7: a head may grow by this % of its sanction without the agency letter',
    `late_equipment_months` TINYINT UNSIGNED NOT NULL DEFAULT 3 COMMENT 'M13-Q4: equipment in the last months of a project is flagged',
    `uc_due_months` TINYINT UNSIGNED NOT NULL DEFAULT 3 COMMENT 'M13-Q7: months after the financial year end',
    `ending_alert_days` SMALLINT UNSIGNED NOT NULL DEFAULT 90,
    `university_gstin` VARCHAR(15) NULL DEFAULT NULL COMMENT 'Printed on consultancy invoices, which are then tax invoices (M13-Q8)',
    `proposal_prefix` VARCHAR(10) NOT NULL DEFAULT 'RP',
    `next_proposal_no` INT UNSIGNED NOT NULL DEFAULT 1,
    `engagement_prefix` VARCHAR(10) NOT NULL DEFAULT 'PSE',
    `next_engagement_no` INT UNSIGNED NOT NULL DEFAULT 1,
    `consultancy_prefix` VARCHAR(10) NOT NULL DEFAULT 'CONS',
    `next_consultancy_no` INT UNSIGNED NOT NULL DEFAULT 1,
    `invoice_prefix` VARCHAR(10) NOT NULL DEFAULT 'CINV',
    `next_invoice_no` INT UNSIGNED NOT NULL DEFAULT 1,
    `uc_prefix` VARCHAR(10) NOT NULL DEFAULT 'UC',
    `next_uc_no` INT UNSIGNED NOT NULL DEFAULT 1,
    `live_by` INT NULL DEFAULT NULL,
    `live_at` DATETIME NULL DEFAULT NULL,
    `updated_by` INT NULL DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`fk_branchID`),
    CONSTRAINT `chk_rsset_pct` CHECK (`consultancy_institution_pct` BETWEEN 0 AND 100 AND `royalty_inventor_pct` BETWEEN 0 AND 100 AND `reappropriation_free_pct` BETWEEN 0 AND 100),
    CONSTRAINT `chk_rsset_gstin` CHECK (`university_gstin` IS NULL OR `university_gstin` REGEXP '^[0-9]{2}[A-Z0-9]{13}$'),
    CONSTRAINT `chk_rsset_limits` CHECK (`late_equipment_months` <= 24 AND `uc_due_months` BETWEEN 1 AND 24 AND `ending_alert_days` BETWEEN 1 AND 730)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='M13 settings per branch. Every M13 write locks this row first.';

CREATE TABLE IF NOT EXISTS `uni_rsh_agencies` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `name` VARCHAR(200) NOT NULL,
    `short_name` VARCHAR(30) NULL DEFAULT NULL COMMENT 'e.g. DST, SERB, ICMR',
    `agency_type` ENUM('central_govt','state_govt','international','industry','foundation','internal','other') NOT NULL,
    `gstin` VARCHAR(15) NULL DEFAULT NULL COMMENT 'Clients billed for consultancy',
    `address` VARCHAR(500) NULL DEFAULT NULL,
    `email` VARCHAR(150) NULL DEFAULT NULL,
    `phone` VARCHAR(20) NULL DEFAULT NULL,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_rsag_name` (`fk_branchID`, `name`),
    KEY `idx_rsag_type` (`fk_branchID`, `agency_type`, `status`),
    CONSTRAINT `chk_rsag_gstin` CHECK (`gstin` IS NULL OR `gstin` REGEXP '^[0-9]{2}[A-Z0-9]{13}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Funding agencies, consultancy clients and licensees (M13-Q2).';

CREATE TABLE IF NOT EXISTS `uni_rsh_head_types` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `code` VARCHAR(20) NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `kind` ENUM('manpower','equipment','consumables','travel','contingency','overhead','other') NOT NULL COMMENT 'overhead: never spent by M8 / M9; manpower: pay sheets',
    `is_capital` TINYINT(1) NOT NULL DEFAULT 0,
    `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 100,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_rsht_code` (`fk_branchID`, `code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Agency budget heads (M13-Q4).';

CREATE TABLE IF NOT EXISTS `uni_rsh_head_type_budget_heads` (
    `head_type_id` INT UNSIGNED NOT NULL,
    `budget_head_id` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`head_type_id`, `budget_head_id`),
    UNIQUE KEY `uk_rshb_budget_head` (`budget_head_id`),
    CONSTRAINT `fk_rshb_head_type` FOREIGN KEY (`head_type_id`) REFERENCES `uni_rsh_head_types` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_rshb_budget_head` FOREIGN KEY (`budget_head_id`) REFERENCES `uni_fin_budget_heads` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='M5 budget heads covered by an agency head; a budget head belongs to at most one agency head.';

CREATE TABLE IF NOT EXISTS `uni_rsh_proposals` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `proposal_no` VARCHAR(30) NOT NULL,
    `title` VARCHAR(500) NOT NULL,
    `agency_id` INT UNSIGNED NOT NULL,
    `scheme` VARCHAR(200) NULL DEFAULT NULL,
    `call_ref` VARCHAR(100) NULL DEFAULT NULL,
    `project_type` ENUM('research','grant') NOT NULL DEFAULT 'research',
    `org_unit_id` INT UNSIGNED NOT NULL,
    `pi_staff_id` INT NOT NULL,
    `duration_months` SMALLINT UNSIGNED NOT NULL,
    `amount_requested` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Sum of the heads',
    `needs_clearance` TINYINT(1) NOT NULL DEFAULT 0,
    `summary` VARCHAR(2000) NULL DEFAULT NULL,
    `status` ENUM('draft','in_approval','forwarded','rejected','sanctioned','declined','withdrawn') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `letter_no` VARCHAR(40) NULL DEFAULT NULL COMMENT 'Forwarding / endorsement letter, given on approval',
    `forwarded_at` DATETIME NULL DEFAULT NULL,
    `result_date` DATE NULL DEFAULT NULL,
    `result_remarks` VARCHAR(500) NULL DEFAULT NULL,
    `project_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Project opened from the sanction',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_rspp_no` (`fk_branchID`, `proposal_no`),
    UNIQUE KEY `uk_rspp_project` (`project_id`),
    KEY `idx_rspp_status` (`fk_branchID`, `status`),
    KEY `idx_rspp_agency` (`agency_id`),
    KEY `idx_rspp_unit` (`org_unit_id`),
    KEY `idx_rspp_pi` (`pi_staff_id`),
    KEY `idx_rspp_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_rspp_agency` FOREIGN KEY (`agency_id`) REFERENCES `uni_rsh_agencies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rspp_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rspp_pi` FOREIGN KEY (`pi_staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rspp_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rspp_project` FOREIGN KEY (`project_id`) REFERENCES `uni_fin_projects` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rspp_values` CHECK (`duration_months` BETWEEN 1 AND 120 AND `amount_requested` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Research proposals to funding agencies (M13-Q3); M4 uni_rsh_proposal.';

CREATE TABLE IF NOT EXISTS `uni_rsh_proposal_people` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `proposal_id` INT UNSIGNED NOT NULL,
    `role` ENUM('pi','co_pi') NOT NULL,
    `staff_id` INT NULL DEFAULT NULL,
    `external_name` VARCHAR(200) NULL DEFAULT NULL,
    `external_affiliation` VARCHAR(300) NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_rspe_staff` (`proposal_id`, `staff_id`),
    KEY `idx_rspe_staff` (`staff_id`),
    CONSTRAINT `fk_rspe_proposal` FOREIGN KEY (`proposal_id`) REFERENCES `uni_rsh_proposals` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_rspe_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rspe_who` CHECK ((`staff_id` IS NOT NULL) <> (`external_name` IS NOT NULL) AND (`role` = 'co_pi' OR `staff_id` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Investigators of a proposal: staff or external co-investigators.';

CREATE TABLE IF NOT EXISTS `uni_rsh_proposal_heads` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `proposal_id` INT UNSIGNED NOT NULL,
    `head_type_id` INT UNSIGNED NOT NULL,
    `year_no` TINYINT UNSIGNED NOT NULL,
    `amount` DECIMAL(20,2) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_rsph_key` (`proposal_id`, `head_type_id`, `year_no`),
    KEY `idx_rsph_head` (`head_type_id`),
    CONSTRAINT `fk_rsph_proposal` FOREIGN KEY (`proposal_id`) REFERENCES `uni_rsh_proposals` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_rsph_head` FOREIGN KEY (`head_type_id`) REFERENCES `uni_rsh_head_types` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rsph_values` CHECK (`year_no` BETWEEN 1 AND 10 AND `amount` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Amount requested per agency head and project year.';

CREATE TABLE IF NOT EXISTS `uni_rsh_projects` (
    `project_id` INT UNSIGNED NOT NULL COMMENT 'uni_fin_projects.id: the one project master (M5)',
    `fk_branchID` INT NOT NULL,
    `agency_id` INT UNSIGNED NOT NULL,
    `scheme` VARCHAR(200) NULL DEFAULT NULL,
    `proposal_id` INT UNSIGNED NULL DEFAULT NULL,
    `agency_file_no` VARCHAR(100) NULL DEFAULT NULL,
    `pfms_ref` VARCHAR(60) NULL DEFAULT NULL,
    `project_years` TINYINT UNSIGNED NOT NULL COMMENT 'Number of project years (year N starts on start_date + N-1 years)',
    `original_end_date` DATE NOT NULL,
    `overhead_pct` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `overhead_basis` ENUM('receipt','sanction') NOT NULL DEFAULT 'receipt',
    `available_basis` ENUM('released','sanctioned') NOT NULL DEFAULT 'released',
    `control_mode` ENUM('block','warn') NOT NULL DEFAULT 'block',
    `interest_rule` ENUM('refundable','add_to_project','university') NOT NULL DEFAULT 'refundable',
    `needs_clearance` TINYINT(1) NOT NULL DEFAULT 0,
    `closed_at` DATETIME NULL DEFAULT NULL,
    `closed_by` INT NULL DEFAULT NULL,
    `asset_decision` ENUM('university','agency','mixed','none') NULL DEFAULT NULL,
    `closure_remarks` VARCHAR(1000) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`project_id`),
    UNIQUE KEY `uk_rspj_proposal` (`proposal_id`),
    KEY `idx_rspj_branch` (`fk_branchID`),
    KEY `idx_rspj_agency` (`agency_id`),
    CONSTRAINT `fk_rspj_project` FOREIGN KEY (`project_id`) REFERENCES `uni_fin_projects` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rspj_agency` FOREIGN KEY (`agency_id`) REFERENCES `uni_rsh_agencies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rspj_proposal` FOREIGN KEY (`proposal_id`) REFERENCES `uni_rsh_proposals` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rspj_values` CHECK (`project_years` BETWEEN 1 AND 10 AND `overhead_pct` BETWEEN 0 AND 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='M13 detail of a sponsored project or grant (M13-Q2); code, title, fund, unit, PI, dates and status stay in uni_fin_projects.';

CREATE TABLE IF NOT EXISTS `uni_rsh_project_people` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `project_id` INT UNSIGNED NOT NULL,
    `role` ENUM('pi','co_pi') NOT NULL,
    `staff_id` INT NULL DEFAULT NULL,
    `external_name` VARCHAR(200) NULL DEFAULT NULL,
    `external_affiliation` VARCHAR(300) NULL DEFAULT NULL,
    `from_date` DATE NOT NULL,
    `to_date` DATE NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_rspjp_project` (`project_id`, `role`),
    KEY `idx_rspjp_staff` (`staff_id`),
    CONSTRAINT `fk_rspjp_project` FOREIGN KEY (`project_id`) REFERENCES `uni_rsh_projects` (`project_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_rspjp_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rspjp_who` CHECK ((`staff_id` IS NOT NULL) <> (`external_name` IS NOT NULL) AND (`role` = 'co_pi' OR `staff_id` IS NOT NULL)),
    CONSTRAINT `chk_rspjp_dates` CHECK (`to_date` IS NULL OR `to_date` >= `from_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='PI and co-PIs of a project with their periods (a PI change closes one row and opens another).';

CREATE TABLE IF NOT EXISTS `uni_rsh_project_heads` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `project_id` INT UNSIGNED NOT NULL,
    `head_type_id` INT UNSIGNED NOT NULL,
    `year_no` TINYINT UNSIGNED NOT NULL,
    `sanctioned` DECIMAL(20,2) NOT NULL,
    `original` DECIMAL(20,2) NOT NULL COMMENT 'As first sanctioned; the base of the re-appropriation limit',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_rspjh_key` (`project_id`, `head_type_id`, `year_no`),
    KEY `idx_rspjh_head` (`head_type_id`),
    CONSTRAINT `fk_rspjh_project` FOREIGN KEY (`project_id`) REFERENCES `uni_rsh_projects` (`project_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_rspjh_head` FOREIGN KEY (`head_type_id`) REFERENCES `uni_rsh_head_types` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rspjh_values` CHECK (`year_no` BETWEEN 1 AND 10 AND `sanctioned` >= 0 AND `original` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Sanctioned amount per agency head and project year (M13-Q4); changed only by approved revisions.';

CREATE TABLE IF NOT EXISTS `uni_rsh_consultancies` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `consultancy_no` VARCHAR(30) NOT NULL,
    `title` VARCHAR(500) NOT NULL,
    `client_id` INT UNSIGNED NOT NULL,
    `scope` VARCHAR(2000) NULL DEFAULT NULL,
    `org_unit_id` INT UNSIGNED NOT NULL,
    `lead_staff_id` INT NOT NULL,
    `fund_id` INT UNSIGNED NOT NULL COMMENT 'Consultancy fund of the M5 project made on approval',
    `fee` DECIMAL(20,2) NOT NULL COMMENT 'Before GST',
    `gst_pct` DECIMAL(5,2) NOT NULL DEFAULT 18.00,
    `sac` VARCHAR(8) NULL DEFAULT NULL,
    `start_date` DATE NOT NULL,
    `end_date` DATE NOT NULL,
    `institution_pct` DECIMAL(5,2) NOT NULL COMMENT 'Copied from settings when drafted; may be changed before approval',
    `status` ENUM('draft','in_approval','active','completed','rejected','cancelled') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `project_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'M5 project of type consultancy, made on approval',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_rscn_no` (`fk_branchID`, `consultancy_no`),
    UNIQUE KEY `uk_rscn_project` (`project_id`),
    KEY `idx_rscn_status` (`fk_branchID`, `status`),
    KEY `idx_rscn_client` (`client_id`),
    KEY `idx_rscn_unit` (`org_unit_id`),
    KEY `idx_rscn_lead` (`lead_staff_id`),
    KEY `idx_rscn_fund` (`fund_id`),
    KEY `idx_rscn_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_rscn_client` FOREIGN KEY (`client_id`) REFERENCES `uni_rsh_agencies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rscn_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rscn_lead` FOREIGN KEY (`lead_staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rscn_fund` FOREIGN KEY (`fund_id`) REFERENCES `uni_fin_funds` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rscn_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rscn_project` FOREIGN KEY (`project_id`) REFERENCES `uni_fin_projects` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rscn_values` CHECK (`fee` > 0 AND `gst_pct` BETWEEN 0 AND 28 AND `institution_pct` BETWEEN 0 AND 100 AND `end_date` >= `start_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Consultancy assignments (M13-Q8); M4 uni_rsh_consultancy.';

CREATE TABLE IF NOT EXISTS `uni_rsh_iprs` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `kind` ENUM('patent','design','copyright','trademark','plant_variety') NOT NULL,
    `title` VARCHAR(500) NOT NULL,
    `field` VARCHAR(200) NULL DEFAULT NULL,
    `org_unit_id` INT UNSIGNED NOT NULL,
    `applicant` ENUM('university','joint') NOT NULL DEFAULT 'university',
    `joint_applicants` VARCHAR(300) NULL DEFAULT NULL,
    `office` ENUM('india','pct','foreign') NOT NULL DEFAULT 'india',
    `country` VARCHAR(60) NULL DEFAULT NULL,
    `application_no` VARCHAR(60) NULL DEFAULT NULL,
    `filing_date` DATE NULL DEFAULT NULL,
    `publication_date` DATE NULL DEFAULT NULL,
    `grant_no` VARCHAR(60) NULL DEFAULT NULL,
    `grant_date` DATE NULL DEFAULT NULL,
    `expiry_date` DATE NULL DEFAULT NULL,
    `next_renewal_due` DATE NULL DEFAULT NULL,
    `status` ENUM('drafted','filed','published','examined','granted','refused','abandoned','lapsed') NOT NULL DEFAULT 'drafted',
    `project_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Project the IP came from; its fees may be tagged to it',
    `inventor_pct` DECIMAL(5,2) NOT NULL COMMENT 'Inventors share of royalty (copied from settings)',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_rsip_application` (`fk_branchID`, `office`, `application_no`),
    KEY `idx_rsip_status` (`fk_branchID`, `status`),
    KEY `idx_rsip_renewal` (`fk_branchID`, `next_renewal_due`),
    KEY `idx_rsip_unit` (`org_unit_id`),
    KEY `idx_rsip_project` (`project_id`),
    CONSTRAINT `fk_rsip_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsip_project` FOREIGN KEY (`project_id`) REFERENCES `uni_fin_projects` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rsip_values` CHECK (`inventor_pct` BETWEEN 0 AND 100 AND (`status` = 'drafted' OR (`application_no` IS NOT NULL AND `filing_date` IS NOT NULL))
        AND (`status` <> 'granted' OR `grant_date` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='IPR register (M13-Q9): patents, designs, copyrights, trademarks, plant varieties.';

CREATE TABLE IF NOT EXISTS `uni_rsh_centres` (
    `org_unit_id` INT UNSIGNED NOT NULL COMMENT 'An org unit of type centre',
    `fk_branchID` INT NOT NULL,
    `focus_areas` VARCHAR(1000) NULL DEFAULT NULL,
    `coordinator_staff_id` INT NULL DEFAULT NULL,
    `recognised_by` VARCHAR(200) NULL DEFAULT NULL,
    `recognition_no` VARCHAR(100) NULL DEFAULT NULL,
    `recognised_on` DATE NULL DEFAULT NULL,
    `valid_to` DATE NULL DEFAULT NULL,
    `updated_by` INT NOT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`org_unit_id`),
    KEY `idx_rsce_branch` (`fk_branchID`),
    KEY `idx_rsce_coordinator` (`coordinator_staff_id`),
    CONSTRAINT `fk_rsce_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsce_coordinator` FOREIGN KEY (`coordinator_staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rsce_dates` CHECK (`valid_to` IS NULL OR `recognised_on` IS NULL OR `valid_to` >= `recognised_on`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Research centre profile (M13-Q10).';

CREATE TABLE IF NOT EXISTS `uni_rsh_documents` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `proposal_id` INT UNSIGNED NULL DEFAULT NULL,
    `project_id` INT UNSIGNED NULL DEFAULT NULL,
    `consultancy_id` INT UNSIGNED NULL DEFAULT NULL,
    `ipr_id` INT UNSIGNED NULL DEFAULT NULL,
    `centre_id` INT UNSIGNED NULL DEFAULT NULL,
    `doc_kind` VARCHAR(40) NOT NULL COMMENT 'sanction_letter, agency_letter, signed_uc, clearance, proposal, ipr_paper, other ...',
    `title` VARCHAR(200) NULL DEFAULT NULL,
    `file_name` VARCHAR(200) NOT NULL,
    `file_path` VARCHAR(200) NOT NULL COMMENT 'Relative to secure/unirsh/',
    `mime` VARCHAR(100) NOT NULL,
    `size_bytes` INT UNSIGNED NOT NULL,
    `sha256` CHAR(64) NOT NULL,
    `uploaded_by` INT NOT NULL,
    `uploaded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_rsdc_path` (`file_path`),
    KEY `idx_rsdc_proposal` (`proposal_id`),
    KEY `idx_rsdc_project` (`project_id`),
    KEY `idx_rsdc_consultancy` (`consultancy_id`),
    KEY `idx_rsdc_ipr` (`ipr_id`),
    KEY `idx_rsdc_centre` (`centre_id`),
    CONSTRAINT `fk_rsdc_proposal` FOREIGN KEY (`proposal_id`) REFERENCES `uni_rsh_proposals` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsdc_project` FOREIGN KEY (`project_id`) REFERENCES `uni_rsh_projects` (`project_id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsdc_consultancy` FOREIGN KEY (`consultancy_id`) REFERENCES `uni_rsh_consultancies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsdc_ipr` FOREIGN KEY (`ipr_id`) REFERENCES `uni_rsh_iprs` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsdc_centre` FOREIGN KEY (`centre_id`) REFERENCES `uni_rsh_centres` (`org_unit_id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rsdc_owner` CHECK ((`proposal_id` IS NOT NULL) + (`project_id` IS NOT NULL) + (`consultancy_id` IS NOT NULL) + (`ipr_id` IS NOT NULL) + (`centre_id` IS NOT NULL) = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='M13 files (exactly one owner); never served directly.';

CREATE TABLE IF NOT EXISTS `uni_rsh_receipts` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `project_id` INT UNSIGNED NOT NULL,
    `receipt_kind` ENUM('instalment','interest','other') NOT NULL,
    `letter_no` VARCHAR(100) NULL DEFAULT NULL COMMENT 'Release / sanction letter',
    `letter_date` DATE NULL DEFAULT NULL,
    `received_on` DATE NOT NULL,
    `amount` DECIMAL(20,2) NOT NULL,
    `overhead_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Institutional share posted with this receipt',
    `spendable` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '0: refundable interest (held for the agency) or interest that goes to the university',
    `utr` VARCHAR(60) NULL DEFAULT NULL,
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `status` ENUM('posted','cancelled') NOT NULL DEFAULT 'posted',
    `posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `overhead_posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `cancel_posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `cancel_reason` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_rsrc_project` (`project_id`, `status`),
    KEY `idx_rsrc_posting` (`posting_id`),
    KEY `idx_rsrc_overhead` (`overhead_posting_id`),
    KEY `idx_rsrc_cancel` (`cancel_posting_id`),
    CONSTRAINT `fk_rsrc_project` FOREIGN KEY (`project_id`) REFERENCES `uni_rsh_projects` (`project_id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsrc_posting` FOREIGN KEY (`posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsrc_overhead` FOREIGN KEY (`overhead_posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsrc_cancel` FOREIGN KEY (`cancel_posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rsrc_amounts` CHECK (`amount` > 0 AND `overhead_amount` >= 0 AND `overhead_amount` <= `amount`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Money received for a project (M13-Q5): instalments, interest, other.';

CREATE TABLE IF NOT EXISTS `uni_rsh_revisions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `project_id` INT UNSIGNED NOT NULL,
    `revision_no` SMALLINT UNSIGNED NOT NULL,
    `kind` ENUM('reappropriation','additional_grant','cut','extension','pi_change') NOT NULL,
    `agency_letter_no` VARCHAR(100) NULL DEFAULT NULL,
    `agency_letter_date` DATE NULL DEFAULT NULL,
    `new_end_date` DATE NULL DEFAULT NULL,
    `new_pi_staff_id` INT NULL DEFAULT NULL,
    `effective_from` DATE NULL DEFAULT NULL COMMENT 'PI change',
    `reason` VARCHAR(1000) NOT NULL,
    `status` ENUM('draft','in_approval','approved','rejected','cancelled') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `decided_at` DATETIME NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_rsrv_no` (`project_id`, `revision_no`),
    KEY `idx_rsrv_status` (`fk_branchID`, `status`),
    KEY `idx_rsrv_pi` (`new_pi_staff_id`),
    KEY `idx_rsrv_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_rsrv_project` FOREIGN KEY (`project_id`) REFERENCES `uni_rsh_projects` (`project_id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsrv_pi` FOREIGN KEY (`new_pi_staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsrv_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rsrv_kind` CHECK ((`kind` = 'extension') = (`new_end_date` IS NOT NULL) AND (`kind` = 'pi_change') = (`new_pi_staff_id` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Changes during the life of a project (M13-Q7); M4 uni_rsh_revision.';

CREATE TABLE IF NOT EXISTS `uni_rsh_revision_lines` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `revision_id` INT UNSIGNED NOT NULL,
    `head_type_id` INT UNSIGNED NOT NULL,
    `year_no` TINYINT UNSIGNED NOT NULL,
    `delta` DECIMAL(20,2) NOT NULL COMMENT 'Signed change to the sanctioned amount',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_rsrvl_key` (`revision_id`, `head_type_id`, `year_no`),
    KEY `idx_rsrvl_head` (`head_type_id`),
    CONSTRAINT `fk_rsrvl_revision` FOREIGN KEY (`revision_id`) REFERENCES `uni_rsh_revisions` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_rsrvl_head` FOREIGN KEY (`head_type_id`) REFERENCES `uni_rsh_head_types` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rsrvl_values` CHECK (`year_no` BETWEEN 1 AND 10 AND `delta` <> 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Head changes of a revision.';

CREATE TABLE IF NOT EXISTS `uni_rsh_clearances` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `project_id` INT UNSIGNED NOT NULL,
    `kind` ENUM('human_ethics','animal_ethics','biosafety','other') NOT NULL,
    `ref_no` VARCHAR(100) NOT NULL,
    `issued_on` DATE NOT NULL,
    `valid_to` DATE NULL DEFAULT NULL,
    `document_id` INT UNSIGNED NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_rscl_project` (`project_id`),
    KEY `idx_rscl_document` (`document_id`),
    CONSTRAINT `fk_rscl_project` FOREIGN KEY (`project_id`) REFERENCES `uni_rsh_projects` (`project_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_rscl_document` FOREIGN KEY (`document_id`) REFERENCES `uni_rsh_documents` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rscl_dates` CHECK (`valid_to` IS NULL OR `valid_to` >= `issued_on`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Ethics, animal ethics and biosafety clearances of a project (M13-Q10).';

CREATE TABLE IF NOT EXISTS `uni_rsh_fellowship_rates` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `post` ENUM('jrf','srf','ra','project_associate','project_assistant','field_worker','other') NOT NULL,
    `effective_from` DATE NOT NULL,
    `monthly_amount` DECIMAL(20,2) NOT NULL,
    `hra_pct` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `remarks` VARCHAR(300) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_rsfr_key` (`fk_branchID`, `post`, `effective_from`),
    CONSTRAINT `chk_rsfr_values` CHECK (`monthly_amount` > 0 AND `hra_pct` BETWEEN 0 AND 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Fellowship / emolument rates by post from a date (M13-Q6); the university edits the sample.';

CREATE TABLE IF NOT EXISTS `uni_rsh_engagements` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `engagement_no` VARCHAR(30) NOT NULL,
    `project_id` INT UNSIGNED NOT NULL,
    `post` ENUM('jrf','srf','ra','project_associate','project_assistant','field_worker','other') NOT NULL,
    `post_title` VARCHAR(100) NULL DEFAULT NULL,
    `person_kind` ENUM('staff','student','outsider') NOT NULL,
    `staff_id` INT NULL DEFAULT NULL,
    `student_id` INT NULL DEFAULT NULL,
    `person_name` VARCHAR(150) NOT NULL,
    `pan` VARCHAR(10) NULL DEFAULT NULL,
    `bank_account` VARCHAR(30) NULL DEFAULT NULL,
    `ifsc` VARCHAR(11) NULL DEFAULT NULL,
    `bank_name` VARCHAR(100) NULL DEFAULT NULL,
    `from_date` DATE NOT NULL,
    `to_date` DATE NOT NULL,
    `monthly_amount` DECIMAL(20,2) NOT NULL,
    `hra_pct` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `rate_override_reason` VARCHAR(300) NULL DEFAULT NULL COMMENT 'Given when the amount differs from the rate list',
    `status` ENUM('draft','in_approval','active','ended','rejected','cancelled') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `letter_no` VARCHAR(40) NULL DEFAULT NULL,
    `ended_on` DATE NULL DEFAULT NULL,
    `end_reason` VARCHAR(300) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_rsen_no` (`fk_branchID`, `engagement_no`),
    KEY `idx_rsen_project` (`project_id`, `status`),
    KEY `idx_rsen_staff` (`staff_id`),
    KEY `idx_rsen_student` (`student_id`),
    KEY `idx_rsen_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_rsen_project` FOREIGN KEY (`project_id`) REFERENCES `uni_rsh_projects` (`project_id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsen_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsen_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsen_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rsen_person` CHECK ((`person_kind` = 'staff' AND `staff_id` IS NOT NULL AND `student_id` IS NULL) OR (`person_kind` = 'student' AND `student_id` IS NOT NULL AND `staff_id` IS NULL)
        OR (`person_kind` = 'outsider' AND `staff_id` IS NULL AND `student_id` IS NULL)),
    CONSTRAINT `chk_rsen_values` CHECK (`to_date` >= `from_date` AND `monthly_amount` > 0 AND `hra_pct` BETWEEN 0 AND 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Project staff and fellows (M13-Q6); M4 uni_rsh_engagement. Not on the school payroll.';

CREATE TABLE IF NOT EXISTS `uni_rsh_pay_sheets` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `project_id` INT UNSIGNED NOT NULL,
    `month` CHAR(7) NOT NULL COMMENT 'YYYY-MM',
    `status` ENUM('draft','in_approval','posted','rejected','cancelled') NOT NULL DEFAULT 'draft' COMMENT 'Approval posts the sheet',
    `total_gross` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `total_deductions` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `total_net` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `live_key` VARCHAR(20) GENERATED ALWAYS AS (IF(`status` IN ('rejected','cancelled'), NULL, CONCAT(`project_id`, ':', `month`))) STORED COMMENT 'One live sheet per project and month',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `posted_on` DATE NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_rsps_live` (`live_key`),
    KEY `idx_rsps_project` (`project_id`, `month`),
    KEY `idx_rsps_workflow` (`workflow_instance_id`),
    KEY `idx_rsps_posting` (`posting_id`),
    CONSTRAINT `fk_rsps_project` FOREIGN KEY (`project_id`) REFERENCES `uni_rsh_projects` (`project_id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsps_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsps_posting` FOREIGN KEY (`posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rsps_month` CHECK (`month` REGEXP '^[0-9]{4}-(0[1-9]|1[0-2])$'),
    CONSTRAINT `chk_rsps_totals` CHECK (`total_gross` >= 0 AND `total_deductions` >= 0 AND `total_net` = `total_gross` - `total_deductions`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Monthly pay sheet of project staff (M13-Q6); M4 uni_rsh_pay_sheet.';

CREATE TABLE IF NOT EXISTS `uni_rsh_pay_lines` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `sheet_id` INT UNSIGNED NOT NULL,
    `engagement_id` INT UNSIGNED NOT NULL,
    `days_payable` TINYINT UNSIGNED NOT NULL,
    `days_in_month` TINYINT UNSIGNED NOT NULL,
    `base_amount` DECIMAL(20,2) NOT NULL,
    `hra_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `gross` DECIMAL(20,2) NOT NULL,
    `tds` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `other_deduction` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `net` DECIMAL(20,2) NOT NULL,
    `payment_ref` VARCHAR(60) NULL DEFAULT NULL,
    `paid_on` DATE NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_rspl_key` (`sheet_id`, `engagement_id`),
    KEY `idx_rspl_engagement` (`engagement_id`),
    CONSTRAINT `fk_rspl_sheet` FOREIGN KEY (`sheet_id`) REFERENCES `uni_rsh_pay_sheets` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_rspl_engagement` FOREIGN KEY (`engagement_id`) REFERENCES `uni_rsh_engagements` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rspl_values` CHECK (`days_payable` <= `days_in_month` AND `days_in_month` BETWEEN 28 AND 31 AND `gross` = `base_amount` + `hra_amount`
        AND `tds` >= 0 AND `other_deduction` >= 0 AND `net` = `gross` - `tds` - `other_deduction` AND `net` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='One engagement on a pay sheet, pro-rated by days.';

CREATE TABLE IF NOT EXISTS `uni_rsh_utilisation_runs` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `project_id` INT UNSIGNED NOT NULL,
    `month` CHAR(7) NOT NULL,
    `run_no` TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'A later run of the same month posts only the difference',
    `revenue_to_date` DECIMAL(20,2) NOT NULL COMMENT 'Revenue spending to the month end, as recognised after this run',
    `capital_to_date` DECIMAL(20,2) NOT NULL,
    `revenue_delta` DECIMAL(20,2) NOT NULL,
    `capital_delta` DECIMAL(20,2) NOT NULL,
    `posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_rsut_key` (`project_id`, `month`, `run_no`),
    KEY `idx_rsut_posting` (`posting_id`),
    CONSTRAINT `fk_rsut_project` FOREIGN KEY (`project_id`) REFERENCES `uni_rsh_projects` (`project_id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsut_posting` FOREIGN KEY (`posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rsut_month` CHECK (`month` REGEXP '^[0-9]{4}-(0[1-9]|1[0-2])$' AND `run_no` >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Grant utilisation journal per project and month (M13-Q5): Dr project grant, Cr grant income / capital fund.';

CREATE TABLE IF NOT EXISTS `uni_rsh_ucs` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `uc_no` VARCHAR(30) NOT NULL,
    `project_id` INT UNSIGNED NOT NULL,
    `period_from` DATE NOT NULL,
    `period_to` DATE NOT NULL,
    `is_final` TINYINT(1) NOT NULL DEFAULT 0,
    `opening_balance` DECIMAL(20,2) NOT NULL,
    `received` DECIMAL(20,2) NOT NULL,
    `interest` DECIMAL(20,2) NOT NULL,
    `utilised` DECIMAL(20,2) NOT NULL,
    `closing_balance` DECIMAL(20,2) NOT NULL,
    `committed` DECIMAL(20,2) NOT NULL,
    `late_postings` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Spending posted into earlier approved UC periods after their approval',
    `status` ENUM('draft','in_approval','approved','rejected','cancelled') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `approved_at` DATETIME NULL DEFAULT NULL,
    `signed_document_id` INT UNSIGNED NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_rsuc_no` (`fk_branchID`, `uc_no`),
    KEY `idx_rsuc_project` (`project_id`, `status`),
    KEY `idx_rsuc_workflow` (`workflow_instance_id`),
    KEY `idx_rsuc_document` (`signed_document_id`),
    CONSTRAINT `fk_rsuc_project` FOREIGN KEY (`project_id`) REFERENCES `uni_rsh_projects` (`project_id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsuc_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsuc_document` FOREIGN KEY (`signed_document_id`) REFERENCES `uni_rsh_documents` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rsuc_period` CHECK (`period_to` >= `period_from`),
    CONSTRAINT `chk_rsuc_balance` CHECK (`closing_balance` = `opening_balance` + `received` + `interest` - `utilised`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Utilisation Certificate (GFR 12-A) with its Statement of Expenditure (M13-Q7); figures frozen on approval; M4 uni_rsh_utilisation.';

CREATE TABLE IF NOT EXISTS `uni_rsh_uc_lines` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `uc_id` INT UNSIGNED NOT NULL,
    `head_type_id` INT UNSIGNED NOT NULL,
    `sanctioned` DECIMAL(20,2) NOT NULL COMMENT 'Total sanction of the head',
    `spent_before` DECIMAL(20,2) NOT NULL,
    `spent_period` DECIMAL(20,2) NOT NULL,
    `committed` DECIMAL(20,2) NOT NULL,
    `balance` DECIMAL(20,2) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_rsucl_key` (`uc_id`, `head_type_id`),
    KEY `idx_rsucl_head` (`head_type_id`),
    CONSTRAINT `fk_rsucl_uc` FOREIGN KEY (`uc_id`) REFERENCES `uni_rsh_ucs` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_rsucl_head` FOREIGN KEY (`head_type_id`) REFERENCES `uni_rsh_head_types` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Statement of Expenditure by agency head.';

CREATE TABLE IF NOT EXISTS `uni_rsh_refunds` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `project_id` INT UNSIGNED NOT NULL,
    `refunded_on` DATE NOT NULL,
    `unspent_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `interest_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `agency_ref` VARCHAR(100) NULL DEFAULT NULL,
    `utr` VARCHAR(60) NULL DEFAULT NULL,
    `status` ENUM('posted','cancelled') NOT NULL DEFAULT 'posted',
    `posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `cancel_posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_rsrf_project` (`project_id`, `status`),
    KEY `idx_rsrf_posting` (`posting_id`),
    KEY `idx_rsrf_cancel` (`cancel_posting_id`),
    CONSTRAINT `fk_rsrf_project` FOREIGN KEY (`project_id`) REFERENCES `uni_rsh_projects` (`project_id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsrf_posting` FOREIGN KEY (`posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsrf_cancel` FOREIGN KEY (`cancel_posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rsrf_amounts` CHECK (`unspent_amount` >= 0 AND `interest_amount` >= 0 AND `unspent_amount` + `interest_amount` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Unspent balance and refundable interest returned to the agency (M13-Q5, Q7).';

CREATE TABLE IF NOT EXISTS `uni_rsh_consultants` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `consultancy_id` INT UNSIGNED NOT NULL,
    `staff_id` INT NOT NULL,
    `share_pct` DECIMAL(5,2) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_rscm_staff` (`consultancy_id`, `staff_id`),
    KEY `idx_rscm_staff` (`staff_id`),
    CONSTRAINT `fk_rscm_consultancy` FOREIGN KEY (`consultancy_id`) REFERENCES `uni_rsh_consultancies` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_rscm_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rscm_share` CHECK (`share_pct` > 0 AND `share_pct` <= 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Consultants and their share of the people part (shares add up to 100).';

CREATE TABLE IF NOT EXISTS `uni_rsh_cons_invoices` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `consultancy_id` INT UNSIGNED NOT NULL,
    `invoice_no` VARCHAR(30) NOT NULL,
    `invoice_date` DATE NOT NULL,
    `description` VARCHAR(500) NULL DEFAULT NULL,
    `taxable_amount` DECIMAL(20,2) NOT NULL,
    `gst_amount` DECIMAL(20,2) NOT NULL,
    `total` DECIMAL(20,2) NOT NULL,
    `received_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Gross received, TDS deducted by the client included',
    `status` ENUM('issued','part_paid','paid','cancelled') NOT NULL DEFAULT 'issued',
    `cancel_reason` VARCHAR(300) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_rsci_no` (`fk_branchID`, `invoice_no`),
    KEY `idx_rsci_consultancy` (`consultancy_id`, `status`),
    CONSTRAINT `fk_rsci_consultancy` FOREIGN KEY (`consultancy_id`) REFERENCES `uni_rsh_consultancies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rsci_amounts` CHECK (`taxable_amount` > 0 AND `gst_amount` >= 0 AND `total` = `taxable_amount` + `gst_amount` AND `received_amount` >= 0 AND `received_amount` <= `total`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Consultancy invoices in the M13 series (M13-Q8).';

CREATE TABLE IF NOT EXISTS `uni_rsh_distributions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `kind` ENUM('consultancy','royalty') NOT NULL,
    `consultancy_id` INT UNSIGNED NULL DEFAULT NULL,
    `ipr_id` INT UNSIGNED NULL DEFAULT NULL,
    `gross_received` DECIMAL(20,2) NOT NULL COMMENT 'Receipts in this distribution, GST excluded',
    `expenses` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Direct expenses tagged to the assignment (consultancy)',
    `net` DECIMAL(20,2) NOT NULL,
    `institution_pct` DECIMAL(5,2) NOT NULL,
    `institution_amount` DECIMAL(20,2) NOT NULL,
    `people_amount` DECIMAL(20,2) NOT NULL,
    `status` ENUM('draft','in_approval','posted','rejected','cancelled') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_rsds_consultancy` (`consultancy_id`),
    KEY `idx_rsds_ipr` (`ipr_id`),
    KEY `idx_rsds_status` (`fk_branchID`, `status`),
    KEY `idx_rsds_workflow` (`workflow_instance_id`),
    KEY `idx_rsds_posting` (`posting_id`),
    CONSTRAINT `fk_rsds_consultancy` FOREIGN KEY (`consultancy_id`) REFERENCES `uni_rsh_consultancies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsds_ipr` FOREIGN KEY (`ipr_id`) REFERENCES `uni_rsh_iprs` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsds_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsds_posting` FOREIGN KEY (`posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rsds_owner` CHECK ((`kind` = 'consultancy' AND `consultancy_id` IS NOT NULL AND `ipr_id` IS NULL) OR (`kind` = 'royalty' AND `ipr_id` IS NOT NULL AND `consultancy_id` IS NULL)),
    CONSTRAINT `chk_rsds_amounts` CHECK (`gross_received` >= 0 AND `expenses` >= 0 AND `net` >= 0 AND `institution_pct` BETWEEN 0 AND 100 AND `institution_amount` >= 0 AND `people_amount` >= 0
        AND `institution_amount` + `people_amount` = `net`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Consultancy or royalty shares paid to people (M13-Q8, Q9); M4 uni_rsh_distribution.';

CREATE TABLE IF NOT EXISTS `uni_rsh_distribution_lines` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `distribution_id` INT UNSIGNED NOT NULL,
    `staff_id` INT NULL DEFAULT NULL,
    `person_name` VARCHAR(200) NOT NULL,
    `share_pct` DECIMAL(5,2) NOT NULL,
    `gross` DECIMAL(20,2) NOT NULL,
    `tds` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `net` DECIMAL(20,2) NOT NULL,
    `payment_ref` VARCHAR(60) NULL DEFAULT NULL,
    `paid_on` DATE NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_rsdl_distribution` (`distribution_id`),
    KEY `idx_rsdl_staff` (`staff_id`),
    CONSTRAINT `fk_rsdl_distribution` FOREIGN KEY (`distribution_id`) REFERENCES `uni_rsh_distributions` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_rsdl_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rsdl_amounts` CHECK (`share_pct` > 0 AND `share_pct` <= 100 AND `gross` >= 0 AND `tds` >= 0 AND `net` = `gross` - `tds` AND `net` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='One person in a distribution.';

CREATE TABLE IF NOT EXISTS `uni_rsh_cons_receipts` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `invoice_id` INT UNSIGNED NOT NULL,
    `received_on` DATE NOT NULL,
    `amount` DECIMAL(20,2) NOT NULL COMMENT 'Gross: bank credit + TDS deducted by the client',
    `tds_by_client` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `gst_part` DECIMAL(20,2) NOT NULL COMMENT 'GST share of the amount',
    `utr` VARCHAR(60) NULL DEFAULT NULL,
    `status` ENUM('posted','cancelled') NOT NULL DEFAULT 'posted',
    `posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `cancel_posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `distribution_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Live distribution that took this receipt',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_rscr_invoice` (`invoice_id`, `status`),
    KEY `idx_rscr_posting` (`posting_id`),
    KEY `idx_rscr_cancel` (`cancel_posting_id`),
    KEY `idx_rscr_distribution` (`distribution_id`),
    CONSTRAINT `fk_rscr_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `uni_rsh_cons_invoices` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rscr_posting` FOREIGN KEY (`posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rscr_cancel` FOREIGN KEY (`cancel_posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rscr_distribution` FOREIGN KEY (`distribution_id`) REFERENCES `uni_rsh_distributions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rscr_amounts` CHECK (`amount` > 0 AND `tds_by_client` >= 0 AND `tds_by_client` < `amount` AND `gst_part` >= 0 AND `gst_part` <= `amount`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Money received against a consultancy invoice (M13-Q8).';

CREATE TABLE IF NOT EXISTS `uni_rsh_ipr_inventors` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `ipr_id` INT UNSIGNED NOT NULL,
    `inventor_order` TINYINT UNSIGNED NOT NULL,
    `staff_id` INT NULL DEFAULT NULL,
    `student_id` INT NULL DEFAULT NULL,
    `external_name` VARCHAR(200) NULL DEFAULT NULL,
    `share_pct` DECIMAL(5,2) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_rsii_order` (`ipr_id`, `inventor_order`),
    UNIQUE KEY `uk_rsii_staff` (`ipr_id`, `staff_id`),
    UNIQUE KEY `uk_rsii_student` (`ipr_id`, `student_id`),
    KEY `idx_rsii_staff` (`staff_id`),
    KEY `idx_rsii_student` (`student_id`),
    CONSTRAINT `fk_rsii_ipr` FOREIGN KEY (`ipr_id`) REFERENCES `uni_rsh_iprs` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_rsii_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsii_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rsii_who` CHECK ((`staff_id` IS NOT NULL) + (`student_id` IS NOT NULL) + (`external_name` IS NOT NULL) = 1 AND `inventor_order` > 0 AND `share_pct` >= 0 AND `share_pct` <= 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Inventors / creators with their share of the inventors part.';

CREATE TABLE IF NOT EXISTS `uni_rsh_ipr_events` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `ipr_id` INT UNSIGNED NOT NULL,
    `event_kind` ENUM('status','renewal','note') NOT NULL,
    `status_to` ENUM('drafted','filed','published','examined','granted','refused','abandoned','lapsed') NULL DEFAULT NULL,
    `event_date` DATE NOT NULL,
    `ref_no` VARCHAR(100) NULL DEFAULT NULL,
    `amount` DECIMAL(20,2) NULL DEFAULT NULL COMMENT 'Renewal or office fee, for the record',
    `next_due` DATE NULL DEFAULT NULL COMMENT 'Renewal: the next renewal date',
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `document_id` INT UNSIGNED NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_rsie_ipr` (`ipr_id`, `event_date`),
    KEY `idx_rsie_document` (`document_id`),
    CONSTRAINT `fk_rsie_ipr` FOREIGN KEY (`ipr_id`) REFERENCES `uni_rsh_iprs` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsie_document` FOREIGN KEY (`document_id`) REFERENCES `uni_rsh_documents` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rsie_kind` CHECK ((`event_kind` = 'status') = (`status_to` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='IPR status history and renewals (append-only: triggers block UPDATE and DELETE).';

CREATE TABLE IF NOT EXISTS `uni_rsh_ipr_licences` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `ipr_id` INT UNSIGNED NOT NULL,
    `licensee_id` INT UNSIGNED NOT NULL,
    `licence_kind` ENUM('exclusive','non_exclusive','assignment') NOT NULL,
    `signed_on` DATE NOT NULL,
    `valid_to` DATE NULL DEFAULT NULL,
    `upfront_fee` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `royalty_terms` VARCHAR(500) NULL DEFAULT NULL,
    `status` ENUM('active','ended') NOT NULL DEFAULT 'active',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_rsil_ipr` (`ipr_id`),
    KEY `idx_rsil_licensee` (`licensee_id`),
    CONSTRAINT `fk_rsil_ipr` FOREIGN KEY (`ipr_id`) REFERENCES `uni_rsh_iprs` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsil_licensee` FOREIGN KEY (`licensee_id`) REFERENCES `uni_rsh_agencies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rsil_values` CHECK (`upfront_fee` >= 0 AND (`valid_to` IS NULL OR `valid_to` >= `signed_on`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Licences of an IPR.';

CREATE TABLE IF NOT EXISTS `uni_rsh_royalty_receipts` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `licence_id` INT UNSIGNED NOT NULL,
    `received_on` DATE NOT NULL,
    `amount` DECIMAL(20,2) NOT NULL,
    `utr` VARCHAR(60) NULL DEFAULT NULL,
    `remarks` VARCHAR(300) NULL DEFAULT NULL,
    `status` ENUM('posted','cancelled') NOT NULL DEFAULT 'posted',
    `posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `cancel_posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `distribution_id` INT UNSIGNED NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_rsry_licence` (`licence_id`, `status`),
    KEY `idx_rsry_posting` (`posting_id`),
    KEY `idx_rsry_cancel` (`cancel_posting_id`),
    KEY `idx_rsry_distribution` (`distribution_id`),
    CONSTRAINT `fk_rsry_licence` FOREIGN KEY (`licence_id`) REFERENCES `uni_rsh_ipr_licences` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsry_posting` FOREIGN KEY (`posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsry_cancel` FOREIGN KEY (`cancel_posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsry_distribution` FOREIGN KEY (`distribution_id`) REFERENCES `uni_rsh_distributions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rsry_amount` CHECK (`amount` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Licence fees and royalty received (M13-Q9).';

CREATE TABLE IF NOT EXISTS `uni_rsh_output_ids` (
    `output_id` INT UNSIGNED NOT NULL,
    `scopus_eid` VARCHAR(40) NULL DEFAULT NULL,
    `wos_id` VARCHAR(40) NULL DEFAULT NULL,
    `pubmed_id` VARCHAR(20) NULL DEFAULT NULL,
    `care_group` ENUM('I','II') NULL DEFAULT NULL COMMENT 'UGC-CARE group',
    `quartile` ENUM('Q1','Q2','Q3','Q4') NULL DEFAULT NULL,
    `citations` INT UNSIGNED NULL DEFAULT NULL,
    `citations_as_of` DATE NULL DEFAULT NULL,
    `research_verified_by` INT NULL DEFAULT NULL COMMENT 'Research cell verification (M13-Q10)',
    `research_verified_at` DATETIME NULL DEFAULT NULL,
    `updated_by` INT NULL DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`output_id`),
    UNIQUE KEY `uk_rsoi_scopus` (`scopus_eid`),
    UNIQUE KEY `uk_rsoi_wos` (`wos_id`),
    CONSTRAINT `fk_rsoi_output` FOREIGN KEY (`output_id`) REFERENCES `uni_research_outputs` (`id`) ON DELETE CASCADE,
    CONSTRAINT `chk_rsoi_citations` CHECK (`citations` IS NULL OR `citations_as_of` IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Index IDs and citations of a U11a research output (M13-Q10).';

CREATE TABLE IF NOT EXISTS `uni_rsh_author_students` (
    `output_id` INT UNSIGNED NOT NULL,
    `author_order` TINYINT UNSIGNED NOT NULL COMMENT 'The author row with this order (an external name) is this student',
    `student_id` INT NOT NULL,
    PRIMARY KEY (`output_id`, `author_order`),
    UNIQUE KEY `uk_rsas_student` (`output_id`, `student_id`),
    KEY `idx_rsas_student` (`student_id`),
    CONSTRAINT `fk_rsas_output` FOREIGN KEY (`output_id`) REFERENCES `uni_research_outputs` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_rsas_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Student authors of an output, keyed by author order so U11a author edits keep the link.';

CREATE TABLE IF NOT EXISTS `uni_rsh_output_links` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `output_id` INT UNSIGNED NOT NULL,
    `project_id` INT UNSIGNED NULL DEFAULT NULL,
    `ipr_id` INT UNSIGNED NULL DEFAULT NULL,
    `consultancy_id` INT UNSIGNED NULL DEFAULT NULL,
    `is_generated` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1: M13 made and keeps this output (project, consultancy or IPR record)',
    `gen_key` VARCHAR(30) GENERATED ALWAYS AS (IF(`is_generated` = 1, CONCAT_WS(':', IFNULL(`project_id`, ''), IFNULL(`ipr_id`, ''), IFNULL(`consultancy_id`, '')), NULL)) STORED,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_rsol_project` (`output_id`, `project_id`),
    UNIQUE KEY `uk_rsol_ipr` (`output_id`, `ipr_id`),
    UNIQUE KEY `uk_rsol_consultancy` (`output_id`, `consultancy_id`),
    UNIQUE KEY `uk_rsol_generated` (`gen_key`),
    KEY `idx_rsol_project` (`project_id`),
    KEY `idx_rsol_ipr` (`ipr_id`),
    KEY `idx_rsol_consultancy` (`consultancy_id`),
    CONSTRAINT `fk_rsol_output` FOREIGN KEY (`output_id`) REFERENCES `uni_research_outputs` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_rsol_project` FOREIGN KEY (`project_id`) REFERENCES `uni_fin_projects` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsol_ipr` FOREIGN KEY (`ipr_id`) REFERENCES `uni_rsh_iprs` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rsol_consultancy` FOREIGN KEY (`consultancy_id`) REFERENCES `uni_rsh_consultancies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rsol_one` CHECK ((`project_id` IS NOT NULL) + (`ipr_id` IS NOT NULL) + (`consultancy_id` IS NOT NULL) = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Outputs linked to projects, IPR and consultancy; generated rows are the outputs M13 makes for U11a.';

CREATE TABLE IF NOT EXISTS `uni_rsh_imports` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `source` ENUM('scopus','wos','generic') NOT NULL,
    `file_name` VARCHAR(200) NOT NULL,
    `rows_total` INT UNSIGNED NOT NULL DEFAULT 0,
    `updated_rows` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_rows` INT UNSIGNED NOT NULL DEFAULT 0,
    `skipped_rows` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_rsim_branch` (`fk_branchID`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='CSV imports of publications (M13-Q10).';

CREATE TABLE IF NOT EXISTS `uni_rsh_import_rows` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `import_id` INT UNSIGNED NOT NULL,
    `row_no` INT UNSIGNED NOT NULL,
    `doi` VARCHAR(150) NULL DEFAULT NULL,
    `title` VARCHAR(500) NULL DEFAULT NULL,
    `outcome` ENUM('updated','created','skipped','error') NOT NULL,
    `output_id` INT UNSIGNED NULL DEFAULT NULL,
    `message` VARCHAR(300) NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_rsir_row` (`import_id`, `row_no`),
    KEY `idx_rsir_output` (`output_id`),
    CONSTRAINT `fk_rsir_import` FOREIGN KEY (`import_id`) REFERENCES `uni_rsh_imports` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_rsir_output` FOREIGN KEY (`output_id`) REFERENCES `uni_research_outputs` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='What happened to each row of an import.';

CREATE TABLE IF NOT EXISTS `uni_rsh_centre_members` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `org_unit_id` INT UNSIGNED NOT NULL,
    `staff_id` INT NOT NULL,
    `role` ENUM('coordinator','member','associate') NOT NULL DEFAULT 'member',
    `from_date` DATE NOT NULL,
    `to_date` DATE NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_rscem_key` (`org_unit_id`, `staff_id`, `from_date`),
    KEY `idx_rscem_staff` (`staff_id`),
    CONSTRAINT `fk_rscem_centre` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_rsh_centres` (`org_unit_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_rscem_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_rscem_dates` CHECK (`to_date` IS NULL OR `to_date` >= `from_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Members of a research centre.';

CREATE TABLE IF NOT EXISTS `uni_rsh_centre_assets` (
    `org_unit_id` INT UNSIGNED NOT NULL,
    `asset_id` INT UNSIGNED NOT NULL,
    `remarks` VARCHAR(300) NULL DEFAULT NULL,
    PRIMARY KEY (`org_unit_id`, `asset_id`),
    KEY `idx_rscea_asset` (`asset_id`),
    CONSTRAINT `fk_rscea_centre` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_rsh_centres` (`org_unit_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_rscea_asset` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Major facilities of a research centre (M11 assets).';

CREATE TABLE IF NOT EXISTS `proc_requisition_line_projects` (
    `line_id` INT UNSIGNED NOT NULL,
    `project_id` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`line_id`),
    KEY `idx_prlp_project` (`project_id`),
    CONSTRAINT `fk_prlp_line` FOREIGN KEY (`line_id`) REFERENCES `proc_requisition_lines` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_prlp_project` FOREIGN KEY (`project_id`) REFERENCES `uni_fin_projects` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Project tag of an M8 requisition line (M13-Q4); carried to the order, invoice and asset. proc_requisition_lines is not altered.';

DROP TRIGGER IF EXISTS `trg_rsie_no_update`;
CREATE TRIGGER `trg_rsie_no_update` BEFORE UPDATE ON `uni_rsh_ipr_events` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_rsh_ipr_events is append-only: rows cannot be changed';
DROP TRIGGER IF EXISTS `trg_rsie_no_delete`;
CREATE TRIGGER `trg_rsie_no_delete` BEFORE DELETE ON `uni_rsh_ipr_events` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_rsh_ipr_events is append-only: rows cannot be deleted';

-- @down
DROP TABLE IF EXISTS `proc_requisition_line_projects`;
DROP TABLE IF EXISTS `uni_rsh_centre_assets`;
DROP TABLE IF EXISTS `uni_rsh_centre_members`;
DROP TABLE IF EXISTS `uni_rsh_import_rows`;
DROP TABLE IF EXISTS `uni_rsh_imports`;
DROP TABLE IF EXISTS `uni_rsh_output_links`;
DROP TABLE IF EXISTS `uni_rsh_author_students`;
DROP TABLE IF EXISTS `uni_rsh_output_ids`;
DROP TABLE IF EXISTS `uni_rsh_royalty_receipts`;
DROP TABLE IF EXISTS `uni_rsh_ipr_licences`;
DROP TABLE IF EXISTS `uni_rsh_ipr_events`;
DROP TABLE IF EXISTS `uni_rsh_ipr_inventors`;
DROP TABLE IF EXISTS `uni_rsh_cons_receipts`;
DROP TABLE IF EXISTS `uni_rsh_distribution_lines`;
DROP TABLE IF EXISTS `uni_rsh_distributions`;
DROP TABLE IF EXISTS `uni_rsh_cons_invoices`;
DROP TABLE IF EXISTS `uni_rsh_consultants`;
DROP TABLE IF EXISTS `uni_rsh_refunds`;
DROP TABLE IF EXISTS `uni_rsh_uc_lines`;
DROP TABLE IF EXISTS `uni_rsh_ucs`;
DROP TABLE IF EXISTS `uni_rsh_utilisation_runs`;
DROP TABLE IF EXISTS `uni_rsh_pay_lines`;
DROP TABLE IF EXISTS `uni_rsh_pay_sheets`;
DROP TABLE IF EXISTS `uni_rsh_engagements`;
DROP TABLE IF EXISTS `uni_rsh_fellowship_rates`;
DROP TABLE IF EXISTS `uni_rsh_clearances`;
DROP TABLE IF EXISTS `uni_rsh_documents`;
DROP TABLE IF EXISTS `uni_rsh_iprs`;
DROP TABLE IF EXISTS `uni_rsh_centres`;
DROP TABLE IF EXISTS `uni_rsh_consultancies`;
DROP TABLE IF EXISTS `uni_rsh_revision_lines`;
DROP TABLE IF EXISTS `uni_rsh_revisions`;
DROP TABLE IF EXISTS `uni_rsh_receipts`;
DROP TABLE IF EXISTS `uni_rsh_project_heads`;
DROP TABLE IF EXISTS `uni_rsh_project_people`;
DROP TABLE IF EXISTS `uni_rsh_projects`;
DROP TABLE IF EXISTS `uni_rsh_proposal_heads`;
DROP TABLE IF EXISTS `uni_rsh_proposal_people`;
DROP TABLE IF EXISTS `uni_rsh_proposals`;
DROP TABLE IF EXISTS `uni_rsh_head_type_budget_heads`;
DROP TABLE IF EXISTS `uni_rsh_head_types`;
DROP TABLE IF EXISTS `uni_rsh_agencies`;
DROP TABLE IF EXISTS `uni_rsh_settings`;
DELETE IGNORE FROM `uni_positions` WHERE `code` IN ('dean_research', 'research_officer');
