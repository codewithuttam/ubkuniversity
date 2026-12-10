-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Owner approved U7-Q1..Q10 as recommended on 2026-12-10 (docs/university/E6_U7_Student_Finance_Design.html).
-- On approval: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline), after 20261209_020.
-- =====================================================================================================
-- @name: University student finance (U7): semester fee demands from the fee masters, instalments and late fee, concessions, scholarships, collection with legacy receipts, refunds under the UGC slabs, automatic fee clearance
-- @module: ERP
-- @type: schema
-- @risk: low
-- @release: university-1.16
-- @description: Module U7 (phase E6). uni_fee_settings (U7 live per branch, late fee rule, default instalment plan; the row is also the lock of every U7 write), uni_fee_type_rules (per fee type: refundable by policy / always / never, income role, concession allowed), uni_fee_plans + uni_fee_plan_parts (instalment templates per programme and semester), uni_fee_demands + uni_fee_instalments + uni_fee_demand_lines (stored dues per semester registration, raised from fee_groups_feetype; amounts copied; concession, scholarship, deferred, paid, written off and refunded per line), uni_fee_concession_schemes + uni_fee_concession_scheme_types + uni_fee_concessions (M4 uni_fee_concession), uni_fee_scholarship_schemes + uni_fee_scholarship_scheme_types + uni_fee_scholarships (portal application id and status; M4 uni_fee_scholarship), uni_fee_refund_policies + uni_fee_refund_policy_slabs (UGC slabs), uni_fee_scholarship_batches, uni_fee_receipts + uni_fee_receipt_allocations (each receipt also writes one fee_receipt row and student_fees_master rows), uni_fee_scholarship_batch_items, uni_fee_online_orders (UFE orders), uni_fee_refunds + uni_fee_refund_lines (M4 uni_fee_refund), uni_fee_adjustments and uni_fee_events (append-only; triggers block UPDATE and DELETE). Adds the M3 position fee_officer. No existing table is altered. Real foreign keys everywhere; actors have no FK, as in M4.
-- @prerequisites: [{"type":"table_exists","table":"students"},{"type":"table_exists","table":"feetype"},{"type":"table_exists","table":"fee_groups_feetype"},{"type":"table_exists","table":"fee_receipt"},{"type":"table_exists","table":"student_fees_master"},{"type":"table_exists","table":"uni_positions"},{"type":"table_exists","table":"uni_programmes"},{"type":"table_exists","table":"uni_student_academic"},{"type":"table_exists","table":"uni_semester_registrations"},{"type":"table_exists","table":"uni_term_calendars"},{"type":"table_exists","table":"uni_workflow_instances"},{"type":"table_exists","table":"uni_fin_postings"},{"type":"table_exists","table":"uni_fin_funds"}]
-- @verify: [{"type":"table_exists","table":"uni_fee_plans"},{"type":"table_exists","table":"uni_fee_plan_parts"},{"type":"table_exists","table":"uni_fee_settings"},{"type":"table_exists","table":"uni_fee_type_rules"},{"type":"table_exists","table":"uni_fee_demands"},{"type":"table_exists","table":"uni_fee_instalments"},{"type":"table_exists","table":"uni_fee_demand_lines"},{"type":"table_exists","table":"uni_fee_concession_schemes"},{"type":"table_exists","table":"uni_fee_concession_scheme_types"},{"type":"table_exists","table":"uni_fee_concessions"},{"type":"table_exists","table":"uni_fee_scholarship_schemes"},{"type":"table_exists","table":"uni_fee_scholarship_scheme_types"},{"type":"table_exists","table":"uni_fee_scholarships"},{"type":"table_exists","table":"uni_fee_refund_policies"},{"type":"table_exists","table":"uni_fee_refund_policy_slabs"},{"type":"table_exists","table":"uni_fee_scholarship_batches"},{"type":"table_exists","table":"uni_fee_receipts"},{"type":"table_exists","table":"uni_fee_receipt_allocations"},{"type":"table_exists","table":"uni_fee_scholarship_batch_items"},{"type":"table_exists","table":"uni_fee_online_orders"},{"type":"table_exists","table":"uni_fee_refunds"},{"type":"table_exists","table":"uni_fee_refund_lines"},{"type":"table_exists","table":"uni_fee_adjustments"},{"type":"table_exists","table":"uni_fee_events"},{"type":"trigger_exists","name":"trg_ufa_no_update"},{"type":"trigger_exists","name":"trg_ufa_no_delete"},{"type":"trigger_exists","name":"trg_ufe_no_update"},{"type":"trigger_exists","name":"trg_ufe_no_delete"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"uni_fee_plans"},{"type":"table_not_exists","table":"uni_fee_plan_parts"},{"type":"table_not_exists","table":"uni_fee_settings"},{"type":"table_not_exists","table":"uni_fee_type_rules"},{"type":"table_not_exists","table":"uni_fee_demands"},{"type":"table_not_exists","table":"uni_fee_instalments"},{"type":"table_not_exists","table":"uni_fee_demand_lines"},{"type":"table_not_exists","table":"uni_fee_concession_schemes"},{"type":"table_not_exists","table":"uni_fee_concession_scheme_types"},{"type":"table_not_exists","table":"uni_fee_concessions"},{"type":"table_not_exists","table":"uni_fee_scholarship_schemes"},{"type":"table_not_exists","table":"uni_fee_scholarship_scheme_types"},{"type":"table_not_exists","table":"uni_fee_scholarships"},{"type":"table_not_exists","table":"uni_fee_refund_policies"},{"type":"table_not_exists","table":"uni_fee_refund_policy_slabs"},{"type":"table_not_exists","table":"uni_fee_scholarship_batches"},{"type":"table_not_exists","table":"uni_fee_receipts"},{"type":"table_not_exists","table":"uni_fee_receipt_allocations"},{"type":"table_not_exists","table":"uni_fee_scholarship_batch_items"},{"type":"table_not_exists","table":"uni_fee_online_orders"},{"type":"table_not_exists","table":"uni_fee_refunds"},{"type":"table_not_exists","table":"uni_fee_refund_lines"},{"type":"table_not_exists","table":"uni_fee_adjustments"},{"type":"table_not_exists","table":"uni_fee_events"}]
-- @recovery: Safe to retry in full: only CREATE TABLE IF NOT EXISTS, INSERT IGNORE, and each trigger is dropped (IF EXISTS) before it is created; no existing table is altered. errno 150 means a legacy fee table (feetype, fee_groups_feetype, fee_receipt, student_fees_master, students) has another id type or engine than INT / InnoDB (checked on 2026-12-10: INT InnoDB in all 29 schemas that have them), or 004 / 005 / 007 / 008 / 013 has not run. Rollback drops the twenty-four uni_fee_* tables and removes the fee_officer position if no staff holds it; fee_receipt and student_fees_master rows written by U7 stay (they are real receipts), and so do the vouchers posted through M5. Roll back 021 before 020.
-- @up
INSERT IGNORE INTO `uni_positions` (`code`, `name`, `name_hi`, `level`, `is_system`, `sort_order`) VALUES
    ('fee_officer', 'Fee Officer', 'शुल्क अधिकारी', 'university', 1, 62);

