-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Owner approved M5-Q1..Q10 as recommended on 2026-12-09 (docs/university/E4_M5_Financial_Dimensions_Design.html).
-- On approval: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline), after 20261209_012.
-- =====================================================================================================
-- @name: University finance dimensions: financial years and periods, cost centres, funds, budget heads, projects, line tags, posting rules, postings
-- @module: ERP
-- @type: schema
-- @risk: low
-- @release: university-1.8
-- @description: Module M5 (finance phase E4). A university layer over the existing accounts; account_vouchers, voucher_entries, account_ledgers, account_groups and academy_years are NOT altered and every school accounting screen keeps working. uni_fin_years / uni_fin_periods: the university financial year (normally April-March, independent of academy_years, which account_vouchers.fiscal_year_id keeps using) with 12 monthly periods that the finance office closes; reopening goes through the M4 chain uni_fin_period_reopen. uni_fin_period_snapshots: per-ledger debit / credit totals of a month saved at close, for the "changed after close" report. Tag lists: uni_fin_cost_centres (linked to an org unit), uni_fin_funds (general, endowment, corpus, earmarked / plan grants; restricted funds may list allowed budget heads in uni_fin_fund_budget_heads and may require a project), uni_fin_budget_heads (tree, revenue / capital, optional ledgers in uni_fin_budget_head_ledgers; M6 allocates against them), uni_fin_projects (research projects, grants, consultancy). uni_fin_entry_dimensions: one tag row per voucher line (campus, org unit, cost centre, fund, budget head, project), keyed to voucher_entries.id ON DELETE CASCADE so school screens that delete or re-create lines keep working (the line simply becomes untagged). uni_fin_ledger_defaults: default tags per ledger. uni_fin_posting_rules: source module + event + line role -> ledger and default tags, from a date. uni_fin_postings: one row per posted university event, unique per source module + document + event, so nothing is posted twice; its voucher cannot be deleted (RESTRICT). Real foreign keys everywhere a row exists; actors (admin login or staff) have no FK, as in M4. New tables only.
-- @prerequisites: [{"type":"table_exists","table":"account_vouchers"},{"type":"table_exists","table":"voucher_entries"},{"type":"table_exists","table":"account_ledgers"},{"type":"table_exists","table":"staff"},{"type":"table_exists","table":"uni_org_units"},{"type":"table_exists","table":"uni_workflow_instances"}]
-- @verify: [{"type":"table_exists","table":"uni_fin_years"},{"type":"table_exists","table":"uni_fin_periods"},{"type":"table_exists","table":"uni_fin_period_snapshots"},{"type":"table_exists","table":"uni_fin_cost_centres"},{"type":"table_exists","table":"uni_fin_budget_heads"},{"type":"table_exists","table":"uni_fin_budget_head_ledgers"},{"type":"table_exists","table":"uni_fin_funds"},{"type":"table_exists","table":"uni_fin_fund_budget_heads"},{"type":"table_exists","table":"uni_fin_projects"},{"type":"table_exists","table":"uni_fin_entry_dimensions"},{"type":"table_exists","table":"uni_fin_ledger_defaults"},{"type":"table_exists","table":"uni_fin_posting_rules"},{"type":"table_exists","table":"uni_fin_postings"},{"type":"index_exists","table":"uni_fin_postings","index":"uk_ufp_event"},{"type":"index_exists","table":"uni_fin_periods","index":"uk_ufpe_year_no"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"uni_fin_years"},{"type":"table_not_exists","table":"uni_fin_periods"},{"type":"table_not_exists","table":"uni_fin_period_snapshots"},{"type":"table_not_exists","table":"uni_fin_cost_centres"},{"type":"table_not_exists","table":"uni_fin_budget_heads"},{"type":"table_not_exists","table":"uni_fin_budget_head_ledgers"},{"type":"table_not_exists","table":"uni_fin_funds"},{"type":"table_not_exists","table":"uni_fin_fund_budget_heads"},{"type":"table_not_exists","table":"uni_fin_projects"},{"type":"table_not_exists","table":"uni_fin_entry_dimensions"},{"type":"table_not_exists","table":"uni_fin_ledger_defaults"},{"type":"table_not_exists","table":"uni_fin_posting_rules"},{"type":"table_not_exists","table":"uni_fin_postings"}]
-- @recovery: Every statement is CREATE TABLE IF NOT EXISTS, so a failed run can be retried in full. If a CREATE fails with errno 150, account_vouchers / voucher_entries / account_ledgers in that tenant are not InnoDB with BIGINT UNSIGNED ids: fix that tenant and retry. Rollback drops only the thirteen uni_fin_* tables; vouchers, lines and ledgers stay exactly as they are (vouchers made by university postings remain ordinary vouchers). Roll back 013 before 012.
-- @up
CREATE TABLE IF NOT EXISTS `uni_fin_years` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `code` VARCHAR(20) NOT NULL COMMENT 'e.g. 2026-27',
    `start_date` DATE NOT NULL,
    `end_date` DATE NOT NULL,
    `status` ENUM('open','closed') NOT NULL DEFAULT 'open' COMMENT 'closed when all 12 periods are closed (service)',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ufy_code` (`fk_branchID`, `code`),
    UNIQUE KEY `uk_ufy_start` (`fk_branchID`, `start_date`),
    KEY `idx_ufy_dates` (`fk_branchID`, `start_date`, `end_date`),
    CONSTRAINT `chk_ufy_dates` CHECK (`end_date` > `start_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='University financial years (M5); separate from academy_years.';

