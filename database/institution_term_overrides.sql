-- Institution profile: a school's own word for a term
-- (e.g. "Semester" instead of "Year" for the key `section`).
--
-- Run once on each tenant `school_*` database (and on `rawdatabase`), not on
-- the master database. Safe to run again: CREATE TABLE IF NOT EXISTS.
--
-- Default words per institution type (branch.erp_type) live in code:
-- application/config/institution_profiles.php. This table holds only what a
-- school changed. Without it the Labels settings screen shows
-- "Not available yet" (api/InstitutionProfile/settings returns editable:false).
--
-- Same as easy_erp_admin/database/migrations/20261030_002_erp_institution_overrides.sql
-- Run together with institution_feature_overrides.sql. The Labels screen
-- needs both tables.
--
-- Rollback: DROP TABLE IF EXISTS `institution_term_overrides`;

CREATE TABLE IF NOT EXISTS `institution_term_overrides` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `term_key` VARCHAR(60) NOT NULL COMMENT 'Key from config/institution_profiles.php, e.g. class, section',
    `singular` VARCHAR(80) NOT NULL,
    `plural` VARCHAR(80) NOT NULL,
    `updated_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ito_branch_key` (`fk_branchID`, `term_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
