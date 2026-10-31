<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/

/**
 * Data access for Store Stock Issue (stock_issue / stock_issue_items).
 * Stock movement is written to the existing product.quantity and
 * stock_transactions so the existing stock reports see it.
 */
class StockIssueModel extends CI_Model
{
    public const ISSUE_NO_PREFIX = 'SI-';

    /**
     * Recipient types an issue can target. Adding a new type (office,
     * library, hostel, lab, ...) only needs a new entry here.
     * - table:    master table holding the recipient
     * - name:     SQL expression for the display name
     * - inactive: [column, values] that mark the recipient as unusable
     */
    public const ISSUE_TO_TYPES = [
        'staff' => [
            'table' => 'staff',
            'name' => "TRIM(CONCAT(staff.name, ' ', staff.surname))",
            'inactive' => ['status', ['Deactive']],
        ],
        'department' => [
            'table' => 'department',
            'name' => 'department.department_name',
            'inactive' => ['is_active', ['no', '0']],
        ],
    ];

    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function findRecipient(string $type, int $id, int $branchID): ?array
    {
        $config = self::ISSUE_TO_TYPES[$type] ?? null;
        if ($config === null || $id <= 0) {
            return null;
        }
        $table = $config['table'];
        [$inactiveColumn, $inactiveValues] = $config['inactive'];

        $row = $this->db
            ->select("{$table}.id, {$config['name']} AS name", false)
            ->from($table)
            ->where("{$table}.id", $id)
            ->where("{$table}.fk_branchID", $branchID)
            ->where_not_in("{$table}.{$inactiveColumn}", $inactiveValues)
            ->get()
            ->row_array();

        return $row ?: null;
    }

    public function searchRecipients(string $type, int $branchID, string $search = ''): array
    {
        $config = self::ISSUE_TO_TYPES[$type] ?? null;
        if ($config === null) {
            return [];
        }
        $table = $config['table'];
        [$inactiveColumn, $inactiveValues] = $config['inactive'];

        $this->db
            ->select("{$table}.id, {$config['name']} AS name", false)
            ->from($table)
            ->where("{$table}.fk_branchID", $branchID)
            ->where_not_in("{$table}.{$inactiveColumn}", $inactiveValues);
        if ($search !== '') {
            $this->db->where("{$config['name']} LIKE " . $this->db->escape('%' . $this->db->escape_like_str($search) . '%') . " ESCAPE '!'", null, false);
        }

        return $this->db->order_by('name', 'ASC')->limit(50)->get()->result_array();
    }

    /**
     * Locks the product rows for the rest of the transaction so two
     * concurrent issues/sales cannot both pass the stock check.
     * Must be called inside an open transaction.
     *
     * @return array<int,array> keyed by product id
     */
    public function lockProducts(array $productIDs): array
    {
        if ($productIDs === []) {
            return [];
        }
        $sql = 'SELECT product.id, product.name, product.quantity, product.fk_branchID, product.item_type,'
            . ' product.cost_price, product.expense_ledger_id, product.inventory_ledger_id, unit.name AS unit_name'
            . ' FROM product LEFT JOIN unit ON unit.id = product.unitID'
            . ' WHERE product.id IN ? FOR UPDATE';
        $rows = $this->db->query($sql, [array_values($productIDs)])->result_array();

        $byID = [];
        foreach ($rows as $row) {
            $byID[(int) $row['id']] = $row;
        }
        return $byID;
    }

    public function issuableProducts(int $branchID, array $itemTypes, string $search = ''): array
    {
        $this->db
            ->select('product.id, product.name, product.barcode, product.item_type, product.quantity AS available_quantity, product.cost_price, unit.name AS unit_name')
            ->from('product')
            ->join('unit', 'unit.id = product.unitID', 'left')
            ->where('product.fk_branchID', $branchID)
            ->where_in('product.item_type', $itemTypes);
        if ($search !== '') {
            $this->db->group_start()
                ->like('product.name', $search)
                ->or_where('product.barcode', $search)
                ->group_end();
        }
        return $this->db->order_by('product.name', 'ASC')->get()->result_array();
    }

    /**
     * Next per-branch sequence. The FOR UPDATE lock serialises
     * concurrent issues on the same branch until commit.
     */
    public function nextIssueSequence(int $branchID): int
    {
        $sql = 'SELECT MAX(CAST(SUBSTRING(issue_no, ?) AS UNSIGNED)) AS max_num'
            . ' FROM stock_issue WHERE fk_branchID = ? AND issue_no LIKE ? FOR UPDATE';
        $row = $this->db->query($sql, [strlen(self::ISSUE_NO_PREFIX) + 1, $branchID, self::ISSUE_NO_PREFIX . '%'])->row_array();
        return (int) ($row['max_num'] ?? 0) + 1;
    }

