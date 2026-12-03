-- Institution profile: a school's own value for a feature switch
-- (e.g. show_school_only_fields = no).
--
-- Run once on each tenant `school_*` database (and on `rawdatabase`), not on
-- the master database. Safe to run again: CREATE TABLE IF NOT EXISTS.
--
-- Default values per institution type (branch.erp_type) live in code:
-- application/config/institution_profiles.php. This table holds only what a
-- school changed. Without it the Labels settings screen shows
-- "Not available yet" (api/InstitutionProfile/settings returns editable:false).
--
-- Same as easy_erp_admin/database/migrations/20261030_002_erp_institution_overrides.sql
-- Run together with institution_term_overrides.sql. The Labels screen
-- needs both tables.
--
-- Rollback: DROP TABLE IF EXISTS `institution_feature_overrides`;

CREATE TABLE IF NOT EXISTS `institution_feature_overrides` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `feature_key` VARCHAR(60) NOT NULL COMMENT 'Key from config/institution_profiles.php, e.g. show_school_only_fields',
    `value` VARCHAR(100) NOT NULL,
    `updated_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ifo_branch_key` (`fk_branchID`, `feature_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
