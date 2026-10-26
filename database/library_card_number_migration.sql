-- =====================================================================
-- Library Card Number Generation - migration (v1)
-- =====================================================================
-- Run manually, once per tenant (school) database. Never auto-run on
-- production. Idempotent: every change is checked against
-- information_schema first, so re-running is safe.
--
--   mysql -u <user> -p <tenant_schema> < database/library_card_number_migration.sql
--
-- What it does (non-destructive - no existing row is updated or deleted):
--   1. CREATE library_card_number_settings  - per-branch format config
--                                             AND the sequence counter
--                                             (row is locked FOR UPDATE
--                                             while a number is allocated)
--   2. CREATE library_card_number_audit     - who changed what / why
--                                             (config changes, sequence
--                                             resets, number corrections)
--   3. ALTER  libarary_members ADD card_no_source
--                                           - 'auto' | 'manual' | NULL
--                                             (NULL = legacy row, untouched)
--   4. ADD INDEX idx_libarary_members_member (member_type, member_id)
--                                           - fast "already a member?" check
--   5. ADD UNIQUE uq_libarary_members_card_no (library_card_no)
--        ONLY if the table currently has no duplicate card numbers.
--        If duplicates exist the index is skipped and the duplicates are
--        listed in the result set - nothing is deleted or renamed.
--        Resolve them (see STEP 0 below), then re-run this file.
--
-- Existing members do NOT receive new numbers. NULL card numbers are
-- allowed multiple times by a UNIQUE index, so blank legacy rows are fine.
-- =====================================================================


-- ---------------------------------------------------------------------
-- STEP 0 (optional, read-only): duplicate report. Run before migrating.
-- ---------------------------------------------------------------------
-- SELECT m.library_card_no, COUNT(*) AS cnt,
--        GROUP_CONCAT(CONCAT(m.id, ':', m.member_type, ':', m.member_id,
--                            ':', m.is_active) SEPARATOR ' | ') AS rows_id_type_member_active
--   FROM libarary_members m
--  WHERE m.library_card_no IS NOT NULL
--  GROUP BY m.library_card_no
-- HAVING cnt > 1;
--
-- Resolution plan (manual, approved by the school - never automatic):
--   a) Exact duplicate rows (same member_id, same card): keep the lowest
--      id, and only after checking no issued book / fine references the
--      other id, deactivate or delete the extra row.
--   b) Same card on two different members: the school decides which
--      member keeps the card; give the other member a new number with
--      the correction API (which writes library_card_number_audit).
--   c) Card numbers with stray whitespace / tab characters
--      (e.g. HEX starting with 09): fix with an audited correction.
-- Then re-run this migration to add the UNIQUE index.
-- ---------------------------------------------------------------------


