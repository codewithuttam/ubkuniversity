-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Owner approved M11-Q1..Q10 as recommended on 2026-12-09 (docs/university/E5_M11_Fixed_Assets_Design.html).
-- On approval: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline), after 20261209_019.
-- =====================================================================================================
-- @name: University fixed assets (M11): asset tables where missing, capitalisation rules, GRN asset queue, university asset profiles with tags, moves, depreciation runs, warranty / AMC / insurance, condemnation, auction and disposal
-- @module: ERP
-- @type: schema
-- @risk: low
-- @release: university-1.15
-- @description: Module M11 (finance phase E5). Part 1: the 15 tables of the school asset module (assets, asset_categories, asset_types, asset_locations, asset_purchases, asset_purchase_items, asset_allocations, asset_transfers, asset_maintenance, asset_depreciation, asset_audits, asset_audit_items, asset_disposals, asset_documents, asset_history) exactly as in database/asset_management_module.sql, CREATE TABLE IF NOT EXISTS, because only 1 of 29 tenants had them; existing tables and their rows are left alone and the four seed ledgers of that file are NOT added. Part 2: uni_ast_settings (M11 live, opening date), uni_ast_category_rules (threshold, straight line / WDV, residual, ledger roles per category), uni_ast_profiles (1:1 with assets: source GRN / opening / takeover / donation, cost and whether it is fixed by the approved invoice, low-value flag, method, depreciated-up-to date, accumulated depreciation, org unit and M5 tags, custodian), uni_ast_receipt_queue (capital lines of accepted GRNs waiting to be registered), uni_ast_movements (moves between units / funds / projects / locations / custodians, linked to asset_transfers), uni_ast_dep_runs + uni_ast_dep_lines (depreciation runs up to a date, one live run per date, lines split at year ends and moves, posted through the M5 adapter), uni_ast_contracts + uni_ast_contract_assets + uni_ast_claims (warranty, AMC, insurance), uni_ast_condemnations + items + members (committee recommendation, M4 uni_ast_condemnation), uni_ast_auctions + lots + lot assets + bidders + bids (M4 uni_ast_auction), uni_ast_disposals + uni_ast_disposal_lines (cost, depreciation, proceeds, gain or loss; linked to asset_disposals), uni_ast_events (append-only; triggers block UPDATE and DELETE). Adds the M3 position asset_officer. No existing table is altered. Real foreign keys everywhere; actors have no FK, as in M4.
-- @prerequisites: [{"type":"table_exists","table":"staff"},{"type":"table_exists","table":"vendor"},{"type":"table_exists","table":"uni_positions"},{"type":"table_exists","table":"uni_org_units"},{"type":"table_exists","table":"uni_workflow_instances"},{"type":"table_exists","table":"uni_fin_years"},{"type":"table_exists","table":"uni_fin_postings"},{"type":"table_exists","table":"uni_fin_funds"},{"type":"table_exists","table":"uni_fin_cost_centres"},{"type":"table_exists","table":"uni_fin_budget_heads"},{"type":"table_exists","table":"uni_fin_projects"},{"type":"table_exists","table":"proc_receipt_lines"},{"type":"table_exists","table":"proc_order_lines"}]
-- @verify: [{"type":"table_exists","table":"asset_categories"},{"type":"table_exists","table":"asset_types"},{"type":"table_exists","table":"asset_locations"},{"type":"table_exists","table":"asset_purchases"},{"type":"table_exists","table":"asset_purchase_items"},{"type":"table_exists","table":"assets"},{"type":"table_exists","table":"asset_allocations"},{"type":"table_exists","table":"asset_transfers"},{"type":"table_exists","table":"asset_maintenance"},{"type":"table_exists","table":"asset_depreciation"},{"type":"table_exists","table":"asset_audits"},{"type":"table_exists","table":"asset_audit_items"},{"type":"table_exists","table":"asset_disposals"},{"type":"table_exists","table":"asset_documents"},{"type":"table_exists","table":"asset_history"},{"type":"table_exists","table":"uni_ast_settings"},{"type":"table_exists","table":"uni_ast_category_rules"},{"type":"table_exists","table":"uni_ast_receipt_queue"},{"type":"table_exists","table":"uni_ast_profiles"},{"type":"table_exists","table":"uni_ast_movements"},{"type":"table_exists","table":"uni_ast_dep_runs"},{"type":"table_exists","table":"uni_ast_condemnations"},{"type":"table_exists","table":"uni_ast_condemnation_items"},{"type":"table_exists","table":"uni_ast_condemnation_members"},{"type":"table_exists","table":"uni_ast_auctions"},{"type":"table_exists","table":"uni_ast_auction_lots"},{"type":"table_exists","table":"uni_ast_auction_lot_assets"},{"type":"table_exists","table":"uni_ast_auction_bidders"},{"type":"table_exists","table":"uni_ast_auction_bids"},{"type":"table_exists","table":"uni_ast_disposals"},{"type":"table_exists","table":"uni_ast_disposal_lines"},{"type":"table_exists","table":"uni_ast_dep_lines"},{"type":"table_exists","table":"uni_ast_contracts"},{"type":"table_exists","table":"uni_ast_contract_assets"},{"type":"table_exists","table":"uni_ast_claims"},{"type":"table_exists","table":"uni_ast_events"},{"type":"trigger_exists","name":"trg_uae_no_update"},{"type":"trigger_exists","name":"trg_uae_no_delete"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"uni_ast_settings"},{"type":"table_not_exists","table":"uni_ast_category_rules"},{"type":"table_not_exists","table":"uni_ast_receipt_queue"},{"type":"table_not_exists","table":"uni_ast_profiles"},{"type":"table_not_exists","table":"uni_ast_movements"},{"type":"table_not_exists","table":"uni_ast_dep_runs"},{"type":"table_not_exists","table":"uni_ast_condemnations"},{"type":"table_not_exists","table":"uni_ast_condemnation_items"},{"type":"table_not_exists","table":"uni_ast_condemnation_members"},{"type":"table_not_exists","table":"uni_ast_auctions"},{"type":"table_not_exists","table":"uni_ast_auction_lots"},{"type":"table_not_exists","table":"uni_ast_auction_lot_assets"},{"type":"table_not_exists","table":"uni_ast_auction_bidders"},{"type":"table_not_exists","table":"uni_ast_auction_bids"},{"type":"table_not_exists","table":"uni_ast_disposals"},{"type":"table_not_exists","table":"uni_ast_disposal_lines"},{"type":"table_not_exists","table":"uni_ast_dep_lines"},{"type":"table_not_exists","table":"uni_ast_contracts"},{"type":"table_not_exists","table":"uni_ast_contract_assets"},{"type":"table_not_exists","table":"uni_ast_claims"},{"type":"table_not_exists","table":"uni_ast_events"}]
-- @recovery: Safe to retry in full: only CREATE TABLE IF NOT EXISTS, INSERT IGNORE, and each trigger is dropped (IF EXISTS) before it is created; no existing table is altered. errno 150 means an existing asset table in that tenant has other id types than asset_management_module.sql (checked on 2026-12-09: INT UNSIGNED InnoDB where present), or 002 / 004 / 013 / 015 / 016 has not run. Rollback drops the twenty-one uni_ast_* tables and removes the asset_officer position if no staff holds it; the base asset tables are NEVER dropped (they may hold school data), and asset rows, asset_transfers / asset_disposals rows and vouchers written by M11 stay as plain records. Roll back 020 before 019.
-- @up
-- Part 1: school asset module tables (database/asset_management_module.sql), only where missing.
CREATE TABLE IF NOT EXISTS asset_categories (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,

    name VARCHAR(150) NOT NULL,
    code VARCHAR(50) NULL,
    description VARCHAR(500) NULL,

    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',

    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_branch_category_name (fk_branchID, name),
    KEY idx_branch_status (fk_branchID, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS asset_types (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,
    category_id INT UNSIGNED NOT NULL,

    name VARCHAR(150) NOT NULL,
    code VARCHAR(50) NULL,

    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',

    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_branch_category_type_name (fk_branchID, category_id, name),
    KEY idx_branch_category (fk_branchID, category_id),
    KEY idx_branch_status (fk_branchID, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS asset_locations (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,

    name VARCHAR(150) NOT NULL,
    description VARCHAR(500) NULL,

    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',

    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_branch_location_name (fk_branchID, name),
    KEY idx_branch_status (fk_branchID, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS asset_purchases (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,

    purchase_no VARCHAR(50) NOT NULL,
    vendor_id INT NULL,

    invoice_number VARCHAR(100) NULL,
    invoice_date DATE NULL,
    purchase_date DATE NOT NULL,

    subtotal DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    tax_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    discount_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    total_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,

    payment_status ENUM('unpaid', 'partial', 'paid') NOT NULL DEFAULT 'unpaid',
    payment_mode VARCHAR(50) NULL,

    voucher_id BIGINT UNSIGNED NULL,

    remarks VARCHAR(500) NULL,

    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_branch_purchase_no (fk_branchID, purchase_no),
    KEY idx_branch_vendor (fk_branchID, vendor_id),
    KEY idx_voucher (voucher_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS asset_purchase_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,
    purchase_id INT UNSIGNED NOT NULL,

    asset_category_id INT UNSIGNED NOT NULL,
    asset_type_id INT UNSIGNED NULL,

    item_name VARCHAR(200) NOT NULL,
    quantity INT UNSIGNED NOT NULL DEFAULT 1,
    registered_quantity INT UNSIGNED NOT NULL DEFAULT 0,

    unit_price DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    tax_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    tax_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    discount_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    total_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    KEY idx_branch_purchase (fk_branchID, purchase_id),
    KEY idx_category (asset_category_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS assets (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,

    asset_category_id INT UNSIGNED NOT NULL,
    asset_type_id INT UNSIGNED NULL,

    asset_code VARCHAR(30) NOT NULL,
    asset_name VARCHAR(200) NOT NULL,
    serial_number VARCHAR(150) NULL,
    model_number VARCHAR(150) NULL,
    manufacturer VARCHAR(150) NULL,

    purchase_date DATE NULL,
    purchase_price DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    current_value DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    salvage_value DECIMAL(15,2) NOT NULL DEFAULT 0.00,

    depreciation_method ENUM('straight_line', 'written_down_value', 'none')
        NOT NULL DEFAULT 'none',
    useful_life_years DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    depreciation_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00,

    warranty_start_date DATE NULL,
    warranty_end_date DATE NULL,

    vendor_id INT NULL,
    invoice_number VARCHAR(100) NULL,
    invoice_date DATE NULL,
    purchase_item_id INT UNSIGNED NULL,

    location_id INT UNSIGNED NULL,
    department_id INT NULL,
    current_staff_id INT NULL,
    current_student_id INT NULL,

    status ENUM('available', 'allocated', 'under_maintenance', 'disposed', 'missing', 'damaged')
        NOT NULL DEFAULT 'available',
    condition_status ENUM('new', 'good', 'fair', 'poor', 'damaged') NOT NULL DEFAULT 'new',

    description VARCHAR(1000) NULL,
    image VARCHAR(255) NULL,

    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_branch_asset_code (fk_branchID, asset_code),
    KEY idx_branch_status (fk_branchID, status),
    KEY idx_branch_category (fk_branchID, asset_category_id),
    KEY idx_branch_type (fk_branchID, asset_type_id),
    KEY idx_serial_number (serial_number),
    KEY idx_current_staff (fk_branchID, current_staff_id),
    KEY idx_location (fk_branchID, location_id),
    KEY idx_purchase_item (purchase_item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS asset_allocations (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,
    asset_id INT UNSIGNED NOT NULL,

    allocated_to_type ENUM('staff', 'department', 'location', 'student') NOT NULL,
    staff_id INT NULL,
    department_id INT NULL,
    location_id INT UNSIGNED NULL,
    student_id INT NULL,

    allocated_date DATE NOT NULL,
    expected_return_date DATE NULL,
    return_date DATE NULL,

    condition_at_allocation ENUM('new', 'good', 'fair', 'poor', 'damaged') NULL,
    condition_at_return ENUM('new', 'good', 'fair', 'poor', 'damaged') NULL,

    status ENUM('active', 'returned') NOT NULL DEFAULT 'active',

    remarks VARCHAR(500) NULL,

    allocated_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    KEY idx_branch_asset_status (fk_branchID, asset_id, status),
    KEY idx_staff (fk_branchID, staff_id),
    KEY idx_department (fk_branchID, department_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS asset_transfers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,
    asset_id INT UNSIGNED NOT NULL,

    from_location_id INT UNSIGNED NULL,
    to_location_id INT UNSIGNED NULL,
    from_staff_id INT NULL,
    to_staff_id INT NULL,
    from_department_id INT NULL,
    to_department_id INT NULL,

    transfer_date DATE NOT NULL,
    reason VARCHAR(255) NULL,
    remarks VARCHAR(500) NULL,

    transferred_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    KEY idx_branch_asset (fk_branchID, asset_id),
    KEY idx_transfer_date (fk_branchID, transfer_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS asset_maintenance (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,
    asset_id INT UNSIGNED NOT NULL,
    vendor_id INT NULL,

    title VARCHAR(200) NOT NULL,
    description VARCHAR(1000) NULL,

    start_date DATE NOT NULL,
    end_date DATE NULL,
    next_maintenance_date DATE NULL,

    cost DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    invoice_number VARCHAR(100) NULL,

    status ENUM('pending', 'in_progress', 'completed', 'cancelled') NOT NULL DEFAULT 'pending',

    voucher_id BIGINT UNSIGNED NULL,

    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    KEY idx_branch_asset (fk_branchID, asset_id),
    KEY idx_branch_status (fk_branchID, status),
    KEY idx_next_maintenance (fk_branchID, next_maintenance_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS asset_depreciation (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,
    asset_id INT UNSIGNED NOT NULL,
    financial_year_id INT NOT NULL,

    depreciation_date DATE NOT NULL,
    opening_value DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    depreciation_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    closing_value DECIMAL(15,2) NOT NULL DEFAULT 0.00,

    method ENUM('straight_line', 'written_down_value') NOT NULL,

    voucher_id BIGINT UNSIGNED NULL,

    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_asset_financial_year (fk_branchID, asset_id, financial_year_id),
    KEY idx_branch_year (fk_branchID, financial_year_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS asset_audits (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,

    audit_name VARCHAR(200) NOT NULL,
    audit_date DATE NOT NULL,

    location_id INT UNSIGNED NULL,
    department_id INT NULL,

    status ENUM('in_progress', 'completed') NOT NULL DEFAULT 'in_progress',

    verified_by INT NULL,
    remarks VARCHAR(500) NULL,

    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    KEY idx_branch_status (fk_branchID, status),
    KEY idx_branch_date (fk_branchID, audit_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS asset_audit_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,
    audit_id INT UNSIGNED NOT NULL,
    asset_id INT UNSIGNED NOT NULL,

    expected_location_id INT UNSIGNED NULL,
    actual_location_id INT UNSIGNED NULL,

    audit_status ENUM('found', 'missing', 'damaged', 'transferred', 'disposed') NOT NULL,
    condition_status ENUM('new', 'good', 'fair', 'poor', 'damaged') NULL,

    remarks VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_audit_asset (audit_id, asset_id),
    KEY idx_branch_audit (fk_branchID, audit_id),
    KEY idx_asset (asset_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS asset_disposals (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,
    asset_id INT UNSIGNED NOT NULL,

    disposal_date DATE NOT NULL,
    disposal_reason ENUM('damaged', 'expired', 'obsolete', 'sold', 'lost', 'scrapped', 'other')
        NOT NULL,
    disposal_value DECIMAL(15,2) NOT NULL DEFAULT 0.00,

    buyer_vendor_id INT NULL,
    buyer_name VARCHAR(200) NULL,

    remarks VARCHAR(500) NULL,
    approved_by INT NULL,

    voucher_id BIGINT UNSIGNED NULL,

    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_branch_asset_disposal (fk_branchID, asset_id),
    KEY idx_branch_date (fk_branchID, disposal_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS asset_documents (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,
    asset_id INT UNSIGNED NOT NULL,

    document_type ENUM('invoice', 'warranty', 'maintenance_invoice', 'insurance', 'ownership', 'other')
        NOT NULL DEFAULT 'other',

    file_name VARCHAR(255) NOT NULL,
    file_url VARCHAR(500) NULL,

    uploaded_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    KEY idx_branch_asset (fk_branchID, asset_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS asset_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,
    asset_id INT UNSIGNED NOT NULL,

    action ENUM(
        'created', 'purchased', 'registered', 'allocated', 'transferred',
        'returned', 'maintenance_started', 'maintenance_completed',
        'audited', 'depreciated', 'disposed'
    ) NOT NULL,

    old_value JSON NULL,
    new_value JSON NULL,

    performed_by INT NULL,
    remarks VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    KEY idx_branch_asset (fk_branchID, asset_id),
    KEY idx_action (fk_branchID, action)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Part 2: university layer.
INSERT IGNORE INTO `uni_positions` (`code`, `name`, `name_hi`, `level`, `is_system`, `sort_order`) VALUES
    ('asset_officer', 'Asset Officer', 'परिसंपत्ति अधिकारी', 'university', 1, 67);

CREATE TABLE IF NOT EXISTS `uni_ast_settings` (
    `fk_branchID` INT NOT NULL,
    `is_live` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'M11 on: old purchase / depreciation / disposal endpoints refused, capital GRN lines go to the asset queue',
    `opening_date` DATE NULL DEFAULT NULL COMMENT 'Opening and taken-over assets are depreciated up to this date',
    `expiry_alert_days` SMALLINT UNSIGNED NOT NULL DEFAULT 60,
    `live_by` INT NULL DEFAULT NULL,
    `live_at` DATETIME NULL DEFAULT NULL,
    `updated_by` INT NULL DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`fk_branchID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='M11 settings per branch (M11-Q10). The row is also the lock for depreciation runs.';

CREATE TABLE IF NOT EXISTS `uni_ast_category_rules` (
    `category_id` INT UNSIGNED NOT NULL,
    `fk_branchID` INT NOT NULL,
    `threshold` DECIMAL(14,2) NOT NULL DEFAULT 0.00 COMMENT 'Unit cost below this = low-value asset, depreciated in full in its first run',
    `method` ENUM('slm','wdv') NOT NULL,
    `life_years` DECIMAL(5,2) NULL DEFAULT NULL COMMENT 'Straight line',
    `rate_pct` DECIMAL(6,2) NULL DEFAULT NULL COMMENT 'Written-down value, % a year',
    `residual_pct` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `cost_role` VARCHAR(40) NOT NULL DEFAULT 'asset_cost',
    `accdep_role` VARCHAR(40) NOT NULL DEFAULT 'accumulated_depreciation',
    `expense_role` VARCHAR(40) NOT NULL DEFAULT 'depreciation_expense',
    `updated_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`category_id`),
    KEY `idx_uacr_branch` (`fk_branchID`),
    CONSTRAINT `fk_uacr_category` FOREIGN KEY (`category_id`) REFERENCES `asset_categories` (`id`) ON DELETE CASCADE,
    CONSTRAINT `chk_uacr_method` CHECK ((`method` = 'slm' AND `life_years` IS NOT NULL AND `life_years` > 0) OR (`method` = 'wdv' AND `rate_pct` IS NOT NULL AND `rate_pct` > 0 AND `rate_pct` <= 100)),
    CONSTRAINT `chk_uacr_amounts` CHECK (`threshold` >= 0 AND `residual_pct` >= 0 AND `residual_pct` < 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Capitalisation rule per asset category (M11-Q2).';

CREATE TABLE IF NOT EXISTS `uni_ast_receipt_queue` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `receipt_line_id` INT UNSIGNED NOT NULL,
    `order_line_id` INT UNSIGNED NOT NULL,
    `accepted_on` DATE NOT NULL,
    `quantity` INT UNSIGNED NOT NULL,
    `registered` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uarq_line` (`receipt_line_id`),
    KEY `idx_uarq_branch` (`fk_branchID`, `registered`),
    KEY `idx_uarq_order_line` (`order_line_id`),
    CONSTRAINT `fk_uarq_receipt_line` FOREIGN KEY (`receipt_line_id`) REFERENCES `proc_receipt_lines` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uarq_order_line` FOREIGN KEY (`order_line_id`) REFERENCES `proc_order_lines` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uarq_qty` CHECK (`quantity` > 0 AND `registered` <= `quantity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Capital lines of accepted GRNs waiting to be registered as assets (M11-Q3).';

CREATE TABLE IF NOT EXISTS `uni_ast_profiles` (
    `asset_id` INT UNSIGNED NOT NULL,
    `fk_branchID` INT NOT NULL,
    `source` ENUM('grn','opening','takeover','donation') NOT NULL,
    `status` ENUM('awaiting_invoice','in_use','condemned','disposed') NOT NULL,
    `acquired_on` DATE NOT NULL COMMENT 'GRN acceptance, donation date, or put-to-use date of an opening asset',
    `put_to_use_date` DATE NOT NULL,
    `cost` DECIMAL(14,2) NOT NULL,
    `cost_fixed` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '0 = provisional order cost until the invoice is approved',
    `low_value` TINYINT(1) NOT NULL DEFAULT 0,
    `method` ENUM('slm','wdv') NOT NULL,
    `life_years` DECIMAL(5,2) NULL DEFAULT NULL,
    `rate_pct` DECIMAL(6,2) NULL DEFAULT NULL,
    `residual_value` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    `opening_depreciation` DECIMAL(14,2) NOT NULL DEFAULT 0.00 COMMENT 'Depreciation before M11 (opening / taken-over assets)',
    `accumulated_depreciation` DECIMAL(14,2) NOT NULL DEFAULT 0.00 COMMENT 'Opening + every posted M11 depreciation line',
    `depreciated_to` DATE NULL DEFAULT NULL,
    `org_unit_id` INT UNSIGNED NOT NULL,
    `cost_centre_id` INT UNSIGNED NULL DEFAULT NULL,
    `fund_id` INT UNSIGNED NULL DEFAULT NULL,
    `budget_head_id` INT UNSIGNED NULL DEFAULT NULL,
    `project_id` INT UNSIGNED NULL DEFAULT NULL,
    `custodian_staff_id` INT NULL DEFAULT NULL,
    `receipt_line_id` INT UNSIGNED NULL DEFAULT NULL,
    `order_line_id` INT UNSIGNED NULL DEFAULT NULL,
    `donor_name` VARCHAR(200) NULL DEFAULT NULL,
    `donation_posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `dead_stock_page` VARCHAR(40) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`asset_id`),
    KEY `idx_uap_branch` (`fk_branchID`, `status`),
    KEY `idx_uap_unit` (`org_unit_id`),
    KEY `idx_uap_cc` (`cost_centre_id`),
    KEY `idx_uap_fund` (`fund_id`),
    KEY `idx_uap_head` (`budget_head_id`),
    KEY `idx_uap_project` (`project_id`),
    KEY `idx_uap_custodian` (`custodian_staff_id`),
    KEY `idx_uap_receipt_line` (`receipt_line_id`),
    KEY `idx_uap_order_line` (`order_line_id`),
    KEY `idx_uap_donation` (`donation_posting_id`),
    CONSTRAINT `fk_uap_asset` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uap_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uap_cc` FOREIGN KEY (`cost_centre_id`) REFERENCES `uni_fin_cost_centres` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uap_fund` FOREIGN KEY (`fund_id`) REFERENCES `uni_fin_funds` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uap_head` FOREIGN KEY (`budget_head_id`) REFERENCES `uni_fin_budget_heads` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uap_project` FOREIGN KEY (`project_id`) REFERENCES `uni_fin_projects` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uap_custodian` FOREIGN KEY (`custodian_staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uap_receipt_line` FOREIGN KEY (`receipt_line_id`) REFERENCES `proc_receipt_lines` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uap_order_line` FOREIGN KEY (`order_line_id`) REFERENCES `proc_order_lines` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uap_donation` FOREIGN KEY (`donation_posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uap_method` CHECK ((`method` = 'slm' AND `life_years` IS NOT NULL AND `life_years` > 0) OR (`method` = 'wdv' AND `rate_pct` IS NOT NULL AND `rate_pct` > 0 AND `rate_pct` <= 100)),
    CONSTRAINT `chk_uap_amounts` CHECK (`cost` >= 0 AND `residual_value` >= 0 AND `opening_depreciation` >= 0 AND `accumulated_depreciation` >= 0
        AND `accumulated_depreciation` <= `cost`),
    CONSTRAINT `chk_uap_dates` CHECK (`put_to_use_date` >= `acquired_on` OR `source` IN ('opening','takeover'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='University record of an asset, 1:1 with assets (M11-Q1, Q3, Q4, Q6).';

CREATE TABLE IF NOT EXISTS `uni_ast_movements` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `asset_id` INT UNSIGNED NOT NULL,
    `move_date` DATE NOT NULL,
    `from_org_unit_id` INT UNSIGNED NOT NULL,
    `to_org_unit_id` INT UNSIGNED NOT NULL,
    `from_fund_id` INT UNSIGNED NULL DEFAULT NULL,
    `to_fund_id` INT UNSIGNED NULL DEFAULT NULL,
    `from_project_id` INT UNSIGNED NULL DEFAULT NULL,
    `to_project_id` INT UNSIGNED NULL DEFAULT NULL,
    `from_cost_centre_id` INT UNSIGNED NULL DEFAULT NULL,
    `to_cost_centre_id` INT UNSIGNED NULL DEFAULT NULL,
    `from_budget_head_id` INT UNSIGNED NULL DEFAULT NULL,
    `to_budget_head_id` INT UNSIGNED NULL DEFAULT NULL,
    `from_location_id` INT UNSIGNED NULL DEFAULT NULL,
    `to_location_id` INT UNSIGNED NULL DEFAULT NULL,
    `from_custodian_id` INT NULL DEFAULT NULL,
    `to_custodian_id` INT NULL DEFAULT NULL,
    `reason` VARCHAR(500) NOT NULL,
    `status` ENUM('pending','accepted','rejected','cancelled') NOT NULL DEFAULT 'pending',
    `asset_transfer_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Row written into the existing asset_transfers history',
    `requested_by` INT NOT NULL,
    `decided_by` INT NULL DEFAULT NULL,
    `decided_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_uam_asset` (`asset_id`, `status`, `move_date`),
    KEY `idx_uam_branch` (`fk_branchID`, `status`),
    KEY `idx_uam_from_unit` (`from_org_unit_id`),
    KEY `idx_uam_to_unit` (`to_org_unit_id`),
    KEY `idx_uam_from_fund` (`from_fund_id`),
    KEY `idx_uam_to_fund` (`to_fund_id`),
    KEY `idx_uam_from_project` (`from_project_id`),
    KEY `idx_uam_to_project` (`to_project_id`),
    KEY `idx_uam_from_cc` (`from_cost_centre_id`),
    KEY `idx_uam_to_cc` (`to_cost_centre_id`),
    KEY `idx_uam_from_head` (`from_budget_head_id`),
    KEY `idx_uam_to_head` (`to_budget_head_id`),
    KEY `idx_uam_from_loc` (`from_location_id`),
    KEY `idx_uam_to_loc` (`to_location_id`),
    KEY `idx_uam_from_cust` (`from_custodian_id`),
    KEY `idx_uam_to_cust` (`to_custodian_id`),
    KEY `idx_uam_transfer` (`asset_transfer_id`),
    CONSTRAINT `fk_uam_asset` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uam_from_unit` FOREIGN KEY (`from_org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uam_to_unit` FOREIGN KEY (`to_org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uam_from_fund` FOREIGN KEY (`from_fund_id`) REFERENCES `uni_fin_funds` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uam_to_fund` FOREIGN KEY (`to_fund_id`) REFERENCES `uni_fin_funds` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uam_from_project` FOREIGN KEY (`from_project_id`) REFERENCES `uni_fin_projects` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uam_to_project` FOREIGN KEY (`to_project_id`) REFERENCES `uni_fin_projects` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uam_from_cc` FOREIGN KEY (`from_cost_centre_id`) REFERENCES `uni_fin_cost_centres` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uam_to_cc` FOREIGN KEY (`to_cost_centre_id`) REFERENCES `uni_fin_cost_centres` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uam_from_head` FOREIGN KEY (`from_budget_head_id`) REFERENCES `uni_fin_budget_heads` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uam_to_head` FOREIGN KEY (`to_budget_head_id`) REFERENCES `uni_fin_budget_heads` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uam_from_loc` FOREIGN KEY (`from_location_id`) REFERENCES `asset_locations` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uam_to_loc` FOREIGN KEY (`to_location_id`) REFERENCES `asset_locations` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uam_from_cust` FOREIGN KEY (`from_custodian_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uam_to_cust` FOREIGN KEY (`to_custodian_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uam_transfer` FOREIGN KEY (`asset_transfer_id`) REFERENCES `asset_transfers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Moves of an asset between units, funds, projects, locations and custodians (M11-Q4).';

CREATE TABLE IF NOT EXISTS `uni_ast_dep_runs` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `run_no` VARCHAR(40) NOT NULL,
    `up_to` DATE NOT NULL,
    `year_id` INT UNSIGNED NOT NULL,
    `status` ENUM('draft','posted','reversed','discarded') NOT NULL DEFAULT 'draft',
    `total` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    `assets_charged` INT UNSIGNED NOT NULL DEFAULT 0,
    `assets_skipped` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Awaiting invoice',
    `posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `reversal_posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `live_up_to` DATE GENERATED ALWAYS AS (IF(`status` IN ('draft','posted'), `up_to`, NULL)) STORED,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `posted_by` INT NULL DEFAULT NULL,
    `posted_at` DATETIME NULL DEFAULT NULL,
    `reversed_by` INT NULL DEFAULT NULL,
    `reversed_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uadr_no` (`fk_branchID`, `run_no`),
    UNIQUE KEY `uk_uadr_live` (`fk_branchID`, `live_up_to`),
    KEY `idx_uadr_status` (`fk_branchID`, `status`, `up_to`),
    KEY `idx_uadr_year` (`year_id`),
    KEY `idx_uadr_posting` (`posting_id`),
    KEY `idx_uadr_reversal` (`reversal_posting_id`),
    CONSTRAINT `fk_uadr_year` FOREIGN KEY (`year_id`) REFERENCES `uni_fin_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uadr_posting` FOREIGN KEY (`posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uadr_reversal` FOREIGN KEY (`reversal_posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Depreciation runs up to a date, one journal each (M11-Q5).';

CREATE TABLE IF NOT EXISTS `uni_ast_condemnations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `condemn_no` VARCHAR(40) NOT NULL,
    `org_unit_id` INT UNSIGNED NOT NULL,
    `reason` VARCHAR(1000) NOT NULL,
    `status` ENUM('draft','pending','returned','approved','rejected','cancelled') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `submitted_at` DATETIME NULL DEFAULT NULL,
    `decided_at` DATETIME NULL DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uacn_no` (`fk_branchID`, `condemn_no`),
    KEY `idx_uacn_status` (`fk_branchID`, `status`),
    KEY `idx_uacn_unit` (`org_unit_id`),
    KEY `idx_uacn_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_uacn_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uacn_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Condemnation proposals, approved through M4 uni_ast_condemnation (M11-Q8).';

CREATE TABLE IF NOT EXISTS `uni_ast_condemnation_items` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `condemnation_id` INT UNSIGNED NOT NULL,
    `asset_id` INT UNSIGNED NOT NULL,
    `ground` ENUM('beyond_repair','obsolete','lost','life_over','other') NOT NULL,
    `recommendation` ENUM('condemn','repair','retain') NULL DEFAULT NULL,
    `estimated_value` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uaci_asset` (`condemnation_id`, `asset_id`),
    KEY `idx_uaci_asset` (`asset_id`),
    CONSTRAINT `fk_uaci_condemnation` FOREIGN KEY (`condemnation_id`) REFERENCES `uni_ast_condemnations` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_uaci_asset` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uaci_value` CHECK (`estimated_value` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Assets on a condemnation proposal with the committee recommendation.';

CREATE TABLE IF NOT EXISTS `uni_ast_condemnation_members` (
    `condemnation_id` INT UNSIGNED NOT NULL,
    `staff_id` INT NOT NULL,
    `signed_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`condemnation_id`, `staff_id`),
    KEY `idx_uacm_staff` (`staff_id`),
    CONSTRAINT `fk_uacm_condemnation` FOREIGN KEY (`condemnation_id`) REFERENCES `uni_ast_condemnations` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_uacm_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Condemnation committee members and their signatures.';

CREATE TABLE IF NOT EXISTS `uni_ast_auctions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `auction_no` VARCHAR(40) NOT NULL,
    `auction_date` DATE NOT NULL,
    `venue` VARCHAR(255) NULL DEFAULT NULL,
    `remarks` VARCHAR(1000) NULL DEFAULT NULL,
    `status` ENUM('draft','pending','returned','approved','rejected','completed','cancelled') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uaa_no` (`fk_branchID`, `auction_no`),
    KEY `idx_uaa_status` (`fk_branchID`, `status`),
    KEY `idx_uaa_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_uaa_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Auctions of condemned assets; award approved through M4 uni_ast_auction (M11-Q9).';

CREATE TABLE IF NOT EXISTS `uni_ast_auction_lots` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `auction_id` INT UNSIGNED NOT NULL,
    `lot_no` SMALLINT UNSIGNED NOT NULL,
    `description` VARCHAR(500) NOT NULL,
    `reserve_price` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    `status` ENUM('open','awarded','unsold','disposed') NOT NULL DEFAULT 'open',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uaal_no` (`auction_id`, `lot_no`),
    CONSTRAINT `fk_uaal_auction` FOREIGN KEY (`auction_id`) REFERENCES `uni_ast_auctions` (`id`) ON DELETE CASCADE,
    CONSTRAINT `chk_uaal_reserve` CHECK (`reserve_price` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Auction lots with reserve price.';

CREATE TABLE IF NOT EXISTS `uni_ast_auction_lot_assets` (
    `lot_id` INT UNSIGNED NOT NULL,
    `asset_id` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`lot_id`, `asset_id`),
    KEY `idx_uaala_asset` (`asset_id`),
    CONSTRAINT `fk_uaala_lot` FOREIGN KEY (`lot_id`) REFERENCES `uni_ast_auction_lots` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_uaala_asset` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Condemned assets in an auction lot.';

CREATE TABLE IF NOT EXISTS `uni_ast_auction_bidders` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `auction_id` INT UNSIGNED NOT NULL,
    `vendor_id` INT NULL DEFAULT NULL,
    `bidder_name` VARCHAR(200) NOT NULL,
    `emd_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    `emd_reference` VARCHAR(100) NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uaab_name` (`auction_id`, `bidder_name`),
    KEY `idx_uaab_vendor` (`vendor_id`),
    CONSTRAINT `fk_uaab_auction` FOREIGN KEY (`auction_id`) REFERENCES `uni_ast_auctions` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_uaab_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendor` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uaab_emd` CHECK (`emd_amount` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Registered bidders with EMD.';

CREATE TABLE IF NOT EXISTS `uni_ast_auction_bids` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `lot_id` INT UNSIGNED NOT NULL,
    `bidder_id` INT UNSIGNED NOT NULL,
    `amount` DECIMAL(14,2) NOT NULL,
    `is_awarded` TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uaabd_lot_bidder` (`lot_id`, `bidder_id`),
    KEY `idx_uaabd_bidder` (`bidder_id`),
    CONSTRAINT `fk_uaabd_lot` FOREIGN KEY (`lot_id`) REFERENCES `uni_ast_auction_lots` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_uaabd_bidder` FOREIGN KEY (`bidder_id`) REFERENCES `uni_ast_auction_bidders` (`id`) ON DELETE CASCADE,
    CONSTRAINT `chk_uaabd_amount` CHECK (`amount` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Highest bid per bidder and lot; the awarded one is flagged.';

CREATE TABLE IF NOT EXISTS `uni_ast_disposals` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `disposal_no` VARCHAR(40) NOT NULL,
    `disposal_kind` ENUM('auction','sale','write_off') NOT NULL,
    `reason` ENUM('damaged','expired','obsolete','sold','lost','scrapped','other') NOT NULL,
    `disposal_date` DATE NOT NULL,
    `lot_id` INT UNSIGNED NULL DEFAULT NULL,
    `buyer_vendor_id` INT NULL DEFAULT NULL,
    `buyer_name` VARCHAR(200) NULL DEFAULT NULL,
    `proceeds` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `posting_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uad_no` (`fk_branchID`, `disposal_no`),
    UNIQUE KEY `uk_uad_lot` (`lot_id`),
    KEY `idx_uad_date` (`fk_branchID`, `disposal_date`),
    KEY `idx_uad_vendor` (`buyer_vendor_id`),
    KEY `idx_uad_posting` (`posting_id`),
    CONSTRAINT `fk_uad_lot` FOREIGN KEY (`lot_id`) REFERENCES `uni_ast_auction_lots` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uad_vendor` FOREIGN KEY (`buyer_vendor_id`) REFERENCES `vendor` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uad_posting` FOREIGN KEY (`posting_id`) REFERENCES `uni_fin_postings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uad_proceeds` CHECK (`proceeds` >= 0 AND (`disposal_kind` <> 'write_off' OR `reason` <> 'sold'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Disposal documents (auction lot, sale or write-off), one journal each (M11-Q9).';

CREATE TABLE IF NOT EXISTS `uni_ast_disposal_lines` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `disposal_id` INT UNSIGNED NOT NULL,
    `asset_id` INT UNSIGNED NOT NULL,
    `cost` DECIMAL(14,2) NOT NULL,
    `accumulated_depreciation` DECIMAL(14,2) NOT NULL COMMENT 'After the depreciation up to the disposal date',
    `book_value` DECIMAL(14,2) NOT NULL,
    `proceeds` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    `gain_loss` DECIMAL(14,2) NOT NULL COMMENT 'Proceeds - book value',
    `asset_disposal_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Row written into the existing asset_disposals',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uadl_asset` (`asset_id`),
    KEY `idx_uadl_disposal` (`disposal_id`),
    KEY `idx_uadl_old` (`asset_disposal_id`),
    CONSTRAINT `fk_uadl_disposal` FOREIGN KEY (`disposal_id`) REFERENCES `uni_ast_disposals` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uadl_asset` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uadl_old` FOREIGN KEY (`asset_disposal_id`) REFERENCES `asset_disposals` (`id`) ON DELETE SET NULL,
    CONSTRAINT `chk_uadl_amounts` CHECK (`cost` >= 0 AND `accumulated_depreciation` >= 0 AND `book_value` = `cost` - `accumulated_depreciation`
        AND `proceeds` >= 0 AND `gain_loss` = `proceeds` - `book_value`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='One row per disposed asset: cost, depreciation, book value, proceeds share, gain or loss.';

CREATE TABLE IF NOT EXISTS `uni_ast_dep_lines` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `run_id` INT UNSIGNED NULL DEFAULT NULL,
    `disposal_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Depreciation up to the disposal date, posted with the disposal',
    `asset_id` INT UNSIGNED NOT NULL,
    `from_date` DATE NOT NULL,
    `to_date` DATE NOT NULL,
    `days` SMALLINT UNSIGNED NOT NULL,
    `base_amount` DECIMAL(14,2) NOT NULL COMMENT 'Cost - residual (straight line) or book value at the start of the year (WDV)',
    `amount` DECIMAL(14,2) NOT NULL,
    `org_unit_id` INT UNSIGNED NOT NULL,
    `cost_centre_id` INT UNSIGNED NULL DEFAULT NULL,
    `fund_id` INT UNSIGNED NULL DEFAULT NULL,
    `budget_head_id` INT UNSIGNED NULL DEFAULT NULL,
    `project_id` INT UNSIGNED NULL DEFAULT NULL,
    `expense_role` VARCHAR(40) NOT NULL,
    `accdep_role` VARCHAR(40) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uadl_run_slice` (`run_id`, `asset_id`, `from_date`),
    UNIQUE KEY `uk_uadl_disposal_slice` (`disposal_id`, `asset_id`, `from_date`),
    KEY `idx_uadln_asset` (`asset_id`, `to_date`),
    KEY `idx_uadln_unit` (`org_unit_id`),
    KEY `idx_uadln_cc` (`cost_centre_id`),
    KEY `idx_uadln_fund` (`fund_id`),
    KEY `idx_uadln_head` (`budget_head_id`),
    KEY `idx_uadln_project` (`project_id`),
    CONSTRAINT `fk_uadln_run` FOREIGN KEY (`run_id`) REFERENCES `uni_ast_dep_runs` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_uadln_disposal` FOREIGN KEY (`disposal_id`) REFERENCES `uni_ast_disposals` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uadln_asset` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uadln_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uadln_cc` FOREIGN KEY (`cost_centre_id`) REFERENCES `uni_fin_cost_centres` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uadln_fund` FOREIGN KEY (`fund_id`) REFERENCES `uni_fin_funds` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uadln_head` FOREIGN KEY (`budget_head_id`) REFERENCES `uni_fin_budget_heads` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uadln_project` FOREIGN KEY (`project_id`) REFERENCES `uni_fin_projects` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uadln_owner` CHECK ((`run_id` IS NULL) <> (`disposal_id` IS NULL)),
    CONSTRAINT `chk_uadln_amounts` CHECK (`to_date` >= `from_date` AND `amount` > 0 AND `base_amount` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Depreciation per asset and slice (split at year ends and moves), of a run or of a disposal (M11-Q5).';

CREATE TABLE IF NOT EXISTS `uni_ast_contracts` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `contract_kind` ENUM('warranty','amc','insurance') NOT NULL,
    `vendor_id` INT NULL DEFAULT NULL,
    `party_name` VARCHAR(200) NOT NULL COMMENT 'Vendor or insurer name as on the document',
    `reference_no` VARCHAR(100) NULL DEFAULT NULL,
    `start_date` DATE NOT NULL,
    `end_date` DATE NOT NULL,
    `amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00 COMMENT 'Premium or AMC charge',
    `sum_insured` DECIMAL(14,2) NULL DEFAULT NULL,
    `visits_per_year` TINYINT UNSIGNED NULL DEFAULT NULL,
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `status` ENUM('active','cancelled') NOT NULL DEFAULT 'active',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_uact_branch` (`fk_branchID`, `contract_kind`, `status`, `end_date`),
    KEY `idx_uact_vendor` (`vendor_id`),
    CONSTRAINT `fk_uact_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendor` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uact_dates` CHECK (`end_date` >= `start_date` AND `amount` >= 0 AND (`sum_insured` IS NULL OR `sum_insured` >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Warranty, AMC and insurance contracts (M11-Q7).';

CREATE TABLE IF NOT EXISTS `uni_ast_contract_assets` (
    `contract_id` INT UNSIGNED NOT NULL,
    `asset_id` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`contract_id`, `asset_id`),
    KEY `idx_uaca_asset` (`asset_id`),
    CONSTRAINT `fk_uaca_contract` FOREIGN KEY (`contract_id`) REFERENCES `uni_ast_contracts` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_uaca_asset` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Assets covered by a contract.';

CREATE TABLE IF NOT EXISTS `uni_ast_claims` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `contract_id` INT UNSIGNED NOT NULL,
    `asset_id` INT UNSIGNED NOT NULL,
    `claim_date` DATE NOT NULL,
    `cause` VARCHAR(500) NOT NULL,
    `amount_claimed` DECIMAL(14,2) NOT NULL,
    `amount_settled` DECIMAL(14,2) NULL DEFAULT NULL,
    `settled_on` DATE NULL DEFAULT NULL,
    `status` ENUM('open','settled','rejected','withdrawn') NOT NULL DEFAULT 'open',
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_uacl_branch` (`fk_branchID`, `status`),
    KEY `idx_uacl_contract` (`contract_id`),
    KEY `idx_uacl_asset` (`asset_id`),
    CONSTRAINT `fk_uacl_contract` FOREIGN KEY (`contract_id`) REFERENCES `uni_ast_contracts` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uacl_asset` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uacl_amounts` CHECK (`amount_claimed` > 0 AND (`amount_settled` IS NULL OR `amount_settled` >= 0)
        AND (`status` <> 'settled' OR (`amount_settled` IS NOT NULL AND `settled_on` IS NOT NULL)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Insurance claims per asset (M11-Q7).';

CREATE TABLE IF NOT EXISTS `uni_ast_events` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `asset_id` INT UNSIGNED NOT NULL,
    `event` ENUM('registered','opening','taken_over','donated','cost_fixed','moved','depreciated','depreciation_reversed','condemned','condemnation_lifted','disposed','updated') NOT NULL,
    `event_date` DATE NOT NULL,
    `details` JSON NULL,
    `actor_id` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_uae_asset` (`asset_id`, `id`),
    KEY `idx_uae_branch` (`fk_branchID`, `event`),
    CONSTRAINT `fk_uae_asset` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Append-only life events of an asset (M11-Q10); triggers block UPDATE and DELETE.';

DROP TRIGGER IF EXISTS `trg_uae_no_update`;
CREATE TRIGGER `trg_uae_no_update` BEFORE UPDATE ON `uni_ast_events` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_ast_events is append-only: rows cannot be changed';
DROP TRIGGER IF EXISTS `trg_uae_no_delete`;
CREATE TRIGGER `trg_uae_no_delete` BEFORE DELETE ON `uni_ast_events` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_ast_events is append-only: rows cannot be deleted';

-- @down
DROP TABLE IF EXISTS `uni_ast_events`;
DROP TABLE IF EXISTS `uni_ast_claims`;
DROP TABLE IF EXISTS `uni_ast_contract_assets`;
DROP TABLE IF EXISTS `uni_ast_contracts`;
DROP TABLE IF EXISTS `uni_ast_dep_lines`;
DROP TABLE IF EXISTS `uni_ast_disposal_lines`;
DROP TABLE IF EXISTS `uni_ast_disposals`;
DROP TABLE IF EXISTS `uni_ast_auction_bids`;
DROP TABLE IF EXISTS `uni_ast_auction_bidders`;
DROP TABLE IF EXISTS `uni_ast_auction_lot_assets`;
DROP TABLE IF EXISTS `uni_ast_auction_lots`;
DROP TABLE IF EXISTS `uni_ast_auctions`;
DROP TABLE IF EXISTS `uni_ast_condemnation_members`;
DROP TABLE IF EXISTS `uni_ast_condemnation_items`;
DROP TABLE IF EXISTS `uni_ast_condemnations`;
DROP TABLE IF EXISTS `uni_ast_dep_runs`;
DROP TABLE IF EXISTS `uni_ast_movements`;
DROP TABLE IF EXISTS `uni_ast_profiles`;
DROP TABLE IF EXISTS `uni_ast_receipt_queue`;
DROP TABLE IF EXISTS `uni_ast_category_rules`;
DROP TABLE IF EXISTS `uni_ast_settings`;
DELETE IGNORE FROM `uni_positions` WHERE `code` = 'asset_officer';
