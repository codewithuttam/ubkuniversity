-- Hostel Management Module — Phase 1 (Master Data)
-- New, independent table. Does not modify any existing table.
CREATE TABLE IF NOT EXISTS `hostel_buildings` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `hostel_id` int unsigned NOT NULL,
  `name` varchar(150) NOT NULL,
  `code` varchar(50) DEFAULT NULL,
  `number_of_floors` int unsigned NOT NULL DEFAULT '0',
  `capacity` int unsigned DEFAULT NULL,
  `warden_staff_id` int DEFAULT NULL,
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_branch_hostel_building_name` (`fk_branchID`,`hostel_id`,`name`),
  KEY `idx_branch_hostel` (`fk_branchID`,`hostel_id`),
  KEY `idx_branch_status` (`fk_branchID`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
