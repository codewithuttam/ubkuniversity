-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Owner approved the M8 split and M8-Q1..Q10 as recommended on 2026-12-09 (docs/university/E5_M8_Procurement_Design.html).
-- On approval: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline), after 20261209_014.
-- =====================================================================================================
-- @name: University procurement part 1 (M8a): procurement methods, requisitions, purchase orders built from requisitions, quotations, order versions, attachments
-- @module: ERP
-- @type: schema
-- @risk: low
-- @release: university-1.10
-- @description: Module M8a (finance phase E5). proc_methods: procurement methods with a value band, minimum quotations and whether a tender / GeM reference is needed, optionally per fund, versioned by effective date (sample GFR-style defaults are created by the service on first use). proc_requisitions + proc_requisition_lines: a unit's request for catalogue items (existing product table, not altered), non-catalogue goods or services, each line charged to a budget head and fund; approved through M4 uni_proc_requisition, when each line's estimate is set aside in M6 (source proc_requisition / requisition / line). proc_orders + proc_order_lines + proc_order_line_sources: purchase orders to one approved, not blacklisted M7 vendor, built by the purchase office from approved requisition lines of any unit (central purchase); line GST (CGST+SGST or IGST, optional input credit) and exact totals; approved through uni_proc_order, when proc_order_commitments takes the approved quantities and amounts per requisition line and each requisition line's M6 commitment becomes the ordered amount plus the estimate of what is still unordered (amendment drafts do not change it). proc_order_versions: snapshot of an order before each amendment (restored if the amendment is rejected). proc_quotations: quotations compared for an order. proc_attachments: files (stored under secure/uniproc/, never served directly) on requisitions, orders and quotations. Adds the M3 position purchase_officer. The old purchase_entries / purchase_invoice / purchase_product tables and the product, vendor, unit and store tables are NOT altered. Real foreign keys everywhere; actors have no FK, as in M4.
-- @prerequisites: [{"type":"table_exists","table":"uni_bud_allocations"},{"type":"table_exists","table":"uni_vendor_profiles"},{"type":"table_exists","table":"uni_number_series"},{"type":"table_exists","table":"uni_positions"},{"type":"table_exists","table":"product"},{"type":"table_exists","table":"vendor"}]
-- @verify: [{"type":"table_exists","table":"proc_methods"},{"type":"table_exists","table":"proc_requisitions"},{"type":"table_exists","table":"proc_requisition_lines"},{"type":"table_exists","table":"proc_orders"},{"type":"table_exists","table":"proc_order_lines"},{"type":"table_exists","table":"proc_order_line_sources"},{"type":"table_exists","table":"proc_order_commitments"},{"type":"table_exists","table":"proc_order_versions"},{"type":"table_exists","table":"proc_quotations"},{"type":"table_exists","table":"proc_attachments"},{"type":"index_exists","table":"proc_orders","index":"uk_po_no"},{"type":"index_exists","table":"proc_requisitions","index":"uk_pr_no"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"proc_methods"},{"type":"table_not_exists","table":"proc_requisitions"},{"type":"table_not_exists","table":"proc_requisition_lines"},{"type":"table_not_exists","table":"proc_orders"},{"type":"table_not_exists","table":"proc_order_lines"},{"type":"table_not_exists","table":"proc_order_line_sources"},{"type":"table_not_exists","table":"proc_order_commitments"},{"type":"table_not_exists","table":"proc_order_versions"},{"type":"table_not_exists","table":"proc_quotations"},{"type":"table_not_exists","table":"proc_attachments"}]
-- @recovery: CREATE TABLE IF NOT EXISTS and INSERT IGNORE make the script safe to re-run with mode full. errno 150 means product or vendor in that tenant is not InnoDB / INT id (all 36 schemas checked on 2026-12-09: InnoDB INT), or 014 / 012 has not run. Rollback drops the ten proc_* tables and removes the purchase_officer position if no staff holds it (M6 commitments made by requisitions stay in uni_bud_commitments as plain records). Files under secure/uniproc/ are not deleted by the rollback. Roll back 015 before 014.
-- @up
INSERT IGNORE INTO `uni_positions` (`code`, `name`, `name_hi`, `level`, `is_system`, `sort_order`) VALUES
    ('purchase_officer', 'Purchase Officer', 'क्रय अधिकारी', 'university', 1, 65);

