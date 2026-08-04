<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Read-only attendance reports (daily/monthly/staff/payroll). payroll()
 * consumes the existing AttendaceModel::getAttendenceReporforPayroll()
 * and layers attendance_penalties + staff_leave_balance on top, per the
 * "payroll becomes a reporting/consumption layer" goal - the existing
 * method itself is untouched.
 */
class AttendanceReport extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('AttendaceModel');
        $this->load->model('AttendanceSummaryModel');
        $this->load->model('AttendancePenaltyModel');
        $this->load->model('StaffLeaveBalanceModel');
        $this->load->model('StaffAttendanceModel');
    }

    public function daily()
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
        $date = $this->input->get('date') ?: date('Y-m-d');

        if (strtotime($date) === false) {
            $this->response(422, 'Validation failed.', null, [['field' => 'date', 'message' => 'Invalid date format.']]);

            return;
        }

        $items = $this->StaffAttendanceModel->getDailyReport($branchID, $date);

        $this->response(200, 'Daily attendance report fetched successfully.', ['date' => $date, 'items' => $items], []);
    }

    public function monthly()
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        [$month, $year, $errors] = $this->readMonthYear();
        if ($errors !== []) {
            $this->response(422, 'Validation failed.', null, $errors);

            return;
        }

        $items = $this->AttendanceSummaryModel->getByBranchMonth($branchID, $month, $year);

        $this->response(200, 'Monthly attendance report fetched successfully.', [
            'month' => $month,
            'year'  => $year,
            'items' => $items
        ], []);
    }

    public function staff(string $staffId)
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
        $staffId = (int) $staffId;

        [$month, $year, $errors] = $this->readMonthYear();
        if ($errors !== []) {
            $this->response(422, 'Validation failed.', null, $errors);

            return;
        }

        $summary = $this->AttendanceSummaryModel->getByStaffMonth($branchID, $staffId, $month, $year);
        $penalties = $this->AttendancePenaltyModel->getByStaffMonth($branchID, $staffId, $month, $year);

        $this->response(200, 'Staff attendance report fetched successfully.', [
            'summary'   => $summary,
            'penalties' => $penalties
        ], []);
    }

    public function payroll()
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
        $staffId = (int) $this->input->get('staff_id');
        $sessionId = (int) $this->input->get('session_id');

        [$month, $year, $errors] = $this->readMonthYear();
        if ($staffId < 1) {
            $errors[] = ['field' => 'staff_id', 'message' => 'staff_id is required.'];
        }
        if ($sessionId < 1) {
            $errors[] = ['field' => 'session_id', 'message' => 'session_id is required.'];
        }
        if ($errors !== []) {
            $this->response(422, 'Validation failed.', null, $errors);

            return;
        }

        $attendance = $this->AttendaceModel->getAttendenceReporforPayroll($staffId, $branchID, $month, $year, $sessionId);
        $penalties = $this->AttendancePenaltyModel->getByStaffMonth($branchID, $staffId, $month, $year);
        $balances = $this->StaffLeaveBalanceModel->getBalancesForStaff($branchID, $staffId, $year);

        $totalPenaltyDays = array_sum(array_column($penalties, 'deduction_days'));

        $this->response(200, 'Payroll attendance report fetched successfully.', [
            'attendance'         => $attendance,
            'penalties'          => $penalties,
            'total_penalty_days' => $totalPenaltyDays,
            'leave_balances'     => $balances
        ], []);
    }

    /**
     * @return array{0:int,1:int,2:array<int,array<string,string>>}
     */
    private function readMonthYear(): array
    {
        $month = (int) ($this->input->get('month') ?: date('n'));
        $year = (int) ($this->input->get('year') ?: date('Y'));
        $errors = [];

        if ($month < 1 || $month > 12) {
            $errors[] = ['field' => 'month', 'message' => 'month must be between 1 and 12.'];
        }
        if ($year < 2000) {
            $errors[] = ['field' => 'year', 'message' => 'A valid year is required.'];
        }

        return [$month, $year, $errors];
    }
}
