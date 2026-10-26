-- Hostel Management Module — Phase 4
-- Unique key on (allocation_id, attendance_date) makes marking attendance
-- idempotent - re-marking the same day updates via upsert, never
-- duplicates.
CREATE TABLE IF NOT EXISTS `hostel_attendance` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `allocation_id` int unsigned NOT NULL,
  `student_id` int NOT NULL,
  `room_id` int unsigned NOT NULL,
  `bed_id` int unsigned NOT NULL,
  `attendance_date` date NOT NULL,
  `status` enum('present','absent','leave','outing','late_return') NOT NULL DEFAULT 'present',
  `remarks` varchar(500) DEFAULT NULL,
  `marked_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_allocation_date` (`allocation_id`,`attendance_date`),
  KEY `idx_branch_date_status` (`fk_branchID`,`attendance_date`,`status`),
  KEY `idx_branch_room_date` (`fk_branchID`,`room_id`,`attendance_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