    public function insertIssue(array $data): int
    {
        if (!$this->db->insert('stock_issue', $data)) {
            return 0;
        }
        return (int) $this->db->insert_id();
    }

    public function insertItems(array $items): bool
    {
        return (bool) $this->db->insert_batch('stock_issue_items', $items);
    }

    /**
     * Guarded decrement: only succeeds when enough stock remains.
     */
    public function deductStock(int $productID, int $quantity): bool
    {
        $this->db->set('quantity', 'quantity - ' . (int) $quantity, false)
            ->where('id', $productID)
            ->where('quantity >=', $quantity)
            ->update('product');
        return $this->db->affected_rows() === 1;
    }

    public function insertStockTransaction(array $data): bool
    {
        return (bool) $this->db->insert('stock_transactions', $data);
    }

    public function setVoucher(int $issueID, int $voucherID): bool
    {
        return (bool) $this->db->where('id', $issueID)->update('stock_issue', ['voucher_id' => $voucherID]);
    }

    public function getLedger(int $ledgerID): ?array
    {
        $row = $this->db
            ->select('account_ledgers.id, account_ledgers.name, account_ledgers.code, account_ledgers.status, account_groups.nature')
            ->from('account_ledgers')
            ->join('account_groups', 'account_groups.id = account_ledgers.group_id')
            ->where('account_ledgers.id', $ledgerID)
            ->get()
            ->row_array();
        return $row ?: null;
    }

    public function getLedgerByCode(string $code): ?array
    {
        $row = $this->db
            ->select('account_ledgers.id, account_ledgers.name, account_ledgers.code, account_ledgers.status, account_groups.nature')
            ->from('account_ledgers')
            ->join('account_groups', 'account_groups.id = account_ledgers.group_id')
            ->where('account_ledgers.code', $code)
            ->get()
            ->row_array();
        return $row ?: null;
    }

    public function ledgersByNature(string $nature): array
    {
        return $this->db
            ->select('account_ledgers.id, account_ledgers.name, account_ledgers.code')
            ->from('account_ledgers')
            ->join('account_groups', 'account_groups.id = account_ledgers.group_id')
            ->where('account_groups.nature', $nature)
            ->where('account_ledgers.status', 'active')
            ->order_by('account_ledgers.name', 'ASC')
            ->get()
            ->result_array();
    }

    // ------------------------------------------------------------------
    // Read side: list / view / reports
    // ------------------------------------------------------------------

    public function countIssues(int $branchID, array $filters): int
    {
        $this->db->from('stock_issue s');
        $this->applyHeaderFilters($branchID, $filters);
        return (int) $this->db->count_all_results();
    }

    public function listIssues(int $branchID, array $filters, int $offset, int $limit): array
    {
        $this->db->select('s.*, av.voucher_no, ' . $this->returnTotalsSql() . ', ' . $this->createdByNameSql(), false)
            ->from('stock_issue s')
            ->join('account_vouchers av', 'av.id = s.voucher_id', 'left')
            ->join('staff cb', "cb.id = s.created_by AND s.created_by_role = 'Employee'", 'left');
        $this->applyHeaderFilters($branchID, $filters);
        return $this->db->order_by('s.issue_date', 'DESC')->order_by('s.id', 'DESC')
            ->limit($limit, $offset)->get()->result_array();
    }

    public function getIssue(int $branchID, int $issueID): ?array
    {
        $row = $this->db->select('s.*, av.voucher_no, ' . $this->returnTotalsSql() . ', ' . $this->createdByNameSql(), false)
            ->from('stock_issue s')
            ->join('account_vouchers av', 'av.id = s.voucher_id', 'left')
            ->join('staff cb', "cb.id = s.created_by AND s.created_by_role = 'Employee'", 'left')
            ->where('s.fk_branchID', $branchID)
            ->where('s.id', $issueID)
            ->get()->row_array();
        return $row ?: null;
    }

    public function getIssueItems(int $issueID): array
    {
        return $this->db->select('i.*, (i.quantity - i.returned_quantity) AS outstanding_quantity,'
            . ' el.name AS expense_ledger_name, il.name AS inventory_ledger_name', false)
            ->from('stock_issue_items i')
            ->join('account_ledgers el', 'el.id = i.expense_ledger_id', 'left')
            ->join('account_ledgers il', 'il.id = i.inventory_ledger_id', 'left')
            ->where('i.stock_issue_id', $issueID)
            ->order_by('i.id', 'ASC')
            ->get()->result_array();
    }

