<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Attendance business logic: classification, penalty calculation, and
 * summary recomputation. staff_attendance stays the single source of
 * truth; attendance_summary/attendance_penalties are always fully
 * derivable from it via rebuildAttendanceSummary().
 *
 * Mirrors the AccountingService.php pattern used elsewhere in this
 * codebase (plain class pulled via get_instance(), not a CI_Model).
 */
class AttendanceService
{
    /** @var CI_Controller */
    protected $ci;

    private const TYPE_PRESENT = 'Present';
    private const TYPE_LATE = 'Late';
    private const TYPE_ABSENT = 'Absent';
    private const TYPE_HOLIDAY = 'Holiday';
    private const TYPE_HALF_DAY = 'Half Day';
    private const TYPE_EARLY_LEAVE = 'Early Leave';

    /** attendance_summary columns written by a rebuild (penalty_days is owned by calculatePenalties()) */
    private const SUMMARY_COLUMNS = [
        'present_days', 'absent_days', 'paid_leave_days', 'unpaid_leave_days',
        'late_count', 'halfday_count', 'early_leave_count'
    ];

    /** @var array<string,int|null> attendence_type.type => id, resolved lazily */
    private array $typeIdCache = [];

    /** @var array<string,bool> "branchId:leaveTypeId" => is_paid, resolved lazily */
    private array $leavePaidCache = [];

    /**
     * Day-level lists gathered by the last computeMonthlyAttendance() run,
     * persisted to attendance_summary_details by rebuildSummaryBreakdown().
     * Kept out of the method's return value so its callers are unaffected.
     *
     * @var array<string,array<int,array<string,mixed>>>
     */
    private array $lastDayDetails = [];

