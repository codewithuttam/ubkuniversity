-- =====================================================================
-- Library Card Number Generation - rollback (v1)
-- =====================================================================
-- Reverses database/library_card_number_migration.sql for one tenant.
-- Run manually:
--   mysql -u <user> -p <tenant_schema> < database/library_card_number_rollback.sql
--
-- WARNING - data loss:
--   * library_card_number_settings (format config + sequence position)
--   * library_card_number_audit    (change history)
--   * libarary_members.card_no_source
-- Back these up first if they hold anything worth keeping:
--   mysqldump <tenant_schema> library_card_number_settings library_card_number_audit > lcn_backup.sql
--
-- Card numbers already issued in libarary_members.library_card_no are
-- NOT touched - members keep their numbers after rollback.
-- =====================================================================

DELIMITER $$

DROP PROCEDURE IF EXISTS _library_card_number_rollback $$
CREATE PROCEDURE _library_card_number_rollback()
BEGIN
    IF EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'libarary_members'
          AND INDEX_NAME = 'uq_libarary_members_card_no'
    ) THEN
        ALTER TABLE `libarary_members` DROP INDEX `uq_libarary_members_card_no`;
    END IF;

    IF EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'libarary_members'
          AND INDEX_NAME = 'idx_libarary_members_member'
    ) THEN
        ALTER TABLE `libarary_members` DROP INDEX `idx_libarary_members_member`;
    END IF;

    IF EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'libarary_members'
          AND COLUMN_NAME = 'card_no_source'
    ) THEN
        ALTER TABLE `libarary_members` DROP COLUMN `card_no_source`;
    END IF;
END $$

DELIMITER ;

CALL _library_card_number_rollback();
DROP PROCEDURE IF EXISTS _library_card_number_rollback;

DROP TABLE IF EXISTS `library_card_number_audit`;
DROP TABLE IF EXISTS `library_card_number_settings`;
