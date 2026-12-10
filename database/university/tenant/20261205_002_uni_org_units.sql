-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Waiting for owner approval of decisions D1, E1-Q2, E1-Q3 (revised: FKs where possible) (docs/university/E0_E1_University_Database_Design.html).
-- On approval: copy to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline).
-- =====================================================================================================
-- @name: University organisation hierarchy: org units and campus details
-- @module: ERP
-- @type: schema
-- @risk: low
-- @release: university-1.0
-- @description: Module M2. One tree per university tenant: university -> campus -> faculty / school -> department, plus centres, offices, libraries and hostels. Campuses are org units inside the university's schema, not separate branches, so every existing fk_branchID query keeps working (decision D1). An existing ERP department is linked through uni_org_units.department_id instead of being copied or replaced: department and staff.department stay the source for current screens (E1-Q2). path holds the ancestor ids (/1/4/9/) so "everything under this campus" is one indexed LIKE query. Links to department and staff are real foreign keys so no org unit can point at a missing row (E1-Q3, revised): department ON DELETE RESTRICT (HumanResource::deletedepartment checks first and asks the user to deactivate instead), staff ON DELETE SET NULL (the head becomes blank). Both legacy tables are InnoDB with INT ids. fk_state_id points to the central states table in another schema, so it has no FK; the application checks it on save and a nightly consistency report flags it. New tables only; no existing table is touched. The ERP works without them.
-- @prerequisites: [{"type":"table_exists","table":"branch"},{"type":"table_exists","table":"department"},{"type":"table_exists","table":"staff"}]
-- @verify: [{"type":"table_exists","table":"uni_org_units"},{"type":"table_exists","table":"uni_campus_details"},{"type":"index_exists","table":"uni_org_units","index":"uk_uou_branch_code"},{"type":"index_exists","table":"uni_org_units","index":"uk_uou_department"},{"type":"index_exists","table":"uni_org_units","index":"idx_uou_head"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"uni_org_units"},{"type":"table_not_exists","table":"uni_campus_details"}]
-- @recovery: Both CREATEs use IF NOT EXISTS, so a failed job can be retried with mode full. If CREATE uni_org_units fails with errno 150, department or staff in that tenant is not InnoDB / not INT id: fix that tenant and retry. While uni_org_units exists, TRUNCATE department or staff is refused by MySQL (use DELETE). Rollback drops only the hierarchy that was entered for the university; department, staff and every other legacy table are unaffected.
-- @up
CREATE TABLE IF NOT EXISTS `uni_org_units` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `parent_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'NULL only for the single university root',
    `unit_type` ENUM('university','campus','faculty','school','department','centre','office','library','hostel') NOT NULL,
    `code` VARCHAR(30) NOT NULL,
    `name` VARCHAR(200) NOT NULL,
    `short_name` VARCHAR(60) NULL DEFAULT NULL,
    `department_id` INT NULL DEFAULT NULL COMMENT 'department.id when this unit is an existing ERP department (FK, RESTRICT)',
    `head_staff_id` INT NULL DEFAULT NULL COMMENT 'staff.id of the head (Dean, HOD, Director); FK, SET NULL',
    `path` VARCHAR(500) NOT NULL DEFAULT '' COMMENT 'Ancestor ids including self, e.g. /1/4/9/; maintained by the service',
    `depth` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 100,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `valid_from` DATE NULL DEFAULT NULL,
    `valid_to` DATE NULL DEFAULT NULL,
    `created_by` INT NULL DEFAULT NULL,
    `updated_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uou_branch_code` (`fk_branchID`, `code`),
    UNIQUE KEY `uk_uou_department` (`department_id`),
    KEY `idx_uou_parent` (`parent_id`, `sort_order`),
    KEY `idx_uou_path` (`path`(191)),
    KEY `idx_uou_type` (`fk_branchID`, `unit_type`, `status`),
    KEY `idx_uou_head` (`head_staff_id`),
    CONSTRAINT `fk_uou_parent` FOREIGN KEY (`parent_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uou_department` FOREIGN KEY (`department_id`) REFERENCES `department` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uou_head_staff` FOREIGN KEY (`head_staff_id`) REFERENCES `staff` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='University organisation hierarchy (M2): university, campuses, faculties, departments, centres, offices.';

CREATE TABLE IF NOT EXISTS `uni_campus_details` (
    `org_unit_id` INT UNSIGNED NOT NULL COMMENT 'uni_org_units.id with unit_type = campus',
    `is_main_campus` TINYINT(1) NOT NULL DEFAULT 0,
    `address_line1` VARCHAR(255) NULL DEFAULT NULL,
    `address_line2` VARCHAR(255) NULL DEFAULT NULL,
    `city` VARCHAR(100) NULL DEFAULT NULL,
    `district` VARCHAR(100) NULL DEFAULT NULL,
    `fk_state_id` INT NULL DEFAULT NULL COMMENT 'Central states.id; no FK (other schema), checked on save and by the nightly report',
    `pincode` VARCHAR(10) NULL DEFAULT NULL,
    `latitude` DECIMAL(9,6) NULL DEFAULT NULL,
    `longitude` DECIMAL(9,6) NULL DEFAULT NULL,
    `phone` VARCHAR(30) NULL DEFAULT NULL,
    `email` VARCHAR(191) NULL DEFAULT NULL,
    `land_area_acres` DECIMAL(10,2) NULL DEFAULT NULL COMMENT 'For NAAC / AISHE infrastructure returns',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`org_unit_id`),
    KEY `idx_ucd_state` (`fk_state_id`),
    CONSTRAINT `fk_ucd_org_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Address and statutory facts of a campus (M2).';
-- @down
DROP TABLE IF EXISTS `uni_campus_details`;
DROP TABLE IF EXISTS `uni_org_units`;
