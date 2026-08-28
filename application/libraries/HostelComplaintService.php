<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

final class HostelComplaintService
{
    private const CATEGORIES = ['electrical', 'plumbing', 'cleaning', 'food', 'security', 'internet', 'furniture', 'room', 'maintenance', 'other'];
    private const PRIORITIES = ['low', 'medium', 'high', 'urgent'];

    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('CommonModel');
    }

    public function createComplaint(int $branchID, int $userID, array $params): array
    {
        $hostelID = (int) ($params['hostel_id'] ?? 0);
        $category = (string) ($params['category'] ?? '');
        $description = trim((string) ($params['description'] ?? ''));

        if ($hostelID <= 0 || !in_array($category, self::CATEGORIES, true) || $description === '') {
            return $this->fail(REQUIRED_FIELD);
        }
        if (!$this->ci->CommonModel->showalldata('hostels', $hostelID, $branchID)) {
            return $this->fail('Invalid hostel');
        }
        $priority = (string) ($params['priority'] ?? 'medium');
        if (!in_array($priority, self::PRIORITIES, true)) {
            return $this->fail(REQUIRED_FIELD);
        }

        $insert = [
            'fk_branchID' => $branchID,
            'student_id' => (int) ($params['student_id'] ?? 0) ?: null,
            'allocation_id' => (int) ($params['allocation_id'] ?? 0) ?: null,
            'hostel_id' => $hostelID,
            'room_id' => (int) ($params['room_id'] ?? 0) ?: null,
            'category' => $category,
            'description' => $description,
            'priority' => $priority,
            'status' => 'open',
            'created_by' => $userID,
        ];
        $id = $this->ci->CommonModel->data_insert('hostel_complaints', $insert);
        if (!$id) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }
        $insert['id'] = $id;
        return $this->ok('Complaint logged successfully', $insert);
    }

    public function assignComplaint(int $branchID, int $complaintID, int $staffID): array
    {
        $rows = $this->ci->CommonModel->showalldata('hostel_complaints', $complaintID, $branchID);
        if (!$rows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        if (in_array($rows[0]['status'], ['resolved', 'closed', 'rejected'], true)) {
            return $this->fail("Complaint is '{$rows[0]['status']}' and cannot be reassigned");
        }
        $this->ci->CommonModel->data_update('hostel_complaints', [
            'assigned_staff_id' => $staffID,
            'status' => 'assigned',
        ], ['id' => $complaintID]);
        return $this->ok('Complaint assigned successfully', ['id' => $complaintID, 'status' => 'assigned']);
    }

    public function updateStatus(int $branchID, int $complaintID, string $status, string $resolution = ''): array
    {
        $validStatuses = ['open', 'assigned', 'in_progress', 'resolved', 'closed', 'rejected'];
        if (!in_array($status, $validStatuses, true)) {
            return $this->fail(REQUIRED_FIELD);
        }
        $rows = $this->ci->CommonModel->showalldata('hostel_complaints', $complaintID, $branchID);
        if (!$rows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        if (in_array($rows[0]['status'], ['closed'], true)) {
            return $this->fail('Complaint is already closed');
        }

        $update = ['status' => $status];
        if ($status === 'resolved') {
            $update['resolution'] = $resolution !== '' ? $resolution : null;
            $update['resolution_date'] = date('Y-m-d H:i:s');
        }
        $this->ci->CommonModel->data_update('hostel_complaints', $update, ['id' => $complaintID]);
        return $this->ok('Complaint status updated successfully', ['id' => $complaintID, 'status' => $status]);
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
