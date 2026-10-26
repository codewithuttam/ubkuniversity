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
