<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/StockIssueAccountingService.php';

/**
 * Store Stock Return: takes back consumable / asset stock that was handed
 * out through Stock Issue. A return is always against one issue, can be
 * partial, and an issue line can be returned over several returns until
 * its whole quantity is back.
 *
 * Everything that writes - return header, lines, the issue lines'
 * returned_quantity, stock increase, stock ledger rows and the reversing
 * accounting voucher - runs in ONE transaction, so it is all-or-nothing.
 */
final class StockReturnService
{
    private const MAX_NOTES_LENGTH = 500;

    private CI_Controller $ci;
    private $db;
    private $returnModel;
    private StockIssueAccountingService $accounting;

    public function __construct(array $params = [])
    {
        $this->ci = get_instance();
        $this->db = $params['db'] ?? $this->ci->db;

        if (isset($params['returnModel'])) {
            $this->returnModel = $params['returnModel'];
        } else {
            $this->ci->load->model('StockReturnModel');
            $this->returnModel = $this->ci->StockReturnModel;
        }

        $this->accounting = $params['accounting'] ?? new StockIssueAccountingService();
    }

    /**
     * @param array $user ['id' => int, 'role' => 'Branch_manager'|'Employee']
     */
    public function createReturn(int $branchID, int $sessionID, array $user, array $params): array
    {
        try {
            $request = $this->normalizeRequest($branchID, $sessionID, $params);
        } catch (StockIssueException $e) {
            return $this->fail($e->getMessage());
        }

        $this->db->trans_begin();
        try {
            $return = $this->writeReturn($branchID, $sessionID, $user, $request);

            if ($this->db->trans_status() === false) {
                throw new RuntimeException('Database error while saving stock return');
            }
            $this->db->trans_commit();
        } catch (StockIssueException $e) {
            $this->db->trans_rollback();
            return $this->fail($e->getMessage());
        } catch (Throwable $e) {
            $this->db->trans_rollback();
            log_message('error', 'StockReturnService::createReturn ' . $e->getMessage());
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }

        return $this->ok('Stock returned successfully', $return);
    }

    /**
     * Input validation that needs no locks. Throws StockIssueException.
     */
    private function normalizeRequest(int $branchID, int $sessionID, array $params): array
    {
        if ($branchID <= 0 || $sessionID <= 0) {
            throw new StockIssueException(REQUIRED_FIELD);
        }

        $issueID = $params['stock_issue_id'] ?? ($params['issue_id'] ?? null);
        if (!$this->isPositiveInt($issueID)) {
            throw new StockIssueException('Please select the stock issue to return against');
        }

        $returnAll = filter_var($params['return_all'] ?? false, FILTER_VALIDATE_BOOLEAN);

        // Lines are matched to the issue by issue_item_id, or by product_id
        // (an issue holds each product on one line). Validated against the
        // issue once it is locked.
        $lines = [];
        if (!$returnAll) {
            $items = $params['items'] ?? ($params['products'] ?? null);
            if (is_string($items)) {
                $items = json_decode($items, true);
            }
            if (!is_array($items) || $items === []) {
                throw new StockIssueException('Please add at least one item to return');
            }
            foreach ($items as $line) {
                if (!is_array($line)) {
                    throw new StockIssueException('Invalid return line');
                }
                $itemID = $line['issue_item_id'] ?? ($line['stock_issue_item_id'] ?? null);
                $productID = $line['product_id'] ?? null;
                if ($itemID !== null && $itemID !== '') {
                    if (!$this->isPositiveInt($itemID)) {
                        throw new StockIssueException('Invalid issue item id');
                    }
                    $key = ['issue_item_id', (int) $itemID];
                } elseif ($this->isPositiveInt($productID)) {
                    $key = ['product_id', (int) $productID];
                } else {
                    throw new StockIssueException('Each return line needs an issue_item_id or product_id');
                }
                $quantity = $line['quantity'] ?? null;
                if (!$this->isPositiveInt($quantity)) {
                    throw new StockIssueException('Quantity must be a whole number greater than zero');
                }
                $lines[] = ['by' => $key[0], 'id' => $key[1], 'quantity' => (int) $quantity];
            }
        }

        $returnDate = trim((string) ($params['return_date'] ?? ''));
        if ($returnDate === '') {
            $returnDate = date('Y-m-d');
        }
        $parsed = DateTime::createFromFormat('!Y-m-d', $returnDate);
        if ($parsed === false || $parsed->format('Y-m-d') !== $returnDate) {
            throw new StockIssueException('Invalid return date (expected YYYY-MM-DD)');
        }
        if ($returnDate > date('Y-m-d')) {
            throw new StockIssueException('Return date cannot be in the future');
        }

        $notes = trim((string) ($params['notes'] ?? ($params['remarks'] ?? '')));
        if (mb_strlen($notes) > self::MAX_NOTES_LENGTH) {
            throw new StockIssueException('Remarks must be at most ' . self::MAX_NOTES_LENGTH . ' characters');
        }

        return [
            'issue_id' => (int) $issueID,
            'return_all' => $returnAll,
            'lines' => $lines,
            'return_date' => $returnDate,
            'notes' => $notes,
        ];
    }

