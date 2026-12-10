<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityProcurementModel.php';

/**
 * Tenant-DB access for university procurement part 2 (module M8b; tenant
 * migration 20261209_016): settings, goods receipts and service acceptances,
 * inspectors, short-closed orders, vendor invoices with their lines and
 * budget charges, TDS rates, payments and the invoices they settle. Extends
 * the M8a model so orders, requisitions, budgets and tags are read in one
 * place. The existing stock_transactions and product tables are written only
 * the way "Add stock" writes them (one approved IN row, quantity added).
 */
class UniversityPayablesModel extends UniversityProcurementModel
{
    private const SETTINGS = 'proc_settings';
    private const RECEIPTS = 'proc_receipts';
    private const RECEIPT_LINES = 'proc_receipt_lines';
    private const INSPECTORS = 'proc_receipt_inspectors';
    private const CLOSURES = 'proc_order_closures';
    private const INVOICES = 'proc_invoices';
    private const INVOICE_LINES = 'proc_invoice_lines';
    private const CHARGES = 'proc_invoice_charges';
    private const TDS = 'proc_tds_rates';
    private const PAYMENTS = 'proc_payments';
    private const PAID = 'proc_payment_invoices';
    /** M9 (tenant migration 018): vendor expense bills an M8b payment can settle; read only when the tables exist. */
    private const BILLS = 'uni_exp_bills';
    private const PAID_BILLS = 'uni_exp_bill_payments';

    /** Invoice statuses that hold order quantity. */
    public const LIVE_INVOICE = ['draft', 'pending', 'returned', 'approved'];
    /** Payment statuses that hold invoice amounts. */
    public const LIVE_PAYMENT = ['draft', 'pending', 'returned', 'approved'];

    public function isAvailable(): bool
    {
        if (!parent::isAvailable()) {
            return false;
        }
        foreach ([self::SETTINGS, self::RECEIPTS, self::RECEIPT_LINES, self::INSPECTORS, self::CLOSURES, self::INVOICES, self::INVOICE_LINES, self::CHARGES, self::TDS,
            self::PAYMENTS, self::PAID, 'uni_fin_postings', 'uni_fin_posting_rules', 'stock_transactions', 'payment_modes', 'account_vouchers'] as $table) {
            if (!$this->db->table_exists($table)) {
                return false;
            }
        }

        return true;
    }

    // --------------------------------------------------------------- settings

    public function settings(int $branchId): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->get(self::SETTINGS)->row_array();

