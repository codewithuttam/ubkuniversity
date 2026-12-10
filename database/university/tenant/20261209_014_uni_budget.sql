-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Owner approved M6-Q1..Q10 as recommended on 2026-12-09 (docs/university/E4_M6_Budget_Management_Design.html).
-- On approval: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline), after 20261209_013.
-- =====================================================================================================
-- @name: University budgets: control settings, budget calendar, unit proposals, allocations, revisions / transfers / carry-forward, commitments, budget event ledger
-- @module: ERP
-- @type: schema
-- @risk: low
-- @release: university-1.9
-- @description: Module M6 (finance phase E4). Budgets on top of the M5 tags; the existing accounts are not altered and no school screen changes. uni_bud_head_settings: over-budget control per budget head (block / warn / allow with approval through the M4 chain uni_budget_override) and the warning % (children inherit). uni_bud_fund_settings: whether a fund carries unspent budget into the next year. uni_bud_calendars: one budget calendar per uni_fin_years row (submission window, instructions, draft / open / closed / finalised). uni_bud_proposals + uni_bud_proposal_lines: a unit's budget proposal (head + fund + amount asked, approved amount set by the budget office), approved through uni_budget_proposal; at most one live proposal per unit and calendar. uni_bud_allocations: the budget, unique per financial year + org unit + budget head + fund, with running totals (original, supplementary, reduction, transfers, carried in / out, committed) and active / frozen. uni_bud_changes + uni_bud_change_lines: supplementary, reduction and transfer requests (chains uni_budget_revision / uni_budget_transfer) and the year-end carry-forward (uni_budget_revision). uni_bud_commitments: money set aside for a source document line (unique source module + document + line), memo only (D13), nothing goes to the books. uni_bud_events: the append-only movement ledger (the requirements' budget_commitment_events); the allocation totals always equal the sum of its events; triggers refuse UPDATE and DELETE; a unique event key makes each step happen once. Also adds one index (budget head, unit, fund, voucher) to the M5 table uni_fin_entry_dimensions so actual spending is read quickly. Real foreign keys everywhere; actors (admin login or staff) have no FK, as in M4.
-- @prerequisites: [{"type":"table_exists","table":"uni_fin_years"},{"type":"table_exists","table":"uni_fin_budget_heads"},{"type":"table_exists","table":"uni_fin_funds"},{"type":"table_exists","table":"uni_fin_entry_dimensions"},{"type":"table_exists","table":"uni_org_units"},{"type":"table_exists","table":"uni_workflow_instances"}]
-- @verify: [{"type":"table_exists","table":"uni_bud_head_settings"},{"type":"table_exists","table":"uni_bud_fund_settings"},{"type":"table_exists","table":"uni_bud_calendars"},{"type":"table_exists","table":"uni_bud_proposals"},{"type":"table_exists","table":"uni_bud_proposal_lines"},{"type":"table_exists","table":"uni_bud_allocations"},{"type":"table_exists","table":"uni_bud_changes"},{"type":"table_exists","table":"uni_bud_change_lines"},{"type":"table_exists","table":"uni_bud_commitments"},{"type":"table_exists","table":"uni_bud_events"},{"type":"index_exists","table":"uni_bud_allocations","index":"uk_uba_key"},{"type":"index_exists","table":"uni_bud_events","index":"uk_ube_key"},{"type":"index_exists","table":"uni_fin_entry_dimensions","index":"idx_ufed_budget_actual"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"uni_bud_head_settings"},{"type":"table_not_exists","table":"uni_bud_fund_settings"},{"type":"table_not_exists","table":"uni_bud_calendars"},{"type":"table_not_exists","table":"uni_bud_proposals"},{"type":"table_not_exists","table":"uni_bud_proposal_lines"},{"type":"table_not_exists","table":"uni_bud_allocations"},{"type":"table_not_exists","table":"uni_bud_changes"},{"type":"table_not_exists","table":"uni_bud_change_lines"},{"type":"table_not_exists","table":"uni_bud_commitments"},{"type":"table_not_exists","table":"uni_bud_events"}]
-- @recovery: CREATE TABLE uses IF NOT EXISTS and the triggers are dropped before being created. The last statement (CREATE INDEX on uni_fin_entry_dimensions) cannot be repeated, so after a partial failure retry with mode resume, not full; if it fails because the index already exists, the migration is complete. errno 150 means a M5 table is missing in that tenant: run 013 first. Rollback drops the ten uni_bud_* tables and the added index; vouchers and M5 tags are not touched. Roll back 014 before 013. To clean test rows from uni_bud_events an operator must drop trg_ube_no_update / trg_ube_no_delete by hand and recreate them afterwards.
-- @up
CREATE TABLE IF NOT EXISTS `uni_bud_head_settings` (
    `budget_head_id` INT UNSIGNED NOT NULL,
    `fk_branchID` INT NOT NULL,
    `control_mode` ENUM('block','warn','approval') NOT NULL DEFAULT 'block' COMMENT 'Over-budget behaviour (D11); sub-heads without a row use the nearest parent',
    `warn_percent` TINYINT UNSIGNED NOT NULL DEFAULT 90 COMMENT 'Warn when use reaches this % of the budget',
    `updated_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`budget_head_id`),
    KEY `idx_ubhs_branch` (`fk_branchID`),
    CONSTRAINT `fk_ubhs_head` FOREIGN KEY (`budget_head_id`) REFERENCES `uni_fin_budget_heads` (`id`) ON DELETE CASCADE,
    CONSTRAINT `chk_ubhs_warn` CHECK (`warn_percent` BETWEEN 1 AND 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Over-budget control per budget head (M6-Q6).';

CREATE TABLE IF NOT EXISTS `uni_bud_fund_settings` (
    `fund_id` INT UNSIGNED NOT NULL,
    `fk_branchID` INT NOT NULL,
    `carry_unspent` TINYINT(1) NOT NULL COMMENT 'Unspent budget moves to the next year (no row: yes for earmarked / plan grants, no otherwise)',
    `updated_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`fund_id`),
    KEY `idx_ubfs_branch` (`fk_branchID`),
    CONSTRAINT `fk_ubfs_fund` FOREIGN KEY (`fund_id`) REFERENCES `uni_fin_funds` (`id`) ON DELETE CASCADE,
    CONSTRAINT `chk_ubfs_flag` CHECK (`carry_unspent` IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Carry-forward rule per fund (M6-Q8).';

CREATE TABLE IF NOT EXISTS `uni_bud_calendars` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `year_id` INT UNSIGNED NOT NULL COMMENT 'The financial year being budgeted',
    `submit_from` DATE NOT NULL,
    `submit_to` DATE NOT NULL,
    `instructions` VARCHAR(2000) NULL DEFAULT NULL,
    `status` ENUM('draft','open','closed','finalised') NOT NULL DEFAULT 'draft',
    `finalised_at` DATETIME NULL DEFAULT NULL,
    `finalised_by` INT NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ubc_year` (`year_id`),
    KEY `idx_ubc_branch` (`fk_branchID`, `status`),
    CONSTRAINT `fk_ubc_year` FOREIGN KEY (`year_id`) REFERENCES `uni_fin_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ubc_dates` CHECK (`submit_to` >= `submit_from`),
    CONSTRAINT `chk_ubc_final` CHECK (`status` <> 'finalised' OR (`finalised_at` IS NOT NULL AND `finalised_by` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Budget calendar, one per financial year (M6-Q3).';

CREATE TABLE IF NOT EXISTS `uni_bud_proposals` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `calendar_id` INT UNSIGNED NOT NULL,
    `org_unit_id` INT UNSIGNED NOT NULL,
    `version_no` TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'A new version after a rejection or cancellation',
    `status` ENUM('draft','pending','returned','approved','rejected','cancelled') NOT NULL DEFAULT 'draft',
    `live_unit_id` INT UNSIGNED GENERATED ALWAYS AS (IF(`status` IN ('draft','pending','returned','approved'), `org_unit_id`, NULL)) STORED COMMENT 'One live proposal per unit and calendar',
    `total_requested` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `total_approved` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Approved amount of each line, else the amount asked',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'M4 uni_budget_proposal',
    `remarks` VARCHAR(1000) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `submitted_by` INT NULL DEFAULT NULL,
    `submitted_at` DATETIME NULL DEFAULT NULL,
    `decided_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ubp_version` (`calendar_id`, `org_unit_id`, `version_no`),
    UNIQUE KEY `uk_ubp_live` (`calendar_id`, `live_unit_id`),
    KEY `idx_ubp_unit` (`org_unit_id`),
    KEY `idx_ubp_status` (`fk_branchID`, `status`),
    KEY `idx_ubp_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_ubp_calendar` FOREIGN KEY (`calendar_id`) REFERENCES `uni_bud_calendars` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ubp_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ubp_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ubp_amounts` CHECK (`total_requested` >= 0 AND `total_approved` >= 0),
    CONSTRAINT `chk_ubp_version` CHECK (`version_no` >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Budget proposal of one unit for one calendar (M6-Q3).';

CREATE TABLE IF NOT EXISTS `uni_bud_proposal_lines` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `proposal_id` INT UNSIGNED NOT NULL,
    `budget_head_id` INT UNSIGNED NOT NULL,
    `fund_id` INT UNSIGNED NOT NULL,
    `requested_amount` DECIMAL(20,2) NOT NULL,
    `approved_amount` DECIMAL(20,2) NULL DEFAULT NULL COMMENT 'Set by the budget office while in approval; NULL = as asked',
    `justification` VARCHAR(1000) NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ubpl_key` (`proposal_id`, `budget_head_id`, `fund_id`),
    KEY `idx_ubpl_head` (`budget_head_id`),
    KEY `idx_ubpl_fund` (`fund_id`),
    CONSTRAINT `fk_ubpl_proposal` FOREIGN KEY (`proposal_id`) REFERENCES `uni_bud_proposals` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ubpl_head` FOREIGN KEY (`budget_head_id`) REFERENCES `uni_fin_budget_heads` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ubpl_fund` FOREIGN KEY (`fund_id`) REFERENCES `uni_fin_funds` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ubpl_amounts` CHECK (`requested_amount` >= 0 AND (`approved_amount` IS NULL OR `approved_amount` >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Lines of a budget proposal (M6-Q3).';

CREATE TABLE IF NOT EXISTS `uni_bud_allocations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `year_id` INT UNSIGNED NOT NULL,
    `org_unit_id` INT UNSIGNED NOT NULL,
    `budget_head_id` INT UNSIGNED NOT NULL COMMENT 'A lowest-level head (M6-Q2)',
    `fund_id` INT UNSIGNED NOT NULL,
    `original_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `supplementary_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `reduction_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `transfer_in` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `transfer_out` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `carried_in` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `carried_out` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `committed_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Open commitments (memo, D13)',
    `status` ENUM('active','frozen') NOT NULL DEFAULT 'active' COMMENT 'frozen after carry-forward out of the year',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uba_key` (`year_id`, `org_unit_id`, `budget_head_id`, `fund_id`),
    KEY `idx_uba_unit` (`org_unit_id`),
    KEY `idx_uba_head` (`budget_head_id`),
    KEY `idx_uba_fund` (`fund_id`),
    KEY `idx_uba_branch` (`fk_branchID`, `year_id`, `status`),
    CONSTRAINT `fk_uba_year` FOREIGN KEY (`year_id`) REFERENCES `uni_fin_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uba_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uba_head` FOREIGN KEY (`budget_head_id`) REFERENCES `uni_fin_budget_heads` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uba_fund` FOREIGN KEY (`fund_id`) REFERENCES `uni_fin_funds` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uba_parts` CHECK (`original_amount` >= 0 AND `supplementary_amount` >= 0 AND `reduction_amount` >= 0 AND `transfer_in` >= 0 AND `transfer_out` >= 0
        AND `carried_in` >= 0 AND `carried_out` >= 0 AND `committed_amount` >= 0),
    CONSTRAINT `chk_uba_budget` CHECK (`original_amount` + `supplementary_amount` - `reduction_amount` + `transfer_in` - `transfer_out` + `carried_in` - `carried_out` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Budget allocation per financial year + unit + budget head + fund (M6-Q2); totals = sum of uni_bud_events.';

CREATE TABLE IF NOT EXISTS `uni_bud_changes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `year_id` INT UNSIGNED NOT NULL COMMENT 'Carry-forward: the year carried from',
    `target_year_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Carry-forward only: the year carried into',
    `change_type` ENUM('supplementary','reduction','transfer','carry_forward') NOT NULL,
    `org_unit_id` INT UNSIGNED NOT NULL COMMENT 'Unit raising the request (approval routing)',
    `reason` VARCHAR(1000) NOT NULL,
    `status` ENUM('draft','pending','returned','approved','rejected','cancelled') NOT NULL DEFAULT 'draft',
    `live_carry_year_id` INT UNSIGNED GENERATED ALWAYS AS (IF(`change_type` = 'carry_forward' AND `status` IN ('draft','pending','returned','approved'), `year_id`, NULL)) STORED COMMENT 'One live carry-forward per year',
    `total_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Sum of the increases (reduction: of the cuts)',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'M4 uni_budget_revision / uni_budget_transfer',
    `created_by` INT NOT NULL,
    `submitted_by` INT NULL DEFAULT NULL,
    `submitted_at` DATETIME NULL DEFAULT NULL,
    `decided_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ubch_carry` (`live_carry_year_id`),
    KEY `idx_ubch_year` (`year_id`, `change_type`, `status`),
    KEY `idx_ubch_target` (`target_year_id`),
    KEY `idx_ubch_unit` (`org_unit_id`),
    KEY `idx_ubch_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_ubch_year` FOREIGN KEY (`year_id`) REFERENCES `uni_fin_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ubch_target` FOREIGN KEY (`target_year_id`) REFERENCES `uni_fin_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ubch_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ubch_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ubch_target` CHECK ((`change_type` = 'carry_forward') = (`target_year_id` IS NOT NULL)),
    CONSTRAINT `chk_ubch_total` CHECK (`total_amount` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Budget revision, transfer and carry-forward requests (M6-Q4, Q8).';

CREATE TABLE IF NOT EXISTS `uni_bud_change_lines` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `change_id` INT UNSIGNED NOT NULL,
    `year_id` INT UNSIGNED NOT NULL,
    `org_unit_id` INT UNSIGNED NOT NULL,
    `budget_head_id` INT UNSIGNED NOT NULL,
    `fund_id` INT UNSIGNED NOT NULL,
    `amount` DECIMAL(20,2) NOT NULL COMMENT 'Budget change, signed (+ increase, - decrease)',
    `committed_moved` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Carry-forward: open commitments moved with the budget (signed like amount)',
    `allocation_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Filled when the change is applied',
    PRIMARY KEY (`id`),
    KEY `idx_ubcl_change` (`change_id`),
    KEY `idx_ubcl_alloc` (`allocation_id`),
    KEY `idx_ubcl_unit` (`org_unit_id`),
    KEY `idx_ubcl_head` (`budget_head_id`),
    KEY `idx_ubcl_fund` (`fund_id`),
    KEY `idx_ubcl_year` (`year_id`),
    CONSTRAINT `fk_ubcl_change` FOREIGN KEY (`change_id`) REFERENCES `uni_bud_changes` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ubcl_year` FOREIGN KEY (`year_id`) REFERENCES `uni_fin_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ubcl_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ubcl_head` FOREIGN KEY (`budget_head_id`) REFERENCES `uni_fin_budget_heads` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ubcl_fund` FOREIGN KEY (`fund_id`) REFERENCES `uni_fin_funds` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ubcl_alloc` FOREIGN KEY (`allocation_id`) REFERENCES `uni_bud_allocations` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ubcl_amount` CHECK (`amount` <> 0 OR `committed_moved` <> 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Lines of a budget change request (M6-Q4, Q8).';

CREATE TABLE IF NOT EXISTS `uni_bud_commitments` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `source_module` VARCHAR(40) NOT NULL COMMENT 'e.g. proc_requisition; manual for the budget office',
    `document_id` BIGINT UNSIGNED NOT NULL,
    `line_key` VARCHAR(40) NOT NULL COMMENT 'Line of the source document',
    `document_ref` VARCHAR(100) NULL DEFAULT NULL,
    `allocation_id` INT UNSIGNED NOT NULL COMMENT 'Changes only on carry-forward (see uni_bud_events)',
    `amount` DECIMAL(20,2) NOT NULL COMMENT 'Amount set aside (after conversion to the order value)',
    `released` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Released by invoices and on close',
    `status` ENUM('pending_approval','reserved','converted','closed','cancelled','rejected') NOT NULL,
    `warning` VARCHAR(255) NULL DEFAULT NULL COMMENT 'Over-budget / warning-level message given when set aside',
    `override_workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'M4 uni_budget_override',
    `commitment_date` DATE NOT NULL,
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ubcm_source` (`fk_branchID`, `source_module`, `document_id`, `line_key`),
    KEY `idx_ubcm_alloc` (`allocation_id`, `status`),
    KEY `idx_ubcm_workflow` (`override_workflow_instance_id`),
    CONSTRAINT `fk_ubcm_alloc` FOREIGN KEY (`allocation_id`) REFERENCES `uni_bud_allocations` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ubcm_workflow` FOREIGN KEY (`override_workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ubcm_amounts` CHECK (`amount` > 0 AND `released` >= 0 AND `released` <= `amount`),
    CONSTRAINT `chk_ubcm_names` CHECK (`source_module` REGEXP '^[a-z][a-z0-9_]{1,39}$' AND `line_key` REGEXP '^[A-Za-z0-9][A-Za-z0-9_.-]{0,39}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Budget commitments, memo only (M6-Q5, D13): reserve -> convert -> release by invoice -> close.';

CREATE TABLE IF NOT EXISTS `uni_bud_events` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `allocation_id` INT UNSIGNED NOT NULL,
    `event_type` ENUM('original','supplementary','reduction','transfer_in','transfer_out','carry_in','carry_out','reserve','adjust','release','close','cancel') NOT NULL,
    `budget_delta` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `committed_delta` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `event_key` VARCHAR(120) NOT NULL COMMENT 'Unique per step, so a repeated call changes nothing',
    `commitment_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `change_id` INT UNSIGNED NULL DEFAULT NULL,
    `proposal_id` INT UNSIGNED NULL DEFAULT NULL,
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `actor_id` INT NOT NULL,
    `actor_type` ENUM('admin','staff') NOT NULL,
    `remarks` VARCHAR(255) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ube_key` (`fk_branchID`, `event_key`),
    KEY `idx_ube_alloc` (`allocation_id`, `id`),
    KEY `idx_ube_commitment` (`commitment_id`),
    KEY `idx_ube_change` (`change_id`),
    KEY `idx_ube_proposal` (`proposal_id`),
    KEY `idx_ube_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_ube_alloc` FOREIGN KEY (`allocation_id`) REFERENCES `uni_bud_allocations` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ube_commitment` FOREIGN KEY (`commitment_id`) REFERENCES `uni_bud_commitments` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ube_change` FOREIGN KEY (`change_id`) REFERENCES `uni_bud_changes` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ube_proposal` FOREIGN KEY (`proposal_id`) REFERENCES `uni_bud_proposals` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ube_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ube_delta` CHECK (`budget_delta` <> 0 OR `committed_delta` <> 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Append-only budget movement ledger (M6-Q5; the requirements'' budget_commitment_events).';

DROP TRIGGER IF EXISTS `trg_ube_no_update`;
CREATE TRIGGER `trg_ube_no_update` BEFORE UPDATE ON `uni_bud_events` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_bud_events is a ledger: rows cannot be changed';
DROP TRIGGER IF EXISTS `trg_ube_no_delete`;
CREATE TRIGGER `trg_ube_no_delete` BEFORE DELETE ON `uni_bud_events` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_bud_events is a ledger: rows cannot be deleted';

CREATE INDEX `idx_ufed_budget_actual` ON `uni_fin_entry_dimensions` (`budget_head_id`, `org_unit_id`, `fund_id`, `voucher_id`);

-- @down
DROP INDEX `idx_ufed_budget_actual` ON `uni_fin_entry_dimensions`;
DROP TABLE IF EXISTS `uni_bud_events`;
DROP TABLE IF EXISTS `uni_bud_commitments`;
DROP TABLE IF EXISTS `uni_bud_change_lines`;
DROP TABLE IF EXISTS `uni_bud_changes`;
DROP TABLE IF EXISTS `uni_bud_allocations`;
DROP TABLE IF EXISTS `uni_bud_proposal_lines`;
DROP TABLE IF EXISTS `uni_bud_proposals`;
DROP TABLE IF EXISTS `uni_bud_calendars`;
DROP TABLE IF EXISTS `uni_bud_fund_settings`;
DROP TABLE IF EXISTS `uni_bud_head_settings`;
