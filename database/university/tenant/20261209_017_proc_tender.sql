-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Owner approved M8c-Q1..Q10 as recommended on 2026-12-09 (docs/university/E5_M8c_Tender_Design.html).
-- On approval: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline), after 20261209_016.
-- =====================================================================================================
-- @name: University procurement part 3 (M8c): tenders, committee, bids, EMD and performance security, evaluation, comparative statement, award
-- @module: ERP
-- @type: schema
-- @risk: low
-- @release: university-1.12
-- @description: Module M8c (finance phase E5). proc_tenders: limited, open, single and GeM tenders made by the purchase office from approved requisition lines (proc_tender_lines, one per requisition line), with method, bid system (single / two cover), evaluation basis (overall / item by item), estimate, EMD, performance security %, bid validity, dates, CPPP / GeM reference; approved through M4 uni_proc_tender before publishing; a retender links to the tender it replaces. proc_tender_invitees: vendors invited to a limited or single tender. proc_tender_corrigenda: numbered changes before closing (old and new values as JSON). proc_tender_members + proc_tender_signoffs: the committee per stage (opening, technical, financial) with chair / member / convener and a conflict-of-interest declaration; one convener records, every member signs. proc_tender_criteria + proc_bid_evaluations: pass / fail technical criteria per bid. proc_bids + proc_bid_lines: bids entered after the opening time (late and withdrawn marked), prices per tender line, cost to the university, L1 ranks, tie and MSE flags, negotiated rate. proc_tender_securities: EMD and performance security per bid (online, demand draft, bank guarantee, FDR, or exemption); money is posted through the M5 adapter (source proc_tender_security), bank guarantees and FDRs are only tracked. proc_tender_awards + proc_tender_award_lines: the committee recommendation per vendor, approved through M4 uni_proc_award, and the M8a purchase order made from it. proc_tender_files: notice, terms, corrigendum, bid and GeM contract files (under secure/uniproc/, never served directly). The last statement adds five tender settings to proc_settings (M8b) with defaults. The order, requisition, vendor, product, voucher and school tables are NOT altered. Real foreign keys everywhere; actors have no FK, as in M4.
-- @prerequisites: [{"type":"table_exists","table":"proc_orders"},{"type":"table_exists","table":"proc_requisition_lines"},{"type":"table_exists","table":"proc_settings"},{"type":"table_exists","table":"uni_fin_postings"},{"type":"table_exists","table":"uni_workflow_instances"}]
-- @verify: [{"type":"table_exists","table":"proc_tenders"},{"type":"table_exists","table":"proc_tender_lines"},{"type":"table_exists","table":"proc_tender_invitees"},{"type":"table_exists","table":"proc_tender_corrigenda"},{"type":"table_exists","table":"proc_tender_members"},{"type":"table_exists","table":"proc_tender_signoffs"},{"type":"table_exists","table":"proc_tender_criteria"},{"type":"table_exists","table":"proc_bids"},{"type":"table_exists","table":"proc_bid_lines"},{"type":"table_exists","table":"proc_bid_evaluations"},{"type":"table_exists","table":"proc_tender_securities"},{"type":"table_exists","table":"proc_tender_awards"},{"type":"table_exists","table":"proc_tender_award_lines"},{"type":"table_exists","table":"proc_tender_files"},{"type":"index_exists","table":"proc_tenders","index":"uk_tnd_no"},{"type":"index_exists","table":"proc_bids","index":"uk_bid_vendor"},{"type":"column_exists","table":"proc_settings","column":"tender_min_members"},{"type":"column_exists","table":"proc_settings","column":"tender_ps_pct"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"proc_tenders"},{"type":"table_not_exists","table":"proc_tender_lines"},{"type":"table_not_exists","table":"proc_tender_invitees"},{"type":"table_not_exists","table":"proc_tender_corrigenda"},{"type":"table_not_exists","table":"proc_tender_members"},{"type":"table_not_exists","table":"proc_tender_signoffs"},{"type":"table_not_exists","table":"proc_tender_criteria"},{"type":"table_not_exists","table":"proc_bids"},{"type":"table_not_exists","table":"proc_bid_lines"},{"type":"table_not_exists","table":"proc_bid_evaluations"},{"type":"table_not_exists","table":"proc_tender_securities"},{"type":"table_not_exists","table":"proc_tender_awards"},{"type":"table_not_exists","table":"proc_tender_award_lines"},{"type":"table_not_exists","table":"proc_tender_files"}]
-- @recovery: CREATE TABLE IF NOT EXISTS makes the tables safe to re-run. The ALTER of proc_settings is the LAST statement of up (and the first of down): after a partial failure retry with mode resume, because MySQL cannot add a column "if not exists". errno 150 means 015 / 016 / 013 has not run in that tenant, or vendor / product is not InnoDB INT (checked 2026-12-09: InnoDB INT in all schemas that have them). Rollback removes the five proc_settings columns and drops the fourteen proc_tender* / proc_bid* tables; vouchers posted for EMD stay as plain vouchers, orders made from awards stay as ordinary M8a orders, files under secure/uniproc/ are not deleted. Roll back 017 before 016.
-- @up
CREATE TABLE IF NOT EXISTS `proc_tenders` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `tender_no` VARCHAR(40) NOT NULL COMMENT 'From uni_number_series key proc_tender',
    `year_id` INT UNSIGNED NOT NULL COMMENT 'Financial year of tender_date',
    `tender_date` DATE NOT NULL,
    `title` VARCHAR(255) NOT NULL,
    `tender_kind` ENUM('limited','open','single','gem') NOT NULL,
    `method_id` INT UNSIGNED NOT NULL COMMENT 'A proc_methods row that needs a reference; the estimate must fit its band',
    `bid_system` ENUM('single','two') NOT NULL DEFAULT 'single' COMMENT 'two: technical and financial covers',
    `evaluation_basis` ENUM('overall','item') NOT NULL DEFAULT 'overall' COMMENT 'L1 on the whole tender or item by item',
    `lines_estimate` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Sum of the line estimates',
    `estimated_value` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `estimate_reason` VARCHAR(500) NULL DEFAULT NULL COMMENT 'Why the estimate differs from the lines',
    `emd_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `bid_declaration_allowed` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'A bid-securing declaration is accepted instead of EMD (GFR 170)',
    `performance_security_pct` DECIMAL(5,2) NOT NULL DEFAULT 5.00,
    `bid_validity_days` SMALLINT UNSIGNED NOT NULL DEFAULT 90 COMMENT 'From the closing date',
    `prebid_at` DATETIME NULL DEFAULT NULL,
    `closing_at` DATETIME NOT NULL COMMENT 'Last time for bids',
    `opening_at` DATETIME NOT NULL COMMENT 'Bid opening; bids are entered only after it',
    `publication_ref` VARCHAR(100) NULL DEFAULT NULL COMMENT 'CPPP / newspaper reference (open tender)',
    `publication_date` DATE NULL DEFAULT NULL,
    `single_reason` VARCHAR(500) NULL DEFAULT NULL COMMENT 'Why only one vendor (single tender)',
    `gem_bid_no` VARCHAR(60) NULL DEFAULT NULL,
    `gem_contract_no` VARCHAR(60) NULL DEFAULT NULL,
    `terms` VARCHAR(4000) NULL DEFAULT NULL,
    `status` ENUM('draft','pending','returned','approved','published','opened','evaluated','recommended','award_pending','awarded','completed','rejected','cancelled','retendered') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'M4 uni_proc_tender (approval to publish)',
    `award_workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Latest M4 uni_proc_award',
    `approved_at` DATETIME NULL DEFAULT NULL,
    `published_by` INT NULL DEFAULT NULL,
    `published_at` DATETIME NULL DEFAULT NULL,
    `opening_signed_at` DATETIME NULL DEFAULT NULL,
    `technical_signed_at` DATETIME NULL DEFAULT NULL,
    `financial_signed_at` DATETIME NULL DEFAULT NULL,
    `few_bids_reason` VARCHAR(500) NULL DEFAULT NULL COMMENT 'Why the committee went ahead with fewer valid bids than the setting',
    `previous_tender_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'The tender this one retenders',
    `closed_by` INT NULL DEFAULT NULL,
    `closed_at` DATETIME NULL DEFAULT NULL,
    `close_reason` VARCHAR(500) NULL DEFAULT NULL COMMENT 'Cancel or retender reason',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_tnd_no` (`fk_branchID`, `tender_no`),
    UNIQUE KEY `uk_tnd_previous` (`previous_tender_id`),
    KEY `idx_tnd_status` (`fk_branchID`, `status`),
    KEY `idx_tnd_method` (`method_id`),
    KEY `idx_tnd_year` (`year_id`),
    KEY `idx_tnd_workflow` (`workflow_instance_id`),
    KEY `idx_tnd_award_workflow` (`award_workflow_instance_id`),
    CONSTRAINT `fk_tnd_method` FOREIGN KEY (`method_id`) REFERENCES `proc_methods` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_tnd_year` FOREIGN KEY (`year_id`) REFERENCES `uni_fin_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_tnd_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_tnd_award_workflow` FOREIGN KEY (`award_workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_tnd_previous` FOREIGN KEY (`previous_tender_id`) REFERENCES `proc_tenders` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_tnd_amounts` CHECK (`lines_estimate` >= 0 AND `estimated_value` >= 0 AND `emd_amount` >= 0 AND `performance_security_pct` BETWEEN 0 AND 10
        AND `bid_validity_days` BETWEEN 1 AND 365),
    CONSTRAINT `chk_tnd_estimate` CHECK (`estimated_value` = `lines_estimate` OR `estimate_reason` IS NOT NULL),
    CONSTRAINT `chk_tnd_dates` CHECK (`opening_at` >= `closing_at` AND (`prebid_at` IS NULL OR `prebid_at` < `closing_at`) AND `tender_date` <= DATE(`closing_at`)
        AND (`publication_date` IS NULL OR `publication_date` <= DATE(`closing_at`))),
    CONSTRAINT `chk_tnd_single` CHECK (`tender_kind` <> 'single' OR `single_reason` IS NOT NULL),
    CONSTRAINT `chk_tnd_gem` CHECK (`tender_kind` <> 'gem' OR (`emd_amount` = 0 AND (`status` IN ('draft','pending','returned','approved','rejected','cancelled') OR `gem_bid_no` IS NOT NULL))),
    CONSTRAINT `chk_tnd_open` CHECK (`tender_kind` <> 'open' OR `status` IN ('draft','pending','returned','approved','rejected','cancelled') OR `publication_ref` IS NOT NULL),
    CONSTRAINT `chk_tnd_closed` CHECK (`status` NOT IN ('cancelled','retendered') OR (`closed_at` IS NOT NULL AND `close_reason` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Tenders (M8c-Q1, Q9, Q10).';

CREATE TABLE IF NOT EXISTS `proc_tender_lines` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tender_id` INT UNSIGNED NOT NULL,
    `line_no` SMALLINT UNSIGNED NOT NULL,
    `requisition_line_id` INT UNSIGNED NOT NULL COMMENT 'One approved requisition line per tender line',
    `line_kind` ENUM('catalogue','goods','service') NOT NULL,
    `product_id` INT NULL DEFAULT NULL,
    `description` VARCHAR(500) NOT NULL,
    `unit_name` VARCHAR(40) NULL DEFAULT NULL,
    `hsn_sac` VARCHAR(10) NULL DEFAULT NULL,
    `item_class` ENUM('consumable','capital') NOT NULL DEFAULT 'consumable',
    `specification` VARCHAR(2000) NULL DEFAULT NULL,
    `quantity` DECIMAL(15,3) NOT NULL,
    `estimated_amount` DECIMAL(20,2) NOT NULL COMMENT 'Requisition estimate for this quantity',
    `gst_credit` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = input GST claimable: not part of the cost to the university',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_tndl_no` (`tender_id`, `line_no`),
    UNIQUE KEY `uk_tndl_req_line` (`tender_id`, `requisition_line_id`),
    KEY `idx_tndl_req_line` (`requisition_line_id`),
    KEY `idx_tndl_product` (`product_id`),
    CONSTRAINT `fk_tndl_tender` FOREIGN KEY (`tender_id`) REFERENCES `proc_tenders` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_tndl_req_line` FOREIGN KEY (`requisition_line_id`) REFERENCES `proc_requisition_lines` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_tndl_product` FOREIGN KEY (`product_id`) REFERENCES `product` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_tndl_product` CHECK ((`line_kind` = 'catalogue') = (`product_id` IS NOT NULL)),
    CONSTRAINT `chk_tndl_amounts` CHECK (`quantity` > 0 AND `estimated_amount` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='What a tender buys (M8c-Q1).';

CREATE TABLE IF NOT EXISTS `proc_tender_invitees` (
    `tender_id` INT UNSIGNED NOT NULL,
    `vendor_id` INT NOT NULL,
    `invited_on` DATE NOT NULL,
    PRIMARY KEY (`tender_id`, `vendor_id`),
    KEY `idx_tndi_vendor` (`vendor_id`),
    CONSTRAINT `fk_tndi_tender` FOREIGN KEY (`tender_id`) REFERENCES `proc_tenders` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_tndi_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendor` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Vendors invited to a limited or single tender (M8c-Q1, Q2).';

CREATE TABLE IF NOT EXISTS `proc_tender_corrigenda` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tender_id` INT UNSIGNED NOT NULL,
    `corrigendum_no` SMALLINT UNSIGNED NOT NULL,
    `issued_on` DATE NOT NULL,
    `reason` VARCHAR(500) NOT NULL,
    `changes` JSON NOT NULL COMMENT '{field: {old, new}}',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_tndc_no` (`tender_id`, `corrigendum_no`),
    CONSTRAINT `fk_tndc_tender` FOREIGN KEY (`tender_id`) REFERENCES `proc_tenders` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_tndc_no` CHECK (`corrigendum_no` >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Numbered changes to a published tender before closing (M8c-Q3).';

CREATE TABLE IF NOT EXISTS `proc_tender_members` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tender_id` INT UNSIGNED NOT NULL,
    `stage` ENUM('opening','technical','financial') NOT NULL,
    `staff_id` INT NOT NULL,
    `member_role` ENUM('chair','member','convener') NOT NULL DEFAULT 'member',
    `status` ENUM('active','replaced') NOT NULL DEFAULT 'active',
    `declared_at` DATETIME NULL DEFAULT NULL COMMENT 'Conflict-of-interest declaration',
    `has_interest` TINYINT(1) NULL DEFAULT NULL COMMENT '1 = declared an interest in a bidder: cannot sign, must be replaced',
    `interest_note` VARCHAR(500) NULL DEFAULT NULL,
    `added_by` INT NOT NULL,
    `added_at` DATETIME NOT NULL,
    `live_convener` VARCHAR(10) GENERATED ALWAYS AS (IF(`status` = 'active' AND `member_role` = 'convener', `stage`, NULL)) STORED,
    `live_chair` VARCHAR(10) GENERATED ALWAYS AS (IF(`status` = 'active' AND `member_role` = 'chair', `stage`, NULL)) STORED,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_tndm_member` (`tender_id`, `stage`, `staff_id`),
    UNIQUE KEY `uk_tndm_convener` (`tender_id`, `live_convener`),
    UNIQUE KEY `uk_tndm_chair` (`tender_id`, `live_chair`),
    KEY `idx_tndm_staff` (`staff_id`),
    CONSTRAINT `fk_tndm_tender` FOREIGN KEY (`tender_id`) REFERENCES `proc_tenders` (`id`) ON DELETE CASCADE,
    CONSTRAINT `chk_tndm_declared` CHECK ((`declared_at` IS NULL) = (`has_interest` IS NULL) AND (`has_interest` IS NULL OR `has_interest` = 0 OR `interest_note` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Tender committee per stage with conflict-of-interest declarations (M8c-Q4).';

CREATE TABLE IF NOT EXISTS `proc_tender_signoffs` (
    `member_id` INT UNSIGNED NOT NULL,
    `signed_at` DATETIME NOT NULL,
    PRIMARY KEY (`member_id`),
    CONSTRAINT `fk_tnds_member` FOREIGN KEY (`member_id`) REFERENCES `proc_tender_members` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='A member signed the record of the stage; cleared when the record changes (M8c-Q4).';

CREATE TABLE IF NOT EXISTS `proc_tender_criteria` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tender_id` INT UNSIGNED NOT NULL,
    `sort_order` SMALLINT UNSIGNED NOT NULL,
    `criterion` VARCHAR(255) NOT NULL,
    `details` VARCHAR(1000) NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_tndq_sort` (`tender_id`, `sort_order`),
    CONSTRAINT `fk_tndq_tender` FOREIGN KEY (`tender_id`) REFERENCES `proc_tenders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Pass / fail technical criteria of a tender (M8c-Q6).';

CREATE TABLE IF NOT EXISTS `proc_bids` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `tender_id` INT UNSIGNED NOT NULL,
    `vendor_id` INT NOT NULL,
    `bid_seq` SMALLINT UNSIGNED NOT NULL COMMENT 'Order of entry from the opening record',
    `received_at` DATETIME NOT NULL,
    `receipt_status` ENUM('valid','late','withdrawn') NOT NULL DEFAULT 'valid' COMMENT 'late: received after closing; neither late nor withdrawn bids are evaluated',
    `withdrawn_at` DATETIME NULL DEFAULT NULL,
    `technical_result` ENUM('pending','qualified','disqualified') NOT NULL DEFAULT 'pending',
    `disqualify_reason` VARCHAR(1000) NULL DEFAULT NULL,
    `is_mse` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Micro or small enterprise with Udyam valid on the closing date',
    `lines_quoted` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `bid_total` DECIMAL(20,2) NULL DEFAULT NULL COMMENT 'Quoted lines with GST',
    `cost_total` DECIMAL(20,2) NULL DEFAULT NULL COMMENT 'Cost to the university: total less claimable GST',
    `overall_rank` SMALLINT UNSIGNED NULL DEFAULT NULL COMMENT 'L1, L2, ... among qualified bids that quoted every line',
    `tie_flag` TINYINT(1) NOT NULL DEFAULT 0,
    `mse_flag` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'MSE bid within L1 + 15 % (purchase preference)',
    `financial_entered_at` DATETIME NULL DEFAULT NULL,
    `valid_till` DATE NOT NULL COMMENT 'Closing date + bid validity',
    `extended_till` DATE NULL DEFAULT NULL COMMENT 'Validity extension letter',
    `negotiation_reason` VARCHAR(500) NULL DEFAULT NULL,
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_bid_vendor` (`tender_id`, `vendor_id`),
    UNIQUE KEY `uk_bid_seq` (`tender_id`, `bid_seq`),
    KEY `idx_bid_vendor` (`vendor_id`),
    CONSTRAINT `fk_bid_tender` FOREIGN KEY (`tender_id`) REFERENCES `proc_tenders` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_bid_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendor` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_bid_withdrawn` CHECK ((`receipt_status` = 'withdrawn') = (`withdrawn_at` IS NOT NULL)),
    CONSTRAINT `chk_bid_disqualified` CHECK (`technical_result` <> 'disqualified' OR `disqualify_reason` IS NOT NULL),
    CONSTRAINT `chk_bid_amounts` CHECK ((`bid_total` IS NULL OR `bid_total` >= 0) AND (`cost_total` IS NULL OR (`cost_total` >= 0 AND `cost_total` <= `bid_total`))
        AND (`overall_rank` IS NULL OR `overall_rank` >= 1)),
    CONSTRAINT `chk_bid_validity` CHECK (`extended_till` IS NULL OR `extended_till` > `valid_till`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Bids received for a tender (M8c-Q2, Q3, Q7).';

CREATE TABLE IF NOT EXISTS `proc_bid_lines` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `bid_id` INT UNSIGNED NOT NULL,
    `tender_line_id` INT UNSIGNED NOT NULL,
    `rate` DECIMAL(20,2) NOT NULL COMMENT 'Per unit, before tax, as quoted',
    `basic_amount` DECIMAL(20,2) NOT NULL,
    `discount_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `taxable_amount` DECIMAL(20,2) NOT NULL,
    `gst_rate` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `gst_type` ENUM('intra','inter','none') NOT NULL DEFAULT 'intra',
    `cgst_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `sgst_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `igst_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `line_total` DECIMAL(20,2) NOT NULL,
    `cost_amount` DECIMAL(20,2) NOT NULL COMMENT 'Line total, or taxable amount when the tender line has GST credit',
    `line_rank` SMALLINT UNSIGNED NULL DEFAULT NULL COMMENT 'L rank of this line among qualified bids',
    `tie_flag` TINYINT(1) NOT NULL DEFAULT 0,
    `mse_flag` TINYINT(1) NOT NULL DEFAULT 0,
    `negotiated_rate` DECIMAL(20,2) NULL DEFAULT NULL COMMENT 'Lower rate after negotiation with L1 only',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_bidl_line` (`bid_id`, `tender_line_id`),
    KEY `idx_bidl_tender_line` (`tender_line_id`),
    CONSTRAINT `fk_bidl_bid` FOREIGN KEY (`bid_id`) REFERENCES `proc_bids` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_bidl_tender_line` FOREIGN KEY (`tender_line_id`) REFERENCES `proc_tender_lines` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_bidl_amounts` CHECK (`rate` >= 0 AND `discount_amount` >= 0 AND `discount_amount` <= `basic_amount` AND `taxable_amount` = `basic_amount` - `discount_amount`
        AND `cgst_amount` >= 0 AND `sgst_amount` >= 0 AND `igst_amount` >= 0 AND `line_total` = `taxable_amount` + `cgst_amount` + `sgst_amount` + `igst_amount`
        AND `cost_amount` IN (`taxable_amount`, `line_total`) AND (`line_rank` IS NULL OR `line_rank` >= 1)),
    CONSTRAINT `chk_bidl_gst` CHECK (`gst_rate` BETWEEN 0 AND 40 AND (`gst_type` <> 'none' OR `gst_rate` = 0)
        AND (`gst_type` = 'inter' OR `igst_amount` = 0) AND (`gst_type` = 'intra' OR (`cgst_amount` = 0 AND `sgst_amount` = 0))),
    CONSTRAINT `chk_bidl_negotiated` CHECK (`negotiated_rate` IS NULL OR (`negotiated_rate` >= 0 AND `negotiated_rate` < `rate`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Prices of a bid per tender line (M8c-Q7, Q8).';

CREATE TABLE IF NOT EXISTS `proc_bid_evaluations` (
    `bid_id` INT UNSIGNED NOT NULL,
    `criterion_id` INT UNSIGNED NOT NULL,
    `result` ENUM('pass','fail') NOT NULL,
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `recorded_by` INT NOT NULL,
    `recorded_at` DATETIME NOT NULL,
    PRIMARY KEY (`bid_id`, `criterion_id`),
    KEY `idx_bide_criterion` (`criterion_id`),
    CONSTRAINT `fk_bide_bid` FOREIGN KEY (`bid_id`) REFERENCES `proc_bids` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_bide_criterion` FOREIGN KEY (`criterion_id`) REFERENCES `proc_tender_criteria` (`id`) ON DELETE CASCADE,
    CONSTRAINT `chk_bide_fail` CHECK (`result` = 'pass' OR `remarks` IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Technical result per bid and criterion (M8c-Q6).';

CREATE TABLE IF NOT EXISTS `proc_tender_awards` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `tender_id` INT UNSIGNED NOT NULL,
    `award_seq` SMALLINT UNSIGNED NOT NULL COMMENT 'Award letter number = tender number / A{seq}',
    `bid_id` INT UNSIGNED NOT NULL,
    `vendor_id` INT NOT NULL,
    `status` ENUM('recommended','pending','returned','approved','rejected','cancelled') NOT NULL DEFAULT 'recommended',
    `taxable_value` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `award_value` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'With GST',
    `cost_value` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Cost to the university',
    `is_l1` TINYINT(1) NOT NULL DEFAULT 1,
    `not_l1_reason` VARCHAR(500) NULL DEFAULT NULL,
    `performance_security_pct` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `performance_security_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'M4 uni_proc_award (one instance for the tender)',
    `recommended_by` INT NOT NULL,
    `recommended_at` DATETIME NOT NULL,
    `approved_at` DATETIME NULL DEFAULT NULL,
    `letter_date` DATE NULL DEFAULT NULL,
    `order_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Latest M8a order made from the award',
    `ordered_at` DATETIME NULL DEFAULT NULL,
    `live_bid` INT UNSIGNED GENERATED ALWAYS AS (IF(`status` IN ('rejected','cancelled'), NULL, `bid_id`)) STORED,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_tnda_seq` (`tender_id`, `award_seq`),
    UNIQUE KEY `uk_tnda_live_bid` (`tender_id`, `live_bid`),
    UNIQUE KEY `uk_tnda_order` (`order_id`),
    KEY `idx_tnda_bid` (`bid_id`),
    KEY `idx_tnda_vendor` (`vendor_id`),
    KEY `idx_tnda_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_tnda_tender` FOREIGN KEY (`tender_id`) REFERENCES `proc_tenders` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_tnda_bid` FOREIGN KEY (`bid_id`) REFERENCES `proc_bids` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_tnda_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendor` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_tnda_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_tnda_order` FOREIGN KEY (`order_id`) REFERENCES `proc_orders` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_tnda_amounts` CHECK (`taxable_value` >= 0 AND `award_value` >= `taxable_value` AND `cost_value` BETWEEN `taxable_value` AND `award_value`
        AND `performance_security_pct` BETWEEN 0 AND 10 AND `performance_security_amount` >= 0),
    CONSTRAINT `chk_tnda_l1` CHECK (`is_l1` = 1 OR `not_l1_reason` IS NOT NULL),
    CONSTRAINT `chk_tnda_approved` CHECK (`status` <> 'approved' OR `approved_at` IS NOT NULL),
    CONSTRAINT `chk_tnda_order` CHECK (`order_id` IS NULL OR (`status` = 'approved' AND `ordered_at` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Committee recommendation per vendor, award approval and the order made from it (M8c-Q8).';

CREATE TABLE IF NOT EXISTS `proc_tender_award_lines` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `award_id` INT UNSIGNED NOT NULL,
    `tender_line_id` INT UNSIGNED NOT NULL,
    `bid_line_id` INT UNSIGNED NOT NULL,
    `quantity` DECIMAL(15,3) NOT NULL,
    `rate` DECIMAL(20,2) NOT NULL COMMENT 'Awarded rate: the quoted or negotiated rate, or lower (e.g. L1 rate matched by an MSE)',
    `basic_amount` DECIMAL(20,2) NOT NULL,
    `discount_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `taxable_amount` DECIMAL(20,2) NOT NULL,
    `gst_rate` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `gst_type` ENUM('intra','inter','none') NOT NULL DEFAULT 'intra',
    `cgst_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `sgst_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `igst_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `line_total` DECIMAL(20,2) NOT NULL,
    `cost_amount` DECIMAL(20,2) NOT NULL,
    `line_rank` SMALLINT UNSIGNED NULL DEFAULT NULL COMMENT 'Rank of the bid for this line when recommended',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_tndal_line` (`award_id`, `tender_line_id`),
    KEY `idx_tndal_tender_line` (`tender_line_id`),
    KEY `idx_tndal_bid_line` (`bid_line_id`),
    CONSTRAINT `fk_tndal_award` FOREIGN KEY (`award_id`) REFERENCES `proc_tender_awards` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_tndal_tender_line` FOREIGN KEY (`tender_line_id`) REFERENCES `proc_tender_lines` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_tndal_bid_line` FOREIGN KEY (`bid_line_id`) REFERENCES `proc_bid_lines` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_tndal_amounts` CHECK (`quantity` > 0 AND `rate` >= 0 AND `discount_amount` >= 0 AND `discount_amount` <= `basic_amount`
        AND `taxable_amount` = `basic_amount` - `discount_amount` AND `line_total` = `taxable_amount` + `cgst_amount` + `sgst_amount` + `igst_amount`
        AND `cost_amount` IN (`taxable_amount`, `line_total`) AND `gst_rate` BETWEEN 0 AND 40)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Quantities and rates awarded per tender line (M8c-Q8).';

CREATE TABLE IF NOT EXISTS `proc_tender_securities` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `tender_id` INT UNSIGNED NOT NULL,
    `bid_id` INT UNSIGNED NOT NULL,
    `award_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Performance security: the award it secures',
    `security_kind` ENUM('emd','performance') NOT NULL,
    `instrument` ENUM('online','dd','bg','fdr','exempt') NOT NULL COMMENT 'online / dd: money, posted; bg / fdr: tracked only',
    `instrument_no` VARCHAR(60) NULL DEFAULT NULL,
    `bank_name` VARCHAR(150) NULL DEFAULT NULL,
    `amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `issued_on` DATE NULL DEFAULT NULL,
    `valid_till` DATE NULL DEFAULT NULL,
    `exemption` ENUM('mse','startup','declaration') NULL DEFAULT NULL COMMENT 'EMD exemption (GFR 2017 rule 170)',
    `exemption_note` VARCHAR(500) NULL DEFAULT NULL,
    `status` ENUM('recorded','held','returned','forfeited','invoked','exempt','cancelled') NOT NULL DEFAULT 'recorded',
    `received_on` DATE NULL DEFAULT NULL,
    `received_bank_role` VARCHAR(40) NULL DEFAULT NULL COMMENT 'Posting rule role bank_... (money)',
    `receipt_posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `settled_on` DATE NULL DEFAULT NULL COMMENT 'Returned, forfeited or invoked on',
    `settle_bank_role` VARCHAR(40) NULL DEFAULT NULL COMMENT 'Refunded from (money)',
    `settle_reason` VARCHAR(500) NULL DEFAULT NULL,
    `settle_posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `settled_by` INT NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_tsec_tender` (`tender_id`, `security_kind`),
    KEY `idx_tsec_bid` (`bid_id`),
    KEY `idx_tsec_award` (`award_id`),
    KEY `idx_tsec_expiry` (`fk_branchID`, `status`, `valid_till`),
    KEY `idx_tsec_receipt` (`receipt_posting_id`),
    KEY `idx_tsec_settle` (`settle_posting_id`),
    CONSTRAINT `fk_tsec_tender` FOREIGN KEY (`tender_id`) REFERENCES `proc_tenders` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_tsec_bid` FOREIGN KEY (`bid_id`) REFERENCES `proc_bids` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_tsec_award` FOREIGN KEY (`award_id`) REFERENCES `proc_tender_awards` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_tsec_receipt` FOREIGN KEY (`receipt_posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_tsec_settle` FOREIGN KEY (`settle_posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_tsec_exempt` CHECK ((`instrument` = 'exempt') = (`exemption` IS NOT NULL) AND (`instrument` <> 'exempt' OR (`security_kind` = 'emd' AND `amount` = 0 AND `status` = 'exempt'))
        AND (`instrument` = 'exempt' OR (`amount` > 0 AND `status` <> 'exempt'))),
    CONSTRAINT `chk_tsec_kind` CHECK ((`security_kind` = 'performance') = (`award_id` IS NOT NULL)),
    CONSTRAINT `chk_tsec_guarantee` CHECK (`instrument` NOT IN ('bg','fdr') OR (`instrument_no` IS NOT NULL AND `valid_till` IS NOT NULL)),
    CONSTRAINT `chk_tsec_money` CHECK (`instrument` NOT IN ('online','dd') OR `status` IN ('recorded','cancelled') OR (`receipt_posting_id` IS NOT NULL AND `received_bank_role` IS NOT NULL)),
    CONSTRAINT `chk_tsec_money_settled` CHECK (`instrument` NOT IN ('online','dd') OR `status` NOT IN ('returned','forfeited') OR `settle_posting_id` IS NOT NULL),
    CONSTRAINT `chk_tsec_bg_settled` CHECK (`status` <> 'invoked' OR `instrument` IN ('bg','fdr')),
    CONSTRAINT `chk_tsec_settled` CHECK (`status` NOT IN ('returned','forfeited','invoked') OR `settled_on` IS NOT NULL),
    CONSTRAINT `chk_tsec_reason` CHECK (`status` NOT IN ('forfeited','invoked') OR `settle_reason` IS NOT NULL),
    CONSTRAINT `chk_tsec_roles` CHECK ((`received_bank_role` IS NULL OR REGEXP_LIKE(`received_bank_role`, '^bank_[a-z0-9_]{1,35}$', 'c'))
        AND (`settle_bank_role` IS NULL OR REGEXP_LIKE(`settle_bank_role`, '^bank_[a-z0-9_]{1,35}$', 'c')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='EMD and performance security per bid (M8c-Q5).';

CREATE TABLE IF NOT EXISTS `proc_tender_files` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `tender_id` INT UNSIGNED NOT NULL,
    `bid_id` INT UNSIGNED NULL DEFAULT NULL,
    `corrigendum_id` INT UNSIGNED NULL DEFAULT NULL,
    `kind` ENUM('notice','terms','specification','corrigendum','bid','extension','gem_contract','other') NOT NULL,
    `original_name` VARCHAR(150) NOT NULL,
    `file_path` VARCHAR(255) NOT NULL COMMENT 'Relative to secure/uniproc/',
    `mime_type` VARCHAR(60) NOT NULL,
    `size_bytes` INT UNSIGNED NOT NULL,
    `sha256` CHAR(64) NOT NULL,
    `uploaded_by` INT NOT NULL,
    `uploaded_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_tndf_tender` (`tender_id`),
    KEY `idx_tndf_bid` (`bid_id`),
    KEY `idx_tndf_corrigendum` (`corrigendum_id`),
    CONSTRAINT `fk_tndf_tender` FOREIGN KEY (`tender_id`) REFERENCES `proc_tenders` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_tndf_bid` FOREIGN KEY (`bid_id`) REFERENCES `proc_bids` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_tndf_corrigendum` FOREIGN KEY (`corrigendum_id`) REFERENCES `proc_tender_corrigenda` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_tndf_owner` CHECK ((`kind` = 'corrigendum') = (`corrigendum_id` IS NOT NULL) AND (`kind` NOT IN ('bid','extension') OR `bid_id` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Tender, corrigendum, bid and GeM contract files (M8c-Q1, Q3, Q10).';

ALTER TABLE `proc_settings`
    ADD COLUMN `tender_min_invitees` TINYINT UNSIGNED NOT NULL DEFAULT 3 COMMENT 'Limited tender: vendors to invite at least (M8c-Q1)',
    ADD COLUMN `tender_min_members` TINYINT UNSIGNED NOT NULL DEFAULT 3 COMMENT 'Committee members per stage at least (M8c-Q4)',
    ADD COLUMN `tender_min_bids_open` TINYINT UNSIGNED NOT NULL DEFAULT 3 COMMENT 'Open / GeM tender: fewer valid bids need a reason (M8c-Q9)',
    ADD COLUMN `tender_min_bids_limited` TINYINT UNSIGNED NOT NULL DEFAULT 2 COMMENT 'Limited tender: fewer valid bids need a reason (M8c-Q9)',
    ADD COLUMN `tender_ps_pct` DECIMAL(5,2) NOT NULL DEFAULT 5.00 COMMENT 'Default performance security % (GFR 2017 allows 3-10)',
    ADD CONSTRAINT `chk_pset_tender` CHECK (`tender_min_invitees` BETWEEN 1 AND 20 AND `tender_min_members` BETWEEN 1 AND 15 AND `tender_min_bids_open` BETWEEN 1 AND 20
        AND `tender_min_bids_limited` BETWEEN 1 AND 20 AND `tender_ps_pct` BETWEEN 0 AND 10);

-- @down
ALTER TABLE `proc_settings` DROP CHECK `chk_pset_tender`, DROP COLUMN `tender_min_invitees`, DROP COLUMN `tender_min_members`, DROP COLUMN `tender_min_bids_open`,
    DROP COLUMN `tender_min_bids_limited`, DROP COLUMN `tender_ps_pct`;
DROP TABLE IF EXISTS `proc_tender_files`;
DROP TABLE IF EXISTS `proc_tender_securities`;
DROP TABLE IF EXISTS `proc_tender_award_lines`;
DROP TABLE IF EXISTS `proc_tender_awards`;
DROP TABLE IF EXISTS `proc_bid_evaluations`;
DROP TABLE IF EXISTS `proc_bid_lines`;
DROP TABLE IF EXISTS `proc_bids`;
DROP TABLE IF EXISTS `proc_tender_criteria`;
DROP TABLE IF EXISTS `proc_tender_signoffs`;
DROP TABLE IF EXISTS `proc_tender_members`;
DROP TABLE IF EXISTS `proc_tender_corrigenda`;
DROP TABLE IF EXISTS `proc_tender_invitees`;
DROP TABLE IF EXISTS `proc_tender_lines`;
DROP TABLE IF EXISTS `proc_tenders`;
