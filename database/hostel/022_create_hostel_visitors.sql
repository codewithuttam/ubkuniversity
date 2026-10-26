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
