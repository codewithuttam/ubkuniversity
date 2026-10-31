<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/

/**
 * Data access for Store Stock Return (stock_return / stock_return_items).
 * A return is always against one stock_issue; the running returned total
 * per issue line is kept in stock_issue_items.returned_quantity. Stock
 * comes back through the existing product.quantity and stock_transactions
 * (type IN) so the existing stock reports see it.
 */
class StockReturnModel extends CI_Model
{
    public const RETURN_NO_PREFIX = 'SR-';

    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * Locks the issue header and its lines for the rest of the
     * transaction, so two returns against the same issue are serialised
     * and cannot both pass the outstanding-quantity check.
     * Must be called inside an open transaction.
     */
    public function lockIssue(int $branchID, int $issueID): ?array
    {
        $issue = $this->db->query(
            'SELECT * FROM stock_issue WHERE id = ? AND fk_branchID = ? FOR UPDATE',
            [$issueID, $branchID]
        )->row_array();
        return $issue ?: null;
    }

    /**
     * @return array<int,array> issue lines keyed by stock_issue_items.id
     */
    public function lockIssueItems(int $issueID): array
    {
        $rows = $this->db->query(
            'SELECT * FROM stock_issue_items WHERE stock_issue_id = ? ORDER BY id FOR UPDATE',
            [$issueID]
        )->result_array();

        $byID = [];
        foreach ($rows as $row) {
            $byID[(int) $row['id']] = $row;
        }
        return $byID;
    }

    /**
     * Next per-branch sequence. The FOR UPDATE lock serialises
     * concurrent returns on the same branch until commit.
     */
    public function nextReturnSequence(int $branchID): int
    {
        $sql = 'SELECT MAX(CAST(SUBSTRING(return_no, ?) AS UNSIGNED)) AS max_num'
            . ' FROM stock_return WHERE fk_branchID = ? AND return_no LIKE ? FOR UPDATE';
        $row = $this->db->query($sql, [strlen(self::RETURN_NO_PREFIX) + 1, $branchID, self::RETURN_NO_PREFIX . '%'])->row_array();
        return (int) ($row['max_num'] ?? 0) + 1;
    }

    public function insertReturn(array $data): int
    {
        if (!$this->db->insert('stock_return', $data)) {
            return 0;
        }
        return (int) $this->db->insert_id();
    }

    public function insertItems(array $items): bool
    {
        return (bool) $this->db->insert_batch('stock_return_items', $items);
    }

    /**
     * Guarded increment: never lets returned_quantity exceed what was issued.
     */
    public function addReturnedQuantity(int $issueItemID, int $quantity): bool
    {
        $this->db->set('returned_quantity', 'returned_quantity + ' . (int) $quantity, false)
            ->where('id', $issueItemID)
            ->where('returned_quantity + ' . (int) $quantity . ' <= quantity', null, false)
            ->update('stock_issue_items');
        return $this->db->affected_rows() === 1;
    }

    public function restoreStock(int $productID, int $quantity): bool
    {
        $this->db->set('quantity', 'quantity + ' . (int) $quantity, false)
            ->where('id', $productID)
            ->update('product');
        return $this->db->affected_rows() === 1;
    }

    public function insertStockTransaction(array $data): bool
    {
        return (bool) $this->db->insert('stock_transactions', $data);
    }

    public function setVoucher(int $returnID, int $voucherID): bool
    {
        return (bool) $this->db->where('id', $returnID)->update('stock_return', ['voucher_id' => $voucherID]);
    }

    // ------------------------------------------------------------------
    // Read side: outstanding / list / view / report
    // ------------------------------------------------------------------

    /**
     * Issue lines that still have something to give back
     * (quantity - returned_quantity > 0), oldest issue first.
     */
    public function outstandingItems(int $branchID, array $filters): array
    {
        $this->db->select(
            's.id AS issue_id, s.issue_no, s.issue_date, s.issue_to_type, s.issue_to_id, s.issue_to_name,'
            . ' i.id AS issue_item_id, i.product_id, i.product_name, i.item_type, i.unit_name, i.cost_price,'
            . ' i.quantity AS issued_quantity, i.returned_quantity,'
            . ' (i.quantity - i.returned_quantity) AS outstanding_quantity,'
            . ' ROUND((i.quantity - i.returned_quantity) * i.cost_price, 2) AS outstanding_cost',
            false
        )
            ->from('stock_issue_items i')
            ->join('stock_issue s', 's.id = i.stock_issue_id')
            ->where('s.fk_branchID', $branchID)
            ->where('s.status', 'issued')
            ->where('i.quantity > i.returned_quantity', null, false);
        if (!empty($filters['issue_id'])) {
            $this->db->where('s.id', (int) $filters['issue_id']);
        }
        if (!empty($filters['issue_to_type'])) {
            $this->db->where('s.issue_to_type', $filters['issue_to_type']);
        }
        if (!empty($filters['issue_to_id'])) {
            $this->db->where('s.issue_to_id', (int) $filters['issue_to_id']);
        }
        if (!empty($filters['product_id'])) {
            $this->db->where('i.product_id', (int) $filters['product_id']);
        }
        if (!empty($filters['item_type'])) {
            $this->db->where('i.item_type', $filters['item_type']);
        }
        return $this->db->order_by('s.issue_date', 'ASC')->order_by('s.id', 'ASC')->order_by('i.id', 'ASC')
            ->get()->result_array();
    }

