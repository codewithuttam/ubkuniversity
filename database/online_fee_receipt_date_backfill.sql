-- =====================================================================
-- Online fee receipts: back-date to the original payment date
-- ---------------------------------------------------------------------
-- Re-dates already-generated online fee-master receipts to
-- before_paymentgateway.created_at, so they match the payment gateway
-- portal date-wise. Updates, per receipt:
--   fee_receipt.receipt_date                       = DATE(created_at)
--   transactions.transaction_date                  = DATE(created_at)
--   student_fees_master.fess_collect_date          = DATE(created_at)
--   student_trasport_fees_master.fess_collect_date = DATE(created_at)
--   account_vouchers.transaction_date (fees_master voucher) = DATE(created_at)
--
-- Only receipts linked to a staged order are touched:
--   fee_receipt.TxnId = before_paymentgateway.order_id (same branch).
-- Older SabPaisa receipts that store the SabPaisa txnId (SP...) in
-- TxnId have no link to their order, so they are NOT changed.
--
-- Run per tenant database. Safe to run more than once.
-- Step 1 is a preview; check it before running step 2.
-- =====================================================================

-- USE school_20260414194242;

-- created_at is a TIMESTAMP: read it as IST so a payment made near
-- midnight lands on the same day the gateway portal shows.
SET time_zone = '+05:30';

DROP TEMPORARY TABLE IF EXISTS tmp_online_receipt_date;
CREATE TEMPORARY TABLE tmp_online_receipt_date (
    receipt_id INT NOT NULL PRIMARY KEY,
    order_id VARCHAR(50) NOT NULL,
    old_date DATE NULL,
    paid_date DATE NOT NULL
);

INSERT INTO tmp_online_receipt_date (receipt_id, order_id, old_date, paid_date)
SELECT fr.id, bp.order_id, fr.receipt_date, DATE(bp.created_at)
FROM fee_receipt fr
JOIN before_paymentgateway bp
    ON bp.order_id = fr.TxnId
   AND bp.branch_id = fr.fk_branchID
WHERE bp.recipt_genrated = 'YES'
  AND bp.created_at IS NOT NULL
  AND fr.receipt_type = 'Fees_master'
  AND fr.payment_mode = 'online';

-- ---------------------------------------------------------------------
-- STEP 1: preview (rows whose date will change)
-- ---------------------------------------------------------------------
SELECT t.receipt_id, fr.receipt_no, t.order_id,
       t.old_date AS receipt_date_now, t.paid_date AS receipt_date_new,
       tr.transaction_date AS transaction_date_now,
       av.transaction_date AS voucher_date_now
FROM tmp_online_receipt_date t
JOIN fee_receipt fr ON fr.id = t.receipt_id
LEFT JOIN transaction_fee_collection tfc ON tfc.receipt_id = t.receipt_id
LEFT JOIN transactions tr ON tr.id = tfc.fk_transaction_id
LEFT JOIN account_vouchers av
    ON av.reference_module = 'fees_master'
   AND av.reference_id = t.receipt_id
WHERE t.old_date <> t.paid_date
   OR tr.transaction_date <> t.paid_date
   OR av.transaction_date <> t.paid_date
ORDER BY t.receipt_id;

-- ---------------------------------------------------------------------
-- STEP 2: update
-- ---------------------------------------------------------------------
START TRANSACTION;

UPDATE fee_receipt fr
JOIN tmp_online_receipt_date t ON t.receipt_id = fr.id
SET fr.receipt_date = t.paid_date
WHERE fr.receipt_date <> t.paid_date OR fr.receipt_date IS NULL;

UPDATE transactions tr
JOIN transaction_fee_collection tfc ON tfc.fk_transaction_id = tr.id
JOIN tmp_online_receipt_date t ON t.receipt_id = tfc.receipt_id
SET tr.transaction_date = t.paid_date
WHERE tr.transaction_date <> t.paid_date OR tr.transaction_date IS NULL;

UPDATE student_fees_master sfm
JOIN tmp_online_receipt_date t ON t.receipt_id = sfm.fk_receipt_id
SET sfm.fess_collect_date = t.paid_date
WHERE sfm.fess_collect_date <> t.paid_date;

UPDATE student_trasport_fees_master stfm
JOIN tmp_online_receipt_date t ON t.receipt_id = stfm.fk_receipt_id
SET stfm.fess_collect_date = t.paid_date
WHERE stfm.fess_collect_date <> t.paid_date;

UPDATE account_vouchers av
JOIN tmp_online_receipt_date t
    ON av.reference_module = 'fees_master'
   AND av.reference_id = t.receipt_id
SET av.transaction_date = t.paid_date
WHERE av.transaction_date <> t.paid_date OR av.transaction_date IS NULL;

COMMIT;

DROP TEMPORARY TABLE IF EXISTS tmp_online_receipt_date;
