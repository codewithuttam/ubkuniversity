<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

final class HostelOutpassService
{
    private const DECIDABLE_STATUSES = ['approved', 'rejected'];

    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('CommonModel');
        $this->ci->load->model('HostelOutpassModel');
    }

    public function createOutpass(int $branchID, int $userID, array $params): array
    {
        $allocationID = (int) ($params['allocation_id'] ?? 0);
        $outpassType = trim((string) ($params['outpass_type'] ?? ''));
        $outDatetime = trim((string) ($params['out_datetime'] ?? ''));
        $expectedReturn = trim((string) ($params['expected_return'] ?? ''));

        if ($allocationID <= 0 || $outpassType === '' || $outDatetime === '' || $expectedReturn === '') {
            return $this->fail(REQUIRED_FIELD);
        }
        if (strtotime($expectedReturn) < strtotime($outDatetime)) {
            return $this->fail('Expected return cannot be before the out time');
        }
        $allocationRows = $this->ci->CommonModel->showalldata('hostel_allocations', $allocationID, $branchID);
        if (!$allocationRows || $allocationRows[0]['status'] !== 'active') {
            return $this->fail('Allocation is not active');
        }

        $insert = [
            'fk_branchID' => $branchID,
            'student_id' => (int) $allocationRows[0]['student_id'],
            'allocation_id' => $allocationID,
            'outpass_type' => $outpassType,
            'destination' => trim((string) ($params['destination'] ?? '')) ?: null,
            'reason' => trim((string) ($params['reason'] ?? '')) ?: null,
            'out_datetime' => $outDatetime,
            'expected_return' => $expectedReturn,
            'status' => 'pending',
            'created_by' => $userID,
        ];
        $id = $this->ci->CommonModel->data_insert('hostel_outpasses', $insert);
        if (!$id) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }
        $insert['id'] = $id;
        return $this->ok('Outpass request submitted successfully', $insert);
    }

    public function decideOutpass(int $branchID, int $userID, int $outpassID, string $status): array
    {
        if (!in_array($status, self::DECIDABLE_STATUSES, true)) {
            return $this->fail(REQUIRED_FIELD);
        }
        $rows = $this->ci->CommonModel->showalldata('hostel_outpasses', $outpassID, $branchID);
        if (!$rows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        if ($rows[0]['status'] !== 'pending') {
            return $this->fail("Outpass is already '{$rows[0]['status']}'");
        }
        $this->ci->CommonModel->data_update('hostel_outpasses', [
            'status' => $status,
            'approved_by' => $userID,
            'approved_at' => date('Y-m-d H:i:s'),
        ], ['id' => $outpassID]);
        return $this->ok('Outpass ' . $status . ' successfully', ['id' => $outpassID, 'status' => $status]);
    }

    public function markReturn(int $branchID, int $outpassID, ?string $actualReturn = null): array
    {
        $rows = $this->ci->CommonModel->showalldata('hostel_outpasses', $outpassID, $branchID);
        if (!$rows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        if (!in_array($rows[0]['status'], ['approved', 'overdue'], true)) {
            return $this->fail("Outpass is '{$rows[0]['status']}' and cannot be marked returned");
        }
        $this->ci->CommonModel->data_update('hostel_outpasses', [
            'status' => 'returned',
            'actual_return' => $actualReturn ?: date('Y-m-d H:i:s'),
        ], ['id' => $outpassID]);
        return $this->ok('Return marked successfully', ['id' => $outpassID, 'status' => 'returned']);
    }

    public function flagOverdue(int $branchID): array
    {
        $overdue = $this->ci->HostelOutpassModel->findOverdue($branchID);
        foreach ($overdue as $outpass) {
            $this->ci->CommonModel->data_update('hostel_outpasses', ['status' => 'overdue'], ['id' => (int) $outpass['id']]);
        }
        return $this->ok(count($overdue) . ' outpass(es) flagged overdue', $overdue);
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