-- 1. Settings + sequence (one row per branch) -------------------------
CREATE TABLE IF NOT EXISTS `library_card_number_settings` (
    `id`                  INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    `fk_branch_id`        INT UNSIGNED     NOT NULL,
    `auto_generate`       TINYINT(1)       NOT NULL DEFAULT 0,
    `allow_manual_entry`  TINYINT(1)       NOT NULL DEFAULT 1,
    `school_prefix`       VARCHAR(20)      NULL     DEFAULT NULL  COMMENT 'optional, e.g. UBK121 / SCH01',
    `prefix_separator`    VARCHAR(1)       NOT NULL DEFAULT '-'   COMMENT 'between school_prefix and prefix',
    `prefix`              VARCHAR(10)      NOT NULL DEFAULT 'LIB',
    `number_length`       TINYINT UNSIGNED NOT NULL DEFAULT 6     COMMENT 'zero-padded digit count',
    `start_number`        INT UNSIGNED     NOT NULL DEFAULT 1,
    `next_number`         INT UNSIGNED     NOT NULL DEFAULT 1     COMMENT 'sequence: next value to issue; only ever moves forward',
    `barcode_enabled`     TINYINT(1)       NOT NULL DEFAULT 1,
    `barcode_type`        VARCHAR(20)      NOT NULL DEFAULT 'CODE128',
    `created_by`          INT UNSIGNED     NULL     DEFAULT NULL,
    `created_at`          DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_by`          INT UNSIGNED     NULL     DEFAULT NULL,
    `updated_at`          DATETIME         NULL     DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_lcns_branch` (`fk_branch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;


-- 2. Audit log ---------------------------------------------------------
CREATE TABLE IF NOT EXISTS `library_card_number_audit` (
    `id`             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `fk_branch_id`   INT UNSIGNED  NOT NULL,
    `action`         VARCHAR(30)   NOT NULL COMMENT 'config_update | sequence_reset | number_correction',
    `membership_id`  INT UNSIGNED  NULL DEFAULT NULL COMMENT 'libarary_members.id for number_correction',
    `old_value`      TEXT          NULL,
    `new_value`      TEXT          NULL,
    `reason`         VARCHAR(255)  NULL DEFAULT NULL,
    `performed_by`   INT UNSIGNED  NULL DEFAULT NULL,
    `created_at`     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_lcna_branch_created` (`fk_branch_id`, `created_at`),
    KEY `idx_lcna_membership` (`membership_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;


-- 3-5. libarary_members changes ---------------------------------------
DELIMITER $$

DROP PROCEDURE IF EXISTS _library_card_number_migration $$
CREATE PROCEDURE _library_card_number_migration()
BEGIN
    DECLARE dup_count INT DEFAULT 0;

    -- 3. card_no_source
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'libarary_members'
          AND COLUMN_NAME = 'card_no_source'
    ) THEN
        ALTER TABLE `libarary_members`
            ADD COLUMN `card_no_source` VARCHAR(10) NULL DEFAULT NULL
                COMMENT 'auto | manual; NULL = created before card-number generation'
                AFTER `library_card_no`;
    END IF;

    -- 4. member lookup index
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'libarary_members'
          AND INDEX_NAME = 'idx_libarary_members_member'
    ) THEN
        ALTER TABLE `libarary_members`
            ADD INDEX `idx_libarary_members_member` (`member_type`, `member_id`);
    END IF;

    -- 5. unique card number - only when the data is already clean
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'libarary_members'
          AND INDEX_NAME = 'uq_libarary_members_card_no'
    ) THEN
        SELECT COUNT(*) INTO dup_count FROM (
            SELECT `library_card_no`
              FROM `libarary_members`
             WHERE `library_card_no` IS NOT NULL
             GROUP BY `library_card_no`
            HAVING COUNT(*) > 1
        ) d;

        IF dup_count = 0 THEN
            ALTER TABLE `libarary_members`
                ADD UNIQUE INDEX `uq_libarary_members_card_no` (`library_card_no`);
            SELECT 'OK: uq_libarary_members_card_no added' AS migration_status;
        ELSE
            SELECT CONCAT('SKIPPED unique index: ', dup_count,
                          ' duplicated card number(s). Resolve them and re-run.') AS migration_status;
            SELECT m.`library_card_no`, COUNT(*) AS cnt,
                   GROUP_CONCAT(CONCAT(m.`id`, ':', IFNULL(m.`member_type`, ''), ':',
                                       IFNULL(m.`member_id`, ''), ':', m.`is_active`)
                                ORDER BY m.`id` SEPARATOR ' | ') AS `rows_id_type_member_active`
              FROM `libarary_members` m
             WHERE m.`library_card_no` IS NOT NULL
             GROUP BY m.`library_card_no`
            HAVING cnt > 1;
        END IF;
    ELSE
        SELECT 'OK: uq_libarary_members_card_no already present' AS migration_status;
    END IF;
END $$

DELIMITER ;

CALL _library_card_number_migration();
DROP PROCEDURE IF EXISTS _library_card_number_migration;
