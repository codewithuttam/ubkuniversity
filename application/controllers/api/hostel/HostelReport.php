<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelReport extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('HostelReportModel');
        $this->load->helper('hostel_helper');
    }

    // GET /api/hostel/HostelReport/occupancy?hostel_id=
    public function occupancy()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $hostelID = (int) ($this->input->get('hostel_id') ?: 0) ?: null;

            $data = $this->HostelReportModel->occupancyReport($branchID, $hostelID);
            $this->response(200, 'Occupancy report', $data ?: []);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelReport/bedAvailability?hostel_id=
    public function bedAvailability()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $hostelID = (int) ($this->input->get('hostel_id') ?: 0) ?: null;

            $data = $this->HostelReportModel->bedAvailabilityReport($branchID, $hostelID);
            $this->response(200, 'Bed availability report', $data ?: []);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelReport/students?session_id=&hostel_id=&status=
    public function students()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $filters = [
                'session_id' => $this->input->get('session_id'),
                'hostel_id' => $this->input->get('hostel_id'),
                'status' => $this->input->get('status'),
            ];

            $data = $this->HostelReportModel->studentHostelReport($branchID, $filters);
            $this->response(200, 'Student hostel report', $data ?: []);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelReport/admissionFees?session_id=&status=
    public function admissionFees()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $filters = ['session_id' => $this->input->get('session_id'), 'status' => $this->input->get('status')];

            $data = $this->HostelReportModel->feeReport($branchID, 'admission', $filters);
            $this->response(200, 'Hostel admission fee report', $data ?: []);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelReport/fees?session_id=&status=
    public function fees()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $filters = ['session_id' => $this->input->get('session_id'), 'status' => $this->input->get('status')];

            $data = $this->HostelReportModel->feeReport($branchID, 'recurring', $filters);
            $this->response(200, 'Hostel fee report', $data ?: []);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelReport/mess?session_id=&status=
    public function mess()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $filters = ['session_id' => $this->input->get('session_id'), 'status' => $this->input->get('status')];

            $data = $this->HostelReportModel->feeReport($branchID, 'mess', $filters);
            $this->response(200, 'Mess fee report', $data ?: []);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelReport/deposits?status=
    public function deposits()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $filters = ['status' => $this->input->get('status')];

            $data = $this->HostelReportModel->depositReport($branchID, $filters);
            $this->response(200, 'Security deposit report', $data ?: []);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelReport/deductions
    public function deductions()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);

            $data = $this->HostelReportModel->depositTransactionReport($branchID, 'deduction');
            $this->response(200, 'Security deposit deduction report', $data ?: []);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelReport/refunds
    public function refunds()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);

            $data = $this->HostelReportModel->depositTransactionReport($branchID, 'refund');
            $this->response(200, 'Security deposit refund report', $data ?: []);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelReport/settlements?status=
    public function settlements()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $filters = ['status' => $this->input->get('status')];

            $data = $this->HostelReportModel->settlementReport($branchID, $filters);
            $this->response(200, 'Final settlement report', $data ?: []);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
