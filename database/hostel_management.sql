-- Hostel Management Module — Phase 1 (Master Data)
-- New, independent table. Does not modify any existing table.
CREATE TABLE IF NOT EXISTS `hostels` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `name` varchar(150) NOT NULL,
  `code` varchar(50) DEFAULT NULL,
  `hostel_type` varchar(100) DEFAULT NULL,
  `gender` enum('male','female','co_ed','other') NOT NULL DEFAULT 'co_ed',
  `capacity` int unsigned DEFAULT NULL,
  `warden_staff_id` int DEFAULT NULL,
  `address` varchar(500) DEFAULT NULL,
  `description` varchar(1000) DEFAULT NULL,
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_branch_hostel_name` (`fk_branchID`,`name`),
  KEY `idx_branch_status` (`fk_branchID`,`status`),
  KEY `idx_branch_warden` (`fk_branchID`,`warden_staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Hostel Management Module — Phase 1 (Master Data)
-- New, independent table. Does not modify any existing table.
CREATE TABLE IF NOT EXISTS `hostel_buildings` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `hostel_id` int unsigned NOT NULL,
  `name` varchar(150) NOT NULL,
  `code` varchar(50) DEFAULT NULL,
  `number_of_floors` int unsigned NOT NULL DEFAULT '0',
  `capacity` int unsigned DEFAULT NULL,
  `warden_staff_id` int DEFAULT NULL,
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_branch_hostel_building_name` (`fk_branchID`,`hostel_id`,`name`),
  KEY `idx_branch_hostel` (`fk_branchID`,`hostel_id`),
  KEY `idx_branch_status` (`fk_branchID`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Hostel Management Module — Phase 1 (Master Data)
-- New, independent table. Does not modify any existing table.
CREATE TABLE IF NOT EXISTS `hostel_floors` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `hostel_id` int unsigned NOT NULL,
  `building_id` int unsigned NOT NULL,
  `name` varchar(100) NOT NULL,
  `floor_number` int NOT NULL DEFAULT '0',
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_branch_building_floor_name` (`fk_branchID`,`building_id`,`name`),
  KEY `idx_branch_building` (`fk_branchID`,`building_id`),
  KEY `idx_branch_hostel` (`fk_branchID`,`hostel_id`),
  KEY `idx_branch_status` (`fk_branchID`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;


-- Hostel Management Module — Phase 1 (Master Data)
-- New, independent table. Does not modify any existing table.
CREATE TABLE IF NOT EXISTS `hostel_rooms` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `hostel_id` int unsigned NOT NULL,
  `building_id` int unsigned NOT NULL,
  `floor_id` int unsigned NOT NULL,
  `room_number` varchar(50) NOT NULL,
  `room_type` enum('single','double','triple','four_bed','dormitory') NOT NULL DEFAULT 'double',
  `capacity` int unsigned NOT NULL DEFAULT '1',
  `occupancy` int unsigned NOT NULL DEFAULT '0',
  `status` enum('active','inactive','maintenance') NOT NULL DEFAULT 'active',
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_branch_building_room_number` (`fk_branchID`,`building_id`,`room_number`),
  KEY `idx_branch_floor` (`fk_branchID`,`floor_id`),
  KEY `idx_branch_hostel_status` (`fk_branchID`,`hostel_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Hostel Management Module — Phase 1 (Master Data)
-- New, independent table. Does not modify any existing table.
CREATE TABLE IF NOT EXISTS `hostel_beds` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `hostel_id` int unsigned NOT NULL,
  `building_id` int unsigned NOT NULL,
  `floor_id` int unsigned NOT NULL,
  `room_id` int unsigned NOT NULL,
  `bed_number` varchar(20) NOT NULL,
  `status` enum('available','occupied','reserved','maintenance','blocked') NOT NULL DEFAULT 'available',
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_branch_room_bed_number` (`fk_branchID`,`room_id`,`bed_number`),
  KEY `idx_branch_room_status` (`fk_branchID`,`room_id`,`status`),
  KEY `idx_branch_hostel_status` (`fk_branchID`,`hostel_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Hostel Management Module — Phase 2 (Application -> Allocation -> Transfer -> Exit -> Rejoin)
-- New, independent table. Does not modify any existing table.
-- student_id references students.id and session_id references academy_years.id,
-- matching the existing student_session.session_id / JWT "active_session" convention.
-- No FK constraints are declared, consistent with the asset_* tables in this schema.
CREATE TABLE IF NOT EXISTS `hostel_applications` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `student_id` int NOT NULL,
  `session_id` int NOT NULL,
  `preferred_hostel_id` int unsigned DEFAULT NULL,
  `preferred_room_type` enum('single','double','triple','four_bed','dormitory') DEFAULT NULL,
  `application_date` date NOT NULL,
  `required_from` date NOT NULL,
  `expected_duration` varchar(100) DEFAULT NULL,
  `remarks` varchar(500) DEFAULT NULL,
  `status` enum('pending','approved','rejected','cancelled','allocated','completed') NOT NULL DEFAULT 'pending',
  `decided_by` int DEFAULT NULL,
  `decided_at` datetime DEFAULT NULL,
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_branch_student_session` (`fk_branchID`,`student_id`,`session_id`),
  KEY `idx_branch_status` (`fk_branchID`,`status`),
  KEY `idx_branch_preferred_hostel` (`fk_branchID`,`preferred_hostel_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Hostel Management Module — Phase 2
-- Each row is one stay period for a student within a session. Rows are
-- never overwritten: a transfer closes the row (status='transferred') and
-- inserts a new one; an exit closes the row (status='vacated'); a rejoin
-- inserts a brand new row. This table doubles as the allocation history —
-- no separate hostel_allocation_history table is needed since nothing here
-- is ever mutated away from being a true historical record.
CREATE TABLE IF NOT EXISTS `hostel_allocations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `student_id` int NOT NULL,
  `session_id` int NOT NULL,
  `application_id` int unsigned DEFAULT NULL,
  `hostel_id` int unsigned NOT NULL,
  `building_id` int unsigned NOT NULL,
  `floor_id` int unsigned NOT NULL,
  `room_id` int unsigned NOT NULL,
  `bed_id` int unsigned NOT NULL,
  `allocation_date` date NOT NULL,
  `expected_exit_date` date DEFAULT NULL,
  `actual_exit_date` date DEFAULT NULL,
  `status` enum('active','transferred','vacated','cancelled','completed') NOT NULL DEFAULT 'active',
  `remarks` varchar(500) DEFAULT NULL,
  `allocated_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_branch_student_session_status` (`fk_branchID`,`student_id`,`session_id`,`status`),
  KEY `idx_branch_bed_status` (`fk_branchID`,`bed_id`,`status`),
  KEY `idx_branch_room_status` (`fk_branchID`,`room_id`,`status`),
  KEY `idx_branch_hostel_status` (`fk_branchID`,`hostel_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Hostel Management Module — Phase 2
-- Immutable log of room/bed transfer events. old_allocation_id is the
-- allocation row that was closed; new_allocation_id is the row created for
-- the new bed. The old/new snapshot columns keep the report queryable
-- without joining back through two allocation rows.
CREATE TABLE IF NOT EXISTS `hostel_transfers` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `student_id` int NOT NULL,
  `session_id` int NOT NULL,
  `old_allocation_id` int unsigned NOT NULL,
  `new_allocation_id` int unsigned NOT NULL,
  `old_hostel_id` int unsigned NOT NULL,
  `old_building_id` int unsigned NOT NULL,
  `old_floor_id` int unsigned NOT NULL,
  `old_room_id` int unsigned NOT NULL,
  `old_bed_id` int unsigned NOT NULL,
  `new_hostel_id` int unsigned NOT NULL,
  `new_building_id` int unsigned NOT NULL,
  `new_floor_id` int unsigned NOT NULL,
  `new_room_id` int unsigned NOT NULL,
  `new_bed_id` int unsigned NOT NULL,
  `transfer_date` date NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `remarks` varchar(500) DEFAULT NULL,
  `transferred_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_branch_student` (`fk_branchID`,`student_id`),
  KEY `idx_branch_old_allocation` (`fk_branchID`,`old_allocation_id`),
  KEY `idx_branch_new_allocation` (`fk_branchID`,`new_allocation_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Hostel Management Module — Phase 2
-- Immutable log of exit events, one per closed allocation. Final
-- settlement (Phase 3) is keyed off allocation_id / exit id.
CREATE TABLE IF NOT EXISTS `hostel_exits` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `student_id` int NOT NULL,
  `session_id` int NOT NULL,
  `allocation_id` int unsigned NOT NULL,
  `exit_date` date NOT NULL,
  `exit_type` enum('permanent_exit','temporary_exit','transfer','academic_year_completed','disciplinary_exit','other') NOT NULL DEFAULT 'permanent_exit',
  `exit_reason` varchar(500) DEFAULT NULL,
  `remarks` varchar(500) DEFAULT NULL,
  `approved_by` int DEFAULT NULL,
  `approval_date` datetime DEFAULT NULL,
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_branch_student` (`fk_branchID`,`student_id`),
  KEY `idx_branch_allocation` (`fk_branchID`,`allocation_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Hostel Management Module — Phase 3 (Fees, Security Deposit, Settlement)
-- New, independent table. Does not modify any existing table.
CREATE TABLE IF NOT EXISTS `hostel_fee_types` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `name` varchar(150) NOT NULL,
  `category` enum('admission','recurring','mess','other') NOT NULL,
  `frequency` enum('one_time','monthly','quarterly','half_yearly','annual','custom') NOT NULL DEFAULT 'one_time',
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_branch_feetype_name` (`fk_branchID`,`name`),
  KEY `idx_branch_category_status` (`fk_branchID`,`category`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Hostel Management Module — Phase 3
-- The configurable rate card: an amount for a fee type, scoped by session
-- and optionally hostel/room_type/student_category. hostel_id/room_type
-- NULL = applies to all hostels/room types for that session.
CREATE TABLE IF NOT EXISTS `hostel_fee_structures` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `fee_type_id` int unsigned NOT NULL,
  `session_id` int NOT NULL,
  `hostel_id` int unsigned DEFAULT NULL,
  `room_type` enum('single','double','triple','four_bed','dormitory') DEFAULT NULL,
  `student_category` varchar(100) DEFAULT NULL,
  `amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `effective_from` date NOT NULL,
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_branch_feetype_session_status` (`fk_branchID`,`fee_type_id`,`session_id`,`status`),
  KEY `idx_branch_hostel` (`fk_branchID`,`hostel_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Hostel Management Module — Phase 3
-- One row per generated charge (admission fee is billed once with
-- billing_period_start = allocation_date; recurring/mess fees get one row
-- per billing cycle). The unique key on (allocation_id, fee_type_id,
-- billing_period_start) is what makes fee generation idempotent - running
-- the generator twice for the same period cannot insert a duplicate row.
CREATE TABLE IF NOT EXISTS `hostel_fee_transactions` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `allocation_id` int unsigned NOT NULL,
  `student_id` int NOT NULL,
  `session_id` int NOT NULL,
  `fee_type_id` int unsigned NOT NULL,
  `fee_structure_id` int unsigned DEFAULT NULL,
  `billing_period_start` date NOT NULL,
  `billing_period_end` date DEFAULT NULL,
  `due_date` date NOT NULL,
  `amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `paid_amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `status` enum('pending','partial','paid','waived','cancelled') NOT NULL DEFAULT 'pending',
  `voucher_id` int DEFAULT NULL,
  `remarks` varchar(500) DEFAULT NULL,
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_allocation_feetype_period` (`allocation_id`,`fee_type_id`,`billing_period_start`),
  KEY `idx_branch_student_session` (`fk_branchID`,`student_id`,`session_id`),
  KEY `idx_branch_status` (`fk_branchID`,`status`),
  KEY `idx_branch_due_date` (`fk_branchID`,`due_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Hostel Management Module — Phase 3
-- One row per allocation's refundable security deposit. Running totals
-- (total_deducted / total_refunded) are maintained by
-- HostelSecurityDepositService inside the same transaction as each
-- deduction/refund transaction row, so refundable_amount is always
-- original_amount - total_deducted - total_refunded without a join.
CREATE TABLE IF NOT EXISTS `hostel_security_deposits` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `allocation_id` int unsigned NOT NULL,
  `student_id` int NOT NULL,
  `session_id` int NOT NULL,
  `original_amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `total_deducted` decimal(15,2) NOT NULL DEFAULT '0.00',
  `total_refunded` decimal(15,2) NOT NULL DEFAULT '0.00',
  `status` enum('pending','received','held','partially_deducted','partially_refunded','fully_refunded','forfeited','cancelled') NOT NULL DEFAULT 'pending',
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_allocation` (`allocation_id`),
  KEY `idx_branch_student_session` (`fk_branchID`,`student_id`,`session_id`),
  KEY `idx_branch_status` (`fk_branchID`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
-- Hostel Management Module — Phase 3
-- Immutable ledger of every deposit money movement: the original receipt,
-- every deduction (remarks mandatory - enforced by
-- HostelSecurityDepositService, not just the DB), and every refund
-- (remarks mandatory, multiple partial refunds supported). Never
-- deleted or edited, matching "refund history must never be deleted".
CREATE TABLE IF NOT EXISTS `hostel_security_deposit_transactions` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `deposit_id` int unsigned NOT NULL,
  `type` enum('receipt','deduction','refund') NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `deduction_type` varchar(150) DEFAULT NULL,
  `payment_mode` varchar(50) DEFAULT NULL,
  `reference_no` varchar(100) DEFAULT NULL,
  `remarks` varchar(500) NOT NULL,
  `voucher_id` int DEFAULT NULL,
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_branch_deposit_type` (`fk_branchID`,`deposit_id`,`type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Hostel Management Module — Phase 3
-- One row per hostel exit: a snapshot of outstanding fees vs. refundable
-- deposit at settlement time, plus the net payable/refundable figures
-- shown to the administrator. Recomputed on demand until status is
-- 'completed'; never overwritten once completed.
CREATE TABLE IF NOT EXISTS `hostel_settlements` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `exit_id` int unsigned NOT NULL,
  `allocation_id` int unsigned NOT NULL,
  `student_id` int NOT NULL,
  `session_id` int NOT NULL,
  `pending_fee_amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `pending_mess_amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `other_charges` decimal(15,2) NOT NULL DEFAULT '0.00',
  `total_outstanding` decimal(15,2) NOT NULL DEFAULT '0.00',
  `deposit_original` decimal(15,2) NOT NULL DEFAULT '0.00',
  `deposit_deductions` decimal(15,2) NOT NULL DEFAULT '0.00',
  `deposit_refundable` decimal(15,2) NOT NULL DEFAULT '0.00',
  `final_payable` decimal(15,2) NOT NULL DEFAULT '0.00',
  `final_refundable` decimal(15,2) NOT NULL DEFAULT '0.00',
  `status` enum('pending','partially_settled','completed','disputed','cancelled') NOT NULL DEFAULT 'pending',
  `remarks` varchar(500) DEFAULT NULL,
  `settled_by` int DEFAULT NULL,
  `settled_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_exit` (`exit_id`),
  KEY `idx_branch_allocation` (`fk_branchID`,`allocation_id`),
  KEY `idx_branch_status` (`fk_branchID`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;


-- Hostel Management Module — Phase 3
-- Data seed only (no schema change) into the EXISTING account_ledgers
-- table, exactly mirroring how the Asset module added AST-FIXED /
-- AST-ACCDEP / EXP-DEPR / ITC-AST: new rows keyed by a unique `code`,
-- referencing existing account_groups. No existing ledger row is
-- modified. Uses INSERT ... WHERE NOT EXISTS so this file is safe to
-- re-run.
INSERT INTO account_ledgers (group_id, name, code, opening_balance, opening_balance_type, is_system, branch_id, status)
SELECT 18, 'Hostel Admission Fee', 'HST-ADM', 0.00, 'Dr', 1, 1, 'active'
WHERE NOT EXISTS (SELECT 1 FROM account_ledgers WHERE code = 'HST-ADM');

INSERT INTO account_ledgers (group_id, name, code, opening_balance, opening_balance_type, is_system, branch_id, status)
SELECT 18, 'Hostel Fee', 'HST-FEE', 0.00, 'Dr', 1, 1, 'active'
WHERE NOT EXISTS (SELECT 1 FROM account_ledgers WHERE code = 'HST-FEE');

INSERT INTO account_ledgers (group_id, name, code, opening_balance, opening_balance_type, is_system, branch_id, status)
SELECT 18, 'Hostel Mess Fee', 'HST-MESS', 0.00, 'Dr', 1, 1, 'active'
WHERE NOT EXISTS (SELECT 1 FROM account_ledgers WHERE code = 'HST-MESS');

INSERT INTO account_ledgers (group_id, name, code, opening_balance, opening_balance_type, is_system, branch_id, status)
SELECT 14, 'Hostel Security Deposit Payable', 'HST-DEP', 0.00, 'Dr', 1, 1, 'active'
WHERE NOT EXISTS (SELECT 1 FROM account_ledgers WHERE code = 'HST-DEP');

INSERT INTO account_ledgers (group_id, name, code, opening_balance, opening_balance_type, is_system, branch_id, status)
SELECT 6, 'Hostel Deposit Forfeiture Income', 'HST-DEDN', 0.00, 'Dr', 1, 1, 'active'
WHERE NOT EXISTS (SELECT 1 FROM account_ledgers WHERE code = 'HST-DEDN');

-- Hostel Management Module — Phase 4 (Mess, Attendance, Leave, Outpass,
-- Complaints, Visitors, Staff, Inventory, Room Inspection)
-- New, independent tables. Do not modify any existing table.
CREATE TABLE IF NOT EXISTS `hostel_mess` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `hostel_id` int unsigned DEFAULT NULL,
  `name` varchar(150) NOT NULL,
  `description` varchar(500) DEFAULT NULL,
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_branch_hostel_status` (`fk_branchID`,`hostel_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `hostel_mess_plans` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `mess_id` int unsigned NOT NULL,
  `name` varchar(150) NOT NULL,
  `description` varchar(500) DEFAULT NULL,
  `fee_type_id` int unsigned DEFAULT NULL,
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_branch_mess_status` (`fk_branchID`,`mess_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `hostel_mess_enrollments` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `student_id` int NOT NULL,
  `session_id` int NOT NULL,
  `allocation_id` int unsigned NOT NULL,
  `mess_id` int unsigned NOT NULL,
  `plan_id` int unsigned NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date DEFAULT NULL,
  `status` enum('active','cancelled','completed') NOT NULL DEFAULT 'active',
  `remarks` varchar(500) DEFAULT NULL,
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_branch_allocation_status` (`fk_branchID`,`allocation_id`,`status`),
  KEY `idx_branch_student_session` (`fk_branchID`,`student_id`,`session_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;


-- Hostel Management Module — Phase 4
-- Unique key on (allocation_id, attendance_date) makes marking attendance
-- idempotent - re-marking the same day updates via upsert, never
-- duplicates.
CREATE TABLE IF NOT EXISTS `hostel_attendance` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `allocation_id` int unsigned NOT NULL,
  `student_id` int NOT NULL,
  `room_id` int unsigned NOT NULL,
  `bed_id` int unsigned NOT NULL,
  `attendance_date` date NOT NULL,
  `status` enum('present','absent','leave','outing','late_return') NOT NULL DEFAULT 'present',
  `remarks` varchar(500) DEFAULT NULL,
  `marked_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_allocation_date` (`allocation_id`,`attendance_date`),
  KEY `idx_branch_date_status` (`fk_branchID`,`attendance_date`,`status`),
  KEY `idx_branch_room_date` (`fk_branchID`,`room_id`,`attendance_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;


-- Hostel Management Module — Phase 4
CREATE TABLE IF NOT EXISTS `hostel_leave_types` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `name` varchar(100) NOT NULL,
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_branch_leavetype_name` (`fk_branchID`,`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `hostel_leaves` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `student_id` int NOT NULL,
  `allocation_id` int unsigned NOT NULL,
  `leave_type_id` int unsigned NOT NULL,
  `from_date` date NOT NULL,
  `to_date` date NOT NULL,
  `reason` varchar(500) DEFAULT NULL,
  `destination` varchar(255) DEFAULT NULL,
  `parent_contact` varchar(50) DEFAULT NULL,
  `expected_return` datetime DEFAULT NULL,
  `actual_return` datetime DEFAULT NULL,
  `status` enum('pending','approved','rejected','cancelled','returned','overdue') NOT NULL DEFAULT 'pending',
  `remarks` varchar(500) DEFAULT NULL,
  `approved_by` int DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_branch_student_status` (`fk_branchID`,`student_id`,`status`),
  KEY `idx_branch_allocation` (`fk_branchID`,`allocation_id`),
  KEY `idx_branch_status_return` (`fk_branchID`,`status`,`expected_return`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Hostel Management Module — Phase 4
CREATE TABLE IF NOT EXISTS `hostel_outpasses` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `student_id` int NOT NULL,
  `allocation_id` int unsigned NOT NULL,
  `outpass_type` varchar(100) NOT NULL,
  `destination` varchar(255) DEFAULT NULL,
  `reason` varchar(500) DEFAULT NULL,
  `out_datetime` datetime NOT NULL,
  `expected_return` datetime NOT NULL,
  `actual_return` datetime DEFAULT NULL,
  `status` enum('pending','approved','rejected','returned','overdue','cancelled') NOT NULL DEFAULT 'pending',
  `remarks` varchar(500) DEFAULT NULL,
  `approved_by` int DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_branch_student_status` (`fk_branchID`,`student_id`,`status`),
  KEY `idx_branch_status_return` (`fk_branchID`,`status`,`expected_return`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Hostel Management Module — Phase 4
CREATE TABLE IF NOT EXISTS `hostel_complaints` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `student_id` int DEFAULT NULL,
  `allocation_id` int unsigned DEFAULT NULL,
  `hostel_id` int unsigned NOT NULL,
  `room_id` int unsigned DEFAULT NULL,
  `category` enum('electrical','plumbing','cleaning','food','security','internet','furniture','room','maintenance','other') NOT NULL,
  `description` varchar(1000) NOT NULL,
  `priority` enum('low','medium','high','urgent') NOT NULL DEFAULT 'medium',
  `status` enum('open','assigned','in_progress','resolved','closed','rejected') NOT NULL DEFAULT 'open',
  `assigned_staff_id` int DEFAULT NULL,
  `resolution` varchar(1000) DEFAULT NULL,
  `resolution_date` datetime DEFAULT NULL,
  `remarks` varchar(500) DEFAULT NULL,
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_branch_hostel_status` (`fk_branchID`,`hostel_id`,`status`),
  KEY `idx_branch_assigned` (`fk_branchID`,`assigned_staff_id`),
  KEY `idx_branch_student` (`fk_branchID`,`student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Hostel Management Module — Phase 4
CREATE TABLE IF NOT EXISTS `hostel_visitors` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `student_id` int NOT NULL,
  `allocation_id` int unsigned DEFAULT NULL,
  `visitor_name` varchar(150) NOT NULL,
  `relation` varchar(100) DEFAULT NULL,
  `mobile` varchar(20) DEFAULT NULL,
  `id_proof` varchar(100) DEFAULT NULL,
  `visit_date` date NOT NULL,
  `entry_time` datetime DEFAULT NULL,
  `exit_time` datetime DEFAULT NULL,
  `purpose` varchar(500) DEFAULT NULL,
  `approved_by` int DEFAULT NULL,
  `remarks` varchar(500) DEFAULT NULL,
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_branch_student_date` (`fk_branchID`,`student_id`,`visit_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Hostel Management Module — Phase 4
-- References the EXISTING staff table (staff.id) - no duplicate employee
-- records are created for wardens/caretakers/etc.
CREATE TABLE IF NOT EXISTS `hostel_staff_assignments` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `staff_id` int NOT NULL,
  `hostel_id` int unsigned NOT NULL,
  `building_id` int unsigned DEFAULT NULL,
  `role` enum('warden','assistant_warden','supervisor','caretaker','security','mess_manager','other') NOT NULL,
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `assigned_from` date NOT NULL,
  `assigned_to` date DEFAULT NULL,
  `remarks` varchar(500) DEFAULT NULL,
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_branch_hostel_status` (`fk_branchID`,`hostel_id`,`status`),
  KEY `idx_branch_staff` (`fk_branchID`,`staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Hostel Management Module — Phase 4
CREATE TABLE IF NOT EXISTS `hostel_inventory_items` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `hostel_id` int unsigned DEFAULT NULL,
  `name` varchar(150) NOT NULL,
  `category` varchar(100) DEFAULT NULL,
  `unit` varchar(50) DEFAULT NULL,
  `total_quantity` int unsigned NOT NULL DEFAULT '0',
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_branch_hostel_status` (`fk_branchID`,`hostel_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `hostel_inventory_assignments` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `item_id` int unsigned NOT NULL,
  `room_id` int unsigned DEFAULT NULL,
  `student_id` int DEFAULT NULL,
  `allocation_id` int unsigned DEFAULT NULL,
  `quantity` int unsigned NOT NULL DEFAULT '1',
  `issue_date` date NOT NULL,
  `return_date` date DEFAULT NULL,
  `condition_at_issue` enum('new','good','fair','poor','damaged') DEFAULT 'good',
  `condition_at_return` enum('new','good','fair','poor','damaged') DEFAULT NULL,
  `status` enum('issued','returned','lost','damaged') NOT NULL DEFAULT 'issued',
  `damage_notes` varchar(500) DEFAULT NULL,
  `remarks` varchar(500) DEFAULT NULL,
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_branch_item_status` (`fk_branchID`,`item_id`,`status`),
  KEY `idx_branch_room` (`fk_branchID`,`room_id`),
  KEY `idx_branch_student_status` (`fk_branchID`,`student_id`,`status`),
  KEY `idx_branch_allocation` (`fk_branchID`,`allocation_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Hostel Management Module — Phase 4
-- Typically run during exit; feeds into HostelSecurityDepositService's
-- deduction decision (damage_amount is informational - the actual
-- deduction is still recorded explicitly and separately with its own
-- mandatory remark, matching section 20's requirement).
CREATE TABLE IF NOT EXISTS `hostel_room_inspections` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `allocation_id` int unsigned NOT NULL,
  `room_id` int unsigned NOT NULL,
  `exit_id` int unsigned DEFAULT NULL,
  `inspection_date` date NOT NULL,
  `inventory_check_status` enum('ok','issue') DEFAULT NULL,
  `furniture_check_status` enum('ok','issue') DEFAULT NULL,
  `electrical_check_status` enum('ok','issue') DEFAULT NULL,
  `cleaning_check_status` enum('ok','issue') DEFAULT NULL,
  `damage_check_status` enum('ok','issue') DEFAULT NULL,
  `damage_amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `status` enum('pending','completed') NOT NULL DEFAULT 'pending',
  `remarks` varchar(1000) DEFAULT NULL,
  `inspector_id` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_branch_allocation` (`fk_branchID`,`allocation_id`),
  KEY `idx_branch_room` (`fk_branchID`,`room_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

