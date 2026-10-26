-- ===========================================================
-- Asset Management module (categories, types, locations, asset
-- master, purchase, allocation, transfer, maintenance,
-- depreciation, audit, disposal, documents, history).
-- Run once per tenant school_* database (and against the
-- new-school provisioning template). Not auto-applied by this
-- codebase - no CI migrations system exists here.
--
-- This module reuses existing tables where they already cover the
-- need: vendor (vendor_id columns), department (department_id
-- columns), staff (staff_id columns), students (student_id
-- columns), academy_years (financial_year_id columns), and the
-- accounting module's account_ledgers/account_vouchers via
-- AssetAccountingService/AccountingService. No existing table is
-- altered by this file - only new tables, plus additive seed rows
-- into account_ledgers for the new Fixed Assets / Accumulated
-- Depreciation / Depreciation Expense / Input Tax Credit ledgers.
-- ===========================================================

-- ---------------------------------------------------------
-- 1. asset_categories
-- ---------------------------------------------------------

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

-- ---------------------------------------------------------
-- 2. asset_types
-- ---------------------------------------------------------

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

-- ---------------------------------------------------------
-- 3. asset_locations
-- ---------------------------------------------------------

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

-- ---------------------------------------------------------
-- 4. asset_purchases (header) - created before assets so that
-- assets.purchase_item_id can reference asset_purchase_items.
-- ---------------------------------------------------------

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

-- ---------------------------------------------------------
-- 5. asset_purchase_items
-- ---------------------------------------------------------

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

-- ---------------------------------------------------------
-- 6. assets (master registry)
-- ---------------------------------------------------------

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

-- ---------------------------------------------------------
-- 7. asset_allocations - full allocation/return history, one
-- active row per asset at a time (enforced in AssetAllocationService,
-- not by a DB constraint, since "active" is a value not a key).
-- ---------------------------------------------------------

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

-- ---------------------------------------------------------
-- 8. asset_transfers
-- ---------------------------------------------------------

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

-- ---------------------------------------------------------
-- 9. asset_maintenance
-- ---------------------------------------------------------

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

-- ---------------------------------------------------------
-- 10. asset_depreciation - one row per asset per financial year.
-- ---------------------------------------------------------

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

-- ---------------------------------------------------------
-- 11. asset_audits (audit session header)
-- ---------------------------------------------------------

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

-- ---------------------------------------------------------
-- 12. asset_audit_items
-- ---------------------------------------------------------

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

-- ---------------------------------------------------------
-- 13. asset_disposals - one row per asset, asset can only be
-- disposed once.
-- ---------------------------------------------------------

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

-- ---------------------------------------------------------
-- 14. asset_documents
-- ---------------------------------------------------------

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

-- ---------------------------------------------------------
-- 15. asset_history - append-only lifecycle log per asset.
-- ---------------------------------------------------------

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

-- ---------------------------------------------------------
-- 16. Accounting ledger seed rows (additive only - INSERT, no
-- ALTER of account_groups/account_ledgers). Reuses existing
-- "Fixed Assets" group (id=2), "Indirect Expense" group (id=8) and
-- "Current Assets" group (id=1). Idempotent: only inserts a ledger
-- if one with that code does not already exist for the branch.
-- branch_id defaults to 1, matching the existing seed_data.sql
-- convention for system ledgers.
-- ---------------------------------------------------------

INSERT INTO account_ledgers (group_id, name, code, opening_balance, opening_balance_type, is_system, branch_id, status)
SELECT 2, 'Fixed Assets', 'AST-FIXED', 0.00, 'Dr', 1, 1, 'active'
WHERE NOT EXISTS (SELECT 1 FROM account_ledgers WHERE code = 'AST-FIXED');

INSERT INTO account_ledgers (group_id, name, code, opening_balance, opening_balance_type, is_system, branch_id, status)
SELECT 2, 'Accumulated Depreciation', 'AST-ACCDEP', 0.00, 'Cr', 1, 1, 'active'
WHERE NOT EXISTS (SELECT 1 FROM account_ledgers WHERE code = 'AST-ACCDEP');

INSERT INTO account_ledgers (group_id, name, code, opening_balance, opening_balance_type, is_system, branch_id, status)
SELECT 8, 'Depreciation Expense', 'EXP-DEPR', 0.00, 'Dr', 1, 1, 'active'
WHERE NOT EXISTS (SELECT 1 FROM account_ledgers WHERE code = 'EXP-DEPR');

INSERT INTO account_ledgers (group_id, name, code, opening_balance, opening_balance_type, is_system, branch_id, status)
SELECT 1, 'Input Tax Credit (Assets)', 'ITC-AST', 0.00, 'Dr', 1, 1, 'active'
WHERE NOT EXISTS (SELECT 1 FROM account_ledgers WHERE code = 'ITC-AST');
