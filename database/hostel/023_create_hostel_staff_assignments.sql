-- Hostel Management Module — Phase 4
-- References the EXISTING staff table (staff.id) - no duplicate employee
-- records are created for wardens/caretakers/etc.
CREATE TABLE IF NOT EXISTS `hostel_staff_assignments` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `staff_id` int NOT NULL,
  `hostel_id` int unsigned NOT NULL,
  `building_id` int unsigned DEFAULT NULL,
  `role` enum('warden','assistant_warden','supervisor','caretaker','security','mess_manager','other') NOT NULL,
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `assigned_from` date NOT NULL,
  `assigned_to` date DEFAULT NULL,
  `remarks` varchar(500) DEFAULT NULL,
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_branch_hostel_status` (`fk_branchID`,`hostel_id`,`status`),
  KEY `idx_branch_staff` (`fk_branchID`,`staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
