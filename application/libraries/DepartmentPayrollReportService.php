<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Builds the department payroll register. Every per-staff amount is
 * produced by Payrole_helper::getStaffPayrole() - the same function the
 * existing single-staff payroll endpoint
 * (api/staff/teacherAPP/Payrole::getpayroleDetails) calls - so this class
 * only aggregates/reshapes, it never recomputes payroll. Leave types,
 * allowances and deductions are read from the existing master config
 * tables via DepartmentPayrollModel, so no column here is hardcoded.
 *
 * Dependencies are constructor-injectable so this can be unit tested with
 * fakes instead of a live DB/CI instance; when omitted they are resolved
 * from the CodeIgniter instance the way every other library in this app
 * does.
 */
class DepartmentPayrollReportService
{
    /** @var object holder exposing DepartmentPayrollModel's public methods (typed loosely so it can be faked in tests) */
    private $departmentPayrollModel;

    /** @var object holder exposing getstaffAllowenece()/getstaffdeduction() */
    private $humanResourceModel;

    /** @var callable */
    private $staffPayrollFetcher;

    public function __construct(
        $departmentPayrollModel = null,
        $humanResourceModel = null,
        ?callable $staffPayrollFetcher = null
    ) {
        if ($departmentPayrollModel === null) {
            $ci = get_instance();
            $ci->load->model('DepartmentPayrollModel');
            $departmentPayrollModel = $ci->DepartmentPayrollModel;
        }

        if ($humanResourceModel === null) {
            $ci = get_instance();
            $ci->load->model('HumanResourceModel');
            $humanResourceModel = $ci->HumanResourceModel;
        }

        if ($staffPayrollFetcher === null) {
            $ci = get_instance();
            $ci->load->helper('payrole_helper');
            $staffPayrollFetcher = ['Payrole_helper', 'getStaffPayrole'];
        }

        $this->departmentPayrollModel = $departmentPayrollModel;
        $this->humanResourceModel = $humanResourceModel;
        $this->staffPayrollFetcher = $staffPayrollFetcher;
    }

    /**
     * @throws DepartmentPayrollNotFoundException
     * @throws DepartmentPayrollSessionMissingException
     * @return array<string,mixed>
     */
    public function build(int $branchID, int $departmentID, int $month, int $year): array
    {
        $department = $this->departmentPayrollModel->getDepartment($branchID, $departmentID);
        if ($department === null) {
            throw new DepartmentPayrollNotFoundException('Department not found for this branch.');
        }

        $session = $this->departmentPayrollModel->getActiveAcademySession($branchID);
        if ($session === null) {
            throw new DepartmentPayrollSessionMissingException('No active academy session configured for this branch.');
        }

        $leaveTypes = $this->departmentPayrollModel->getActiveLeaveTypes($branchID);
        $master = $this->departmentPayrollModel->getAllowanceDeductionMaster($branchID);
        $staffList = $this->departmentPayrollModel->getDepartmentStaff($branchID, $departmentID, $month, $year);

        $period = [
            'branchID' => $branchID,
            'sessionID' => (int) $session['id'],
            'month' => $month,
            'year' => $year
        ];

        $rows = [];
        $totals = $this->emptyTotals($leaveTypes, $master['allowances'], $master['deductions']);

        foreach ($staffList as $staffRow) {
            $row = $this->buildStaffRow($staffRow, $period, $leaveTypes, $master);
            $rows[] = $this->publishStaffRow($row);
            $this->accumulateTotals($totals, $row);
        }

        return [
            'school_name' => $this->departmentPayrollModel->getBranchName($branchID),
            'department' => ['id' => (int) $department['id'], 'name' => $department['department_name']],
            'period' => ['month' => $month, 'month_name' => date('F', mktime(0, 0, 0, $month, 1)), 'year' => $year],
            'leave_types' => $this->mapMeta($leaveTypes, 'type'),
            'allowances' => array_merge(
                [['id' => 0, 'name' => 'Basic Salary', 'short_code' => 'BASIC']],
                $this->mapMeta($master['allowances'], 'title')
            ),
            'deductions' => $this->mapMeta($master['deductions'], 'title'),
            'staff' => $rows,
            'department_total' => $this->publishTotals($totals)
        ];
    }