CREATE TABLE IF NOT EXISTS `uni_fee_plans` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `programme_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'NULL = any programme',
    `semester_no` TINYINT UNSIGNED NULL DEFAULT NULL COMMENT 'NULL = any semester',
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_ufp_match` (`fk_branchID`, `status`, `programme_id`, `semester_no`),
    KEY `idx_ufp_programme` (`programme_id`),
    CONSTRAINT `fk_ufp_programme` FOREIGN KEY (`programme_id`) REFERENCES `uni_programmes` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Instalment plan templates (U7-Q6). The most specific active plan is used when a demand is raised.';

CREATE TABLE IF NOT EXISTS `uni_fee_plan_parts` (
    `plan_id` INT UNSIGNED NOT NULL,
    `part_no` TINYINT UNSIGNED NOT NULL,
    `percent` DECIMAL(5,2) NOT NULL,
    `due_offset_days` SMALLINT NOT NULL DEFAULT 0 COMMENT 'Days after the start of teaching (U4 term calendar), may be negative',
    PRIMARY KEY (`plan_id`, `part_no`),
    CONSTRAINT `fk_ufpp_plan` FOREIGN KEY (`plan_id`) REFERENCES `uni_fee_plans` (`id`) ON DELETE CASCADE,
    CONSTRAINT `chk_ufpp_percent` CHECK (`percent` > 0 AND `percent` <= 100 AND `part_no` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Parts of an instalment plan; the percents add up to 100 (checked by the service).';

CREATE TABLE IF NOT EXISTS `uni_fee_settings` (
    `fk_branchID` INT NOT NULL,
    `is_live` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'U7 on: semester demands, automatic fee clearance, legacy fee-master collection refused for university students',
    `late_fee_mode` ENUM('none','flat','per_day') NOT NULL DEFAULT 'none',
    `late_fee_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Flat amount, or amount per day',
    `late_fee_grace_days` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `late_fee_cap` DECIMAL(12,2) NULL DEFAULT NULL COMMENT 'Most late fee per instalment; NULL = no cap',
    `default_plan_id` INT UNSIGNED NULL DEFAULT NULL,
    `online_account_role` VARCHAR(40) NOT NULL DEFAULT 'bank_online' COMMENT 'Receiving account role of online fee payments',
    `live_by` INT NULL DEFAULT NULL,
    `live_at` DATETIME NULL DEFAULT NULL,
    `updated_by` INT NULL DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`fk_branchID`),
    KEY `idx_ufs_plan` (`default_plan_id`),
    CONSTRAINT `fk_ufs_plan` FOREIGN KEY (`default_plan_id`) REFERENCES `uni_fee_plans` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ufs_amounts` CHECK (`late_fee_amount` >= 0 AND (`late_fee_cap` IS NULL OR `late_fee_cap` >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='U7 settings per branch (U7-Q6, Q10). The row is also the lock taken first by every U7 write, so two receipts never get the same number.';

CREATE TABLE IF NOT EXISTS `uni_fee_type_rules` (
    `feetype_id` INT NOT NULL,
    `fk_branchID` INT NOT NULL,
    `refund_kind` ENUM('policy','always','never') NOT NULL DEFAULT 'policy' COMMENT 'always = caution money / deposits, never = non-refundable',
    `income_role` VARCHAR(40) NULL DEFAULT NULL COMMENT 'Posting role of this fee type; NULL = fee_income',
    `concession_allowed` TINYINT(1) NOT NULL DEFAULT 1,
    `updated_by` INT NOT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`feetype_id`),
    KEY `idx_uftr_branch` (`fk_branchID`),
    CONSTRAINT `fk_uftr_feetype` FOREIGN KEY (`feetype_id`) REFERENCES `feetype` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Refund and posting rule per fee type (U7-Q3, Q7, Q10).';

CREATE TABLE IF NOT EXISTS `uni_fee_demands` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `student_id` INT NOT NULL,
    `student_academic_id` INT UNSIGNED NOT NULL,
    `registration_id` INT UNSIGNED NULL DEFAULT NULL,
    `active_registration_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'registration_id while a semester demand is not cancelled: one live semester demand per registration',
    `kind` ENUM('semester','opening','manual') NOT NULL,
    `academy_year_id` INT NULL DEFAULT NULL,
    `term` ENUM('odd','even') NULL DEFAULT NULL,
    `semester_no` TINYINT UNSIGNED NULL DEFAULT NULL,
    `class_id` INT NULL DEFAULT NULL,
    `category_id` INT NULL DEFAULT NULL,
    `plan_id` INT UNSIGNED NULL DEFAULT NULL,
    `plan_status` ENUM('standard','in_approval','custom') NOT NULL DEFAULT 'standard',
    `plan_workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `status` ENUM('open','settled','written_off','cancelled') NOT NULL DEFAULT 'open',
    `total_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Sum of the active line amounts',
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `cancelled_by` INT NULL DEFAULT NULL,
    `cancelled_at` DATETIME NULL DEFAULT NULL,
    `cancel_reason` VARCHAR(500) NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ufd_active_registration` (`active_registration_id`),
    KEY `idx_ufd_branch` (`fk_branchID`, `status`),
    KEY `idx_ufd_student` (`student_id`),
    KEY `idx_ufd_academic` (`student_academic_id`, `status`),
    KEY `idx_ufd_registration` (`registration_id`),
    KEY `idx_ufd_class` (`fk_branchID`, `academy_year_id`, `class_id`),
    KEY `idx_ufd_plan` (`plan_id`),
    KEY `idx_ufd_workflow` (`plan_workflow_instance_id`),
    CONSTRAINT `fk_ufd_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufd_academic` FOREIGN KEY (`student_academic_id`) REFERENCES `uni_student_academic` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufd_registration` FOREIGN KEY (`registration_id`) REFERENCES `uni_semester_registrations` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufd_plan` FOREIGN KEY (`plan_id`) REFERENCES `uni_fee_plans` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufd_workflow` FOREIGN KEY (`plan_workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ufd_registration` CHECK ((`kind` = 'semester' AND `registration_id` IS NOT NULL) OR `kind` <> 'semester'),
    CONSTRAINT `chk_ufd_active` CHECK (`active_registration_id` IS NULL OR (`kind` = 'semester' AND `active_registration_id` = `registration_id` AND `status` <> 'cancelled')),
    CONSTRAINT `chk_ufd_total` CHECK (`total_amount` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Stored dues: one semester demand per semester registration, plus opening and manual demands (U7-Q1, Q10).';

CREATE TABLE IF NOT EXISTS `uni_fee_instalments` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `demand_id` INT UNSIGNED NOT NULL,
    `instalment_no` TINYINT UNSIGNED NOT NULL,
    `due_date` DATE NOT NULL,
    `amount` DECIMAL(12,2) NOT NULL,
    `state` ENUM('active','proposed','replaced') NOT NULL DEFAULT 'active' COMMENT 'proposed = a plan for one student waiting for M4 uni_fee_instalment',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_ufi_demand` (`demand_id`, `state`, `instalment_no`),
    KEY `idx_ufi_due` (`due_date`),
    CONSTRAINT `fk_ufi_demand` FOREIGN KEY (`demand_id`) REFERENCES `uni_fee_demands` (`id`) ON DELETE CASCADE,
    CONSTRAINT `chk_ufi_amount` CHECK (`amount` >= 0 AND `instalment_no` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Instalments of a demand (U7-Q6). A demand without instalments falls due line by line.';

CREATE TABLE IF NOT EXISTS `uni_fee_demand_lines` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `demand_id` INT UNSIGNED NOT NULL,
    `fk_branchID` INT NOT NULL,
    `line_kind` ENUM('fee','late_fee','manual','opening') NOT NULL,
    `fee_group_feetype_id` INT NULL DEFAULT NULL COMMENT 'The fee master row the amount was copied from',
    `feetype_id` INT NULL DEFAULT NULL,
    `description` VARCHAR(200) NOT NULL,
    `period_start` DATE NULL DEFAULT NULL COMMENT 'Month or quarter of a monthly / quarterly row (student_fees_master.fee_collect_for)',
    `due_date` DATE NOT NULL,
    `amount` DECIMAL(12,2) NOT NULL,
    `concession` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `scholarship` DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Settled by an institutional scholarship journal',
    `written_off` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `paid` DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Net money allocated and kept as income',
    `deferred` DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Not due while a scholarship is pending',
    `refunded` DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Paid money given back (already taken out of paid)',
    `late_fee_for_line_id` INT UNSIGNED NULL DEFAULT NULL,
    `late_fee_for_instalment_id` INT UNSIGNED NULL DEFAULT NULL,
    `status` ENUM('active','cancelled') NOT NULL DEFAULT 'active',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ufdl_late_line` (`late_fee_for_line_id`),
    UNIQUE KEY `uk_ufdl_late_instalment` (`late_fee_for_instalment_id`),
    KEY `idx_ufdl_demand` (`demand_id`, `due_date`),
    KEY `idx_ufdl_branch` (`fk_branchID`, `due_date`),
    KEY `idx_ufdl_fee_row` (`fee_group_feetype_id`),
    KEY `idx_ufdl_feetype` (`feetype_id`),
    CONSTRAINT `fk_ufdl_demand` FOREIGN KEY (`demand_id`) REFERENCES `uni_fee_demands` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufdl_fee_row` FOREIGN KEY (`fee_group_feetype_id`) REFERENCES `fee_groups_feetype` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufdl_feetype` FOREIGN KEY (`feetype_id`) REFERENCES `feetype` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufdl_late_line` FOREIGN KEY (`late_fee_for_line_id`) REFERENCES `uni_fee_demand_lines` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufdl_late_instalment` FOREIGN KEY (`late_fee_for_instalment_id`) REFERENCES `uni_fee_instalments` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ufdl_amounts` CHECK (`amount` >= 0 AND `concession` >= 0 AND `scholarship` >= 0 AND `written_off` >= 0 AND `paid` >= 0 AND `deferred` >= 0 AND `refunded` >= 0
        AND `concession` + `scholarship` + `written_off` + `paid` <= `amount`
        AND `deferred` <= `amount` - `concession` - `scholarship` - `written_off` - `paid`),
    CONSTRAINT `chk_ufdl_fee_row` CHECK (`line_kind` <> 'fee' OR (`fee_group_feetype_id` IS NOT NULL AND `feetype_id` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Lines of a demand. Due = amount - concession - scholarship - written off - paid; written only by UniversityFeeLedger.';

CREATE TABLE IF NOT EXISTS `uni_fee_concession_schemes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `code` VARCHAR(30) NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `kind` ENUM('concession','freeship','staff_ward','sibling','merit','need','other') NOT NULL,
    `calc` ENUM('percent','fixed') NOT NULL,
    `value` DECIMAL(12,2) NOT NULL COMMENT 'Percent, or fixed amount per semester demand',
    `cap_per_semester` DECIMAL(12,2) NULL DEFAULT NULL,
    `from_year_id` INT NULL DEFAULT NULL,
    `to_year_id` INT NULL DEFAULT NULL,
    `needs_approval` TINYINT(1) NOT NULL DEFAULT 1,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ufcs_code` (`fk_branchID`, `code`),
    CONSTRAINT `chk_ufcs_value` CHECK ((`calc` = 'percent' AND `value` > 0 AND `value` <= 100) OR (`calc` = 'fixed' AND `value` > 0)),
    CONSTRAINT `chk_ufcs_cap` CHECK (`cap_per_semester` IS NULL OR `cap_per_semester` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Concession and freeship schemes (U7-Q4).';

CREATE TABLE IF NOT EXISTS `uni_fee_concession_scheme_types` (
    `scheme_id` INT UNSIGNED NOT NULL,
    `feetype_id` INT NOT NULL,
    PRIMARY KEY (`scheme_id`, `feetype_id`),
    KEY `idx_ufcst_feetype` (`feetype_id`),
    CONSTRAINT `fk_ufcst_scheme` FOREIGN KEY (`scheme_id`) REFERENCES `uni_fee_concession_schemes` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ufcst_feetype` FOREIGN KEY (`feetype_id`) REFERENCES `feetype` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Fee types a concession scheme applies to.';

CREATE TABLE IF NOT EXISTS `uni_fee_concessions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `scheme_id` INT UNSIGNED NOT NULL,
    `student_id` INT NOT NULL,
    `student_academic_id` INT UNSIGNED NOT NULL,
    `from_semester` TINYINT UNSIGNED NULL DEFAULT NULL,
    `to_semester` TINYINT UNSIGNED NULL DEFAULT NULL,
    `demand_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Set = this demand only',
    `reason` VARCHAR(500) NOT NULL,
    `document_ref` VARCHAR(200) NULL DEFAULT NULL,
    `status` ENUM('draft','in_approval','active','withdrawn','rejected') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `granted_by` INT NULL DEFAULT NULL,
    `granted_at` DATETIME NULL DEFAULT NULL,
    `withdrawn_by` INT NULL DEFAULT NULL,
    `withdrawn_at` DATETIME NULL DEFAULT NULL,
    `withdraw_reason` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_ufc_branch` (`fk_branchID`, `status`),
    KEY `idx_ufc_scheme` (`scheme_id`),
    KEY `idx_ufc_student` (`student_id`),
    KEY `idx_ufc_academic` (`student_academic_id`, `status`),
    KEY `idx_ufc_demand` (`demand_id`),
    KEY `idx_ufc_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_ufc_scheme` FOREIGN KEY (`scheme_id`) REFERENCES `uni_fee_concession_schemes` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufc_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufc_academic` FOREIGN KEY (`student_academic_id`) REFERENCES `uni_student_academic` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufc_demand` FOREIGN KEY (`demand_id`) REFERENCES `uni_fee_demands` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufc_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ufc_semesters` CHECK (`from_semester` IS NULL OR `to_semester` IS NULL OR `from_semester` <= `to_semester`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Concessions granted to students (U7-Q4; M4 uni_fee_concession when the scheme needs approval).';

CREATE TABLE IF NOT EXISTS `uni_fee_scholarship_schemes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `code` VARCHAR(30) NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `source` ENUM('nsp','state','institutional','merit','need','private','other') NOT NULL,
    `payee` ENUM('university','student') NOT NULL COMMENT 'Who receives the money',
    `fund_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Institutional schemes: the fund that bears the cost',
    `post_as` ENUM('expense','concession') NOT NULL DEFAULT 'expense' COMMENT 'Institutional schemes: journal to scholarship_expense, or no voucher like a concession',
    `defer_while_pending` TINYINT(1) NOT NULL DEFAULT 0,
    `max_amount` DECIMAL(12,2) NULL DEFAULT NULL,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ufss_code` (`fk_branchID`, `code`),
    KEY `idx_ufss_fund` (`fund_id`),
    CONSTRAINT `fk_ufss_fund` FOREIGN KEY (`fund_id`) REFERENCES `uni_fin_funds` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ufss_max` CHECK (`max_amount` IS NULL OR `max_amount` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Scholarship schemes (U7-Q5).';

CREATE TABLE IF NOT EXISTS `uni_fee_scholarship_scheme_types` (
    `scheme_id` INT UNSIGNED NOT NULL,
    `feetype_id` INT NOT NULL,
    PRIMARY KEY (`scheme_id`, `feetype_id`),
    KEY `idx_ufsst_feetype` (`feetype_id`),
    CONSTRAINT `fk_ufsst_scheme` FOREIGN KEY (`scheme_id`) REFERENCES `uni_fee_scholarship_schemes` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ufsst_feetype` FOREIGN KEY (`feetype_id`) REFERENCES `feetype` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Fee types a scholarship scheme covers.';

CREATE TABLE IF NOT EXISTS `uni_fee_scholarships` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `scheme_id` INT UNSIGNED NOT NULL,
    `student_id` INT NOT NULL,
    `student_academic_id` INT UNSIGNED NOT NULL,
    `academy_year_id` INT NOT NULL,
    `portal_app_id` VARCHAR(60) NULL DEFAULT NULL COMMENT 'Application id on NSP / the state portal',
    `status` ENUM('applied','verified','in_approval','sanctioned','disbursed','rejected','cancelled') NOT NULL DEFAULT 'applied',
    `amount_applied` DECIMAL(12,2) NULL DEFAULT NULL,
    `amount_sanctioned` DECIMAL(12,2) NULL DEFAULT NULL,
    `amount_received` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `applied_on` DATE NULL DEFAULT NULL,
    `sanctioned_on` DATE NULL DEFAULT NULL,
    `disbursed_on` DATE NULL DEFAULT NULL,
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `settlement_posting_id` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'Institutional scholarship journal',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ufsc_portal` (`fk_branchID`, `scheme_id`, `portal_app_id`),
    KEY `idx_ufsc_branch` (`fk_branchID`, `status`),
    KEY `idx_ufsc_scheme` (`scheme_id`, `academy_year_id`),
    KEY `idx_ufsc_student` (`student_id`),
    KEY `idx_ufsc_academic` (`student_academic_id`),
    KEY `idx_ufsc_workflow` (`workflow_instance_id`),
    KEY `idx_ufsc_posting` (`settlement_posting_id`),
    CONSTRAINT `fk_ufsc_scheme` FOREIGN KEY (`scheme_id`) REFERENCES `uni_fee_scholarship_schemes` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufsc_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufsc_academic` FOREIGN KEY (`student_academic_id`) REFERENCES `uni_student_academic` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufsc_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufsc_posting` FOREIGN KEY (`settlement_posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ufsc_amounts` CHECK ((`amount_applied` IS NULL OR `amount_applied` >= 0) AND (`amount_sanctioned` IS NULL OR `amount_sanctioned` >= 0) AND `amount_received` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Scholarship awards per student and academic year (U7-Q5).';

CREATE TABLE IF NOT EXISTS `uni_fee_refund_policies` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `reference` ENUM('registration_close','fixed_date') NOT NULL DEFAULT 'registration_close' COMMENT 'Last date of admission: the U4 calendar registration close, or a fixed date',
    `fixed_date` DATE NULL DEFAULT NULL,
    `processing_pct` DECIMAL(5,2) NOT NULL DEFAULT 1.00,
    `processing_cap` DECIMAL(12,2) NOT NULL DEFAULT 5000.00,
    `is_default` TINYINT(1) NOT NULL DEFAULT 0,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_ufrp_branch` (`fk_branchID`, `status`),
    CONSTRAINT `chk_ufrp_reference` CHECK (`reference` <> 'fixed_date' OR `fixed_date` IS NOT NULL),
    CONSTRAINT `chk_ufrp_processing` CHECK (`processing_pct` >= 0 AND `processing_pct` <= 100 AND `processing_cap` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Refund policies (U7-Q7).';

CREATE TABLE IF NOT EXISTS `uni_fee_refund_policy_slabs` (
    `policy_id` INT UNSIGNED NOT NULL,
    `slab_no` TINYINT UNSIGNED NOT NULL,
    `days_from` SMALLINT NULL DEFAULT NULL COMMENT 'Days from the reference date (negative = before), inclusive; NULL = open',
    `days_to` SMALLINT NULL DEFAULT NULL COMMENT 'Inclusive; NULL = open',
    `percent` DECIMAL(5,2) NOT NULL,
    `deduct_processing` TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`policy_id`, `slab_no`),
    CONSTRAINT `fk_ufrs_policy` FOREIGN KEY (`policy_id`) REFERENCES `uni_fee_refund_policies` (`id`) ON DELETE CASCADE,
    CONSTRAINT `chk_ufrs_slab` CHECK (`percent` >= 0 AND `percent` <= 100 AND (`days_from` IS NULL OR `days_to` IS NULL OR `days_from` <= `days_to`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Refund slabs measured in days from the reference date.';

CREATE TABLE IF NOT EXISTS `uni_fee_scholarship_batches` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `batch_no` VARCHAR(40) NOT NULL,
    `scheme_id` INT UNSIGNED NOT NULL,
    `received_on` DATE NOT NULL,
    `bank_reference` VARCHAR(100) NOT NULL,
    `account_role` VARCHAR(40) NOT NULL,
    `amount` DECIMAL(12,2) NOT NULL,
    `posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `status` ENUM('posted','cancelled') NOT NULL DEFAULT 'posted',
    `reversal_posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `cancel_reason` VARCHAR(500) NULL DEFAULT NULL,
    `cancelled_by` INT NULL DEFAULT NULL,
    `cancelled_at` DATETIME NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ufsb_no` (`fk_branchID`, `batch_no`),
    KEY `idx_ufsb_scheme` (`scheme_id`),
    KEY `idx_ufsb_posting` (`posting_id`),
    KEY `idx_ufsb_reversal` (`reversal_posting_id`),
    CONSTRAINT `fk_ufsb_scheme` FOREIGN KEY (`scheme_id`) REFERENCES `uni_fee_scholarship_schemes` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufsb_posting` FOREIGN KEY (`posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufsb_reversal` FOREIGN KEY (`reversal_posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ufsb_amount` CHECK (`amount` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Bulk scholarship receipts: one bank credit, many students (U7-Q5).';

CREATE TABLE IF NOT EXISTS `uni_fee_receipts` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `receipt_no` VARCHAR(60) NOT NULL COMMENT 'Legacy receipt series (receiptNumber())',
    `receipt_date` DATE NOT NULL,
    `student_id` INT NOT NULL,
    `student_academic_id` INT UNSIGNED NOT NULL,
    `source` ENUM('counter','online','scholarship_batch') NOT NULL,
    `batch_id` INT UNSIGNED NULL DEFAULT NULL,
    `mode` ENUM('cash','cheque','dd','bank_transfer','upi','card','online','scholarship') NOT NULL,
    `account_role` VARCHAR(40) NOT NULL COMMENT 'Receiving account: cash or a bank_* posting role',
    `instrument_no` VARCHAR(60) NULL DEFAULT NULL,
    `instrument_date` DATE NULL DEFAULT NULL,
    `bank_name` VARCHAR(100) NULL DEFAULT NULL,
    `amount` DECIMAL(12,2) NOT NULL,
    `late_fee` DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Part of the amount that went to late fee lines',
    `unallocated` DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Student advance held from this receipt',
    `legacy_receipt_id` INT NULL DEFAULT NULL,
    `posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `status` ENUM('active','cancelled') NOT NULL DEFAULT 'active',
    `reversal_posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `cancel_reason` VARCHAR(500) NULL DEFAULT NULL,
    `cancelled_by` INT NULL DEFAULT NULL,
    `cancelled_at` DATETIME NULL DEFAULT NULL,
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ufr_legacy` (`legacy_receipt_id`),
    KEY `idx_ufr_branch` (`fk_branchID`, `receipt_date`),
    KEY `idx_ufr_no` (`fk_branchID`, `receipt_no`),
    KEY `idx_ufr_student` (`student_id`, `status`),
    KEY `idx_ufr_academic` (`student_academic_id`),
    KEY `idx_ufr_batch` (`batch_id`),
    KEY `idx_ufr_posting` (`posting_id`),
    KEY `idx_ufr_reversal` (`reversal_posting_id`),
    CONSTRAINT `fk_ufr_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufr_academic` FOREIGN KEY (`student_academic_id`) REFERENCES `uni_student_academic` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufr_batch` FOREIGN KEY (`batch_id`) REFERENCES `uni_fee_scholarship_batches` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufr_legacy` FOREIGN KEY (`legacy_receipt_id`) REFERENCES `fee_receipt` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufr_posting` FOREIGN KEY (`posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufr_reversal` FOREIGN KEY (`reversal_posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ufr_amounts` CHECK (`amount` > 0 AND `late_fee` >= 0 AND `unallocated` >= 0 AND `unallocated` <= `amount`),
    CONSTRAINT `chk_ufr_batch` CHECK ((`source` = 'scholarship_batch') = (`batch_id` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='U7 receipts (U7-Q2). Each has its legacy fee_receipt row in the same series.';

CREATE TABLE IF NOT EXISTS `uni_fee_receipt_allocations` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `receipt_id` INT UNSIGNED NOT NULL,
    `line_id` INT UNSIGNED NOT NULL,
    `kind` ENUM('receipt','advance_use','to_advance','reversal','refund') NOT NULL COMMENT 'receipt / advance_use add to the line; to_advance, reversal and refund take back',
    `amount` DECIMAL(12,2) NOT NULL COMMENT 'Signed: + paid to the line, - taken back',
    `posting_id` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'Own voucher of advance_use / to_advance',
    `legacy_master_id` INT NULL DEFAULT NULL COMMENT 'student_fees_master row written for this allocation',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_ufra_receipt` (`receipt_id`),
    KEY `idx_ufra_line` (`line_id`),
    KEY `idx_ufra_posting` (`posting_id`),
    KEY `idx_ufra_legacy` (`legacy_master_id`),
    CONSTRAINT `fk_ufra_receipt` FOREIGN KEY (`receipt_id`) REFERENCES `uni_fee_receipts` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufra_line` FOREIGN KEY (`line_id`) REFERENCES `uni_fee_demand_lines` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufra_posting` FOREIGN KEY (`posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufra_legacy` FOREIGN KEY (`legacy_master_id`) REFERENCES `student_fees_master` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ufra_sign` CHECK (`amount` <> 0 AND ((`kind` IN ('receipt','advance_use')) = (`amount` > 0)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Money of a receipt applied to demand lines, and taken back.';

CREATE TABLE IF NOT EXISTS `uni_fee_scholarship_batch_items` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `batch_id` INT UNSIGNED NOT NULL,
    `scholarship_id` INT UNSIGNED NOT NULL,
    `receipt_id` INT UNSIGNED NULL DEFAULT NULL,
    `amount` DECIMAL(12,2) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ufsbi_award` (`batch_id`, `scholarship_id`),
    KEY `idx_ufsbi_scholarship` (`scholarship_id`),
    KEY `idx_ufsbi_receipt` (`receipt_id`),
    CONSTRAINT `fk_ufsbi_batch` FOREIGN KEY (`batch_id`) REFERENCES `uni_fee_scholarship_batches` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ufsbi_scholarship` FOREIGN KEY (`scholarship_id`) REFERENCES `uni_fee_scholarships` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufsbi_receipt` FOREIGN KEY (`receipt_id`) REFERENCES `uni_fee_receipts` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ufsbi_amount` CHECK (`amount` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Awards settled by a bulk scholarship receipt; each gets one receipt in the student''s name.';

CREATE TABLE IF NOT EXISTS `uni_fee_online_orders` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `order_id` VARCHAR(40) NOT NULL COMMENT 'UFE...',
    `student_id` INT NOT NULL,
    `student_academic_id` INT UNSIGNED NOT NULL,
    `line_ids` JSON NOT NULL,
    `amount` DECIMAL(12,2) NOT NULL,
    `gateway` VARCHAR(30) NOT NULL,
    `status` ENUM('created','paid','failed') NOT NULL DEFAULT 'created',
    `gateway_status` VARCHAR(60) NULL DEFAULT NULL,
    `gateway_txn_id` VARCHAR(100) NULL DEFAULT NULL,
    `receipt_id` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `paid_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ufo_order` (`order_id`),
    UNIQUE KEY `uk_ufo_receipt` (`receipt_id`),
    KEY `idx_ufo_student` (`student_id`, `created_at`),
    KEY `idx_ufo_academic` (`student_academic_id`),
    CONSTRAINT `fk_ufo_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufo_academic` FOREIGN KEY (`student_academic_id`) REFERENCES `uni_student_academic` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufo_receipt` FOREIGN KEY (`receipt_id`) REFERENCES `uni_fee_receipts` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ufo_amount` CHECK (`amount` > 0 AND (`status` <> 'paid' OR `receipt_id` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Online fee orders of university students (prefix UFE; PaymentService finalizes them through U7).';

CREATE TABLE IF NOT EXISTS `uni_fee_refunds` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `refund_no` VARCHAR(40) NOT NULL,
    `student_id` INT NOT NULL,
    `student_academic_id` INT UNSIGNED NOT NULL,
    `kind` ENUM('withdrawal','excess','scholarship_excess','other') NOT NULL,
    `registration_id` INT UNSIGNED NULL DEFAULT NULL,
    `demand_id` INT UNSIGNED NULL DEFAULT NULL,
    `policy_id` INT UNSIGNED NULL DEFAULT NULL,
    `request_date` DATE NOT NULL,
    `reference_date` DATE NULL DEFAULT NULL,
    `days_from_reference` SMALLINT NULL DEFAULT NULL,
    `gross_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Refundable before the processing fee',
    `processing_fee` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `calculated_amount` DECIMAL(12,2) NOT NULL,
    `approved_amount` DECIMAL(12,2) NOT NULL COMMENT 'May be lowered with a reason, never raised',
    `reduce_reason` VARCHAR(500) NULL DEFAULT NULL,
    `reason` VARCHAR(500) NOT NULL,
    `status` ENUM('draft','in_approval','approved','paid','rejected','cancelled') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `approval_posting_id` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'Paid fees moved from income to fee_advance',
    `paid_on` DATE NULL DEFAULT NULL,
    `pay_mode` ENUM('cash','cheque','bank_transfer','upi') NULL DEFAULT NULL,
    `account_role` VARCHAR(40) NULL DEFAULT NULL,
    `payment_reference` VARCHAR(100) NULL DEFAULT NULL,
    `payment_posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `paid_by` INT NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ufrf_no` (`fk_branchID`, `refund_no`),
    KEY `idx_ufrf_branch` (`fk_branchID`, `status`),
    KEY `idx_ufrf_student` (`student_id`),
    KEY `idx_ufrf_academic` (`student_academic_id`),
    KEY `idx_ufrf_registration` (`registration_id`),
    KEY `idx_ufrf_demand` (`demand_id`),
    KEY `idx_ufrf_policy` (`policy_id`),
    KEY `idx_ufrf_workflow` (`workflow_instance_id`),
    KEY `idx_ufrf_approval_posting` (`approval_posting_id`),
    KEY `idx_ufrf_payment_posting` (`payment_posting_id`),
    CONSTRAINT `fk_ufrf_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufrf_academic` FOREIGN KEY (`student_academic_id`) REFERENCES `uni_student_academic` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufrf_registration` FOREIGN KEY (`registration_id`) REFERENCES `uni_semester_registrations` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufrf_demand` FOREIGN KEY (`demand_id`) REFERENCES `uni_fee_demands` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufrf_policy` FOREIGN KEY (`policy_id`) REFERENCES `uni_fee_refund_policies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufrf_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufrf_approval_posting` FOREIGN KEY (`approval_posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufrf_payment_posting` FOREIGN KEY (`payment_posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ufrf_amounts` CHECK (`gross_amount` >= 0 AND `processing_fee` >= 0 AND `calculated_amount` >= 0 AND `approved_amount` >= 0 AND `approved_amount` <= `calculated_amount`),
    CONSTRAINT `chk_ufrf_withdrawal` CHECK (`kind` <> 'withdrawal' OR (`registration_id` IS NOT NULL AND `demand_id` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Refund requests (U7-Q7; M4 uni_fee_refund).';

CREATE TABLE IF NOT EXISTS `uni_fee_refund_lines` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `refund_id` INT UNSIGNED NOT NULL,
    `line_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Withdrawal: the demand line whose paid fees are refunded',
    `receipt_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'The receipt whose advance pays the refund',
    `base_amount` DECIMAL(12,2) NOT NULL COMMENT 'Paid on the line, or advance on the receipt',
    `percent` DECIMAL(5,2) NOT NULL DEFAULT 100.00,
    `amount` DECIMAL(12,2) NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_ufrl_refund` (`refund_id`),
    KEY `idx_ufrl_line` (`line_id`),
    KEY `idx_ufrl_receipt` (`receipt_id`),
    CONSTRAINT `fk_ufrl_refund` FOREIGN KEY (`refund_id`) REFERENCES `uni_fee_refunds` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ufrl_line` FOREIGN KEY (`line_id`) REFERENCES `uni_fee_demand_lines` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufrl_receipt` FOREIGN KEY (`receipt_id`) REFERENCES `uni_fee_receipts` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ufrl_amounts` CHECK (`base_amount` >= 0 AND `amount` >= 0 AND `amount` <= `base_amount` AND `percent` >= 0 AND `percent` <= 100
        AND (`line_id` IS NOT NULL OR `receipt_id` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='How a refund was worked out, per demand line or per advance receipt.';

CREATE TABLE IF NOT EXISTS `uni_fee_adjustments` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `line_id` INT UNSIGNED NOT NULL,
    `kind` ENUM('concession','deferral','deferral_end','scholarship','revision','write_off','late_fee_waiver','refund','excess') NOT NULL,
    `amount` DECIMAL(12,2) NOT NULL COMMENT 'Signed change of the line column the kind names',
    `concession_id` INT UNSIGNED NULL DEFAULT NULL,
    `scholarship_id` INT UNSIGNED NULL DEFAULT NULL,
    `refund_id` INT UNSIGNED NULL DEFAULT NULL,
    `reason` VARCHAR(500) NULL DEFAULT NULL,
    `actor_id` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_ufa_line` (`line_id`, `kind`),
    KEY `idx_ufa_branch` (`fk_branchID`, `kind`, `created_at`),
    KEY `idx_ufa_concession` (`concession_id`),
    KEY `idx_ufa_scholarship` (`scholarship_id`),
    KEY `idx_ufa_refund` (`refund_id`),
    CONSTRAINT `fk_ufa_line` FOREIGN KEY (`line_id`) REFERENCES `uni_fee_demand_lines` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufa_concession` FOREIGN KEY (`concession_id`) REFERENCES `uni_fee_concessions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufa_scholarship` FOREIGN KEY (`scholarship_id`) REFERENCES `uni_fee_scholarships` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufa_refund` FOREIGN KEY (`refund_id`) REFERENCES `uni_fee_refunds` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ufa_amount` CHECK (`amount` <> 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Append-only changes to demand lines (U7-Q1, Q4, Q5, Q6, Q7); triggers block UPDATE and DELETE.';

CREATE TABLE IF NOT EXISTS `uni_fee_events` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `student_id` INT NOT NULL,
    `student_academic_id` INT UNSIGNED NULL DEFAULT NULL,
    `event` ENUM('raised','revised','paid','adjusted','deferred','advance','refunded','reversed','written_off','cancelled','late_fee','fee_status') NOT NULL,
    `ref_type` VARCHAR(30) NOT NULL,
    `ref_id` BIGINT UNSIGNED NOT NULL,
    `amount` DECIMAL(12,2) NULL DEFAULT NULL,
    `details` JSON NULL,
    `actor_id` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_ufe_student` (`student_id`, `id`),
    KEY `idx_ufe_academic` (`student_academic_id`),
    KEY `idx_ufe_branch` (`fk_branchID`, `event`, `created_at`),
    CONSTRAINT `fk_ufe_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ufe_academic` FOREIGN KEY (`student_academic_id`) REFERENCES `uni_student_academic` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Append-only money trail per student (U7-Q10); triggers block UPDATE and DELETE.';

DROP TRIGGER IF EXISTS `trg_ufa_no_update`;
CREATE TRIGGER `trg_ufa_no_update` BEFORE UPDATE ON `uni_fee_adjustments` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_fee_adjustments is append-only: rows cannot be changed';
DROP TRIGGER IF EXISTS `trg_ufa_no_delete`;
CREATE TRIGGER `trg_ufa_no_delete` BEFORE DELETE ON `uni_fee_adjustments` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_fee_adjustments is append-only: rows cannot be deleted';
DROP TRIGGER IF EXISTS `trg_ufe_no_update`;
CREATE TRIGGER `trg_ufe_no_update` BEFORE UPDATE ON `uni_fee_events` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_fee_events is append-only: rows cannot be changed';
DROP TRIGGER IF EXISTS `trg_ufe_no_delete`;
CREATE TRIGGER `trg_ufe_no_delete` BEFORE DELETE ON `uni_fee_events` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_fee_events is append-only: rows cannot be deleted';

-- @down
DROP TABLE IF EXISTS `uni_fee_events`;
DROP TABLE IF EXISTS `uni_fee_adjustments`;
DROP TABLE IF EXISTS `uni_fee_refund_lines`;
DROP TABLE IF EXISTS `uni_fee_refunds`;
DROP TABLE IF EXISTS `uni_fee_online_orders`;
DROP TABLE IF EXISTS `uni_fee_scholarship_batch_items`;
DROP TABLE IF EXISTS `uni_fee_receipt_allocations`;
DROP TABLE IF EXISTS `uni_fee_receipts`;
DROP TABLE IF EXISTS `uni_fee_scholarship_batches`;
DROP TABLE IF EXISTS `uni_fee_refund_policy_slabs`;
DROP TABLE IF EXISTS `uni_fee_refund_policies`;
DROP TABLE IF EXISTS `uni_fee_scholarships`;
DROP TABLE IF EXISTS `uni_fee_scholarship_scheme_types`;
DROP TABLE IF EXISTS `uni_fee_scholarship_schemes`;
DROP TABLE IF EXISTS `uni_fee_concessions`;
DROP TABLE IF EXISTS `uni_fee_concession_scheme_types`;
DROP TABLE IF EXISTS `uni_fee_concession_schemes`;
DROP TABLE IF EXISTS `uni_fee_demand_lines`;
DROP TABLE IF EXISTS `uni_fee_instalments`;
DROP TABLE IF EXISTS `uni_fee_demands`;
DROP TABLE IF EXISTS `uni_fee_type_rules`;
DROP TABLE IF EXISTS `uni_fee_settings`;
DROP TABLE IF EXISTS `uni_fee_plan_parts`;
DROP TABLE IF EXISTS `uni_fee_plans`;
DELETE IGNORE FROM `uni_positions` WHERE `code` = 'fee_officer';
