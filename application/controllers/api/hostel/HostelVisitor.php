<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelVisitor extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('HostelVisitorModel');
        $this->load->library('HostelVisitorService');
        $this->load->helper('hostel_helper');
    }

    // POST /api/hostel/HostelVisitor/entry
    public function entry()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelvisitorservice->logEntry($branchID, $user['id'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelVisitor/exit
    public function exit()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelvisitorservice->logExit($branchID, (int) ($params['id'] ?? 0));
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelVisitor/studentHistory?student_id=
    public function studentHistory()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $studentID = (int) $this->input->get('student_id');

            $data = $this->HostelVisitorModel->listForStudent($branchID, $studentID);
            $this->response(200, 'Student visitor history', $data ?: []);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelVisitor/list?page=1&per_page=10&student_id=
    public function list()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $page = (int) ($this->input->get('page') ?: 1);
            $perPage = (int) ($this->input->get('per_page') ?: 10);
            $filters = ['student_id' => $this->input->get('student_id')];

            $totalRows = $this->HostelVisitorModel->countSearch($branchID, $filters);
            $totalPages = $totalRows > $perPage ? (int) ceil($totalRows / $perPage) : 1;
            if ($totalRows === 0) {
                $this->response(200, NO_DATA_FOUND, []);
            }
            if ($page <= 0 || $page > $totalPages) {
                $this->response(400, INVALID_PAGE_NUMBER, []);
            }
            $offset = ($page - 1) * $perPage;
            $data = $this->HostelVisitorModel->search($branchID, $filters, $offset, $perPage);
            $this->response(200, 'Visitor list', [
                'data' => $data,
                'pagination' => ['current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows],
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
