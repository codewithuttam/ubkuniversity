<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelStaff extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('HostelStaffModel');
        $this->load->library('HostelStaffService');
        $this->load->helper('hostel_helper');
    }

    // POST /api/hostel/HostelStaff/assign
    public function assign()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelstaffservice->assignStaff($branchID, $user['id'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelStaff/end
    public function end()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelstaffservice->endAssignment($branchID, (int) ($params['id'] ?? 0), (string) ($params['assigned_to'] ?? date('Y-m-d')));
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelStaff/list?page=1&per_page=10&hostel_id=&building_id=&role=&status=&keyword=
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
                'building_id' => $this->input->get('building_id'),
                'role' => $this->input->get('role'),
                'status' => $this->input->get('status'),
                'keyword' => $this->input->get('keyword'),
            ];

            $totalRows = $this->HostelStaffModel->countSearch($branchID, $filters);
            $totalPages = $totalRows > $perPage ? (int) ceil($totalRows / $perPage) : 1;
            if ($totalRows === 0) {
                $this->response(200, NO_DATA_FOUND, []);
            }
            if ($page <= 0 || $page > $totalPages) {
                $this->response(400, INVALID_PAGE_NUMBER, []);
            }
            $offset = ($page - 1) * $perPage;
            $data = $this->HostelStaffModel->search($branchID, $filters, $offset, $perPage);
            $this->response(200, 'Hostel staff list', [
                'data' => $data,
                'pagination' => ['current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows],
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelStaff/byHostel?hostel_id=
    public function byHostel()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $hostelID = (int) $this->input->get('hostel_id');

            $data = $this->HostelStaffModel->listByHostel($branchID, $hostelID);
            $this->response(200, 'Hostel staff list', $data ?: []);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
