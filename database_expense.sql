-- Expense Management Module Table
CREATE TABLE IF NOT EXISTS `expenses` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `expense_date` DATE NOT NULL,
    `ledger_id` BIGINT UNSIGNED NOT NULL COMMENT 'Expense Ledger',
    `payment_ledger_id` BIGINT UNSIGNED NOT NULL COMMENT 'Cash/Bank Ledger',
    `amount` DECIMAL(18, 2) NOT NULL,
    `narration` TEXT,
    `attachment` VARCHAR(255) DEFAULT NULL,
    `voucher_id` BIGINT UNSIGNED DEFAULT NULL COMMENT 'Linked to account_vouchers',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`ledger_id`) REFERENCES `account_ledgers`(`id`),
    FOREIGN KEY (`payment_ledger_id`) REFERENCES `account_ledgers`(`id`),
    FOREIGN KEY (`voucher_id`) REFERENCES `account_vouchers`(`id`) ON DELETE SET NULL,
    INDEX `idx_expense_date` (`expense_date`),
    INDEX `idx_branch_expense` (`branch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Expense Management Table';
