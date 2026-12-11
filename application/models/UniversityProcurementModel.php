<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityBudgetModel.php';

/**
 * Tenant-DB access for university procurement part 1 (module M8a; tenant
 * migration 20261209_015): methods, requisitions, purchase orders, sources,
 * approved commitments per requisition line, versions, quotations and
 * attachments. Extends the M6 model so budgets, financial years, tags and
 * org units are read in one place. The existing product, unit and vendor
 * tables are read only.
 */
class UniversityProcurementModel extends UniversityBudgetModel
{
    private const METHODS = 'proc_methods';
    private const REQS = 'proc_requisitions';
    private const REQ_LINES = 'proc_requisition_lines';
    private const LINE_PROJECTS = 'proc_requisition_line_projects';
    private ?bool $lineProjects = null;
    private const ORDERS = 'proc_orders';
    private const ORDER_LINES = 'proc_order_lines';
    private const SOURCES = 'proc_order_line_sources';
    private const COMMITTED = 'proc_order_commitments';
    private const VERSIONS = 'proc_order_versions';
    private const QUOTES = 'proc_quotations';
    private const FILES = 'proc_attachments';
    private const SERIES = 'uni_number_series';
    private const COUNTERS = 'uni_number_counters';

    /** Order statuses whose lines hold requisition quantity. */
    public const LIVE_ORDER = ['draft', 'pending', 'returned', 'approved', 'partly_received', 'received', 'closed'];

    public function isAvailable(): bool
    {
        if (!parent::isAvailable()) {
            return false;
        }
        foreach ([self::METHODS, self::REQS, self::REQ_LINES, self::ORDERS, self::ORDER_LINES, self::SOURCES, self::COMMITTED, self::VERSIONS, self::QUOTES, self::FILES,
            self::SERIES, self::COUNTERS, 'uni_vendor_profiles', 'uni_vendor_blacklist', 'product', 'vendor'] as $table) {
            if (!$this->db->table_exists($table)) {
                return false;
            }
        }

        return true;
    }

    // ----------------------------------------------------------- number series

    public function numberSeries(int $branchId, string $key): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('series_key', $key)->get(self::SERIES)->row_array();

