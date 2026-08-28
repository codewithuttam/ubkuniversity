<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelApplication extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('CommonModel');
        $this->load->model('HostelApplicationModel');
        $this->load->library('HostelApplicationService');
        $this->load->helper('hostel_helper');
    }

    // POST /api/hostel/HostelApplication/add
    public function add()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelapplicationservice->createApplication($branchID, $user['id'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelApplication/approve
    public function approve()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelapplicationservice->decideApplication($branchID, $user['id'], (int) ($params['id'] ?? 0), 'approved', (string) ($params['remarks'] ?? ''));
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelApplication/reject
    public function reject()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelapplicationservice->decideApplication($branchID, $user['id'], (int) ($params['id'] ?? 0), 'rejected', (string) ($params['remarks'] ?? ''));
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelApplication/cancel
    public function cancel()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelapplicationservice->cancelApplication($branchID, (int) ($params['id'] ?? 0));
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelApplication/detail?id=
    public function detail()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $id = (int) $this->input->get('id');

            $data = $this->CommonModel->showalldata('hostel_applications', $id, $branchID);
            if (!$data) {
                $this->response(404, NO_DATA_FOUND, []);
            }
            $this->response(200, 'Application detail', $data[0]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelApplication/list?page=1&per_page=10&student_id=&session_id=&status=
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
                'session_id' => $this->input->get('session_id'),
                'status' => $this->input->get('status'),
            ];

            $totalRows = $this->HostelApplicationModel->countSearch($branchID, $filters);
            $totalPages = $totalRows > $perPage ? (int) ceil($totalRows / $perPage) : 1;
            if ($totalRows === 0) {
                $this->response(200, NO_DATA_FOUND, []);
            }
            if ($page <= 0 || $page > $totalPages) {
                $this->response(400, INVALID_PAGE_NUMBER, []);
            }
            $offset = ($page - 1) * $perPage;
            $data = $this->HostelApplicationModel->search($branchID, $filters, $offset, $perPage);
            $this->response(200, 'Application list', [
                'data' => $data,
                'pagination' => ['current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows],
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
