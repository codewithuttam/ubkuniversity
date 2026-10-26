-- Hostel Management Module — Phase 4
CREATE TABLE IF NOT EXISTS `hostel_complaints` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `student_id` int DEFAULT NULL,
  `allocation_id` int unsigned DEFAULT NULL,
  `hostel_id` int unsigned NOT NULL,
  `room_id` int unsigned DEFAULT NULL,
  `category` enum('electrical','plumbing','cleaning','food','security','internet','furniture','room','maintenance','other') NOT NULL,
  `description` varchar(1000) NOT NULL,
  `priority` enum('low','medium','high','urgent') NOT NULL DEFAULT 'medium',
  `status` enum('open','assigned','in_progress','resolved','closed','rejected') NOT NULL DEFAULT 'open',
  `assigned_staff_id` int DEFAULT NULL,
  `resolution` varchar(1000) DEFAULT NULL,
  `resolution_date` datetime DEFAULT NULL,
  `remarks` varchar(500) DEFAULT NULL,
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_branch_hostel_status` (`fk_branchID`,`hostel_id`,`status`),
  KEY `idx_branch_assigned` (`fk_branchID`,`assigned_staff_id`),
  KEY `idx_branch_student` (`fk_branchID`,`student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
