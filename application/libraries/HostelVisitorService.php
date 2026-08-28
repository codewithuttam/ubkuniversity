<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

final class HostelVisitorService
{
    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('CommonModel');
        $this->ci->load->model('HostelVisitorModel');
    }

    public function logEntry(int $branchID, int $userID, array $params): array
    {
        $studentID = (int) ($params['student_id'] ?? 0);
        $visitorName = trim((string) ($params['visitor_name'] ?? ''));
        $visitDate = trim((string) ($params['visit_date'] ?? date('Y-m-d')));

        if ($studentID <= 0 || $visitorName === '') {
            return $this->fail(REQUIRED_FIELD);
        }
        if (!$this->ci->HostelVisitorModel->studentBelongsToBranch($branchID, $studentID)) {
            return $this->fail('Invalid student for this branch');
        }

        $insert = [
            'fk_branchID' => $branchID,
            'student_id' => $studentID,
            'allocation_id' => (int) ($params['allocation_id'] ?? 0) ?: null,
            'visitor_name' => $visitorName,
            'relation' => trim((string) ($params['relation'] ?? '')) ?: null,
            'mobile' => trim((string) ($params['mobile'] ?? '')) ?: null,
            'id_proof' => trim((string) ($params['id_proof'] ?? '')) ?: null,
            'visit_date' => $visitDate,
            'entry_time' => date('Y-m-d H:i:s'),
            'purpose' => trim((string) ($params['purpose'] ?? '')) ?: null,
            'approved_by' => $userID,
            'created_by' => $userID,
        ];
        $id = $this->ci->CommonModel->data_insert('hostel_visitors', $insert);
        if (!$id) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }
        $insert['id'] = $id;
        return $this->ok('Visitor entry logged successfully', $insert);
    }

    public function logExit(int $branchID, int $visitorLogID): array
    {
        $rows = $this->ci->CommonModel->showalldata('hostel_visitors', $visitorLogID, $branchID);
        if (!$rows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        if (!empty($rows[0]['exit_time'])) {
            return $this->fail('Exit already logged for this visit');
        }
        $this->ci->CommonModel->data_update('hostel_visitors', ['exit_time' => date('Y-m-d H:i:s')], ['id' => $visitorLogID]);
        return $this->ok('Visitor exit logged successfully', ['id' => $visitorLogID]);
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
