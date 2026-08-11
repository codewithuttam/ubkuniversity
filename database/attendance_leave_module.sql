-- ===========================================================
-- Attendance + Leave + Holiday + Penalty module
-- Run once per tenant school_* database (and against the
-- new-school provisioning template). Not auto-applied by this
-- codebase - no CI migrations system exists here.
-- ===========================================================

-- ---------------------------------------------------------
-- 0. staff_leave_request.status - widen enum
-- Description: cancelLeaveRequest() needs a 'cancelled' state.
-- Existing values (pending/approved/declined) and all existing
-- code that reads/writes them are unaffected - this only adds
-- a new allowed value.
-- ---------------------------------------------------------

ALTER TABLE staff_leave_request
    MODIFY COLUMN status ENUM('pending','approved','declined','cancelled') NOT NULL;

-- ---------------------------------------------------------
-- 1. staff_leave_balance
-- Description: Table to store staff leave balance
-- ---------------------------------------------------------


CREATE TABLE staff_leave_balance (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,
    staff_id INT NOT NULL,
    leave_type_id INT NOT NULL,

    leave_year SMALLINT UNSIGNED NOT NULL,

    opening_balance DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    credited_days DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    used_days DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    adjustment_days DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    balance_days DECIMAL(6,2) NOT NULL DEFAULT 0.00,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_staff_leave_year (
        fk_branchID,
        staff_id,
        leave_type_id,
        leave_year
    ),

    KEY idx_branch_staff (
        fk_branchID,
        staff_id
    ),

    KEY idx_leave_type (
        leave_type_id
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- ---------------------------------------------------------
-- 2. office_shifts - add attendance rule window columns
-- Description: Staff already carry a per-staff shift
-- (staff.shift_id -> office_shifts.office_shift_id), set during
-- staff creation, so late/half-day/early-leave windows belong on
-- the shift, not on a single branch-wide row. This replaces the
-- standalone attendance_rules table (dropped below). Existing
-- columns (office_shift_id, fk_branchID, shift_name, start_time,
-- end_time, shift_start_from, shift_start_to, shift_end_from,
-- shift_end_to, created_at) are untouched - only new columns are
-- added. office_start_time is not duplicated here: the existing
-- start_time column already serves that purpose.
-- ---------------------------------------------------------

ALTER TABLE office_shifts
    ADD COLUMN late_from_time TIME NULL DEFAULT NULL AFTER shift_end_to,
    ADD COLUMN late_to_time TIME NULL DEFAULT NULL AFTER late_from_time,
    ADD COLUMN half_day_from_time TIME NULL DEFAULT NULL AFTER late_to_time,
    ADD COLUMN early_leave_before_time TIME NULL DEFAULT NULL AFTER half_day_from_time;

-- Table this replaces - safe to drop once no environment still has
-- rows depending on it (drop only after this ALTER has run
-- everywhere attendance_rules exists).
DROP TABLE IF EXISTS attendance_rules;


-- ---------------------------------------------------------
-- 3. attendance_rule_penalties
-- Description: Master table for attendance rules penalties
-- ---------------------------------------------------------

CREATE TABLE attendance_rule_penalties (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,

    rule_type ENUM(
        'late',
        'half_day',
        'early_leave'
    ) NOT NULL,

    occurrence_count INT UNSIGNED NOT NULL,

    deduction_days DECIMAL(5,2) NOT NULL DEFAULT 0.00,

    period_type ENUM(
        'monthly',
        'yearly'
    ) NOT NULL DEFAULT 'monthly',

    is_active ENUM('yes','no') NOT NULL DEFAULT 'yes',

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_branch_penalty_rule (
        fk_branchID,
        rule_type,
        occurrence_count,
        period_type
    ),

    KEY idx_branch_rule_type (
        fk_branchID,
        rule_type,
        is_active
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------
-- 4. attendance_summary
-- Description: Table to store attendance summary
-- ---------------------------------------------------------

CREATE TABLE attendance_summary (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,
    staff_id INT NOT NULL,

    attendance_month TINYINT UNSIGNED NOT NULL,
    attendance_year SMALLINT UNSIGNED NOT NULL,

    present_days DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    absent_days DECIMAL(5,2) NOT NULL DEFAULT 0.00,

    paid_leave_days DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    unpaid_leave_days DECIMAL(5,2) NOT NULL DEFAULT 0.00,

    late_count INT UNSIGNED NOT NULL DEFAULT 0,
    halfday_count INT UNSIGNED NOT NULL DEFAULT 0,
    early_leave_count INT UNSIGNED NOT NULL DEFAULT 0,

    penalty_days DECIMAL(5,2) NOT NULL DEFAULT 0.00,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_staff_month (
        fk_branchID,
        staff_id,
        attendance_month,
        attendance_year
    ),

    KEY idx_branch_month (
        fk_branchID,
        attendance_year,
        attendance_month
    ),

    KEY idx_staff (
        staff_id
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------
-- 5. attendance_penalties
-- Description: Table to store attendance penalties
-- ---------------------------------------------------------

CREATE TABLE attendance_penalties (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,
    staff_id INT NOT NULL,

    attendance_month TINYINT UNSIGNED NOT NULL,
    attendance_year SMALLINT UNSIGNED NOT NULL,

    rule_type ENUM(
        'late',
        'half_day',
        'early_leave'
    ) NOT NULL,

    occurrence_count INT UNSIGNED NOT NULL DEFAULT 0,

    deduction_days DECIMAL(5,2) NOT NULL DEFAULT 0.00,

    remarks VARCHAR(500) NULL,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_staff_month_rule (
        fk_branchID,
        staff_id,
        attendance_month,
        attendance_year,
        rule_type
    ),

    KEY idx_staff_month (
        fk_branchID,
        staff_id,
        attendance_year,
        attendance_month
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------
-- 6. holiday_roles
-- Description: Role-scoping for holidays. A holiday with zero
-- rows here applies to every staff member in the branch
-- (matches current behavior of the untouched `holidays` table).
-- Only add rows when a holiday should be restricted to specific
-- roles (e.g. teaching staff only).
-- ---------------------------------------------------------

CREATE TABLE holiday_roles (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,

    holiday_id INT NOT NULL,
    role_id INT NOT NULL,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_holiday_role (
        holiday_id,
        role_id
    ),

    KEY idx_holiday (
        holiday_id
    ),

    KEY idx_role (
        role_id
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------
-- 7. leave_type_rules
-- Description: Per-branch configuration for a leave_types row
-- (yearly limit, monthly credit, carry forward, approval,
-- paid/unpaid). Kept separate so `leave_types` itself is not
-- altered. One row per (fk_branchID, leave_type_id).
-- ---------------------------------------------------------

CREATE TABLE leave_type_rules (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,
    leave_type_id INT NOT NULL,

    yearly_limit DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    monthly_credit DECIMAL(5,2) NOT NULL DEFAULT 0.00,

    carry_forward ENUM('yes','no') NOT NULL DEFAULT 'no',
    max_carry_forward DECIMAL(5,2) NOT NULL DEFAULT 0.00,

    approval_required ENUM('yes','no') NOT NULL DEFAULT 'yes',
    is_paid ENUM('yes','no') NOT NULL DEFAULT 'yes',
    is_active ENUM('yes','no') NOT NULL DEFAULT 'yes',

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_branch_leave_type (
        fk_branchID,
        leave_type_id
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
