-- ===========================================================
-- Store: Stock Return module (take back consumables/assets
-- that were handed out through Stock Issue).
-- Requires database/store_stock_issue_module.sql to have been
-- run first. Run once per tenant school_* database that has
-- the Stock Issue tables (and against the new-school template,
-- rawdatabase). Not auto-applied by this codebase. Safe to
-- re-run.
--
-- Existing data is untouched:
--   * stock_issue_items gets 1 ADDITIVE column,
--     returned_quantity, defaulting to 0 (nothing returned).
--   * Two NEW tables: stock_return, stock_return_items.
-- Stock movement reuses the existing stock_transactions table
-- (type = 'IN', reference_no = return no), so the existing
-- stock ledger report keeps working unchanged.
-- ===========================================================

-- ---------------------------------------------------------
-- 1. stock_issue_items: running total of what came back
--    (MySQL 8.0 has no ADD COLUMN IF NOT EXISTS, hence the
--    information_schema guard.)
-- ---------------------------------------------------------

SET @ddl := (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE stock_issue_items ADD COLUMN returned_quantity INT NOT NULL DEFAULT 0 COMMENT ''Sum of stock_return_items.quantity for this line'' AFTER quantity',
    'SELECT 1')
    FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'stock_issue_items' AND column_name = 'returned_quantity');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------
-- 2. stock_return (header). One return is against one issue;
--    an issue can have many (partial) returns.
-- ---------------------------------------------------------

CREATE TABLE IF NOT EXISTS stock_return (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,
    academy_session_id INT NOT NULL,

    return_no VARCHAR(30) NOT NULL,
    return_date DATE NOT NULL,

    stock_issue_id INT UNSIGNED NOT NULL,
    issue_no VARCHAR(30) NOT NULL COMMENT 'Snapshot of stock_issue.issue_no',

    return_from_type VARCHAR(30) NOT NULL COMMENT 'Copied from stock_issue.issue_to_type',
    return_from_id INT NOT NULL,
    return_from_name VARCHAR(200) NULL,

    notes VARCHAR(500) NULL,

    total_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'All lines at issue cost',
    expense_reversed DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Consumable lines only = voucher amount',
    voucher_id BIGINT UNSIGNED NULL,

    status ENUM('returned', 'cancelled') NOT NULL DEFAULT 'returned',

    created_by INT NOT NULL,
    created_by_role VARCHAR(30) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_branch_return_no (fk_branchID, return_no),
    KEY idx_branch_date (fk_branchID, return_date),
    KEY idx_issue (stock_issue_id),
    KEY idx_return_from (return_from_type, return_from_id),
    KEY idx_voucher (voucher_id),

    CONSTRAINT fk_stock_return_issue
        FOREIGN KEY (stock_issue_id) REFERENCES stock_issue (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------
-- 3. stock_return_items (lines)
-- ---------------------------------------------------------

CREATE TABLE IF NOT EXISTS stock_return_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,

    stock_return_id INT UNSIGNED NOT NULL,
    stock_issue_item_id INT UNSIGNED NOT NULL,
    fk_branchID INT NOT NULL,

    product_id INT NOT NULL,
    product_name VARCHAR(100) NULL,
    item_type VARCHAR(20) NOT NULL,
    unit_name VARCHAR(100) NULL,

    quantity INT NOT NULL,
    cost_price DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Cost on the original issue line',
    total_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,

    expense_ledger_id BIGINT UNSIGNED NULL COMMENT 'Set for consumable lines only',
    inventory_ledger_id BIGINT UNSIGNED NULL COMMENT 'Set for consumable lines only',

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    KEY idx_return (stock_return_id),
    KEY idx_issue_item (stock_issue_item_id),
    KEY idx_branch_product (fk_branchID, product_id),

    CONSTRAINT fk_stock_return_items_return
        FOREIGN KEY (stock_return_id) REFERENCES stock_return (id),
    CONSTRAINT fk_stock_return_items_issue_item
        FOREIGN KEY (stock_issue_item_id) REFERENCES stock_issue_items (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