    /**
     * @param array<string,mixed> $staffRow
     * @param array<string,int> $period branchID, sessionID, month, year
     * @param array<int,array<string,mixed>> $leaveTypes
     * @param array{allowances: array<int,array<string,mixed>>, deductions: array<int,array<string,mixed>>} $master
     * @return array<string,mixed>
     */
    private function buildStaffRow(array $staffRow, array $period, array $leaveTypes, array $master): array
    {
        $branchID = $period['branchID'];
        $month = $period['month'];
        $year = $period['year'];
        $staffID = (int) $staffRow['staff_id'];
        $payroll = (array) ($this->staffPayrollFetcher)($month, $year, $staffID, $period['sessionID'], $branchID);

        $leaveDays = $this->departmentPayrollModel->getLeaveTypeDaysByStaffMonth($branchID, $staffID, $month, $year);
        $leaveMap = [];
        foreach ($leaveTypes as $leaveType) {
            $leaveMap[(int) $leaveType['id']] = $leaveDays[(int) $leaveType['id']] ?? 0;
        }

        $allowanceRows = (array) $this->humanResourceModel->getstaffAllowenece($staffID, $branchID);
        $earningsAmounts = $this->buildAmountMap($master['allowances'], $allowanceRows);
        $earningsAmounts[0] = (float) ($payroll['basic_salary'] ?? 0);

        $deductionRows = (array) $this->humanResourceModel->getstaffdeduction($staffID, $branchID);
        $deductionAmounts = $this->buildAmountMap($master['deductions'], $deductionRows);

        return [
            'staff_id' => $staffID,
            'employee_id' => $staffRow['employee_id'] ?? null,
            'full_name' => $staffRow['full_name'] ?? '',
            'designation' => $staffRow['designation'] ?? '',
            // Staff-specific (joining/leaving, week-offs, applicable holidays) -
            // from AttendanceService via the payroll helper, never calendar days.
            'total_working_days' => (int) ($payroll['total_working_days'] ?? 0),
            'lop' => (float) ($payroll['no_of_absent'] ?? 0) + (float) ($payroll['unpaid_leave_days'] ?? 0),
            'pmd' => (float) ($payroll['Total_Fullday_Working'] ?? 0),
            'leave' => $leaveMap,
            'earnings' => $earningsAmounts,
            'deductions' => $deductionAmounts,
            'Total_absent_dedection' => (float) ($payroll['Total_absent_dedection'] ?? 0),
            'Total_penalty_dedection' => (float) ($payroll['Total_penalty_dedection'] ?? 0),
            'Total_unpaid_leave_dedection' => (float) ($payroll['Total_unpaid_leave_dedection'] ?? 0),
            'Total_not_employed_dedection' => (float) ($payroll['Total_not_employed_dedection'] ?? 0),
            'gross_salary' => (float) ($payroll['gross_salary'] ?? 0),
            'total_deduction' => (float) ($payroll['Total_deduction'] ?? 0),
            'net_salary' => (float) ($payroll['Total_Payable_Amount'] ?? 0),
            'status' => $payroll['status'] ?? null,
            'payslip_id' => $payroll['payslip_id'] ?? null
        ];
    }

    /**
     * @param array<int,array<string,mixed>> $master setting_payroll_allowances_dedection rows for this branch/type
     * @param array<int,array<string,mixed>> $staffRows staff_payroll_allowances_dedection rows for this staff
     * @return array<int,float> master id => amount, defaulted to 0 when the staff has no row for that id
     */
    private function buildAmountMap(array $master, array $staffRows): array
    {
        $amounts = [];
        foreach ($master as $item) {
            $amounts[(int) $item['id']] = 0.0;
        }

        foreach ($staffRows as $row) {
            $id = (int) $row['fk_allowances_dedection_id'];
            if (array_key_exists($id, $amounts)) {
                $amounts[$id] = (float) $row['amount'];
            }
        }

        return $amounts;
    }

    /**
     * @param array<string,mixed> $row output of buildStaffRow()
     * @return array<string,mixed> JSON-ready row (dynamic maps forced to objects)
     */
    private function publishStaffRow(array $row): array
    {
        $row['leave'] = (object) $row['leave'];
        $row['earnings'] = (object) $row['earnings'];
        $row['deductions'] = (object) $row['deductions'];

        $attendance = [
            'total_working_days' => $row['total_working_days'],
            'lop' => $row['lop'],
            'pmd' => $row['pmd']
        ];
        unset($row['total_working_days'], $row['lop'], $row['pmd']);
        $row['attendance'] = $attendance;
        $row['total_earnings'] = $row['gross_salary'];

        return $row;
    }

