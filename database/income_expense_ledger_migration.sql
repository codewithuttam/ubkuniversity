-- Links branch Income / Expense entries to the double-entry accounting
-- module. Each income/expense row now stores the ledgers it was posted to
-- and the account_vouchers row created for it.
--
-- Written defensively (checked against information_schema before each
-- change) so it is safe to run more than once, on any school database.
-- Review before running against production.
--
-- New columns on `income` and `expenses`:
--   ledger_id          BIGINT UNSIGNED NULL - income ledger (income) / expense ledger (expenses)
--   payment_ledger_id  BIGINT UNSIGNED NULL - cash/bank ledger the money moved through
--   voucher_id         BIGINT UNSIGNED NULL - account_vouchers.id posted for this row
-- Existing rows keep NULLs; they get a voucher the next time they are edited.

DELIMITER $$

DROP PROCEDURE IF EXISTS _income_expense_ledger_migration $$
CREATE PROCEDURE _income_expense_ledger_migration()
BEGIN
    -- income.ledger_id
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'income' AND COLUMN_NAME = 'ledger_id'
    ) THEN
        ALTER TABLE `income` ADD COLUMN `ledger_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `inc_head_id`;
    END IF;

    -- income.payment_ledger_id
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'income' AND COLUMN_NAME = 'payment_ledger_id'
    ) THEN
        ALTER TABLE `income` ADD COLUMN `payment_ledger_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `ledger_id`;
    END IF;

    -- income.voucher_id
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'income' AND COLUMN_NAME = 'voucher_id'
    ) THEN
        ALTER TABLE `income` ADD COLUMN `voucher_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `payment_ledger_id`;
    END IF;

    -- expenses.ledger_id
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expenses' AND COLUMN_NAME = 'ledger_id'
    ) THEN
        ALTER TABLE `expenses` ADD COLUMN `ledger_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `exp_head_id`;
    END IF;

    -- expenses.payment_ledger_id
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expenses' AND COLUMN_NAME = 'payment_ledger_id'
    ) THEN
        ALTER TABLE `expenses` ADD COLUMN `payment_ledger_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `ledger_id`;
    END IF;

    -- expenses.voucher_id
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expenses' AND COLUMN_NAME = 'voucher_id'
    ) THEN
        ALTER TABLE `expenses` ADD COLUMN `voucher_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `payment_ledger_id`;
    END IF;
END $$

DELIMITER ;

CALL _income_expense_ledger_migration();
DROP PROCEDURE IF EXISTS _income_expense_ledger_migration;
