-- School ERP Accounting Seed Data
-- Database: school_erp
-- Description: Realistic groups and ledgers for school management

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";

-- ---------------------------------------------------------
-- 1. EXTENDED ACCOUNT GROUPS
-- ---------------------------------------------------------
-- First, ensure core groups exist (from previous schema) or add specific ones
-- Using a temporary variable approach to maintain hierarchy

-- Cleaning up existing if any (optional for seed)
-- DELETE FROM account_ledgers;
-- DELETE FROM account_groups;

INSERT INTO `account_groups` (`id`, `name`, `parent_id`, `nature`, `is_system`) VALUES 
(1, 'Current Assets', NULL, 'asset', 1),
(2, 'Fixed Assets', NULL, 'asset', 1),
(3, 'Current Liabilities', NULL, 'liability', 1),
(4, 'Long Term Liabilities', NULL, 'liability', 1),
(5, 'Direct Income', NULL, 'income', 1),
(6, 'Indirect Income', NULL, 'income', 1),
(7, 'Direct Expense', NULL, 'expense', 1),
(8, 'Indirect Expense', NULL, 'expense', 1),
(9, 'Equity/Capital', NULL, 'equity', 1)
ON DUPLICATE KEY UPDATE name=VALUES(name);

INSERT INTO `account_groups` (`id`, `name`, `parent_id`, `nature`, `is_system`) VALUES 
(10, 'Cash in Hand', 1, 'asset', 1),
(11, 'Bank Accounts', 1, 'asset', 1),
(12, 'Sundry Debtors (Students)', 1, 'asset', 1),
(13, 'Sundry Creditors (Vendors)', 3, 'liability', 1),
(14, 'Provisions & Payables', 3, 'liability', 1),
(15, 'Operational Expenses', 8, 'expense', 0),
(16, 'Administrative Expenses', 8, 'expense', 0),
(17, 'Maintenance & Utilities', 8, 'expense', 0),
(18, 'Academic Fees', 5, 'income', 0)
ON DUPLICATE KEY UPDATE name=VALUES(name);

-- ---------------------------------------------------------
-- 2. ASSET LEDGERS
-- ---------------------------------------------------------
INSERT INTO `account_ledgers` (`group_id`, `name`, `code`, `opening_balance`, `opening_balance_type`, `is_system`) VALUES 
(10, 'Main Cash Account', 'CASH-001', 0.00, 'Dr', 1),
(11, 'State Bank of India', 'BANK-SBI', 0.00, 'Dr', 0),
(11, 'HDFC Bank', 'BANK-HDFC', 0.00, 'Dr', 0),
(11, 'UPI Collection Account', 'BANK-UPI', 0.00, 'Dr', 0),
(12, 'Student Receivable Account', 'DEBT-STUD', 0.00, 'Dr', 1);

-- ---------------------------------------------------------
-- 3. LIABILITY LEDGERS
-- ---------------------------------------------------------
INSERT INTO `account_ledgers` (`group_id`, `name`, `code`, `opening_balance`, `opening_balance_type`, `is_system`) VALUES 
(14, 'Salary Payable Account', 'LIAB-SAL', 0.00, 'Cr', 1),
(13, 'Vendor Payable Account', 'LIAB-VND', 0.00, 'Cr', 1);

-- ---------------------------------------------------------
-- 4. INCOME LEDGERS
-- ---------------------------------------------------------
INSERT INTO `account_ledgers` (`group_id`, `name`, `code`, `is_system`) VALUES 
(18, 'Admission Fee', 'INC-ADM', 0),
(18, 'Tuition Fee', 'INC-TUI', 0),
(18, 'Exam Fee', 'INC-EXM', 0),
(18, 'Transport Fee', 'INC-TRN', 0),
(18, 'Fine Collection', 'INC-FNE', 0),
(6, 'Misc Income', 'INC-MSC', 0);

-- ---------------------------------------------------------
-- 5. EXPENSE LEDGERS
-- ---------------------------------------------------------
-- Direct Expenses
INSERT INTO `account_ledgers` (`group_id`, `name`, `code`, `is_system`) VALUES 
(7, 'Staff Salary Expense', 'EXP-SAL', 0);

-- Utilities & Maintenance (Group 17)
INSERT INTO `account_ledgers` (`group_id`, `name`, `code`, `is_system`) VALUES 
(17, 'Electricity Expense', 'EXP-ELE', 0),
(17, 'Water Expense', 'EXP-WTR', 0),
(17, 'Cleaning Expense', 'EXP-CLN', 0),
(17, 'Maintenance Expense', 'EXP-MNT', 0),
(17, 'Vehicle Maintenance', 'EXP-VMNT', 0),
(17, 'Fuel Expense', 'EXP-FUEL', 0);

-- Admin & Operational (Group 15/16)
INSERT INTO `account_ledgers` (`group_id`, `name`, `code`, `is_system`) VALUES 
(16, 'Internet Expense', 'EXP-INT', 0),
(16, 'Mobile Expense', 'EXP-MOB', 0),
(16, 'Stationery Expense', 'EXP-STN', 0),
(16, 'Printing Expense', 'EXP-PRN', 0),
(16, 'SMS Expense', 'EXP-SMS', 0),
(16, 'Hosting Expense', 'EXP-HST', 0),
(15, 'Misc Expense', 'EXP-MSC', 0);