        return $row ?: null;
    }

    public function saveNumberSeries(int $branchId, string $key, array $data): void
    {
        if ($this->numberSeries($branchId, $key) === null) {
            $this->db->insert(self::SERIES, $data + ['fk_branchID' => $branchId, 'series_key' => $key]);

            return;
        }
        $this->db->where('fk_branchID', $branchId)->where('series_key', $key)->update(self::SERIES, $data);
    }

    /** Next counter value for the scope; the counter row stays locked until commit. */
    public function nextCounter(int $seriesId, string $scopeKey): int
    {
        $this->db->query('INSERT IGNORE INTO ' . self::COUNTERS . ' (series_id, scope_key, last_number) VALUES (?, ?, 0)', [$seriesId, $scopeKey]);
        $row = $this->db->query('SELECT last_number FROM ' . self::COUNTERS . ' WHERE series_id = ? AND scope_key = ? FOR UPDATE', [$seriesId, $scopeKey])->row_array();
        $next = (int) ($row['last_number'] ?? 0) + 1;
        $this->db->query('UPDATE ' . self::COUNTERS . ' SET last_number = ? WHERE series_id = ? AND scope_key = ?', [$next, $seriesId, $scopeKey]);

        return $next;
    }

    public function numberTaken(int $branchId, string $key, string $value): bool
    {
        [$table, $column] = ['proc_order' => [self::ORDERS, 'po_no'], 'proc_receipt' => ['proc_receipts', 'grn_no'], 'proc_invoice' => ['proc_invoices', 'invoice_no'],
            'proc_payment' => ['proc_payments', 'pv_no'], 'proc_tender' => ['proc_tenders', 'tender_no'], 'uni_exp_request' => ['uni_exp_requests', 'request_no'],
            'uni_exp_advance' => ['uni_exp_advances', 'advance_no'], 'uni_exp_claim' => ['uni_exp_claims', 'claim_no'], 'uni_exp_bill' => ['uni_exp_bills', 'bill_no'],
            'uni_exp_payment' => ['uni_exp_payments', 'payment_no']][$key] ?? [self::REQS, 'req_no'];

        return $this->db->where('fk_branchID', $branchId)->where($column, $value)->count_all_results($table) > 0;
    }

    // ------------------------------------------------------------- reference

    public function product(int $id): ?array
    {
        $row = $this->db->select('p.id, p.name, p.item_type, p.hsn_code, p.price, p.cost_price, u.name AS unit_name')->from('product p')->join('unit u', 'u.id = p.unitID', 'left')
            ->where('p.id', $id)->get()->row_array();

        return $row ?: null;
    }

    public function vendor(int $id): ?array
    {
        $row = $this->db->select('v.id, v.name, v.business_name, v.address, v.gst, v.phone, v.email, p.status AS profile_status, p.vendor_code, p.msme_category, p.pan')
            ->from('vendor v')->join('uni_vendor_profiles p', 'p.vendor_id = v.id', 'left')->where('v.id', $id)->get()->row_array();

        return $row ?: null;
    }

    /** An active blacklisting of the vendor covering $date, or null. */
    public function activeBlacklist(int $branchId, int $vendorId, string $date): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('vendor_id', $vendorId)->where('status', 'active')->where('from_date <=', $date)
            ->group_start()->where('to_date IS NULL', null, false)->or_where('to_date >=', $date)->group_end()->limit(1)->get('uni_vendor_blacklist')->row_array();

        return $row ?: null;
    }

    public function branchRow(int $branchId): ?array
    {
        $row = $this->db->select('branch_name, location_name, conatct_number, email')->where('branch_id', $branchId)->get('branch')->row_array();

        return $row ?: null;
    }

    // ----------------------------------------------------------------- methods

    public function methods(int $branchId, array $filters = []): array
    {
        $this->db->select('m.*, f.code AS fund_code')->from(self::METHODS . ' m')->join('uni_fin_funds f', 'f.id = m.fund_id', 'left')->where('m.fk_branchID', $branchId);
        if (!empty($filters['status'])) {
            $this->db->where('m.status', $filters['status']);
        }
        if (!empty($filters['ids'])) {
            $this->db->where_in('m.id', $filters['ids']);
        }

        return $this->db->order_by('m.sort_order', 'ASC')->order_by('m.code', 'ASC')->order_by('m.effective_from', 'DESC')->get()->result_array();
    }

    public function method(int $branchId, int $id): ?array
    {
        $rows = $id > 0 ? $this->methods($branchId, ['ids' => [$id]]) : [];

        return $rows[0] ?? null;
    }

    public function countMethods(int $branchId): int
    {
        return (int) $this->db->where('fk_branchID', $branchId)->count_all_results(self::METHODS);
    }

    public function methodTaken(int $branchId, string $code, string $from, int $exceptId = 0): bool
    {
        return $this->db->where('fk_branchID', $branchId)->where('code', $code)->where('effective_from', $from)->where('id <>', $exceptId)->count_all_results(self::METHODS) > 0;
    }

    /** The newest active version of a code in force on $date. */
    public function methodInForce(int $branchId, string $code, string $date): ?array
    {
        $row = $this->db->select('id')->where('fk_branchID', $branchId)->where('code', $code)->where('status', 'active')->where('effective_from <=', $date)
            ->order_by('effective_from', 'DESC')->limit(1)->get(self::METHODS)->row_array();

        return $row ? $this->method($branchId, (int) $row['id']) : null;
    }

    public function insertMethod(array $row): int
    {
        $this->db->insert(self::METHODS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateMethod(int $branchId, int $id, array $row): void
    {
        $this->db->where('fk_branchID', $branchId)->where('id', $id)->update(self::METHODS, $row);
    }

    public function methodUsed(int $id): bool
    {
        return $this->db->where('method_id', $id)->count_all_results(self::ORDERS) > 0;
    }

    // ------------------------------------------------------------ requisitions

    /** Filters: ids, status, statuses, org_unit_ids, year_id, q. */
    public function requisitions(int $branchId, array $filters = [], int $limit = 500): array
    {
        $this->db->select('r.*, u.code AS org_unit_code, u.name AS org_unit_name, y.code AS year_code, w.status AS approval_status')->from(self::REQS . ' r')
            ->join('uni_org_units u', 'u.id = r.org_unit_id')->join('uni_fin_years y', 'y.id = r.year_id')
            ->join('uni_workflow_instances w', 'w.id = r.workflow_instance_id', 'left')->where('r.fk_branchID', $branchId);
        foreach (['status' => 'r.status', 'year_id' => 'r.year_id'] as $key => $column) {
            if (!empty($filters[$key])) {
                $this->db->where($column, $filters[$key]);
            }
        }
        foreach (['ids' => 'r.id', 'statuses' => 'r.status', 'org_unit_ids' => 'r.org_unit_id'] as $key => $column) {
            if (!empty($filters[$key])) {
                $this->db->where_in($column, $filters[$key]);
            }
        }
        if (!empty($filters['q'])) {
            $this->db->group_start()->like('r.req_no', $filters['q'])->or_like('r.purpose', $filters['q'])->group_end();
        }

        return $this->db->order_by('r.id', 'DESC')->limit($limit)->get()->result_array();
    }

    public function requisition(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::REQS . ' WHERE fk_branchID = ? AND id = ? FOR UPDATE', [$branchId, $id]);
        }
        $rows = $id > 0 ? $this->requisitions($branchId, ['ids' => [$id]], 1) : [];

        return $rows[0] ?? null;
    }

    public function insertRequisition(array $row): int
    {
        $this->db->insert(self::REQS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateRequisition(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::REQS, $row);
    }

    /** Lines with head / fund codes, the approved ordered quantity and amount, and the M6 commitment. Filters: requisition_ids, ids. */
    public function requisitionLines(int $branchId, array $filters): array
    {
        $this->db->select('l.*, r.req_no, r.org_unit_id, r.req_date, r.status AS requisition_status, r.fk_branchID, u.name AS org_unit_name, h.code AS head_code, f.code AS fund_code,
            ' . ($this->hasLineProjects() ? '(SELECT lp.project_id FROM ' . self::LINE_PROJECTS . ' lp WHERE lp.line_id = l.id)' : 'NULL') . ' AS project_id,
            (SELECT COALESCE(SUM(c.quantity), 0) FROM ' . self::COMMITTED . ' c WHERE c.requisition_line_id = l.id) AS approved_quantity,
            (SELECT COALESCE(SUM(c.amount), 0) FROM ' . self::COMMITTED . ' c WHERE c.requisition_line_id = l.id) AS approved_amount,
            bc.id AS commitment_id, bc.status AS commitment_status, bc.amount AS commitment_amount, bc.warning AS commitment_warning', false)
            ->from(self::REQ_LINES . ' l')->join(self::REQS . ' r', 'r.id = l.requisition_id')->join('uni_org_units u', 'u.id = r.org_unit_id')
            ->join('uni_fin_budget_heads h', 'h.id = l.budget_head_id')->join('uni_fin_funds f', 'f.id = l.fund_id')
            ->join('uni_bud_commitments bc', "bc.fk_branchID = r.fk_branchID AND bc.source_module = 'proc_requisition' AND bc.document_id = r.id AND bc.line_key = CONVERT(l.id, CHAR) COLLATE utf8mb4_unicode_ci", 'left', false)
            ->where('r.fk_branchID', $branchId);
        if (!empty($filters['requisition_ids'])) {
            $this->db->where_in('l.requisition_id', $filters['requisition_ids']);
        }
        if (!empty($filters['ids'])) {
            $this->db->where_in('l.id', $filters['ids']);
        }
        if (!empty($filters['orderable'])) {
            $this->db->where('l.status', 'open')->where_in('r.status', ['approved', 'partly_ordered'])->where('l.ordered_quantity < l.quantity', null, false);
        }
        if (!empty($filters['org_unit_ids'])) {
            $this->db->where_in('r.org_unit_id', $filters['org_unit_ids']);
        }

        return $this->db->order_by('l.requisition_id', 'ASC')->order_by('l.line_no', 'ASC')->get()->result_array();
    }

    /** Locks requisition lines (id order) and returns them keyed by id. */
    public function lockRequisitionLines(int $branchId, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);
        if ($ids === []) {
            return [];
        }
        $this->db->query('SELECT id FROM ' . self::REQ_LINES . ' WHERE id IN (' . implode(',', $ids) . ') ORDER BY id FOR UPDATE');

        return array_column($this->requisitionLines($branchId, ['ids' => $ids]), null, 'id');
    }

    /** Replaces the lines; a line's '_project_id' (M13) goes to proc_requisition_line_projects. */
    public function replaceRequisitionLines(int $requisitionId, array $lines): void
    {
        $this->db->where('requisition_id', $requisitionId)->delete(self::REQ_LINES);
        $projects = [];
        foreach ($lines as $l) {
            $project = $l['_project_id'] ?? null;
            unset($l['_project_id']);
            $this->db->insert(self::REQ_LINES, $l + ['requisition_id' => $requisitionId]);
            if ($project !== null) {
                $projects[(int) $this->db->insert_id()] = (int) $project;
            }
        }
        if ($projects !== [] && $this->hasLineProjects()) {
            foreach ($projects as $lineId => $projectId) {
                $this->db->insert(self::LINE_PROJECTS, ['line_id' => $lineId, 'project_id' => $projectId]);
            }
        }
    }

    /** M13 (migration 024) present: requisition lines may name a project. */
    public function hasLineProjects(): bool
    {
        return $this->lineProjects ??= $this->db->table_exists(self::LINE_PROJECTS);
    }

    public function finProject(int $branchId, int $id): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('id', $id)->get('uni_fin_projects')->row_array();

        return $row ?: null;
    }

    public function updateRequisitionLine(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::REQ_LINES, $row);
    }

    /** Quantity of the requisition lines on live orders, excluding one order. @return array<int, string> */
    public function liveOrderedQuantities(array $lineIds, int $exceptOrderId = 0): array
    {
        if ($lineIds === []) {
            return [];
        }
        $rows = $this->db->select('s.requisition_line_id, SUM(s.quantity) AS qty', false)->from(self::SOURCES . ' s')->join(self::ORDER_LINES . ' ol', 'ol.id = s.order_line_id')
            ->join(self::ORDERS . ' o', 'o.id = ol.order_id')->where_in('s.requisition_line_id', $lineIds)->where_in('o.status', self::LIVE_ORDER)->where('o.id <>', $exceptOrderId)
            ->group_by('s.requisition_line_id')->get()->result_array();

        return array_column($rows, 'qty', 'requisition_line_id');
    }

    /** Requisition lines that sit on an order that is not yet approved (draft / pending / returned). */
    public function linesOnUnapprovedOrders(array $lineIds): array
    {
        if ($lineIds === []) {
            return [];
        }
        $rows = $this->db->select('s.requisition_line_id, o.po_no', false)->from(self::SOURCES . ' s')->join(self::ORDER_LINES . ' ol', 'ol.id = s.order_line_id')
            ->join(self::ORDERS . ' o', 'o.id = ol.order_id')->where_in('s.requisition_line_id', $lineIds)->where_in('o.status', ['draft', 'pending', 'returned'])->get()->result_array();

        return array_column($rows, 'po_no', 'requisition_line_id');
    }

    /** Orders (number, status) that include each requisition line. @return array<int, list<array>> */
    public function ordersOfLines(array $lineIds): array
    {
        $out = array_fill_keys($lineIds, []);
        if ($lineIds !== []) {
            $rows = $this->db->select('s.requisition_line_id, s.quantity, o.id, o.po_no, o.status')->from(self::SOURCES . ' s')->join(self::ORDER_LINES . ' ol', 'ol.id = s.order_line_id')
                ->join(self::ORDERS . ' o', 'o.id = ol.order_id')->where_in('s.requisition_line_id', $lineIds)->order_by('o.id', 'ASC')->get()->result_array();
            foreach ($rows as $r) {
                $out[(int) $r['requisition_line_id']][] = ['order_id' => (int) $r['id'], 'po_no' => $r['po_no'], 'status' => $r['status'], 'quantity' => $r['quantity']];
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------ orders

    /** Filters: ids, status, statuses, vendor_id, year_id, q. */
    public function orders(int $branchId, array $filters = [], int $limit = 500): array
    {
        $this->db->select('o.*, v.name AS vendor_name, v.gst AS vendor_gstin, m.code AS method_code, m.name AS method_name, y.code AS year_code, w.status AS approval_status')
            ->from(self::ORDERS . ' o')->join('vendor v', 'v.id = o.vendor_id')->join(self::METHODS . ' m', 'm.id = o.method_id', 'left')->join('uni_fin_years y', 'y.id = o.year_id')
            ->join('uni_workflow_instances w', 'w.id = o.workflow_instance_id', 'left')->where('o.fk_branchID', $branchId);
        foreach (['status' => 'o.status', 'vendor_id' => 'o.vendor_id', 'year_id' => 'o.year_id'] as $key => $column) {
            if (!empty($filters[$key])) {
                $this->db->where($column, $filters[$key]);
            }
        }
        foreach (['ids' => 'o.id', 'statuses' => 'o.status'] as $key => $column) {
            if (!empty($filters[$key])) {
                $this->db->where_in($column, $filters[$key]);
            }
        }
        if (!empty($filters['q'])) {
            $this->db->group_start()->like('o.po_no', $filters['q'])->or_like('v.name', $filters['q'])->group_end();
        }

        return $this->db->order_by('o.id', 'DESC')->limit($limit)->get()->result_array();
    }

    public function order(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::ORDERS . ' WHERE fk_branchID = ? AND id = ? FOR UPDATE', [$branchId, $id]);
        }
        $rows = $id > 0 ? $this->orders($branchId, ['ids' => [$id]], 1) : [];

        return $rows[0] ?? null;
    }

    public function insertOrder(array $row): int
    {
        $this->db->insert(self::ORDERS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateOrder(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::ORDERS, $row);
    }

    /** @return list<array> lines with their sources ('sources' key) */
    public function orderLines(int $orderId): array
    {
        $lines = $this->db->where('order_id', $orderId)->order_by('line_no', 'ASC')->get(self::ORDER_LINES)->result_array();
        if ($lines === []) {
            return [];
        }
        $sources = $this->db->select('s.*, l.requisition_id, l.line_no AS requisition_line_no, r.req_no, r.org_unit_id, u.name AS org_unit_name, l.budget_head_id, l.fund_id')
            ->from(self::SOURCES . ' s')->join(self::REQ_LINES . ' l', 'l.id = s.requisition_line_id')->join(self::REQS . ' r', 'r.id = l.requisition_id')
            ->join('uni_org_units u', 'u.id = r.org_unit_id')->where_in('s.order_line_id', array_column($lines, 'id'))->order_by('s.id', 'ASC')->get()->result_array();
        $by = [];
        foreach ($sources as $s) {
            $by[(int) $s['order_line_id']][] = $s;
        }
        foreach ($lines as &$l) {
            $l['sources'] = $by[(int) $l['id']] ?? [];
        }
        unset($l);

        return $lines;
    }

    /** Replaces the lines of an order; each line carries 'sources' => [{requisition_line_id, quantity, amount}] and may carry its old 'id'. */
    public function replaceOrderLines(int $orderId, array $lines): void
    {
        $this->db->where('order_id', $orderId)->delete(self::ORDER_LINES);
        foreach ($lines as $line) {
            $sources = $line['sources'];
            unset($line['sources']);
            $this->db->insert(self::ORDER_LINES, $line + ['order_id' => $orderId]);
            $lineId = isset($line['id']) ? (int) $line['id'] : (int) $this->db->insert_id();
            foreach ($sources as $s) {
                $this->db->insert(self::SOURCES, ['order_line_id' => $lineId, 'requisition_line_id' => $s['requisition_line_id'], 'quantity' => $s['quantity'], 'amount' => $s['amount']]);
            }
        }
    }

    /** Requisition line ids on an order (current lines). */
    public function requisitionLineIdsOfOrder(int $orderId): array
    {
        return array_map('intval', array_column($this->db->select('DISTINCT s.requisition_line_id', false)->from(self::SOURCES . ' s')
            ->join(self::ORDER_LINES . ' ol', 'ol.id = s.order_line_id')->where('ol.order_id', $orderId)->get()->result_array(), 'requisition_line_id'));
    }

    /** Replaces what an approved order commits per requisition line (rows: requisition_line_id => [quantity, amount]). */
    public function replaceOrderCommitments(int $orderId, array $rows): array
    {
        $old = array_map('intval', array_column($this->db->select('requisition_line_id')->where('order_id', $orderId)->get(self::COMMITTED)->result_array(), 'requisition_line_id'));
        $this->db->where('order_id', $orderId)->delete(self::COMMITTED);
        foreach ($rows as $lineId => [$qty, $amount]) {
            $this->db->insert(self::COMMITTED, ['order_id' => $orderId, 'requisition_line_id' => $lineId, 'quantity' => $qty, 'amount' => $amount]);
        }

        return $old;
    }

    public function orderCommitments(int $orderId): array
    {
        return $this->db->where('order_id', $orderId)->get(self::COMMITTED)->result_array();
    }

    /** Other live orders to the vendor in [from, to] that include one of the products. */
    public function recentOrdersForProducts(int $branchId, int $vendorId, array $productIds, string $from, string $to, int $exceptOrderId): array
    {
        if ($productIds === []) {
            return [];
        }

        return $this->db->select('DISTINCT o.id, o.po_no, o.order_date, o.grand_total, o.status', false)->from(self::ORDERS . ' o')->join(self::ORDER_LINES . ' ol', 'ol.order_id = o.id')
            ->where('o.fk_branchID', $branchId)->where('o.vendor_id', $vendorId)->where_in('ol.product_id', $productIds)->where_in('o.status', self::LIVE_ORDER)
            ->where('o.order_date >=', $from)->where('o.order_date <=', $to)->where('o.id <>', $exceptOrderId)->get()->result_array();
    }

    /** Receipts not cancelled on the order (M8b, migration 016); 0 when M8b is not installed. */
    public function liveReceiptCount(int $orderId): int
    {
        return $this->db->table_exists('proc_receipts') ? $this->db->where('order_id', $orderId)->where('status <>', 'cancelled')->count_all_results('proc_receipts') : 0;
    }

    /**
     * Per order: value accepted (accepted quantity at the order line total per unit), invoiced (approved invoices) and paid
     * (settled by approved payments). Zeros when M8b is not installed. @return array<int, array{accepted_value:string, invoiced:string, paid:string}>
     */
    public function orderProgress(array $orderIds): array
    {
        if ($orderIds === [] || !$this->db->table_exists('proc_invoices')) {
            return [];
        }
        $ids = implode(',', array_map('intval', $orderIds));
        $out = array_fill_keys($orderIds, ['accepted_value' => '0.00', 'invoiced' => '0.00', 'paid' => '0.00']);
        foreach ($this->db->query("SELECT ol.order_id, ROUND(SUM(rl.accepted_quantity * ol.line_total / ol.quantity), 2) AS v FROM proc_receipt_lines rl
            JOIN proc_receipts r ON r.id = rl.receipt_id AND r.status = 'accepted' JOIN proc_order_lines ol ON ol.id = rl.order_line_id
            WHERE ol.order_id IN ($ids) GROUP BY ol.order_id")->result_array() as $r) {
            $out[(int) $r['order_id']]['accepted_value'] = $r['v'];
        }
        foreach ($this->db->query("SELECT order_id, SUM(invoice_total) AS t, SUM(paid_amount) AS p FROM proc_invoices WHERE order_id IN ($ids) AND status = 'approved' GROUP BY order_id")->result_array() as $r) {
            $out[(int) $r['order_id']]['invoiced'] = $r['t'];
            $out[(int) $r['order_id']]['paid'] = $r['p'];
        }

        return $out;
    }

    // ----------------------------------------------------------------- tenders

    /** Tender statuses that hold their requisition lines (M8c, migration 017): no direct order, no closing. */
    public const LOCKING_TENDER = ['draft', 'pending', 'returned', 'approved', 'published', 'opened', 'evaluated', 'recommended', 'award_pending', 'awarded'];

    /** Requisition lines in a tender that holds them, except one tender. [] when M8c is not installed. @return array<int, string> line id => tender number */
    public function linesInLiveTenders(array $lineIds, int $exceptTenderId = 0): array
    {
        if ($lineIds === [] || !$this->db->table_exists('proc_tenders')) {
            return [];
        }
        $rows = $this->db->select('l.requisition_line_id, t.tender_no')->from('proc_tender_lines l')->join('proc_tenders t', 't.id = l.tender_id')
            ->where_in('l.requisition_line_id', array_map('intval', $lineIds))->where_in('t.status', self::LOCKING_TENDER)->where('t.id <>', $exceptTenderId)->get()->result_array();

        return array_column($rows, 'tender_no', 'requisition_line_id');
    }

    /**
     * The tender award an order was made from (M8c), with the tender and the awarded quantity / rate per requisition line
     * ('lines' => requisition line id => {quantity, rate}); null when none or M8c is not installed.
     */
    public function awardOfOrder(int $orderId): ?array
    {
        if (!$this->db->table_exists('proc_tender_awards')) {
            return null;
        }
        $row = $this->db->select('id')->where('order_id', $orderId)->get('proc_tender_awards')->row_array();

        return $row ? $this->tenderAward((int) $row['id']) : null;
    }

    public function tenderAward(int $awardId, bool $forUpdate = false): ?array
    {
        if (!$this->db->table_exists('proc_tender_awards')) {
            return null;
        }
        if ($forUpdate) {
            $this->db->query('SELECT id FROM proc_tender_awards WHERE id = ? FOR UPDATE', [$awardId]);
        }
        $row = $this->db->select('a.*, t.fk_branchID AS tender_branch, t.tender_no, t.status AS tender_status, t.method_id AS tender_method_id, m.code AS tender_method_code,
            o.status AS order_status, o.po_no', false)->from('proc_tender_awards a')->join('proc_tenders t', 't.id = a.tender_id')->join(self::METHODS . ' m', 'm.id = t.method_id')
            ->join(self::ORDERS . ' o', 'o.id = a.order_id', 'left')->where('a.id', $awardId)->get()->row_array();
        if (!$row) {
            return null;
        }
        $row['lines'] = [];
        foreach ($this->db->select('al.*, tl.requisition_line_id, tl.gst_credit')->from('proc_tender_award_lines al')->join('proc_tender_lines tl', 'tl.id = al.tender_line_id')
            ->where('al.award_id', $awardId)->order_by('tl.line_no', 'ASC')->get()->result_array() as $l) {
            $row['lines'][(int) $l['requisition_line_id']] = $l;
        }

        return $row;
    }

    /** Links an award to the order made from it; the tender is completed when every approved award has a live order. */
    public function linkAwardOrder(int $awardId, int $orderId, string $at): void
    {
        $this->db->where('id', $awardId)->update('proc_tender_awards', ['order_id' => $orderId, 'ordered_at' => $at]);
        $tenderId = (int) $this->db->select('tender_id')->where('id', $awardId)->get('proc_tender_awards')->row()->tender_id;
        $open = $this->db->from('proc_tender_awards a')->join(self::ORDERS . ' o', 'o.id = a.order_id', 'left')->where('a.tender_id', $tenderId)->where('a.status', 'approved')
            ->group_start()->where('a.order_id IS NULL', null, false)->or_where_in('o.status', ['cancelled', 'rejected'])->group_end()->count_all_results();
        if ($open === 0) {
            $this->db->where('id', $tenderId)->where('status', 'awarded')->update('proc_tenders', ['status' => 'completed']);
        }
    }

    /** An award order was cancelled or rejected: its tender is open for a new order again (status awarded). */
    public function reopenAwardOfOrder(int $orderId): void
    {
        $award = $this->awardOfOrder($orderId);
        if ($award !== null) {
            $this->db->where('id', (int) $award['tender_id'])->where('status', 'completed')->update('proc_tenders', ['status' => 'awarded']);
        }
    }

    // ---------------------------------------------------------------- versions

    public function insertVersion(array $row): void
    {
        $this->db->insert(self::VERSIONS, $row);
    }

    public function deleteVersion(int $orderId, int $versionNo): void
    {
        $this->db->where('order_id', $orderId)->where('version_no', $versionNo)->delete(self::VERSIONS);
    }

    public function versions(int $orderId): array
    {
        return $this->db->where('order_id', $orderId)->order_by('version_no', 'ASC')->get(self::VERSIONS)->result_array();
    }

    public function version(int $orderId, int $versionNo): ?array
    {
        $row = $this->db->where('order_id', $orderId)->where('version_no', $versionNo)->get(self::VERSIONS)->row_array();

        return $row ?: null;
    }

    // -------------------------------------------------------------- quotations

    public function quotations(int $orderId): array
    {
        return $this->db->select('q.*, v.name AS vendor_name')->from(self::QUOTES . ' q')->join('vendor v', 'v.id = q.vendor_id')->where('q.order_id', $orderId)
            ->order_by('q.amount', 'ASC')->order_by('q.id', 'ASC')->get()->result_array();
    }

    /** Replaces the quotations of an order, keeping rows (and their files) of vendors still listed. */
    public function saveQuotations(int $orderId, array $rows, int $by): void
    {
        $keep = array_map(static fn ($r) => (int) $r['vendor_id'], $rows);
        $this->db->where('order_id', $orderId);
        if ($keep !== []) {
            $this->db->where_not_in('vendor_id', $keep);
        }
        $gone = array_map('intval', array_column($this->db->select('id')->get(self::QUOTES)->result_array(), 'id'));
        if ($gone !== []) {
            $this->db->where_in('quotation_id', $gone)->update(self::FILES, ['quotation_id' => null]);
            $this->db->where_in('id', $gone)->delete(self::QUOTES);
        }
        foreach ($rows as $r) {
            $this->db->query('INSERT INTO ' . self::QUOTES . ' (order_id, vendor_id, quotation_date, reference, amount, is_selected, remarks, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE quotation_date = VALUES(quotation_date), reference = VALUES(reference), amount = VALUES(amount), is_selected = VALUES(is_selected), remarks = VALUES(remarks)',
                [$orderId, $r['vendor_id'], $r['quotation_date'], $r['reference'], $r['amount'], $r['is_selected'], $r['remarks'], $by]);
        }
    }

    // ------------------------------------------------------------- attachments

    /** owner: requisition_id or order_id => id */
    public function attachments(string $owner, int $id): array
    {
        return $this->db->where($owner, $id)->order_by('id', 'ASC')->get(self::FILES)->result_array();
    }

    public function attachment(int $branchId, int $id): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('id', $id)->get(self::FILES)->row_array();

        return $row ?: null;
    }

    public function insertAttachment(array $row): int
    {
        $this->db->insert(self::FILES, $row);

        return (int) $this->db->insert_id();
    }

    public function quotationOfOrder(int $orderId, int $quotationId): bool
    {
        return $this->db->where('order_id', $orderId)->where('id', $quotationId)->count_all_results(self::QUOTES) > 0;
    }
}
