-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Owner approved M8b-Q1..Q10 as recommended on 2026-12-09 (docs/university/E5_M8b_Receipt_Invoice_Payment_Design.html).
-- On approval: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline), after 20261209_015.
-- =====================================================================================================
-- @name: University procurement part 2 (M8b): goods receipts and inspection, service acceptance, vendor invoices with three-way match, vendor payments with TDS
-- @module: ERP
-- @type: schema
-- @risk: high
-- @release: university-1.11
-- @description: Module M8b (finance phase E5). proc_settings: receipt tolerance, invoice rounding tolerance, TDS without PAN, GST-TDS switch, MSME bank rate (one row per branch). proc_receipts + proc_receipt_lines + proc_receipt_inspectors: goods receipts (GRN) against one approved purchase order, with part deliveries, inspection by named inspectors (accepted / rejected quantity, rejected goods returned), and service acceptance certificates by the requesting unit; accepted catalogue items go into the existing store as an approved stock_transactions IN row plus product.quantity (stock_transactions and product are NOT altered; the link is ON DELETE SET NULL so store screens keep deleting their own rows). proc_order_closures: short-closed orders. proc_invoices + proc_invoice_lines + proc_invoice_charges: vendor invoices against one order, matched with the order and the accepted quantity; a rate or tax mismatch goes through M4 uni_proc_invoice_exception; on approval one journal is posted through the M5 adapter (Dr expense / capital / GST input with the requisition line tags, Cr vendor payable) and each requisition line's M6 commitment is released by what it was charged (charges keep what was released, so a cancellation can undo it). proc_tds_rates: TDS sections, rates and thresholds by date. proc_payments + proc_payment_invoices: one vendor, several invoices, through M4 uni_proc_payment; on approval one payment voucher (Dr vendor payable, Cr bank, Cr TDS / GST-TDS payable). Adds the M3 position store_keeper and the event type release_undo to uni_bud_events (M6). The order, product, vendor, store, voucher and school tables are NOT altered. Real foreign keys everywhere; actors have no FK, as in M4.
-- @prerequisites: [{"type":"table_exists","table":"proc_orders"},{"type":"table_exists","table":"proc_order_lines"},{"type":"table_exists","table":"uni_fin_postings"},{"type":"table_exists","table":"uni_bud_events"},{"type":"table_exists","table":"stock_transactions"},{"type":"table_exists","table":"payment_modes"}]
-- @verify: [{"type":"table_exists","table":"proc_settings"},{"type":"table_exists","table":"proc_receipts"},{"type":"table_exists","table":"proc_receipt_lines"},{"type":"table_exists","table":"proc_receipt_inspectors"},{"type":"table_exists","table":"proc_order_closures"},{"type":"table_exists","table":"proc_invoices"},{"type":"table_exists","table":"proc_invoice_lines"},{"type":"table_exists","table":"proc_invoice_charges"},{"type":"table_exists","table":"proc_tds_rates"},{"type":"table_exists","table":"proc_payments"},{"type":"table_exists","table":"proc_payment_invoices"},{"type":"index_exists","table":"proc_receipts","index":"uk_grn_no"},{"type":"index_exists","table":"proc_invoices","index":"uk_vi_vendor_no"},{"type":"index_exists","table":"proc_payments","index":"uk_pv_no"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"proc_settings"},{"type":"table_not_exists","table":"proc_receipts"},{"type":"table_not_exists","table":"proc_receipt_lines"},{"type":"table_not_exists","table":"proc_receipt_inspectors"},{"type":"table_not_exists","table":"proc_order_closures"},{"type":"table_not_exists","table":"proc_invoices"},{"type":"table_not_exists","table":"proc_invoice_lines"},{"type":"table_not_exists","table":"proc_invoice_charges"},{"type":"table_not_exists","table":"proc_tds_rates"},{"type":"table_not_exists","table":"proc_payments"},{"type":"table_not_exists","table":"proc_payment_invoices"}]
-- @recovery: CREATE TABLE IF NOT EXISTS, INSERT IGNORE and a MODIFY that only lists one more value make the script safe to re-run with mode full. errno 150 means stock_transactions / payment_modes / account tables in that tenant are not InnoDB with the expected id types (checked on 2026-12-09: stock_transactions INT in 36 schemas, payment_modes INT UNSIGNED in 17), or 015 / 013 has not run. Rollback drops the eleven proc_* tables and removes the store_keeper position if no staff holds it; the release_undo value stays in uni_bud_events.event_type (its rows are an append-only ledger and cannot be removed). Stock rows, vouchers and M6 events written by M8b stay as plain records. Roll back 016 before 015.
-- @up
INSERT IGNORE INTO `uni_positions` (`code`, `name`, `name_hi`, `level`, `is_system`, `sort_order`) VALUES
    ('store_keeper', 'Store Keeper', 'भंडार पाल', 'university', 1, 66);

