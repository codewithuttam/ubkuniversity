-- Hostel Management Module — Phase 2
-- Each row is one stay period for a student within a session. Rows are
-- never overwritten: a transfer closes the row (status='transferred') and
-- inserts a new one; an exit closes the row (status='vacated'); a rejoin
-- inserts a brand new row. This table doubles as the allocation history —
-- no separate hostel_allocation_history table is needed since nothing here
-- is ever mutated away from being a true historical record.
CREATE TABLE IF NOT EXISTS `hostel_allocations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `student_id` int NOT NULL,
  `session_id` int NOT NULL,
  `application_id` int unsigned DEFAULT NULL,
  `hostel_id` int unsigned NOT NULL,
  `building_id` int unsigned NOT NULL,
  `floor_id` int unsigned NOT NULL,
  `room_id` int unsigned NOT NULL,
  `bed_id` int unsigned NOT NULL,
  `allocation_date` date NOT NULL,
  `expected_exit_date` date DEFAULT NULL,
  `actual_exit_date` date DEFAULT NULL,
  `status` enum('active','transferred','vacated','cancelled','completed') NOT NULL DEFAULT 'active',
  `remarks` varchar(500) DEFAULT NULL,
  `allocated_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_branch_student_session_status` (`fk_branchID`,`student_id`,`session_id`,`status`),
  KEY `idx_branch_bed_status` (`fk_branchID`,`bed_id`,`status`),
  KEY `idx_branch_room_status` (`fk_branchID`,`room_id`,`status`),
  KEY `idx_branch_hostel_status` (`fk_branchID`,`hostel_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
