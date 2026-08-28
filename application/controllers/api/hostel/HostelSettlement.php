<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelSettlement extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('HostelSettlementModel');
        $this->load->library('HostelSettlementService');
        $this->load->helper('hostel_helper');
    }

    // POST /api/hostel/HostelSettlement/compute
    public function compute()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelsettlementservice->computeSettlement($branchID, (int) ($params['exit_id'] ?? 0));
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelSettlement/finalize
    public function finalize()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelsettlementservice->finalizeSettlement(
                $branchID,
                $user['id'],
                (int) ($params['exit_id'] ?? 0),
                (string) ($params['remarks'] ?? '')
            );
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelSettlement/list?page=1&per_page=10&student_id=&status=
    public function list()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $page = (int) ($this->input->get('page') ?: 1);
            $perPage = (int) ($this->input->get('per_page') ?: 10);
            $filters = ['student_id' => $this->input->get('student_id'), 'status' => $this->input->get('status')];

            $totalRows = $this->HostelSettlementModel->countSearch($branchID, $filters);
            $totalPages = $totalRows > $perPage ? (int) ceil($totalRows / $perPage) : 1;
            if ($totalRows === 0) {
                $this->response(200, NO_DATA_FOUND, []);
            }
            if ($page <= 0 || $page > $totalPages) {
                $this->response(400, INVALID_PAGE_NUMBER, []);
            }
            $offset = ($page - 1) * $perPage;
            $data = $this->HostelSettlementModel->search($branchID, $filters, $offset, $perPage);
            $this->response(200, 'Settlement list', [
                'data' => $data,
                'pagination' => ['current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows],
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