CREATE TABLE IF NOT EXISTS `uni_fin_periods` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `year_id` INT UNSIGNED NOT NULL,
    `period_no` TINYINT UNSIGNED NOT NULL COMMENT '1..12 (month of the financial year)',
    `start_date` DATE NOT NULL,
    `end_date` DATE NOT NULL,
    `status` ENUM('open','closed') NOT NULL DEFAULT 'open',
    `closed_at` DATETIME NULL DEFAULT NULL COMMENT 'Latest close; kept after a reopen for history',
    `closed_by` INT NULL DEFAULT NULL,
    `reopen_workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Latest M4 instance (uni_fin_period_reopen)',
    `reopen_reason` VARCHAR(500) NULL DEFAULT NULL,
    `reopened_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ufpe_year_no` (`year_id`, `period_no`),
    KEY `idx_ufpe_dates` (`fk_branchID`, `start_date`, `end_date`, `status`),
    KEY `idx_ufpe_workflow` (`reopen_workflow_instance_id`),
    CONSTRAINT `fk_ufpe_year` FOREIGN KEY (`year_id`) REFERENCES `uni_fin_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufpe_workflow` FOREIGN KEY (`reopen_workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ufpe_no` CHECK (`period_no` BETWEEN 1 AND 12),
    CONSTRAINT `chk_ufpe_dates` CHECK (`end_date` >= `start_date`),
    CONSTRAINT `chk_ufpe_closed` CHECK (`status` = 'open' OR (`closed_at` IS NOT NULL AND `closed_by` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Monthly periods of a university financial year (M5).';

CREATE TABLE IF NOT EXISTS `uni_fin_period_snapshots` (
    `period_id` INT UNSIGNED NOT NULL,
    `ledger_id` BIGINT UNSIGNED NOT NULL,
    `debit` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `credit` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `line_count` INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`period_id`, `ledger_id`),
    KEY `idx_ufps_ledger` (`ledger_id`),
    CONSTRAINT `fk_ufps_period` FOREIGN KEY (`period_id`) REFERENCES `uni_fin_periods` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ufps_ledger` FOREIGN KEY (`ledger_id`) REFERENCES `account_ledgers` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ufps_amounts` CHECK (`debit` >= 0 AND `credit` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Per-ledger totals of a period at its latest close (M5).';

CREATE TABLE IF NOT EXISTS `uni_fin_cost_centres` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `code` VARCHAR(30) NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `org_unit_id` INT UNSIGNED NOT NULL,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ufcc_code` (`fk_branchID`, `code`),
    KEY `idx_ufcc_unit` (`org_unit_id`),
    CONSTRAINT `fk_ufcc_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Cost centres (M5); several may belong to one org unit.';

CREATE TABLE IF NOT EXISTS `uni_fin_budget_heads` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `code` VARCHAR(30) NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `parent_id` INT UNSIGNED NULL DEFAULT NULL,
    `head_type` ENUM('revenue','capital') NOT NULL DEFAULT 'revenue',
    `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ufbh_code` (`fk_branchID`, `code`),
    KEY `idx_ufbh_parent` (`parent_id`),
    CONSTRAINT `fk_ufbh_parent` FOREIGN KEY (`parent_id`) REFERENCES `uni_fin_budget_heads` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Budget heads (M5); M6 allocates budgets against them.';

CREATE TABLE IF NOT EXISTS `uni_fin_budget_head_ledgers` (
    `budget_head_id` INT UNSIGNED NOT NULL,
    `ledger_id` BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (`budget_head_id`, `ledger_id`),
    KEY `idx_ufbl_ledger` (`ledger_id`),
    CONSTRAINT `fk_ufbl_head` FOREIGN KEY (`budget_head_id`) REFERENCES `uni_fin_budget_heads` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ufbl_ledger` FOREIGN KEY (`ledger_id`) REFERENCES `account_ledgers` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Ledgers a budget head covers (M5); empty = any ledger.';

