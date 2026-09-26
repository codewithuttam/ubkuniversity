<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/StockIssueAccountingService.php';

/**
 * Store Stock Issue: hands consumable / asset stock to a staff member or
 * department with no payment. Independent of the Student Sale flow
 * (Product::sellproduct / StoreModel::sell_product), which it never calls.
 *
 * Everything that writes - issue header, lines, stock deduction, stock
 * ledger rows and the accounting voucher - runs in ONE transaction, so it
 * is all-or-nothing.
 */
final class StockIssueService
{
    /** item_type values that may be issued; saleable items go through Student Sale */
    public const ISSUABLE_TYPES = ['consumable', 'asset'];

    private const MAX_NOTES_LENGTH = 500;

    private CI_Controller $ci;
    private $db;
    private $issueModel;
    private StockIssueAccountingService $accounting;

    public function __construct(array $params = [])
    {
        $this->ci = get_instance();
        $this->db = $params['db'] ?? $this->ci->db;

        if (isset($params['issueModel'])) {
            $this->issueModel = $params['issueModel'];
        } else {
            $this->ci->load->model('StockIssueModel');
            $this->issueModel = $this->ci->StockIssueModel;
        }

        $this->accounting = $params['accounting'] ?? new StockIssueAccountingService(['issueModel' => $this->issueModel]);
    }

    /**
     * @param array $user ['id' => int, 'role' => 'Branch_manager'|'Employee']
     */
    public function createIssue(int $branchID, int $sessionID, array $user, array $params): array
    {
        try {
            $request = $this->normalizeRequest($branchID, $sessionID, $params);
        } catch (StockIssueException $e) {
            return $this->fail($e->getMessage());
        }

        $this->db->trans_begin();
        try {
            $issue = $this->writeIssue($branchID, $sessionID, $user, $request);

            if ($this->db->trans_status() === false) {
                throw new RuntimeException('Database error while saving stock issue');
            }
            $this->db->trans_commit();
        } catch (StockIssueException $e) {
            $this->db->trans_rollback();
            return $this->fail($e->getMessage());
        } catch (Throwable $e) {
            $this->db->trans_rollback();
            log_message('error', 'StockIssueService::createIssue ' . $e->getMessage());
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }

        return $this->ok('Stock issued successfully', $issue);
    }

    /**
     * Input validation that needs no locks. Throws StockIssueException.
     */
    private function normalizeRequest(int $branchID, int $sessionID, array $params): array
    {
        if ($branchID <= 0 || $sessionID <= 0) {
            throw new StockIssueException(REQUIRED_FIELD);
        }

        $type = strtolower(trim((string) ($params['issue_to_type'] ?? '')));
        if (!array_key_exists($type, StockIssueModel::ISSUE_TO_TYPES)) {
            throw new StockIssueException('Invalid issue type. Allowed: ' . implode(', ', array_keys(StockIssueModel::ISSUE_TO_TYPES)));
        }

        // Accept the type-specific key (staff_id / department_id) or the generic issue_to_id.
        $recipientID = $params[$type . '_id'] ?? ($params['issue_to_id'] ?? null);
        if (!$this->isPositiveInt($recipientID)) {
            throw new StockIssueException('Please select a valid ' . $type);
        }
        $recipient = $this->issueModel->findRecipient($type, (int) $recipientID, $branchID);
        if ($recipient === null) {
            throw new StockIssueException('Invalid ' . $type . ': not found in this branch or inactive');
        }

        $products = $params['products'] ?? ($params['product'] ?? null);
        if (is_string($products)) {
            $products = json_decode($products, true);
        }
        if (!is_array($products) || $products === []) {
            throw new StockIssueException('Please add at least one product');
        }

        // Merge duplicate lines so the stock check sees the real total per product.
        $quantities = [];
        foreach ($products as $line) {
            if (!is_array($line)) {
                throw new StockIssueException('Invalid product line');
            }
            $productID = $line['product_id'] ?? ($line['id'] ?? null);
            if (!$this->isPositiveInt($productID)) {
                throw new StockIssueException('Invalid product id');
            }
            $quantity = $line['quantity'] ?? null;
            if (!$this->isPositiveInt($quantity)) {
                throw new StockIssueException('Quantity must be a whole number greater than zero');
            }
            $quantities[(int) $productID] = ($quantities[(int) $productID] ?? 0) + (int) $quantity;
        }

        $issueDate = trim((string) ($params['issue_date'] ?? ''));
        if ($issueDate === '') {
            $issueDate = date('Y-m-d');
        }
        $parsed = DateTime::createFromFormat('!Y-m-d', $issueDate);
        if ($parsed === false || $parsed->format('Y-m-d') !== $issueDate) {
            throw new StockIssueException('Invalid issue date (expected YYYY-MM-DD)');
        }
        if ($issueDate > date('Y-m-d')) {
            throw new StockIssueException('Issue date cannot be in the future');
        }

        $notes = trim((string) ($params['notes'] ?? ($params['purpose'] ?? '')));
        if (mb_strlen($notes) > self::MAX_NOTES_LENGTH) {
            throw new StockIssueException('Purpose/Remarks must be at most ' . self::MAX_NOTES_LENGTH . ' characters');
        }

        return [
            'issue_to_type' => $type,
            'recipient' => $recipient,
            'quantities' => $quantities,
            'issue_date' => $issueDate,
            'notes' => $notes,
        ];
    }

