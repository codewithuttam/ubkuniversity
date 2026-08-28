<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class Hostel extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('CommonModel');
        $this->load->model('HostelModel');
        $this->load->library('HostelService');
        $this->load->helper('hostel_helper');
    }

    // POST /api/hostel/Hostel/add
    public function add()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelservice->createHostel($branchID, $user['id'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/Hostel/edit
    public function edit()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $params = $this->getJsonBody();
            $id = (int) ($params['id'] ?? 0);

            $result = $this->hostelservice->updateHostel($branchID, $id, $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/Hostel/status
    public function status()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelservice->toggleHostelStatus($branchID, (int) ($params['id'] ?? 0), (string) ($params['status'] ?? ''));
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // DELETE /api/hostel/Hostel/delete/:id
    public function delete(int $id)
    {
        $this->validateRequest('DELETE');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);

            $result = $this->hostelservice->deleteHostel($branchID, $id);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/Hostel/detail?id=
    public function detail()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $id = (int) $this->input->get('id');

            $data = $this->CommonModel->showalldata('hostels', $id, $branchID);
            if (!$data) {
                $this->response(404, NO_DATA_FOUND, []);
            }
            $this->response(200, 'Hostel detail', $data[0]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/Hostel/list?page=1&per_page=10&keyword=
    public function list()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $page = (int) ($this->input->get('page') ?: 1);
            $perPage = (int) ($this->input->get('per_page') ?: 10);
            $keyword = (string) ($this->input->get('keyword') ?: '');

            $totalRows = $this->HostelModel->countSearch($branchID, $keyword);
            $totalPages = $totalRows > $perPage ? (int) ceil($totalRows / $perPage) : 1;
            if ($totalRows === 0) {
                $this->response(200, NO_DATA_FOUND, []);
            }
            if ($page <= 0 || $page > $totalPages) {
                $this->response(400, INVALID_PAGE_NUMBER, []);
            }
            $offset = ($page - 1) * $perPage;
            $data = $this->HostelModel->search($branchID, $keyword, $offset, $perPage);
            $this->response(200, 'Hostel list', [
                'data' => $data,
                'pagination' => ['current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows],
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/Hostel/dropdown
    public function dropdown()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);

            $data = $this->HostelModel->listActive($branchID);
            $this->response(200, 'Hostel dropdown', $data ?: []);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
