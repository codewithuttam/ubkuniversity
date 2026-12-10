-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Owner approved M9-Q1..Q10 as recommended on 2026-12-09 (docs/university/E5_M9_Expenses_Advances_Design.html).
-- On approval: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline), after 20261209_017.
-- =====================================================================================================
-- @name: University expenses (M9): requests, advances, imprest, claims with TA/DA, vendor expense bills, recurring schedules, staff payments
-- @module: ERP
-- @type: schema
-- @risk: high
-- @release: university-1.13
-- @description: Module M9 (finance phase E5). uni_exp_settings: settlement days, open advances, advance %, procurement threshold, imprest bill limit, DA part-day %, claim age limits, default travel grade. uni_exp_categories: expense categories with default budget head, bill-needed amount, line limit and the "procurement required" guard. uni_exp_travel_grades + uni_exp_grade_designations (staff_designation -> grade) + uni_exp_travel_rules (class per mode, effective date) + uni_exp_travel_rule_rates (DA, hotel and local limits per city class) + uni_exp_cities: the TA/DA rules. uni_exp_requests: prior sanction with an optional advance (M4 uni_exp_request; the estimate is reserved in M6 on approval). uni_exp_imprests: standing advance of a unit's custodian (M4 uni_exp_imprest). uni_exp_advances + uni_exp_advance_events: purpose and imprest advances, paid, settled by claims, returned, recovered from salary. uni_exp_claims + uni_exp_claim_journeys + uni_exp_claim_lines: general, travel and imprest top-up claims (M4 uni_exp_claim), with entitlement, approver reductions and budget tags. uni_exp_bills + uni_exp_bill_lines: vendor bills that need no purchase order (M4 uni_exp_bill), paid through M8b vendor payments (uni_exp_bill_payments, beside proc_payment_invoices). uni_exp_schedules: recurring bills made as drafts on each due date (never twice). uni_exp_payments + uni_exp_payment_items: payments to staff for approved claims and advances. uni_exp_files: bills, tickets and other files (under secure/uniexp/, never served directly). Money is posted through the M5 adapter (sources uni_exp_claim, uni_exp_advance, uni_exp_bill, uni_exp_payment). The last statement lets an M4 approval step name the project PI (uni_workflow_steps.approver_type project_pi). The expenses, expense_head, payroll, voucher and school tables are NOT altered. Real foreign keys everywhere; actors have no FK, as in M4.
-- @prerequisites: [{"type":"table_exists","table":"proc_payments"},{"type":"table_exists","table":"uni_bud_commitments"},{"type":"table_exists","table":"uni_fin_postings"},{"type":"table_exists","table":"uni_fin_projects"},{"type":"table_exists","table":"uni_workflow_steps"},{"type":"table_exists","table":"staff_designation"}]
-- @verify: [{"type":"table_exists","table":"uni_exp_settings"},{"type":"table_exists","table":"uni_exp_categories"},{"type":"table_exists","table":"uni_exp_travel_grades"},{"type":"table_exists","table":"uni_exp_grade_designations"},{"type":"table_exists","table":"uni_exp_travel_rules"},{"type":"table_exists","table":"uni_exp_travel_rule_rates"},{"type":"table_exists","table":"uni_exp_cities"},{"type":"table_exists","table":"uni_exp_requests"},{"type":"table_exists","table":"uni_exp_imprests"},{"type":"table_exists","table":"uni_exp_advances"},{"type":"table_exists","table":"uni_exp_advance_events"},{"type":"table_exists","table":"uni_exp_claims"},{"type":"table_exists","table":"uni_exp_claim_journeys"},{"type":"table_exists","table":"uni_exp_claim_lines"},{"type":"table_exists","table":"uni_exp_schedules"},{"type":"table_exists","table":"uni_exp_bills"},{"type":"table_exists","table":"uni_exp_bill_lines"},{"type":"table_exists","table":"uni_exp_bill_payments"},{"type":"table_exists","table":"uni_exp_payments"},{"type":"table_exists","table":"uni_exp_payment_items"},{"type":"table_exists","table":"uni_exp_files"},{"type":"index_exists","table":"uni_exp_claims","index":"uk_ecl_no"},{"type":"index_exists","table":"uni_exp_bills","index":"uk_ebl_schedule_due"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"uni_exp_settings"},{"type":"table_not_exists","table":"uni_exp_categories"},{"type":"table_not_exists","table":"uni_exp_travel_grades"},{"type":"table_not_exists","table":"uni_exp_grade_designations"},{"type":"table_not_exists","table":"uni_exp_travel_rules"},{"type":"table_not_exists","table":"uni_exp_travel_rule_rates"},{"type":"table_not_exists","table":"uni_exp_cities"},{"type":"table_not_exists","table":"uni_exp_requests"},{"type":"table_not_exists","table":"uni_exp_imprests"},{"type":"table_not_exists","table":"uni_exp_advances"},{"type":"table_not_exists","table":"uni_exp_advance_events"},{"type":"table_not_exists","table":"uni_exp_claims"},{"type":"table_not_exists","table":"uni_exp_claim_journeys"},{"type":"table_not_exists","table":"uni_exp_claim_lines"},{"type":"table_not_exists","table":"uni_exp_schedules"},{"type":"table_not_exists","table":"uni_exp_bills"},{"type":"table_not_exists","table":"uni_exp_bill_lines"},{"type":"table_not_exists","table":"uni_exp_bill_payments"},{"type":"table_not_exists","table":"uni_exp_payments"},{"type":"table_not_exists","table":"uni_exp_payment_items"},{"type":"table_not_exists","table":"uni_exp_files"}]
-- @recovery: Safe to retry in full: CREATE TABLE IF NOT EXISTS, and the ALTER of uni_workflow_steps (the LAST statement of up, the first of down; one atomic statement) only widens the ENUM and drops and re-adds chk_uws_approver. errno 150 means 013 / 014 / 016 has not run in that tenant, or staff / staff_designation / vendor / payment_modes are not InnoDB with the expected id types (staff, staff_designation, vendor INT; payment_modes INT UNSIGNED, as 016). Rollback first refuses while an approval step uses project_pi (change those steps first), then puts uni_workflow_steps back and drops the twenty-one uni_exp_* tables; vouchers posted for claims, advances, bills and payments stay as plain vouchers, M6 commitments and events stay as records, M8b payments that settled bills keep their vouchers, files under secure/uniexp/ are not deleted. Roll back 018 before 017.
-- @up
CREATE TABLE IF NOT EXISTS `uni_exp_travel_grades` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `code` VARCHAR(10) NOT NULL COMMENT 'e.g. A, B, C',
    `name` VARCHAR(100) NOT NULL,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_etg_code` (`fk_branchID`, `code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Travel grades for TA/DA (M9-Q8).';