    /**
     * Must run inside an open transaction. Throws on any failure.
     */
    private function writeReturn(int $branchID, int $sessionID, array $user, array $request): array
    {
        $issue = $this->returnModel->lockIssue($branchID, $request['issue_id']);
        if ($issue === null) {
            throw new StockIssueException('Stock issue not found in this branch');
        }
        if (($issue['status'] ?? '') !== 'issued') {
            throw new StockIssueException("Stock issue {$issue['issue_no']} is {$issue['status']} and cannot be returned");
        }
        if ($request['return_date'] < (string) $issue['issue_date']) {
            throw new StockIssueException("Return date cannot be before the issue date ({$issue['issue_date']})");
        }

        $issueItems = $this->returnModel->lockIssueItems((int) $issue['id']);
        $outstanding = static fn(array $item): int => (int) $item['quantity'] - (int) ($item['returned_quantity'] ?? 0);

        // Resolve every requested line to an issue line, merging duplicates.
        $quantities = [];
        if ($request['return_all']) {
            foreach ($issueItems as $itemID => $item) {
                if ($outstanding($item) > 0) {
                    $quantities[$itemID] = $outstanding($item);
                }
            }
            if ($quantities === []) {
                throw new StockIssueException("Everything on stock issue {$issue['issue_no']} has already been returned");
            }
        } else {
            $byProduct = [];
            foreach ($issueItems as $itemID => $item) {
                $byProduct[(int) $item['product_id']] = $itemID;
            }
            foreach ($request['lines'] as $line) {
                $itemID = $line['by'] === 'issue_item_id'
                    ? (isset($issueItems[$line['id']]) ? $line['id'] : null)
                    : ($byProduct[$line['id']] ?? null);
                if ($itemID === null) {
                    $what = $line['by'] === 'issue_item_id' ? "Issue item #{$line['id']}" : "Product #{$line['id']}";
                    throw new StockIssueException("{$what} is not on stock issue {$issue['issue_no']}");
                }
                $quantities[$itemID] = ($quantities[$itemID] ?? 0) + $line['quantity'];
            }
        }

        // Validate every line before writing anything; report all over-returns at once.
        $lines = [];
        $excess = [];
        foreach ($quantities as $itemID => $quantity) {
            $item = $issueItems[$itemID];
            $left = $outstanding($item);
            if ($quantity > $left) {
                $excess[] = "{$item['product_name']} (returning {$quantity}, outstanding {$left})";
                continue;
            }
            $costPrice = round((float) $item['cost_price'], 2);
            $isConsumable = $item['item_type'] === 'consumable';
            $lines[] = [
                'stock_issue_item_id' => $itemID,
                'product_id' => (int) $item['product_id'],
                'product_name' => (string) $item['product_name'],
                'item_type' => (string) $item['item_type'],
                'unit_name' => $item['unit_name'] ?? null,
                'quantity' => $quantity,
                'cost_price' => $costPrice,
                'total_cost' => round($costPrice * $quantity, 2),
                'expense_ledger_id' => $isConsumable ? (int) $item['expense_ledger_id'] : null,
                'inventory_ledger_id' => $isConsumable ? (int) $item['inventory_ledger_id'] : null,
                'outstanding_quantity' => $left - $quantity,
            ];
        }
        if ($excess !== []) {
            throw new StockIssueException('Return quantity exceeds what is outstanding: ' . implode('; ', $excess));
        }

        $totalCost = 0.0;
        $expenseReversed = 0.0;
        foreach ($lines as $line) {
            $totalCost += $line['total_cost'];
            if ($line['item_type'] === 'consumable') {
                $expenseReversed += $line['total_cost'];
            }
        }

        $returnNo = StockReturnModel::RETURN_NO_PREFIX
            . str_pad((string) $this->returnModel->nextReturnSequence($branchID), 6, '0', STR_PAD_LEFT);
        $header = [
            'fk_branchID' => $branchID,
            'academy_session_id' => $sessionID,
            'return_no' => $returnNo,
            'return_date' => $request['return_date'],
            'stock_issue_id' => (int) $issue['id'],
            'issue_no' => (string) $issue['issue_no'],
            'return_from_type' => (string) $issue['issue_to_type'],
            'return_from_id' => (int) $issue['issue_to_id'],
            'return_from_name' => (string) $issue['issue_to_name'],
            'notes' => $request['notes'] !== '' ? $request['notes'] : null,
            'total_cost' => round($totalCost, 2),
            'expense_reversed' => round($expenseReversed, 2),
            'status' => 'returned',
            'created_by' => (int) $user['id'],
            'created_by_role' => (string) ($user['role'] ?? ''),
        ];
        $returnID = $this->returnModel->insertReturn($header);
        if ($returnID <= 0) {
            throw new RuntimeException('Could not create stock return header');
        }

        $itemRows = [];
        foreach ($lines as $line) {
            $row = $line;
            unset($row['outstanding_quantity']);
            $row['stock_return_id'] = $returnID;
            $row['fk_branchID'] = $branchID;
            $itemRows[] = $row;
        }
        if (!$this->returnModel->insertItems($itemRows)) {
            throw new RuntimeException('Could not save stock return items');
        }

        $fromLabel = $header['return_from_name'] . ' (' . $header['return_from_type'] . ')';
        foreach ($lines as $line) {
            if (!$this->returnModel->addReturnedQuantity($line['stock_issue_item_id'], $line['quantity'])) {
                throw new StockIssueException("Return quantity exceeds what is outstanding for '{$line['product_name']}'");
            }
            if (!$this->returnModel->restoreStock($line['product_id'], $line['quantity'])) {
                throw new StockIssueException("Product '{$line['product_name']}' no longer exists and cannot be restocked");
            }
            $stockRow = [
                'product_id' => $line['product_id'],
                'qty' => $line['quantity'],
                'type' => 'IN',
                'tran_date' => $request['return_date'],
                'reference_no' => $returnNo,
                'remarks' => mb_substr('Stock Return from ' . $fromLabel . ' against ' . $header['issue_no'], 0, 255),
                'approval_status' => 'Approved',
            ];
            if (!$this->returnModel->insertStockTransaction($stockRow)) {
                throw new RuntimeException('Could not write stock transaction');
            }
        }

        // Issues no longer post a voucher, so there is nothing to reverse. Only an
        // old issue that still carries a voucher gets its expense reversed.
        $voucherID = null;
        if ($expenseReversed > 0 && !empty($issue['voucher_id'])) {
            $consumableLines = array_values(array_filter($lines, static fn(array $l): bool => $l['item_type'] === 'consumable'));
            $voucherID = $this->accounting->createConsumableReturnVoucher(
                $branchID,
                (int) $user['id'],
                $request['return_date'],
                $returnID,
                $returnNo,
                $header['issue_no'],
                $fromLabel,
                $consumableLines
            );
            if ($voucherID !== null && !$this->returnModel->setVoucher($returnID, $voucherID)) {
                throw new RuntimeException('Could not link voucher to stock return');
            }
        }

        $header['id'] = $returnID;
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
