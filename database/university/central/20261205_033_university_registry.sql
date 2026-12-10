-- =====================================================================================================
-- DRAFT — NOT APPLIED. Waiting for owner approval of decisions D1, D2, E1-Q1, E1-Q3 (revised: FKs where possible) (docs/university/E0_E1_University_Database_Design.html).
-- On approval: copy to easy_erp_admin/database/central-migrations/ and run: php index.php cli/CentralMigrate up
-- =====================================================================================================
-- @name: University registry: groups, universities, legal details
-- @description: Module M1 (University Group & University Master). A university group (trust / society / company that runs several universities) and its universities live only in the central database (decision D2). Each university is one existing tenant: universities.school_id = schools.id, so one university = one tenant schema (decision D1) and the login, JWT and Db_switcher flow stay exactly as they are. A group belongs to the UBK customer account that already owns its schools (admin.id = schools.fk_admin_id). New tables only; no legacy table is altered. universities.school_id is a real foreign key to schools.id (ON DELETE RESTRICT), so a school that is a university cannot be deleted and no university can point at a missing tenant. fk_admin_id and fk_state_id stay plain indexed columns checked by the application and the nightly consistency report (admin accounts are archived, not deleted; states is reference data). Regulatory identifiers (AISHE, UGC) are optional so a university can be set up before they are known.
-- @down_requires_empty: universities,university_groups,university_legal_details
-- @up
CREATE TABLE IF NOT EXISTS `university_groups` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code` VARCHAR(30) NOT NULL COMMENT 'Short unique code, e.g. UBKGRP',
    `name` VARCHAR(200) NOT NULL,
    `legal_name` VARCHAR(255) NULL DEFAULT NULL COMMENT 'Registered name of the trust / society / company',
    `group_type` ENUM('trust','society','company','government','other') NOT NULL DEFAULT 'trust',
    `fk_admin_id` INT NULL DEFAULT NULL COMMENT 'admin.id of the UBK customer account that owns the group (same value as schools.fk_admin_id); no FK to the legacy table',
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ugroup_code` (`code`),
    KEY `idx_ugroup_admin` (`fk_admin_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='University groups (M1). Group-level reporting aggregates per-tenant results through a service, never cross-schema SQL.';

CREATE TABLE IF NOT EXISTS `universities` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `university_group_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'NULL = standalone university',
    `school_id` INT NOT NULL COMMENT 'schools.id of the tenant (one schema per university, D1); FK, RESTRICT',
    `code` VARCHAR(30) NOT NULL,
    `name` VARCHAR(255) NOT NULL,
    `short_name` VARCHAR(60) NULL DEFAULT NULL,
    `university_type` ENUM('state_public','state_private','central','deemed','institution_of_national_importance','autonomous_college','other') NOT NULL,
    `establishment_year` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `aishe_code` VARCHAR(20) NULL DEFAULT NULL COMMENT 'All India Survey on Higher Education code',
    `ugc_reference` VARCHAR(100) NULL DEFAULT NULL COMMENT 'UGC recognition reference (2f / 12B / deemed notification)',
    `financial_year_start_month` TINYINT UNSIGNED NOT NULL DEFAULT 4 COMMENT '4 = April-March',
    `status` ENUM('onboarding','active','inactive') NOT NULL DEFAULT 'onboarding',
    `created_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_univ_code` (`code`),
    UNIQUE KEY `uk_univ_school` (`school_id`),
    UNIQUE KEY `uk_univ_aishe` (`aishe_code`),
    KEY `idx_univ_group` (`university_group_id`, `status`),
    CONSTRAINT `fk_univ_group` FOREIGN KEY (`university_group_id`) REFERENCES `university_groups` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_univ_school` FOREIGN KEY (`school_id`) REFERENCES `schools` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Universities (M1): one row per university tenant.';

CREATE TABLE IF NOT EXISTS `university_legal_details` (
    `university_id` INT UNSIGNED NOT NULL,
    `registered_name` VARCHAR(255) NOT NULL,
    `establishing_act` VARCHAR(255) NULL DEFAULT NULL COMMENT 'State / central act or notification establishing the university',
    `registration_number` VARCHAR(100) NULL DEFAULT NULL,
    `pan` VARCHAR(10) NULL DEFAULT NULL,
    `tan` VARCHAR(10) NULL DEFAULT NULL,
    `gstin` VARCHAR(15) NULL DEFAULT NULL,
    `address_line1` VARCHAR(255) NULL DEFAULT NULL,
    `address_line2` VARCHAR(255) NULL DEFAULT NULL,
    `city` VARCHAR(100) NULL DEFAULT NULL,
    `fk_state_id` INT NULL DEFAULT NULL COMMENT 'states.id (central); checked on save and by the nightly report',
    `pincode` VARCHAR(10) NULL DEFAULT NULL,
    `phone` VARCHAR(30) NULL DEFAULT NULL,
    `email` VARCHAR(191) NULL DEFAULT NULL,
    `website` VARCHAR(255) NULL DEFAULT NULL,
    `updated_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`university_id`),
    KEY `idx_ulegal_state` (`fk_state_id`),
    CONSTRAINT `fk_ulegal_university` FOREIGN KEY (`university_id`) REFERENCES `universities` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Statutory details of a university (M1). PAN/TAN/GSTIN are identifiers, not secrets.';
-- @down
DROP TABLE IF EXISTS `university_legal_details`;
DROP TABLE IF EXISTS `universities`;
DROP TABLE IF EXISTS `university_groups`;