CREATE TABLE IF NOT EXISTS `uni_fin_funds` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `code` VARCHAR(30) NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `fund_type` ENUM('general','endowment','corpus','earmarked_grant','plan_grant','other') NOT NULL DEFAULT 'general',
    `grantor` VARCHAR(150) NULL DEFAULT NULL COMMENT 'e.g. UGC, RUSA, State Government',
    `is_restricted` TINYINT(1) NOT NULL DEFAULT 0,
    `requires_project` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Restricted funds only: every line must name a project / grant',
    `valid_from` DATE NULL DEFAULT NULL,
    `valid_to` DATE NULL DEFAULT NULL,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uff_code` (`fk_branchID`, `code`),
    KEY `idx_uff_type` (`fk_branchID`, `fund_type`, `status`),
    CONSTRAINT `chk_uff_dates` CHECK (`valid_from` IS NULL OR `valid_to` IS NULL OR `valid_to` >= `valid_from`),
    CONSTRAINT `chk_uff_project` CHECK (`requires_project` = 0 OR `is_restricted` = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Funds (M5): general, endowment, corpus, earmarked / plan grants.';

CREATE TABLE IF NOT EXISTS `uni_fin_fund_budget_heads` (
    `fund_id` INT UNSIGNED NOT NULL,
    `budget_head_id` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`fund_id`, `budget_head_id`),
    KEY `idx_uffb_head` (`budget_head_id`),
    CONSTRAINT `fk_uffb_fund` FOREIGN KEY (`fund_id`) REFERENCES `uni_fin_funds` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_uffb_head` FOREIGN KEY (`budget_head_id`) REFERENCES `uni_fin_budget_heads` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Budget heads a restricted fund may be spent on (M5); empty = any.';

CREATE TABLE IF NOT EXISTS `uni_fin_projects` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `code` VARCHAR(30) NOT NULL,
    `title` VARCHAR(255) NOT NULL,
    `project_type` ENUM('research','grant','consultancy','other') NOT NULL DEFAULT 'research',
    `fund_id` INT UNSIGNED NOT NULL,
    `org_unit_id` INT UNSIGNED NOT NULL,
    `pi_staff_id` INT NULL DEFAULT NULL COMMENT 'Principal investigator; FK, SET NULL',
    `sponsor` VARCHAR(150) NULL DEFAULT NULL,
    `sanction_no` VARCHAR(60) NULL DEFAULT NULL,
    `sanction_date` DATE NULL DEFAULT NULL,
    `sanctioned_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `start_date` DATE NULL DEFAULT NULL,
    `end_date` DATE NULL DEFAULT NULL,
    `status` ENUM('active','closed','inactive') NOT NULL DEFAULT 'active',
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ufpr_code` (`fk_branchID`, `code`),
    KEY `idx_ufpr_fund` (`fund_id`),
    KEY `idx_ufpr_unit` (`org_unit_id`),
    KEY `idx_ufpr_pi` (`pi_staff_id`),
    CONSTRAINT `fk_ufpr_fund` FOREIGN KEY (`fund_id`) REFERENCES `uni_fin_funds` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufpr_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufpr_pi` FOREIGN KEY (`pi_staff_id`) REFERENCES `staff` (`id`) ON DELETE SET NULL,
    CONSTRAINT `chk_ufpr_amount` CHECK (`sanctioned_amount` >= 0),
    CONSTRAINT `chk_ufpr_dates` CHECK (`start_date` IS NULL OR `end_date` IS NULL OR `end_date` >= `start_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Research projects, grants and consultancy (M5).';

