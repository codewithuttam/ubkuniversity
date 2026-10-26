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
