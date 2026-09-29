<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Pure data access for the department payroll register. No payroll math
 * lives here - amounts are always sourced from Payrole_helper /
 * HumanResourceModel via DepartmentPayrollReportService, this model only
 * fetches the master/config rows and staff list that service loops over.
 */
class DepartmentPayrollModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * Same table/column BranchModel::getBranchshort() reads, kept local so
     * this model stays the single data-access dependency of the department
     * payroll report.
     */
    public function getBranchName(int $branchID): string
    {
        $row = $this->db
            ->select('branch_name')
            ->where('branch_id', $branchID)
            ->get('branch')
            ->row_array();

        return $row['branch_name'] ?? '';
    }

    /**
     * @return array<string,mixed>|null
     */
    public function getDepartment(int $branchID, int $departmentID): ?array
    {
        $row = $this->db
            ->where('id', $departmentID)
            ->where('fk_branchID', $branchID)
            ->get('department')
            ->row_array();

        return $row !== [] ? $row : null;
    }

    /**
     * "Current" academy session for a branch - month/year are the only
     * period params the report takes, so the session used for holiday/
     * payslip lookups inside Payrole_helper is resolved automatically.
     *
     * @return array<string,mixed>|null
     */
    public function getActiveAcademySession(int $branchID): ?array
    {
        $row = $this->db
            ->where('fk_branchID', $branchID)
            ->where('status', 'Active')
            ->get('academy_years')
            ->row_array();

        return $row !== [] ? $row : null;
    }

    /**
     * Staff enrolled in payroll (inner join staff_payroll, same steps/status
     * gate HumanResourceModel::getstaffpayrolllist() uses) for one
     * department of one branch, employed at some point during the month:
     * joined on/before its last day and not left before its first day
     * (date_of_leaving 0000-00-00 means still employed).
     *
     * @return array<int,array<string,mixed>>
     */
    public function getDepartmentStaff(int $branchID, int $departmentID, int $month, int $year): array
    {
        $monthStart = sprintf('%04d-%02d-01', $year, $month);
        $monthEnd = date('Y-m-t', strtotime($monthStart));

        $this->db->select("
            staff.id as staff_id, staff.employee_id,
            CONCAT(staff.name, ' ', staff.surname) as full_name,
            staff_designation.designation
        ");
        $this->db->from('staff');
        $this->db->join('staff_payroll', 'staff_payroll.fk_staffID = staff.id', 'inner');
        $this->db->join('staff_designation', 'staff_designation.id = staff.designation', 'left');
        $this->db->where('staff.fk_branchID', $branchID);
        $this->db->where('staff.department', $departmentID);
        $this->db->where('staff.is_active', 1);
        $this->db->where('staff.steps', 3);
        $this->db->where('staff.status', 'Active');
        $this->db->where('staff.date_of_joining <=', $monthEnd);
        // 0000-00-00 (not set) is matched as "< 1000-01-01" because strict
        // sql_mode rejects a zero-date literal in the WHERE clause.
        $this->db->group_start();
        $this->db->where('staff.date_of_leaving IS NULL', null, false);
        $this->db->or_where('staff.date_of_leaving <', '1000-01-01');
        $this->db->or_where('staff.date_of_leaving >=', $monthStart);
        $this->db->group_end();
        $this->db->order_by('staff.employee_id', 'ASC');

        return $this->db->get()->result_array();
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function getActiveLeaveTypes(int $branchID): array
    {
        return $this->db
            ->where('fk_branchID', $branchID)
            ->where('is_active', 'yes')
            ->order_by('id', 'ASC')
            ->get('leave_types')
            ->result_array();
    }

    /**
     * @return array{allowances: array<int,array<string,mixed>>, deductions: array<int,array<string,mixed>>}
     */
    public function getAllowanceDeductionMaster(int $branchID): array
    {
        $allowances = $this->db
            ->where('fk_branchID', $branchID)
            ->where('type', 'Allowances')
            ->order_by('id', 'ASC')
            ->get('setting_payroll_allowances_dedection')
            ->result_array();

        $deductions = $this->db
            ->where('fk_branchID', $branchID)
            ->where('type', 'Dedection')
            ->order_by('id', 'ASC')
            ->get('setting_payroll_allowances_dedection')
            ->result_array();

        return ['allowances' => $allowances, 'deductions' => $deductions];
    }

    /**
     * Approved leave days for one staff/month, grouped by leave type - no
     * existing method returns this breakdown (stafftotalLeave() only sums
     * a single total), so this is a new read-only aggregation over the
     * existing staff_leave_request table.
     *
     * @return array<int,int> leave_type_id => total leave_days
     */
    public function getLeaveTypeDaysByStaffMonth(int $branchID, int $staffID, int $month, int $year): array
    {
        $this->db->select('leave_type_id, SUM(leave_days) as total_days');
        $this->db->from('staff_leave_request');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('staff_id', $staffID);
        $this->db->where('status', 'approved');
        $this->db->where('MONTH(date)', $month);
        $this->db->where('YEAR(date)', $year);
        $this->db->group_by('leave_type_id');

        $rows = $this->db->get()->result_array();

        $byType = [];
        foreach ($rows as $row) {
            $byType[(int) $row['leave_type_id']] = (int) $row['total_days'];
        }

        return $byType;
    }
}
