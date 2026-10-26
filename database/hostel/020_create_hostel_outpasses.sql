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
