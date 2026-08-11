<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Read-only access to the derived attendance_summary table.
 */
class AttendanceSummary extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('AttendanceSummaryModel');
    }

    public function list()
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        $month = (int) ($this->input->get('month') ?: date('n'));
        $year = (int) ($this->input->get('year') ?: date('Y'));

        $items = $this->AttendanceSummaryModel->getByBranchMonth($branchID, $month, $year);

        $this->response(200, 'Attendance summary fetched successfully.', ['items' => $items], []);
    }

    public function byStaff(string $staffId)
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
        $staffID = $jwtData['role'] === 'school' ? '' : $jwtData['ID'];
        $staffId = (int) $staffId;

        if ($staffID !== '' && (int) $staffID !== $staffId) {
            $this->response(403, 'You may only view your own attendance summary.', null, [['field' => 'staff_id', 'message' => 'Ownership mismatch.']]);

            return;
        }

        $month = (int) ($this->input->get('month') ?: date('n'));
        $year = (int) ($this->input->get('year') ?: date('Y'));

        $summary = $this->AttendanceSummaryModel->getByStaffMonth($branchID, $staffId, $month, $year);

        if ($summary === null) {
            $this->response(404, 'No summary found for this staff/month.', null, [['field' => null, 'message' => 'Not found.']]);

            return;
        }

        $this->response(200, 'Attendance summary fetched successfully.', $summary, []);
    }

    public function monthly()
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        $month = (int) ($this->input->get('month') ?: date('n'));
        $year = (int) ($this->input->get('year') ?: date('Y'));

        if ($month < 1 || $month > 12) {
            $this->response(422, 'Validation failed.', null, [['field' => 'month', 'message' => 'month must be between 1 and 12.']]);

            return;
        }

        $items = $this->AttendanceSummaryModel->getByBranchMonth($branchID, $month, $year);

        $this->response(200, 'Monthly attendance summary fetched successfully.', [
            'month' => $month,
            'year'  => $year,
            'items' => $items
        ], []);
    }
}
