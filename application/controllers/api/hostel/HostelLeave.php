<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelLeave extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('CommonModel');
        $this->load->model('HostelLeaveModel');
        $this->load->library('HostelLeaveService');
        $this->load->helper('hostel_helper');
    }

    // POST /api/hostel/HostelLeave/addType
    public function addType()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $name = trim((string) ($params['name'] ?? ''));
            if ($name === '') {
                $this->response(400, REQUIRED_FIELD, []);
            }
            $insert = ['fk_branchID' => $branchID, 'name' => $name, 'status' => 'active', 'created_by' => $user['id']];
            $id = $this->CommonModel->data_insert('hostel_leave_types', $insert);
            $insert['id'] = $id;
            $this->response(200, 'Leave type added successfully', $insert);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelLeave/apply
    public function apply()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelleaveservice->applyLeave($branchID, $user['id'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelLeave/approve
    public function approve()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelleaveservice->decideLeave($branchID, $user['id'], (int) ($params['id'] ?? 0), 'approved', (string) ($params['remarks'] ?? ''));
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelLeave/reject
    public function reject()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelleaveservice->decideLeave($branchID, $user['id'], (int) ($params['id'] ?? 0), 'rejected', (string) ($params['remarks'] ?? ''));
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelLeave/markReturn
    public function markReturn()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelleaveservice->markReturn($branchID, (int) ($params['id'] ?? 0), $params['actual_return'] ?? null);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelLeave/list?page=1&per_page=10&student_id=&status=
    public function list()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $page = (int) ($this->input->get('page') ?: 1);
            $perPage = (int) ($this->input->get('per_page') ?: 10);
            $filters = ['student_id' => $this->input->get('student_id'), 'status' => $this->input->get('status')];

            $totalRows = $this->HostelLeaveModel->countSearch($branchID, $filters);
            $totalPages = $totalRows > $perPage ? (int) ceil($totalRows / $perPage) : 1;
            if ($totalRows === 0) {
                $this->response(200, NO_DATA_FOUND, []);
            }
            if ($page <= 0 || $page > $totalPages) {
                $this->response(400, INVALID_PAGE_NUMBER, []);
            }
            $offset = ($page - 1) * $perPage;
            $data = $this->HostelLeaveModel->search($branchID, $filters, $offset, $perPage);
            $this->response(200, 'Leave list', [
                'data' => $data,
                'pagination' => ['current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows],
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
