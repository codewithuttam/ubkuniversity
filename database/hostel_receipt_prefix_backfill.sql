-- Hostel fee receipt numbers: add the school receipt prefix
-- (fee_receipt_info.receipt_prefix), e.g. HST/000013 -> UBK/2026/HST/000013,
-- and keep the linked voucher narration in step.
-- New receipts get this format from HostelFeeReceiptModel::formatReceiptNo().
-- Safe to run more than once (only rows still starting with 'HST/' change).
-- Run per tenant DB: USE school_xxxxxxxx;
-- Applied: school_20260414194242 (2026-11-06)

START TRANSACTION;

UPDATE hostel_fee_receipts r
JOIN fee_receipt_info fi ON fi.fk_branchID = r.fk_branchID
SET r.receipt_no = CONCAT(TRIM(TRAILING '/' FROM TRIM(fi.receipt_prefix)), '/', r.receipt_no)
WHERE r.receipt_no LIKE 'HST/%'
  AND TRIM(TRAILING '/' FROM TRIM(COALESCE(fi.receipt_prefix, ''))) <> ''
  AND CHAR_LENGTH(CONCAT(TRIM(TRAILING '/' FROM TRIM(fi.receipt_prefix)), '/', r.receipt_no)) <= 30;

UPDATE account_vouchers v
JOIN hostel_fee_receipts r ON r.voucher_id = v.id
SET v.narration = CONCAT('Hostel fee receipt ', r.receipt_no)
WHERE v.reference_module = 'hostel_fee';

COMMIT;

SELECT r.receipt_no, v.voucher_no, v.narration
FROM hostel_fee_receipts r LEFT JOIN account_vouchers v ON v.id = r.voucher_id
ORDER BY r.receipt_seq;