    public function countReturns(int $branchID, array $filters): int
    {
        $this->db->from('stock_return r');
        $this->applyHeaderFilters($branchID, $filters);
        return (int) $this->db->count_all_results();
    }

    public function listReturns(int $branchID, array $filters, int $offset, int $limit): array
    {
        $this->db->select('r.*, av.voucher_no, ' . $this->createdByNameSql(), false)
            ->from('stock_return r')
            ->join('account_vouchers av', 'av.id = r.voucher_id', 'left')
            ->join('staff cb', "cb.id = r.created_by AND r.created_by_role = 'Employee'", 'left');
        $this->applyHeaderFilters($branchID, $filters);
        return $this->db->order_by('r.return_date', 'DESC')->order_by('r.id', 'DESC')
            ->limit($limit, $offset)->get()->result_array();
    }

    public function getReturn(int $branchID, int $returnID): ?array
    {
        $row = $this->db->select('r.*, av.voucher_no, ' . $this->createdByNameSql(), false)
            ->from('stock_return r')
            ->join('account_vouchers av', 'av.id = r.voucher_id', 'left')
            ->join('staff cb', "cb.id = r.created_by AND r.created_by_role = 'Employee'", 'left')
            ->where('r.fk_branchID', $branchID)
            ->where('r.id', $returnID)
            ->get()->row_array();
        return $row ?: null;
    }

    public function getReturnItems(int $returnID): array
    {
        return $this->db->select('i.*, el.name AS expense_ledger_name, il.name AS inventory_ledger_name')
            ->from('stock_return_items i')
            ->join('account_ledgers el', 'el.id = i.expense_ledger_id', 'left')
            ->join('account_ledgers il', 'il.id = i.inventory_ledger_id', 'left')
            ->where('i.stock_return_id', $returnID)
            ->order_by('i.id', 'ASC')
            ->get()->result_array();
    }

    /**
     * Item-level rows (one per returned product line) for the Stock Return report.
     */
    public function itemReport(int $branchID, array $filters): array
    {
        $this->db->select(
            'r.id AS return_id, r.return_no, r.return_date, r.stock_issue_id AS issue_id, r.issue_no,'
            . ' r.return_from_type, r.return_from_id, r.return_from_name, r.notes, r.voucher_id, av.voucher_no,'
            . ' i.product_id, i.product_name, i.item_type, i.unit_name, i.quantity, i.cost_price, i.total_cost, '
            . $this->createdByNameSql(),
            false
        )
            ->from('stock_return_items i')
            ->join('stock_return r', 'r.id = i.stock_return_id')
            ->join('account_vouchers av', 'av.id = r.voucher_id', 'left')
            ->join('staff cb', "cb.id = r.created_by AND r.created_by_role = 'Employee'", 'left');
        $this->applyHeaderFilters($branchID, $filters);
        if (!empty($filters['product_id'])) {
            $this->db->where('i.product_id', (int) $filters['product_id']);
        }
        if (!empty($filters['item_type'])) {
            $this->db->where('i.item_type', $filters['item_type']);
        }
        return $this->db->order_by('r.return_date', 'ASC')->order_by('r.id', 'ASC')->order_by('i.id', 'ASC')
            ->get()->result_array();
    }

    private function applyHeaderFilters(int $branchID, array $filters): void
    {
        $this->db->where('r.fk_branchID', $branchID);
        $this->db->where('r.status', $filters['status'] ?? 'returned');
        if (!empty($filters['from_date'])) {
            $this->db->where('r.return_date >=', $filters['from_date']);
        }
        if (!empty($filters['to_date'])) {
            $this->db->where('r.return_date <=', $filters['to_date']);
        }
        if (!empty($filters['issue_id'])) {
            $this->db->where('r.stock_issue_id', (int) $filters['issue_id']);
        }
        if (!empty($filters['issue_to_type'])) {
            $this->db->where('r.return_from_type', $filters['issue_to_type']);
        }
        if (!empty($filters['issue_to_id'])) {
            $this->db->where('r.return_from_id', (int) $filters['issue_to_id']);
        }
    }

    private function createdByNameSql(): string
    {
        return "COALESCE(NULLIF(TRIM(CONCAT(IFNULL(cb.name, ''), ' ', IFNULL(cb.surname, ''))), ''), 'Admin') AS created_by_name";
    }
}
