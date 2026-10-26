-- =====================================================================
-- Library Card Printing - migration (v1)
-- =====================================================================
-- Run manually, once per tenant (school) database, AFTER
-- database/library_card_number_migration.sql. Never auto-run on
-- production. Idempotent: safe to re-run.
--
--   mysql -u <user> -p <tenant_schema> < database/library_card_print_migration.sql
--
-- What it does (non-destructive - no existing row is updated or deleted):
--   1. CREATE library_cards - physical cards issued for a membership.
--        The membership (libarary_members) keeps the permanent card
--        number; each printed/replaced card gets its own row and a random
--        token for the QR code. Replacing a card revokes the old row, so
--        its token stops working, while the card number stays the same.
--        At most one 'active' card per membership (unique generated column).
--   2. ALTER library_card_number_settings ADD card_design (JSON) - per
--        branch card colours / visible fields / code type / layout.
--   3. ADD UNIQUE uq_libarary_members_member (member_type, member_id)
--        ONLY if no student currently has two membership rows. Otherwise
--        skipped and the duplicates are listed - nothing is deleted.
-- =====================================================================


-- 1. Physical cards -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `library_cards` (
    `id`                   INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    `membership_id`        INT UNSIGNED      NOT NULL COMMENT 'libarary_members.id',
    `fk_branch_id`         INT UNSIGNED      NOT NULL,
    `card_version`         SMALLINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '1 = first card, +1 per replacement',
    `card_token`           CHAR(32)          NOT NULL COMMENT 'random, encoded in the QR code; never reused',
    `status`               VARCHAR(20)       NOT NULL DEFAULT 'active' COMMENT 'active | lost | damaged | replaced',
    `print_count`          INT UNSIGNED      NOT NULL DEFAULT 0,
    `last_printed_at`      DATETIME          NULL DEFAULT NULL,
    `last_printed_by`      INT UNSIGNED      NULL DEFAULT NULL,
    `issued_by`            INT UNSIGNED      NULL DEFAULT NULL,
    `issued_at`            DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `revoked_reason`       VARCHAR(255)      NULL DEFAULT NULL,
    `revoked_by`           INT UNSIGNED      NULL DEFAULT NULL,
    `revoked_at`           DATETIME          NULL DEFAULT NULL,
    `active_membership_id` INT UNSIGNED AS (IF(`status` = 'active', `membership_id`, NULL)) STORED,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_library_cards_token` (`card_token`),
    UNIQUE KEY `uq_library_cards_active` (`active_membership_id`),
    UNIQUE KEY `uq_library_cards_version` (`membership_id`, `card_version`),
    KEY `idx_library_cards_branch` (`fk_branch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;


-- 2-3. -----------------------------------------------------------------
DELIMITER $$

DROP PROCEDURE IF EXISTS _library_card_print_migration $$
CREATE PROCEDURE _library_card_print_migration()
BEGIN
    DECLARE dup_count INT DEFAULT 0;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'library_card_number_settings'
    ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Run database/library_card_number_migration.sql first';
    END IF;

    -- 2. card design
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'library_card_number_settings'
          AND COLUMN_NAME = 'card_design'
    ) THEN
        ALTER TABLE `library_card_number_settings`
            ADD COLUMN `card_design` JSON NULL DEFAULT NULL
                COMMENT 'card colours, visible fields, code type, print layout'
                AFTER `barcode_type`;
    END IF;

    -- 3. one membership per student
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'libarary_members'
          AND INDEX_NAME = 'uq_libarary_members_member'
    ) THEN
        SELECT COUNT(*) INTO dup_count FROM (
            SELECT `member_type`, `member_id`
              FROM `libarary_members`
             WHERE `member_id` IS NOT NULL
             GROUP BY `member_type`, `member_id`
            HAVING COUNT(*) > 1
        ) d;

        IF dup_count = 0 THEN
            ALTER TABLE `libarary_members`
                ADD UNIQUE INDEX `uq_libarary_members_member` (`member_type`, `member_id`);
            SELECT 'OK: uq_libarary_members_member added' AS migration_status;
        ELSE
            SELECT CONCAT('SKIPPED one-membership-per-student index: ', dup_count,
                          ' member(s) have more than one row. Resolve and re-run.') AS migration_status;
            SELECT m.`member_type`, m.`member_id`, COUNT(*) AS cnt,
                   GROUP_CONCAT(CONCAT(m.`id`, ':', IFNULL(m.`library_card_no`, ''))
                                ORDER BY m.`id` SEPARATOR ' | ') AS `rows_id_card`
              FROM `libarary_members` m
             WHERE m.`member_id` IS NOT NULL
             GROUP BY m.`member_type`, m.`member_id`
            HAVING cnt > 1;
        END IF;
    ELSE
        SELECT 'OK: uq_libarary_members_member already present' AS migration_status;
    END IF;
END $$

DELIMITER ;

CALL _library_card_print_migration();
DROP PROCEDURE IF EXISTS _library_card_print_migration;
