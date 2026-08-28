<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelInspection extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('CommonModel');
        $this->load->model('HostelInspectionModel');
        $this->load->library('HostelInspectionService');
        $this->load->helper('hostel_helper');
    }

    // POST /api/hostel/HostelInspection/add
    public function add()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelinspectionservice->createInspection($branchID, $user['id'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelInspection/forAllocation?allocation_id=
    public function forAllocation()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $allocationID = (int) $this->input->get('allocation_id');

            $data = $this->HostelInspectionModel->findByAllocation($branchID, $allocationID);
            if ($data === null) {
                $this->response(404, NO_DATA_FOUND, []);
            }
            $this->response(200, 'Room inspection', $data);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