CREATE TABLE IF NOT EXISTS `proc_methods` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `code` VARCHAR(30) NOT NULL COMMENT 'e.g. DIRECT, COMMITTEE, LIMITED_TENDER, OPEN_TENDER, GEM',
    `name` VARCHAR(150) NOT NULL,
    `min_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Order total incl. tax, from (exclusive when > 0: above this amount)',
    `max_amount` DECIMAL(20,2) NULL DEFAULT NULL COMMENT 'Up to and including; NULL = no upper limit',
    `min_quotations` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `needs_reference` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Tender / GeM reference and comparative statement required (until M8c)',
    `reference_label` VARCHAR(60) NULL DEFAULT NULL COMMENT 'e.g. Tender no. / GeM contract no.',
    `fund_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Applies only to orders wholly on this fund; NULL = any',
    `effective_from` DATE NOT NULL,
    `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 100,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_pm_code_from` (`fk_branchID`, `code`, `effective_from`),
    KEY `idx_pm_fund` (`fund_id`),
    CONSTRAINT `fk_pm_fund` FOREIGN KEY (`fund_id`) REFERENCES `uni_fin_funds` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_pm_band` CHECK (`min_amount` >= 0 AND (`max_amount` IS NULL OR `max_amount` > `min_amount`)),
    CONSTRAINT `chk_pm_code` CHECK (REGEXP_LIKE(`code`, '^[A-Z][A-Z0-9_]{1,29}$', 'c'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Procurement methods and value limits (M8-Q5).';

CREATE TABLE IF NOT EXISTS `proc_requisitions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `req_no` VARCHAR(40) NOT NULL COMMENT 'From uni_number_series key proc_requisition',
    `org_unit_id` INT UNSIGNED NOT NULL,
    `year_id` INT UNSIGNED NOT NULL COMMENT 'Financial year of req_date',
    `req_date` DATE NOT NULL,
    `purpose` VARCHAR(1000) NOT NULL,
    `needed_by` DATE NULL DEFAULT NULL,
    `delivery_location` VARCHAR(255) NULL DEFAULT NULL,
    `status` ENUM('draft','pending','returned','approved','partly_ordered','ordered','closed','rejected','cancelled') NOT NULL DEFAULT 'draft',
    `estimated_total` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'M4 uni_proc_requisition',
    `created_by` INT NOT NULL,
    `submitted_by` INT NULL DEFAULT NULL,
    `submitted_at` DATETIME NULL DEFAULT NULL,
    `decided_at` DATETIME NULL DEFAULT NULL,
    `closed_by` INT NULL DEFAULT NULL,
    `closed_at` DATETIME NULL DEFAULT NULL,
    `close_reason` VARCHAR(500) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_pr_no` (`fk_branchID`, `req_no`),
    KEY `idx_pr_unit` (`org_unit_id`, `status`),
    KEY `idx_pr_status` (`fk_branchID`, `status`),
    KEY `idx_pr_year` (`year_id`),
    KEY `idx_pr_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_pr_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_pr_year` FOREIGN KEY (`year_id`) REFERENCES `uni_fin_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_pr_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_pr_total` CHECK (`estimated_total` >= 0),
    CONSTRAINT `chk_pr_needed` CHECK (`needed_by` IS NULL OR `needed_by` >= `req_date`),
    CONSTRAINT `chk_pr_closed` CHECK (`status` <> 'closed' OR `closed_at` IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Purchase requisitions (M8-Q3).';

CREATE TABLE IF NOT EXISTS `proc_requisition_lines` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `requisition_id` INT UNSIGNED NOT NULL,
    `line_no` SMALLINT UNSIGNED NOT NULL,
    `line_kind` ENUM('catalogue','goods','service') NOT NULL,
    `product_id` INT NULL DEFAULT NULL COMMENT 'Existing product.id for catalogue lines (RESTRICT)',
    `description` VARCHAR(500) NOT NULL COMMENT 'Copied from the product for catalogue lines',
    `unit_name` VARCHAR(40) NULL DEFAULT NULL,
    `hsn_sac` VARCHAR(10) NULL DEFAULT NULL,
    `item_class` ENUM('consumable','capital') NOT NULL DEFAULT 'consumable',
    `specification` VARCHAR(2000) NULL DEFAULT NULL,
    `quantity` DECIMAL(15,3) NOT NULL,
    `estimated_rate` DECIMAL(20,2) NOT NULL COMMENT 'Per unit, including tax',
    `estimated_amount` DECIMAL(20,2) NOT NULL COMMENT 'quantity x rate, rounded to the paisa; set aside in M6 on approval',
    `budget_head_id` INT UNSIGNED NOT NULL,
    `fund_id` INT UNSIGNED NOT NULL,
    `ordered_quantity` DECIMAL(15,3) NOT NULL DEFAULT 0.000 COMMENT 'On live orders (not cancelled / rejected); kept by the service',
    `status` ENUM('open','closed') NOT NULL DEFAULT 'open' COMMENT 'closed: nothing more will be ordered',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_prl_no` (`requisition_id`, `line_no`),
    KEY `idx_prl_product` (`product_id`),
    KEY `idx_prl_head` (`budget_head_id`),
    KEY `idx_prl_fund` (`fund_id`),
    KEY `idx_prl_open` (`status`, `requisition_id`),
    CONSTRAINT `fk_prl_requisition` FOREIGN KEY (`requisition_id`) REFERENCES `proc_requisitions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_prl_product` FOREIGN KEY (`product_id`) REFERENCES `product` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_prl_head` FOREIGN KEY (`budget_head_id`) REFERENCES `uni_fin_budget_heads` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_prl_fund` FOREIGN KEY (`fund_id`) REFERENCES `uni_fin_funds` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_prl_product` CHECK ((`line_kind` = 'catalogue') = (`product_id` IS NOT NULL)),
    CONSTRAINT `chk_prl_amounts` CHECK (`quantity` > 0 AND `estimated_rate` >= 0 AND `estimated_amount` >= 0 AND `ordered_quantity` >= 0 AND `ordered_quantity` <= `quantity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Lines of a requisition (M8-Q2, Q3).';

