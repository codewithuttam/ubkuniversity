<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Department-wise payroll register for one department/month/year. All
 * amounts come from DepartmentPayrollReportService, which loops the
 * existing single-staff Payrole_helper::getStaffPayrole() - this
 * controller only validates input and picks a rendering (JSON/print
 * HTML/xlsx) for the same built data.
 */
class DepartmentPayrollReport extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->library('DepartmentPayrollReportService');
    }

    public function register()
    {
        $this->validateRequest('GET');
        $data = $this->buildReportOrFail();
        if ($data === null) {
            return;
        }

        $this->response(200, 'Department payroll sheet fetched successfully.', $data, []);
    }

    public function print()
    {
        $this->validateRequest('GET');
        $data = $this->buildReportOrFail();
        if ($data === null) {
            return;
        }

        $this->load->view('staff_attendance/department_payroll_print', ['report' => $data]);
    }

    public function exportExcel()
    {
        $this->validateRequest('GET');
        $data = $this->buildReportOrFail();
        if ($data === null) {
            return;
        }

        $this->load->library('DepartmentPayrollExcelWriter');
        $this->departmentpayrollexcelwriter->stream($data);
    }

    /**
     * Validates params, builds the report and maps failures to a response -
     * shared by all three actions so JSON/print/export fail the same way.
     *
     * @return array<string,mixed>|null null once a response has already been sent
     */
    private function buildReportOrFail(): ?array
    {
        [$branchID, $departmentID, $month, $year, $errors] = $this->readParams();
        if ($errors !== []) {
            $this->response(422, 'Validation failed.', null, $errors);

            return null;
        }

        try {
            return $this->departmentpayrollreportservice->build($branchID, $departmentID, $month, $year);
        } catch (DepartmentPayrollNotFoundException $exception) {
            $this->response(404, $exception->getMessage(), null, [['field' => 'department_id', 'message' => $exception->getMessage()]]);
        } catch (DepartmentPayrollSessionMissingException $exception) {
            $this->response(422, $exception->getMessage(), null, [['field' => null, 'message' => $exception->getMessage()]]);
        }

        return null;
    }

    /**
     * @return array{0:int,1:int,2:int,3:int,4:array<int,array<string,string>>}
     */
    private function readParams(): array
    {
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        $departmentID = (int) $this->input->get('department_id');
        $month = (int) ($this->input->get('month') ?: date('n'));
        $year = (int) ($this->input->get('year') ?: date('Y'));

        $errors = [];
        if ($departmentID < 1) {
            $errors[] = ['field' => 'department_id', 'message' => 'department_id is required.'];
        }
        if ($month < 1 || $month > 12) {
            $errors[] = ['field' => 'month', 'message' => 'month must be between 1 and 12.'];
        }
        if ($year < 2000) {
            $errors[] = ['field' => 'year', 'message' => 'A valid year is required.'];
        }

        return [$branchID, $departmentID, $month, $year, $errors];
    }
}
