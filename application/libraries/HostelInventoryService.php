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

    public function updateItem(int $branchID, int $itemID, array $params): array
    {
        $rows = $this->ci->CommonModel->showalldata('hostel_inventory_items', $itemID, $branchID);
        if (!$rows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $existing = $rows[0];

        $name = trim((string) ($params['name'] ?? $existing['name']));
        $totalQuantity = array_key_exists('total_quantity', $params) ? (int) $params['total_quantity'] : (int) $existing['total_quantity'];
        $status = (string) ($params['status'] ?? $existing['status']);
        if ($name === '' || $totalQuantity < 0 || !in_array($status, ['active', 'inactive'], true)) {
            return $this->fail(REQUIRED_FIELD);
        }
        $issued = $this->ci->HostelInventoryModel->issuedQuantityForItem($branchID, $itemID);
        if ($totalQuantity < $issued) {
            return $this->fail("Total quantity cannot be less than {$issued} unit(s) currently issued");
        }

        $update = [
            'hostel_id' => array_key_exists('hostel_id', $params) ? ((int) $params['hostel_id'] ?: null) : $existing['hostel_id'],
            'name' => $name,
            'category' => array_key_exists('category', $params) ? (trim((string) $params['category']) ?: null) : $existing['category'],
            'unit' => array_key_exists('unit', $params) ? (trim((string) $params['unit']) ?: null) : $existing['unit'],
            'total_quantity' => $totalQuantity,
            'status' => $status,
        ];
        $this->ci->CommonModel->data_update('hostel_inventory_items', $update, ['id' => $itemID]);
        $update['id'] = $itemID;
        return $this->ok('Inventory item updated successfully', $update);
    }

    // An item with issue history cannot be deleted - mark it inactive instead.
    public function deleteItem(int $branchID, int $itemID): array
    {
        if (!$this->ci->CommonModel->showalldata('hostel_inventory_items', $itemID, $branchID)) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        if ($this->ci->HostelInventoryModel->hasAssignments($branchID, $itemID)) {
            return $this->fail('Item has issue records and cannot be deleted. Mark it inactive instead');
        }
        $this->ci->CommonModel->data_remove('hostel_inventory_items', ['id' => $itemID, 'fk_branchID' => $branchID]);
        return $this->ok(DELETE_SUCCESSFULL, []);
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

    // Only an assignment that is still 'issued' can be edited; returned/lost/damaged rows are history.
    public function updateIssue(int $branchID, int $assignmentID, array $params): array
    {
        $rows = $this->ci->CommonModel->showalldata('hostel_inventory_assignments', $assignmentID, $branchID);
        if (!$rows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $existing = $rows[0];
        if ($existing['status'] !== 'issued') {
            return $this->fail("Item is already '{$existing['status']}' and cannot be edited");
        }

        $itemID = (int) $existing['item_id'];
        $quantity = array_key_exists('quantity', $params) ? (int) $params['quantity'] : (int) $existing['quantity'];
        $issueDate = trim((string) ($params['issue_date'] ?? $existing['issue_date']));
        $condition = (string) ($params['condition_at_issue'] ?? $existing['condition_at_issue']);
        if ($quantity <= 0 || $issueDate === '' || !in_array($condition, self::CONDITIONS, true)) {
            return $this->fail(REQUIRED_FIELD);
        }

        $itemRows = $this->ci->CommonModel->showalldata('hostel_inventory_items', $itemID, $branchID);
        if (!$itemRows) {
            return $this->fail('Invalid inventory item');
        }
        $item = $itemRows[0];
        // The issued total already includes this row's old quantity.
        $issuedByOthers = $this->ci->HostelInventoryModel->issuedQuantityForItem($branchID, $itemID) - (int) $existing['quantity'];
        if ($issuedByOthers + $quantity > (int) $item['total_quantity']) {
            $available = (int) $item['total_quantity'] - $issuedByOthers;
            return $this->fail("Only {$available} unit(s) of '{$item['name']}' available");
        }

        $update = [
            'room_id' => array_key_exists('room_id', $params) ? ((int) $params['room_id'] ?: null) : $existing['room_id'],
            'student_id' => array_key_exists('student_id', $params) ? ((int) $params['student_id'] ?: null) : $existing['student_id'],
            'allocation_id' => array_key_exists('allocation_id', $params) ? ((int) $params['allocation_id'] ?: null) : $existing['allocation_id'],
            'quantity' => $quantity,
            'issue_date' => $issueDate,
            'condition_at_issue' => $condition,
            'remarks' => array_key_exists('remarks', $params) ? (trim((string) $params['remarks']) ?: null) : $existing['remarks'],
        ];
        $this->ci->CommonModel->data_update('hostel_inventory_assignments', $update, ['id' => $assignmentID]);
        $update['id'] = $assignmentID;
        $update['item_id'] = $itemID;
        return $this->ok('Inventory issue updated successfully', $update);
    }

    public function deleteIssue(int $branchID, int $assignmentID): array
    {
        if (!$this->ci->CommonModel->showalldata('hostel_inventory_assignments', $assignmentID, $branchID)) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $this->ci->CommonModel->data_remove('hostel_inventory_assignments', ['id' => $assignmentID, 'fk_branchID' => $branchID]);
        return $this->ok(DELETE_SUCCESSFULL, []);
    }

    // Records a return. Without `quantity` (or with the full quantity) the whole issue closes;
    // a smaller quantity returns only those units and leaves the rest issued.
    public function returnItem(int $branchID, array $params): array
    {
        $assignmentID = (int) ($params['id'] ?? 0);
        $condition = trim((string) ($params['condition_at_return'] ?? ''));
        if ($assignmentID <= 0 || !in_array($condition, self::CONDITIONS, true)) {
            return $this->fail('id and condition_at_return (' . implode(', ', self::CONDITIONS) . ') are required');
        }

        $issue = $this->ci->HostelInventoryModel->findAssignment($branchID, $assignmentID);
        if ($issue === null) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        if ($issue['status'] !== 'issued') {
            return $this->fail("Item is already '{$issue['status']}'", 409);
        }

        $returnDate = trim((string) ($params['return_date'] ?? '')) ?: date('Y-m-d');
        $dateError = $this->returnDateError($returnDate, (string) $issue['issue_date']);
        if ($dateError !== null) {
            return $this->fail($dateError);
        }

        $issued = (int) $issue['quantity'];
        $quantity = isset($params['quantity']) && $params['quantity'] !== '' ? (int) $params['quantity'] : $issued;
        if ($quantity <= 0 || $quantity > $issued) {
            return $this->fail("Return quantity must be between 1 and {$issued}");
        }

        $damageNotes = trim((string) ($params['damage_notes'] ?? ''));
        $remarks = trim((string) ($params['remarks'] ?? ''));
        $set = [
            'status' => $condition === 'damaged' ? 'damaged' : 'returned',
            'return_date' => $returnDate,
            'condition_at_return' => $condition,
            'damage_notes' => $damageNotes !== '' ? mb_substr($damageNotes, 0, 500) : null,
        ];
        if ($remarks !== '') {
            $set['remarks'] = mb_substr($remarks, 0, 500);
        }

        if ($quantity === $issued) {
            $saved = $this->ci->HostelInventoryModel->closeIssue($branchID, $assignmentID, $set);
            $returnedID = $saved ? $assignmentID : 0;
        } else {
            $returnedID = $this->ci->HostelInventoryModel->splitReturn($branchID, $issue, $quantity, $set);
        }
        if ($returnedID === 0) {
            return $this->fail('This issue was changed by another request. Reload and try again', 409);
        }

        return $this->ok('Inventory return recorded successfully', [
            'returned' => $this->ci->HostelInventoryModel->findAssignment($branchID, $returnedID),
            'still_issued' => $returnedID === $assignmentID
                ? null
                : $this->ci->HostelInventoryModel->findAssignment($branchID, $assignmentID),
        ]);
    }

    // A return date must be a real Y-m-d date between the issue date and today.
    private function returnDateError(string $value, string $issueDate): ?string
    {
        $date = DateTime::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            return 'Invalid return_date, use YYYY-MM-DD';
        }
        if ($value < $issueDate) {
            return "Return date cannot be before the issue date ({$issueDate})";
        }
        if ($value > date('Y-m-d')) {
            return 'Return date cannot be in the future';
        }

        return null;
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
