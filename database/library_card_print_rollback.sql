-- =====================================================================
-- Library Card Printing - rollback (v1)
-- =====================================================================
-- Reverses database/library_card_print_migration.sql for one tenant.
--   mysql -u <user> -p <tenant_schema> < database/library_card_print_rollback.sql
--
-- WARNING - data loss: library_cards (card versions, QR tokens, print
-- counts) and library_card_number_settings.card_design. Back up first:
--   mysqldump <tenant_schema> library_cards > library_cards_backup.sql
--
-- Membership rows and card numbers in libarary_members are NOT touched.
-- Does not undo library_card_number_migration.sql.
-- =====================================================================

DELIMITER $$

DROP PROCEDURE IF EXISTS _library_card_print_rollback $$
CREATE PROCEDURE _library_card_print_rollback()
BEGIN
    IF EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'libarary_members'
          AND INDEX_NAME = 'uq_libarary_members_member'
    ) THEN
        ALTER TABLE `libarary_members` DROP INDEX `uq_libarary_members_member`;
    END IF;

    IF EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'library_card_number_settings'
          AND COLUMN_NAME = 'card_design'
    ) THEN
        ALTER TABLE `library_card_number_settings` DROP COLUMN `card_design`;
    END IF;
END $$

DELIMITER ;

CALL _library_card_print_rollback();
DROP PROCEDURE IF EXISTS _library_card_print_rollback;

DROP TABLE IF EXISTS `library_cards`;
