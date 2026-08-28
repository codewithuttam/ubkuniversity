<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelTransfer extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('HostelTransferModel');
        $this->load->library('HostelTransferService');
        $this->load->helper('hostel_helper');
    }

    // POST /api/hostel/HostelTransfer/transfer
    public function transfer()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hosteltransferservice->transfer($branchID, $user['id'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelTransfer/studentHistory?student_id=
    public function studentHistory()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $studentID = (int) $this->input->get('student_id');

            $data = $this->HostelTransferModel->listForStudent($branchID, $studentID);
            $this->response(200, 'Student transfer history', $data ?: []);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