ALTER TABLE `uni_bud_events` MODIFY `event_type` ENUM('original','supplementary','reduction','transfer_in','transfer_out','carry_in','carry_out','reserve','adjust','release','close','cancel','release_undo') NOT NULL;

CREATE TABLE IF NOT EXISTS `proc_settings` (
    `fk_branchID` INT NOT NULL,
    `receipt_tolerance_pct` DECIMAL(5,2) NOT NULL DEFAULT 0.00 COMMENT 'Over-delivery allowed per order line, % of ordered quantity',
    `invoice_tolerance` DECIMAL(10,2) NOT NULL DEFAULT 1.00 COMMENT 'Rounding allowed per invoice before it is a rate / tax mismatch (rupees)',
    `no_pan_tds_rate` DECIMAL(5,2) NOT NULL DEFAULT 20.00 COMMENT 'Minimum TDS rate when the vendor has no PAN (s.206AA)',
    `gst_tds_enabled` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'GST TDS (s.51) for notified government bodies',
    `gst_tds_rate` DECIMAL(5,2) NOT NULL DEFAULT 2.00,
    `gst_tds_threshold` DECIMAL(20,2) NOT NULL DEFAULT 250000.00 COMMENT 'Contract value (taxable) above which GST TDS applies',
    `msme_bank_rate` DECIMAL(5,2) NOT NULL DEFAULT 6.50 COMMENT 'RBI bank rate; late-payment interest is estimated at three times it (MSMED s.16)',
    `msme_due_soon_days` TINYINT UNSIGNED NOT NULL DEFAULT 7,
    `updated_by` INT NOT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`fk_branchID`),
    CONSTRAINT `chk_pset_values` CHECK (`receipt_tolerance_pct` BETWEEN 0 AND 20 AND `invoice_tolerance` BETWEEN 0 AND 1000 AND `no_pan_tds_rate` BETWEEN 0 AND 50
        AND `gst_tds_rate` BETWEEN 0 AND 10 AND `gst_tds_threshold` >= 0 AND `msme_bank_rate` BETWEEN 0 AND 30 AND `msme_due_soon_days` BETWEEN 1 AND 60)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Receipt, invoice, TDS and MSME settings (M8b).';

