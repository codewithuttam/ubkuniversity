<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelExit extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('HostelExitModel');
        $this->load->library('HostelExitService');
        $this->load->helper('hostel_helper');
    }

    // POST /api/hostel/HostelExit/exit
    public function exit()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelexitservice->exitStudent($branchID, $user['id'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelExit/studentHistory?student_id=
    public function studentHistory()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $studentID = (int) $this->input->get('student_id');

            $data = $this->HostelExitModel->listForStudent($branchID, $studentID);
            $this->response(200, 'Student exit history', $data ?: []);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
