<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelAllocation extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('CommonModel');
        $this->load->model('HostelAllocationModel');
        $this->load->library('HostelAllocationService');
        $this->load->library('HostelFeeService');
        $this->load->helper('hostel_helper');
    }

    // POST /api/hostel/HostelAllocation/allocate
    public function allocate()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelallocationservice->allocate($branchID, $user['id'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelAllocation/detail?id=
    public function detail()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $id = (int) $this->input->get('id');

            $data = $this->CommonModel->showalldata('hostel_allocations', $id, $branchID);
            if (!$data) {
                $this->response(404, NO_DATA_FOUND, []);
            }
            $data[0]['opening_balance'] = $this->hostelfeeservice->openingBalanceSummary($branchID, $id);
            $this->response(200, 'Allocation detail', $data[0]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelAllocation/update  {allocation_id, allocation_date?, expected_exit_date?, remarks?, opening_balance?, opening_balance_remarks?, opening_balance_due_date?}
    public function update()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelallocationservice->update($branchID, $user['id'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelAllocation/openingBalance  {allocation_id, opening_balance, opening_balance_remarks, opening_balance_due_date}
    public function openingBalance()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelallocationservice->saveOpeningBalance($branchID, $user['id'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelAllocation/list?page=1&per_page=10&student_id=&session_id=&hostel_id=&status=
    public function list()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $page = (int) ($this->input->get('page') ?: 1);
            $perPage = (int) ($this->input->get('per_page') ?: 10);
            $filters = [
                'student_id' => $this->input->get('student_id'),
                'session_id' => $jwtData['active_session'],
                'hostel_id' => $this->input->get('hostel_id'),
                'status' => $this->input->get('status'),
            ];

            $totalRows = $this->HostelAllocationModel->countSearch($branchID, $filters);
            $totalPages = $totalRows > $perPage ? (int) ceil($totalRows / $perPage) : 1;
            if ($totalRows === 0) {
                $this->response(200, NO_DATA_FOUND, []);
            }
            if ($page <= 0 || $page > $totalPages) {
                $this->response(400, INVALID_PAGE_NUMBER, []);
            }
            $offset = ($page - 1) * $perPage;
            $data = $this->HostelAllocationModel->search($branchID, $filters, $offset, $perPage);
            $this->response(200, 'Allocation list', [
                'data' => $data,
                'pagination' => ['current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows],
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelAllocation/studentHistory?student_id=&session_id=
    public function studentHistory()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $studentID = (int) $this->input->get('student_id');
            $sessionID = (int) ($jwtData['active_session'] ?: 0) ?: null;
            
            $data = $this->HostelAllocationModel->historyForStudent($branchID, $studentID, $sessionID);
            $this->response(200, 'Student hostel history', $data ?: []);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
