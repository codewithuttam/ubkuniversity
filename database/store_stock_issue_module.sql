-- ===========================================================
-- Store: Stock Issue module (issue consumables/assets to staff
-- or departments without payment).
-- Run once per tenant school_* database (and against the
-- new-school provisioning template, rawdatabase). Not
-- auto-applied by this codebase - no CI migrations system
-- exists here. Safe to re-run.
--
-- Existing data is untouched:
--   * product gets 4 ADDITIVE columns. item_type defaults to
--     'saleable', so every existing product keeps behaving
--     exactly as today (Student Sale is unaware of these).
--   * Two NEW tables: stock_issue, stock_issue_items.
--   * account_ledgers gets additive seed rows only (same
--     INSERT ... WHERE NOT EXISTS pattern as the Asset and
--     Hostel modules).
-- Stock movement reuses the existing stock_transactions table
-- (type = 'OUT', reference_no = issue no), so the existing
-- stock ledger report keeps working unchanged.
-- ===========================================================

-- ---------------------------------------------------------
-- 1. product: classification + cost + ledger mapping
--    (MySQL 8.0 has no ADD COLUMN IF NOT EXISTS, hence the
--    information_schema guard.)
-- ---------------------------------------------------------

SET @ddl := (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE product ADD COLUMN item_type ENUM(''saleable'',''consumable'',''asset'') NOT NULL DEFAULT ''saleable'' COMMENT ''saleable=Student Sale, consumable=issued as expense, asset=issued without expense''',
    'SELECT 1')
    FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'product' AND column_name = 'item_type');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE product ADD COLUMN cost_price DECIMAL(10,2) NULL DEFAULT NULL COMMENT ''Purchase/cost price per unit; price stays the selling price''',
    'SELECT 1')
    FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'product' AND column_name = 'cost_price');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE product ADD COLUMN expense_ledger_id BIGINT UNSIGNED NULL DEFAULT NULL COMMENT ''account_ledgers.id; NULL = default EXP-STN''',
    'SELECT 1')
    FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'product' AND column_name = 'expense_ledger_id');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE product ADD COLUMN inventory_ledger_id BIGINT UNSIGNED NULL DEFAULT NULL COMMENT ''account_ledgers.id; NULL = default INV-STORE''',
    'SELECT 1')
    FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'product' AND column_name = 'inventory_ledger_id');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------
-- 2. stock_issue (header)
--    issue_to_type is a VARCHAR, not an ENUM, so new recipient
--    types (office, library, hostel, lab, ...) need no DDL.
-- ---------------------------------------------------------

CREATE TABLE IF NOT EXISTS stock_issue (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,
    academy_session_id INT NOT NULL,

    issue_no VARCHAR(30) NOT NULL,
    issue_date DATE NOT NULL,

    issue_to_type VARCHAR(30) NOT NULL,
    issue_to_id INT NOT NULL,
    issue_to_name VARCHAR(200) NULL COMMENT 'Snapshot at issue time',

    notes VARCHAR(500) NULL,

    total_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'All lines at cost',
    expense_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Consumable lines only = voucher amount',
    voucher_id BIGINT UNSIGNED NULL,

    status ENUM('issued', 'cancelled') NOT NULL DEFAULT 'issued',

    created_by INT NOT NULL,
    created_by_role VARCHAR(30) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_branch_issue_no (fk_branchID, issue_no),
    KEY idx_branch_date (fk_branchID, issue_date),
    KEY idx_issue_to (issue_to_type, issue_to_id),
    KEY idx_voucher (voucher_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------
-- 3. stock_issue_items (lines)
-- ---------------------------------------------------------

CREATE TABLE IF NOT EXISTS stock_issue_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,

    stock_issue_id INT UNSIGNED NOT NULL,
    fk_branchID INT NOT NULL,

    product_id INT NOT NULL,
    product_name VARCHAR(100) NULL COMMENT 'Snapshot at issue time',
    item_type VARCHAR(20) NOT NULL,
    unit_name VARCHAR(100) NULL,

    quantity INT NOT NULL,
    cost_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    total_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,

    expense_ledger_id BIGINT UNSIGNED NULL COMMENT 'Set for consumable lines only',
    inventory_ledger_id BIGINT UNSIGNED NULL COMMENT 'Set for consumable lines only',

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    KEY idx_issue (stock_issue_id),
    KEY idx_branch_product (fk_branchID, product_id),

    CONSTRAINT fk_stock_issue_items_issue
        FOREIGN KEY (stock_issue_id) REFERENCES stock_issue (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------
-- 4. Accounting ledger seed rows (additive only).
--    Groups are looked up by name so this does not depend on
--    group ids matching the template. EXP-STN already exists in
--    the template; it is seeded here only for tenants missing it.
-- ---------------------------------------------------------

INSERT INTO account_ledgers (group_id, name, code, opening_balance, opening_balance_type, is_system, branch_id, status)
SELECT g.id, 'Store Inventory', 'INV-STORE', 0.00, 'Dr', 1, 1, 'active'
FROM account_groups g
WHERE g.name = 'Current Assets' AND g.nature = 'asset'
  AND NOT EXISTS (SELECT 1 FROM account_ledgers WHERE code = 'INV-STORE')
ORDER BY g.id
LIMIT 1;

INSERT INTO account_ledgers (group_id, name, code, opening_balance, opening_balance_type, is_system, branch_id, status)
SELECT g.id, 'Stationery Expense', 'EXP-STN', 0.00, 'Dr', 1, 1, 'active'
FROM account_groups g
WHERE g.name = 'Administrative Expenses' AND g.nature = 'expense'
  AND NOT EXISTS (SELECT 1 FROM account_ledgers WHERE code = 'EXP-STN')
ORDER BY g.id
LIMIT 1;
