<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelMess extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('CommonModel');
        $this->load->model('HostelMessModel');
        $this->load->library('HostelMessService');
        $this->load->helper('hostel_helper');
    }

    // POST /api/hostel/HostelMess/add
    public function add()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $insert = [
                'fk_branchID' => $branchID,
                'hostel_id' => (int) ($params['hostel_id'] ?? 0) ?: null,
                'name' => trim((string) ($params['name'] ?? '')),
                'description' => trim((string) ($params['description'] ?? '')) ?: null,
                'status' => 'active',
                'created_by' => $user['id'],
            ];
            if ($insert['name'] === '') {
                $this->response(400, REQUIRED_FIELD, []);
            }
            $id = $this->CommonModel->data_insert('hostel_mess', $insert);
            $insert['id'] = $id;
            $this->response(200, 'Mess added successfully', $insert);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelMess/addPlan
    public function addPlan()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $messID = (int) ($params['mess_id'] ?? 0);
            $name = trim((string) ($params['name'] ?? ''));
            if ($messID <= 0 || $name === '' || !$this->CommonModel->showalldata('hostel_mess', $messID, $branchID)) {
                $this->response(400, REQUIRED_FIELD, []);
            }
            $insert = [
                'fk_branchID' => $branchID,
                'mess_id' => $messID,
                'name' => $name,
                'description' => trim((string) ($params['description'] ?? '')) ?: null,
                'fee_type_id' => (int) ($params['fee_type_id'] ?? 0) ?: null,
                'status' => 'active',
                'created_by' => $user['id'],
            ];
            $id = $this->CommonModel->data_insert('hostel_mess_plans', $insert);
            $insert['id'] = $id;
            $this->response(200, 'Mess plan added successfully', $insert);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelMess/enroll
    public function enroll()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelmessservice->enrollStudent($branchID, $user['id'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelMess/cancel
    public function cancel()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelmessservice->cancelEnrollment(
                $branchID,
                (int) ($params['id'] ?? 0),
                (string) ($params['end_date'] ?? date('Y-m-d')),
                (string) ($params['remarks'] ?? '')
            );
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelMess/studentHistory?student_id=
    public function studentHistory()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $studentID = (int) $this->input->get('student_id');

            $data = $this->HostelMessModel->listForStudent($branchID, $studentID);
            $this->response(200, 'Student mess history', $data ?: []);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
