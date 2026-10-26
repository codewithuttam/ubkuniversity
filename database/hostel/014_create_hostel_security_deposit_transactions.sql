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
