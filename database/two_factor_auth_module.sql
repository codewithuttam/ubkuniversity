-- ---------------------------------------------------------------------------
-- Google Authenticator (TOTP) two-factor authentication for school admins.
--
-- Run this against the MASTER database (the one holding the `schools`
-- table), NOT against each tenant schema. One row per school admin account,
-- keyed by schools.id (the same value the JWT carries as `branchID`).
--
-- See docs/api/two-factor-authentication.md for the API flow.
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `admin_two_factor` (
    `id`                       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `school_id`                INT UNSIGNED NOT NULL COMMENT 'schools.id (JWT branchID)',
    `schema_name`              VARCHAR(100) NOT NULL COMMENT 'schools.schema_name, used to resolve the row from a JWT',
    `secret_encrypted`         TEXT NULL COMMENT 'Active TOTP secret, AES-256-GCM (TWO_FACTOR_ENCRYPTION_KEY)',
    `pending_secret_encrypted` TEXT NULL COMMENT 'Secret issued by /setup, awaiting confirmation by /enable',
    `pending_created_at`       DATETIME NULL,
    `is_enabled`               TINYINT(1) NOT NULL DEFAULT 0,
    `recovery_codes`           TEXT NULL COMMENT 'JSON array of password_hash() values; each code is single-use',
    `last_used_timestep`       BIGINT NULL COMMENT 'Last accepted TOTP time-step at login (replay protection)',
    `failed_attempts`          INT UNSIGNED NOT NULL DEFAULT 0,
    `locked_until`             DATETIME NULL,
    `enabled_at`               DATETIME NULL,
    `created_at`               DATETIME NOT NULL,
    `updated_at`               DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_admin_two_factor_school` (`school_id`),
    KEY `idx_admin_two_factor_schema` (`schema_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
