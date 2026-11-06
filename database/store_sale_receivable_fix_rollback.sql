-- Undo database/store_sale_receivable_fix.sql: restore the original
-- voucher_entries rows from the backup table. Run per tenant DB.
-- (On school_20260414194242 the backup table from the first run is
--  named bak_store_receivable_fix_20261106 - use that name there.)

START TRANSACTION;

DELETE FROM voucher_entries
WHERE voucher_id IN (SELECT DISTINCT voucher_id FROM bak_store_receivable_fix);

INSERT INTO voucher_entries SELECT * FROM bak_store_receivable_fix;

COMMIT;
