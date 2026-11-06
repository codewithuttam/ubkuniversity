-- =====================================================================
-- Stock Issue / Return: remove accounting vouchers
-- ---------------------------------------------------------------------
-- Stock Issue is an internal hand-over (staff / department do not pay),
-- and store purchases are already booked through Payment vouchers, so the
-- Journal "Dr Stationery Expense / Cr Store Inventory" posted on every
-- consumable issue doubled the expense and drove Store Inventory negative.
-- Code no longer posts these (StockIssueService / StockReturnService).
--
-- This removes the old vouchers (reference_module stock_issue / stock_return):
--   * backs up voucher + entries to bak_stock_issue_vouchers / bak_stock_issue_voucher_entries
--   * writes a DELETE row per voucher in account_transaction_logs
--   * clears voucher_id on stock_issue / stock_return
--   * deletes the vouchers and their entries
-- Safe to run more than once. Run per tenant DB: USE school_xxxxxxxx;
-- Applied: school_20260414194242 (3 vouchers, Rs 450, 2026-11-06)
-- =====================================================================

-- ---- PREVIEW --------------------------------------------------------
SELECT v.id, v.voucher_no, v.transaction_date, v.reference_module, v.reference_id, v.narration,
       SUM(IF(ve.entry_type = 'Dr', ve.amount, 0)) AS amount
FROM account_vouchers v
JOIN voucher_entries ve ON ve.voucher_id = v.id
WHERE v.reference_module IN ('stock_issue', 'stock_return')
GROUP BY v.id
ORDER BY v.id;

-- ---- FIX ------------------------------------------------------------
START TRANSACTION;

DROP TEMPORARY TABLE IF EXISTS fix_si;
CREATE TEMPORARY TABLE fix_si AS
SELECT id AS voucher_id, reference_module, reference_id
FROM account_vouchers
WHERE reference_module IN ('stock_issue', 'stock_return');

CREATE TABLE IF NOT EXISTS bak_stock_issue_vouchers LIKE account_vouchers;
INSERT IGNORE INTO bak_stock_issue_vouchers
SELECT v.* FROM account_vouchers v WHERE v.id IN (SELECT voucher_id FROM fix_si);

CREATE TABLE IF NOT EXISTS bak_stock_issue_voucher_entries LIKE voucher_entries;
INSERT IGNORE INTO bak_stock_issue_voucher_entries
SELECT ve.* FROM voucher_entries ve WHERE ve.voucher_id IN (SELECT voucher_id FROM fix_si);

INSERT INTO account_transaction_logs (voucher_id, action, payload, user_id, ip_address)
SELECT f.voucher_id, 'DELETE',
       JSON_OBJECT(
         'reason', 'Stock issue/return must not post to accounts (internal hand-over, purchase already expensed)',
         'reference_module', f.reference_module,
         'reference_id', f.reference_id,
         'entries', (SELECT JSON_ARRAYAGG(JSON_OBJECT('ledger_id', ve.ledger_id, 'entry_type', ve.entry_type, 'amount', ve.amount))
                     FROM voucher_entries ve WHERE ve.voucher_id = f.voucher_id)),
       NULL, '127.0.0.1'
FROM fix_si f;

UPDATE stock_issue SET voucher_id = NULL
WHERE voucher_id IN (SELECT voucher_id FROM fix_si);

UPDATE stock_return SET voucher_id = NULL
WHERE voucher_id IN (SELECT voucher_id FROM fix_si);

DELETE FROM voucher_entries WHERE voucher_id IN (SELECT voucher_id FROM fix_si);
DELETE FROM account_vouchers WHERE id IN (SELECT voucher_id FROM fix_si);

SELECT COUNT(*) AS vouchers_removed FROM fix_si;

COMMIT;

-- ---- VERIFY (should be 0) -------------------------------------------
SELECT COUNT(*) AS stock_issue_vouchers_left
FROM account_vouchers WHERE reference_module IN ('stock_issue', 'stock_return');

-- ---- ROLLBACK (only if needed) --------------------------------------
-- START TRANSACTION;
-- INSERT INTO account_vouchers SELECT * FROM bak_stock_issue_vouchers;
-- INSERT INTO voucher_entries  SELECT * FROM bak_stock_issue_voucher_entries;
-- UPDATE stock_issue  si JOIN bak_stock_issue_vouchers b ON b.reference_module = 'stock_issue'  AND b.reference_id = si.id SET si.voucher_id = b.id;
-- UPDATE stock_return sr JOIN bak_stock_issue_vouchers b ON b.reference_module = 'stock_return' AND b.reference_id = sr.id SET sr.voucher_id = b.id;
-- COMMIT;