    /**
     * Item-level rows (one per issued product line) for the Stock
     * Issue, Staff History and Consumable Expense reports.
     */
    public function itemReport(int $branchID, array $filters): array
    {
        $this->db->select(
            's.id AS issue_id, s.issue_no, s.issue_date, s.issue_to_type, s.issue_to_id, s.issue_to_name,'
            . ' s.notes, s.voucher_id, av.voucher_no, i.product_id, i.product_name, i.item_type, i.unit_name,'
            . ' i.quantity, i.returned_quantity, (i.quantity - i.returned_quantity) AS outstanding_quantity,'
            . ' i.cost_price, i.total_cost, i.expense_ledger_id, el.name AS expense_ledger_name, '
            . $this->createdByNameSql(),
            false
        )
            ->from('stock_issue_items i')
            ->join('stock_issue s', 's.id = i.stock_issue_id')
            ->join('account_vouchers av', 'av.id = s.voucher_id', 'left')
            ->join('account_ledgers el', 'el.id = i.expense_ledger_id', 'left')
            ->join('staff cb', "cb.id = s.created_by AND s.created_by_role = 'Employee'", 'left');
        $this->applyHeaderFilters($branchID, $filters);
        if (!empty($filters['product_id'])) {
            $this->db->where('i.product_id', (int) $filters['product_id']);
        }
        if (!empty($filters['item_type'])) {
            $this->db->where('i.item_type', $filters['item_type']);
        }
        return $this->db->order_by('s.issue_date', 'ASC')->order_by('s.id', 'ASC')->order_by('i.id', 'ASC')
            ->get()->result_array();
    }

    public function departmentConsumption(int $branchID, array $filters): array
    {
        $filters['issue_to_type'] = 'department';
        $this->db->select(
            's.issue_to_id AS department_id, MAX(s.issue_to_name) AS department_name, i.product_id,'
            . ' MAX(i.product_name) AS product_name, MAX(i.unit_name) AS unit_name,'
            . ' SUM(i.quantity) AS quantity, SUM(i.returned_quantity) AS returned_quantity,'
            . ' SUM(i.quantity - i.returned_quantity) AS outstanding_quantity, SUM(i.total_cost) AS total_cost',
            false
        )
            ->from('stock_issue_items i')
            ->join('stock_issue s', 's.id = i.stock_issue_id');
        $this->applyHeaderFilters($branchID, $filters);
        if (!empty($filters['product_id'])) {
            $this->db->where('i.product_id', (int) $filters['product_id']);
        }
        return $this->db->group_by(['s.issue_to_id', 'i.product_id'])
            ->order_by('department_name', 'ASC')->order_by('product_name', 'ASC')
            ->get()->result_array();
    }

    /**
     * Total debited by Stock Issue vouchers in the period, for
     * reconciling the Consumable Expense report against accounting.
     */
    public function voucherExpenseTotal(int $branchID, string $fromDate, string $toDate): float
    {
        $row = $this->db->select("SUM(CASE WHEN ve.entry_type = 'Dr' THEN ve.amount ELSE 0 END) AS total", false)
            ->from('voucher_entries ve')
            ->join('account_vouchers av', 'av.id = ve.voucher_id')
            ->join('stock_issue s', 's.voucher_id = av.id')
            ->where('av.reference_module', 'stock_issue')
            ->where('s.fk_branchID', $branchID)
            ->where('s.status', 'issued')
            ->where('s.issue_date >=', $fromDate)
            ->where('s.issue_date <=', $toDate)
            ->get()->row_array();
        return round((float) ($row['total'] ?? 0), 2);
    }

