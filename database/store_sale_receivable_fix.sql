-- =====================================================================
-- Store sale voucher fix: remove fake "Student Receivable" lines
-- ---------------------------------------------------------------------
-- Bug: Product::createStoreSalesAccountingVoucher used the product's
-- stock-on-hand ('quantity') instead of the sold qty ('min_quantity'),
-- so Product Sales was inflated and the difference was posted as a
-- Student Receivable debit even though the student paid in full.
--
-- What this does (only for store_sale vouchers that were fully paid):
--   * backs up their voucher_entries to bak_store_receivable_fix
--   * writes an UPDATE row per voucher in account_transaction_logs
--   * deletes the Student Receivable Dr line
--   * sets the Product Sales Cr line = cash/bank received
--
-- Safe to run more than once: already-fixed vouchers are skipped.
-- Run per tenant DB:  USE school_xxxxxxxx;  then run this file.
-- Undo: database/store_sale_receivable_fix_rollback.sql
-- Applied: school_20260414194242 (19 vouchers, 2026-11-06)
-- =====================================================================

SET @recv := (SELECT id FROM account_ledgers WHERE name = 'Student Receivable Account' LIMIT 1);

-- ---- STEP 1: PREVIEW (run alone first; nothing is changed) ----------
SELECT v.id, v.voucher_no, fr.receipt_no,
       fr.receipt_amount AS collected,
       SUM(CASE WHEN ve.ledger_id = @recv THEN ve.amount ELSE 0 END) AS fake_receivable,
       SUM(CASE WHEN ve.entry_type = 'Cr' THEN ve.amount ELSE 0 END) AS posted_sales
FROM account_vouchers v
JOIN fee_receipt fr ON fr.id = v.reference_id
JOIN voucher_entries ve ON ve.voucher_id = v.id
WHERE v.reference_module = 'store_sale'
  AND v.id IN (SELECT voucher_id FROM voucher_entries WHERE ledger_id = @recv)
GROUP BY v.id
ORDER BY v.id;

-- ---- STEP 2: FIX ----------------------------------------------------
START TRANSACTION;

DROP TEMPORARY TABLE IF EXISTS fix_v;
CREATE TEMPORARY TABLE fix_v AS
SELECT v.id AS voucher_id,
       SUM(CASE WHEN ve.entry_type = 'Dr' AND ve.ledger_id <> @recv THEN ve.amount ELSE 0 END) AS paid
FROM account_vouchers v
JOIN voucher_entries ve ON ve.voucher_id = v.id
JOIN fee_receipt fr ON fr.id = v.reference_id
WHERE v.reference_module = 'store_sale'
  AND v.id IN (SELECT voucher_id FROM voucher_entries WHERE ledger_id = @recv)
GROUP BY v.id
-- only fully-paid sales: a real part-payment due is left untouched
HAVING paid > 0 AND paid = MAX(fr.receipt_amount) AND MAX(fr.receipt_amount) = MAX(fr.total_payable_amount);

CREATE TABLE IF NOT EXISTS bak_store_receivable_fix LIKE voucher_entries;
INSERT IGNORE INTO bak_store_receivable_fix
SELECT ve.* FROM voucher_entries ve WHERE ve.voucher_id IN (SELECT voucher_id FROM fix_v);

INSERT INTO account_transaction_logs (voucher_id, action, payload, user_id, ip_address)
SELECT f.voucher_id, 'UPDATE',
       JSON_OBJECT(
         'reason', 'Store sale bug fix: removed fake Student Receivable (stock qty used instead of sold qty)',
         'before', (SELECT JSON_ARRAYAGG(JSON_OBJECT('ledger_id', ve.ledger_id, 'entry_type', ve.entry_type, 'amount', ve.amount))
                    FROM voucher_entries ve WHERE ve.voucher_id = f.voucher_id),
         'after_sales_amount', f.paid),
       NULL, '127.0.0.1'
FROM fix_v f;

DELETE ve FROM voucher_entries ve
JOIN fix_v f ON f.voucher_id = ve.voucher_id
WHERE ve.ledger_id = @recv AND ve.entry_type = 'Dr';

UPDATE voucher_entries ve
JOIN fix_v f ON f.voucher_id = ve.voucher_id
SET ve.amount = f.paid
WHERE ve.entry_type = 'Cr';

SELECT COUNT(*) AS vouchers_fixed FROM fix_v;

COMMIT;

-- ---- STEP 3: VERIFY (both should return 0) --------------------------
SELECT COUNT(*) AS store_vouchers_with_receivable
FROM voucher_entries ve JOIN account_vouchers v ON v.id = ve.voucher_id
WHERE v.reference_module = 'store_sale' AND ve.ledger_id = @recv;

SELECT COUNT(*) AS unbalanced_store_vouchers FROM (
  SELECT ve.voucher_id
  FROM voucher_entries ve JOIN account_vouchers v ON v.id = ve.voucher_id
  WHERE v.reference_module = 'store_sale'
  GROUP BY ve.voucher_id
  HAVING SUM(IF(ve.entry_type = 'Dr', ve.amount, -ve.amount)) <> 0
) x;
