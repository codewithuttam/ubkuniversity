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
