<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelFloor extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('CommonModel');
        $this->load->model('HostelFloorModel');
        $this->load->library('HostelService');
        $this->load->helper('hostel_helper');
    }

    // POST /api/hostel/HostelFloor/add
    public function add()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelservice->createFloor($branchID, $user['id'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelFloor/edit
    public function edit()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $params = $this->getJsonBody();
            $id = (int) ($params['id'] ?? 0);

            $result = $this->hostelservice->updateFloor($branchID, $id, $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelFloor/status
    public function status()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelservice->toggleFloorStatus($branchID, (int) ($params['id'] ?? 0), (string) ($params['status'] ?? ''));
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // DELETE /api/hostel/HostelFloor/delete/:id
    public function delete(int $id)
    {
        $this->validateRequest('DELETE');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);

            $result = $this->hostelservice->deleteFloor($branchID, $id);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelFloor/detail?id=
    public function detail()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $id = (int) $this->input->get('id');

            $data = $this->CommonModel->showalldata('hostel_floors', $id, $branchID);
            if (!$data) {
                $this->response(404, NO_DATA_FOUND, []);
            }
            $this->response(200, 'Floor detail', $data[0]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelFloor/list?page=1&per_page=10&building_id=&keyword=
    public function list()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $page = (int) ($this->input->get('page') ?: 1);
            $perPage = (int) ($this->input->get('per_page') ?: 10);
            $buildingID = (int) ($this->input->get('building_id') ?: 0) ?: null;
            $keyword = (string) ($this->input->get('keyword') ?: '');

            $totalRows = $this->HostelFloorModel->countSearch($branchID, $buildingID, $keyword);
            $totalPages = $totalRows > $perPage ? (int) ceil($totalRows / $perPage) : 1;
            if ($totalRows === 0) {
                $this->response(200, NO_DATA_FOUND, []);
            }
            if ($page <= 0 || $page > $totalPages) {
                $this->response(400, INVALID_PAGE_NUMBER, []);
            }
            $offset = ($page - 1) * $perPage;
            $data = $this->HostelFloorModel->search($branchID, $buildingID, $keyword, $offset, $perPage);
            $this->response(200, 'Floor list', [
                'data' => $data,
                'pagination' => ['current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows],
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelFloor/dropdown?building_id=
    public function dropdown()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $buildingID = (int) ($this->input->get('building_id') ?: 0) ?: null;

            $data = $this->HostelFloorModel->listByBuilding($branchID, $buildingID);
            $this->response(200, 'Floor dropdown', $data ?: []);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
