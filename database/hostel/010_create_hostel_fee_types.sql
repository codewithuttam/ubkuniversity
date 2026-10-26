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