    /**
     * Opening / Purchase(IN) / Stock Return / Sale / Stock Issue /
     * Adjustment / Closing per product. Opening, IN and total OUT come
     * from stock_transactions exactly as the existing stock ledger
     * report computes them, so closing reconciles with that report;
     * stock returns are split out of IN, sale and issue quantities out
     * of total OUT, using their own source tables, and the remainder of
     * OUT is shown as adjustment.
     */
    public function stockMovement(int $branchID, string $fromDate, string $toDate, int $productID = 0): array
    {
        $sql = "SELECT p.id AS product_id, p.name AS product_name, p.item_type,
                COALESCE(st.opening, 0) AS opening,
                COALESCE(st.inward, 0) AS total_in,
                COALESCE(sr.return_in, 0) AS stock_return,
                COALESCE(sp.sale_out, 0) AS sale,
                COALESCE(si.issue_out, 0) AS stock_issue,
                COALESCE(st.total_out, 0) AS total_out
            FROM product p
            LEFT JOIN (
                SELECT product_id,
                    SUM(CASE WHEN tran_date < ? THEN (CASE WHEN type = 'IN' THEN qty ELSE -qty END) ELSE 0 END) AS opening,
                    SUM(CASE WHEN tran_date >= ? AND tran_date <= ? AND type = 'IN' THEN qty ELSE 0 END) AS inward,
                    SUM(CASE WHEN tran_date >= ? AND tran_date <= ? AND type = 'OUT' THEN qty ELSE 0 END) AS total_out
                FROM stock_transactions GROUP BY product_id
            ) st ON st.product_id = p.id
            LEFT JOIN (
                SELECT product_id, SUM(quantity) AS sale_out FROM sell_product
                WHERE fk_branchID = ? AND sell_date >= ? AND sell_date <= ?
                GROUP BY product_id
            ) sp ON sp.product_id = p.id
            LEFT JOIN (
                SELECT i.product_id, SUM(i.quantity) AS issue_out
                FROM stock_issue_items i JOIN stock_issue s ON s.id = i.stock_issue_id
                WHERE s.fk_branchID = ? AND s.status = 'issued' AND s.issue_date >= ? AND s.issue_date <= ?
                GROUP BY i.product_id
            ) si ON si.product_id = p.id
            LEFT JOIN (
                SELECT i.product_id, SUM(i.quantity) AS return_in
                FROM stock_return_items i JOIN stock_return r ON r.id = i.stock_return_id
                WHERE r.fk_branchID = ? AND r.status = 'returned' AND r.return_date >= ? AND r.return_date <= ?
                GROUP BY i.product_id
            ) sr ON sr.product_id = p.id
            WHERE (p.fk_branchID = ? OR p.fk_branchID = 0)";
        $binds = [
            $fromDate, $fromDate, $toDate, $fromDate, $toDate,
            $branchID, $fromDate, $toDate,
            $branchID, $fromDate, $toDate,
            $branchID, $fromDate, $toDate,
            $branchID,
        ];
        if ($productID > 0) {
            $sql .= ' AND p.id = ?';
            $binds[] = $productID;
        }
        $sql .= ' ORDER BY p.name ASC';

        $rows = $this->db->query($sql, $binds)->result_array();
        foreach ($rows as &$row) {
            foreach (['opening', 'total_in', 'stock_return', 'sale', 'stock_issue', 'total_out'] as $key) {
                $row[$key] = (int) $row[$key];
            }
            $row = [
                'product_id' => $row['product_id'],
                'product_name' => $row['product_name'],
                'item_type' => $row['item_type'],
                'opening' => $row['opening'],
                'purchase' => $row['total_in'] - $row['stock_return'],
                'stock_return' => $row['stock_return'],
                'sale' => $row['sale'],
                'stock_issue' => $row['stock_issue'],
                'adjustment' => $row['total_out'] - $row['sale'] - $row['stock_issue'],
                'closing' => $row['opening'] + $row['total_in'] - $row['total_out'],
            ];
        }
        unset($row);
        return $rows;
    }

    private function applyHeaderFilters(int $branchID, array $filters): void
    {
        $this->db->where('s.fk_branchID', $branchID);
        $this->db->where('s.status', $filters['status'] ?? 'issued');
        if (!empty($filters['from_date'])) {
            $this->db->where('s.issue_date >=', $filters['from_date']);
        }
        if (!empty($filters['to_date'])) {
            $this->db->where('s.issue_date <=', $filters['to_date']);
        }
        if (!empty($filters['issue_to_type'])) {
            $this->db->where('s.issue_to_type', $filters['issue_to_type']);
        }
        if (!empty($filters['issue_to_id'])) {
            $this->db->where('s.issue_to_id', (int) $filters['issue_to_id']);
        }
        if (!empty($filters['issue_no'])) {
            $this->db->where('s.issue_no', $filters['issue_no']);
        }
    }

    /**
     * issued_quantity / returned_quantity per issue header, so list and
     * view can show whether the issue is partly or fully returned.
     */
    private function returnTotalsSql(): string
    {
        return '(SELECT COALESCE(SUM(ri.quantity), 0) FROM stock_issue_items ri WHERE ri.stock_issue_id = s.id) AS issued_quantity,'
            . ' (SELECT COALESCE(SUM(ri.returned_quantity), 0) FROM stock_issue_items ri WHERE ri.stock_issue_id = s.id) AS returned_quantity';
    }

    private function createdByNameSql(): string
    {
        return "COALESCE(NULLIF(TRIM(CONCAT(IFNULL(cb.name, ''), ' ', IFNULL(cb.surname, ''))), ''), 'Admin') AS created_by_name";
    }
}
