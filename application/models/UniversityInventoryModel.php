<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityPayablesModel.php';

/**
 * Tenant-DB access for university inventory and stores (module M10; tenant
 * migration 20261209_019): settings, stores, bins, keepers, item settings,
 * reorder rules, batches, serials, indents, stock documents, the append-only
 * stock ledger with its balances and FIFO layers, and physical counts.
 * Extends the M8b model so GRNs, orders, requisitions and budget heads are
 * read in one place. product, warehouse and stock_transactions are written
 * only the way the existing store screens write them.
 */
class UniversityInventoryModel extends UniversityPayablesModel
{
    private const SETTINGS = 'uni_inv_settings';
    private const STORES = 'uni_inv_stores';
    private const KEEPERS = 'uni_inv_store_keepers';
    private const BINS = 'uni_inv_bins';
    private const ITEMS = 'uni_inv_items';
    private const REORDER = 'uni_inv_reorder_rules';
    private const BATCHES = 'uni_inv_batches';
    private const SERIALS = 'uni_inv_serials';
    private const INDENTS = 'uni_inv_indents';
    private const INDENT_LINES = 'uni_inv_indent_lines';
    private const DOCS = 'uni_inv_documents';
    private const LINES = 'uni_inv_document_lines';
    private const LINE_SERIALS = 'uni_inv_line_serials';
    private const LEDGER = 'uni_inv_ledger';
    private const BALANCES = 'uni_inv_balances';
    private const LAYERS = 'uni_inv_cost_layers';
    private const COUNTS = 'uni_inv_counts';
    private const MEMBERS = 'uni_inv_count_members';
    private const COUNT_LINES = 'uni_inv_count_lines';
    private const COUNT_SERIALS = 'uni_inv_count_serials';

    private ?bool $hasCostPrice = null;

    public function isAvailable(): bool
    {
        if (!parent::isAvailable()) {
            return false;
        }
        foreach ([self::SETTINGS, self::STORES, self::KEEPERS, self::BINS, self::ITEMS, self::REORDER, self::BATCHES, self::SERIALS, self::INDENTS, self::INDENT_LINES, self::DOCS,
            self::LINES, self::LINE_SERIALS, self::LEDGER, self::BALANCES, self::LAYERS, self::COUNTS, self::MEMBERS, self::COUNT_LINES, self::COUNT_SERIALS, 'warehouse', 'product'] as $table) {
            if (!$this->db->table_exists($table)) {
                return false;
            }
        }

        return true;
    }

    public function numberTaken(int $branchId, string $key, string $value): bool
    {
        if (str_starts_with($key, 'inv_')) {
            [$table, $column] = $key === 'inv_indent' ? [self::INDENTS, 'indent_no'] : ($key === 'inv_count' ? [self::COUNTS, 'count_no'] : [self::DOCS, 'doc_no']);

            return $this->db->where('fk_branchID', $branchId)->where($column, $value)->count_all_results($table) > 0;
        }

        return parent::numberTaken($branchId, $key, $value);
    }

    // --------------------------------------------------------------- settings

    public function invSettings(int $branchId, bool $lock = false): ?array
    {
        $row = $this->db->query('SELECT * FROM ' . self::SETTINGS . ' WHERE fk_branchID = ?' . ($lock ? ' FOR UPDATE' : ''), [$branchId])->row_array();

        return $row ?: null;
    }

    /** Update when the row exists (an INSERT ... ON DUPLICATE KEY would be checked against chk_iset_live as a new row first). */
    public function saveInvSettings(int $branchId, array $row): void
    {
        if ($this->db->where('fk_branchID', $branchId)->count_all_results(self::SETTINGS) > 0) {
            $this->db->where('fk_branchID', $branchId)->update(self::SETTINGS, $row);

            return;
        }
        $columns = array_keys($row);
        $this->db->query('INSERT INTO ' . self::SETTINGS . ' (fk_branchID, ' . implode(', ', $columns) . ') VALUES (?' . str_repeat(', ?', count($columns)) . ') ON DUPLICATE KEY UPDATE '
            . implode(', ', array_map(static fn ($c) => "$c = VALUES($c)", $columns)), array_merge([$branchId], array_values($row)));
    }

    // ----------------------------------------------------------------- stores

    public function stores(int $branchId, array $filters = []): array
    {
        $this->db->select('s.*, u.name AS org_unit_name, p.code AS parent_code, p.name AS parent_name')->from(self::STORES . ' s')
            ->join('uni_org_units u', 'u.id = s.org_unit_id', 'left')->join(self::STORES . ' p', 'p.id = s.parent_id', 'left')->where('s.fk_branchID', $branchId);
        foreach (['status', 'store_kind', 'org_unit_id', 'parent_id'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('s.' . $key, $filters[$key]);
            }
        }
        if (!empty($filters['ids'])) {
            $this->db->where_in('s.id', $filters['ids']);
        }

        return $this->db->order_by('s.code', 'ASC')->get()->result_array();
    }

    public function store(int $branchId, int $id, string $lock = ''): ?array
    {
        if ($lock !== '') {
            $this->db->query('SELECT id FROM ' . self::STORES . ' WHERE id = ? AND fk_branchID = ? ' . ($lock === 'share' ? 'FOR SHARE' : 'FOR UPDATE'), [$id, $branchId]);
        }
        $rows = $id > 0 ? $this->stores($branchId, ['ids' => [$id]]) : [];

        return $rows[0] ?? null;
    }

