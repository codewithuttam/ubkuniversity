<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelFeeStructure extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('HostelFeeStructureModel');
        $this->load->library('HostelFeeService');
        $this->load->helper('hostel_helper');
    }

    // POST /api/hostel/HostelFeeStructure/add
    public function add()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelfeeservice->createFeeStructure($branchID, $user['id'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelFeeStructure/list?page=1&per_page=10&fee_type_id=&session_id=&hostel_id=
    public function list()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $page = (int) ($this->input->get('page') ?: 1);
            $perPage = (int) ($this->input->get('per_page') ?: 10);
            $filters = [
                'fee_type_id' => $this->input->get('fee_type_id'),
                'session_id' => $this->input->get('session_id'),
                'hostel_id' => $this->input->get('hostel_id'),
            ];

            $totalRows = $this->HostelFeeStructureModel->countSearch($branchID, $filters);
            $totalPages = $totalRows > $perPage ? (int) ceil($totalRows / $perPage) : 1;
            if ($totalRows === 0) {
                $this->response(200, NO_DATA_FOUND, []);
            }
            if ($page <= 0 || $page > $totalPages) {
                $this->response(400, INVALID_PAGE_NUMBER, []);
            }
            $offset = ($page - 1) * $perPage;
            $data = $this->HostelFeeStructureModel->search($branchID, $filters, $offset, $perPage);
            $this->response(200, 'Fee structure list', [
                'data' => $data,
                'pagination' => ['current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows],
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
