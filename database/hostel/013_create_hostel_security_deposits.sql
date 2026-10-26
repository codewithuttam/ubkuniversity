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
