-- School ERP Centralized Accounting Module Schema
-- Database: school_erp
-- Engine: InnoDB
-- Architecture: Double Entry Accounting

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";

-- ---------------------------------------------------------
-- 1. account_fiscal_years
-- Description: Stores financial years (e.g., Apr to Mar)
-- ---------------------------------------------------------
CREATE TABLE `academy_years` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(50) NOT NULL COMMENT 'e.g. FY 2023-24',
    `start_date` DATE NOT NULL,
    `end_date` DATE NOT NULL,
    `status` ENUM('Active', 'Deactive') DEFAULT 'Active',
    INDEX `idx_fiscal_dates` (`start_date`, `end_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- 2. payment_modes
-- Description: Master table for payment methods
-- ---------------------------------------------------------
CREATE TABLE `payment_modes` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(50) NOT NULL COMMENT 'Cash, Bank, UPI, Cheque, Card, Online',
    `status` ENUM('active', 'inactive') DEFAULT 'active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- 3. account_groups
-- Description: Chart of Accounts groups with parent-child support
-- ---------------------------------------------------------
CREATE TABLE `account_groups` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `parent_id` BIGINT UNSIGNED DEFAULT NULL,
    `nature` ENUM('asset', 'liability', 'income', 'expense', 'equity') NOT NULL,
    `is_system` TINYINT(1) DEFAULT 0 COMMENT '1=Cannot be deleted',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_group_parent` FOREIGN KEY (`parent_id`) REFERENCES `account_groups` (`id`) ON DELETE SET NULL,
    INDEX `idx_nature` (`nature`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- 4. account_ledgers
-- Description: Ledger master accounts
-- ---------------------------------------------------------
CREATE TABLE `account_ledgers` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `group_id` BIGINT UNSIGNED NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `code` VARCHAR(50) DEFAULT NULL COMMENT 'Optional accounting code',
    `opening_balance` DECIMAL(20, 2) DEFAULT 0.00,
    `opening_balance_type` ENUM('Dr', 'Cr') DEFAULT 'Dr',
    `is_system` TINYINT(1) DEFAULT 0 COMMENT '1=System reserved ledger',
    `branch_id` BIGINT UNSIGNED DEFAULT 1 COMMENT 'Multi-branch support',
    `status` ENUM('active', 'inactive') DEFAULT 'active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_ledger_group` FOREIGN KEY (`group_id`) REFERENCES `account_groups` (`id`),
    INDEX `idx_branch` (`branch_id`),
    INDEX `idx_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- 5. account_vouchers
-- Description: Voucher master table for all transactions
-- ---------------------------------------------------------
CREATE TABLE `account_vouchers` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `voucher_no` VARCHAR(50) NOT NULL UNIQUE,
    `voucher_type` ENUM('Journal', 'Payment', 'Receipt', 'Contra') NOT NULL,
    `transaction_date` DATE NOT NULL,
    `fiscal_year_id` INT NOT NULL,
    `narration` TEXT,
    `reference_module` VARCHAR(50) DEFAULT NULL COMMENT 'Source module: Admission, Fee, Salary, etc.',
    `reference_id` BIGINT UNSIGNED DEFAULT NULL COMMENT 'ID from source module table',
    `payment_mode_id` INT UNSIGNED DEFAULT NULL,
    `branch_id` BIGINT UNSIGNED DEFAULT 1,
    `created_by` BIGINT UNSIGNED DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_voucher_fiscal` FOREIGN KEY (`fiscal_year_id`) REFERENCES `academy_years` (`id`),
    CONSTRAINT `fk_voucher_payment_mode` FOREIGN KEY (`payment_mode_id`) REFERENCES `payment_modes` (`id`),
    INDEX `idx_transaction_date` (`transaction_date`),
    INDEX `idx_voucher_type` (`voucher_type`),
    INDEX `idx_reference` (`reference_module`, `reference_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- 6. voucher_entries
-- Description: Double entry details for each voucher
-- ---------------------------------------------------------
CREATE TABLE `voucher_entries` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `voucher_id` BIGINT UNSIGNED NOT NULL,
    `ledger_id` BIGINT UNSIGNED NOT NULL,
    `amount` DECIMAL(20, 2) NOT NULL,
    `entry_type` ENUM('Dr', 'Cr') NOT NULL,
    `line_narration` VARCHAR(255) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_entry_voucher` FOREIGN KEY (`voucher_id`) REFERENCES `account_vouchers` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_entry_ledger` FOREIGN KEY (`ledger_id`) REFERENCES `account_ledgers` (`id`),
    INDEX `idx_entry_type` (`entry_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- 7. account_transaction_logs
-- Description: Audit trail and rollback support
-- ---------------------------------------------------------
CREATE TABLE `account_transaction_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `voucher_id` BIGINT UNSIGNED NOT NULL,
    `action` ENUM('CREATE', 'UPDATE', 'DELETE', 'ROLLBACK') NOT NULL,
    `payload` JSON DEFAULT NULL COMMENT 'Stores the voucher and entries snapshot',
    `user_id` BIGINT UNSIGNED DEFAULT NULL,
    `ip_address` VARCHAR(45) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_voucher_log` (`voucher_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- SAMPLE SEED DATA
-- ---------------------------------------------------------

-- Academy Year
INSERT INTO `academy_years` (`name`, `start_date`, `end_date`, `status`) 
VALUES ('FY 2023-24', '2023-04-01', '2024-03-31', 'Active');

-- Payment Modes
INSERT INTO `payment_modes` (`name`) VALUES 
('Cash'), ('Bank'), ('UPI'), ('Cheque'), ('Card'), ('Online');

-- Core Account Groups
INSERT INTO `account_groups` (`name`, `parent_id`, `nature`, `is_system`) VALUES 
('Current Assets', NULL, 'asset', 1),
('Fixed Assets', NULL, 'asset', 1),
('Current Liabilities', NULL, 'liability', 1),
('Long Term Liabilities', NULL, 'liability', 1),
('Direct Income', NULL, 'income', 1),
('Indirect Income', NULL, 'income', 1),
('Direct Expense', NULL, 'expense', 1),
('Indirect Expense', NULL, 'expense', 1),
('Equity/Capital', NULL, 'equity', 1);

-- Nested Groups Example
INSERT INTO `account_groups` (`name`, `parent_id`, `nature`, `is_system`) VALUES 
('Cash in Hand', 1, 'asset', 1),
('Bank Accounts', 1, 'asset', 1),
('Sundry Debtors', 1, 'asset', 1),
('Sundry Creditors', 3, 'liability', 1);

-- System Ledgers
INSERT INTO `account_ledgers` (`group_id`, `name`, `code`, `is_system`) VALUES 
(10, 'Cash Account', 'CASH001', 1),
(11, 'Main Bank Account', 'BANK001', 1),
(14, 'Default Sales/Fee Ledger', 'FEE001', 1);
