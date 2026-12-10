-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Owner approved M10-Q1..Q10 as recommended on 2026-12-09 (docs/university/E5_M10_Inventory_Stores_Design.html).
-- On approval: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline), after 20261209_018.
-- =====================================================================================================
-- @name: University inventory and stores (M10): stores and bins, item tracking, append-only stock ledger with balances, indents, issues, returns, transfers, adjustments, physical verification
-- @module: ERP
-- @type: schema
-- @risk: low
-- @release: university-1.14
-- @description: Module M10 (finance phase E5). uni_inv_stores (central / campus / department / lab, parent store, org unit, linked warehouse row) + uni_inv_store_keepers + uni_inv_bins (system bins GENERAL and IN-TRANSIT per store). uni_inv_settings: stores live, valuation method (weighted average or FIFO, locked after the first movement), negative stock, default store, expiry warning and non-moving days, blind count. uni_inv_items: per product tracking (none / batch / serial), expiry required, default budget head. uni_inv_reorder_rules per store and item. uni_inv_batches (expiry) and uni_inv_serials (current place of each unit). uni_inv_indents + uni_inv_indent_lines: a unit asks a store for items (M4 uni_inv_indent). uni_inv_documents + uni_inv_document_lines + uni_inv_line_serials: every stock document (opening, receipt from an accepted M8b GRN, issue, return, transfer with in-transit, adjustment through M4 uni_inv_adjustment, legacy sync). uni_inv_ledger: one row per movement, made append-only by triggers (under weighted average a quantity-0 revaluation row brings each bin to the new average after stock comes in). uni_inv_balances: quantity and value per bin, item and batch. uni_inv_cost_layers: FIFO layers per bin. uni_inv_counts + uni_inv_count_members + uni_inv_count_lines + uni_inv_count_serials: physical verification by a committee. product, warehouse, stock_transactions, stock_issue, stock_return and proc_receipts are NOT altered (a document line keeps the existing stock_transactions row it wrote, ON DELETE SET NULL). No accounting postings (M10-Q10). Real foreign keys everywhere; actors have no FK, as in M4.
-- @prerequisites: [{"type":"table_exists","table":"product"},{"type":"table_exists","table":"warehouse"},{"type":"table_exists","table":"stock_transactions"},{"type":"table_exists","table":"staff"},{"type":"table_exists","table":"uni_org_units"},{"type":"table_exists","table":"uni_workflow_instances"},{"type":"table_exists","table":"uni_fin_years"},{"type":"table_exists","table":"uni_fin_budget_heads"},{"type":"table_exists","table":"proc_receipts"},{"type":"table_exists","table":"proc_receipt_lines"}]
-- @verify: [{"type":"table_exists","table":"uni_inv_stores"},{"type":"table_exists","table":"uni_inv_store_keepers"},{"type":"table_exists","table":"uni_inv_bins"},{"type":"table_exists","table":"uni_inv_settings"},{"type":"table_exists","table":"uni_inv_items"},{"type":"table_exists","table":"uni_inv_reorder_rules"},{"type":"table_exists","table":"uni_inv_batches"},{"type":"table_exists","table":"uni_inv_indents"},{"type":"table_exists","table":"uni_inv_indent_lines"},{"type":"table_exists","table":"uni_inv_documents"},{"type":"table_exists","table":"uni_inv_document_lines"},{"type":"table_exists","table":"uni_inv_serials"},{"type":"table_exists","table":"uni_inv_line_serials"},{"type":"table_exists","table":"uni_inv_ledger"},{"type":"table_exists","table":"uni_inv_balances"},{"type":"table_exists","table":"uni_inv_cost_layers"},{"type":"table_exists","table":"uni_inv_counts"},{"type":"table_exists","table":"uni_inv_count_members"},{"type":"table_exists","table":"uni_inv_count_lines"},{"type":"table_exists","table":"uni_inv_count_serials"},{"type":"index_exists","table":"uni_inv_balances","index":"uk_ibal_bin_item_batch"},{"type":"trigger_exists","name":"trg_iled_no_update"},{"type":"trigger_exists","name":"trg_iled_no_delete"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"uni_inv_stores"},{"type":"table_not_exists","table":"uni_inv_store_keepers"},{"type":"table_not_exists","table":"uni_inv_bins"},{"type":"table_not_exists","table":"uni_inv_settings"},{"type":"table_not_exists","table":"uni_inv_items"},{"type":"table_not_exists","table":"uni_inv_reorder_rules"},{"type":"table_not_exists","table":"uni_inv_batches"},{"type":"table_not_exists","table":"uni_inv_indents"},{"type":"table_not_exists","table":"uni_inv_indent_lines"},{"type":"table_not_exists","table":"uni_inv_documents"},{"type":"table_not_exists","table":"uni_inv_document_lines"},{"type":"table_not_exists","table":"uni_inv_serials"},{"type":"table_not_exists","table":"uni_inv_line_serials"},{"type":"table_not_exists","table":"uni_inv_ledger"},{"type":"table_not_exists","table":"uni_inv_balances"},{"type":"table_not_exists","table":"uni_inv_cost_layers"},{"type":"table_not_exists","table":"uni_inv_counts"},{"type":"table_not_exists","table":"uni_inv_count_members"},{"type":"table_not_exists","table":"uni_inv_count_lines"},{"type":"table_not_exists","table":"uni_inv_count_serials"}]
-- @recovery: Safe to retry in full: only CREATE TABLE IF NOT EXISTS, and each trigger is dropped (IF EXISTS) before it is created; no existing table is altered. errno 150 means product / warehouse / stock_transactions / staff are not InnoDB INT ids in that tenant (checked on 2026-12-09: product and warehouse INT InnoDB in all 29 schemas), or 002 / 004 / 013 / 016 has not run. Rollback drops the twenty uni_inv_* tables (the ledger triggers go with their table); the stock_transactions rows and product quantities M10 wrote stay as they are (they are the existing store's records), linked warehouse rows stay in the warehouse list. Roll back 019 before 016.
-- @up
CREATE TABLE IF NOT EXISTS `uni_inv_stores` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `code` VARCHAR(20) NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `store_kind` ENUM('central','campus','department','lab') NOT NULL,
    `parent_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Store this one is supplied from',
    `org_unit_id` INT UNSIGNED NOT NULL COMMENT 'Owning unit (M2)',
    `warehouse_id` INT NULL DEFAULT NULL COMMENT 'Existing warehouse row made for this store, so the warehouse list shows it (M10-Q2)',
    `can_receive` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'May take goods from vendors (GRN)',
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ist_code` (`fk_branchID`, `code`),
    KEY `idx_ist_parent` (`parent_id`),
    KEY `idx_ist_unit` (`org_unit_id`),
    KEY `idx_ist_warehouse` (`warehouse_id`),
    CONSTRAINT `fk_ist_parent` FOREIGN KEY (`parent_id`) REFERENCES `uni_inv_stores` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ist_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ist_warehouse` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouse` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Stores: central, campus, department, lab (M10-Q2).';

CREATE TABLE IF NOT EXISTS `uni_inv_store_keepers` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `store_id` INT UNSIGNED NOT NULL,
    `staff_id` INT NOT NULL COMMENT 'Must hold the M3 position store_keeper',
    `from_date` DATE NOT NULL,
    `to_date` DATE NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_isk_keeper` (`store_id`, `staff_id`, `from_date`),
    KEY `idx_isk_staff` (`staff_id`),
    CONSTRAINT `fk_isk_store` FOREIGN KEY (`store_id`) REFERENCES `uni_inv_stores` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_isk_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_isk_dates` CHECK (`to_date` IS NULL OR `to_date` >= `from_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Store keepers named per store (M10-Q2).';

CREATE TABLE IF NOT EXISTS `uni_inv_bins` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `store_id` INT UNSIGNED NOT NULL,
    `code` VARCHAR(30) NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `bin_kind` ENUM('general','transit','normal') NOT NULL DEFAULT 'normal' COMMENT 'general and transit are made with the store',
    `system_kind` VARCHAR(10) GENERATED ALWAYS AS (IF(`bin_kind` = 'normal', NULL, `bin_kind`)) STORED,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ibin_code` (`store_id`, `code`),
    UNIQUE KEY `uk_ibin_system` (`store_id`, `system_kind`),
    CONSTRAINT `fk_ibin_store` FOREIGN KEY (`store_id`) REFERENCES `uni_inv_stores` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Bins (rack / shelf) of a store; IN-TRANSIT holds stock between dispatch and receipt (M10-Q2, Q8).';

CREATE TABLE IF NOT EXISTS `uni_inv_settings` (
    `fk_branchID` INT NOT NULL,
    `stores_live` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = receipts only from GRN, legacy sync and guards active (M10-Q1)',
    `live_from` DATETIME NULL DEFAULT NULL,
    `valuation_method` ENUM('weighted_average','fifo') NULL DEFAULT NULL COMMENT 'Chosen once (M10-Q5)',
    `valuation_set_by` INT NULL DEFAULT NULL,
    `valuation_set_at` DATETIME NULL DEFAULT NULL,
    `valuation_locked_at` DATETIME NULL DEFAULT NULL COMMENT 'First movement; the method cannot change after this',
    `allow_negative` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Untracked items under weighted average only',
    `default_store_id` INT UNSIGNED NULL DEFAULT NULL,
    `expiry_warn_days` SMALLINT UNSIGNED NOT NULL DEFAULT 90,
    `non_moving_days` SMALLINT UNSIGNED NOT NULL DEFAULT 180,
    `blind_count` TINYINT(1) NOT NULL DEFAULT 1,
    `updated_by` INT NULL DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`fk_branchID`),
    KEY `idx_iset_store` (`default_store_id`),
    CONSTRAINT `fk_iset_store` FOREIGN KEY (`default_store_id`) REFERENCES `uni_inv_stores` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_iset_live` CHECK (`stores_live` = 0 OR (`valuation_method` IS NOT NULL AND `default_store_id` IS NOT NULL AND `live_from` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Store settings per branch (M10-Q1, Q4, Q5).';

CREATE TABLE IF NOT EXISTS `uni_inv_items` (
    `product_id` INT NOT NULL,
    `fk_branchID` INT NOT NULL,
    `tracking` ENUM('none','batch','serial') NOT NULL DEFAULT 'none',
    `expiry_required` TINYINT(1) NOT NULL DEFAULT 0,
    `budget_head_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Default head of issue lines',
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by` INT NOT NULL,
    `updated_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`product_id`),
    KEY `idx_iitem_branch` (`fk_branchID`, `status`),
    KEY `idx_iitem_head` (`budget_head_id`),
    CONSTRAINT `fk_iitem_product` FOREIGN KEY (`product_id`) REFERENCES `product` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_iitem_head` FOREIGN KEY (`budget_head_id`) REFERENCES `uni_fin_budget_heads` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_iitem_expiry` CHECK (`expiry_required` = 0 OR `tracking` = 'batch')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Store settings of an item (product), 1:1 (M10-Q1, Q3).';

CREATE TABLE IF NOT EXISTS `uni_inv_reorder_rules` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `store_id` INT UNSIGNED NOT NULL,
    `product_id` INT NOT NULL,
    `min_quantity` INT UNSIGNED NOT NULL DEFAULT 0,
    `reorder_level` INT UNSIGNED NOT NULL,
    `reorder_quantity` INT UNSIGNED NOT NULL,
    `max_quantity` INT UNSIGNED NULL DEFAULT NULL,
    `updated_by` INT NOT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_irr_store_item` (`store_id`, `product_id`),
    KEY `idx_irr_item` (`product_id`),
    CONSTRAINT `fk_irr_store` FOREIGN KEY (`store_id`) REFERENCES `uni_inv_stores` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_irr_item` FOREIGN KEY (`product_id`) REFERENCES `uni_inv_items` (`product_id`) ON DELETE CASCADE,
    CONSTRAINT `chk_irr_levels` CHECK (`min_quantity` <= `reorder_level` AND `reorder_quantity` > 0 AND (`max_quantity` IS NULL OR `max_quantity` >= `reorder_level`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Reorder rules per store and item (M10-Q3, Q10).';

CREATE TABLE IF NOT EXISTS `uni_inv_batches` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `product_id` INT NOT NULL,
    `batch_no` VARCHAR(60) NOT NULL,
    `mfg_date` DATE NULL DEFAULT NULL,
    `expiry_date` DATE NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ibat_no` (`product_id`, `batch_no`),
    KEY `idx_ibat_expiry` (`fk_branchID`, `expiry_date`),
    CONSTRAINT `fk_ibat_product` FOREIGN KEY (`product_id`) REFERENCES `product` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ibat_dates` CHECK (`mfg_date` IS NULL OR `expiry_date` IS NULL OR `expiry_date` >= `mfg_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Batches with expiry (M10-Q3).';

CREATE TABLE IF NOT EXISTS `uni_inv_indents` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `indent_no` VARCHAR(40) NOT NULL COMMENT 'From uni_number_series key inv_indent',
    `year_id` INT UNSIGNED NOT NULL,
    `org_unit_id` INT UNSIGNED NOT NULL COMMENT 'Indenting unit',
    `store_id` INT UNSIGNED NOT NULL COMMENT 'Store asked',
    `to_store_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Set when a store indents on its parent: fulfilled by transfer',
    `staff_id` INT NULL DEFAULT NULL COMMENT 'Optional staff member of the unit the items are for',
    `raised_by` INT NOT NULL,
    `indent_date` DATE NOT NULL,
    `required_by` DATE NULL DEFAULT NULL,
    `purpose` VARCHAR(500) NOT NULL,
    `estimated_value` DECIMAL(14,2) NOT NULL DEFAULT 0.00 COMMENT 'At current cost, for routing by value band',
    `status` ENUM('draft','pending','returned','approved','rejected','cancelled','partly_issued','issued','closed') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'M4 uni_inv_indent',
    `approved_at` DATETIME NULL DEFAULT NULL,
    `closed_by` INT NULL DEFAULT NULL,
    `closed_at` DATETIME NULL DEFAULT NULL,
    `close_reason` VARCHAR(500) NULL DEFAULT NULL COMMENT 'Short-close or cancel reason',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_iind_no` (`fk_branchID`, `indent_no`),
    KEY `idx_iind_status` (`fk_branchID`, `status`),
    KEY `idx_iind_year` (`year_id`),
    KEY `idx_iind_unit` (`org_unit_id`),
    KEY `idx_iind_store` (`store_id`, `status`),
    KEY `idx_iind_to_store` (`to_store_id`),
    KEY `idx_iind_staff` (`staff_id`),
    KEY `idx_iind_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_iind_year` FOREIGN KEY (`year_id`) REFERENCES `uni_fin_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_iind_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_iind_store` FOREIGN KEY (`store_id`) REFERENCES `uni_inv_stores` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_iind_to_store` FOREIGN KEY (`to_store_id`) REFERENCES `uni_inv_stores` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_iind_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_iind_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_iind_stores` CHECK (`to_store_id` IS NULL OR `to_store_id` <> `store_id`),
    CONSTRAINT `chk_iind_closed` CHECK (`status` NOT IN ('closed','cancelled') OR (`closed_at` IS NOT NULL AND `close_reason` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Indents: a unit asks a store for items (M10-Q7).';

CREATE TABLE IF NOT EXISTS `uni_inv_indent_lines` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `indent_id` INT UNSIGNED NOT NULL,
    `product_id` INT NOT NULL,
    `quantity` INT UNSIGNED NOT NULL,
    `approved_quantity` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Set by an approver (only lower) or at approval',
    `issued_quantity` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Issued or dispatched',
    `budget_head_id` INT UNSIGNED NULL DEFAULT NULL,
    `remarks` VARCHAR(255) NULL DEFAULT NULL,
    `reduce_reason` VARCHAR(255) NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_iinl_item` (`indent_id`, `product_id`),
    KEY `idx_iinl_product` (`product_id`),
    KEY `idx_iinl_head` (`budget_head_id`),
    CONSTRAINT `fk_iinl_indent` FOREIGN KEY (`indent_id`) REFERENCES `uni_inv_indents` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_iinl_item` FOREIGN KEY (`product_id`) REFERENCES `uni_inv_items` (`product_id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_iinl_head` FOREIGN KEY (`budget_head_id`) REFERENCES `uni_fin_budget_heads` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_iinl_quantities` CHECK (`quantity` > 0 AND (`approved_quantity` IS NULL OR `approved_quantity` <= `quantity`)
        AND `issued_quantity` <= IFNULL(`approved_quantity`, `quantity`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Lines of an indent (M10-Q7).';

CREATE TABLE IF NOT EXISTS `uni_inv_documents` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `doc_no` VARCHAR(40) NOT NULL COMMENT 'From uni_number_series keys inv_opening, inv_receipt, inv_issue, inv_return, inv_transfer, inv_adjust, inv_sync',
    `doc_type` ENUM('opening','receipt','issue','return','transfer','adjustment','legacy_sync') NOT NULL,
    `doc_date` DATE NOT NULL,
    `store_id` INT UNSIGNED NOT NULL COMMENT 'Store the stock leaves or enters (transfer: sending store)',
    `to_store_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Transfer: receiving store',
    `org_unit_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Issue / return: the unit',
    `staff_id` INT NULL DEFAULT NULL COMMENT 'Issue: optional staff member of the unit',
    `indent_id` INT UNSIGNED NULL DEFAULT NULL,
    `issue_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Return: the issue',
    `transfer_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Adjustment of a transit shortage: the transfer',
    `receipt_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Receipt: the accepted M8b GRN',
    `adjust_kind` ENUM('damage','expiry','loss','found','count','correction','transit_shortage') NULL DEFAULT NULL,
    `direct` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Issue without an indent',
    `reason` VARCHAR(500) NULL DEFAULT NULL,
    `status` ENUM('draft','pending','returned','approved','rejected','dispatched','posted','cancelled') NOT NULL DEFAULT 'draft' COMMENT 'Transfer: dispatched, then posted when received',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'M4 uni_inv_adjustment (opening, adjustment)',
    `total_value` DECIMAL(14,2) NULL DEFAULT NULL COMMENT 'At posting',
    `posted_by` INT NULL DEFAULT NULL,
    `posted_at` DATETIME NULL DEFAULT NULL,
    `received_by` INT NULL DEFAULT NULL,
    `received_at` DATETIME NULL DEFAULT NULL,
    `acknowledged_by` INT NULL DEFAULT NULL,
    `acknowledged_at` DATETIME NULL DEFAULT NULL,
    `cancelled_by` INT NULL DEFAULT NULL,
    `cancelled_at` DATETIME NULL DEFAULT NULL,
    `cancel_reason` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_idoc_no` (`fk_branchID`, `doc_no`),
    UNIQUE KEY `uk_idoc_receipt` (`receipt_id`),
    KEY `idx_idoc_type` (`fk_branchID`, `doc_type`, `status`, `doc_date`),
    KEY `idx_idoc_store` (`store_id`, `doc_date`),
    KEY `idx_idoc_to_store` (`to_store_id`, `status`),
    KEY `idx_idoc_unit` (`org_unit_id`),
    KEY `idx_idoc_staff` (`staff_id`),
    KEY `idx_idoc_indent` (`indent_id`),
    KEY `idx_idoc_issue` (`issue_id`),
    KEY `idx_idoc_transfer` (`transfer_id`),
    KEY `idx_idoc_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_idoc_store` FOREIGN KEY (`store_id`) REFERENCES `uni_inv_stores` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_idoc_to_store` FOREIGN KEY (`to_store_id`) REFERENCES `uni_inv_stores` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_idoc_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_idoc_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_idoc_indent` FOREIGN KEY (`indent_id`) REFERENCES `uni_inv_indents` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_idoc_issue` FOREIGN KEY (`issue_id`) REFERENCES `uni_inv_documents` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_idoc_transfer` FOREIGN KEY (`transfer_id`) REFERENCES `uni_inv_documents` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_idoc_receipt` FOREIGN KEY (`receipt_id`) REFERENCES `proc_receipts` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_idoc_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_idoc_transfer` CHECK ((`doc_type` = 'transfer') = (`to_store_id` IS NOT NULL) AND (`to_store_id` IS NULL OR `to_store_id` <> `store_id`)),
    CONSTRAINT `chk_idoc_issue` CHECK (`doc_type` NOT IN ('issue','return') OR `org_unit_id` IS NOT NULL),
    CONSTRAINT `chk_idoc_adjust` CHECK ((`doc_type` = 'adjustment') = (`adjust_kind` IS NOT NULL)),
    CONSTRAINT `chk_idoc_cancelled` CHECK (`status` <> 'cancelled' OR (`cancelled_at` IS NOT NULL AND `cancel_reason` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Every stock document (M10-Q6..Q9, Q1 legacy sync).';

CREATE TABLE IF NOT EXISTS `uni_inv_document_lines` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `document_id` INT UNSIGNED NOT NULL,
    `line_no` SMALLINT UNSIGNED NOT NULL,
    `product_id` INT NOT NULL,
    `bin_id` INT UNSIGNED NOT NULL COMMENT 'Bin the stock leaves (out) or enters (in)',
    `to_bin_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Transfer: bin of the receiving store it was put in',
    `batch_id` INT UNSIGNED NULL DEFAULT NULL,
    `quantity` INT NOT NULL COMMENT 'Adjustment: + found, - written off; others positive',
    `received_quantity` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Transfer: received at the other end',
    `returned_quantity` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Issue: brought back by returns',
    `unit_cost` DECIMAL(14,4) NULL DEFAULT NULL COMMENT 'In: cost entered or order rate; out: average at posting',
    `value` DECIMAL(14,2) NULL DEFAULT NULL COMMENT 'Set at posting (signed like quantity)',
    `indent_line_id` INT UNSIGNED NULL DEFAULT NULL,
    `source_line_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Return: the issue line; transit shortage: the transfer line',
    `receipt_line_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Receipt: the GRN line',
    `budget_head_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Issue: consumption head',
    `stock_transaction_id` INT NULL DEFAULT NULL COMMENT 'Existing stock_transactions row written for this line',
    `remarks` VARCHAR(255) NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_idl_line` (`document_id`, `line_no`),
    KEY `idx_idl_product` (`product_id`),
    KEY `idx_idl_bin` (`bin_id`),
    KEY `idx_idl_to_bin` (`to_bin_id`),
    KEY `idx_idl_batch` (`batch_id`),
    KEY `idx_idl_indent_line` (`indent_line_id`),
    KEY `idx_idl_source` (`source_line_id`),
    KEY `idx_idl_receipt_line` (`receipt_line_id`),
    KEY `idx_idl_head` (`budget_head_id`),
    KEY `idx_idl_stock` (`stock_transaction_id`),
    CONSTRAINT `fk_idl_document` FOREIGN KEY (`document_id`) REFERENCES `uni_inv_documents` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_idl_product` FOREIGN KEY (`product_id`) REFERENCES `product` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_idl_bin` FOREIGN KEY (`bin_id`) REFERENCES `uni_inv_bins` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_idl_to_bin` FOREIGN KEY (`to_bin_id`) REFERENCES `uni_inv_bins` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_idl_batch` FOREIGN KEY (`batch_id`) REFERENCES `uni_inv_batches` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_idl_indent_line` FOREIGN KEY (`indent_line_id`) REFERENCES `uni_inv_indent_lines` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_idl_source` FOREIGN KEY (`source_line_id`) REFERENCES `uni_inv_document_lines` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_idl_receipt_line` FOREIGN KEY (`receipt_line_id`) REFERENCES `proc_receipt_lines` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_idl_head` FOREIGN KEY (`budget_head_id`) REFERENCES `uni_fin_budget_heads` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_idl_stock` FOREIGN KEY (`stock_transaction_id`) REFERENCES `stock_transactions` (`id`) ON DELETE SET NULL,
    CONSTRAINT `chk_idl_quantity` CHECK (`quantity` <> 0 AND (`received_quantity` IS NULL OR `received_quantity` <= `quantity`)
        AND `returned_quantity` <= ABS(`quantity`) AND (`unit_cost` IS NULL OR `unit_cost` >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Lines of a stock document (M10-Q6..Q9).';

CREATE TABLE IF NOT EXISTS `uni_inv_serials` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `product_id` INT NOT NULL,
    `serial_no` VARCHAR(80) NOT NULL,
    `batch_id` INT UNSIGNED NULL DEFAULT NULL,
    `store_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Current store (in store / in transit)',
    `bin_id` INT UNSIGNED NULL DEFAULT NULL,
    `status` ENUM('pending','in_store','in_transit','issued','written_off') NOT NULL COMMENT 'pending: named on a document not yet posted',
    `last_line_id` INT UNSIGNED NOT NULL COMMENT 'Document line that last moved it',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_iser_no` (`product_id`, `serial_no`),
    KEY `idx_iser_place` (`store_id`, `bin_id`, `status`),
    KEY `idx_iser_batch` (`batch_id`),
    KEY `idx_iser_bin` (`bin_id`),
    KEY `idx_iser_line` (`last_line_id`),
    CONSTRAINT `fk_iser_product` FOREIGN KEY (`product_id`) REFERENCES `product` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_iser_batch` FOREIGN KEY (`batch_id`) REFERENCES `uni_inv_batches` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_iser_store` FOREIGN KEY (`store_id`) REFERENCES `uni_inv_stores` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_iser_bin` FOREIGN KEY (`bin_id`) REFERENCES `uni_inv_bins` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_iser_line` FOREIGN KEY (`last_line_id`) REFERENCES `uni_inv_document_lines` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_iser_place` CHECK ((`status` IN ('in_store','in_transit')) = (`store_id` IS NOT NULL AND `bin_id` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Serial numbers and where each unit is (M10-Q3).';

CREATE TABLE IF NOT EXISTS `uni_inv_line_serials` (
    `line_id` INT UNSIGNED NOT NULL,
    `serial_id` INT UNSIGNED NOT NULL,
    `received` TINYINT(1) NULL DEFAULT NULL COMMENT 'Transfer: received at the other end',
    PRIMARY KEY (`line_id`, `serial_id`),
    KEY `idx_ils_serial` (`serial_id`),
    CONSTRAINT `fk_ils_line` FOREIGN KEY (`line_id`) REFERENCES `uni_inv_document_lines` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ils_serial` FOREIGN KEY (`serial_id`) REFERENCES `uni_inv_serials` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Serials a document line moved (M10-Q3).';

CREATE TABLE IF NOT EXISTS `uni_inv_ledger` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `store_id` INT UNSIGNED NOT NULL,
    `bin_id` INT UNSIGNED NOT NULL,
    `product_id` INT NOT NULL,
    `batch_id` INT UNSIGNED NULL DEFAULT NULL,
    `entry_kind` ENUM('opening','receipt','issue','return','transfer_out','transit_in','transit_out','transfer_in','transit_back','adjustment','legacy_sync','revaluation') NOT NULL COMMENT 'revaluation: weighted average brings every bin to quantity x new average (quantity 0)',
    `quantity` INT NOT NULL COMMENT 'Signed: + in, - out',
    `unit_cost` DECIMAL(14,4) NOT NULL,
    `value` DECIMAL(14,2) NOT NULL COMMENT 'Signed like quantity',
    `document_id` INT UNSIGNED NOT NULL,
    `line_id` INT UNSIGNED NOT NULL,
    `entry_date` DATE NOT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_iled_item` (`product_id`, `store_id`, `entry_date`),
    KEY `idx_iled_store` (`store_id`, `entry_date`),
    KEY `idx_iled_bin` (`bin_id`),
    KEY `idx_iled_batch` (`batch_id`),
    KEY `idx_iled_document` (`document_id`),
    KEY `idx_iled_line` (`line_id`),
    KEY `idx_iled_branch` (`fk_branchID`, `entry_date`),
    CONSTRAINT `fk_iled_store` FOREIGN KEY (`store_id`) REFERENCES `uni_inv_stores` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_iled_bin` FOREIGN KEY (`bin_id`) REFERENCES `uni_inv_bins` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_iled_product` FOREIGN KEY (`product_id`) REFERENCES `product` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_iled_batch` FOREIGN KEY (`batch_id`) REFERENCES `uni_inv_batches` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_iled_document` FOREIGN KEY (`document_id`) REFERENCES `uni_inv_documents` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_iled_line` FOREIGN KEY (`line_id`) REFERENCES `uni_inv_document_lines` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_iled_values` CHECK ((`quantity` <> 0 OR `entry_kind` = 'revaluation') AND `unit_cost` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Stock ledger: one row per movement, never changed or deleted (M10-Q4).';

CREATE TABLE IF NOT EXISTS `uni_inv_balances` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `store_id` INT UNSIGNED NOT NULL,
    `bin_id` INT UNSIGNED NOT NULL,
    `product_id` INT NOT NULL,
    `batch_id` INT UNSIGNED NULL DEFAULT NULL,
    `batch_key` INT UNSIGNED GENERATED ALWAYS AS (IFNULL(`batch_id`, 0)) STORED,
    `quantity` INT NOT NULL DEFAULT 0,
    `value` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    `last_in_at` DATETIME NULL DEFAULT NULL,
    `last_out_at` DATETIME NULL DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ibal_bin_item_batch` (`bin_id`, `product_id`, `batch_key`),
    KEY `idx_ibal_item` (`product_id`, `store_id`),
    KEY `idx_ibal_store` (`store_id`, `product_id`),
    KEY `idx_ibal_batch` (`batch_id`),
    CONSTRAINT `fk_ibal_store` FOREIGN KEY (`store_id`) REFERENCES `uni_inv_stores` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ibal_bin` FOREIGN KEY (`bin_id`) REFERENCES `uni_inv_bins` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ibal_product` FOREIGN KEY (`product_id`) REFERENCES `product` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ibal_batch` FOREIGN KEY (`batch_id`) REFERENCES `uni_inv_batches` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Quantity and value per bin, item and batch; changed only with the ledger (M10-Q4).';

CREATE TABLE IF NOT EXISTS `uni_inv_cost_layers` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `store_id` INT UNSIGNED NOT NULL,
    `bin_id` INT UNSIGNED NOT NULL,
    `product_id` INT NOT NULL,
    `batch_id` INT UNSIGNED NULL DEFAULT NULL,
    `batch_key` INT UNSIGNED GENERATED ALWAYS AS (IFNULL(`batch_id`, 0)) STORED,
    `ledger_id` BIGINT UNSIGNED NOT NULL COMMENT 'Ledger row that brought it in',
    `quantity_in` INT UNSIGNED NOT NULL,
    `quantity_left` INT UNSIGNED NOT NULL,
    `value_left` DECIMAL(14,2) NOT NULL,
    `unit_cost` DECIMAL(14,4) NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_ilay_open` (`bin_id`, `product_id`, `batch_key`, `quantity_left`, `id`),
    KEY `idx_ilay_store` (`store_id`),
    KEY `idx_ilay_product` (`product_id`),
    KEY `idx_ilay_batch` (`batch_id`),
    KEY `idx_ilay_ledger` (`ledger_id`),
    CONSTRAINT `fk_ilay_store` FOREIGN KEY (`store_id`) REFERENCES `uni_inv_stores` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ilay_bin` FOREIGN KEY (`bin_id`) REFERENCES `uni_inv_bins` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ilay_product` FOREIGN KEY (`product_id`) REFERENCES `product` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ilay_batch` FOREIGN KEY (`batch_id`) REFERENCES `uni_inv_batches` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ilay_ledger` FOREIGN KEY (`ledger_id`) REFERENCES `uni_inv_ledger` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ilay_left` CHECK (`quantity_left` <= `quantity_in` AND `value_left` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='FIFO cost layers per bin, item and batch; a move between bins carries its layers (M10-Q5).';

CREATE TABLE IF NOT EXISTS `uni_inv_counts` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `count_no` VARCHAR(40) NOT NULL COMMENT 'From uni_number_series key inv_count',
    `store_id` INT UNSIGNED NOT NULL,
    `scope_bins` VARCHAR(500) NULL DEFAULT NULL COMMENT 'Comma list of bin ids, empty = all bins',
    `scope_products` VARCHAR(2000) NULL DEFAULT NULL COMMENT 'Comma list of product ids, empty = all items',
    `blind` TINYINT(1) NOT NULL DEFAULT 1,
    `status` ENUM('draft','counting','submitted','closed','cancelled') NOT NULL DEFAULT 'draft' COMMENT 'counting freezes the store; submitted: differences sent as an adjustment',
    `started_by` INT NULL DEFAULT NULL,
    `started_at` DATETIME NULL DEFAULT NULL,
    `submitted_by` INT NULL DEFAULT NULL,
    `submitted_at` DATETIME NULL DEFAULT NULL,
    `adjustment_id` INT UNSIGNED NULL DEFAULT NULL,
    `remarks` VARCHAR(1000) NULL DEFAULT NULL,
    `cancelled_by` INT NULL DEFAULT NULL,
    `cancelled_at` DATETIME NULL DEFAULT NULL,
    `cancel_reason` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_icnt_no` (`fk_branchID`, `count_no`),
    KEY `idx_icnt_store` (`store_id`, `status`),
    KEY `idx_icnt_adjustment` (`adjustment_id`),
    CONSTRAINT `fk_icnt_store` FOREIGN KEY (`store_id`) REFERENCES `uni_inv_stores` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_icnt_adjustment` FOREIGN KEY (`adjustment_id`) REFERENCES `uni_inv_documents` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_icnt_cancelled` CHECK (`status` <> 'cancelled' OR (`cancelled_at` IS NOT NULL AND `cancel_reason` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Physical verification of a store (M10-Q9).';

CREATE TABLE IF NOT EXISTS `uni_inv_count_members` (
    `count_id` INT UNSIGNED NOT NULL,
    `staff_id` INT NOT NULL,
    `signed_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`count_id`, `staff_id`),
    KEY `idx_icm_staff` (`staff_id`),
    CONSTRAINT `fk_icm_count` FOREIGN KEY (`count_id`) REFERENCES `uni_inv_counts` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_icm_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Counting committee (M10-Q9).';

CREATE TABLE IF NOT EXISTS `uni_inv_count_lines` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `count_id` INT UNSIGNED NOT NULL,
    `bin_id` INT UNSIGNED NOT NULL,
    `product_id` INT NOT NULL,
    `batch_id` INT UNSIGNED NULL DEFAULT NULL,
    `batch_key` INT UNSIGNED GENERATED ALWAYS AS (IFNULL(`batch_id`, 0)) STORED,
    `book_quantity` INT NOT NULL COMMENT 'Snapshot when counting started',
    `counted_quantity` INT UNSIGNED NULL DEFAULT NULL,
    `counted_by` INT NULL DEFAULT NULL,
    `remarks` VARCHAR(255) NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_icl_place` (`count_id`, `bin_id`, `product_id`, `batch_key`),
    KEY `idx_icl_bin` (`bin_id`),
    KEY `idx_icl_product` (`product_id`),
    KEY `idx_icl_batch` (`batch_id`),
    CONSTRAINT `fk_icl_count` FOREIGN KEY (`count_id`) REFERENCES `uni_inv_counts` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_icl_bin` FOREIGN KEY (`bin_id`) REFERENCES `uni_inv_bins` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_icl_product` FOREIGN KEY (`product_id`) REFERENCES `product` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_icl_batch` FOREIGN KEY (`batch_id`) REFERENCES `uni_inv_batches` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Count sheet lines: book and counted quantity (M10-Q9).';

CREATE TABLE IF NOT EXISTS `uni_inv_count_serials` (
    `count_id` INT UNSIGNED NOT NULL,
    `serial_id` INT UNSIGNED NOT NULL,
    `seen` TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`count_id`, `serial_id`),
    KEY `idx_ics_serial` (`serial_id`),
    CONSTRAINT `fk_ics_count` FOREIGN KEY (`count_id`) REFERENCES `uni_inv_counts` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ics_serial` FOREIGN KEY (`serial_id`) REFERENCES `uni_inv_serials` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Serials on the books when counting started, ticked when seen (M10-Q9).';

DROP TRIGGER IF EXISTS `trg_iled_no_update`;
CREATE TRIGGER `trg_iled_no_update` BEFORE UPDATE ON `uni_inv_ledger` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_inv_ledger is a stock ledger: rows cannot be changed';
DROP TRIGGER IF EXISTS `trg_iled_no_delete`;
CREATE TRIGGER `trg_iled_no_delete` BEFORE DELETE ON `uni_inv_ledger` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_inv_ledger is a stock ledger: rows cannot be deleted';

-- @down
DROP TABLE IF EXISTS `uni_inv_count_serials`;
DROP TABLE IF EXISTS `uni_inv_count_lines`;
DROP TABLE IF EXISTS `uni_inv_count_members`;
DROP TABLE IF EXISTS `uni_inv_counts`;
DROP TABLE IF EXISTS `uni_inv_cost_layers`;
DROP TABLE IF EXISTS `uni_inv_balances`;
DROP TABLE IF EXISTS `uni_inv_ledger`;
DROP TABLE IF EXISTS `uni_inv_line_serials`;
DROP TABLE IF EXISTS `uni_inv_serials`;
DROP TABLE IF EXISTS `uni_inv_document_lines`;
DROP TABLE IF EXISTS `uni_inv_documents`;
DROP TABLE IF EXISTS `uni_inv_indent_lines`;
DROP TABLE IF EXISTS `uni_inv_indents`;
DROP TABLE IF EXISTS `uni_inv_batches`;
DROP TABLE IF EXISTS `uni_inv_reorder_rules`;
DROP TABLE IF EXISTS `uni_inv_items`;
DROP TABLE IF EXISTS `uni_inv_settings`;
DROP TABLE IF EXISTS `uni_inv_bins`;
DROP TABLE IF EXISTS `uni_inv_store_keepers`;
DROP TABLE IF EXISTS `uni_inv_stores`;
