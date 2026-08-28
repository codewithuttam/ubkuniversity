<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelComplaint extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('HostelComplaintModel');
        $this->load->library('HostelComplaintService');
        $this->load->helper('hostel_helper');
    }

    // POST /api/hostel/HostelComplaint/add
    public function add()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelcomplaintservice->createComplaint($branchID, $user['id'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelComplaint/assign
    public function assign()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelcomplaintservice->assignComplaint($branchID, (int) ($params['id'] ?? 0), (int) ($params['staff_id'] ?? 0));
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelComplaint/status
    public function status()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelcomplaintservice->updateStatus(
                $branchID,
                (int) ($params['id'] ?? 0),
                (string) ($params['status'] ?? ''),
                (string) ($params['resolution'] ?? '')
            );
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelComplaint/list?page=1&per_page=10&hostel_id=&status=&category=
    public function list()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $page = (int) ($this->input->get('page') ?: 1);
            $perPage = (int) ($this->input->get('per_page') ?: 10);
            $filters = [
                'hostel_id' => $this->input->get('hostel_id'),
                'status' => $this->input->get('status'),
                'category' => $this->input->get('category'),
            ];

            $totalRows = $this->HostelComplaintModel->countSearch($branchID, $filters);
            $totalPages = $totalRows > $perPage ? (int) ceil($totalRows / $perPage) : 1;
            if ($totalRows === 0) {
                $this->response(200, NO_DATA_FOUND, []);
            }
            if ($page <= 0 || $page > $totalPages) {
                $this->response(400, INVALID_PAGE_NUMBER, []);
            }
            $offset = ($page - 1) * $perPage;
            $data = $this->HostelComplaintModel->search($branchID, $filters, $offset, $perPage);
            $this->response(200, 'Complaint list', [
                'data' => $data,
                'pagination' => ['current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows],
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
