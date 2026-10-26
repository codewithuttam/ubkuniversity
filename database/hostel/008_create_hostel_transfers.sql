-- Hostel Management Module — Phase 2
-- Immutable log of room/bed transfer events. old_allocation_id is the
-- allocation row that was closed; new_allocation_id is the row created for
-- the new bed. The old/new snapshot columns keep the report queryable
-- without joining back through two allocation rows.
CREATE TABLE IF NOT EXISTS `hostel_transfers` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `student_id` int NOT NULL,
  `session_id` int NOT NULL,
  `old_allocation_id` int unsigned NOT NULL,
  `new_allocation_id` int unsigned NOT NULL,
  `old_hostel_id` int unsigned NOT NULL,
  `old_building_id` int unsigned NOT NULL,
  `old_floor_id` int unsigned NOT NULL,
  `old_room_id` int unsigned NOT NULL,
  `old_bed_id` int unsigned NOT NULL,
  `new_hostel_id` int unsigned NOT NULL,
  `new_building_id` int unsigned NOT NULL,
  `new_floor_id` int unsigned NOT NULL,
  `new_room_id` int unsigned NOT NULL,
  `new_bed_id` int unsigned NOT NULL,
  `transfer_date` date NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `remarks` varchar(500) DEFAULT NULL,
  `transferred_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_branch_student` (`fk_branchID`,`student_id`),
  KEY `idx_branch_old_allocation` (`fk_branchID`,`old_allocation_id`),
  KEY `idx_branch_new_allocation` (`fk_branchID`,`new_allocation_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
