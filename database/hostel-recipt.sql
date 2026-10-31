-- Hostel Management Module — fee receipts
-- Run once per tenant school_* database that already has the hostel
-- tables (database/hostel_management.sql), and on the new-school template.
-- Safe to re-run: the table is IF NOT EXISTS and the backfill skips any
-- branch that already has receipts.
-- Docs: docs/hostel/hostel-recipt.md
--
-- One row per payment collected against a hostel_fee_transactions row
-- (a fee paid in two instalments gets two receipts). receipt_seq is a
-- per-branch running number; receipt_no is its printable form
-- (HST/000001). Kept separate from the academic fee_receipt table so
-- hostel collections do not leak into the academic fee reports.
CREATE TABLE IF NOT EXISTS `hostel_fee_receipts` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `receipt_seq` int unsigned NOT NULL,
  `receipt_no` varchar(30) NOT NULL,
  `fee_transaction_id` int unsigned NOT NULL,
  `allocation_id` int unsigned NOT NULL,
  `student_id` int NOT NULL,
  `session_id` int NOT NULL,
  `amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `balance_after` decimal(15,2) NOT NULL DEFAULT '0.00',
  `payment_mode` varchar(30) DEFAULT NULL,
  `payment_date` date NOT NULL,
  `reference_no` varchar(100) DEFAULT NULL,
  `remarks` varchar(500) DEFAULT NULL,
  `voucher_id` int DEFAULT NULL,
  `received_by` int DEFAULT NULL,
  `received_by_type` enum('admin','staff') DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_branch_receipt_seq` (`fk_branchID`,`receipt_seq`),
  KEY `idx_fee_transaction` (`fee_transaction_id`),
  KEY `idx_branch_student_session` (`fk_branchID`,`student_id`,`session_id`),
  KEY `idx_branch_payment_date` (`fk_branchID`,`payment_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Backfill: payments collected before this table existed only bumped
-- paid_amount, so give each paid/partial fee one receipt for what has
-- been paid so far (payment_date falls back to the last update time).
INSERT INTO `hostel_fee_receipts`
  (`fk_branchID`, `receipt_seq`, `receipt_no`, `fee_transaction_id`, `allocation_id`, `student_id`, `session_id`,
   `amount`, `balance_after`, `payment_mode`, `payment_date`, `remarks`, `voucher_id`, `received_by`)
SELECT t.fk_branchID, t.seq, CONCAT('HST/', LPAD(t.seq, 6, '0')), t.id, t.allocation_id, t.student_id, t.session_id,
       t.paid_amount, t.amount - t.paid_amount, NULL, DATE(t.updated_at), 'Backfilled receipt', t.voucher_id, NULL
FROM (
  SELECT f.*, ROW_NUMBER() OVER (PARTITION BY f.fk_branchID ORDER BY f.id) AS seq
  FROM `hostel_fee_transactions` f
  WHERE f.paid_amount > 0
    AND NOT EXISTS (SELECT 1 FROM `hostel_fee_receipts` r WHERE r.fee_transaction_id = f.id)
) t
WHERE NOT EXISTS (SELECT 1 FROM `hostel_fee_receipts` r2 WHERE r2.fk_branchID = t.fk_branchID);
