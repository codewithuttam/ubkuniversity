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
