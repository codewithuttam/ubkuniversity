-- ---------------------------------------------------------
-- Staff Leaving / Employee Separation + Final Salary Settlement
-- Version: 2026_10_15_001
--
-- The approved last working day is stored in the EXISTING column
-- staff.date_of_leaving (DATE NULL) - no duplicate column is added and
-- the staff table is not altered. These two tables only hold what the
-- staff row cannot: the separation request/approval workflow and the
-- settlement figures. Audit history goes to the existing activity_logs
-- table (module = 'staff_separation').
--
-- Written / read by:
--   api/staff_separation/*  (StaffSeparationService)
--   HumanResource::generatePayslip() reads staff_separations to refuse
--   regular payroll for months after the last working day.
--
-- Run once per tenant database, after a backup:
--   mysql -u<user> -p <tenant_schema> < database/staff_separation_migration.sql
-- Re-runnable (CREATE TABLE IF NOT EXISTS). Existing tables and data are
-- not touched. Until it is run, the api/staff_separation endpoints answer
-- 503 and every existing HR/payroll screen works exactly as before.
--
-- Rollback (only if no separation has been recorded yet):
--   DROP TABLE IF EXISTS staff_separation_settlements;
--   DROP TABLE IF EXISTS staff_separations;
-- ---------------------------------------------------------

CREATE TABLE IF NOT EXISTS staff_separations (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,
    staff_id INT NOT NULL,

    -- resignation | retirement | termination | contract_expiry | transfer | other
    separation_type VARCHAR(30) NOT NULL,
    reason TEXT NULL,
    notice_date DATE NULL DEFAULT NULL,
    notice_period_days SMALLINT UNSIGNED NULL DEFAULT NULL,
    notice_waived TINYINT(1) NOT NULL DEFAULT 0,
    -- requested / approved last working day; copied to staff.date_of_leaving on approval
    last_working_day DATE NOT NULL,
    remarks TEXT NULL,

    -- draft | approved | settlement_calculated | settlement_approved
    -- | settlement_paid | finalized | rejected | cancelled
    status VARCHAR(30) NOT NULL DEFAULT 'draft',

    -- staff_id while the separation is open (anything but rejected /
    -- cancelled), NULL otherwise: the unique key allows only one open
    -- separation per employee, even under concurrent requests.
    open_staff_id INT NULL DEFAULT NULL,

    -- staff.date_of_leaving before this separation first wrote it, restored
    -- on cancel / reopen so a withdrawn separation leaves no trace on staff.
    previous_date_of_leaving DATE NULL DEFAULT NULL,
    date_of_leaving_applied TINYINT(1) NOT NULL DEFAULT 0,
    -- 1 once a paid settlement was reopened for correction
    is_correction TINYINT(1) NOT NULL DEFAULT 0,

    created_by INT NOT NULL,
    approved_by INT NULL DEFAULT NULL,
    approved_at DATETIME NULL DEFAULT NULL,
    finalized_by INT NULL DEFAULT NULL,
    finalized_at DATETIME NULL DEFAULT NULL,
    closed_reason TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uk_staff_separation_open (open_staff_id),
    KEY idx_staff_separation_branch_status (fk_branchID, status),
    KEY idx_staff_separation_staff (staff_id),
    KEY idx_staff_separation_lwd (fk_branchID, last_working_day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_separation_settlements (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,
    separation_id INT UNSIGNED NOT NULL,
    staff_id INT NOT NULL,

    -- 1, 2, ... per separation (voided drafts keep their number)
    sequence_no SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    -- final | supplementary (calculated after a paid settlement was corrected)
    kind VARCHAR(20) NOT NULL DEFAULT 'final',
    -- calculated | approved | paid | void
    status VARCHAR(20) NOT NULL DEFAULT 'calculated',
    -- separation_id while calculated/approved, NULL once paid/void:
    -- at most one unpaid settlement per separation.
    open_separation_id INT UNSIGNED NULL DEFAULT NULL,

    last_working_day DATE NOT NULL,
    -- first month (YYYY-MM) reconciled against the leaving date
    reconcile_from CHAR(7) NOT NULL,

    total_earnings DECIMAL(12,2) NOT NULL DEFAULT 0,
    total_deductions DECIMAL(12,2) NOT NULL DEFAULT 0,
    -- positive = payable to the employee, negative = recoverable from the employee
    net_amount DECIMAL(12,2) NOT NULL DEFAULT 0,

    -- JSON: month lines (payroll engine output per month), adjustments,
    -- excluded months, notice info. The breakdown shown on the preview.
    calculation TEXT NOT NULL,
    adjustments TEXT NULL,
    excluded_months TEXT NULL,

    calculated_by INT NOT NULL,
    calculated_at DATETIME NOT NULL,
    approved_by INT NULL DEFAULT NULL,
    approved_at DATETIME NULL DEFAULT NULL,

    payment_mode VARCHAR(50) NULL DEFAULT NULL,
    payment_date DATE NULL DEFAULT NULL,
    payment_note TEXT NULL,
    paid_by INT NULL DEFAULT NULL,
    paid_at DATETIME NULL DEFAULT NULL,
    -- JSON list of staff_payslip ids created by this payment
    payslip_ids TEXT NULL,
    expense_id INT NULL DEFAULT NULL,
    transaction_id INT NULL DEFAULT NULL,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uk_settlement_sequence (separation_id, sequence_no),
    UNIQUE KEY uk_settlement_open (open_separation_id),
    KEY idx_settlement_branch_status (fk_branchID, status),
    KEY idx_settlement_staff (staff_id),
    CONSTRAINT fk_settlement_separation FOREIGN KEY (separation_id) REFERENCES staff_separations (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
