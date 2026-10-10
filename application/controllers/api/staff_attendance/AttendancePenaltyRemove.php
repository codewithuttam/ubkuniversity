<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Admin removal of individual late / half day / early leave penalty dates
 * (e.g. one "2 half day => 1 day" group from the penalty-details popup).
 * The removal is stored in attendance_penalty_waivers and applied by
 * AttendanceService::calculatePenalties() on every later rebuild, so the
 * monthly report and payroll both see the reduced deduction.
 */
class AttendancePenaltyRemove extends MY_Controller
{
    /** rule_type => attendance_summary_details column holding its dates */
    private const RULE_DETAIL_COLUMNS = [
        'late'        => 'late_details',
        'half_day'    => 'half_day_details',
        'early_leave' => 'early_leave_details'
    ];

    public function __construct()
    {
        parent::__construct();
        $this->load->library('AttendanceService');
        $this->load->model('AttendanceSummaryModel');
        $this->load->model('AttendanceSummaryDetailModel');
        $this->load->model('AttendancePenaltyWaiverModel');
    }

    /**
     * POST attendance-summary/staff/{id}/penalty-remove
     * Body: {month, year, rule_type, dates: ["Y-m-d", ...], remarks?}
     */
    public function remove(string $staffId)
    {
        $params = $this->validateRequest('POST');
        $jwtData = $this->requireJwtData();

        if ($jwtData['role'] !== 'school') {
            $this->response(403, 'Only a branch administrator can remove penalties.', null, [['field' => null, 'message' => 'Forbidden.']]);

            return;
        }

        $branchID = (int) $jwtData['ID'];
        $staffID = (int) $staffId;

        $errors = $this->validateParams($params);
        if ($errors !== []) {
            $this->response(422, 'Validation failed.', null, $errors);

            return;
        }

        if (!$this->AttendancePenaltyWaiverModel->isAvailable() || !$this->AttendanceSummaryDetailModel->isAvailable()) {
            $this->response(500, 'Penalty removal is not set up for this school. Run database/attendance_penalty_waivers_migration.sql.', null, [['field' => null, 'message' => 'Missing table.']]);

            return;
        }

        $month = (int) $params['month'];
        $year = (int) $params['year'];
        $ruleType = (string) $params['rule_type'];
        $dates = array_values(array_unique(array_map('strval', $params['dates'])));

        if ($this->AttendanceSummaryModel->getByStaffMonth($branchID, $staffID, $month, $year) === null) {
            $this->response(404, 'No attendance details found for this staff/month. Generate the monthly report first.', null, [['field' => null, 'message' => 'Not found.']]);

            return;
        }

        // Reclassify first so each date is checked against the shift version
        // in force on that date, not a stale cached classification.
        $this->attendanceservice->rebuildAttendanceSummary($staffID, $branchID, $month, $year);

        $details = $this->AttendanceSummaryDetailModel->getByStaffMonth($branchID, $staffID, $month, $year);
        $entriesByDate = array_column($details[self::RULE_DETAIL_COLUMNS[$ruleType]] ?? [], null, 'date');
        $existing = $this->AttendancePenaltyWaiverModel->getByStaffMonth($branchID, $staffID, $month, $year)[$ruleType] ?? [];

        $rows = [];
        $errors = [];
        foreach ($dates as $date) {
            if (!isset($entriesByDate[$date])) {
                $errors[] = ['field' => 'dates', 'message' => sprintf('%s has no %s penalty for this staff.', $date, str_replace('_', ' ', $ruleType))];
                continue;
            }
            if (isset($existing[$date])) {
                $errors[] = ['field' => 'dates', 'message' => sprintf('%s penalty is already removed.', $date)];
                continue;
            }

            $rows[] = [
                'fk_branchID'      => $branchID,
                'staff_id'         => $staffID,
                'attendance_month' => $month,
                'attendance_year'  => $year,
                'rule_type'        => $ruleType,
                'attendance_date'  => $date,
                'day_snapshot'     => json_encode($entriesByDate[$date]),
                'remarks'          => isset($params['remarks']) ? mb_substr(trim((string) $params['remarks']), 0, 255) : null,
                'removed_by'       => (int) $jwtData['ID'],
                'removed_by_role'  => $jwtData['role']
            ];
        }

        if ($errors !== []) {
            $this->response(422, 'Validation failed.', null, $errors);

            return;
        }

        if (!$this->AttendancePenaltyWaiverModel->insertMany($rows)) {
            $this->response(500, 'Could not remove the penalty. Please try again.', null, [['field' => null, 'message' => 'Database error.']]);

            return;
        }

        $this->attendanceservice->calculatePenalties($staffID, $branchID, $month, $year);

        $summary = $this->AttendanceSummaryModel->getByStaffMonth($branchID, $staffID, $month, $year);
        $details = $this->AttendanceSummaryDetailModel->getByStaffMonth($branchID, $staffID, $month, $year);

        $this->response(200, 'Penalty removed successfully.', [
            'staff'             => [
                'staff_id'    => (int) $summary['staff_id'],
                'employee_id' => $summary['employee_id'],
                'staff_name'  => $summary['staff_name'],
                'designation' => $summary['designation']
            ],
            'month'             => $month,
            'year'              => $year,
            'removed_dates'     => array_column($rows, 'attendance_date'),
            'penalty_days'      => (float) $summary['penalty_days'],
            'late_count'        => (int) $summary['late_count'],
            'halfday_count'     => (int) $summary['halfday_count'],
            'early_leave_count' => (int) $summary['early_leave_count'],
            'rules'             => $details['penalty_details']['rules'] ?? []
        ], []);
    }

    /**
     * @param array<string,mixed> $params
     * @return array<int,array<string,string|null>>
     */
    private function validateParams(array $params): array
    {
        $errors = [];

        if (empty($params['month']) || (int) $params['month'] < 1 || (int) $params['month'] > 12) {
            $errors[] = ['field' => 'month', 'message' => 'month must be between 1 and 12.'];
        }
        if (empty($params['year']) || (int) $params['year'] < 2000) {
            $errors[] = ['field' => 'year', 'message' => 'year is required.'];
        }
        if (!isset($params['rule_type']) || !isset(self::RULE_DETAIL_COLUMNS[$params['rule_type']])) {
            $errors[] = ['field' => 'rule_type', 'message' => 'rule_type must be one of: late, half_day, early_leave.'];
        }
        if (empty($params['dates']) || !is_array($params['dates'])) {
            $errors[] = ['field' => 'dates', 'message' => 'dates must be a non-empty array of Y-m-d dates.'];

            return $errors;
        }
        if ($errors !== []) {
            return $errors;
        }

        $prefix = sprintf('%04d-%02d-', (int) $params['year'], (int) $params['month']);
        foreach ($params['dates'] as $date) {
            $parsed = is_string($date) ? DateTime::createFromFormat('!Y-m-d', $date) : false;
            if ($parsed === false || $parsed->format('Y-m-d') !== $date || strpos($date, $prefix) !== 0) {
                $errors[] = ['field' => 'dates', 'message' => sprintf('%s is not a valid date in %s.', is_scalar($date) ? (string) $date : 'value', rtrim($prefix, '-'))];
            }
        }

        return $errors;
    }
}
