# Repair Store Sale Vouchers (fake Student Receivable)

## 1. The problem

When a product was sold from the Store, the accounting voucher was posted with the wrong amounts.

**Example — 2 Ties at ₹55, paid ₹110 cash, stock before sale = 91:**

| Ledger | Posted (wrong) | Correct |
|---|---|---|
| Cash Account (Dr) | 110 | 110 |
| Student Receivable Account (Dr) | **4,895** | — (no line) |
| Product Sales (Cr) | **5,005** | 110 |

**Cause:** `Product::createStoreSalesAccountingVoucher()` calculated the sale value as
`price × quantity`, but `quantity` on the posted product row is the **stock on hand**.
The quantity actually sold is `min_quantity` (the same field `StoreModel::sell_product()` uses
to reduce stock). The difference between the inflated total and the cash received was then
posted as a Student Receivable that nobody owes.

**Effect on reports:**

- Day Book grand total higher than actual collection (06-Nov-2026: showed ₹18,685, actual ₹4,275)
- Student Receivable Account balance overstated
- Product Sales income overstated (Profit & Loss, Trial Balance, Balance Sheet all affected)

## 2. Code fix (deploy first)

File: `application/controllers/api/accounts/Product.php`, in `createStoreSalesAccountingVoucher()`:

```php
// before
$qty = (float) ($row['quantity'] ?? 0);

// after
// min_quantity is the sold qty (same field StoreModel::sell_product uses);
// 'quantity' on the row is the product's stock on hand, not the sale qty.
$qty = (float) ($row['min_quantity'] ?? 0);
```

> Deploy this **before** repairing data, otherwise new sales keep creating wrong vouchers.

After the fix, a Student Receivable line appears only when the student genuinely pays
less than the bill.

## 3. Files

| File | Purpose |
|---|---|
| `database/store_sale_receivable_fix.sql` | Preview + fix + verify |
| `database/store_sale_receivable_fix_rollback.sql` | Undo the fix from the backup table |

What the fix script does, **only for store sale vouchers that were fully paid**
(cash/bank received = receipt amount = total payable):

1. Backs up their `voucher_entries` rows into `bak_store_receivable_fix`
2. Writes an `UPDATE` row per voucher in `account_transaction_logs` (before values + reason)
3. Deletes the Student Receivable Dr line
4. Sets the Product Sales Cr line = cash/bank received

Vouchers with a genuine part-payment due are left untouched.
The script is safe to run more than once — already-fixed vouchers are skipped.

## 4. Steps (per server)

### Step 1 — Find affected tenant databases

```sql
SELECT table_schema FROM information_schema.tables WHERE table_name = 'account_vouchers';
```

For each database listed:

```sql
SELECT COUNT(*) FROM <db>.account_vouchers WHERE reference_module = 'store_sale';
```

Only databases with a count above 0 need the repair.

### Step 2 — Backup (mandatory)

```bash
mysqldump -uroot -p <db> account_vouchers voucher_entries account_transaction_logs > before_store_fix_<db>.sql
```

### Step 3 — Preview (changes nothing)

```sql
USE <db>;
SET @recv := (SELECT id FROM account_ledgers WHERE name = 'Student Receivable Account' LIMIT 1);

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
```

Check a few rows against the printed store receipts: `collected` should match the receipt,
`fake_receivable` is what will be removed.

### Step 4 — Run the fix

```bash
mysql -uroot -p <db> < database/store_sale_receivable_fix.sql
```

The output shows `vouchers_fixed` = number of vouchers corrected.

### Step 5 — Verify

The script ends with two checks; **both must be 0**:

| Check | Expected |
|---|---|
| `store_vouchers_with_receivable` | 0 |
| `unbalanced_store_vouchers` | 0 |

Then open the Day Book for an affected date:

```
GET /api/accounts/AccountsReport/dayBook?from_date=YYYY-MM-DD&to_date=YYYY-MM-DD&page=1&per_page=10
```

`grand_total` should equal the actual cash/bank collected that day, and store vouchers
should show only **Cash/Bank Dr** and **Product Sales Cr**.

### Step 6 — If something is wrong: rollback

```bash
mysql -uroot -p <db> < database/store_sale_receivable_fix_rollback.sql
```

This restores the original entries from `bak_store_receivable_fix`.
(If that also fails, restore from the Step 2 dump.)

## 5. Manual alternative (only a few vouchers)

In **Voucher Entry → Edit** for each wrong store voucher:

1. Delete the **Student Receivable Account** line
2. Change **Product Sales** to the same amount as the Cash/Bank line
3. Save

> The update API overwrites `reference_module` / `reference_id` with whatever the request
> sends. Make sure the edit screen sends them back (`store_sale` and the fee receipt id),
> otherwise the voucher loses its link to the store receipt.

If the period is already closed or reported, post one **Journal** voucher instead of editing:

| Ledger | Dr | Cr |
|---|---|---|
| Product Sales | total fake amount | |
| Student Receivable Account | | total fake amount |

Narration: *Reversal of excess store sale / receivable posted in error – RV-xxxx, RV-yyyy*

## 6. Repair log

| Date | Server / DB | Vouchers fixed | Backup table | Result |
|---|---|---|---|---|
| 2026-11-06 | local / `school_20260414194242` | 19 | `bak_store_receivable_fix_20261106` | Day Book 06-Nov: ₹18,685 → ₹4,275 (matches collection) |

> On `school_20260414194242` the backup table from the first run is named
> `bak_store_receivable_fix_20261106`; use that name if rolling back there.

## 7. Stock Issue / Return vouchers (second fix)

**Problem:** every Stock Issue of a **consumable** item posted a Journal voucher
(Dr Stationery Expense / Cr Store Inventory) that showed in the Day Book. A stock issue is an
internal hand-over — staff / departments don't pay — and store purchases are already booked
through Payment vouchers (adding stock posts nothing to Store Inventory), so this doubled the
expense and drove Store Inventory negative. Asset items (laptop, register book) never posted.

**Code fix (deploy first):**

- `application/libraries/StockIssueService.php` — no voucher, no ledger mapping required,
  cost price no longer mandatory (kept only for consumption reports)
- `application/libraries/StockReturnService.php` — reverses only if the original issue still
  carries an old voucher; new returns post nothing
- `application/controllers/api/accounts/StockIssue.php` — `expenseReport` returns
  `reconciliation: null` (nothing to reconcile)

**Data fix:** `database/stock_issue_voucher_cleanup.sql` — preview, backup
(`bak_stock_issue_vouchers`, `bak_stock_issue_voucher_entries`), DELETE audit log, unlink
`stock_issue.voucher_id` / `stock_return.voucher_id`, delete the vouchers, verify, and a commented
rollback block. Same steps as section 4: backup → preview → run → check `stock_issue_vouchers_left = 0`.

```bash
mysql -uroot -p <db> < database/stock_issue_voucher_cleanup.sql
```

| Date | Server / DB | Vouchers removed | Result |
|---|---|---|---|
| 2026-11-06 | local / `school_20260414194242` | 3 (₹450) | Stationery Expense and Store Inventory back to 0 |

## 8. Known open issues in the store sale flow (not fixed yet)

- No stock check before sale — 2 products already have negative stock
- Sales with quantity 0 are accepted (6 rows in `sell_product`)
- Sale price is taken from the request, not the `product` table
- If inserting into `transactions` / `transaction_store` fails, the DB transaction is left open
- A store due collected later has no automatic voucher (Dr Cash / Cr Student Receivable) — must be entered manually in Voucher Entry
