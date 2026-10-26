-- Adds due-amount tracking to `libary_fine` so a fine can be paid later,
-- in full or in partial installments, instead of only "paid at return time".
--
-- Written defensively (checked against information_schema before each
-- change) so it is safe to run against the table regardless of which of
-- these columns already exist. Review before running against production.
--
-- New columns:
--   paid_amount   DECIMAL(10,2) - amount actually received so far
--   due_amount    DECIMAL(10,2) - fine_amount - paid_amount
--   created_at    DATETIME      - row creation time
--   updated_at    DATETIME      - last payment/status update time
-- `payment_status` is widened to VARCHAR(20) if it is currently a
-- restrictive ENUM, so it can hold 'unpaid' / 'partial' in addition to
-- the existing 'paid'.

DELIMITER $$

DROP PROCEDURE IF EXISTS _libary_fine_migration $$
CREATE PROCEDURE _libary_fine_migration()
BEGIN
    -- paid_amount
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'libary_fine'
          AND COLUMN_NAME = 'paid_amount'
    ) THEN
        ALTER TABLE `libary_fine`
            ADD COLUMN `paid_amount` DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER `fine_amount`;
    END IF;

    -- due_amount
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'libary_fine'
          AND COLUMN_NAME = 'due_amount'
    ) THEN
        ALTER TABLE `libary_fine`
            ADD COLUMN `due_amount` DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER `paid_amount`;
    END IF;

    -- created_at
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'libary_fine'
          AND COLUMN_NAME = 'created_at'
    ) THEN
        ALTER TABLE `libary_fine`
            ADD COLUMN `created_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP;
    END IF;

    -- updated_at
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'libary_fine'
          AND COLUMN_NAME = 'updated_at'
    ) THEN
        ALTER TABLE `libary_fine`
            ADD COLUMN `updated_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;
    END IF;

    -- widen payment_status only if it's currently an ENUM (can't safely
    -- hold 'unpaid'/'partial' otherwise); leave it alone if it's already
    -- a VARCHAR/TEXT column.
    IF EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'libary_fine'
          AND COLUMN_NAME = 'payment_status'
          AND DATA_TYPE = 'enum'
    ) THEN
        ALTER TABLE `libary_fine`
            MODIFY COLUMN `payment_status` VARCHAR(20) NOT NULL DEFAULT 'unpaid';
    END IF;
END $$

DELIMITER ;

CALL _libary_fine_migration();
DROP PROCEDURE IF EXISTS _libary_fine_migration;

-- Backfill existing rows so paid_amount/due_amount reflect payment_status
-- as it stood before this migration.
UPDATE `libary_fine`
SET `paid_amount` = `fine_amount`, `due_amount` = 0
WHERE `payment_status` = 'paid' AND `paid_amount` = 0 AND `due_amount` = 0;

UPDATE `libary_fine`
SET `payment_status` = 'unpaid', `due_amount` = `fine_amount`
WHERE `payment_status` <> 'paid' AND `paid_amount` = 0 AND `due_amount` = 0;

-- Library settings table
CREATE TABLE `library_settings` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branch_id` INT UNSIGNED NULL DEFAULT NULL,

    `maximum_renewal` INT UNSIGNED NOT NULL DEFAULT 2,
    `allow_renewal_with_fine` TINYINT(1) NOT NULL DEFAULT 0,
    `allow_renewal_if_reserved` TINYINT(1) NOT NULL DEFAULT 0,
    `allow_renewal_if_overdue` TINYINT(1) NOT NULL DEFAULT 0,
    `renewal_duration` INT UNSIGNED NOT NULL DEFAULT 7,

    `created_by` INT UNSIGNED NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_by` INT UNSIGNED NULL,
    `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Library book renewal table
-- Tracks book renewals, including cancellations.
-- Each book_issue can have multiple renewals.
CREATE TABLE `library_book_renewals` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    `book_issue_id` BIGINT UNSIGNED NOT NULL,
    `book_id` BIGINT UNSIGNED NOT NULL,
    `member_id` BIGINT UNSIGNED NOT NULL,

    `renewal_no` INT UNSIGNED NOT NULL,

    `old_due_date` DATE NOT NULL,
    `new_due_date` DATE NOT NULL,

    `renewal_duration` INT UNSIGNED NOT NULL,

    `renewed_by` INT UNSIGNED NOT NULL,
    `renewal_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    `status` ENUM('renewed', 'cancelled') NOT NULL DEFAULT 'renewed',

    `remarks` VARCHAR(500) NULL,

    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (`id`),

    KEY `idx_book_issue_id` (`book_issue_id`),
    KEY `idx_book_id` (`book_id`),
    KEY `idx_member_id` (`member_id`),
    KEY `idx_renewal_date` (`renewal_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Add renewal count column to book_issues table
ALTER TABLE `book_issues`
ADD COLUMN `renewal_count` INT UNSIGNED NOT NULL DEFAULT 0;