-- Hostel Management Module — Phase 1 (Master Data)
-- New, independent table. Does not modify any existing table.
CREATE TABLE IF NOT EXISTS `hostel_rooms` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `hostel_id` int unsigned NOT NULL,
  `building_id` int unsigned NOT NULL,
  `floor_id` int unsigned NOT NULL,
  `room_number` varchar(50) NOT NULL,
  `room_type` enum('single','double','triple','four_bed','dormitory') NOT NULL DEFAULT 'double',
  `capacity` int unsigned NOT NULL DEFAULT '1',
  `occupancy` int unsigned NOT NULL DEFAULT '0',
  `status` enum('active','inactive','maintenance') NOT NULL DEFAULT 'active',
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_branch_building_room_number` (`fk_branchID`,`building_id`,`room_number`),
  KEY `idx_branch_floor` (`fk_branchID`,`floor_id`),
  KEY `idx_branch_hostel_status` (`fk_branchID`,`hostel_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
