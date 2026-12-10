-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Design approved 2026-12-05 (docs/university/E0_E1_University_Database_Design.html, section G).
-- On release: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline).
-- =====================================================================================================
-- @name: University user scope: positions and staff scope assignments
-- @module: ERP
-- @type: schema
-- @risk: low
-- @release: university-1.0
-- @description: Module M3. Says which staff member may act on which part of the university and in which position (Vice-Chancellor, Registrar, Dean, HOD ...). uni_positions is the list of positions (system ones seeded here, the university can add its own). uni_user_scopes assigns a staff member a position in an org unit; include_descendants = 1 means the scope covers every unit below it, found through uni_org_units.path. The existing role / menu permissions stay the outer check; scope only narrows what a staff member sees inside the branch. The school admin login (JWT role 'school') is not scoped and keeps full access. Foreign keys everywhere a row exists (E1-Q3): staff (CASCADE: a removed staff member has no scope), uni_org_units (CASCADE), uni_positions (RESTRICT: a position in use cannot be deleted). Requires 20261205_002_uni_org_units. New tables only; no existing table is touched.
-- @prerequisites: [{"type":"table_exists","table":"uni_org_units"},{"type":"table_exists","table":"staff"}]
-- @verify: [{"type":"table_exists","table":"uni_positions"},{"type":"table_exists","table":"uni_user_scopes"},{"type":"index_exists","table":"uni_user_scopes","index":"uk_uus_assignment"},{"type":"index_exists","table":"uni_user_scopes","index":"idx_uus_unit_position"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"uni_user_scopes"},{"type":"table_not_exists","table":"uni_positions"}]
-- @recovery: CREATE TABLE IF NOT EXISTS and INSERT IGNORE make the script safe to re-run with mode full. Rollback drops only the scope data entered for the university; staff, roles and menu permissions are unaffected.
-- @up
CREATE TABLE IF NOT EXISTS `uni_positions` (
    `code` VARCHAR(30) NOT NULL COMMENT 'Stable code used by workflow steps, e.g. dean',
    `name` VARCHAR(100) NOT NULL,
    `name_hi` VARCHAR(100) NULL DEFAULT NULL COMMENT 'Hindi label (D12)',
    `level` ENUM('university','campus','faculty','department','office','any') NOT NULL DEFAULT 'any' COMMENT 'Org unit level the position normally sits at',
    `is_system` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = seeded, code cannot be renamed',
    `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 100,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='University positions (M3): who a staff member is within an org unit.';

INSERT IGNORE INTO `uni_positions` (`code`, `name`, `name_hi`, `level`, `is_system`, `sort_order`) VALUES
    ('chancellor', 'Chancellor', 'कुलाधिपति', 'university', 1, 10),
    ('vc', 'Vice-Chancellor', 'कुलपति', 'university', 1, 20),
    ('pro_vc', 'Pro-Vice-Chancellor', 'प्रति-कुलपति', 'university', 1, 30),
    ('registrar', 'Registrar', 'कुलसचिव', 'university', 1, 40),
    ('coe', 'Controller of Examinations', 'परीक्षा नियंत्रक', 'university', 1, 50),
    ('finance_officer', 'Finance Officer', 'वित्त अधिकारी', 'university', 1, 60),
    ('campus_director', 'Campus Director', 'परिसर निदेशक', 'campus', 1, 70),
    ('dean', 'Dean', 'संकायाध्यक्ष', 'faculty', 1, 80),
    ('hod', 'Head of Department', 'विभागाध्यक्ष', 'department', 1, 90),
    ('section_officer', 'Section Officer', 'अनुभाग अधिकारी', 'office', 1, 100),
    ('member', 'Member', 'सदस्य', 'any', 1, 200);

CREATE TABLE IF NOT EXISTS `uni_user_scopes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `staff_id` INT NOT NULL COMMENT 'staff.id (FK, CASCADE)',
    `org_unit_id` INT UNSIGNED NOT NULL COMMENT 'uni_org_units.id (FK, CASCADE)',
    `position_code` VARCHAR(30) NOT NULL DEFAULT 'member' COMMENT 'uni_positions.code (FK, RESTRICT)',
    `include_descendants` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = also every unit below org_unit_id',
    `is_primary` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'The staff member''s home unit',
    `valid_from` DATE NULL DEFAULT NULL,
    `valid_to` DATE NULL DEFAULT NULL COMMENT 'NULL = open-ended; charge handed over by closing this date',
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by` INT NULL DEFAULT NULL,
    `updated_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uus_assignment` (`staff_id`, `org_unit_id`, `position_code`),
    KEY `idx_uus_unit_position` (`org_unit_id`, `position_code`, `status`),
    KEY `idx_uus_staff_status` (`staff_id`, `status`),
    KEY `idx_uus_position` (`position_code`),
    CONSTRAINT `fk_uus_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_uus_org_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_uus_position` FOREIGN KEY (`position_code`) REFERENCES `uni_positions` (`code`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Which staff member may act where, in which position (M3).';
-- @down
DROP TABLE IF EXISTS `uni_user_scopes`;
DROP TABLE IF EXISTS `uni_positions`;
