-- Hostel Management Module — Phase 4
CREATE TABLE IF NOT EXISTS `hostel_inventory_items` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `hostel_id` int unsigned DEFAULT NULL,
  `name` varchar(150) NOT NULL,
  `category` varchar(100) DEFAULT NULL,
  `unit` varchar(50) DEFAULT NULL,
  `total_quantity` int unsigned NOT NULL DEFAULT '0',
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_branch_hostel_status` (`fk_branchID`,`hostel_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `hostel_inventory_assignments` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `item_id` int unsigned NOT NULL,
  `room_id` int unsigned DEFAULT NULL,
  `student_id` int DEFAULT NULL,
  `allocation_id` int unsigned DEFAULT NULL,
  `quantity` int unsigned NOT NULL DEFAULT '1',
  `issue_date` date NOT NULL,
  `return_date` date DEFAULT NULL,
  `condition_at_issue` enum('new','good','fair','poor','damaged') DEFAULT 'good',
  `condition_at_return` enum('new','good','fair','poor','damaged') DEFAULT NULL,
  `status` enum('issued','returned','lost','damaged') NOT NULL DEFAULT 'issued',
  `damage_notes` varchar(500) DEFAULT NULL,
  `remarks` varchar(500) DEFAULT NULL,
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_branch_item_status` (`fk_branchID`,`item_id`,`status`),
  KEY `idx_branch_room` (`fk_branchID`,`room_id`),
  KEY `idx_branch_student_status` (`fk_branchID`,`student_id`,`status`),
  KEY `idx_branch_allocation` (`fk_branchID`,`allocation_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