    /** attendance_penalties.rule_type => attendance_summary_details column */
    private const PENALTY_DETAIL_COLUMNS = [
        'late'        => 'late_details',
        'half_day'    => 'half_day_details',
        'early_leave' => 'early_leave_details'
    ];

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('StaffModel');
        $this->ci->load->model('AttendaceModel');
        $this->ci->load->model('AttendanceRulePenaltyModel');
        $this->ci->load->model('AttendanceSummaryModel');
        $this->ci->load->model('AttendancePenaltyModel');
        $this->ci->load->model('AttendanceSummaryDetailModel');
        $this->ci->load->model('HolidayRoleModel');
        $this->ci->load->model('ShiftVersionModel');
        $this->ci->load->model('StaffShiftHistoryModel');
        $this->ci->load->model('AttendancePenaltyWaiverModel');
        $this->ci->load->helper('shift_helper');
    }

    /**
     * Typed accessor for the CI query builder - CI_Controller doesn't
     * declare $db with a type, so a plain (non-CI_Model) class has no
     * other way to get IDE/static-analysis support for it.
     *
     * @return CI_DB_query_builder|CI_DB_driver|CI_DB_mysqli_driver
     */
    private function db()
    {
        return $this->ci->db;
    }

    /**
     * Classify + persist one staff/date, then refresh that month's summary
     * and penalties. Never creates or overwrites intime/outtime - those
     * belong to whatever inserted the raw staff_attendance row (biometric
     * device, manual entry endpoint, etc). Only the derived
     * staff_attendance_type_id/status fields are touched.
     *
     * @return array<string,mixed>
     */
    public function processAttendance(int $staffId, int $branchId, string $date): array
    {
        $staff = $this->db()
            ->select('id, fk_roleid')
            ->from('staff')
            ->where('id', $staffId)
            ->where('fk_branchID', $branchId)
            ->get()
            ->row_array();

        if (!$staff) {
            throw new InvalidArgumentException('Staff not found for this branch.');
        }

        $classification = $this->calculateAttendanceStatus($staffId, $branchId, $date);

        $existingAttendance = $this->findAttendanceRow($staffId, $branchId, $date);

        if ($existingAttendance !== null && $classification['attendance_type_id'] !== null) {
            $this->db()->where('id', $existingAttendance['id']);
            $this->db()->update('staff_attendance', [
                'staff_attendance_type_id' => $classification['attendance_type_id'],
                'shift_version_id'         => $classification['shift_version_id'] ?? null
            ]);
        }

        [$month, $year] = $this->monthYearFromDate($date);
        $this->updateAttendanceSummary($staffId, $branchId, $date);
        $penalties = $this->calculatePenalties($staffId, $branchId, $month, $year);

        return [
            'staff_id'   => $staffId,
            'branch_id'  => $branchId,
            'date'       => $date,
            'source'     => $classification['source'],
            'status'     => $classification['status_label'],
            'punched'    => $classification['punched'],
            'penalties'  => $penalties
        ];
    }

    /**
     * Pure classification for one staff/date. Priority: Applicable
     * Holiday > Weekly Off > Approved Leave > Biometric Attendance > Absent.
     * A punch on a holiday/weekoff day is never discarded - it's reported
     * as "*_worked" but still resolves to the punch-based type for the
     * summary, since attendance_summary has no holiday/weekoff bucket.
     *
     * @return array<string,mixed>
     */
    public function calculateAttendanceStatus(int $staffId, int $branchId, string $date): array
    {
        $attendanceRow = $this->findAttendanceRow($staffId, $branchId, $date);
        $punched = $attendanceRow !== null && !empty($attendanceRow['intime']);

        $sessionId = $this->resolveActiveSessionId($branchId);
        $holiday = $sessionId !== null
            ? $this->ci->StaffModel->holiday_date_check($branchId, $date, $sessionId)
            : false;

        if ($holiday && !$this->isHolidayApplicableToStaff($holiday[0], $this->staffRole($staffId, $branchId))) {
            $holiday = false;
        }

        if ($holiday && !$punched) {
            return [
                'source'             => 'holiday',
                'attendance_type_id' => $this->resolveAttendanceTypeId(self::TYPE_HOLIDAY),
                'status_label'       => 'Holiday',
                'punched'            => false,
                'holiday_name'       => $holiday[0]['holiday_title'] ?? null
            ];
        }

        $isWeekOff = weekdaysoff($date, $branchId);

        if ($isWeekOff && !$punched) {
            return [
                'source'             => 'weekoff',
                'attendance_type_id' => null,
                'status_label'       => 'Week Off',
                'punched'            => false
            ];
        }

        $leave = $this->ci->StaffModel->leave_date_check($branchId, $staffId, $date);
        if ($leave && !$punched) {
            $leaveTypeId = (int) $leave[0]['leave_type_id'];
            $leaveTypeData = $this->ci->StaffModel->leave_typedata($leaveTypeId);

            return [
                'source'              => 'leave',
                'attendance_type_id'  => null,
                'status_label'        => 'Leave',
                'punched'             => false,
                'leave_type_id'       => $leaveTypeId,
                'leave_type_name'     => $leaveTypeData ? $leaveTypeData[0]['type'] : null
            ];
        }

        if ($punched) {
            $rule = $this->resolveRule($staffId, $branchId, $date);
            $statusLabel = $this->classifyPunch($attendanceRow['intime'], $attendanceRow['outtime'], $rule);

            $source = 'attendance';
            if ($holiday) {
                $source = 'holiday_worked';
            } elseif ($isWeekOff) {
                $source = 'weekoff_worked';
            }

            return [
                'source'             => $source,
                'attendance_type_id' => $this->resolveAttendanceTypeId($statusLabel),
                'status_label'       => $statusLabel,
                'punched'            => true,
                'shift_version_id'   => $rule['shift_version_id'] ?? null
            ];
        }

        if (strtotime($date) >= strtotime(date('Y-m-d'))) {
            return [
                'source'             => 'future',
                'attendance_type_id' => null,
                'status_label'       => 'No Record',
                'punched'            => false
            ];
        }

        return [
            'source'             => 'absent',
            'attendance_type_id' => $this->resolveAttendanceTypeId(self::TYPE_ABSENT),
            'status_label'       => self::TYPE_ABSENT,
            'punched'            => false
        ];
    }

    /**
     * Full recompute of one staff/month from staff_attendance +
     * staff_leave_request + holidays + weekly-off config. Never touches
     * other staff or other months.
     */
    public function rebuildAttendanceSummary(int $staffId, int $branchId, int $month, int $year): bool
    {
        $this->rebuildSummaryBreakdown($staffId, $branchId, $month, $year);

        return true;
    }

    /**
     * Rebuilds the summary + penalties (the exact path the monthly report
     * generator runs) and returns the full day breakdown with penalty_days.
     * Payroll calls this instead of trusting the cached row, which goes
     * stale as days elapse or punches arrive without a /process call.
     *
     * @return array<string,mixed> computeMonthlyAttendance() keys + penalty_days
     */
    public function refreshMonthlyAttendance(int $staffId, int $branchId, int $month, int $year): array
    {
        $breakdown = $this->rebuildSummaryBreakdown($staffId, $branchId, $month, $year);
        $penalties = $this->calculatePenalties($staffId, $branchId, $month, $year);
        $breakdown['penalty_days'] = (float) array_sum(array_column($penalties, 'deduction_days'));

        return $breakdown;
    }

    /**
     * Pure day-by-day classification of one staff/month - the single
     * attendance calculation behind both the monthly report (via
     * attendance_summary) and payroll. Priority per day: outside
     * employment > Punch > Applicable Holiday > Weekly Off > Approved
     * Leave > Absent (past) / Pending (today or later).
     *
     * Identities: calendar_days = not_employed_days + weekoff_days +
     * holiday_days + working_days, and working_days = present_days +
     * absent_days + paid_leave_days + unpaid_leave_days + pending_days.
     * A half day is one present day; its shortfall is charged only
     * through the half_day penalty rule, never as absent.
     *
     * @return array<string,mixed>
     */
    public function computeMonthlyAttendance(int $staffId, int $branchId, int $month, int $year): array
    {
        $startDate = sprintf('%04d-%02d-01', $year, $month);
        $endDate = date('Y-m-t', strtotime($startDate));
        $daysInMonth = (int) date('t', strtotime($startDate));
        $today = date('Y-m-d');

        $attendanceByDate = [];
        $attendanceQuery = $this->db()
            ->select('date, staff_attendance_type_id, intime, outtime')
            ->from('staff_attendance')
            ->where('fk_branchID', $branchId)
            ->where('staff_id', $staffId)
            ->where('date >=', $startDate)
            ->where('date <=', $endDate)
            ->order_by('id', 'ASC')
            ->get();
        foreach ($attendanceQuery->result_array() as $row) {
            $attendanceByDate[$row['date']] = $row;
        }

        $leaveByDate = [];
        $leaveQuery = $this->db()
            ->select('leave_from, leave_to, leave_type_id')
            ->from('staff_leave_request')
            ->where('fk_branchID', $branchId)
            ->where('staff_id', $staffId)
            ->where('status', 'approved')
            ->where('leave_from <=', $endDate)
            ->where('leave_to >=', $startDate)
            ->get();
        foreach ($leaveQuery->result_array() as $leave) {
            $this->expandDateRange($leave['leave_from'], $leave['leave_to'], $startDate, $endDate, function ($d) use (&$leaveByDate, $leave) {
                $leaveByDate[$d] = $leave['leave_type_id'];
            });
        }

        // Matched by date, not the active session: a month from the previous
        // academic year (generated after rollover) must still see its holidays.
        $holidayRows = $this->db()
            ->select('id, start_date, end_date')
            ->from('holidays')
            ->where('created_by', $branchId)
            ->where('start_date <=', $endDate)
            ->where('end_date >=', $startDate)
            ->get()
            ->result_array();

        $staff = $this->db()
            ->select('fk_roleid, date_of_joining, date_of_leaving')
            ->from('staff')
            ->where('id', $staffId)
            ->where('fk_branchID', $branchId)
            ->get()
            ->row_array() ?: [];

        // Same role scoping calculateAttendanceStatus() applies, so the
        // monthly summary and the daily report agree on holidays.
        $roleId = (int) ($staff['fk_roleid'] ?? 0);
        $holidaysByDate = [];
        foreach ($holidayRows as $holiday) {
            if (!$this->isHolidayApplicableToStaff($holiday, $roleId)) {
                continue;
            }
            $this->expandDateRange($holiday['start_date'], $holiday['end_date'], $startDate, $endDate, function ($d) use (&$holidaysByDate) {
                $holidaysByDate[$d] = true;
            });
        }

        [$employedFrom, $employedTo] = $this->employmentWindow($staff);
        $weekOffDays = $this->weekOffDayNames($branchId);

        $counts = [
            'present_days'      => 0.0,
            'absent_days'       => 0.0,
            'paid_leave_days'   => 0.0,
            'unpaid_leave_days' => 0.0,
            'late_count'        => 0,
            'halfday_count'     => 0,
            'early_leave_count' => 0
        ];
        $days = [
            'not_employed_days' => 0,
            'weekoff_days'      => 0,
            'holiday_days'      => 0,
            'pending_days'      => 0
        ];
        $details = [
            'absent_details'      => [],
            'late_details'        => [],
            'half_day_details'    => [],
            'early_leave_details' => [],
            'leave_details'       => []
        ];

        for ($day = 1; $day <= $daysInMonth; $day++) {
            $currentDate = sprintf('%04d-%02d-%02d', $year, $month, $day);
            $attendance = $attendanceByDate[$currentDate] ?? null;
            $punched = $attendance !== null && !empty($attendance['intime']);

            if (($employedFrom !== null && $currentDate < $employedFrom) || ($employedTo !== null && $currentDate > $employedTo)) {
                $days['not_employed_days']++;
                continue;
            }

            // Holiday / week-off win over leave, so a leave range spanning
            // them (e.g. Fri-Mon) never charges those paid days as leave.
            if (isset($holidaysByDate[$currentDate]) && !$punched) {
                $days['holiday_days']++;
                continue;
            }

            if (!$punched && in_array(date('l', strtotime($currentDate)), $weekOffDays, true)) {
                $days['weekoff_days']++;
                continue;
            }

            if (isset($leaveByDate[$currentDate]) && !$punched) {
                $isPaid = $this->isLeaveTypePaid($branchId, (int) $leaveByDate[$currentDate]);
                if ($isPaid) {
                    $counts['paid_leave_days']++;
                } else {
                    $counts['unpaid_leave_days']++;
                }
                $details['leave_details'][] = $this->dayEntry($currentDate) + [
                    'leave_type_id' => (int) $leaveByDate[$currentDate],
                    'is_paid'       => $isPaid
                ];
                continue;
            }

            if ($punched) {
                $rule = $this->resolveRule($staffId, $branchId, $currentDate);
                $label = $this->classifyPunch($attendance['intime'], $attendance['outtime'], $rule);
                $counts['present_days']++;
                if ($label === self::TYPE_LATE) {
                    $counts['late_count']++;
                } elseif ($label === self::TYPE_HALF_DAY) {
                    $counts['halfday_count']++;
                } elseif ($label === self::TYPE_EARLY_LEAVE) {
                    $counts['early_leave_count']++;
                }
                $this->addPunchDetail($details, $label, $currentDate, $attendance, $rule);
                continue;
            }

            // Today/future is not yet absent (matches calculateAttendanceStatus()'s
            // "No Record"), but it is still a scheduled working day.
            if ($currentDate < $today) {
                $counts['absent_days']++;
                $details['absent_details'][] = $this->dayEntry($currentDate);
            } else {
                $days['pending_days']++;
            }
        }

        $days['calendar_days'] = $daysInMonth;
        $days['working_days'] = $daysInMonth - $days['not_employed_days'] - $days['weekoff_days'] - $days['holiday_days'];

        $this->lastDayDetails = $details;

        return $counts + $days;
    }

    /**
     * @return array<string,mixed> computeMonthlyAttendance() output
     */
    private function rebuildSummaryBreakdown(int $staffId, int $branchId, int $month, int $year): array
    {
        $breakdown = $this->computeMonthlyAttendance($staffId, $branchId, $month, $year);

        $this->ci->AttendanceSummaryModel->upsertSummary(
            $branchId,
            $staffId,
            $month,
            $year,
            array_intersect_key($breakdown, array_flip(self::SUMMARY_COLUMNS))
        );

        if ($this->summaryDetailsAvailable()) {
            $this->ci->AttendanceSummaryDetailModel->upsertDetails($branchId, $staffId, $month, $year, $this->lastDayDetails);
        }

        return $breakdown;
    }

    /**
     * Inclusive [first, last] employed date; null means unbounded. The
     * staff table stores "not set" as 0000-00-00.
     *
     * @param array<string,mixed> $staff
     * @return array{0:?string,1:?string}
     */
    private function employmentWindow(array $staff): array
    {
        $normalize = static function ($date): ?string {
            return (empty($date) || strpos((string) $date, '0000-00-00') === 0) ? null : substr((string) $date, 0, 10);
        };

        return [$normalize($staff['date_of_joining'] ?? null), $normalize($staff['date_of_leaving'] ?? null)];
    }

    private function updateAttendanceSummary(int $staffId, int $branchId, string $date): bool
    {
        [$month, $year] = $this->monthYearFromDate($date);

        return $this->rebuildAttendanceSummary($staffId, $branchId, $month, $year);
    }

    /**
     * Sums every active rule's block deduction for each rule_type:
     * FLOOR(staff_occurrence_count / rule.occurrence_count) * rule.deduction_days.
     * E.g. a Half Day rule of "2 occurrences => 1 day" against 26 actual
     * half days deducts FLOOR(26/2)*1 = 13 days, not a flat 1 day. If more
     * than one active rule is configured for the same rule_type, each
     * one's block deduction is added in (summed, not "highest wins").
     * Stale rows (occurrence dropped to 0, or no active rule matches) are
     * removed so a rebuild always converges to the current truth.
     * Dates an admin removed (attendance_penalty_waivers) are excluded from
     * staff_occurrence_count before the blocks are formed.
     *
     * @return array<int,array<string,mixed>>
     */
    public function calculatePenalties(int $staffId, int $branchId, int $month, int $year): array
    {
        $summary = $this->ci->AttendanceSummaryModel->getByStaffMonth($branchId, $staffId, $month, $year);

        if ($summary === null) {
            return [];
        }

        $occurrences = [
            'late'        => (int) $summary['late_count'],
            'half_day'    => (int) $summary['halfday_count'],
            'early_leave' => (int) $summary['early_leave_count']
        ];

        $results = [];
        $totalDeduction = 0.0;
        $penaltyDetails = [];
        $storedDetails = $this->summaryDetailsAvailable()
            ? $this->ci->AttendanceSummaryDetailModel->getByStaffMonth($branchId, $staffId, $month, $year)
            : null;
        $waivers = $this->penaltyWaiversAvailable()
            ? $this->ci->AttendancePenaltyWaiverModel->getByStaffMonth($branchId, $staffId, $month, $year)
            : [];

        foreach ($occurrences as $ruleType => $count) {
            $allDates = $storedDetails[self::PENALTY_DETAIL_COLUMNS[$ruleType]] ?? [];
            $appliedRules = [];

            if ($count === 0) {
                $this->ci->AttendancePenaltyModel->deletePenalty($branchId, $staffId, $month, $year, $ruleType);
                continue;
            }

            // Admin-removed dates drop out of the count and the blocks. Matched
            // against the current classification, so a waiver only applies
            // while that date is still this rule type.
            [$dates, $waivedDates] = $this->splitWaivedDates($allDates, $waivers[$ruleType] ?? []);
            $penalizedCount = max(0, $count - count($waivedDates));

            $rules = $this->ci->AttendanceRulePenaltyModel->getRulesByBranch($branchId, $ruleType);
            $deduction = 0.0;

            foreach ($rules as $rule) {
                if (($rule['period_type'] ?? 'monthly') !== 'monthly') {
                    continue;
                }

                $occurrenceThreshold = (int) $rule['occurrence_count'];

                if ($occurrenceThreshold < 1) {
                    continue;
                }

                $blocks = (int) floor($penalizedCount / $occurrenceThreshold);
                $deduction += $blocks * (float) $rule['deduction_days'];
                $appliedRules[] = $this->penaltyRuleDetail($rule, $blocks, $dates);
            }

            // Kept even when no deduction applies, so the drill-down still
            // lists every late/half-day/early-leave mark and the rule it
            // has not yet reached.
            $penaltyDetails[] = [
                'rule_type'        => $ruleType,
                'rule_label'       => ucwords(str_replace('_', ' ', $ruleType)),
                'occurrence_count' => $count,
                'deduction_days'   => max(0.0, $deduction),
                'applied_rules'    => $appliedRules,
                'dates'            => $allDates,
                'waived_count'     => count($waivedDates),
                'waived_dates'     => $waivedDates
            ];

            if ($deduction <= 0.0) {
                $this->ci->AttendancePenaltyModel->deletePenalty($branchId, $staffId, $month, $year, $ruleType);
                continue;
            }

            $totalDeduction += $deduction;

            $this->ci->AttendancePenaltyModel->upsertPenalty($branchId, $staffId, $month, $year, $ruleType, [
                'occurrence_count' => $penalizedCount,
                'deduction_days'   => $deduction,
                'remarks'          => $waivedDates === []
                    ? sprintf('%d occurrence(s) of %s', $count, $ruleType)
                    : sprintf('%d occurrence(s) of %s, %d removed by admin', $count, $ruleType, count($waivedDates))
            ]);

            $results[] = [
                'rule_type'        => $ruleType,
                'occurrence_count' => $count,
                'deduction_days'   => $deduction
            ];
        }

        $this->db()->where('fk_branchID', $branchId);
        $this->db()->where('staff_id', $staffId);
        $this->db()->where('attendance_month', $month);
        $this->db()->where('attendance_year', $year);
        $this->db()->update('attendance_summary', ['penalty_days' => $totalDeduction]);

        if ($storedDetails !== null) {
            $this->ci->AttendanceSummaryDetailModel->upsertDetails($branchId, $staffId, $month, $year, [
                'penalty_details' => [
                    'total_penalty_days' => $totalDeduction,
                    'rules'              => $penaltyDetails
                ]
            ]);
        }

        return $results;
    }

    // ------------------------------------------------------------------
    // Internal helpers
    // ------------------------------------------------------------------

    /**
     * Detail drill-down is optional: skipped when the tenant database
     * hasn't had attendance_summary_details_migration.sql applied (or the
     * model is replaced by a stub), so summary/penalty rebuilds never fail
     * because of it.
     */
    private function summaryDetailsAvailable(): bool
    {
        $model = $this->ci->AttendanceSummaryDetailModel ?? null;

        return $model !== null && method_exists($model, 'isAvailable') && $model->isAvailable();
    }

    /**
     * Same optional-table guard as summaryDetailsAvailable(): without the
     * attendance_penalty_waivers migration penalties calculate as before.
     */
    private function penaltyWaiversAvailable(): bool
    {
        $model = $this->ci->AttendancePenaltyWaiverModel ?? null;

        return $model !== null && method_exists($model, 'isAvailable') && $model->isAvailable();
    }

    /**
     * Splits one rule type's detail dates into those still penalised and
     * those an admin removed, each removed entry carrying its waiver info.
     *
     * @param array<int,array<string,mixed>> $dates detail entries ({date, day, ...})
     * @param array<string,array<string,mixed>> $waivers attendance_date => waiver row
     * @return array{0:array<int,array<string,mixed>>,1:array<int,array<string,mixed>>}
     */
    private function splitWaivedDates(array $dates, array $waivers): array
    {
        $kept = [];
        $waived = [];

        foreach ($dates as $entry) {
            $waiver = $waivers[$entry['date'] ?? ''] ?? null;

            if ($waiver === null) {
                $kept[] = $entry;
                continue;
            }

            $waived[] = $entry + [
                'waiver_id'  => (int) $waiver['id'],
                'remarks'    => $waiver['remarks'],
                'removed_by' => $waiver['removed_by'] !== null ? (int) $waiver['removed_by'] : null,
                'removed_at' => $waiver['created_at']
            ];
        }

        return [$kept, $waived];
    }

    /**
     * Records a Late / Half Day / Early Leave punch, with the shift window
     * that classified it, into the matching computeMonthlyAttendance()
     * detail list. Plain Present punches are not recorded.
     *
     * @param array<string,array<int,array<string,mixed>>> $details
     * @param array<string,mixed> $attendance staff_attendance row
     * @param array<string,mixed> $rule resolveRule() output
     */
    private function addPunchDetail(array &$details, string $label, string $date, array $attendance, array $rule): void
    {
        $windows = [
            self::TYPE_LATE        => ['late_details', ['office_start_time', 'late_from_time', 'late_to_time']],
            self::TYPE_HALF_DAY    => ['half_day_details', ['half_day_from_time']],
            self::TYPE_EARLY_LEAVE => ['early_leave_details', ['early_leave_before_time']]
        ];

        if (!isset($windows[$label])) {
            return;
        }

        [$column, $ruleKeys] = $windows[$label];

        $details[$column][] = $this->dayEntry($date) + [
            'intime'  => $attendance['intime'],
            'outtime' => $attendance['outtime']
        ] + array_intersect_key($rule, array_flip($ruleKeys));
    }

    /**
     * @return array{date:string,day:string}
     */
    private function dayEntry(string $date): array
    {
        return ['date' => $date, 'day' => date('l', strtotime($date))];
    }

    /**
     * One penalty rule's contribution, with the occurrence dates split into
     * the blocks that each triggered a deduction (e.g. a "2 half days =>
     * 1 day" rule over 26 half days gives 13 blocks of 2 dates); dates past
     * the last full block are listed as not yet penalised.
     *
     * @param array<string,mixed> $rule attendance_rule_penalties row
     * @param array<int,array<string,mixed>> $dates
     * @return array<string,mixed>
     */
    private function penaltyRuleDetail(array $rule, int $blocks, array $dates): array
    {
        $threshold = (int) $rule['occurrence_count'];
        $perBlock = (float) $rule['deduction_days'];
        $chunks = $dates !== [] ? array_chunk($dates, $threshold) : [];

        $blockDetails = [];
        for ($i = 0; $i < $blocks; $i++) {
            $blockDetails[] = [
                'block_no'       => $i + 1,
                'deduction_days' => $perBlock,
                'dates'          => array_column($chunks[$i] ?? [], 'date')
            ];
        }

        return [
            'rule_id'                 => isset($rule['id']) ? (int) $rule['id'] : null,
            'rule_description'        => sprintf('%d %s => %s day(s)', $threshold, str_replace('_', ' ', $rule['rule_type']), $perBlock),
            'period_type'             => $rule['period_type'] ?? 'monthly',
            'occurrence_threshold'    => $threshold,
            'deduction_per_threshold' => $perBlock,
            'blocks_triggered'        => $blocks,
            'deduction_days'          => $blocks * $perBlock,
            'blocks'                  => $blockDetails,
            'unpenalized_dates'       => array_column(array_slice($dates, $blocks * $threshold), 'date')
        ];
    }

    /**
     * @return array<string,mixed>|null
     */
    private function findAttendanceRow(int $staffId, int $branchId, string $date): ?array
    {
        $row = $this->db()
            ->select('id, intime, outtime, staff_attendance_type_id')
            ->from('staff_attendance')
            ->where('staff_id', $staffId)
            ->where('fk_branchID', $branchId)
            ->where('date', $date)
            ->order_by('id', 'DESC')
            ->limit(1)
            ->get()
            ->row_array();

        return $row !== [] && $row !== null ? $row : null;
    }

    /**
     * @param array<string,mixed> $rule
     */
    private function classifyPunch(string $intime, ?string $outtime, array $rule): string
    {
        $inSeconds = $this->toSecondsOfDay($intime);
        $officeStart = $this->toSecondsOfDay($rule['office_start_time']);
        $lateFrom = $this->toSecondsOfDay($rule['late_from_time']);
        $lateTo = $this->toSecondsOfDay($rule['late_to_time']);
        $halfDayFrom = $this->toSecondsOfDay($rule['half_day_from_time']);
        $earlyLeaveBefore = $this->toSecondsOfDay($rule['early_leave_before_time']);

        if ($inSeconds !== null && $halfDayFrom !== null && $inSeconds >= $halfDayFrom) {
            return self::TYPE_HALF_DAY;
        }

        $isLate = $inSeconds !== null && $officeStart !== null && $inSeconds > $officeStart
            && ($lateTo === null || $inSeconds <= $lateTo || ($halfDayFrom !== null && $inSeconds < $halfDayFrom));

        if (!empty($outtime) && $earlyLeaveBefore !== null) {
            $outSeconds = $this->toSecondsOfDay($outtime);
            if ($outSeconds !== null && $outSeconds < $earlyLeaveBefore && !$isLate) {
                return self::TYPE_EARLY_LEAVE;
            }
        }

        if ($isLate && $lateFrom !== null && $inSeconds >= $lateFrom) {
            return self::TYPE_LATE;
        }

        return self::TYPE_PRESENT;
    }

    private function toSecondsOfDay(?string $time): ?int
    {
        if (empty($time)) {
            return null;
        }

        $timestamp = strtotime($time);

        if ($timestamp === false) {
            return null;
        }

        return ((int) date('H', $timestamp) * 3600) + ((int) date('i', $timestamp) * 60) + (int) date('s', $timestamp);
    }

    /**
     * Builds the late/half-day/early-leave window that was actually in
     * force for this staff member on $attendanceDate - never "whatever
     * staff.shift_id/office_shifts say right now". Falls back to
     * defaultRule() when no shift can be resolved for that date at all,
     * and to offsets from the shift's own start_time for any window
     * column that version hasn't had configured (nullable - most shifts
     * won't have them set explicitly).
     *
     * @return array<string,mixed>
     */
    private function resolveRule(int $staffId, int $branchId, string $attendanceDate): array
    {
        $shift = $this->getStaffShift($staffId, $branchId, $attendanceDate);

        if ($shift === null || empty($shift['start_time'])) {
            return $this->defaultRule();
        }

        $officeStart = $shift['start_time'];

        return [
            'office_start_time'       => $officeStart,
            'late_from_time'          => $shift['late_from_time'] ?: $this->addMinutes($officeStart, 1),
            'late_to_time'            => $shift['late_to_time'] ?: $this->addMinutes($officeStart, 30),
            'half_day_from_time'      => $shift['half_day_from_time'] ?: $this->addMinutes($officeStart, 180),
            'early_leave_before_time' => $shift['early_leave_before_time'] ?: $this->addMinutes($officeStart, 300),
            'shift_version_id'        => $shift['shift_version_id'] ?? null
        ];
    }

    /**
     * Resolves the shift that applied to this staff member on
     * $attendanceDate, then the rule-version of that shift that applied
     * on the same date. Resolution order:
     *
     *  1. staff_shift_history row covering $attendanceDate (the
     *     historically correct assignment).
     *  2. If the staff has history but none covers this date because it
     *     predates every recorded row, the earliest recorded assignment
     *     (best-effort - still more accurate than "whatever shift they
     *     are on today").
     *  3. staff.shift_id - only reached when the staff has no history at
     *     all (pre-migration/legacy data), matching the original
     *     behaviour exactly.
     *
     * Once a shift id is known, its rule is resolved the same way via
     * shift_versions, falling back to the live office_shifts row when no
     * version has been recorded for it yet.
     *
     * @return array<string,mixed>|null
     */
    private function getStaffShift(int $staffId, int $branchId, string $attendanceDate): ?array
    {
        $shiftId = null;

        $assignment = $this->ci->StaffShiftHistoryModel->resolveApplicable($branchId, $staffId, $attendanceDate);
        if ($assignment !== null) {
            $shiftId = (int) $assignment['shift_id'];
        } else {
            $earliest = $this->ci->StaffShiftHistoryModel->getEarliest($branchId, $staffId);
            if ($earliest !== null) {
                $shiftId = (int) $earliest['shift_id'];
            }
        }

        if ($shiftId === null) {
            $staff = $this->db()
                ->select('shift_id')
                ->from('staff')
                ->where('id', $staffId)
                ->where('fk_branchID', $branchId)
                ->get()
                ->row_array();

            $shiftId = primary_shift_id($staff['shift_id'] ?? null);
        }

        if ($shiftId === null) {
            return null;
        }

        return $this->resolveShiftRuleColumns($branchId, $shiftId, $attendanceDate);
    }

    /**
     * @return array<string,mixed>|null
     */
    private function resolveShiftRuleColumns(int $branchId, int $shiftId, string $attendanceDate): ?array
    {
        $version = $this->ci->ShiftVersionModel->resolveApplicable($branchId, $shiftId, $attendanceDate)
            ?? $this->ci->ShiftVersionModel->getEarliest($branchId, $shiftId);

        if ($version !== null) {
            return [
                'start_time'              => $version['start_time'],
                'end_time'                => $version['end_time'],
                'late_from_time'          => $version['late_from_time'],
                'late_to_time'            => $version['late_to_time'],
                'half_day_from_time'      => $version['half_day_from_time'],
                'early_leave_before_time' => $version['early_leave_before_time'],
                'shift_version_id'        => (int) $version['id']
            ];
        }

        $shift = $this->db()
            ->select('start_time, end_time, late_from_time, late_to_time, half_day_from_time, early_leave_before_time')
            ->from('office_shifts')
            ->where('office_shift_id', $shiftId)
            ->where('fk_branchID', $branchId)
            ->get()
            ->row_array();

        if ($shift === [] || $shift === null) {
            return null;
        }

        $shift['shift_version_id'] = null;

        return $shift;
    }

    private function addMinutes(string $time, int $minutes): string
    {
        $timestamp = strtotime($time);

        if ($timestamp === false) {
            return $time;
        }

        return date('H:i:s', $timestamp + ($minutes * 60));
    }

    /**
     * Branch/shift has no configured window at all (no shift assigned to
     * the staff, or the shift has no start_time) - matches the original
     * attendance_rules defaults.
     *
     * @return array<string,mixed>
     */
    private function defaultRule(): array
    {
        return [
            'office_start_time'       => '10:00:00',
            'late_from_time'          => '10:01:00',
            'late_to_time'            => '10:30:00',
            'half_day_from_time'      => '13:00:00',
            'early_leave_before_time' => '15:00:00'
        ];
    }

    private function resolveAttendanceTypeId(string $typeLabel): ?int
    {
        if (array_key_exists($typeLabel, $this->typeIdCache)) {
            return $this->typeIdCache[$typeLabel];
        }

        $row = $this->db()
            ->select('id')
            ->from('attendence_type')
            ->where('type', $typeLabel)
            ->get()
            ->row_array();

        $this->typeIdCache[$typeLabel] = $row ? (int) $row['id'] : null;

        return $this->typeIdCache[$typeLabel];
    }

    private function resolveActiveSessionId(int $branchId): ?int
    {
        $row = $this->db()
            ->select('id')
            ->from('academy_years')
            ->where('fk_branchID', $branchId)
            ->where('status', 'Active')
            ->get()
            ->row_array();

        return $row ? (int) $row['id'] : null;
    }

    private function staffRole(int $staffId, int $branchId): int
    {
        $row = $this->db()
            ->select('fk_roleid')
            ->from('staff')
            ->where('id', $staffId)
            ->where('fk_branchID', $branchId)
            ->get()
            ->row_array();

        return $row ? (int) $row['fk_roleid'] : 0;
    }

    /**
     * @param array<string,mixed> $holiday
     */
    private function isHolidayApplicableToStaff(array $holiday, int $roleId): bool
    {
        if (empty($holiday['id'])) {
            return true;
        }

        return $this->ci->HolidayRoleModel->isApplicableForRole((int) $holiday['id'], $roleId);
    }

    private function isLeaveTypePaid(int $branchId, int $leaveTypeId): bool
    {
        $key = $branchId . ':' . $leaveTypeId;

        return $this->leavePaidCache[$key] ??= $this->lookupLeaveTypePaid($branchId, $leaveTypeId);
    }

    private function lookupLeaveTypePaid(int $branchId, int $leaveTypeId): bool
    {
        $rule = $this->db()
            ->select('is_paid')
            ->from('leave_type_rules')
            ->where('fk_branchID', $branchId)
            ->where('leave_type_id', $leaveTypeId)
            ->get()
            ->row_array();

        return $rule === null || $rule['is_paid'] === 'yes';
    }

    /**
     * @return array<int,string> day names, e.g. ["Sunday"]
     */
    private function weekOffDayNames(int $branchId): array
    {
        $row = $this->ci->AttendaceModel->weekly_off_days($branchId);

        if (!$row || empty($row->weekly_off)) {
            return [];
        }

        $decoded = json_decode($row->weekly_off, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array{0:int,1:int} [month, year]
     */
    private function monthYearFromDate(string $date): array
    {
        $timestamp = strtotime($date);

        return [(int) date('n', $timestamp), (int) date('Y', $timestamp)];
    }

    private function expandDateRange(string $from, string $to, string $clampStart, string $clampEnd, callable $callback): void
    {
        $start = max(strtotime($from), strtotime($clampStart));
        $end = min(strtotime($to), strtotime($clampEnd));

        for ($cursor = $start; $cursor <= $end; $cursor += 86400) {
            $callback(date('Y-m-d', $cursor));
        }
    }
}
