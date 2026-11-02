-- Hostel Management Module — opening balance + fee discount
-- Run once per tenant school_* database that already has the hostel
-- tables (database/hostel_management.sql + database/hostel-recipt.sql),
-- and on the new-school template.
--
--   mysql -u <user> -p <tenant_schema> < database/hostel-opening-balance-discount.sql
--
-- Idempotent: every column is checked against information_schema first,
-- so re-running is safe. Non-destructive: existing rows keep
-- entry_type='fee' and discount_amount=0, so their due amount is unchanged.
-- Docs: docs/hostel/Opening-blance.md, docs/hostel/Fees-discount_update.md
--
-- hostel_fee_transactions
--   entry_type        'fee' = generated from the rate card,
--                     'opening_balance' = previous dues carried in at
--                     allocation (one row per allocation, fee type
--                     "Opening Balance", category 'other').
--   discount_amount   running total of discount given on the fee row.
--                     due = amount - paid_amount - discount_amount.
--   discount_remarks / discount_by / discount_at   last discount change.
-- hostel_fee_receipts
--   discount_amount   discount given in that collection (0 if none).

DROP PROCEDURE IF EXISTS hostel_ob_disc_add_column;
DELIMITER $$
CREATE PROCEDURE hostel_ob_disc_add_column(IN p_table VARCHAR(64), IN p_column VARCHAR(64), IN p_ddl TEXT)
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = p_table AND COLUMN_NAME = p_column
  ) THEN
    SET @ddl = CONCAT('ALTER TABLE `', p_table, '` ADD COLUMN ', p_ddl);
    PREPARE stmt FROM @ddl;
    EXECUTE stmt;
    DEALLOCATE PREPARE stmt;
  END IF;
END$$
DELIMITER ;

CALL hostel_ob_disc_add_column('hostel_fee_transactions', 'entry_type',
  "`entry_type` enum('fee','opening_balance') NOT NULL DEFAULT 'fee' AFTER `fee_structure_id`");
CALL hostel_ob_disc_add_column('hostel_fee_transactions', 'discount_amount',
  "`discount_amount` decimal(15,2) NOT NULL DEFAULT '0.00' AFTER `paid_amount`");
CALL hostel_ob_disc_add_column('hostel_fee_transactions', 'discount_remarks',
  "`discount_remarks` varchar(255) DEFAULT NULL AFTER `discount_amount`");
CALL hostel_ob_disc_add_column('hostel_fee_transactions', 'discount_by',
  "`discount_by` int DEFAULT NULL AFTER `discount_remarks`");
CALL hostel_ob_disc_add_column('hostel_fee_transactions', 'discount_at',
  "`discount_at` datetime DEFAULT NULL AFTER `discount_by`");
CALL hostel_ob_disc_add_column('hostel_fee_receipts', 'discount_amount',
  "`discount_amount` decimal(15,2) NOT NULL DEFAULT '0.00' AFTER `amount`");

DROP PROCEDURE IF EXISTS hostel_ob_disc_add_column;