    /**
     * @param array<int,array<string,mixed>> $leaveTypes
     * @param array<int,array<string,mixed>> $allowances
     * @param array<int,array<string,mixed>> $deductions
     * @return array<string,mixed>
     */
    private function emptyTotals(array $leaveTypes, array $allowances, array $deductions): array
    {
        $leaveKeys = array_map(static fn ($item) => (int) $item['id'], $leaveTypes);
        $earningsKeys = array_merge([0], array_map(static fn ($item) => (int) $item['id'], $allowances));
        $deductionKeys = array_map(static fn ($item) => (int) $item['id'], $deductions);

        return [
            'staff_count' => 0,
            'total_working_days' => 0,
            'lop' => 0.0,
            'pmd' => 0.0,
            'leave' => array_fill_keys($leaveKeys, 0),
            'earnings' => array_fill_keys($earningsKeys, 0.0),
            'deductions' => array_fill_keys($deductionKeys, 0.0),
            'total_earnings' => 0.0,
            'Total_absent_dedection' => 0.0,
            'Total_penalty_dedection' => 0.0,
            'Total_unpaid_leave_dedection' => 0.0,
            'Total_not_employed_dedection' => 0.0,
            'total_deduction' => 0.0,
            'net_salary' => 0.0
        ];
    }

    /**
     * @param array<string,mixed> $totals accumulator, modified in place
     * @param array<string,mixed> $row output of buildStaffRow()
     */
    private function accumulateTotals(array &$totals, array $row): void
    {
        $totals['staff_count']++;
        $totals['total_working_days'] += $row['total_working_days'];
        $totals['lop'] += $row['lop'];
        $totals['pmd'] += $row['pmd'];

        foreach ($row['leave'] as $id => $days) {
            $totals['leave'][$id] = ($totals['leave'][$id] ?? 0) + $days;
        }
        foreach ($row['earnings'] as $id => $amount) {
            $totals['earnings'][$id] = ($totals['earnings'][$id] ?? 0) + $amount;
        }
        foreach ($row['deductions'] as $id => $amount) {
            $totals['deductions'][$id] = ($totals['deductions'][$id] ?? 0) + $amount;
        }

        $totals['total_earnings'] += $row['gross_salary'];
        $totals['Total_absent_dedection'] += $row['Total_absent_dedection'];
        $totals['Total_penalty_dedection'] += $row['Total_penalty_dedection'];
        $totals['Total_unpaid_leave_dedection'] += $row['Total_unpaid_leave_dedection'];
        $totals['Total_not_employed_dedection'] += $row['Total_not_employed_dedection'];
        $totals['total_deduction'] += $row['total_deduction'];
        $totals['net_salary'] += $row['net_salary'];
    }

    /**
     * @param array<string,mixed> $totals
     * @return array<string,mixed>
     */
    private function publishTotals(array $totals): array
    {
        $earnings = $totals['earnings'];
        $earnings['total'] = $totals['total_earnings'];

        $deductions = $totals['deductions'];
        $deductions['total'] = $totals['total_deduction'];

        return [
            'staff_count' => $totals['staff_count'],
            'attendance' => [
                'total_working_days' => $totals['total_working_days'],
                'lop' => $totals['lop'],
                'pmd' => $totals['pmd']
            ],
            'leave' => (object) $totals['leave'],
            'earnings' => (object) $earnings,
            'deductions' => (object) $deductions,
            'Total_absent_dedection' => $totals['Total_absent_dedection'],
            'Total_penalty_dedection' => $totals['Total_penalty_dedection'],
            'Total_unpaid_leave_dedection' => $totals['Total_unpaid_leave_dedection'],
            'Total_not_employed_dedection' => $totals['Total_not_employed_dedection'],
            'net_salary' => $totals['net_salary']
        ];
    }

    /**
     * @param array<int,array<string,mixed>> $items
     * @return array<int,array<string,mixed>>
     */
    private function mapMeta(array $items, string $nameField): array
    {
        return array_map(static function (array $item) use ($nameField): array {
            $name = (string) $item[$nameField];

            return ['id' => (int) $item['id'], 'name' => $name, 'short_code' => self::shortCode($name)];
        }, $items);
    }

    private static function shortCode(string $name): string
    {
        $words = array_values(array_filter(preg_split('/\s+/', trim($name)) ?: []));

        if (count($words) > 1) {
            return strtoupper(implode('', array_map(static fn ($word) => mb_substr($word, 0, 1), $words)));
        }

        return strtoupper(mb_substr($words[0] ?? $name, 0, 4));
    }
}