CREATE TABLE IF NOT EXISTS `proc_orders` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `po_no` VARCHAR(40) NOT NULL COMMENT 'From uni_number_series key proc_order',
    `version_no` TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '> 1 after an amendment',
    `vendor_id` INT NOT NULL,
    `method_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Checked against the total when sent',
    `year_id` INT UNSIGNED NOT NULL COMMENT 'Financial year of order_date',
    `order_date` DATE NOT NULL,
    `delivery_date` DATE NULL DEFAULT NULL,
    `delivery_place` VARCHAR(255) NULL DEFAULT NULL,
    `payment_terms` VARCHAR(255) NULL DEFAULT NULL,
    `terms` VARCHAR(4000) NULL DEFAULT NULL,
    `reference_no` VARCHAR(100) NULL DEFAULT NULL COMMENT 'Tender / GeM reference when the method needs one',
    `lowest_not_chosen_reason` VARCHAR(500) NULL DEFAULT NULL,
    `msme_category` ENUM('none','micro','small','medium') NOT NULL DEFAULT 'none' COMMENT 'Copied from M7 when sent',
    `subtotal` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Sum of quantity x rate',
    `discount_total` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `tax_total` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `grand_total` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `budget_total` DECIMAL(20,2) NOT NULL DEFAULT 0.00 COMMENT 'Charged to budgets (grand total less claimable GST)',
    `status` ENUM('draft','pending','returned','approved','partly_received','received','closed','cancelled','rejected') NOT NULL DEFAULT 'draft',
    `amendment_reason` VARCHAR(500) NULL DEFAULT NULL COMMENT 'Reason of the amendment in progress / last approved',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Latest M4 uni_proc_order instance',
    `approved_at` DATETIME NULL DEFAULT NULL,
    `cancelled_by` INT NULL DEFAULT NULL,
    `cancelled_at` DATETIME NULL DEFAULT NULL,
    `cancel_reason` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_po_no` (`fk_branchID`, `po_no`),
    KEY `idx_po_vendor` (`vendor_id`, `order_date`),
    KEY `idx_po_status` (`fk_branchID`, `status`),
    KEY `idx_po_method` (`method_id`),
    KEY `idx_po_year` (`year_id`),
    KEY `idx_po_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_po_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendor` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_po_method` FOREIGN KEY (`method_id`) REFERENCES `proc_methods` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_po_year` FOREIGN KEY (`year_id`) REFERENCES `uni_fin_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_po_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_po_amounts` CHECK (`subtotal` >= 0 AND `discount_total` >= 0 AND `tax_total` >= 0 AND `grand_total` >= 0 AND `budget_total` >= 0 AND `budget_total` <= `grand_total`),
    CONSTRAINT `chk_po_version` CHECK (`version_no` >= 1),
    CONSTRAINT `chk_po_cancelled` CHECK (`status` <> 'cancelled' OR (`cancelled_at` IS NOT NULL AND `cancel_reason` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Purchase orders (M8-Q4, Q7).';

CREATE TABLE IF NOT EXISTS `proc_order_lines` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `order_id` INT UNSIGNED NOT NULL,
    `line_no` SMALLINT UNSIGNED NOT NULL,
    `line_kind` ENUM('catalogue','goods','service') NOT NULL,
    `product_id` INT NULL DEFAULT NULL,
    `description` VARCHAR(500) NOT NULL,
    `unit_name` VARCHAR(40) NULL DEFAULT NULL,
    `hsn_sac` VARCHAR(10) NULL DEFAULT NULL,
    `item_class` ENUM('consumable','capital') NOT NULL DEFAULT 'consumable',
    `quantity` DECIMAL(15,3) NOT NULL,
    `rate` DECIMAL(20,2) NOT NULL COMMENT 'Per unit, before tax',
    `basic_amount` DECIMAL(20,2) NOT NULL COMMENT 'quantity x rate, rounded to the paisa',
    `discount_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `taxable_amount` DECIMAL(20,2) NOT NULL,
    `gst_rate` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `gst_type` ENUM('intra','inter','none') NOT NULL DEFAULT 'intra' COMMENT 'intra: CGST + SGST; inter: IGST',
    `cgst_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `sgst_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `igst_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `gst_credit` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = input credit claimable: GST is not charged to the budget (M8-Q8)',
    `line_total` DECIMAL(20,2) NOT NULL,
    `budget_amount` DECIMAL(20,2) NOT NULL COMMENT 'Charged to the budget: line total, or taxable amount with gst_credit',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_pol_no` (`order_id`, `line_no`),
    KEY `idx_pol_product` (`product_id`),
    CONSTRAINT `fk_pol_order` FOREIGN KEY (`order_id`) REFERENCES `proc_orders` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_pol_product` FOREIGN KEY (`product_id`) REFERENCES `product` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_pol_product` CHECK ((`line_kind` = 'catalogue') = (`product_id` IS NOT NULL)),
    CONSTRAINT `chk_pol_amounts` CHECK (`quantity` > 0 AND `rate` >= 0 AND `discount_amount` >= 0 AND `discount_amount` <= `basic_amount`
        AND `taxable_amount` = `basic_amount` - `discount_amount` AND `line_total` = `taxable_amount` + `cgst_amount` + `sgst_amount` + `igst_amount`
        AND `budget_amount` = IF(`gst_credit` = 1, `taxable_amount`, `line_total`)),
    CONSTRAINT `chk_pol_gst` CHECK (`gst_rate` BETWEEN 0 AND 40 AND (`gst_type` <> 'none' OR `gst_rate` = 0)
        AND (`gst_type` = 'inter' OR `igst_amount` = 0) AND (`gst_type` = 'intra' OR (`cgst_amount` = 0 AND `sgst_amount` = 0)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Lines of a purchase order (M8-Q7, Q8).';

CREATE TABLE IF NOT EXISTS `proc_order_line_sources` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `order_line_id` INT UNSIGNED NOT NULL,
    `requisition_line_id` INT UNSIGNED NOT NULL,
    `quantity` DECIMAL(15,3) NOT NULL,
    `amount` DECIMAL(20,2) NOT NULL COMMENT 'Share of the line budget amount',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_pols_pair` (`order_line_id`, `requisition_line_id`),
    KEY `idx_pols_req_line` (`requisition_line_id`),
    CONSTRAINT `fk_pols_line` FOREIGN KEY (`order_line_id`) REFERENCES `proc_order_lines` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pols_req_line` FOREIGN KEY (`requisition_line_id`) REFERENCES `proc_requisition_lines` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_pols_amounts` CHECK (`quantity` > 0 AND `amount` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Requisition lines covered by an order line (M8-Q4).';

CREATE TABLE IF NOT EXISTS `proc_order_commitments` (
    `order_id` INT UNSIGNED NOT NULL,
    `requisition_line_id` INT UNSIGNED NOT NULL,
    `quantity` DECIMAL(15,3) NOT NULL,
    `amount` DECIMAL(20,2) NOT NULL COMMENT 'Budget amount of this requisition line on the last approved version of the order',
    PRIMARY KEY (`order_id`, `requisition_line_id`),
    KEY `idx_poc_req_line` (`requisition_line_id`),
    CONSTRAINT `fk_poc_order` FOREIGN KEY (`order_id`) REFERENCES `proc_orders` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_poc_req_line` FOREIGN KEY (`requisition_line_id`) REFERENCES `proc_requisition_lines` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_poc_amounts` CHECK (`quantity` > 0 AND `amount` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='What the last approved version of an order commits per requisition line (M8-Q4); replaced on approval, removed on cancel.';

CREATE TABLE IF NOT EXISTS `proc_order_versions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `order_id` INT UNSIGNED NOT NULL,
    `version_no` TINYINT UNSIGNED NOT NULL,
    `snapshot` JSON NOT NULL COMMENT 'Header, lines and sources as approved',
    `reason` VARCHAR(500) NOT NULL COMMENT 'Why the next version was made',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_pov_version` (`order_id`, `version_no`),
    CONSTRAINT `fk_pov_order` FOREIGN KEY (`order_id`) REFERENCES `proc_orders` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Approved versions of amended purchase orders (M8-Q7).';

CREATE TABLE IF NOT EXISTS `proc_quotations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `order_id` INT UNSIGNED NOT NULL,
    `vendor_id` INT NOT NULL,
    `quotation_date` DATE NOT NULL,
    `reference` VARCHAR(100) NULL DEFAULT NULL,
    `amount` DECIMAL(20,2) NOT NULL COMMENT 'Total quoted, including tax',
    `is_selected` TINYINT(1) NOT NULL DEFAULT 0,
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_pq_vendor` (`order_id`, `vendor_id`),
    KEY `idx_pq_vendor` (`vendor_id`),
    CONSTRAINT `fk_pq_order` FOREIGN KEY (`order_id`) REFERENCES `proc_orders` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_pq_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendor` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_pq_amount` CHECK (`amount` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Quotations compared for a purchase order (M8-Q5).';

CREATE TABLE IF NOT EXISTS `proc_attachments` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `requisition_id` INT UNSIGNED NULL DEFAULT NULL,
    `order_id` INT UNSIGNED NULL DEFAULT NULL,
    `quotation_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'With order_id: the quotation document',
    `kind` ENUM('specification','quotation','comparative_statement','other') NOT NULL,
    `original_name` VARCHAR(150) NOT NULL,
    `file_path` VARCHAR(255) NOT NULL COMMENT 'Relative to secure/uniproc/',
    `mime_type` VARCHAR(60) NOT NULL,
    `size_bytes` INT UNSIGNED NOT NULL,
    `sha256` CHAR(64) NOT NULL,
    `uploaded_by` INT NOT NULL,
    `uploaded_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_pa_requisition` (`requisition_id`),
    KEY `idx_pa_order` (`order_id`),
    KEY `idx_pa_quotation` (`quotation_id`),
    CONSTRAINT `fk_pa_requisition` FOREIGN KEY (`requisition_id`) REFERENCES `proc_requisitions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_pa_order` FOREIGN KEY (`order_id`) REFERENCES `proc_orders` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_pa_quotation` FOREIGN KEY (`quotation_id`) REFERENCES `proc_quotations` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_pa_owner` CHECK ((`requisition_id` IS NULL) <> (`order_id` IS NULL) AND (`quotation_id` IS NULL OR `order_id` IS NOT NULL)),
    CONSTRAINT `chk_pa_size` CHECK (`size_bytes` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Files on requisitions, orders and quotations (M8-Q9).';

-- @down
DROP TABLE IF EXISTS `proc_attachments`;
DROP TABLE IF EXISTS `proc_quotations`;
DROP TABLE IF EXISTS `proc_order_versions`;
DROP TABLE IF EXISTS `proc_order_commitments`;
DROP TABLE IF EXISTS `proc_order_line_sources`;
DROP TABLE IF EXISTS `proc_order_lines`;
DROP TABLE IF EXISTS `proc_orders`;
DROP TABLE IF EXISTS `proc_requisition_lines`;
DROP TABLE IF EXISTS `proc_requisitions`;
DROP TABLE IF EXISTS `proc_methods`;
DELETE IGNORE FROM `uni_positions` WHERE `code` = 'purchase_officer';