    /** Locks the stores for a movement (shared: movements run side by side; a count start takes them exclusively). */
    public function lockStoresShared(array $ids): void
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);
        if ($ids !== []) {
            $this->db->query('SELECT id FROM ' . self::STORES . ' WHERE id IN ? ORDER BY id FOR SHARE', [$ids]);
        }
    }

    public function storeCodeTaken(int $branchId, string $code, int $exceptId = 0): bool
    {
        return $this->db->where('fk_branchID', $branchId)->where('code', $code)->where('id <>', $exceptId)->count_all_results(self::STORES) > 0;
    }

    public function insertStore(array $row): int
    {
        $this->db->insert(self::STORES, $row);

        return (int) $this->db->insert_id();
    }

    public function updateStore(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::STORES, $row);
    }

    public function childStoreCount(int $storeId): int
    {
        return $this->db->where('parent_id', $storeId)->where('status', 'active')->count_all_results(self::STORES);
    }

    public function insertWarehouse(int $branchId, string $title, string $description): int
    {
        $this->db->insert('warehouse', ['title' => $title, 'description' => $description, 'fk_branchID' => $branchId]);

        return (int) $this->db->insert_id();
    }

    public function updateWarehouse(int $id, string $title): void
    {
        $this->db->where('id', $id)->update('warehouse', ['title' => $title]);
    }

    /** Quantity held per store (all bins, transit included). */
    public function storeStockCount(int $storeId): int
    {
        return (int) ($this->db->query('SELECT COUNT(*) AS n FROM ' . self::BALANCES . ' WHERE store_id = ? AND quantity <> 0', [$storeId])->row_array()['n'] ?? 0);
    }

    // ------------------------------------------------------------------- bins

    public function bins(int $storeId, bool $activeOnly = false): array
    {
        $this->db->where('store_id', $storeId);
        if ($activeOnly) {
            $this->db->where('status', 'active');
        }

        return $this->db->order_by("FIELD(bin_kind, 'general', 'normal', 'transit')", '', false)->order_by('code', 'ASC')->get(self::BINS)->result_array();
    }

    public function bin(int $id): ?array
    {
        $row = $id > 0 ? $this->db->select('b.*, s.fk_branchID, s.code AS store_code, s.name AS store_name')->from(self::BINS . ' b')->join(self::STORES . ' s', 's.id = b.store_id')
            ->where('b.id', $id)->get()->row_array() : null;

        return $row ?: null;
    }

    public function systemBin(int $storeId, string $kind): ?array
    {
        $row = $this->db->where('store_id', $storeId)->where('bin_kind', $kind)->get(self::BINS)->row_array();

        return $row ?: null;
    }

    public function binCodeTaken(int $storeId, string $code, int $exceptId = 0): bool
    {
        return $this->db->where('store_id', $storeId)->where('code', $code)->where('id <>', $exceptId)->count_all_results(self::BINS) > 0;
    }

    public function insertBin(array $row): int
    {
        $this->db->insert(self::BINS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateBin(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::BINS, $row);
    }

    public function binStock(int $binId): int
    {
        return (int) ($this->db->query('SELECT COALESCE(SUM(ABS(quantity)), 0) AS q FROM ' . self::BALANCES . ' WHERE bin_id = ?', [$binId])->row_array()['q'] ?? 0);
    }

    // ---------------------------------------------------------------- keepers

    public function keepers(int $storeId): array
    {
        return $this->db->select("k.*, TRIM(CONCAT(st.name, ' ', IFNULL(st.surname, ''))) AS staff_name", false)->from(self::KEEPERS . ' k')->join('staff st', 'st.id = k.staff_id', 'left')
            ->where('k.store_id', $storeId)->order_by('k.from_date', 'DESC')->get()->result_array();
    }

    public function keeper(int $id): ?array
    {
        $row = $this->db->where('id', $id)->get(self::KEEPERS)->row_array();

        return $row ?: null;
    }

    public function insertKeeper(array $row): int
    {
        $this->db->insert(self::KEEPERS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateKeeper(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::KEEPERS, $row);
    }

    /** Store ids the staff member keeps on $date. */
    public function keptStoreIds(int $branchId, int $staffId, string $date): array
    {
        return array_map('intval', array_column($this->db->select('k.store_id')->from(self::KEEPERS . ' k')->join(self::STORES . ' s', 's.id = k.store_id')
            ->where('s.fk_branchID', $branchId)->where('k.staff_id', $staffId)->where('k.from_date <=', $date)
            ->group_start()->where('k.to_date IS NULL', null, false)->or_where('k.to_date >=', $date)->group_end()->get()->result_array(), 'store_id'));
    }

    public function staffBasic(int $branchId, int $id): ?array
    {
        $row = $this->db->select("id, status, TRIM(CONCAT(name, ' ', IFNULL(surname, ''))) AS name", false)->where('id', $id)->where('fk_branchID', $branchId)->get('staff')->row_array();

        return $row ?: null;
    }

    // ------------------------------------------------------------------ items

    private function costPriceSelect(): string
    {
        if ($this->hasCostPrice === null) {
            $this->hasCostPrice = $this->db->field_exists('cost_price', 'product');
        }

        return $this->hasCostPrice ? 'p.cost_price' : 'NULL AS cost_price';
    }

    /** Product with its stock settings (item = null when M10 has not seen it). */
    public function productRow(int $branchId, int $id): ?array
    {
        $row = $this->db->select('p.id, p.name, p.quantity, p.fk_branchID, ' . $this->costPriceSelect() . ', u.name AS unit_name, i.product_id AS item_id, i.tracking, i.expiry_required, i.budget_head_id, i.status AS item_status', false)
            ->from('product p')->join('unit u', 'u.id = p.unitID', 'left')->join(self::ITEMS . ' i', 'i.product_id = p.id', 'left')
            ->where('p.id', $id)->where('p.fk_branchID', $branchId)->get()->row_array();

        return $row ?: null;
    }

    public function items(int $branchId, array $filters = []): array
    {
        $this->db->select('i.*, p.name AS product_name, p.quantity AS product_quantity, ' . $this->costPriceSelect() . ', u.name AS unit_name, h.code AS budget_head_code, h.name AS budget_head_name', false)
            ->from(self::ITEMS . ' i')->join('product p', 'p.id = i.product_id')->join('unit u', 'u.id = p.unitID', 'left')->join('uni_fin_budget_heads h', 'h.id = i.budget_head_id', 'left')
            ->where('i.fk_branchID', $branchId);
        foreach (['status', 'tracking'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('i.' . $key, $filters[$key]);
            }
        }
        if (!empty($filters['ids'])) {
            $this->db->where_in('i.product_id', $filters['ids']);
        }
        if (!empty($filters['q'])) {
            $this->db->like('p.name', $filters['q']);
        }

        return $this->db->order_by('p.name', 'ASC')->get()->result_array();
    }

    public function insertItem(array $row): void
    {
        $this->db->insert(self::ITEMS, $row);
    }

    public function updateItem(int $productId, array $row): void
    {
        $this->db->where('product_id', $productId)->update(self::ITEMS, $row);
    }

    /** Any M10 stock or movement for the item. */
    public function itemHasStock(int $productId): bool
    {
        return $this->db->where('product_id', $productId)->count_all_results(self::LEDGER) > 0;
    }

    /** Branch products (with the stock quantity) not yet set up in M10, or all. */
    public function branchProducts(int $branchId, bool $newOnly): array
    {
        $this->db->select('p.id, p.name, p.quantity, ' . $this->costPriceSelect() . ', i.product_id AS item_id', false)->from('product p')->join(self::ITEMS . ' i', 'i.product_id = p.id', 'left')
            ->where('p.fk_branchID', $branchId);
        if ($newOnly) {
            $this->db->where('i.product_id IS NULL', null, false);
        }

        return $this->db->order_by('p.name', 'ASC')->get()->result_array();
    }

    // ---------------------------------------------------------------- reorder

    public function reorderRules(int $branchId, array $filters = []): array
    {
        $this->db->select('r.*, s.code AS store_code, s.name AS store_name, s.org_unit_id, p.name AS product_name')->from(self::REORDER . ' r')->join(self::STORES . ' s', 's.id = r.store_id')
            ->join('product p', 'p.id = r.product_id')->where('s.fk_branchID', $branchId);
        foreach (['store_id', 'product_id'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('r.' . $key, $filters[$key]);
            }
        }
        if (!empty($filters['ids'])) {
            $this->db->where_in('r.id', $filters['ids']);
        }

        return $this->db->order_by('s.code', 'ASC')->order_by('p.name', 'ASC')->get()->result_array();
    }

    public function saveReorderRule(array $row): void
    {
        $columns = array_keys($row);
        $this->db->query('INSERT INTO ' . self::REORDER . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ') ON DUPLICATE KEY UPDATE '
            . implode(', ', array_map(static fn ($c) => "$c = VALUES($c)", array_diff($columns, ['store_id', 'product_id']))), array_values($row));
    }

    public function deleteReorderRule(int $id): void
    {
        $this->db->where('id', $id)->delete(self::REORDER);
    }

    /** Ordered but not yet accepted per product, on approved / partly received orders. */
    public function onOrder(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }
        $rows = $this->db->query('SELECT ol.product_id, SUM(ol.quantity) - COALESCE(SUM(acc.accepted), 0) AS open_quantity FROM proc_order_lines ol JOIN proc_orders o ON o.id = ol.order_id'
            . ' LEFT JOIN (SELECT rl.order_line_id, SUM(rl.accepted_quantity) AS accepted FROM proc_receipt_lines rl JOIN proc_receipts r ON r.id = rl.receipt_id WHERE r.status = \'accepted\' GROUP BY rl.order_line_id) acc'
            . ' ON acc.order_line_id = ol.id WHERE o.status IN (\'approved\', \'partly_received\') AND ol.product_id IN ? GROUP BY ol.product_id', [$productIds])->result_array();
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['product_id']] = max(0, (int) floor((float) $r['open_quantity']));
        }

        return $out;
    }

    // ---------------------------------------------------------------- batches

    public function batch(int $id): ?array
    {
        $row = $id > 0 ? $this->db->where('id', $id)->get(self::BATCHES)->row_array() : null;

        return $row ?: null;
    }

    public function batchByNo(int $productId, string $batchNo): ?array
    {
        $row = $this->db->where('product_id', $productId)->where('batch_no', $batchNo)->get(self::BATCHES)->row_array();

        return $row ?: null;
    }

    public function insertBatch(array $row): int
    {
        $this->db->insert(self::BATCHES, $row);

        return (int) $this->db->insert_id();
    }

    // ---------------------------------------------------------------- serials

    public function serials(array $filters, bool $lock = false): array
    {
        $this->db->select('sr.*, p.name AS product_name, s.code AS store_code, b.code AS bin_code, bt.batch_no')->from(self::SERIALS . ' sr')->join('product p', 'p.id = sr.product_id')
            ->join(self::STORES . ' s', 's.id = sr.store_id', 'left')->join(self::BINS . ' b', 'b.id = sr.bin_id', 'left')->join(self::BATCHES . ' bt', 'bt.id = sr.batch_id', 'left');
        foreach (['fk_branchID', 'product_id', 'store_id', 'bin_id', 'status'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('sr.' . $key, $filters[$key]);
            }
        }
        if (isset($filters['ids'])) {
            $this->db->where_in('sr.id', $filters['ids'] === [] ? [0] : $filters['ids']);
        }
        if (isset($filters['serial_nos'])) {
            $this->db->where_in('sr.serial_no', $filters['serial_nos'] === [] ? [''] : $filters['serial_nos']);
        }
        if (!empty($filters['q'])) {
            $this->db->like('sr.serial_no', $filters['q']);
        }
        $sql = $this->db->order_by('sr.id', 'ASC')->limit(5000)->get_compiled_select();

        return $this->db->query($sql . ($lock ? ' FOR UPDATE' : ''))->result_array();
    }

    public function insertSerial(array $row): int
    {
        $this->db->insert(self::SERIALS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateSerials(array $ids, array $row): void
    {
        if ($ids !== []) {
            $this->db->where_in('id', $ids)->update(self::SERIALS, $row);
        }
    }

    /** Every line that moved the serial, oldest first. */
    public function serialHistory(int $serialId): array
    {
        return $this->db->select('d.id AS document_id, d.doc_no, d.doc_type, d.doc_date, d.status, s.code AS store_code, ts.code AS to_store_code, l.bin_id, l.to_bin_id, ls.received')
            ->from(self::LINE_SERIALS . ' ls')->join(self::LINES . ' l', 'l.id = ls.line_id')->join(self::DOCS . ' d', 'd.id = l.document_id')
            ->join(self::STORES . ' s', 's.id = d.store_id')->join(self::STORES . ' ts', 'ts.id = d.to_store_id', 'left')
            ->where('ls.serial_id', $serialId)->order_by('d.id', 'ASC')->get()->result_array();
    }

    // ---------------------------------------------------------------- indents

    public function indents(int $branchId, array $filters = [], int $limit = 500): array
    {
        $this->db->select('n.*, u.name AS org_unit_name, s.code AS store_code, s.name AS store_name, ts.code AS to_store_code, ts.name AS to_store_name, y.code AS year_code,'
            . " TRIM(CONCAT(st.name, ' ', IFNULL(st.surname, ''))) AS staff_name", false)
            ->from(self::INDENTS . ' n')->join('uni_org_units u', 'u.id = n.org_unit_id')->join(self::STORES . ' s', 's.id = n.store_id')->join(self::STORES . ' ts', 'ts.id = n.to_store_id', 'left')
            ->join('uni_fin_years y', 'y.id = n.year_id')->join('staff st', 'st.id = n.staff_id', 'left')->where('n.fk_branchID', $branchId);
        foreach (['status', 'store_id', 'org_unit_id', 'to_store_id'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('n.' . $key, $filters[$key]);
            }
        }
        if (!empty($filters['statuses'])) {
            $this->db->where_in('n.status', $filters['statuses']);
        }
        if (!empty($filters['ids'])) {
            $this->db->where_in('n.id', $filters['ids']);
        }

        return $this->db->order_by('n.id', 'DESC')->limit($limit)->get()->result_array();
    }

    public function indent(int $branchId, int $id, bool $lock = false): ?array
    {
        if ($lock) {
            $this->db->query('SELECT id FROM ' . self::INDENTS . ' WHERE id = ? FOR UPDATE', [$id]);
        }
        $rows = $id > 0 ? $this->indents($branchId, ['ids' => [$id]], 1) : [];

        return $rows[0] ?? null;
    }

    public function insertIndent(array $row): int
    {
        $this->db->insert(self::INDENTS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateIndent(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::INDENTS, $row);
    }

    public function indentLines(int $indentId): array
    {
        return $this->db->select('l.*, p.name AS product_name, u.name AS unit_name, i.tracking, h.code AS budget_head_code')->from(self::INDENT_LINES . ' l')->join('product p', 'p.id = l.product_id')
            ->join('unit u', 'u.id = p.unitID', 'left')->join(self::ITEMS . ' i', 'i.product_id = l.product_id')->join('uni_fin_budget_heads h', 'h.id = l.budget_head_id', 'left')
            ->where('l.indent_id', $indentId)->order_by('l.id', 'ASC')->get()->result_array();
    }

    public function replaceIndentLines(int $indentId, array $lines): void
    {
        $this->db->where('indent_id', $indentId)->delete(self::INDENT_LINES);
        foreach ($lines as $l) {
            $this->db->insert(self::INDENT_LINES, $l + ['indent_id' => $indentId]);
        }
    }

    public function updateIndentLine(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::INDENT_LINES, $row);
    }

    public function addIndentIssued(int $lineId, int $quantity): void
    {
        $this->db->query('UPDATE ' . self::INDENT_LINES . ' SET issued_quantity = issued_quantity + ? WHERE id = ?', [$quantity, $lineId]);
    }

    public function openTaskOf(int $instanceId, int $staffId): bool
    {
        return $this->db->where('instance_id', $instanceId)->where('assignee_staff_id', $staffId)->where('status', 'open')->count_all_results('uni_workflow_tasks') > 0;
    }

    // -------------------------------------------------------------- documents

    public function documents(int $branchId, array $filters = [], int $limit = 500): array
    {
        $this->db->select('d.*, s.code AS store_code, s.name AS store_name, ts.code AS to_store_code, ts.name AS to_store_name, u.name AS org_unit_name, n.indent_no,'
            . " r.grn_no, iss.doc_no AS issue_no, tr.doc_no AS transfer_no, TRIM(CONCAT(st.name, ' ', IFNULL(st.surname, ''))) AS staff_name", false)
            ->from(self::DOCS . ' d')->join(self::STORES . ' s', 's.id = d.store_id')->join(self::STORES . ' ts', 'ts.id = d.to_store_id', 'left')
            ->join('uni_org_units u', 'u.id = d.org_unit_id', 'left')->join(self::INDENTS . ' n', 'n.id = d.indent_id', 'left')->join('proc_receipts r', 'r.id = d.receipt_id', 'left')
            ->join(self::DOCS . ' iss', 'iss.id = d.issue_id', 'left')->join(self::DOCS . ' tr', 'tr.id = d.transfer_id', 'left')->join('staff st', 'st.id = d.staff_id', 'left')
            ->where('d.fk_branchID', $branchId);
        foreach (['doc_type', 'status', 'store_id', 'to_store_id', 'org_unit_id', 'indent_id', 'issue_id', 'transfer_id', 'adjust_kind', 'direct', 'receipt_id'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('d.' . $key, $filters[$key]);
            }
        }
        if (!empty($filters['doc_types'])) {
            $this->db->where_in('d.doc_type', $filters['doc_types']);
        }
        if (!empty($filters['statuses'])) {
            $this->db->where_in('d.status', $filters['statuses']);
        }
        if (!empty($filters['store_any'])) {
            $this->db->group_start()->where_in('d.store_id', $filters['store_any'])->or_where_in('d.to_store_id', $filters['store_any'])->group_end();
        }
        if (!empty($filters['from'])) {
            $this->db->where('d.doc_date >=', $filters['from']);
        }
        if (!empty($filters['to'])) {
            $this->db->where('d.doc_date <=', $filters['to']);
        }
        if (array_key_exists('acknowledged', $filters)) {
            $this->db->where($filters['acknowledged'] ? 'd.acknowledged_at IS NOT NULL' : 'd.acknowledged_at IS NULL', null, false);
        }
        if (!empty($filters['ids'])) {
            $this->db->where_in('d.id', $filters['ids']);
        }

        return $this->db->order_by('d.id', 'DESC')->limit($limit)->get()->result_array();
    }

    public function document(int $branchId, int $id, bool $lock = false): ?array
    {
        if ($lock) {
            $this->db->query('SELECT id FROM ' . self::DOCS . ' WHERE id = ? FOR UPDATE', [$id]);
        }
        $rows = $id > 0 ? $this->documents($branchId, ['ids' => [$id]], 1) : [];

        return $rows[0] ?? null;
    }

    public function insertDocument(array $row): int
    {
        $this->db->insert(self::DOCS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateDocument(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::DOCS, $row);
    }

    public function documentLines(int $documentId): array
    {
        return $this->db->select('l.*, p.name AS product_name, u.name AS unit_name, b.code AS bin_code, tb.code AS to_bin_code, bt.batch_no, bt.expiry_date, i.tracking, h.code AS budget_head_code')
            ->from(self::LINES . ' l')->join('product p', 'p.id = l.product_id')->join('unit u', 'u.id = p.unitID', 'left')->join(self::BINS . ' b', 'b.id = l.bin_id')
            ->join(self::BINS . ' tb', 'tb.id = l.to_bin_id', 'left')->join(self::BATCHES . ' bt', 'bt.id = l.batch_id', 'left')->join(self::ITEMS . ' i', 'i.product_id = l.product_id', 'left')
            ->join('uni_fin_budget_heads h', 'h.id = l.budget_head_id', 'left')->where('l.document_id', $documentId)->order_by('l.line_no', 'ASC')->get()->result_array();
    }

    public function documentLine(int $id): ?array
    {
        $row = $id > 0 ? $this->db->select('l.*, d.fk_branchID, d.doc_type, d.status AS doc_status, d.store_id, d.org_unit_id')->from(self::LINES . ' l')
            ->join(self::DOCS . ' d', 'd.id = l.document_id')->where('l.id', $id)->get()->row_array() : null;

        return $row ?: null;
    }

    public function insertDocumentLine(array $row): int
    {
        $this->db->insert(self::LINES, $row);

        return (int) $this->db->insert_id();
    }

    public function updateDocumentLine(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::LINES, $row);
    }

    public function deleteDocumentLines(int $documentId): void
    {
        $this->db->where('document_id', $documentId)->delete(self::LINES);
    }

    public function addReturned(int $lineId, int $quantity): void
    {
        $this->db->query('UPDATE ' . self::LINES . ' SET returned_quantity = returned_quantity + ? WHERE id = ?', [$quantity, $lineId]);
    }

    /** @return array<int, list<array>> line id => serial rows */
    public function lineSerials(array $lineIds): array
    {
        if ($lineIds === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->select('ls.line_id, ls.received, sr.id, sr.serial_no, sr.status')->from(self::LINE_SERIALS . ' ls')->join(self::SERIALS . ' sr', 'sr.id = ls.serial_id')
            ->where_in('ls.line_id', $lineIds)->order_by('sr.serial_no', 'ASC')->get()->result_array() as $r) {
            $out[(int) $r['line_id']][] = $r;
        }

        return $out;
    }

    public function insertLineSerials(int $lineId, array $serialIds): void
    {
        foreach ($serialIds as $id) {
            $this->db->insert(self::LINE_SERIALS, ['line_id' => $lineId, 'serial_id' => $id]);
        }
    }

    public function markLineSerialsReceived(int $lineId, array $receivedIds): void
    {
        $this->db->where('line_id', $lineId)->update(self::LINE_SERIALS, ['received' => 0]);
        if ($receivedIds !== []) {
            $this->db->where('line_id', $lineId)->where_in('serial_id', $receivedIds)->update(self::LINE_SERIALS, ['received' => 1]);
        }
    }

    // ---------------------------------------------------------------- posting

    /** Locks the product rows (always in id order), the same lock the old Stock Issue and Student Sale use. @return array<int, array> */
    public function lockProducts(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->query('SELECT id, name, quantity, fk_branchID FROM product WHERE id IN ? ORDER BY id FOR UPDATE', [$ids])->result_array() as $r) {
            $out[(int) $r['id']] = $r;
        }

        return $out;
    }

    /** Store with a count in progress among $storeIds, or null. */
    public function countingIn(array $storeIds): ?array
    {
        if ($storeIds === []) {
            return null;
        }
        $row = $this->db->select('c.id, c.count_no, s.code AS store_code')->from(self::COUNTS . ' c')->join(self::STORES . ' s', 's.id = c.store_id')
            ->where_in('c.store_id', $storeIds)->where('c.status', 'counting')->limit(1)->get()->row_array();

        return $row ?: null;
    }

    /** Balance row of a bin, item and batch, made (0 / 0) when missing and locked. */
    public function lockBalance(int $branchId, int $storeId, int $binId, int $productId, ?int $batchId): array
    {
        $this->db->query('INSERT IGNORE INTO ' . self::BALANCES . ' (fk_branchID, store_id, bin_id, product_id, batch_id) VALUES (?, ?, ?, ?, ?)', [$branchId, $storeId, $binId, $productId, $batchId]);

        return $this->db->query('SELECT * FROM ' . self::BALANCES . ' WHERE bin_id = ? AND product_id = ? AND batch_key = ? FOR UPDATE', [$binId, $productId, $batchId ?? 0])->row_array();
    }

    public function changeBalance(int $id, int $quantity, string $value, string $at): void
    {
        if ($quantity === 0) {
            $this->db->query('UPDATE ' . self::BALANCES . ' SET value = value + ? WHERE id = ?', [$value, $id]);

            return;
        }
        $this->db->query('UPDATE ' . self::BALANCES . ' SET quantity = quantity + ?, value = value + ?, ' . ($quantity > 0 ? 'last_in_at' : 'last_out_at') . ' = ? WHERE id = ?', [$quantity, $value, $at, $id]);
    }

    /** Every balance row of the item, locked (weighted-average revaluation). */
    public function lockItemBalances(int $productId): array
    {
        return $this->db->query('SELECT * FROM ' . self::BALANCES . ' WHERE product_id = ? ORDER BY id FOR UPDATE', [$productId])->result_array();
    }

    /** Quantity and value of the item over every store and bin (transit included). */
    public function itemTotals(int $productId): array
    {
        $row = $this->db->query('SELECT COALESCE(SUM(quantity), 0) AS quantity, COALESCE(SUM(value), 0) AS value FROM ' . self::BALANCES . ' WHERE product_id = ?', [$productId])->row_array();

        return ['quantity' => (int) $row['quantity'], 'value' => (string) $row['value']];
    }

    /** Unit cost of the last receipt-like ledger row of the item, or null. */
    public function lastUnitCost(int $productId): ?string
    {
        $row = $this->db->query('SELECT unit_cost FROM ' . self::LEDGER . " WHERE product_id = ? AND quantity > 0 AND entry_kind IN ('opening', 'receipt', 'adjustment', 'legacy_sync', 'return') ORDER BY id DESC LIMIT 1", [$productId])->row_array();

        return $row ? (string) $row['unit_cost'] : null;
    }

    public function insertLedger(array $row): int
    {
        $this->db->insert(self::LEDGER, $row);

        return (int) $this->db->insert_id();
    }

    public function openLayers(int $binId, int $productId, ?int $batchId): array
    {
        return $this->db->query('SELECT * FROM ' . self::LAYERS . ' WHERE bin_id = ? AND product_id = ? AND batch_key = ? AND quantity_left > 0 ORDER BY id FOR UPDATE', [$binId, $productId, $batchId ?? 0])->result_array();
    }

    /** Value already brought back by posted returns of an issue line. */
    public function returnedValue(int $issueLineId): string
    {
        $row = $this->db->query('SELECT COALESCE(SUM(l.value), 0) AS v FROM ' . self::LINES . ' l JOIN ' . self::DOCS . " d ON d.id = l.document_id WHERE l.source_line_id = ? AND d.doc_type = 'return' AND d.status = 'posted'", [$issueLineId])->row_array();

        return (string) $row['v'];
    }

    public function insertLayer(array $row): void
    {
        $this->db->insert(self::LAYERS, $row);
    }

    public function updateLayer(int $id, int $quantityLeft, string $valueLeft): void
    {
        $this->db->where('id', $id)->update(self::LAYERS, ['quantity_left' => $quantityLeft, 'value_left' => $valueLeft]);
    }

    /** One approved stock OUT row and the product quantity taken off, as the old Stock Issue writes it. Returns the stock row id. */
    public function stockOut(int $productId, int $qty, string $date, string $reference, string $remarks): int
    {
        $this->db->insert('stock_transactions', ['product_id' => $productId, 'qty' => $qty, 'type' => 'OUT', 'tran_date' => $date, 'reference_no' => mb_substr($reference, 0, 50),
            'remarks' => mb_substr($remarks, 0, 255), 'approval_status' => 'Approved']);
        $id = (int) $this->db->insert_id();
        $this->db->query('UPDATE product SET quantity = quantity - ? WHERE id = ?', [$qty, $productId]);

        return $id;
    }

    // ----------------------------------------------------------------- stock reads

    /** Balance rows with names. Filters: store_id, store_ids, product_id, bin_id, batch_id, nonzero (default true), issuable (no transit bin, active bin). */
    public function balances(int $branchId, array $filters = []): array
    {
        $this->db->select('bl.*, s.code AS store_code, s.name AS store_name, b.code AS bin_code, b.bin_kind, b.status AS bin_status, p.name AS product_name, un.name AS unit_name,'
            . ' bt.batch_no, bt.expiry_date, i.tracking', false)
            ->from(self::BALANCES . ' bl')->join(self::STORES . ' s', 's.id = bl.store_id')->join(self::BINS . ' b', 'b.id = bl.bin_id')->join('product p', 'p.id = bl.product_id')
            ->join('unit un', 'un.id = p.unitID', 'left')->join(self::BATCHES . ' bt', 'bt.id = bl.batch_id', 'left')->join(self::ITEMS . ' i', 'i.product_id = bl.product_id', 'left')
            ->where('bl.fk_branchID', $branchId);
        foreach (['store_id', 'product_id', 'bin_id', 'batch_id'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('bl.' . $key, $filters[$key]);
            }
        }
        if (!empty($filters['store_ids'])) {
            $this->db->where_in('bl.store_id', $filters['store_ids']);
        }
        if (!empty($filters['product_ids'])) {
            $this->db->where_in('bl.product_id', $filters['product_ids']);
        }
        if ($filters['nonzero'] ?? true) {
            $this->db->where('bl.quantity <>', 0);
        }
        if (!empty($filters['issuable'])) {
            $this->db->where('b.bin_kind <>', 'transit')->where('b.status', 'active');
        }
        if (!empty($filters['bin_kind'])) {
            $this->db->where('b.bin_kind', $filters['bin_kind']);
        }

        return $this->db->order_by('s.code', 'ASC')->order_by('p.name', 'ASC')->order_by('bt.expiry_date IS NULL', '', false)->order_by('bt.expiry_date', 'ASC')
            ->order_by("FIELD(b.bin_kind, 'general', 'normal', 'transit')", '', false)->order_by('b.code', 'ASC')->get()->result_array();
    }

    public function ledgerRows(int $branchId, array $filters, int $limit = 5000): array
    {
        $this->db->select('g.*, d.doc_no, d.doc_type, s.code AS store_code, b.code AS bin_code, p.name AS product_name, bt.batch_no')->from(self::LEDGER . ' g')
            ->join(self::DOCS . ' d', 'd.id = g.document_id')->join(self::STORES . ' s', 's.id = g.store_id')->join(self::BINS . ' b', 'b.id = g.bin_id')->join('product p', 'p.id = g.product_id')
            ->join(self::BATCHES . ' bt', 'bt.id = g.batch_id', 'left')->where('g.fk_branchID', $branchId);
        foreach (['product_id', 'store_id', 'document_id'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('g.' . $key, $filters[$key]);
            }
        }
        if (!empty($filters['from'])) {
            $this->db->where('g.entry_date >=', $filters['from']);
        }
        if (!empty($filters['to'])) {
            $this->db->where('g.entry_date <=', $filters['to']);
        }

        return $this->db->order_by('g.id', 'ASC')->limit($limit)->get()->result_array();
    }

    /** Quantity and value before a date per store and item. */
    public function ledgerOpening(int $branchId, string $before, array $filters = []): array
    {
        $this->db->select('g.store_id, g.product_id, SUM(g.quantity) AS quantity, SUM(g.value) AS value', false)->from(self::LEDGER . ' g')->where('g.fk_branchID', $branchId)->where('g.entry_date <', $before);
        foreach (['product_id', 'store_id'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('g.' . $key, $filters[$key]);
            }
        }

        return $this->db->group_by(['g.store_id', 'g.product_id'])->get()->result_array();
    }

    /** Movement in a period per store, item and entry kind. */
    public function ledgerMovement(int $branchId, string $from, string $to, array $filters = []): array
    {
        $this->db->select('g.store_id, g.product_id, g.entry_kind, SUM(g.quantity) AS quantity, SUM(g.value) AS value', false)->from(self::LEDGER . ' g')->where('g.fk_branchID', $branchId)
            ->where('g.entry_date >=', $from)->where('g.entry_date <=', $to);
        foreach (['product_id', 'store_id'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('g.' . $key, $filters[$key]);
            }
        }

        return $this->db->group_by(['g.store_id', 'g.product_id', 'g.entry_kind'])->get()->result_array();
    }

    /** Issued less returned value and quantity per unit, budget head and item in a period. */
    public function consumption(int $branchId, string $from, string $to, array $filters = []): array
    {
        $sql = 'SELECT d.org_unit_id, u.name AS org_unit_name, COALESCE(l.budget_head_id, src.budget_head_id) AS budget_head_id, h.code AS budget_head_code, h.name AS budget_head_name,'
            . ' l.product_id, p.name AS product_name, SUM(IF(d.doc_type = \'issue\', l.quantity, -l.quantity)) AS quantity, SUM(IF(d.doc_type = \'issue\', l.value, -l.value)) AS value'
            . ' FROM ' . self::LINES . ' l JOIN ' . self::DOCS . ' d ON d.id = l.document_id JOIN uni_org_units u ON u.id = d.org_unit_id JOIN product p ON p.id = l.product_id'
            . ' LEFT JOIN ' . self::LINES . ' src ON src.id = l.source_line_id'
            . ' LEFT JOIN uni_fin_budget_heads h ON h.id = COALESCE(l.budget_head_id, src.budget_head_id)'
            . " WHERE d.fk_branchID = ? AND d.doc_type IN ('issue', 'return') AND d.status = 'posted' AND d.doc_date BETWEEN ? AND ?";
        $binds = [$branchId, $from, $to];
        if (!empty($filters['org_unit_id'])) {
            $sql .= ' AND d.org_unit_id = ?';
            $binds[] = $filters['org_unit_id'];
        }
        if (!empty($filters['store_id'])) {
            $sql .= ' AND d.store_id = ?';
            $binds[] = $filters['store_id'];
        }

        return $this->db->query($sql . ' GROUP BY d.org_unit_id, u.name, COALESCE(l.budget_head_id, src.budget_head_id), h.code, h.name, l.product_id, p.name ORDER BY u.name, h.code, p.name', $binds)->result_array();
    }

    /** Last issue date per store and item (posted issues and transfers out). */
    public function lastIssues(int $branchId): array
    {
        $out = [];
        foreach ($this->db->query('SELECT store_id, product_id, MAX(entry_date) AS last_date FROM ' . self::LEDGER . " WHERE fk_branchID = ? AND entry_kind IN ('issue', 'transfer_out') GROUP BY store_id, product_id", [$branchId])->result_array() as $r) {
            $out[$r['store_id'] . ':' . $r['product_id']] = $r['last_date'];
        }

        return $out;
    }

    /** Ledger sums per bin, item and batch (for the consistency check). */
    public function ledgerSums(int $branchId): array
    {
        return $this->db->query('SELECT bin_id, product_id, IFNULL(batch_id, 0) AS batch_key, SUM(quantity) AS quantity, SUM(value) AS value FROM ' . self::LEDGER
            . ' WHERE fk_branchID = ? GROUP BY bin_id, product_id, IFNULL(batch_id, 0)', [$branchId])->result_array();
    }

    public function allBalances(int $branchId): array
    {
        return $this->db->query('SELECT id, store_id, bin_id, product_id, batch_key, quantity, value FROM ' . self::BALANCES . ' WHERE fk_branchID = ?', [$branchId])->result_array();
    }

    /** Per item: product.quantity and the sum of store balances. */
    public function productVsStores(int $branchId): array
    {
        return $this->db->query('SELECT i.product_id, p.name AS product_name, p.quantity AS product_quantity, COALESCE(SUM(bl.quantity), 0) AS store_quantity FROM ' . self::ITEMS . ' i'
            . ' JOIN product p ON p.id = i.product_id LEFT JOIN ' . self::BALANCES . ' bl ON bl.product_id = i.product_id WHERE i.fk_branchID = ? GROUP BY i.product_id, p.name, p.quantity', [$branchId])->result_array();
    }

    /** Serials in store / in transit counted per bin, item and batch. */
    public function serialPlaces(int $branchId): array
    {
        return $this->db->query("SELECT bin_id, product_id, IFNULL(batch_id, 0) AS batch_key, COUNT(*) AS n FROM " . self::SERIALS . " WHERE fk_branchID = ? AND status IN ('in_store', 'in_transit') GROUP BY bin_id, product_id, IFNULL(batch_id, 0)", [$branchId])->result_array();
    }

    public function layerSums(int $branchId): array
    {
        return $this->db->query('SELECT ly.bin_id, ly.product_id, ly.batch_key, SUM(ly.quantity_left) AS quantity, SUM(ly.value_left) AS value FROM ' . self::LAYERS . ' ly JOIN ' . self::STORES
            . ' s ON s.id = ly.store_id WHERE s.fk_branchID = ? GROUP BY ly.bin_id, ly.product_id, ly.batch_key', [$branchId])->result_array();
    }

    /** GRN lines of accepted goods receipts that have no M10 receipt (stores live). */
    public function orderLineCosts(array $orderLineIds): array
    {
        if ($orderLineIds === []) {
            return [];
        }

        return array_column($this->db->select('id, quantity, budget_amount, product_id, line_kind')->where_in('id', $orderLineIds)->get('proc_order_lines')->result_array(), null, 'id');
    }

    // ------------------------------------------------------------------ counts

    public function counts(int $branchId, array $filters = [], int $limit = 500): array
    {
        $this->db->select('c.*, s.code AS store_code, s.name AS store_name, d.doc_no AS adjustment_no, d.status AS adjustment_status')->from(self::COUNTS . ' c')
            ->join(self::STORES . ' s', 's.id = c.store_id')->join(self::DOCS . ' d', 'd.id = c.adjustment_id', 'left')->where('c.fk_branchID', $branchId);
        foreach (['status', 'store_id'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('c.' . $key, $filters[$key]);
            }
        }
        if (!empty($filters['ids'])) {
            $this->db->where_in('c.id', $filters['ids']);
        }

        return $this->db->order_by('c.id', 'DESC')->limit($limit)->get()->result_array();
    }

    public function stockCount(int $branchId, int $id, bool $lock = false): ?array
    {
        if ($lock) {
            $this->db->query('SELECT id FROM ' . self::COUNTS . ' WHERE id = ? FOR UPDATE', [$id]);
        }
        $rows = $id > 0 ? $this->counts($branchId, ['ids' => [$id]], 1) : [];

        return $rows[0] ?? null;
    }

    public function countByAdjustment(int $documentId): ?array
    {
        $row = $this->db->where('adjustment_id', $documentId)->get(self::COUNTS)->row_array();

        return $row ?: null;
    }

    public function insertCount(array $row): int
    {
        $this->db->insert(self::COUNTS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateCount(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::COUNTS, $row);
    }

    public function countMembers(int $countId): array
    {
        return $this->db->select("m.*, TRIM(CONCAT(st.name, ' ', IFNULL(st.surname, ''))) AS staff_name", false)->from(self::MEMBERS . ' m')->join('staff st', 'st.id = m.staff_id', 'left')
            ->where('m.count_id', $countId)->order_by('m.staff_id', 'ASC')->get()->result_array();
    }

    public function replaceCountMembers(int $countId, array $staffIds): void
    {
        $this->db->where('count_id', $countId)->delete(self::MEMBERS);
        foreach ($staffIds as $id) {
            $this->db->insert(self::MEMBERS, ['count_id' => $countId, 'staff_id' => $id]);
        }
    }

    public function signCount(int $countId, int $staffId, ?string $at): void
    {
        $this->db->where('count_id', $countId);
        if ($staffId > 0) {
            $this->db->where('staff_id', $staffId);
        }
        $this->db->update(self::MEMBERS, ['signed_at' => $at]);
    }

    public function countLines(int $countId): array
    {
        return $this->db->select('cl.*, b.code AS bin_code, p.name AS product_name, un.name AS unit_name, bt.batch_no, bt.expiry_date, i.tracking')->from(self::COUNT_LINES . ' cl')
            ->join(self::BINS . ' b', 'b.id = cl.bin_id')->join('product p', 'p.id = cl.product_id')->join('unit un', 'un.id = p.unitID', 'left')
            ->join(self::BATCHES . ' bt', 'bt.id = cl.batch_id', 'left')->join(self::ITEMS . ' i', 'i.product_id = cl.product_id', 'left')
            ->where('cl.count_id', $countId)->order_by('b.code', 'ASC')->order_by('p.name', 'ASC')->order_by('cl.id', 'ASC')->get()->result_array();
    }

    public function insertCountLine(array $row): int
    {
        $this->db->insert(self::COUNT_LINES, $row);

        return (int) $this->db->insert_id();
    }

    public function updateCountLine(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::COUNT_LINES, $row);
    }

    public function deleteCountLines(int $countId): void
    {
        $this->db->where('count_id', $countId)->delete(self::COUNT_LINES);
        $this->db->where('count_id', $countId)->delete(self::COUNT_SERIALS);
    }

    public function countSerials(int $countId): array
    {
        return $this->db->select('cs.*, sr.serial_no, sr.product_id, sr.bin_id, sr.batch_id, sr.status, p.name AS product_name')->from(self::COUNT_SERIALS . ' cs')
            ->join(self::SERIALS . ' sr', 'sr.id = cs.serial_id')->join('product p', 'p.id = sr.product_id')->where('cs.count_id', $countId)->order_by('sr.serial_no', 'ASC')->get()->result_array();
    }

    public function insertCountSerial(int $countId, int $serialId): void
    {
        $this->db->insert(self::COUNT_SERIALS, ['count_id' => $countId, 'serial_id' => $serialId]);
    }

    public function markCountSerial(int $countId, int $serialId, bool $seen): void
    {
        $this->db->where('count_id', $countId)->where('serial_id', $serialId)->update(self::COUNT_SERIALS, ['seen' => $seen ? 1 : 0]);
    }
}
