-- ===========================================================
-- Historical shift/rule resolution for attendance + payroll
-- Run once per tenant school_* database (and against the
-- new-school provisioning template). Not auto-applied by this
-- codebase - no CI migrations system exists here. All statements
-- are idempotent (IF NOT EXISTS / NOT EXISTS guards) so this file
-- is safe to re-run.
--
-- Problem: AttendanceService historically read staff.shift_id and
-- office_shifts "live" - editing a shift's timing, or reassigning a
-- staff member to a different shift, silently rewrote the meaning of
-- attendance already recorded in the past. These two tables make
-- both shift rules (shift_versions) and staff->shift assignment
-- (staff_shift_history) effective-dated, so a date always resolves
-- to the rule that was actually in force on that date.
-- ===========================================================

-- ---------------------------------------------------------
-- 1. shift_versions
-- Description: Effective-dated snapshots of an office_shifts row's
-- timing/rule columns. office_shifts itself keeps holding the
-- *current* configuration (existing create/edit/list screens stay
-- untouched); this table is the append-only history of every
-- configuration that shift has ever had. A row with
-- effective_to IS NULL is the currently-active version.
-- ---------------------------------------------------------

CREATE TABLE IF NOT EXISTS shift_versions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,
    office_shift_id INT NOT NULL,

    start_time TIME NOT NULL,
    end_time TIME NULL DEFAULT NULL,
    late_from_time TIME NULL DEFAULT NULL,
    late_to_time TIME NULL DEFAULT NULL,
    half_day_from_time TIME NULL DEFAULT NULL,
    early_leave_before_time TIME NULL DEFAULT NULL,

    effective_from DATE NOT NULL,
    effective_to DATE NULL DEFAULT NULL,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INT NULL DEFAULT NULL,

    PRIMARY KEY (id),

    KEY idx_shift_effective (
        office_shift_id,
        effective_from
    ),

    KEY idx_branch_shift (
        fk_branchID,
        office_shift_id
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------
-- 2. staff_shift_history
-- Description: Effective-dated periods of staff -> shift
-- assignment. staff.shift_id keeps holding the *current* assignment
-- (existing screens/exports stay untouched); this table is the
-- append-only history of every shift that staff member has been
-- assigned to. A row with effective_to IS NULL is the currently
-- active assignment. shift_id stores the "primary" shift (the same
-- one AttendanceService has always effectively used - see
-- primary_shift_id() in shift_helper.php - even though
-- staff.shift_id itself may be a legacy comma-separated list).
-- ---------------------------------------------------------

CREATE TABLE IF NOT EXISTS staff_shift_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,
    staff_id INT NOT NULL,
    shift_id INT NOT NULL,

    effective_from DATE NOT NULL,
    effective_to DATE NULL DEFAULT NULL,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INT NULL DEFAULT NULL,

    PRIMARY KEY (id),

    KEY idx_staff_effective (
        staff_id,
        effective_from
    ),

    KEY idx_branch_staff (
        fk_branchID,
        staff_id
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------
-- 3. staff_attendance - optional applied-rule reference
-- Description: Records which shift_versions row was actually used
-- to classify a given attendance row, for audit/dispute resolution.
-- Nullable and never read as a source of truth - the classification
-- can always be reproduced from shift_versions/staff_shift_history
-- alone. Distinct from the existing staff_attendance.shift_id column
-- (used by the legacy multi-shift punch flow in api/staff/Attendence.php)
-- which this module does not touch.
-- ---------------------------------------------------------

SET @col_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'staff_attendance'
      AND COLUMN_NAME = 'shift_version_id'
);

SET @ddl = IF(
    @col_exists = 0,
    'ALTER TABLE staff_attendance ADD COLUMN shift_version_id INT UNSIGNED NULL DEFAULT NULL AFTER staff_attendance_type_id, ADD KEY idx_shift_version (shift_version_id)',
    'SELECT 1'
);

PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------
-- 4. Backfill: shift_versions
-- Description: Every existing office_shifts row gets an initial
-- open-ended version made of its current columns, so
-- resolveApplicable() has something to find for shifts that predate
-- this feature. effective_from uses the shift's own created_at date
-- since that is the only reliable signal of "when this configuration
-- began" - per the fallback rule documented in editstaffbasicdetails()/
-- addshift(), a historical date is never invented beyond what the
-- existing data can support.
--
-- office_shifts.start_time/end_time are legacy TEXT columns holding
-- 12-hour strings ("11:00 AM"), not TIME values - STR_TO_DATE(...,
-- '%h:%i %p') converts them the same way AttendanceService's own
-- strtotime()-based parsing already does. office_shifts.created_at is
-- a non-nullable varchar that is '' (not NULL) for shifts created
-- before that column was populated, so NULLIF(..., '') is required
-- before COALESCE can fall back to NOW() - COALESCE alone does not
-- treat '' as missing.
-- ---------------------------------------------------------

INSERT INTO shift_versions (
    fk_branchID, office_shift_id, start_time, end_time,
    late_from_time, late_to_time, half_day_from_time, early_leave_before_time,
    effective_from, effective_to, created_at, created_by
)
SELECT
    os.fk_branchID,
    os.office_shift_id,
    STR_TO_DATE(os.start_time, '%h:%i %p'),
    STR_TO_DATE(os.end_time, '%h:%i %p'),
    os.late_from_time,
    os.late_to_time,
    os.half_day_from_time,
    os.early_leave_before_time,
    DATE(COALESCE(NULLIF(os.created_at, ''), NOW())),
    NULL,
    NOW(),
    NULL
FROM office_shifts os
WHERE NOT EXISTS (
    SELECT 1 FROM shift_versions sv WHERE sv.office_shift_id = os.office_shift_id
);

-- ---------------------------------------------------------
-- 5. Backfill: staff_shift_history
-- Description: Every existing staff row with a shift assigned gets
-- an initial open-ended assignment. effective_from uses
-- date_of_joining when available (the most defensible "assigned
-- since" date this system actually has), falling back to today when
-- it isn't set - this fallback is deliberate, not a guess: see
-- section 17 of the task spec this module implements.
-- ---------------------------------------------------------

INSERT INTO staff_shift_history (
    fk_branchID, staff_id, shift_id, effective_from, effective_to, created_at, created_by
)
SELECT
    s.fk_branchID,
    s.id,
    CAST(SUBSTRING_INDEX(s.shift_id, ',', 1) AS UNSIGNED),
    COALESCE(s.date_of_joining, CURDATE()),
    NULL,
    NOW(),
    NULL
FROM staff s
WHERE s.shift_id IS NOT NULL
  AND s.shift_id != ''
  AND CAST(SUBSTRING_INDEX(s.shift_id, ',', 1) AS UNSIGNED) > 0
  AND NOT EXISTS (
      SELECT 1 FROM staff_shift_history ssh WHERE ssh.staff_id = s.id
  );
