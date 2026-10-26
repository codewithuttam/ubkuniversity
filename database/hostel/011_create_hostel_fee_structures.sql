-- Hostel Management Module — Phase 3
-- The configurable rate card: an amount for a fee type, scoped by session
-- and optionally hostel/room_type/student_category. hostel_id/room_type
-- NULL = applies to all hostels/room types for that session.
CREATE TABLE IF NOT EXISTS `hostel_fee_structures` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `fee_type_id` int unsigned NOT NULL,
  `session_id` int NOT NULL,
  `hostel_id` int unsigned DEFAULT NULL,
  `room_type` enum('single','double','triple','four_bed','dormitory') DEFAULT NULL,
  `student_category` varchar(100) DEFAULT NULL,
  `amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `effective_from` date NOT NULL,
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_branch_feetype_session_status` (`fk_branchID`,`fee_type_id`,`session_id`,`status`),
  KEY `idx_branch_hostel` (`fk_branchID`,`hostel_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