CREATE TABLE IF NOT EXISTS `proc_receipts` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `grn_no` VARCHAR(40) NOT NULL COMMENT 'From uni_number_series key proc_receipt',
    `order_id` INT UNSIGNED NOT NULL,
    `receipt_kind` ENUM('goods','service') NOT NULL COMMENT 'service: service acceptance certificate by the requesting unit (M8b-Q2)',
    `challan_no` VARCHAR(60) NULL DEFAULT NULL,
    `challan_date` DATE NULL DEFAULT NULL,
    `received_on` DATE NOT NULL,
    `received_by` INT NOT NULL,
    `status` ENUM('draft','inspected','accepted','cancelled') NOT NULL DEFAULT 'draft',
    `remarks` VARCHAR(1000) NULL DEFAULT NULL,
    `accepted_on` DATE NULL DEFAULT NULL COMMENT 'Acceptance date: starts the MSME 45-day clock',
    `accepted_by` INT NULL DEFAULT NULL,
    `accepted_at` DATETIME NULL DEFAULT NULL,
    `cancelled_by` INT NULL DEFAULT NULL,
    `cancelled_at` DATETIME NULL DEFAULT NULL,
    `cancel_reason` VARCHAR(500) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_grn_no` (`fk_branchID`, `grn_no`),
    KEY `idx_grn_order` (`order_id`, `status`),
    KEY `idx_grn_status` (`fk_branchID`, `status`),
    CONSTRAINT `fk_grn_order` FOREIGN KEY (`order_id`) REFERENCES `proc_orders` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_grn_challan` CHECK (`challan_date` IS NULL OR `challan_date` <= `received_on`),
    CONSTRAINT `chk_grn_accepted` CHECK (`status` <> 'accepted' OR (`accepted_on` IS NOT NULL AND `accepted_on` >= `received_on`)),
    CONSTRAINT `chk_grn_cancelled` CHECK (`status` <> 'cancelled' OR (`cancelled_at` IS NOT NULL AND `cancel_reason` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Goods receipts and service acceptances (M8b-Q1, Q2).';

CREATE TABLE IF NOT EXISTS `proc_receipt_lines` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `receipt_id` INT UNSIGNED NOT NULL,
    `order_line_id` INT UNSIGNED NOT NULL,
    `received_quantity` DECIMAL(15,3) NOT NULL,
    `accepted_quantity` DECIMAL(15,3) NOT NULL DEFAULT 0.000 COMMENT 'Set at inspection; only this counts for stock, invoices and payment',
    `rejected_quantity` DECIMAL(15,3) NOT NULL DEFAULT 0.000,
    `rejection_reason` VARCHAR(500) NULL DEFAULT NULL,
    `returned_on` DATE NULL DEFAULT NULL COMMENT 'Rejected goods returned to the vendor',
    `stock_transaction_id` INT NULL DEFAULT NULL COMMENT 'Existing stock_transactions IN row for accepted catalogue items',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_grnl_line` (`receipt_id`, `order_line_id`),
    KEY `idx_grnl_order_line` (`order_line_id`),
    KEY `idx_grnl_stock` (`stock_transaction_id`),
    CONSTRAINT `fk_grnl_receipt` FOREIGN KEY (`receipt_id`) REFERENCES `proc_receipts` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_grnl_order_line` FOREIGN KEY (`order_line_id`) REFERENCES `proc_order_lines` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_grnl_stock` FOREIGN KEY (`stock_transaction_id`) REFERENCES `stock_transactions` (`id`) ON DELETE SET NULL,
    CONSTRAINT `chk_grnl_quantities` CHECK (`received_quantity` > 0 AND `accepted_quantity` >= 0 AND `rejected_quantity` >= 0
        AND `accepted_quantity` + `rejected_quantity` <= `received_quantity`),
    CONSTRAINT `chk_grnl_rejected` CHECK (`rejected_quantity` = 0 OR `rejection_reason` IS NOT NULL),
    CONSTRAINT `chk_grnl_returned` CHECK (`returned_on` IS NULL OR `rejected_quantity` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Lines of a goods receipt / service acceptance (M8b-Q1..Q3).';

CREATE TABLE IF NOT EXISTS `proc_receipt_inspectors` (
    `receipt_id` INT UNSIGNED NOT NULL,
    `staff_id` INT NOT NULL,
    `signed_at` DATETIME NULL DEFAULT NULL COMMENT 'When this inspector agreed with the recorded result',
    PRIMARY KEY (`receipt_id`, `staff_id`),
    KEY `idx_grni_staff` (`staff_id`),
    CONSTRAINT `fk_grni_receipt` FOREIGN KEY (`receipt_id`) REFERENCES `proc_receipts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Inspectors named on a goods receipt (M8b-Q1).';

CREATE TABLE IF NOT EXISTS `proc_order_closures` (
    `order_id` INT UNSIGNED NOT NULL,
    `reason` VARCHAR(500) NOT NULL,
    `closed_by` INT NOT NULL,
    `closed_at` DATETIME NOT NULL,
    PRIMARY KEY (`order_id`),
    CONSTRAINT `fk_poc2_order` FOREIGN KEY (`order_id`) REFERENCES `proc_orders` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Short-closed purchase orders: nothing more will be received (M8b-Q9).';

CREATE TABLE IF NOT EXISTS `proc_invoices` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `invoice_no` VARCHAR(40) NOT NULL COMMENT 'Internal number, uni_number_series key proc_invoice',
    `vendor_id` INT NOT NULL,
    `order_id` INT UNSIGNED NOT NULL,
    `year_id` INT UNSIGNED NOT NULL COMMENT 'Financial year of the vendor invoice date',
    `vendor_invoice_no` VARCHAR(50) NOT NULL COMMENT 'As printed, upper case',
    `vendor_invoice_date` DATE NOT NULL,
    `posting_date` DATE NOT NULL COMMENT 'Date of the journal',
    `taxable_total` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `cgst_total` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `sgst_total` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `igst_total` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `invoice_total` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `budget_total` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Charged to budgets (total less claimable GST)',
    `match_status` ENUM('matched','exception') NOT NULL DEFAULT 'matched',
    `rate_excess` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Taxable amount above the order rate after discount',
    `tax_difference` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Sum of absolute GST differences from the order',
    `exception_reason` VARCHAR(500) NULL DEFAULT NULL,
    `status` ENUM('draft','pending','returned','approved','rejected','cancelled') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'M4 uni_proc_invoice_exception',
    `posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `reversal_posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `msme_applicable` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Micro / small vendor with a valid Udyam on the acceptance date',
    `acceptance_date` DATE NULL DEFAULT NULL,
    `due_date` DATE NULL DEFAULT NULL COMMENT 'Acceptance date + payment terms (at most 45 days for MSME)',
    `paid_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Settled by approved payments, TDS included',
    `payment_status` ENUM('unpaid','part_paid','paid') NOT NULL DEFAULT 'unpaid',
    `file_name` VARCHAR(150) NULL DEFAULT NULL,
    `file_path` VARCHAR(255) NULL DEFAULT NULL COMMENT 'Scanned invoice, relative to secure/uniproc/',
    `file_mime` VARCHAR(60) NULL DEFAULT NULL,
    `file_size` INT UNSIGNED NULL DEFAULT NULL,
    `file_sha256` CHAR(64) NULL DEFAULT NULL,
    `approved_by` INT NULL DEFAULT NULL,
    `approved_at` DATETIME NULL DEFAULT NULL,
    `cancelled_by` INT NULL DEFAULT NULL,
    `cancelled_at` DATETIME NULL DEFAULT NULL,
    `cancel_reason` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `live_vendor_invoice_no` VARCHAR(50) GENERATED ALWAYS AS (IF(`status` IN ('rejected','cancelled'), NULL, `vendor_invoice_no`)) STORED,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_vi_no` (`fk_branchID`, `invoice_no`),
    UNIQUE KEY `uk_vi_vendor_no` (`vendor_id`, `year_id`, `live_vendor_invoice_no`),
    KEY `idx_vi_order` (`order_id`, `status`),
    KEY `idx_vi_status` (`fk_branchID`, `status`, `payment_status`),
    KEY `idx_vi_due` (`fk_branchID`, `msme_applicable`, `due_date`),
    KEY `idx_vi_year` (`year_id`),
    KEY `idx_vi_workflow` (`workflow_instance_id`),
    KEY `idx_vi_posting` (`posting_id`),
    KEY `idx_vi_reversal` (`reversal_posting_id`),
    CONSTRAINT `fk_vi_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendor` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_vi_order` FOREIGN KEY (`order_id`) REFERENCES `proc_orders` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_vi_year` FOREIGN KEY (`year_id`) REFERENCES `uni_fin_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_vi_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_vi_posting` FOREIGN KEY (`posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_vi_reversal` FOREIGN KEY (`reversal_posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_vi_amounts` CHECK (`taxable_total` >= 0 AND `cgst_total` >= 0 AND `sgst_total` >= 0 AND `igst_total` >= 0
        AND `invoice_total` = `taxable_total` + `cgst_total` + `sgst_total` + `igst_total` AND `budget_total` >= 0 AND `budget_total` <= `invoice_total`
        AND `paid_amount` >= 0 AND `paid_amount` <= `invoice_total` AND `rate_excess` >= 0 AND `tax_difference` >= 0),
    CONSTRAINT `chk_vi_paid` CHECK ((`payment_status` = 'unpaid') = (`paid_amount` = 0) AND (`payment_status` <> 'paid' OR `paid_amount` = `invoice_total`)),
    CONSTRAINT `chk_vi_posted` CHECK ((`status` <> 'approved' OR `posting_id` IS NOT NULL) AND (`status` <> 'cancelled' OR `posting_id` IS NULL OR `reversal_posting_id` IS NOT NULL)),
    CONSTRAINT `chk_vi_cancelled` CHECK (`status` <> 'cancelled' OR (`cancelled_at` IS NOT NULL AND `cancel_reason` IS NOT NULL AND `paid_amount` = 0)),
    CONSTRAINT `chk_vi_exception` CHECK (`match_status` = 'matched' OR `status` IN ('draft','cancelled') OR `exception_reason` IS NOT NULL),
    CONSTRAINT `chk_vi_due` CHECK (`due_date` IS NULL OR (`acceptance_date` IS NOT NULL AND `due_date` >= `acceptance_date`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Vendor invoices against one purchase order (M8b-Q4..Q6).';

CREATE TABLE IF NOT EXISTS `proc_invoice_lines` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `invoice_id` INT UNSIGNED NOT NULL,
    `order_line_id` INT UNSIGNED NOT NULL,
    `quantity` DECIMAL(15,3) NOT NULL,
    `rate` DECIMAL(20,2) NOT NULL COMMENT 'Per unit, before tax, as invoiced',
    `basic_amount` DECIMAL(20,2) NOT NULL,
    `discount_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `taxable_amount` DECIMAL(20,2) NOT NULL,
    `cgst_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `sgst_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `igst_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `line_total` DECIMAL(20,2) NOT NULL,
    `gst_credit` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Copied from the order line',
    `budget_amount` DECIMAL(20,2) NOT NULL COMMENT 'Charged to budgets: line total, or taxable amount with gst_credit',
    `expected_taxable` DECIMAL(20,2) NOT NULL COMMENT 'Order taxable amount for this quantity',
    `expected_tax` DECIMAL(20,2) NOT NULL COMMENT 'Order GST for this quantity',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_vil_line` (`invoice_id`, `order_line_id`),
    KEY `idx_vil_order_line` (`order_line_id`),
    CONSTRAINT `fk_vil_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `proc_invoices` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_vil_order_line` FOREIGN KEY (`order_line_id`) REFERENCES `proc_order_lines` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_vil_amounts` CHECK (`quantity` > 0 AND `rate` >= 0 AND `discount_amount` >= 0 AND `discount_amount` <= `basic_amount`
        AND `taxable_amount` = `basic_amount` - `discount_amount` AND `cgst_amount` >= 0 AND `sgst_amount` >= 0 AND `igst_amount` >= 0
        AND `line_total` = `taxable_amount` + `cgst_amount` + `sgst_amount` + `igst_amount` AND `budget_amount` = IF(`gst_credit` = 1, `taxable_amount`, `line_total`)
        AND `expected_taxable` >= 0 AND `expected_tax` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Lines of a vendor invoice, one per order line (M8b-Q4, Q5).';

CREATE TABLE IF NOT EXISTS `proc_invoice_charges` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `invoice_line_id` INT UNSIGNED NOT NULL,
    `requisition_line_id` INT UNSIGNED NOT NULL,
    `quantity` DECIMAL(15,3) NOT NULL,
    `budget_amount` DECIMAL(20,2) NOT NULL COMMENT 'Charged to this requisition line (actual)',
    `released_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Released from its M6 commitment (at most what the order committed)',
    `org_unit_id` INT UNSIGNED NOT NULL,
    `budget_head_id` INT UNSIGNED NOT NULL,
    `fund_id` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_vic_pair` (`invoice_line_id`, `requisition_line_id`),
    KEY `idx_vic_req_line` (`requisition_line_id`),
    KEY `idx_vic_unit` (`org_unit_id`),
    KEY `idx_vic_head` (`budget_head_id`),
    KEY `idx_vic_fund` (`fund_id`),
    CONSTRAINT `fk_vic_line` FOREIGN KEY (`invoice_line_id`) REFERENCES `proc_invoice_lines` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_vic_req_line` FOREIGN KEY (`requisition_line_id`) REFERENCES `proc_requisition_lines` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_vic_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_vic_head` FOREIGN KEY (`budget_head_id`) REFERENCES `uni_fin_budget_heads` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_vic_fund` FOREIGN KEY (`fund_id`) REFERENCES `uni_fin_funds` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_vic_amounts` CHECK (`quantity` > 0 AND `budget_amount` >= 0 AND `released_amount` >= 0 AND `released_amount` <= `budget_amount`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='What each approved invoice line charges to each requisition line: tags, actual, M6 release (M8b-Q6).';

CREATE TABLE IF NOT EXISTS `proc_tds_rates` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `section` VARCHAR(10) NOT NULL COMMENT 'As on the M7 vendor profile, e.g. 194C, 194J',
    `description` VARCHAR(150) NOT NULL,
    `rate_individual` DECIMAL(5,2) NOT NULL COMMENT 'Individual / HUF (and proprietorship)',
    `rate_other` DECIMAL(5,2) NOT NULL,
    `single_threshold` DECIMAL(20,2) NULL DEFAULT NULL COMMENT 'TDS when one invoice (taxable) is above this; NULL = no single limit',
    `annual_threshold` DECIMAL(20,2) NULL DEFAULT NULL COMMENT 'TDS when the vendor total for the year is above this; NULL = no yearly limit',
    `effective_from` DATE NOT NULL,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_tds_section_from` (`fk_branchID`, `section`, `effective_from`),
    CONSTRAINT `chk_tds_rates` CHECK (`rate_individual` BETWEEN 0 AND 50 AND `rate_other` BETWEEN 0 AND 50
        AND (`single_threshold` IS NULL OR `single_threshold` >= 0) AND (`annual_threshold` IS NULL OR `annual_threshold` >= 0)),
    CONSTRAINT `chk_tds_section` CHECK (REGEXP_LIKE(`section`, '^[0-9]{3}[A-Z0-9()]{0,7}$', 'c'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='TDS sections, rates and thresholds by date (M8b-Q7).';

CREATE TABLE IF NOT EXISTS `proc_payments` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `pv_no` VARCHAR(40) NOT NULL COMMENT 'From uni_number_series key proc_payment',
    `vendor_id` INT NOT NULL,
    `year_id` INT UNSIGNED NOT NULL COMMENT 'Financial year of payment_date',
    `payment_date` DATE NOT NULL COMMENT 'Date of the payment voucher',
    `bank_role` VARCHAR(40) NOT NULL COMMENT 'Posting rule role bank_... of proc_payment / approved (paying account)',
    `payment_mode_id` INT UNSIGNED NULL DEFAULT NULL,
    `instrument_no` VARCHAR(40) NULL DEFAULT NULL COMMENT 'Cheque / UTR number',
    `instrument_date` DATE NULL DEFAULT NULL,
    `gross_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Invoice amounts settled, TDS included',
    `tds_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `gst_tds_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `net_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Paid from the bank',
    `status` ENUM('draft','pending','returned','approved','rejected','cancelled') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'M4 uni_proc_payment',
    `posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `reversal_posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `approved_at` DATETIME NULL DEFAULT NULL,
    `cancelled_by` INT NULL DEFAULT NULL,
    `cancelled_at` DATETIME NULL DEFAULT NULL,
    `cancel_reason` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_pv_no` (`fk_branchID`, `pv_no`),
    KEY `idx_pv_vendor` (`vendor_id`, `payment_date`),
    KEY `idx_pv_status` (`fk_branchID`, `status`),
    KEY `idx_pv_year` (`year_id`),
    KEY `idx_pv_mode` (`payment_mode_id`),
    KEY `idx_pv_workflow` (`workflow_instance_id`),
    KEY `idx_pv_posting` (`posting_id`),
    KEY `idx_pv_reversal` (`reversal_posting_id`),
    CONSTRAINT `fk_pv_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendor` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_pv_year` FOREIGN KEY (`year_id`) REFERENCES `uni_fin_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_pv_mode` FOREIGN KEY (`payment_mode_id`) REFERENCES `payment_modes` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_pv_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_pv_posting` FOREIGN KEY (`posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_pv_reversal` FOREIGN KEY (`reversal_posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_pv_amounts` CHECK (`gross_amount` >= 0 AND `tds_amount` >= 0 AND `gst_tds_amount` >= 0 AND `net_amount` >= 0
        AND `net_amount` = `gross_amount` - `tds_amount` - `gst_tds_amount`),
    CONSTRAINT `chk_pv_bank_role` CHECK (REGEXP_LIKE(`bank_role`, '^bank_[a-z0-9_]{1,35}$', 'c')),
    CONSTRAINT `chk_pv_instrument` CHECK (`instrument_date` IS NULL OR `instrument_no` IS NOT NULL),
    CONSTRAINT `chk_pv_posted` CHECK ((`status` <> 'approved' OR `posting_id` IS NOT NULL) AND (`status` <> 'cancelled' OR `posting_id` IS NULL OR `reversal_posting_id` IS NOT NULL)),
    CONSTRAINT `chk_pv_cancelled` CHECK (`status` <> 'cancelled' OR (`cancelled_at` IS NOT NULL AND `cancel_reason` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Payments to one vendor settling one or more invoices (M8b-Q7).';

CREATE TABLE IF NOT EXISTS `proc_payment_invoices` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `payment_id` INT UNSIGNED NOT NULL,
    `invoice_id` INT UNSIGNED NOT NULL,
    `gross_amount` DECIMAL(20,2) NOT NULL COMMENT 'Part of the invoice settled, TDS included',
    `tds_section` VARCHAR(10) NULL DEFAULT NULL,
    `tds_rate` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `tds_base` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Taxable amount, without GST',
    `tds_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `tds_override_reason` VARCHAR(500) NULL DEFAULT NULL COMMENT 'Set when the finance office changed the worked-out TDS',
    `gst_tds_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `net_amount` DECIMAL(20,2) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ppi_pair` (`payment_id`, `invoice_id`),
    KEY `idx_ppi_invoice` (`invoice_id`),
    CONSTRAINT `fk_ppi_payment` FOREIGN KEY (`payment_id`) REFERENCES `proc_payments` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ppi_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `proc_invoices` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ppi_amounts` CHECK (`gross_amount` > 0 AND `tds_rate` BETWEEN 0 AND 50 AND `tds_base` >= 0 AND `tds_amount` >= 0 AND `gst_tds_amount` >= 0
        AND `net_amount` = `gross_amount` - `tds_amount` - `gst_tds_amount` AND `net_amount` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Invoices a payment settles, and the TDS on each (M8b-Q7).';

-- @down
DROP TABLE IF EXISTS `proc_payment_invoices`;
DROP TABLE IF EXISTS `proc_payments`;
DROP TABLE IF EXISTS `proc_tds_rates`;
DROP TABLE IF EXISTS `proc_invoice_charges`;
DROP TABLE IF EXISTS `proc_invoice_lines`;
DROP TABLE IF EXISTS `proc_invoices`;
DROP TABLE IF EXISTS `proc_order_closures`;
DROP TABLE IF EXISTS `proc_receipt_inspectors`;
DROP TABLE IF EXISTS `proc_receipt_lines`;
DROP TABLE IF EXISTS `proc_receipts`;
DROP TABLE IF EXISTS `proc_settings`;
DELETE IGNORE FROM `uni_positions` WHERE `code` = 'store_keeper';
