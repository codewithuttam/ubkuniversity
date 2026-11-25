-- Indexes used by the duplicate-payment guard on the fee collection APIs
-- (FessStatement::collectFessmasterPayment, PartiallyPaid, PartiallyPaidFeesMaster
-- -> FeesCollectionModel::findRecentDuplicate*). The same columns are also used
-- by the receipt / payment history screens.
--
-- These indexes already exist in rawdatabase and in most tenants. Some older
-- tenant schemas were created without them (e.g. school_20260803110217), so
-- every fee_receipt lookup by student there is a full table scan.
--
-- Run once per tenant database: mysql -u root -p <tenant_db> < this_file.sql
-- Safe to re-run: each index is added only when no index already starts with
-- that column, so it never creates a duplicate index.

DELIMITER $$

DROP PROCEDURE IF EXISTS _fee_receipt_duplicate_guard_indexes $$
CREATE PROCEDURE _fee_receipt_duplicate_guard_indexes()
BEGIN
    -- fee_receipt (fk_student_id): duplicate check + payment history by student.
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'fee_receipt'
          AND COLUMN_NAME = 'fk_student_id'
          AND SEQ_IN_INDEX = 1
    ) THEN
        ALTER TABLE `fee_receipt`
            ADD INDEX `fk_fee_receipt_student_id_idx` (`fk_student_id`);
    END IF;

    -- student_fees_master (fk_receipt_id): fee lines of a receipt.
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'student_fees_master'
          AND COLUMN_NAME = 'fk_receipt_id'
          AND SEQ_IN_INDEX = 1
    ) THEN
        ALTER TABLE `student_fees_master`
            ADD INDEX `fk_student_fees_master_recipt_id_idx` (`fk_receipt_id`);
    END IF;

    -- student_trasport_fees_master (fk_receipt_id): transport lines of a receipt.
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'student_trasport_fees_master'
          AND COLUMN_NAME = 'fk_receipt_id'
          AND SEQ_IN_INDEX = 1
    ) THEN
        ALTER TABLE `student_trasport_fees_master`
            ADD INDEX `fk_student_trasport_fees_master__idx` (`fk_receipt_id`);
    END IF;

    -- student_trasport_fees_master (fk_student_id): transport fees by student.
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'student_trasport_fees_master'
          AND COLUMN_NAME = 'fk_student_id'
          AND SEQ_IN_INDEX = 1
    ) THEN
        ALTER TABLE `student_trasport_fees_master`
            ADD INDEX `fk_student_trasport_fees_master_student_id_idx` (`fk_student_id`);
    END IF;
END $$

DELIMITER ;

CALL _fee_receipt_duplicate_guard_indexes();
DROP PROCEDURE IF EXISTS _fee_receipt_duplicate_guard_indexes;
