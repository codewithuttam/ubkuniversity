-- Hostel Management Module — Phase 1 (Master Data)
-- New, independent table. Does not modify any existing table.
CREATE TABLE IF NOT EXISTS `hostels` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `name` varchar(150) NOT NULL,
  `code` varchar(50) DEFAULT NULL,
  `hostel_type` varchar(100) DEFAULT NULL,
  `gender` enum('male','female','co_ed','other') NOT NULL DEFAULT 'co_ed',
  `capacity` int unsigned DEFAULT NULL,
  `warden_staff_id` int DEFAULT NULL,
  `address` varchar(500) DEFAULT NULL,
  `description` varchar(1000) DEFAULT NULL,
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_branch_hostel_name` (`fk_branchID`,`name`),
  KEY `idx_branch_status` (`fk_branchID`,`status`),
  KEY `idx_branch_warden` (`fk_branchID`,`warden_staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
