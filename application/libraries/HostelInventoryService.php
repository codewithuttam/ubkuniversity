<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

final class HostelInventoryService
{
    private const CONDITIONS = ['new', 'good', 'fair', 'poor', 'damaged'];

    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('CommonModel');
        $this->ci->load->model('HostelInventoryModel');
    }

    public function addItem(int $branchID, int $userID, array $params): array
    {
        $name = trim((string) ($params['name'] ?? ''));
        $totalQuantity = (int) ($params['total_quantity'] ?? 0);
        if ($name === '' || $totalQuantity < 0) {
            return $this->fail(REQUIRED_FIELD);
        }

        $insert = [
            'fk_branchID' => $branchID,
            'hostel_id' => (int) ($params['hostel_id'] ?? 0) ?: null,
            'name' => $name,
            'category' => trim((string) ($params['category'] ?? '')) ?: null,
            'unit' => trim((string) ($params['unit'] ?? '')) ?: null,
            'total_quantity' => $totalQuantity,
            'status' => 'active',
            'created_by' => $userID,
        ];
        $id = $this->ci->CommonModel->data_insert('hostel_inventory_items', $insert);
        if (!$id) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }
        $insert['id'] = $id;
        return $this->ok('Inventory item added successfully', $insert);
    }

    public function issueItem(int $branchID, int $userID, array $params): array
    {
        $itemID = (int) ($params['item_id'] ?? 0);
        $quantity = (int) ($params['quantity'] ?? 1);
        $issueDate = trim((string) ($params['issue_date'] ?? date('Y-m-d')));

        if ($itemID <= 0 || $quantity <= 0) {
            return $this->fail(REQUIRED_FIELD);
        }
        $itemRows = $this->ci->CommonModel->showalldata('hostel_inventory_items', $itemID, $branchID);
        if (!$itemRows) {
            return $this->fail('Invalid inventory item');
        }
        $item = $itemRows[0];
        $alreadyIssued = $this->ci->HostelInventoryModel->issuedQuantityForItem($branchID, $itemID);
        if ($alreadyIssued + $quantity > (int) $item['total_quantity']) {
            $available = (int) $item['total_quantity'] - $alreadyIssued;
            return $this->fail("Only {$available} unit(s) of '{$item['name']}' available");
        }

        $condition = (string) ($params['condition_at_issue'] ?? 'good');
        if (!in_array($condition, self::CONDITIONS, true)) {
            return $this->fail(REQUIRED_FIELD);
        }

        $insert = [
            'fk_branchID' => $branchID,
            'item_id' => $itemID,
            'room_id' => (int) ($params['room_id'] ?? 0) ?: null,
            'student_id' => (int) ($params['student_id'] ?? 0) ?: null,
            'allocation_id' => (int) ($params['allocation_id'] ?? 0) ?: null,
            'quantity' => $quantity,
            'issue_date' => $issueDate,
            'condition_at_issue' => $condition,
            'status' => 'issued',
            'created_by' => $userID,
        ];
        $id = $this->ci->CommonModel->data_insert('hostel_inventory_assignments', $insert);
        if (!$id) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }
        $insert['id'] = $id;
        return $this->ok('Inventory issued successfully', $insert);
    }

    public function returnItem(int $branchID, int $assignmentID, string $conditionAtReturn, string $returnDate = '', string $damageNotes = ''): array
    {
        if (!in_array($conditionAtReturn, self::CONDITIONS, true)) {
            return $this->fail(REQUIRED_FIELD);
        }
        $rows = $this->ci->CommonModel->showalldata('hostel_inventory_assignments', $assignmentID, $branchID);
        if (!$rows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        if ($rows[0]['status'] !== 'issued') {
            return $this->fail("Item is already '{$rows[0]['status']}'");
        }

        $status = $conditionAtReturn === 'damaged' ? 'damaged' : 'returned';
        $this->ci->CommonModel->data_update('hostel_inventory_assignments', [
            'status' => $status,
            'return_date' => $returnDate ?: date('Y-m-d'),
            'condition_at_return' => $conditionAtReturn,
            'damage_notes' => $damageNotes !== '' ? $damageNotes : null,
        ], ['id' => $assignmentID]);
        return $this->ok('Inventory return recorded successfully', ['id' => $assignmentID, 'status' => $status]);
    }

    public function markLost(int $branchID, int $assignmentID, string $remarks = ''): array
    {
        $rows = $this->ci->CommonModel->showalldata('hostel_inventory_assignments', $assignmentID, $branchID);
        if (!$rows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        if ($rows[0]['status'] !== 'issued') {
            return $this->fail("Item is already '{$rows[0]['status']}'");
        }
        $this->ci->CommonModel->data_update('hostel_inventory_assignments', [
            'status' => 'lost',
            'remarks' => $remarks !== '' ? $remarks : null,
        ], ['id' => $assignmentID]);
        return $this->ok('Inventory marked lost', ['id' => $assignmentID, 'status' => 'lost']);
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
