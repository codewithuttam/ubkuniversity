-- Hostel Management Module — Phase 1 (Master Data)
-- New, independent table. Does not modify any existing table.
CREATE TABLE IF NOT EXISTS `hostel_beds` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `hostel_id` int unsigned NOT NULL,
  `building_id` int unsigned NOT NULL,
  `floor_id` int unsigned NOT NULL,
  `room_id` int unsigned NOT NULL,
  `bed_number` varchar(20) NOT NULL,
  `status` enum('available','occupied','reserved','maintenance','blocked') NOT NULL DEFAULT 'available',
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_branch_room_bed_number` (`fk_branchID`,`room_id`,`bed_number`),
  KEY `idx_branch_room_status` (`fk_branchID`,`room_id`,`status`),
  KEY `idx_branch_hostel_status` (`fk_branchID`,`hostel_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