        return $row ?: null;
    }

    public function saveSettings(int $branchId, array $row): void
    {
        $columns = array_keys($row);
        $this->db->query('INSERT INTO ' . self::SETTINGS . ' (fk_branchID, ' . implode(', ', $columns) . ') VALUES (?' . str_repeat(', ?', count($columns)) . ') ON DUPLICATE KEY UPDATE '
            . implode(', ', array_map(static fn ($c) => "$c = VALUES($c)", $columns)), array_merge([$branchId], array_values($row)));
    }

    // -------------------------------------------------------------- reference

    /** M7 profile fields used for TDS and MSME. */
    public function vendorProfile(int $vendorId): ?array
    {
        $row = $this->db->select('v.id, v.name, v.address, v.gst, p.status AS profile_status, p.vendor_code, p.legal_type, p.pan, p.tds_section, p.msme_category, p.udyam_number, p.msme_valid_till, p.payment_terms_days')
            ->from('vendor v')->join('uni_vendor_profiles p', 'p.vendor_id = v.id', 'left')->where('v.id', $vendorId)->get()->row_array();

        return $row ?: null;
    }

    /** @return array<int, string> staff id => full name */
    public function staffNames(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = $this->db->select("id, TRIM(CONCAT(IFNULL(name, ''), ' ', IFNULL(surname, ''))) AS full_name", false)->where_in('id', array_values(array_unique($ids)))->get('staff')->result_array();

        return array_column($rows, 'full_name', 'id');
    }

    public function paymentMode(int $id): ?array
    {
        $row = $this->db->where('id', $id)->get('payment_modes')->row_array();

        return $row ?: null;
    }

    /** Paying accounts: active proc_payment / approved rules with a bank_... role in force on $date (latest per role), with the ledger. */
    public function payingAccounts(int $branchId, string $date): array
    {
        $rows = $this->db->select('r.line_role, r.ledger_id, r.effective_from, l.name AS ledger_name, l.code AS ledger_code, l.status AS ledger_status')->from('uni_fin_posting_rules r')
            ->join('account_ledgers l', 'l.id = r.ledger_id')->where('r.fk_branchID', $branchId)->where('r.source_module', 'proc_payment')->where('r.event', 'approved')
            ->like('r.line_role', 'bank_', 'after')->where('r.status', 'active')->where('r.effective_from <=', $date)->order_by('r.line_role', 'ASC')->order_by('r.effective_from', 'DESC')->get()->result_array();
        $out = [];
        foreach ($rows as $r) {
            $out[$r['line_role']] ??= $r;
        }

        return array_values($out);
    }

    // ---------------------------------------------------------------- receipts

    /** Filters: ids, order_id, status, statuses, receipt_kind, q. */
    public function receipts(int $branchId, array $filters = [], int $limit = 500): array
    {
        $this->db->select('r.*, o.po_no, o.vendor_id, o.status AS order_status, v.name AS vendor_name')->from(self::RECEIPTS . ' r')->join('proc_orders o', 'o.id = r.order_id')
            ->join('vendor v', 'v.id = o.vendor_id')->where('r.fk_branchID', $branchId);
        foreach (['order_id' => 'r.order_id', 'status' => 'r.status', 'receipt_kind' => 'r.receipt_kind'] as $key => $column) {
            if (!empty($filters[$key])) {
                $this->db->where($column, $filters[$key]);
            }
        }
        foreach (['ids' => 'r.id', 'statuses' => 'r.status'] as $key => $column) {
            if (!empty($filters[$key])) {
                $this->db->where_in($column, $filters[$key]);
            }
        }
        if (!empty($filters['q'])) {
            $this->db->group_start()->like('r.grn_no', $filters['q'])->or_like('o.po_no', $filters['q'])->or_like('v.name', $filters['q'])->or_like('r.challan_no', $filters['q'])->group_end();
        }

        return $this->db->order_by('r.id', 'DESC')->limit($limit)->get()->result_array();
    }

    public function receipt(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::RECEIPTS . ' WHERE fk_branchID = ? AND id = ? FOR UPDATE', [$branchId, $id]);
        }
        $rows = $id > 0 ? $this->receipts($branchId, ['ids' => [$id]], 1) : [];

        return $rows[0] ?? null;
    }

    public function insertReceipt(array $row): int
    {
        $this->db->insert(self::RECEIPTS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateReceipt(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::RECEIPTS, $row);
    }

    /** Lines with the order line (number, kind, item, unit, ordered quantity) and its requisition units. */
    public function receiptLines(int $receiptId): array
    {
        return $this->db->select('rl.*, ol.line_no, ol.line_kind, ol.product_id, ol.description, ol.unit_name, ol.item_class, ol.quantity AS ordered_quantity')
            ->from(self::RECEIPT_LINES . ' rl')->join('proc_order_lines ol', 'ol.id = rl.order_line_id')->where('rl.receipt_id', $receiptId)
            ->order_by('ol.line_no', 'ASC')->get()->result_array();
    }

    public function replaceReceiptLines(int $receiptId, array $lines): void
    {
        $this->db->where('receipt_id', $receiptId)->delete(self::RECEIPT_LINES);
        if ($lines !== []) {
            $this->db->insert_batch(self::RECEIPT_LINES, array_map(static fn ($l) => $l + ['receipt_id' => $receiptId], $lines));
        }
    }

    public function updateReceiptLine(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::RECEIPT_LINES, $row);
    }

    public function inspectors(int $receiptId): array
    {
        return $this->db->where('receipt_id', $receiptId)->order_by('staff_id', 'ASC')->get(self::INSPECTORS)->result_array();
    }

    public function replaceInspectors(int $receiptId, array $staffIds): void
    {
        $this->db->where('receipt_id', $receiptId)->delete(self::INSPECTORS);
        foreach ($staffIds as $id) {
            $this->db->insert(self::INSPECTORS, ['receipt_id' => $receiptId, 'staff_id' => $id]);
        }
    }

    public function signInspector(int $receiptId, int $staffId, ?string $at): void
    {
        $this->db->where('receipt_id', $receiptId)->where('staff_id', $staffId)->update(self::INSPECTORS, ['signed_at' => $at]);
    }

    public function clearSignatures(int $receiptId): void
    {
        $this->db->where('receipt_id', $receiptId)->update(self::INSPECTORS, ['signed_at' => null]);
    }

    /**
     * Per order line of an order: accepted (accepted receipts) and pending (received on draft / inspected receipts), excluding one receipt.
     * @return array<int, array{accepted:string, pending:string}>
     */
    public function receivedByOrderLine(int $orderId, int $exceptReceiptId = 0): array
    {
        $rows = $this->db->query("SELECT rl.order_line_id, SUM(CASE WHEN r.status = 'accepted' THEN rl.accepted_quantity ELSE 0 END) AS accepted,
            SUM(CASE WHEN r.status IN ('draft','inspected') THEN rl.received_quantity ELSE 0 END) AS pending
            FROM " . self::RECEIPT_LINES . ' rl JOIN ' . self::RECEIPTS . " r ON r.id = rl.receipt_id WHERE r.order_id = ? AND r.id <> ? GROUP BY rl.order_line_id", [$orderId, $exceptReceiptId])->result_array();

        return array_column($rows, null, 'order_line_id');
    }

    public function liveUnacceptedReceipts(int $orderId): array
    {
        return array_column($this->db->select('grn_no')->where('order_id', $orderId)->where_in('status', ['draft', 'inspected'])->get(self::RECEIPTS)->result_array(), 'grn_no');
    }

    /** Latest acceptance date of the accepted receipts of an order. */
    public function lastAcceptance(int $orderId): ?string
    {
        $row = $this->db->select_max('accepted_on', 'd')->where('order_id', $orderId)->where('status', 'accepted')->get(self::RECEIPTS)->row_array();

        return $row['d'] ?? null;
    }

    /** Accepted quantities of an order by date (oldest first). */
    public function acceptanceTimeline(int $orderId): array
    {
        return $this->db->select('rl.order_line_id, r.accepted_on, rl.accepted_quantity')->from(self::RECEIPT_LINES . ' rl')->join(self::RECEIPTS . ' r', 'r.id = rl.receipt_id')
            ->where('r.order_id', $orderId)->where('r.status', 'accepted')->where('rl.accepted_quantity >', 0)->order_by('r.accepted_on', 'ASC')->order_by('r.id', 'ASC')->get()->result_array();
    }

    /** One approved stock IN row and the product quantity, as StoreModel::addStock does without the approval step. Returns the stock row id. */
    public function stockIn(int $productId, int $qty, string $date, string $reference, string $remarks): int
    {
        $this->db->insert('stock_transactions', ['product_id' => $productId, 'qty' => $qty, 'type' => 'IN', 'tran_date' => $date, 'reference_no' => mb_substr($reference, 0, 50),
            'remarks' => mb_substr($remarks, 0, 255), 'approval_status' => 'Approved']);
        $id = (int) $this->db->insert_id();
        $this->db->query('UPDATE product SET quantity = quantity + ? WHERE id = ?', [$qty, $productId]);

        return $id;
    }

    public function stockRow(int $id): ?array
    {
        $row = $this->db->where('id', $id)->get('stock_transactions')->row_array();

        return $row ?: null;
    }

    public function insertRating(array $row): void
    {
        $this->db->query('INSERT IGNORE INTO uni_vendor_ratings (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')', array_values($row));
    }

    // ---------------------------------------------------------------- closures

    public function closure(int $orderId): ?array
    {
        $row = $this->db->where('order_id', $orderId)->get(self::CLOSURES)->row_array();

        return $row ?: null;
    }

    public function insertClosure(array $row): void
    {
        $this->db->insert(self::CLOSURES, $row);
    }

    // ---------------------------------------------------------------- invoices

    /** Filters: ids, order_id, order_ids, vendor_id, year_id, status, statuses, payment_status, payment_statuses, msme, q. */
    public function invoices(int $branchId, array $filters = [], int $limit = 500): array
    {
        $this->db->select('i.*, o.po_no, o.msme_category, v.name AS vendor_name, y.code AS year_code, w.status AS approval_status')->from(self::INVOICES . ' i')
            ->join('proc_orders o', 'o.id = i.order_id')->join('vendor v', 'v.id = i.vendor_id')->join('uni_fin_years y', 'y.id = i.year_id')
            ->join('uni_workflow_instances w', 'w.id = i.workflow_instance_id', 'left')->where('i.fk_branchID', $branchId);
        foreach (['order_id' => 'i.order_id', 'vendor_id' => 'i.vendor_id', 'year_id' => 'i.year_id', 'status' => 'i.status', 'payment_status' => 'i.payment_status'] as $key => $column) {
            if (!empty($filters[$key])) {
                $this->db->where($column, $filters[$key]);
            }
        }
        foreach (['ids' => 'i.id', 'order_ids' => 'i.order_id', 'statuses' => 'i.status', 'payment_statuses' => 'i.payment_status'] as $key => $column) {
            if (!empty($filters[$key])) {
                $this->db->where_in($column, $filters[$key]);
            }
        }
        if (!empty($filters['msme'])) {
            $this->db->where('i.msme_applicable', 1);
        }
        if (!empty($filters['q'])) {
            $this->db->group_start()->like('i.invoice_no', $filters['q'])->or_like('i.vendor_invoice_no', $filters['q'])->or_like('o.po_no', $filters['q'])->or_like('v.name', $filters['q'])->group_end();
        }

        return $this->db->order_by('i.id', 'DESC')->limit($limit)->get()->result_array();
    }

    public function invoice(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::INVOICES . ' WHERE fk_branchID = ? AND id = ? FOR UPDATE', [$branchId, $id]);
        }
        $rows = $id > 0 ? $this->invoices($branchId, ['ids' => [$id]], 1) : [];

        return $rows[0] ?? null;
    }

    /** Locks invoices (id order) and returns them keyed by id. */
    public function lockInvoices(int $branchId, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);
        if ($ids === []) {
            return [];
        }
        $this->db->query('SELECT id FROM ' . self::INVOICES . ' WHERE fk_branchID = ? AND id IN (' . implode(',', $ids) . ') ORDER BY id FOR UPDATE', [$branchId]);

        return array_column($this->invoices($branchId, ['ids' => $ids], count($ids)), null, 'id');
    }

    public function insertInvoice(array $row): int
    {
        $this->db->insert(self::INVOICES, $row);

        return (int) $this->db->insert_id();
    }

    public function updateInvoice(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::INVOICES, $row);
    }

    public function vendorInvoiceTaken(int $vendorId, int $yearId, string $number, int $exceptId): ?string
    {
        $row = $this->db->select('invoice_no')->where('vendor_id', $vendorId)->where('year_id', $yearId)->where('live_vendor_invoice_no', $number)->where('id <>', $exceptId)
            ->get(self::INVOICES)->row_array();

        return $row['invoice_no'] ?? null;
    }

    public function invoiceLines(int $invoiceId): array
    {
        return $this->db->select('il.*, ol.line_no, ol.line_kind, ol.product_id, ol.description, ol.unit_name, ol.item_class, ol.gst_type, ol.gst_rate, ol.rate AS order_rate')
            ->from(self::INVOICE_LINES . ' il')->join('proc_order_lines ol', 'ol.id = il.order_line_id')->where('il.invoice_id', $invoiceId)->order_by('ol.line_no', 'ASC')->get()->result_array();
    }

    public function replaceInvoiceLines(int $invoiceId, array $lines): void
    {
        $this->db->where('invoice_id', $invoiceId)->delete(self::INVOICE_LINES);
        if ($lines !== []) {
            $this->db->insert_batch(self::INVOICE_LINES, array_map(static fn ($l) => $l + ['invoice_id' => $invoiceId], $lines));
        }
    }

    /**
     * Quantity per order line on invoices of the order, excluding one invoice.
     * @return array<int, array{live:string, approved:string}>
     */
    public function invoicedByOrderLine(int $orderId, int $exceptInvoiceId = 0): array
    {
        $rows = $this->db->query("SELECT il.order_line_id, SUM(il.quantity) AS live, SUM(CASE WHEN i.status = 'approved' THEN il.quantity ELSE 0 END) AS approved
            FROM " . self::INVOICE_LINES . ' il JOIN ' . self::INVOICES . " i ON i.id = il.invoice_id WHERE i.order_id = ? AND i.id <> ? AND i.status IN ('draft','pending','returned','approved')
            GROUP BY il.order_line_id", [$orderId, $exceptInvoiceId])->result_array();

        return array_column($rows, null, 'order_line_id');
    }

    public function insertCharge(array $row): void
    {
        $this->db->insert(self::CHARGES, $row);
    }

    public function charges(int $invoiceId): array
    {
        return $this->db->select('c.*, il.order_line_id, r.req_no, l.requisition_id, l.line_no AS requisition_line_no, u.name AS org_unit_name, h.code AS head_code, f.code AS fund_code')
            ->from(self::CHARGES . ' c')->join(self::INVOICE_LINES . ' il', 'il.id = c.invoice_line_id')->join('proc_requisition_lines l', 'l.id = c.requisition_line_id')
            ->join('proc_requisitions r', 'r.id = l.requisition_id')->join('uni_org_units u', 'u.id = c.org_unit_id')->join('uni_fin_budget_heads h', 'h.id = c.budget_head_id')
            ->join('uni_fin_funds f', 'f.id = c.fund_id')->where('il.invoice_id', $invoiceId)->order_by('c.id', 'ASC')->get()->result_array();
    }

    /**
     * Released and invoiced quantity per order line and requisition line on approved invoices of an order.
     * @return array<string, array{released:string, quantity:string}> keyed "orderLineId:requisitionLineId"
     */
    public function approvedCharges(int $orderId, int $exceptInvoiceId = 0): array
    {
        $rows = $this->db->query('SELECT il.order_line_id, c.requisition_line_id, SUM(c.released_amount) AS released, SUM(c.quantity) AS quantity FROM ' . self::CHARGES . ' c
            JOIN ' . self::INVOICE_LINES . ' il ON il.id = c.invoice_line_id JOIN ' . self::INVOICES . " i ON i.id = il.invoice_id
            WHERE i.order_id = ? AND i.status = 'approved' AND i.id <> ? GROUP BY il.order_line_id, c.requisition_line_id", [$orderId, $exceptInvoiceId])->result_array();
        $out = [];
        foreach ($rows as $r) {
            $out[$r['order_line_id'] . ':' . $r['requisition_line_id']] = ['released' => $r['released'], 'quantity' => $r['quantity']];
        }

        return $out;
    }

    /** Taxable total of the vendor's approved invoices and M9 expense bills in a financial year, excluding one invoice / bill. */
    public function vendorYearTaxable(int $vendorId, int $yearId, int $exceptInvoiceId, int $exceptBillId = 0): string
    {
        $sql = "SELECT COALESCE(SUM(taxable_total), 0) AS t FROM " . self::INVOICES . " WHERE vendor_id = ? AND year_id = ? AND status = 'approved' AND id <> ?";
        $params = [$vendorId, $yearId, $exceptInvoiceId];
        if ($this->billsInstalled()) {
            $sql = 'SELECT (' . $sql . ") + (SELECT COALESCE(SUM(taxable_total), 0) FROM " . self::BILLS . " WHERE vendor_id = ? AND year_id = ? AND status = 'approved' AND id <> ?) AS t";
            $params = array_merge($params, [$vendorId, $yearId, $exceptBillId]);
        }

        return (string) $this->db->query($sql, $params)->row_array()['t'];
    }

    /** Approved invoices of the vendor in the year paid without TDS (for the threshold warning). */
    public function paidWithoutTds(int $vendorId, int $yearId, int $exceptInvoiceId): array
    {
        return array_column($this->db->query("SELECT i.invoice_no FROM " . self::INVOICES . ' i WHERE i.vendor_id = ? AND i.year_id = ? AND i.status = \'approved\' AND i.id <> ? AND i.paid_amount > 0
            AND NOT EXISTS (SELECT 1 FROM ' . self::PAID . ' pi JOIN ' . self::PAYMENTS . " p ON p.id = pi.payment_id WHERE pi.invoice_id = i.id AND p.status = 'approved' AND pi.tds_amount > 0)",
            [$vendorId, $yearId, $exceptInvoiceId])->result_array(), 'invoice_no');
    }

    // ---------------------------------------------------------------- TDS rates

    public function tdsRates(int $branchId, array $filters = []): array
    {
        $this->db->where('fk_branchID', $branchId);
        if (!empty($filters['ids'])) {
            $this->db->where_in('id', $filters['ids']);
        }
        if (!empty($filters['status'])) {
            $this->db->where('status', $filters['status']);
        }

        return $this->db->order_by('section', 'ASC')->order_by('effective_from', 'DESC')->get(self::TDS)->result_array();
    }

    public function tdsRate(int $branchId, int $id): ?array
    {
        $rows = $id > 0 ? $this->tdsRates($branchId, ['ids' => [$id]]) : [];

        return $rows[0] ?? null;
    }

    public function tdsInForce(int $branchId, string $section, string $date): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('section', $section)->where('status', 'active')->where('effective_from <=', $date)
            ->order_by('effective_from', 'DESC')->limit(1)->get(self::TDS)->row_array();

        return $row ?: null;
    }

    public function countTdsRates(int $branchId): int
    {
        return (int) $this->db->where('fk_branchID', $branchId)->count_all_results(self::TDS);
    }

    public function tdsTaken(int $branchId, string $section, string $from, int $exceptId): bool
    {
        return $this->db->where('fk_branchID', $branchId)->where('section', $section)->where('effective_from', $from)->where('id <>', $exceptId)->count_all_results(self::TDS) > 0;
    }

    public function insertTdsRate(array $row): int
    {
        $this->db->insert(self::TDS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateTdsRate(int $branchId, int $id, array $row): void
    {
        $this->db->where('fk_branchID', $branchId)->where('id', $id)->update(self::TDS, $row);
    }

    // ---------------------------------------------------------------- payments

    /** Filters: ids, vendor_id, year_id, status, statuses, q. */
    public function payments(int $branchId, array $filters = [], int $limit = 500): array
    {
        $this->db->select('p.*, v.name AS vendor_name, y.code AS year_code, m.name AS payment_mode_name, w.status AS approval_status')->from(self::PAYMENTS . ' p')
            ->join('vendor v', 'v.id = p.vendor_id')->join('uni_fin_years y', 'y.id = p.year_id')->join('payment_modes m', 'm.id = p.payment_mode_id', 'left')
            ->join('uni_workflow_instances w', 'w.id = p.workflow_instance_id', 'left')->where('p.fk_branchID', $branchId);
        foreach (['vendor_id' => 'p.vendor_id', 'year_id' => 'p.year_id', 'status' => 'p.status'] as $key => $column) {
            if (!empty($filters[$key])) {
                $this->db->where($column, $filters[$key]);
            }
        }
        foreach (['ids' => 'p.id', 'statuses' => 'p.status'] as $key => $column) {
            if (!empty($filters[$key])) {
                $this->db->where_in($column, $filters[$key]);
            }
        }
        if (!empty($filters['q'])) {
            $this->db->group_start()->like('p.pv_no', $filters['q'])->or_like('v.name', $filters['q'])->or_like('p.instrument_no', $filters['q'])->group_end();
        }

        return $this->db->order_by('p.id', 'DESC')->limit($limit)->get()->result_array();
    }

    public function payment(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::PAYMENTS . ' WHERE fk_branchID = ? AND id = ? FOR UPDATE', [$branchId, $id]);
        }
        $rows = $id > 0 ? $this->payments($branchId, ['ids' => [$id]], 1) : [];

        return $rows[0] ?? null;
    }

    public function insertPayment(array $row): int
    {
        $this->db->insert(self::PAYMENTS, $row);

        return (int) $this->db->insert_id();
    }

    public function updatePayment(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::PAYMENTS, $row);
    }

    public function paymentInvoices(int $paymentId): array
    {
        return $this->db->select('pi.*, i.invoice_no, i.vendor_invoice_no, i.vendor_invoice_date, i.invoice_total, i.taxable_total, i.order_id, o.po_no')->from(self::PAID . ' pi')
            ->join(self::INVOICES . ' i', 'i.id = pi.invoice_id')->join('proc_orders o', 'o.id = i.order_id')->where('pi.payment_id', $paymentId)->order_by('pi.id', 'ASC')->get()->result_array();
    }

    public function replacePaymentInvoices(int $paymentId, array $rows): void
    {
        $this->db->where('payment_id', $paymentId)->delete(self::PAID);
        if ($rows !== []) {
            $this->db->insert_batch(self::PAID, array_map(static fn ($r) => $r + ['payment_id' => $paymentId], $rows));
        }
    }

    /**
     * Per invoice: gross on other live payments not yet approved, and whether any other live payment row exists (TDS is taken on the first one).
     * @return array<int, array{unapproved:string, row_count:int}>
     */
    public function otherPaymentRows(array $invoiceIds, int $exceptPaymentId): array
    {
        if ($invoiceIds === []) {
            return [];
        }
        $rows = $this->db->select("pi.invoice_id, SUM(CASE WHEN p.status <> 'approved' THEN pi.gross_amount ELSE 0 END) AS unapproved, COUNT(*) AS row_count", false)->from(self::PAID . ' pi')
            ->join(self::PAYMENTS . ' p', 'p.id = pi.payment_id')->where_in('pi.invoice_id', $invoiceIds)->where_in('p.status', self::LIVE_PAYMENT)->where('p.id <>', $exceptPaymentId)
            ->group_by('pi.invoice_id')->get()->result_array();

        return array_column($rows, null, 'invoice_id');
    }

    /** Whether M9 vendor expense bills (tenant migration 018) are installed. */
    public function billsInstalled(): bool
    {
        return $this->db->table_exists(self::PAID_BILLS) && $this->db->table_exists(self::BILLS);
    }

    /** Vendor expense bills (M9), keyed by id; lock = SELECT ... FOR UPDATE in id order. */
    public function payableBills(int $branchId, array $ids, bool $lock = false): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);
        if ($ids === [] || !$this->billsInstalled()) {
            return [];
        }
        if ($lock) {
            $this->db->query('SELECT id FROM ' . self::BILLS . ' WHERE fk_branchID = ? AND id IN (' . implode(',', $ids) . ') ORDER BY id FOR UPDATE', [$branchId]);
        }

        return array_column($this->db->select('b.*, v.name AS vendor_name')->from(self::BILLS . ' b')->join('vendor v', 'v.id = b.vendor_id')->where('b.fk_branchID', $branchId)
            ->where_in('b.id', $ids)->get()->result_array(), null, 'id');
    }

    public function updateBillPaid(int $billId, array $row): void
    {
        $this->db->where('id', $billId)->update(self::BILLS, $row);
    }

    public function paymentBills(int $paymentId): array
    {
        if (!$this->billsInstalled()) {
            return [];
        }

        return $this->db->select('pb.*, b.bill_no, b.vendor_bill_no, b.vendor_bill_date, b.bill_total, b.taxable_total')->from(self::PAID_BILLS . ' pb')
            ->join(self::BILLS . ' b', 'b.id = pb.bill_id')->where('pb.payment_id', $paymentId)->order_by('pb.id', 'ASC')->get()->result_array();
    }

    public function replacePaymentBills(int $paymentId, array $rows): void
    {
        if (!$this->billsInstalled()) {
            if ($rows !== []) {
                throw new RuntimeException('M9 expense bills are not installed.');
            }

            return;
        }
        $this->db->where('payment_id', $paymentId)->delete(self::PAID_BILLS);
        if ($rows !== []) {
            $this->db->insert_batch(self::PAID_BILLS, array_map(static fn ($r) => $r + ['payment_id' => $paymentId], $rows));
        }
    }

    /** As otherPaymentRows, for M9 bills. @return array<int, array{unapproved:string, row_count:int}> */
    public function otherBillPaymentRows(array $billIds, int $exceptPaymentId): array
    {
        if ($billIds === [] || !$this->billsInstalled()) {
            return [];
        }
        $rows = $this->db->select("pb.bill_id, SUM(CASE WHEN p.status <> 'approved' THEN pb.gross_amount ELSE 0 END) AS unapproved, COUNT(*) AS row_count", false)->from(self::PAID_BILLS . ' pb')
            ->join(self::PAYMENTS . ' p', 'p.id = pb.payment_id')->where_in('pb.bill_id', $billIds)->where_in('p.status', self::LIVE_PAYMENT)->where('p.id <>', $exceptPaymentId)
            ->group_by('pb.bill_id')->get()->result_array();

        return array_column($rows, null, 'bill_id');
    }

    /** Approved M9 bills of a vendor (or all) not fully paid. */
    public function openBills(int $branchId, ?int $vendorId): array
    {
        if (!$this->billsInstalled()) {
            return [];
        }
        $this->db->select('b.*, v.name AS vendor_name')->from(self::BILLS . ' b')->join('vendor v', 'v.id = b.vendor_id')->where('b.fk_branchID', $branchId)->where('b.status', 'approved')
            ->where_in('b.payment_status', ['unpaid', 'part_paid']);
        if ($vendorId !== null) {
            $this->db->where('b.vendor_id', $vendorId);
        }

        return $this->db->order_by('b.vendor_bill_date', 'ASC')->order_by('b.id', 'ASC')->get()->result_array();
    }

    /** Live payments (not approved) that include an invoice. */
    public function unapprovedPaymentsOf(int $invoiceId): array
    {
        return array_column($this->db->select('p.pv_no')->from(self::PAID . ' pi')->join(self::PAYMENTS . ' p', 'p.id = pi.payment_id')->where('pi.invoice_id', $invoiceId)
            ->where_in('p.status', ['draft', 'pending', 'returned'])->get()->result_array(), 'pv_no');
    }

    /** Approved payment rows of the invoices, with the payment date. */
    public function approvedPaymentRows(array $invoiceIds): array
    {
        if ($invoiceIds === []) {
            return [];
        }

        return $this->db->select('pi.*, p.pv_no, p.payment_date')->from(self::PAID . ' pi')->join(self::PAYMENTS . ' p', 'p.id = pi.payment_id')->where_in('pi.invoice_id', $invoiceIds)
            ->where('p.status', 'approved')->order_by('p.payment_date', 'ASC')->order_by('p.id', 'ASC')->get()->result_array();
    }

    /** TDS register: approved payment rows with TDS in [from, to]. */
    public function tdsRows(int $branchId, string $from, string $to, ?string $section): array
    {
        $this->db->select('pi.*, p.pv_no, p.payment_date, p.vendor_id, v.name AS vendor_name, vp.pan, vp.legal_type, i.invoice_no, i.vendor_invoice_no')->from(self::PAID . ' pi')
            ->join(self::PAYMENTS . ' p', 'p.id = pi.payment_id')->join(self::INVOICES . ' i', 'i.id = pi.invoice_id')->join('vendor v', 'v.id = p.vendor_id')
            ->join('uni_vendor_profiles vp', 'vp.vendor_id = p.vendor_id', 'left')->where('p.fk_branchID', $branchId)->where('p.status', 'approved')
            ->where('p.payment_date >=', $from)->where('p.payment_date <=', $to)->where('(pi.tds_amount > 0 OR pi.gst_tds_amount > 0)', null, false);
        if ($section !== null) {
            $this->db->where('pi.tds_section', $section);
        }
        $rows = $this->db->order_by('p.payment_date', 'ASC')->order_by('p.id', 'ASC')->get()->result_array();
        if ($this->billsInstalled()) {
            $this->db->select('pb.*, p.pv_no, p.payment_date, p.vendor_id, v.name AS vendor_name, vp.pan, vp.legal_type, b.bill_no AS invoice_no, b.vendor_bill_no AS vendor_invoice_no')
                ->from(self::PAID_BILLS . ' pb')->join(self::PAYMENTS . ' p', 'p.id = pb.payment_id')->join(self::BILLS . ' b', 'b.id = pb.bill_id')->join('vendor v', 'v.id = p.vendor_id')
                ->join('uni_vendor_profiles vp', 'vp.vendor_id = p.vendor_id', 'left')->where('p.fk_branchID', $branchId)->where('p.status', 'approved')
                ->where('p.payment_date >=', $from)->where('p.payment_date <=', $to)->where('(pb.tds_amount > 0 OR pb.gst_tds_amount > 0)', null, false);
            if ($section !== null) {
                $this->db->where('pb.tds_section', $section);
            }
            $rows = array_merge($rows, $this->db->get()->result_array());
            usort($rows, static fn ($a, $b) => [$a['payment_date'], (int) $a['payment_id']] <=> [$b['payment_date'], (int) $b['payment_id']]);
        }

        return $rows;
    }

    /** Accepted quantity not yet on a live invoice, per order line of accepted receipts. */
    public function pendingInvoiceLines(int $branchId): array
    {
        return $this->db->query("SELECT ol.id AS order_line_id, ol.order_id, ol.line_no, ol.description, ol.unit_name, ol.quantity AS ordered, o.po_no, o.vendor_id, v.name AS vendor_name, o.msme_category,
            a.accepted, a.last_accepted_on, COALESCE(inv.qty, 0) AS invoiced, ROUND((a.accepted - COALESCE(inv.qty, 0)) * ol.line_total / ol.quantity, 2) AS value
            FROM (SELECT rl.order_line_id, SUM(rl.accepted_quantity) AS accepted, MAX(r.accepted_on) AS last_accepted_on FROM " . self::RECEIPT_LINES . ' rl
                  JOIN ' . self::RECEIPTS . " r ON r.id = rl.receipt_id WHERE r.fk_branchID = ? AND r.status = 'accepted' GROUP BY rl.order_line_id) a
            JOIN " . 'proc_order_lines ol ON ol.id = a.order_line_id JOIN ' . "proc_orders o ON o.id = ol.order_id JOIN vendor v ON v.id = o.vendor_id
            LEFT JOIN (SELECT il.order_line_id, SUM(il.quantity) AS qty FROM " . self::INVOICE_LINES . ' il JOIN ' . self::INVOICES . " i ON i.id = il.invoice_id
                  WHERE i.status IN ('draft','pending','returned','approved') GROUP BY il.order_line_id) inv ON inv.order_line_id = ol.id
            WHERE a.accepted > COALESCE(inv.qty, 0) ORDER BY a.last_accepted_on ASC, o.id ASC, ol.line_no ASC", [$branchId])->result_array();
    }
}