CREATE TABLE IF NOT EXISTS `uni_exp_settings` (
    `fk_branchID` INT NOT NULL,
    `settle_days` TINYINT UNSIGNED NOT NULL DEFAULT 15 COMMENT 'A purpose advance is settled within these days after the request end date',
    `max_open_advances` TINYINT UNSIGNED NOT NULL DEFAULT 2 COMMENT 'Open purpose advances per staff member',
    `advance_max_pct` DECIMAL(5,2) NOT NULL DEFAULT 90.00 COMMENT 'Advance at most this % of the estimate',
    `procurement_threshold` DECIMAL(20,2) NOT NULL DEFAULT 25000.00 COMMENT 'Default limit of "procurement required" categories (M8a direct purchase)',
    `split_days` TINYINT UNSIGNED NOT NULL DEFAULT 30 COMMENT 'Window for the splitting flag',
    `imprest_bill_limit` DECIMAL(20,2) NOT NULL DEFAULT 5000.00 COMMENT 'Largest bill paid through imprest',
    `da_pct_over_12h` DECIMAL(5,2) NOT NULL DEFAULT 70.00 COMMENT 'DA for a last part of more than 12 hours',
    `da_pct_6_12h` DECIMAL(5,2) NOT NULL DEFAULT 30.00 COMMENT 'DA for a last part of 6 to 12 hours',
    `da_board_deduct_pct` DECIMAL(5,2) NOT NULL DEFAULT 50.00 COMMENT 'DA cut when free meals or stay were provided',
    `claim_warn_days` SMALLINT UNSIGNED NOT NULL DEFAULT 90 COMMENT 'Spend older than this warns',
    `claim_limit_days` SMALLINT UNSIGNED NOT NULL DEFAULT 365 COMMENT 'Spend older than this needs the finance office to allow the claim',
    `default_grade_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Grade of staff whose designation is not mapped',
    `updated_by` INT NOT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`fk_branchID`),
    KEY `idx_eset_grade` (`default_grade_id`),
    CONSTRAINT `fk_eset_grade` FOREIGN KEY (`default_grade_id`) REFERENCES `uni_exp_travel_grades` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_eset_values` CHECK (`settle_days` BETWEEN 1 AND 180 AND `max_open_advances` BETWEEN 1 AND 20 AND `advance_max_pct` BETWEEN 0 AND 100
        AND `procurement_threshold` >= 0 AND `split_days` BETWEEN 1 AND 180 AND `imprest_bill_limit` >= 0 AND `da_pct_over_12h` BETWEEN 0 AND 100 AND `da_pct_6_12h` BETWEEN 0 AND 100
        AND `da_board_deduct_pct` BETWEEN 0 AND 100 AND `claim_warn_days` BETWEEN 1 AND 3650 AND `claim_limit_days` BETWEEN 1 AND 3650 AND `claim_warn_days` <= `claim_limit_days`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Expense, advance and TA/DA settings (M9).';

CREATE TABLE IF NOT EXISTS `uni_exp_categories` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `code` VARCHAR(20) NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `kind` ENUM('general','travel','hospitality','honorarium','contingency','utility','other') NOT NULL DEFAULT 'general',
    `budget_head_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Default budget head of a line',
    `bill_needed_above` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'A line above this needs a bill file; 0 = always',
    `line_limit` DECIMAL(20,2) NULL DEFAULT NULL COMMENT 'Largest line; NULL = no limit',
    `procurement_required` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Above the threshold it must go through an M8a requisition',
    `procurement_threshold` DECIMAL(20,2) NULL DEFAULT NULL COMMENT 'NULL = the setting',
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ecat_code` (`fk_branchID`, `code`),
    KEY `idx_ecat_head` (`budget_head_id`),
    CONSTRAINT `fk_ecat_head` FOREIGN KEY (`budget_head_id`) REFERENCES `uni_fin_budget_heads` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ecat_values` CHECK (`bill_needed_above` >= 0 AND (`line_limit` IS NULL OR `line_limit` > 0) AND (`procurement_threshold` IS NULL OR `procurement_threshold` >= 0)
        AND (`procurement_required` = 1 OR `procurement_threshold` IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Expense categories and the procurement guard (M9-Q3).';

CREATE TABLE IF NOT EXISTS `uni_exp_grade_designations` (
    `designation_id` INT NOT NULL COMMENT 'staff_designation.id (staff.designation holds it as text)',
    `grade_id` INT UNSIGNED NOT NULL,
    `fk_branchID` INT NOT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`designation_id`),
    KEY `idx_egd_grade` (`grade_id`),
    CONSTRAINT `fk_egd_designation` FOREIGN KEY (`designation_id`) REFERENCES `staff_designation` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_egd_grade` FOREIGN KEY (`grade_id`) REFERENCES `uni_exp_travel_grades` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Which designation is in which travel grade (M9-Q8).';

CREATE TABLE IF NOT EXISTS `uni_exp_travel_rules` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `grade_id` INT UNSIGNED NOT NULL,
    `effective_from` DATE NOT NULL,
    `air_class` ENUM('none','economy','premium_economy','business') NOT NULL DEFAULT 'none' COMMENT 'Highest class allowed; none = air not allowed',
    `rail_class` ENUM('sleeper','ac3','ac2','ac1') NOT NULL DEFAULT 'ac3',
    `road_class` ENUM('ordinary','deluxe','ac','taxi') NOT NULL DEFAULT 'ordinary',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_etr_grade_from` (`grade_id`, `effective_from`),
    CONSTRAINT `fk_etr_grade` FOREIGN KEY (`grade_id`) REFERENCES `uni_exp_travel_grades` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='TA rules per grade from a date: highest class per mode (M9-Q8).';

CREATE TABLE IF NOT EXISTS `uni_exp_travel_rule_rates` (
    `rule_id` INT UNSIGNED NOT NULL,
    `city_class` ENUM('X','Y','Z','other') NOT NULL,
    `da_per_day` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `hotel_per_night` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `local_per_day` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    PRIMARY KEY (`rule_id`, `city_class`),
    CONSTRAINT `fk_etrr_rule` FOREIGN KEY (`rule_id`) REFERENCES `uni_exp_travel_rules` (`id`) ON DELETE CASCADE,
    CONSTRAINT `chk_etrr_values` CHECK (`da_per_day` >= 0 AND `hotel_per_night` >= 0 AND `local_per_day` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='DA, hotel and local travel limits per city class (M9-Q8).';

CREATE TABLE IF NOT EXISTS `uni_exp_cities` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `state` VARCHAR(100) NULL DEFAULT NULL,
    `city_class` ENUM('X','Y','Z') NOT NULL,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ecity_name` (`fk_branchID`, `name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Cities and their class; a place not listed is "other" (M9-Q8).';

CREATE TABLE IF NOT EXISTS `uni_exp_requests` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `request_no` VARCHAR(40) NOT NULL COMMENT 'From uni_number_series key uni_exp_request',
    `year_id` INT UNSIGNED NOT NULL,
    `staff_id` INT NOT NULL COMMENT 'Claimant',
    `raised_by` INT NOT NULL COMMENT 'Staff or admin id who entered it (no FK, as M4 actors)',
    `org_unit_id` INT UNSIGNED NOT NULL,
    `purpose_kind` ENUM('tour','conference','event','other') NOT NULL,
    `purpose` VARCHAR(500) NOT NULL,
    `place` VARCHAR(150) NULL DEFAULT NULL,
    `start_date` DATE NOT NULL,
    `end_date` DATE NOT NULL,
    `estimated_amount` DECIMAL(20,2) NOT NULL,
    `advance_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Advance asked; paid after approval',
    `budget_head_id` INT UNSIGNED NOT NULL,
    `fund_id` INT UNSIGNED NOT NULL,
    `project_id` INT UNSIGNED NULL DEFAULT NULL,
    `status` ENUM('draft','pending','returned','approved','rejected','cancelled','closed') NOT NULL DEFAULT 'draft' COMMENT 'closed = a claim settled it',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'M4 uni_exp_request',
    `approved_at` DATETIME NULL DEFAULT NULL,
    `closed_at` DATETIME NULL DEFAULT NULL,
    `cancelled_by` INT NULL DEFAULT NULL,
    `cancelled_at` DATETIME NULL DEFAULT NULL,
    `cancel_reason` VARCHAR(500) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ereq_no` (`fk_branchID`, `request_no`),
    KEY `idx_ereq_staff` (`staff_id`, `status`),
    KEY `idx_ereq_status` (`fk_branchID`, `status`),
    KEY `idx_ereq_year` (`year_id`),
    KEY `idx_ereq_unit` (`org_unit_id`),
    KEY `idx_ereq_head` (`budget_head_id`),
    KEY `idx_ereq_fund` (`fund_id`),
    KEY `idx_ereq_project` (`project_id`),
    KEY `idx_ereq_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_ereq_year` FOREIGN KEY (`year_id`) REFERENCES `uni_fin_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ereq_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ereq_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ereq_head` FOREIGN KEY (`budget_head_id`) REFERENCES `uni_fin_budget_heads` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ereq_fund` FOREIGN KEY (`fund_id`) REFERENCES `uni_fin_funds` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ereq_project` FOREIGN KEY (`project_id`) REFERENCES `uni_fin_projects` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ereq_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ereq_values` CHECK (`estimated_amount` > 0 AND `advance_amount` >= 0 AND `advance_amount` <= `estimated_amount` AND `end_date` >= `start_date`),
    CONSTRAINT `chk_ereq_cancelled` CHECK (`status` <> 'cancelled' OR (`cancelled_at` IS NOT NULL AND `cancel_reason` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Prior sanction of a spend with an optional advance (M9-Q2).';

CREATE TABLE IF NOT EXISTS `uni_exp_imprests` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `org_unit_id` INT UNSIGNED NOT NULL,
    `custodian_staff_id` INT NOT NULL,
    `amount` DECIMAL(20,2) NOT NULL COMMENT 'Fixed amount held',
    `purpose` VARCHAR(500) NOT NULL,
    `status` ENUM('draft','pending','returned','approved','active','closed','rejected','cancelled') NOT NULL DEFAULT 'draft' COMMENT 'approved = to be paid; active = paid',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'M4 uni_exp_imprest',
    `approved_at` DATETIME NULL DEFAULT NULL,
    `closed_at` DATETIME NULL DEFAULT NULL,
    `close_reason` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_eimp_unit` (`org_unit_id`, `status`),
    KEY `idx_eimp_custodian` (`custodian_staff_id`),
    KEY `idx_eimp_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_eimp_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_eimp_custodian` FOREIGN KEY (`custodian_staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_eimp_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_eimp_values` CHECK (`amount` > 0 AND (`status` <> 'closed' OR `closed_at` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Imprest (standing advance) of a unit custodian (M9-Q7).';

CREATE TABLE IF NOT EXISTS `uni_exp_payments` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `payment_no` VARCHAR(40) NOT NULL COMMENT 'From uni_number_series key uni_exp_payment',
    `year_id` INT UNSIGNED NOT NULL,
    `staff_id` INT NOT NULL COMMENT 'Payee',
    `payment_date` DATE NOT NULL,
    `bank_role` VARCHAR(40) NOT NULL COMMENT 'Posting rule role bank_... of uni_exp_payment / paid',
    `payment_mode_id` INT UNSIGNED NULL DEFAULT NULL,
    `instrument_no` VARCHAR(40) NULL DEFAULT NULL COMMENT 'UTR / cheque number',
    `amount` DECIMAL(20,2) NOT NULL,
    `pay_run` VARCHAR(40) NULL DEFAULT NULL COMMENT 'Pay run that made it (bank advice list)',
    `status` ENUM('paid','cancelled') NOT NULL DEFAULT 'paid',
    `posting_id` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'Set right after the row is inserted (same transaction); the voucher names the payment',
    `reversal_posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `cancelled_by` INT NULL DEFAULT NULL,
    `cancelled_at` DATETIME NULL DEFAULT NULL,
    `cancel_reason` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_epay_no` (`fk_branchID`, `payment_no`),
    KEY `idx_epay_staff` (`staff_id`),
    KEY `idx_epay_run` (`fk_branchID`, `pay_run`),
    KEY `idx_epay_year` (`year_id`),
    KEY `idx_epay_mode` (`payment_mode_id`),
    KEY `idx_epay_posting` (`posting_id`),
    KEY `idx_epay_reversal` (`reversal_posting_id`),
    CONSTRAINT `fk_epay_year` FOREIGN KEY (`year_id`) REFERENCES `uni_fin_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_epay_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_epay_mode` FOREIGN KEY (`payment_mode_id`) REFERENCES `payment_modes` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_epay_posting` FOREIGN KEY (`posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_epay_reversal` FOREIGN KEY (`reversal_posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_epay_values` CHECK (`amount` > 0 AND REGEXP_LIKE(`bank_role`, '^bank_[a-z0-9_]{1,35}$', 'c')
        AND (`status` <> 'cancelled' OR (`reversal_posting_id` IS NOT NULL AND `cancelled_at` IS NOT NULL AND `cancel_reason` IS NOT NULL)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Payments to staff for approved claims and advances (M9-Q6).';

CREATE TABLE IF NOT EXISTS `uni_exp_advances` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `advance_no` VARCHAR(40) NOT NULL COMMENT 'From uni_number_series key uni_exp_advance',
    `year_id` INT UNSIGNED NOT NULL,
    `advance_kind` ENUM('purpose','imprest') NOT NULL,
    `request_id` INT UNSIGNED NULL DEFAULT NULL,
    `imprest_id` INT UNSIGNED NULL DEFAULT NULL,
    `staff_id` INT NOT NULL,
    `org_unit_id` INT UNSIGNED NOT NULL,
    `amount` DECIMAL(20,2) NOT NULL,
    `due_date` DATE NULL DEFAULT NULL COMMENT 'Purpose advance: settle by (request end + settle days)',
    `status` ENUM('approved','paid','settled','cancelled') NOT NULL DEFAULT 'approved' COMMENT 'approved = to be paid; paid = open; settled = nothing outstanding',
    `payment_id` INT UNSIGNED NULL DEFAULT NULL,
    `paid_on` DATE NULL DEFAULT NULL,
    `settled_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Set off against claims',
    `returned_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Paid back by the staff member',
    `recovered_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Recovered from salary',
    `recovery_marked` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Marked for salary recovery, not yet recovered',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_eadv_no` (`fk_branchID`, `advance_no`),
    UNIQUE KEY `uk_eadv_request` (`request_id`),
    KEY `idx_eadv_imprest` (`imprest_id`),
    KEY `idx_eadv_staff` (`staff_id`, `status`),
    KEY `idx_eadv_status` (`fk_branchID`, `status`),
    KEY `idx_eadv_year` (`year_id`),
    KEY `idx_eadv_unit` (`org_unit_id`),
    KEY `idx_eadv_payment` (`payment_id`),
    CONSTRAINT `fk_eadv_year` FOREIGN KEY (`year_id`) REFERENCES `uni_fin_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_eadv_request` FOREIGN KEY (`request_id`) REFERENCES `uni_exp_requests` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_eadv_imprest` FOREIGN KEY (`imprest_id`) REFERENCES `uni_exp_imprests` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_eadv_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_eadv_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_eadv_payment` FOREIGN KEY (`payment_id`) REFERENCES `uni_exp_payments` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_eadv_kind` CHECK ((`advance_kind` = 'purpose' AND `request_id` IS NOT NULL AND `imprest_id` IS NULL AND `due_date` IS NOT NULL)
        OR (`advance_kind` = 'imprest' AND `imprest_id` IS NOT NULL AND `request_id` IS NULL)),
    CONSTRAINT `chk_eadv_amounts` CHECK (`amount` > 0 AND `settled_amount` >= 0 AND `returned_amount` >= 0 AND `recovered_amount` >= 0 AND `recovery_marked` >= 0
        AND `settled_amount` + `returned_amount` + `recovered_amount` + `recovery_marked` <= `amount`),
    CONSTRAINT `chk_eadv_paid` CHECK (`status` IN ('approved','cancelled') OR (`payment_id` IS NOT NULL AND `paid_on` IS NOT NULL)),
    CONSTRAINT `chk_eadv_settled` CHECK (`status` <> 'settled' OR `settled_amount` + `returned_amount` + `recovered_amount` = `amount`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Purpose and imprest advances to staff (M9-Q7).';

CREATE TABLE IF NOT EXISTS `uni_exp_claims` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `claim_no` VARCHAR(40) NOT NULL COMMENT 'From uni_number_series key uni_exp_claim',
    `year_id` INT UNSIGNED NOT NULL,
    `claim_kind` ENUM('general','travel','imprest') NOT NULL,
    `staff_id` INT NOT NULL COMMENT 'Claimant',
    `raised_by` INT NOT NULL COMMENT 'Staff or admin id who entered it',
    `org_unit_id` INT UNSIGNED NOT NULL,
    `request_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Prior sanction (and its advance) the claim settles',
    `imprest_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Imprest top-up claim',
    `title` VARCHAR(255) NOT NULL,
    `budget_head_id` INT UNSIGNED NOT NULL COMMENT 'Default tags of the lines',
    `fund_id` INT UNSIGNED NOT NULL,
    `project_id` INT UNSIGNED NULL DEFAULT NULL,
    `category_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Travel claim: category of fare, stay, local and DA lines',
    `grade_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Travel claim: grade used',
    `rule_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Travel claim: rule in force on the first journey',
    `free_board` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Free meals or stay were provided (DA cut)',
    `claimed_total` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `approved_total` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'After entitlement caps and approver reductions',
    `advance_set_off` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Part settled against the advance',
    `payable_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'approved_total - advance_set_off',
    `paid_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `flags` VARCHAR(500) NULL DEFAULT NULL COMMENT 'Warnings for the approver: splitting, old spend, above entitlement',
    `late_allowed_by` INT NULL DEFAULT NULL COMMENT 'Finance office allowed spend older than the limit',
    `late_reason` VARCHAR(500) NULL DEFAULT NULL,
    `submit_round` SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Times sent; names the budget lines of each round',
    `status` ENUM('draft','pending','returned','approved','rejected','cancelled') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'M4 uni_exp_claim',
    `posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `reversal_posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `approved_at` DATETIME NULL DEFAULT NULL,
    `cancelled_by` INT NULL DEFAULT NULL,
    `cancelled_at` DATETIME NULL DEFAULT NULL,
    `cancel_reason` VARCHAR(500) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ecl_no` (`fk_branchID`, `claim_no`),
    KEY `idx_ecl_staff` (`staff_id`, `status`),
    KEY `idx_ecl_status` (`fk_branchID`, `status`),
    KEY `idx_ecl_year` (`year_id`),
    KEY `idx_ecl_unit` (`org_unit_id`),
    KEY `idx_ecl_request` (`request_id`),
    KEY `idx_ecl_imprest` (`imprest_id`),
    KEY `idx_ecl_head` (`budget_head_id`),
    KEY `idx_ecl_fund` (`fund_id`),
    KEY `idx_ecl_project` (`project_id`),
    KEY `idx_ecl_category` (`category_id`),
    KEY `idx_ecl_grade` (`grade_id`),
    KEY `idx_ecl_rule` (`rule_id`),
    KEY `idx_ecl_workflow` (`workflow_instance_id`),
    KEY `idx_ecl_posting` (`posting_id`),
    KEY `idx_ecl_reversal` (`reversal_posting_id`),
    CONSTRAINT `fk_ecl_year` FOREIGN KEY (`year_id`) REFERENCES `uni_fin_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ecl_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ecl_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ecl_request` FOREIGN KEY (`request_id`) REFERENCES `uni_exp_requests` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ecl_imprest` FOREIGN KEY (`imprest_id`) REFERENCES `uni_exp_imprests` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ecl_head` FOREIGN KEY (`budget_head_id`) REFERENCES `uni_fin_budget_heads` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ecl_fund` FOREIGN KEY (`fund_id`) REFERENCES `uni_fin_funds` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ecl_project` FOREIGN KEY (`project_id`) REFERENCES `uni_fin_projects` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ecl_category` FOREIGN KEY (`category_id`) REFERENCES `uni_exp_categories` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ecl_grade` FOREIGN KEY (`grade_id`) REFERENCES `uni_exp_travel_grades` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ecl_rule` FOREIGN KEY (`rule_id`) REFERENCES `uni_exp_travel_rules` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ecl_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ecl_posting` FOREIGN KEY (`posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ecl_reversal` FOREIGN KEY (`reversal_posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ecl_kind` CHECK ((`claim_kind` = 'imprest') = (`imprest_id` IS NOT NULL) AND (`claim_kind` <> 'imprest' OR `request_id` IS NULL)
        AND (`claim_kind` <> 'travel' OR `category_id` IS NOT NULL)),
    CONSTRAINT `chk_ecl_amounts` CHECK (`claimed_total` >= 0 AND `approved_total` >= 0 AND `approved_total` <= `claimed_total` AND `advance_set_off` >= 0
        AND `advance_set_off` <= `approved_total` AND `payable_amount` = `approved_total` - `advance_set_off` AND `paid_amount` >= 0 AND `paid_amount` <= `payable_amount`),
    CONSTRAINT `chk_ecl_posted` CHECK ((`status` <> 'approved' OR `posting_id` IS NOT NULL) AND (`status` <> 'cancelled' OR `posting_id` IS NULL OR `reversal_posting_id` IS NOT NULL)),
    CONSTRAINT `chk_ecl_cancelled` CHECK (`status` <> 'cancelled' OR (`cancelled_at` IS NOT NULL AND `cancel_reason` IS NOT NULL)),
    CONSTRAINT `chk_ecl_late` CHECK ((`late_allowed_by` IS NULL) = (`late_reason` IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='General, travel and imprest top-up claims (M9-Q2, Q8).';

CREATE TABLE IF NOT EXISTS `uni_exp_claim_journeys` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `claim_id` INT UNSIGNED NOT NULL,
    `seq` SMALLINT UNSIGNED NOT NULL,
    `from_place` VARCHAR(100) NOT NULL,
    `to_place` VARCHAR(100) NOT NULL,
    `to_city_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'NULL = a place not on the city list ("other")',
    `depart_at` DATETIME NOT NULL,
    `arrive_at` DATETIME NOT NULL,
    `mode` ENUM('air','rail','road') NOT NULL,
    `travel_class` VARCHAR(20) NOT NULL,
    `entitled_class` VARCHAR(20) NULL DEFAULT NULL COMMENT 'Highest class of the grade; NULL = mode not allowed',
    `above_class` TINYINT(1) NOT NULL DEFAULT 0,
    `fare` DECIMAL(20,2) NOT NULL,
    `entitled_fare` DECIMAL(20,2) NULL DEFAULT NULL COMMENT 'Fare of the entitled class, given when travelled above it',
    `ticket_no` VARCHAR(60) NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ecj_seq` (`claim_id`, `seq`),
    KEY `idx_ecj_city` (`to_city_id`),
    CONSTRAINT `fk_ecj_claim` FOREIGN KEY (`claim_id`) REFERENCES `uni_exp_claims` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ecj_city` FOREIGN KEY (`to_city_id`) REFERENCES `uni_exp_cities` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ecj_values` CHECK (`arrive_at` > `depart_at` AND `fare` >= 0 AND (`entitled_fare` IS NULL OR (`entitled_fare` >= 0 AND `entitled_fare` <= `fare`))
        AND (`above_class` = 0 OR `entitled_fare` IS NOT NULL OR `entitled_class` IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Journeys of a travel claim (M9-Q8).';

CREATE TABLE IF NOT EXISTS `uni_exp_claim_lines` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `claim_id` INT UNSIGNED NOT NULL,
    `line_no` SMALLINT UNSIGNED NOT NULL,
    `line_type` ENUM('expense','fare','stay','local','da') NOT NULL DEFAULT 'expense' COMMENT 'fare / da are made by the system from the journeys',
    `journey_id` INT UNSIGNED NULL DEFAULT NULL,
    `category_id` INT UNSIGNED NOT NULL,
    `expense_date` DATE NOT NULL,
    `description` VARCHAR(255) NOT NULL,
    `city_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Stay / local travel city (NULL = other)',
    `units` SMALLINT UNSIGNED NULL DEFAULT NULL COMMENT 'Nights (stay) or days (local)',
    `vendor_name` VARCHAR(150) NULL DEFAULT NULL,
    `vendor_gstin` VARCHAR(15) NULL DEFAULT NULL,
    `bill_no` VARCHAR(40) NULL DEFAULT NULL,
    `bill_date` DATE NULL DEFAULT NULL,
    `amount` DECIMAL(20,2) NOT NULL COMMENT 'Claimed',
    `entitled_amount` DECIMAL(20,2) NULL DEFAULT NULL COMMENT 'Entitlement of travel lines; NULL = no rule',
    `approved_amount` DECIMAL(20,2) NOT NULL COMMENT 'Claimed capped at the entitlement, or as the approver set it',
    `excess_allowed_by` INT NULL DEFAULT NULL COMMENT 'Approver who allowed more than the entitlement',
    `excess_reason` VARCHAR(500) NULL DEFAULT NULL,
    `reduced_by` INT NULL DEFAULT NULL,
    `reduction_reason` VARCHAR(500) NULL DEFAULT NULL,
    `budget_head_id` INT UNSIGNED NOT NULL,
    `fund_id` INT UNSIGNED NOT NULL,
    `project_id` INT UNSIGNED NULL DEFAULT NULL,
    `flags` VARCHAR(255) NULL DEFAULT NULL COMMENT 'above_entitlement, possible_split, old_spend',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ecln_no` (`claim_id`, `line_no`),
    UNIQUE KEY `uk_ecln_journey` (`journey_id`),
    KEY `idx_ecln_category` (`category_id`, `expense_date`),
    KEY `idx_ecln_city` (`city_id`),
    KEY `idx_ecln_bill` (`vendor_gstin`, `bill_no`),
    KEY `idx_ecln_head` (`budget_head_id`),
    KEY `idx_ecln_fund` (`fund_id`),
    KEY `idx_ecln_project` (`project_id`),
    CONSTRAINT `fk_ecln_claim` FOREIGN KEY (`claim_id`) REFERENCES `uni_exp_claims` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ecln_journey` FOREIGN KEY (`journey_id`) REFERENCES `uni_exp_claim_journeys` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ecln_category` FOREIGN KEY (`category_id`) REFERENCES `uni_exp_categories` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ecln_city` FOREIGN KEY (`city_id`) REFERENCES `uni_exp_cities` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ecln_head` FOREIGN KEY (`budget_head_id`) REFERENCES `uni_fin_budget_heads` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ecln_fund` FOREIGN KEY (`fund_id`) REFERENCES `uni_fin_funds` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ecln_project` FOREIGN KEY (`project_id`) REFERENCES `uni_fin_projects` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ecln_type` CHECK ((`line_type` = 'fare') = (`journey_id` IS NOT NULL) AND (`line_type` NOT IN ('stay','local') OR (`units` IS NOT NULL AND `units` > 0))),
    CONSTRAINT `chk_ecln_amounts` CHECK (`amount` >= 0 AND `approved_amount` >= 0 AND `approved_amount` <= `amount` AND (`entitled_amount` IS NULL OR `entitled_amount` >= 0)
        AND (`entitled_amount` IS NULL OR `approved_amount` <= `entitled_amount` OR `excess_allowed_by` IS NOT NULL)),
    CONSTRAINT `chk_ecln_reasons` CHECK ((`excess_allowed_by` IS NULL) = (`excess_reason` IS NULL) AND (`reduced_by` IS NULL) = (`reduction_reason` IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Claim lines with entitlement, approver changes and budget tags (M9-Q2, Q3, Q4, Q8).';

CREATE TABLE IF NOT EXISTS `uni_exp_advance_events` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `advance_id` INT UNSIGNED NOT NULL,
    `event_type` ENUM('settled','returned','recovered') NOT NULL COMMENT 'settled: set off by a claim; returned: paid back; recovered: from salary',
    `claim_id` INT UNSIGNED NULL DEFAULT NULL,
    `amount` DECIMAL(20,2) NOT NULL,
    `event_date` DATE NOT NULL,
    `reference` VARCHAR(60) NULL DEFAULT NULL COMMENT 'UTR / receipt no. or payslip month',
    `bank_role` VARCHAR(40) NULL DEFAULT NULL,
    `posting_id` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'returned / recovered: source uni_exp_advance, document = this event (set right after the row is inserted, same transaction)',
    `reversed_at` DATETIME NULL DEFAULT NULL COMMENT 'Set-off undone because the claim was cancelled',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_eaev_advance` (`advance_id`),
    KEY `idx_eaev_claim` (`claim_id`),
    KEY `idx_eaev_posting` (`posting_id`),
    CONSTRAINT `fk_eaev_advance` FOREIGN KEY (`advance_id`) REFERENCES `uni_exp_advances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_eaev_claim` FOREIGN KEY (`claim_id`) REFERENCES `uni_exp_claims` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_eaev_posting` FOREIGN KEY (`posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_eaev_values` CHECK (`amount` > 0 AND (`event_type` = 'settled') = (`claim_id` IS NOT NULL)
        AND (`event_type` <> 'returned' OR `bank_role` IS NOT NULL) AND (`reversed_at` IS NULL OR `event_type` = 'settled'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Settlements, returns and salary recoveries of advances (M9-Q7).';

CREATE TABLE IF NOT EXISTS `uni_exp_payment_items` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `payment_id` INT UNSIGNED NOT NULL,
    `claim_id` INT UNSIGNED NULL DEFAULT NULL,
    `advance_id` INT UNSIGNED NULL DEFAULT NULL,
    `amount` DECIMAL(20,2) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_epi_claim` (`payment_id`, `claim_id`),
    UNIQUE KEY `uk_epi_advance` (`payment_id`, `advance_id`),
    KEY `idx_epi_claim` (`claim_id`),
    KEY `idx_epi_advance` (`advance_id`),
    CONSTRAINT `fk_epi_payment` FOREIGN KEY (`payment_id`) REFERENCES `uni_exp_payments` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_epi_claim` FOREIGN KEY (`claim_id`) REFERENCES `uni_exp_claims` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_epi_advance` FOREIGN KEY (`advance_id`) REFERENCES `uni_exp_advances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_epi_one` CHECK ((`claim_id` IS NULL) <> (`advance_id` IS NULL) AND `amount` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Claims and advances a staff payment pays (M9-Q6).';

CREATE TABLE IF NOT EXISTS `uni_exp_schedules` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `vendor_id` INT NOT NULL,
    `org_unit_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(255) NOT NULL,
    `frequency` ENUM('monthly','quarterly','half_yearly','yearly') NOT NULL,
    `start_date` DATE NOT NULL COMMENT 'First due date',
    `end_date` DATE NULL DEFAULT NULL,
    `lines_json` TEXT NOT NULL COMMENT 'Bill line template: category, description, amount, GST, budget tags',
    `last_due_on` DATE NULL DEFAULT NULL COMMENT 'Latest due date a draft bill was made for',
    `status` ENUM('active','paused','ended') NOT NULL DEFAULT 'active',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_esch_vendor` (`vendor_id`),
    KEY `idx_esch_unit` (`org_unit_id`),
    KEY `idx_esch_status` (`fk_branchID`, `status`),
    CONSTRAINT `fk_esch_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendor` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_esch_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_esch_dates` CHECK (`end_date` IS NULL OR `end_date` >= `start_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Recurring vendor bills (M9-Q9).';

CREATE TABLE IF NOT EXISTS `uni_exp_bills` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `bill_no` VARCHAR(40) NOT NULL COMMENT 'From uni_number_series key uni_exp_bill',
    `year_id` INT UNSIGNED NOT NULL,
    `vendor_id` INT NOT NULL,
    `org_unit_id` INT UNSIGNED NOT NULL,
    `schedule_id` INT UNSIGNED NULL DEFAULT NULL,
    `due_on` DATE NULL DEFAULT NULL COMMENT 'Due date of the schedule this draft was made for',
    `vendor_bill_no` VARCHAR(40) NULL DEFAULT NULL COMMENT 'Required before sending',
    `vendor_bill_date` DATE NULL DEFAULT NULL,
    `description` VARCHAR(500) NOT NULL,
    `taxable_total` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `gst_total` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `bill_total` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `paid_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `payment_status` ENUM('unpaid','part_paid','paid') NOT NULL DEFAULT 'unpaid',
    `flags` VARCHAR(500) NULL DEFAULT NULL,
    `submit_round` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `status` ENUM('draft','pending','returned','approved','rejected','cancelled') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'M4 uni_exp_bill',
    `posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `reversal_posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `approved_at` DATETIME NULL DEFAULT NULL,
    `cancelled_by` INT NULL DEFAULT NULL,
    `cancelled_at` DATETIME NULL DEFAULT NULL,
    `cancel_reason` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ebl_no` (`fk_branchID`, `bill_no`),
    UNIQUE KEY `uk_ebl_schedule_due` (`schedule_id`, `due_on`),
    KEY `idx_ebl_vendor` (`vendor_id`, `vendor_bill_no`),
    KEY `idx_ebl_status` (`fk_branchID`, `status`),
    KEY `idx_ebl_year` (`year_id`),
    KEY `idx_ebl_unit` (`org_unit_id`),
    KEY `idx_ebl_workflow` (`workflow_instance_id`),
    KEY `idx_ebl_posting` (`posting_id`),
    KEY `idx_ebl_reversal` (`reversal_posting_id`),
    CONSTRAINT `fk_ebl_year` FOREIGN KEY (`year_id`) REFERENCES `uni_fin_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ebl_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendor` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ebl_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ebl_schedule` FOREIGN KEY (`schedule_id`) REFERENCES `uni_exp_schedules` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ebl_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ebl_posting` FOREIGN KEY (`posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ebl_reversal` FOREIGN KEY (`reversal_posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ebl_amounts` CHECK (`taxable_total` >= 0 AND `gst_total` >= 0 AND `bill_total` = `taxable_total` + `gst_total` AND `paid_amount` >= 0 AND `paid_amount` <= `bill_total`),
    CONSTRAINT `chk_ebl_schedule` CHECK ((`schedule_id` IS NULL) = (`due_on` IS NULL)),
    CONSTRAINT `chk_ebl_sent` CHECK (`status` IN ('draft','cancelled') OR (`vendor_bill_no` IS NOT NULL AND `vendor_bill_date` IS NOT NULL)),
    CONSTRAINT `chk_ebl_posted` CHECK ((`status` <> 'approved' OR `posting_id` IS NOT NULL) AND (`status` <> 'cancelled' OR `posting_id` IS NULL OR `reversal_posting_id` IS NOT NULL)),
    CONSTRAINT `chk_ebl_cancelled` CHECK (`status` <> 'cancelled' OR (`cancelled_at` IS NOT NULL AND `cancel_reason` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Vendor bills that need no purchase order (M9-Q9).';

CREATE TABLE IF NOT EXISTS `uni_exp_bill_lines` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `bill_id` INT UNSIGNED NOT NULL,
    `line_no` SMALLINT UNSIGNED NOT NULL,
    `category_id` INT UNSIGNED NOT NULL,
    `description` VARCHAR(255) NOT NULL,
    `taxable_amount` DECIMAL(20,2) NOT NULL,
    `gst_rate` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `gst_type` ENUM('intra','inter') NOT NULL DEFAULT 'intra',
    `gst_credit` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'GST can be claimed as input credit',
    `cgst_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `sgst_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `igst_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `line_total` DECIMAL(20,2) NOT NULL,
    `budget_amount` DECIMAL(20,2) NOT NULL COMMENT 'Cost to the university: total, or taxable with GST credit',
    `budget_head_id` INT UNSIGNED NOT NULL,
    `fund_id` INT UNSIGNED NOT NULL,
    `project_id` INT UNSIGNED NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ebln_no` (`bill_id`, `line_no`),
    KEY `idx_ebln_category` (`category_id`),
    KEY `idx_ebln_head` (`budget_head_id`),
    KEY `idx_ebln_fund` (`fund_id`),
    KEY `idx_ebln_project` (`project_id`),
    CONSTRAINT `fk_ebln_bill` FOREIGN KEY (`bill_id`) REFERENCES `uni_exp_bills` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ebln_category` FOREIGN KEY (`category_id`) REFERENCES `uni_exp_categories` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ebln_head` FOREIGN KEY (`budget_head_id`) REFERENCES `uni_fin_budget_heads` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ebln_fund` FOREIGN KEY (`fund_id`) REFERENCES `uni_fin_funds` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ebln_project` FOREIGN KEY (`project_id`) REFERENCES `uni_fin_projects` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ebln_amounts` CHECK (`taxable_amount` > 0 AND `gst_rate` BETWEEN 0 AND 40 AND `cgst_amount` >= 0 AND `sgst_amount` >= 0 AND `igst_amount` >= 0
        AND `line_total` = `taxable_amount` + `cgst_amount` + `sgst_amount` + `igst_amount`
        AND `budget_amount` = IF(`gst_credit` = 1, `taxable_amount`, `line_total`) AND (`gst_type` = 'intra' OR (`cgst_amount` = 0 AND `sgst_amount` = 0)) AND (`gst_type` = 'inter' OR `igst_amount` = 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Lines of a vendor expense bill with GST and budget tags (M9-Q9).';

CREATE TABLE IF NOT EXISTS `uni_exp_bill_payments` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `payment_id` INT UNSIGNED NOT NULL COMMENT 'M8b proc_payments',
    `bill_id` INT UNSIGNED NOT NULL,
    `gross_amount` DECIMAL(20,2) NOT NULL COMMENT 'Part of the bill settled, TDS included',
    `tds_section` VARCHAR(10) NULL DEFAULT NULL,
    `tds_rate` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `tds_base` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Taxable amount, without GST',
    `tds_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `tds_override_reason` VARCHAR(500) NULL DEFAULT NULL,
    `gst_tds_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `net_amount` DECIMAL(20,2) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ebp_pair` (`payment_id`, `bill_id`),
    KEY `idx_ebp_bill` (`bill_id`),
    CONSTRAINT `fk_ebp_payment` FOREIGN KEY (`payment_id`) REFERENCES `proc_payments` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ebp_bill` FOREIGN KEY (`bill_id`) REFERENCES `uni_exp_bills` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ebp_amounts` CHECK (`gross_amount` > 0 AND `tds_rate` BETWEEN 0 AND 50 AND `tds_base` >= 0 AND `tds_amount` >= 0 AND `gst_tds_amount` >= 0
        AND `net_amount` = `gross_amount` - `tds_amount` - `gst_tds_amount` AND `net_amount` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Vendor bills settled by an M8b vendor payment, beside proc_payment_invoices (M9-Q9).';

CREATE TABLE IF NOT EXISTS `uni_exp_files` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `request_id` INT UNSIGNED NULL DEFAULT NULL,
    `claim_id` INT UNSIGNED NULL DEFAULT NULL,
    `claim_line_no` SMALLINT UNSIGNED NULL DEFAULT NULL COMMENT 'Bill or ticket of one claim line (line_no; lines are rewritten while a draft)',
    `bill_id` INT UNSIGNED NULL DEFAULT NULL,
    `kind` ENUM('bill','ticket','boarding_pass','approval','other') NOT NULL,
    `original_name` VARCHAR(150) NOT NULL,
    `file_path` VARCHAR(255) NOT NULL COMMENT 'Relative to secure/uniexp/',
    `mime_type` VARCHAR(60) NOT NULL,
    `size_bytes` INT UNSIGNED NOT NULL,
    `sha256` CHAR(64) NOT NULL,
    `uploaded_by` INT NOT NULL,
    `uploaded_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_efile_request` (`request_id`),
    KEY `idx_efile_claim` (`claim_id`),
    KEY `idx_efile_bill` (`bill_id`),
    CONSTRAINT `fk_efile_request` FOREIGN KEY (`request_id`) REFERENCES `uni_exp_requests` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_efile_claim` FOREIGN KEY (`claim_id`) REFERENCES `uni_exp_claims` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_efile_bill` FOREIGN KEY (`bill_id`) REFERENCES `uni_exp_bills` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_efile_owner` CHECK ((`request_id` IS NOT NULL) + (`claim_id` IS NOT NULL) + (`bill_id` IS NOT NULL) = 1 AND (`claim_line_no` IS NULL OR `claim_id` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Bills, tickets and other files of requests, claims and bills (M9-Q10).';

ALTER TABLE `uni_workflow_steps`
    MODIFY COLUMN `approver_type` ENUM('position','staff','role','project_pi') NOT NULL COMMENT 'project_pi: the PI of the project(s) on the document (M9-Q10)',
    DROP CHECK `chk_uws_approver`,
    ADD CONSTRAINT `chk_uws_approver` CHECK (
        (`approver_type` = 'position' AND `position_code` IS NOT NULL) OR
        (`approver_type` = 'staff' AND `staff_id` IS NOT NULL) OR
        (`approver_type` = 'role' AND `role_id` IS NOT NULL) OR
        (`approver_type` = 'project_pi'));

-- @down
ALTER TABLE `uni_workflow_steps`
    DROP CHECK `chk_uws_approver`,
    MODIFY COLUMN `approver_type` ENUM('position','staff','role') NOT NULL,
    ADD CONSTRAINT `chk_uws_approver` CHECK (
        (`approver_type` = 'position' AND `position_code` IS NOT NULL) OR
        (`approver_type` = 'staff' AND `staff_id` IS NOT NULL) OR
        (`approver_type` = 'role' AND `role_id` IS NOT NULL));
DROP TABLE IF EXISTS `uni_exp_files`;
DROP TABLE IF EXISTS `uni_exp_bill_payments`;
DROP TABLE IF EXISTS `uni_exp_bill_lines`;
DROP TABLE IF EXISTS `uni_exp_bills`;
DROP TABLE IF EXISTS `uni_exp_schedules`;
DROP TABLE IF EXISTS `uni_exp_payment_items`;
DROP TABLE IF EXISTS `uni_exp_advance_events`;
DROP TABLE IF EXISTS `uni_exp_claim_lines`;
DROP TABLE IF EXISTS `uni_exp_claim_journeys`;
DROP TABLE IF EXISTS `uni_exp_claims`;
DROP TABLE IF EXISTS `uni_exp_advances`;
DROP TABLE IF EXISTS `uni_exp_payments`;
DROP TABLE IF EXISTS `uni_exp_imprests`;
DROP TABLE IF EXISTS `uni_exp_requests`;
DROP TABLE IF EXISTS `uni_exp_cities`;
DROP TABLE IF EXISTS `uni_exp_travel_rule_rates`;
DROP TABLE IF EXISTS `uni_exp_travel_rules`;
DROP TABLE IF EXISTS `uni_exp_grade_designations`;
DROP TABLE IF EXISTS `uni_exp_categories`;
DROP TABLE IF EXISTS `uni_exp_settings`;
DROP TABLE IF EXISTS `uni_exp_travel_grades`;
