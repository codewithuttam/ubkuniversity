<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelBuilding extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('CommonModel');
        $this->load->model('HostelBuildingModel');
        $this->load->library('HostelService');
        $this->load->helper('hostel_helper');
    }

    // POST /api/hostel/HostelBuilding/add
    public function add()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelservice->createBuilding($branchID, $user['id'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelBuilding/edit
    public function edit()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $params = $this->getJsonBody();
            $id = (int) ($params['id'] ?? 0);

            $result = $this->hostelservice->updateBuilding($branchID, $id, $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelBuilding/status
    public function status()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelservice->toggleBuildingStatus($branchID, (int) ($params['id'] ?? 0), (string) ($params['status'] ?? ''));
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // DELETE /api/hostel/HostelBuilding/delete/:id
    public function delete(int $id)
    {
        $this->validateRequest('DELETE');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);

            $result = $this->hostelservice->deleteBuilding($branchID, $id);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelBuilding/detail?id=
    public function detail()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $id = (int) $this->input->get('id');

            $data = $this->CommonModel->showalldata('hostel_buildings', $id, $branchID);
            if (!$data) {
                $this->response(404, NO_DATA_FOUND, []);
            }
            $this->response(200, 'Building detail', $data[0]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelBuilding/list?page=1&per_page=10&hostel_id=&keyword=
    public function list()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $page = (int) ($this->input->get('page') ?: 1);
            $perPage = (int) ($this->input->get('per_page') ?: 10);
            $hostelID = (int) ($this->input->get('hostel_id') ?: 0) ?: null;
            $keyword = (string) ($this->input->get('keyword') ?: '');

            $totalRows = $this->HostelBuildingModel->countSearch($branchID, $hostelID, $keyword);
            $totalPages = $totalRows > $perPage ? (int) ceil($totalRows / $perPage) : 1;
            if ($totalRows === 0) {
                $this->response(200, NO_DATA_FOUND, []);
            }
            if ($page <= 0 || $page > $totalPages) {
                $this->response(400, INVALID_PAGE_NUMBER, []);
            }
            $offset = ($page - 1) * $perPage;
            $data = $this->HostelBuildingModel->search($branchID, $hostelID, $keyword, $offset, $perPage);
            $this->response(200, 'Building list', [
                'data' => $data,
                'pagination' => ['current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows],
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelBuilding/dropdown?hostel_id=
    public function dropdown()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $hostelID = (int) ($this->input->get('hostel_id') ?: 0) ?: null;

            $data = $this->HostelBuildingModel->listByHostel($branchID, $hostelID);
            $this->response(200, 'Building dropdown', $data ?: []);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
