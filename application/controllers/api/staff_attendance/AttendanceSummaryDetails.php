<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Read-only drill-down behind the monthly attendance report counts
 * (Absent / Penalty Days). Data is written by AttendanceService during
 * POST /attendance/report/monthly/generate and /attendance/rebuild-summary;
 * these endpoints never recompute anything.
 */
class AttendanceSummaryDetails extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('AttendanceSummaryModel');
        $this->load->model('AttendanceSummaryDetailModel');
    }

    /**
     * GET attendance-summary/staff/{id}/absent-details?month=&year=
     */
    public function absent(string $staffId)
    {
        $context = $this->resolveContext((int) $staffId);
        if ($context === null) {
            return;
        }

        [$summary, $details] = $context;

        $this->response(200, 'Absent details fetched successfully.', [
            'staff'       => $this->staffInfo($summary),
            'month'       => (int) $summary['attendance_month'],
            'year'        => (int) $summary['attendance_year'],
            'absent_days' => (float) $summary['absent_days'],
            'items'       => $details['absent_details']
        ], []);
    }

    /**
     * GET attendance-summary/staff/{id}/penalty-details?month=&year=
     */
    public function penalty(string $staffId)
    {
        $context = $this->resolveContext((int) $staffId);
        if ($context === null) {
            return;
        }

        [$summary, $details] = $context;

        $this->response(200, 'Penalty details fetched successfully.', [
            'staff'              => $this->staffInfo($summary),
            'month'              => (int) $summary['attendance_month'],
            'year'               => (int) $summary['attendance_year'],
            'penalty_days'       => (float) $summary['penalty_days'],
            'late_count'         => (int) $summary['late_count'],
            'halfday_count'      => (int) $summary['halfday_count'],
            'early_leave_count'  => (int) $summary['early_leave_count'],
            'rules'              => $details['penalty_details']['rules'] ?? []
        ], []);
    }

    /**
     * Validates input/ownership and loads the summary + details rows.
     * Sends the error response itself and returns null on failure.
     *
     * @return array{0:array<string,mixed>,1:array<string,mixed>}|null
     */
    private function resolveContext(int $staffId): ?array
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
        $staffID = $jwtData['role'] === 'school' ? '' : $jwtData['ID'];

        if ($staffID !== '' && (int) $staffID !== $staffId) {
            $this->response(403, 'You may only view your own attendance details.', null, [['field' => 'staff_id', 'message' => 'Ownership mismatch.']]);

            return null;
        }

        $month = (int) ($this->input->get('month') ?: date('n'));
        $year = (int) ($this->input->get('year') ?: date('Y'));

        if ($month < 1 || $month > 12) {
            $this->response(422, 'Validation failed.', null, [['field' => 'month', 'message' => 'month must be between 1 and 12.']]);

            return null;
        }

        $summary = $this->AttendanceSummaryModel->getByStaffMonth($branchID, $staffId, $month, $year);
        $details = $this->AttendanceSummaryDetailModel->isAvailable()
            ? $this->AttendanceSummaryDetailModel->getByStaffMonth($branchID, $staffId, $month, $year)
            : null;

        if ($summary === null || $details === null) {
            $this->response(404, 'No attendance details found for this staff/month. Generate the monthly report first.', null, [['field' => null, 'message' => 'Not found.']]);

            return null;
        }

        return [$summary, $details];
    }

    /**
     * @param array<string,mixed> $summary
     * @return array<string,mixed>
     */
    private function staffInfo(array $summary): array
    {
        return [
            'staff_id'    => (int) $summary['staff_id'],
            'employee_id' => $summary['employee_id'],
            'staff_name'  => $summary['staff_name'],
            'designation' => $summary['designation']
        ];
    }
}
