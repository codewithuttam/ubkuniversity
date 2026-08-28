<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelAttendance extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('HostelAttendanceModel');
        $this->load->library('HostelAttendanceService');
        $this->load->helper('hostel_helper');
    }

    // POST /api/hostel/HostelAttendance/mark
    public function mark()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelattendanceservice->markAttendance($branchID, $user['id'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelAttendance/list?page=1&per_page=10&student_id=&room_id=&attendance_date=&status=
    public function list()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $page = (int) ($this->input->get('page') ?: 1);
            $perPage = (int) ($this->input->get('per_page') ?: 10);
            $filters = [
                'student_id' => $this->input->get('student_id'),
                'room_id' => $this->input->get('room_id'),
                'attendance_date' => $this->input->get('attendance_date'),
                'status' => $this->input->get('status'),
            ];

            $totalRows = $this->HostelAttendanceModel->countSearch($branchID, $filters);
            $totalPages = $totalRows > $perPage ? (int) ceil($totalRows / $perPage) : 1;
            if ($totalRows === 0) {
                $this->response(200, NO_DATA_FOUND, []);
            }
            if ($page <= 0 || $page > $totalPages) {
                $this->response(400, INVALID_PAGE_NUMBER, []);
            }
            $offset = ($page - 1) * $perPage;
            $data = $this->HostelAttendanceModel->search($branchID, $filters, $offset, $perPage);
            $this->response(200, 'Attendance list', [
                'data' => $data,
                'pagination' => ['current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows],
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
