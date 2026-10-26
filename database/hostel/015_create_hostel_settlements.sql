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