    /**
     * Must run inside an open transaction. Throws on any failure.
     */
    private function writeIssue(int $branchID, int $sessionID, array $user, array $request): array
    {
        $quantities = $request['quantities'];
        $products = $this->issueModel->lockProducts(array_keys($quantities));

        // Validate every line before writing anything; report all stock shortfalls at once.
        $lines = [];
        $shortages = [];
        foreach ($quantities as $productID => $quantity) {
            $product = $products[$productID] ?? null;
            if ($product === null || (int) $product['fk_branchID'] !== $branchID) {
                throw new StockIssueException("Product #{$productID} not found in this branch");
            }
            $name = (string) $product['name'];
            $itemType = (string) ($product['item_type'] ?? 'saleable');
            if (!in_array($itemType, self::ISSUABLE_TYPES, true)) {
                throw new StockIssueException("'{$name}' is a saleable product and cannot be issued. Mark it as consumable or asset in Product Master.");
            }
            $available = (int) $product['quantity'];
            if ($quantity > $available) {
                $shortages[] = "{$name} (requested {$quantity}, available {$available})";
                continue;
            }

            $costPrice = round((float) ($product['cost_price'] ?? 0), 2);
            $ledgers = ['expense_ledger_id' => null, 'inventory_ledger_id' => null, 'expense_ledger_name' => null];
            if ($itemType === 'consumable') {
                if ($costPrice <= 0) {
                    throw new StockIssueException("Cost price is not set for consumable product '{$name}'");
                }
                $ledgers = $this->accounting->resolveConsumableLedgers($product);
            }

            $lines[] = [
                'product_id' => $productID,
                'product_name' => $name,
                'item_type' => $itemType,
                'unit_name' => $product['unit_name'] ?? null,
                'quantity' => $quantity,
                'cost_price' => $costPrice,
                'total_cost' => round($costPrice * $quantity, 2),
                'expense_ledger_id' => $ledgers['expense_ledger_id'],
                'inventory_ledger_id' => $ledgers['inventory_ledger_id'],
                'expense_ledger_name' => $ledgers['expense_ledger_name'],
            ];
        }
        if ($shortages !== []) {
            throw new StockIssueException('Insufficient stock: ' . implode('; ', $shortages));
        }

        $totalCost = 0.0;
        $expenseAmount = 0.0;
        foreach ($lines as $line) {
            $totalCost += $line['total_cost'];
            if ($line['item_type'] === 'consumable') {
                $expenseAmount += $line['total_cost'];
            }
        }

        $issueNo = StockIssueModel::ISSUE_NO_PREFIX
            . str_pad((string) $this->issueModel->nextIssueSequence($branchID), 6, '0', STR_PAD_LEFT);
        $header = [
            'fk_branchID' => $branchID,
            'academy_session_id' => $sessionID,
            'issue_no' => $issueNo,
            'issue_date' => $request['issue_date'],
            'issue_to_type' => $request['issue_to_type'],
            'issue_to_id' => (int) $request['recipient']['id'],
            'issue_to_name' => (string) $request['recipient']['name'],
            'notes' => $request['notes'] !== '' ? $request['notes'] : null,
            'total_cost' => round($totalCost, 2),
            'expense_amount' => round($expenseAmount, 2),
            'status' => 'issued',
            'created_by' => (int) $user['id'],
            'created_by_role' => (string) ($user['role'] ?? ''),
        ];
        $issueID = $this->issueModel->insertIssue($header);
        if ($issueID <= 0) {
            throw new RuntimeException('Could not create stock issue header');
        }

        $itemRows = [];
        foreach ($lines as $line) {
            $row = $line;
            unset($row['expense_ledger_name']);
            $row['stock_issue_id'] = $issueID;
            $row['fk_branchID'] = $branchID;
            $itemRows[] = $row;
        }
        if (!$this->issueModel->insertItems($itemRows)) {
            throw new RuntimeException('Could not save stock issue items');
        }

        $recipientLabel = $header['issue_to_name'] . ' (' . $header['issue_to_type'] . ')';
        foreach ($lines as $line) {
            if (!$this->issueModel->deductStock($line['product_id'], $line['quantity'])) {
                throw new StockIssueException("Insufficient stock for '{$line['product_name']}'");
            }
            $stockRow = [
                'product_id' => $line['product_id'],
                'qty' => $line['quantity'],
                'type' => 'OUT',
                'tran_date' => $request['issue_date'],
                'reference_no' => $issueNo,
                'remarks' => mb_substr('Stock Issue to ' . $recipientLabel, 0, 255),
                'approval_status' => 'Approved',
            ];
            if (!$this->issueModel->insertStockTransaction($stockRow)) {
                throw new RuntimeException('Could not write stock transaction');
            }
        }

        $voucherID = null;
        if ($expenseAmount > 0) {
            $consumableLines = array_values(array_filter($lines, static fn(array $l): bool => $l['item_type'] === 'consumable'));
            $voucherID = $this->accounting->createConsumableIssueVoucher(
                $branchID,
                (int) $user['id'],
                $request['issue_date'],
                $issueID,
                $issueNo,
                $recipientLabel,
                $consumableLines
            );
            if ($voucherID !== null && !$this->issueModel->setVoucher($issueID, $voucherID)) {
                throw new RuntimeException('Could not link voucher to stock issue');
            }
        }

        $header['id'] = $issueID;
        $header['voucher_id'] = $voucherID;
        $header['items'] = $lines;
        return $header;
    }

    private function isPositiveInt($value): bool
    {
        if (is_int($value)) {
            return $value > 0;
        }
        if (is_string($value) && preg_match('/^\s*\d+\s*$/', $value) === 1) {
            return (int) $value > 0;
        }
        if (is_float($value) && floor($value) === $value) {
            return $value > 0;
        }
        return false;
    }

    private function ok(string $message, $data, int $code = 200): array
    {
        return ['success' => true, 'code' => $code, 'message' => $message, 'data' => $data];
    }

    private function fail(string $message, int $code = 400): array
    {
        return ['success' => false, 'code' => $code, 'message' => $message, 'data' => []];
    }
}