CREATE TABLE IF NOT EXISTS `uni_fin_entry_dimensions` (
    `entry_id` BIGINT UNSIGNED NOT NULL COMMENT 'voucher_entries.id; the tag row goes when the line goes',
    `voucher_id` BIGINT UNSIGNED NOT NULL,
    `fk_branchID` INT NOT NULL,
    `campus_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Campus org unit; from org_unit_id when that is set',
    `org_unit_id` INT UNSIGNED NULL DEFAULT NULL,
    `cost_centre_id` INT UNSIGNED NULL DEFAULT NULL,
    `fund_id` INT UNSIGNED NULL DEFAULT NULL,
    `budget_head_id` INT UNSIGNED NULL DEFAULT NULL,
    `project_id` INT UNSIGNED NULL DEFAULT NULL,
    `source` ENUM('posting','default','manual') NOT NULL,
    `tagged_by` INT NOT NULL,
    `tagged_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`entry_id`),
    KEY `idx_ufed_voucher` (`voucher_id`),
    KEY `idx_ufed_campus` (`campus_id`),
    KEY `idx_ufed_unit` (`org_unit_id`),
    KEY `idx_ufed_cost_centre` (`cost_centre_id`),
    KEY `idx_ufed_fund` (`fund_id`),
    KEY `idx_ufed_budget_head` (`budget_head_id`),
    KEY `idx_ufed_project` (`project_id`),
    CONSTRAINT `fk_ufed_entry` FOREIGN KEY (`entry_id`) REFERENCES `voucher_entries` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ufed_voucher` FOREIGN KEY (`voucher_id`) REFERENCES `account_vouchers` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ufed_campus` FOREIGN KEY (`campus_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufed_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufed_cost_centre` FOREIGN KEY (`cost_centre_id`) REFERENCES `uni_fin_cost_centres` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufed_fund` FOREIGN KEY (`fund_id`) REFERENCES `uni_fin_funds` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufed_budget_head` FOREIGN KEY (`budget_head_id`) REFERENCES `uni_fin_budget_heads` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufed_project` FOREIGN KEY (`project_id`) REFERENCES `uni_fin_projects` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Tags of one voucher line (M5); voucher_entries itself is not changed.';

CREATE TABLE IF NOT EXISTS `uni_fin_ledger_defaults` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `ledger_id` BIGINT UNSIGNED NOT NULL,
    `org_unit_id` INT UNSIGNED NULL DEFAULT NULL,
    `cost_centre_id` INT UNSIGNED NULL DEFAULT NULL,
    `fund_id` INT UNSIGNED NULL DEFAULT NULL,
    `budget_head_id` INT UNSIGNED NULL DEFAULT NULL,
    `project_id` INT UNSIGNED NULL DEFAULT NULL,
    `updated_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ufld_ledger` (`fk_branchID`, `ledger_id`),
    KEY `idx_ufld_ledger` (`ledger_id`),
    KEY `idx_ufld_unit` (`org_unit_id`),
    KEY `idx_ufld_cost_centre` (`cost_centre_id`),
    KEY `idx_ufld_fund` (`fund_id`),
    KEY `idx_ufld_budget_head` (`budget_head_id`),
    KEY `idx_ufld_project` (`project_id`),
    CONSTRAINT `fk_ufld_ledger` FOREIGN KEY (`ledger_id`) REFERENCES `account_ledgers` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufld_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufld_cost_centre` FOREIGN KEY (`cost_centre_id`) REFERENCES `uni_fin_cost_centres` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufld_fund` FOREIGN KEY (`fund_id`) REFERENCES `uni_fin_funds` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufld_budget_head` FOREIGN KEY (`budget_head_id`) REFERENCES `uni_fin_budget_heads` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufld_project` FOREIGN KEY (`project_id`) REFERENCES `uni_fin_projects` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Default tags per ledger, applied to untagged lines on request (M5).';

CREATE TABLE IF NOT EXISTS `uni_fin_posting_rules` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `source_module` VARCHAR(40) NOT NULL COMMENT 'e.g. proc_invoice',
    `event` VARCHAR(40) NOT NULL COMMENT 'e.g. approved',
    `line_role` VARCHAR(40) NOT NULL COMMENT 'e.g. expense, vendor_payable, tds_payable',
    `ledger_id` BIGINT UNSIGNED NOT NULL,
    `org_unit_id` INT UNSIGNED NULL DEFAULT NULL,
    `cost_centre_id` INT UNSIGNED NULL DEFAULT NULL,
    `fund_id` INT UNSIGNED NULL DEFAULT NULL,
    `budget_head_id` INT UNSIGNED NULL DEFAULT NULL,
    `project_id` INT UNSIGNED NULL DEFAULT NULL,
    `effective_from` DATE NOT NULL,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ufr_rule` (`fk_branchID`, `source_module`, `event`, `line_role`, `effective_from`),
    KEY `idx_ufr_ledger` (`ledger_id`),
    KEY `idx_ufr_unit` (`org_unit_id`),
    KEY `idx_ufr_cost_centre` (`cost_centre_id`),
    KEY `idx_ufr_fund` (`fund_id`),
    KEY `idx_ufr_budget_head` (`budget_head_id`),
    KEY `idx_ufr_project` (`project_id`),
    CONSTRAINT `fk_ufr_ledger` FOREIGN KEY (`ledger_id`) REFERENCES `account_ledgers` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufr_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufr_cost_centre` FOREIGN KEY (`cost_centre_id`) REFERENCES `uni_fin_cost_centres` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufr_fund` FOREIGN KEY (`fund_id`) REFERENCES `uni_fin_funds` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufr_budget_head` FOREIGN KEY (`budget_head_id`) REFERENCES `uni_fin_budget_heads` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufr_project` FOREIGN KEY (`project_id`) REFERENCES `uni_fin_projects` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ufr_names` CHECK (`source_module` REGEXP '^[a-z][a-z0-9_]{1,39}$' AND `event` REGEXP '^[a-z][a-z0-9_]{1,39}$' AND `line_role` REGEXP '^[a-z][a-z0-9_]{1,39}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Ledger and default tags for each line role of a university posting (M5).';

CREATE TABLE IF NOT EXISTS `uni_fin_postings` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `source_module` VARCHAR(40) NOT NULL,
    `document_id` BIGINT UNSIGNED NOT NULL,
    `event` VARCHAR(40) NOT NULL,
    `voucher_id` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'Set in the same transaction that claims the row',
    `reversal_of_id` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'The posting this one reverses',
    `amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Total debit of the voucher',
    `posted_by` INT NOT NULL,
    `posted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ufp_event` (`fk_branchID`, `source_module`, `document_id`, `event`),
    UNIQUE KEY `uk_ufp_voucher` (`voucher_id`),
    KEY `idx_ufp_reversal` (`reversal_of_id`),
    CONSTRAINT `fk_ufp_voucher` FOREIGN KEY (`voucher_id`) REFERENCES `account_vouchers` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufp_reversal` FOREIGN KEY (`reversal_of_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ufp_amount` CHECK (`amount` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='One row per posted university event (M5); unique source + document + event, so nothing posts twice.';

-- @down
DROP TABLE IF EXISTS `uni_fin_postings`;
DROP TABLE IF EXISTS `uni_fin_posting_rules`;
DROP TABLE IF EXISTS `uni_fin_ledger_defaults`;
DROP TABLE IF EXISTS `uni_fin_entry_dimensions`;
DROP TABLE IF EXISTS `uni_fin_projects`;
DROP TABLE IF EXISTS `uni_fin_fund_budget_heads`;
DROP TABLE IF EXISTS `uni_fin_funds`;
DROP TABLE IF EXISTS `uni_fin_budget_head_ledgers`;
DROP TABLE IF EXISTS `uni_fin_budget_heads`;
DROP TABLE IF EXISTS `uni_fin_cost_centres`;
DROP TABLE IF EXISTS `uni_fin_period_snapshots`;
DROP TABLE IF EXISTS `uni_fin_periods`;
DROP TABLE IF EXISTS `uni_fin_years`;
