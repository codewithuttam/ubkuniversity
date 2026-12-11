-- Widens transactions.transaction_amount from DECIMAL(10,2) to DECIMAL(20,2).
--
-- DECIMAL(10,2) tops out at 99,999,999.99. With a non-strict sql_mode MySQL
-- silently clamps anything larger, so an income of 580,000,000 was stored in
-- `income` correctly but as 99,999,999.99 in `transactions`, and every report
-- that sums transactions (dashboard overview, income-vs-expense) showed the
-- clamped figure. DECIMAL(20,2) matches the accounting module's amounts.
--
-- Written defensively (checked against information_schema, nullability and
-- default preserved) so it is safe to run more than once, on any school
-- database. Review before running against production.

DELIMITER $$

DROP PROCEDURE IF EXISTS _transaction_amount_widen $$
CREATE PROCEDURE _transaction_amount_widen()
BEGIN
    DECLARE v_precision INT DEFAULT NULL;
    DECLARE v_nullable VARCHAR(3);
    DECLARE v_default TEXT;

    SELECT NUMERIC_PRECISION, IS_NULLABLE, COLUMN_DEFAULT
      INTO v_precision, v_nullable, v_default
      FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND COLUMN_NAME = 'transaction_amount'
     LIMIT 1;

    IF v_precision IS NOT NULL AND v_precision < 20 THEN
        SET @ddl = CONCAT(
            'ALTER TABLE `transactions` MODIFY `transaction_amount` DECIMAL(20,2) ',
            IF(v_nullable = 'YES', 'NULL', 'NOT NULL'),
            IF(v_default IS NULL, '', CONCAT(' DEFAULT ', QUOTE(TRIM(BOTH '''' FROM v_default))))
        );
        PREPARE stmt FROM @ddl;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END $$

DELIMITER ;

CALL _transaction_amount_widen();
DROP PROCEDURE IF EXISTS _transaction_amount_widen;

-- Repair income transactions that were clamped before the column was widened.
UPDATE `transactions` t
  JOIN `transaction_income` ti ON ti.fk_transaction_id = t.id
  JOIN `income` i ON i.id = ti.fk_income_id
   SET t.transaction_amount = i.amount
 WHERE t.transaction_amount = 99999999.99
   AND i.amount > 99999999.99;
