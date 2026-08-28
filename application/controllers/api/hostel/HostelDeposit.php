<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelDeposit extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('CommonModel');
        $this->load->model('HostelSecurityDepositModel');
        $this->load->model('HostelSecurityDepositTransactionModel');
        $this->load->library('HostelSecurityDepositService');
        $this->load->helper('hostel_helper');
    }

    // POST /api/hostel/HostelDeposit/receive
    public function receive()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelsecuritydepositservice->receiveDeposit(
                $branchID,
                $user['id'],
                (int) ($params['allocation_id'] ?? 0),
                (float) ($params['amount'] ?? 0),
                $params['payment_mode'] ?? null,
                $params['reference_no'] ?? null,
                (string) ($params['remarks'] ?? '')
            );
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelDeposit/deduction
    public function deduction()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelsecuritydepositservice->deduct(
                $branchID,
                $user['id'],
                (int) ($params['allocation_id'] ?? 0),
                (float) ($params['amount'] ?? 0),
                (string) ($params['deduction_type'] ?? ''),
                (string) ($params['remarks'] ?? '')
            );
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelDeposit/refund
    public function refund()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelsecuritydepositservice->refund(
                $branchID,
                $user['id'],
                (int) ($params['allocation_id'] ?? 0),
                (float) ($params['amount'] ?? 0),
                $params['payment_mode'] ?? null,
                $params['reference_no'] ?? null,
                (string) ($params['remarks'] ?? '')
            );
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelDeposit/summary?allocation_id=
    public function summary()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $allocationID = (int) $this->input->get('allocation_id');

            $deposit = $this->HostelSecurityDepositModel->findByAllocation($branchID, $allocationID);
            if ($deposit === null) {
                $this->response(404, NO_DATA_FOUND, []);
            }
            $refundable = round((float) $deposit['original_amount'] - (float) $deposit['total_deducted'] - (float) $deposit['total_refunded'], 2);
            $deposit['refundable_amount'] = $refundable;
            $deposit['transactions'] = $this->HostelSecurityDepositTransactionModel->listForDeposit($branchID, (int) $deposit['id']);

            $this->response(200, 'Security deposit summary', $deposit);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelDeposit/list?page=1&per_page=10&student_id=&status=
    public function list()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $page = (int) ($this->input->get('page') ?: 1);
            $perPage = (int) ($this->input->get('per_page') ?: 10);
            $filters = ['student_id' => $this->input->get('student_id'), 'status' => $this->input->get('status')];

            $totalRows = $this->HostelSecurityDepositModel->countSearch($branchID, $filters);
            $totalPages = $totalRows > $perPage ? (int) ceil($totalRows / $perPage) : 1;
            if ($totalRows === 0) {
                $this->response(200, NO_DATA_FOUND, []);
            }
            if ($page <= 0 || $page > $totalPages) {
                $this->response(400, INVALID_PAGE_NUMBER, []);
            }
            $offset = ($page - 1) * $perPage;
            $data = $this->HostelSecurityDepositModel->search($branchID, $filters, $offset, $perPage);
            $this->response(200, 'Security deposit list', [
                'data' => $data,
                'pagination' => ['current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows],
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
