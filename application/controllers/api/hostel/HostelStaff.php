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
