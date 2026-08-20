<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Bulk "generate monthly attendance report for all staff" entrypoint.
 * Additive to the existing single-staff POST /attendance/rebuild-summary -
 * that endpoint is untouched and keeps working exactly as before. This
 * controller never computes attendance itself: it resolves the tenant,
 * fans the applicable staff out into one background job per staff member,
 * and returns immediately with a job_id. Actual computation happens in
 * AttendanceReportHandler via the existing AttendanceService, run by
 * BackgroundJobWorker consumers.
 */
class AttendanceReportGenerate extends MY_Controller
{
    private const JOB_TYPE = 'attendance.report';

    public function __construct()
    {
        parent::__construct();
        $this->load->library('BackgroundJobService');
        $this->load->model('StaffModel');
        $this->load->model('BranchModel');
    }

    public function generate(): void
    {
        $params = $this->validateRequest('POST');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        $errors = $this->validateParams($params);
        if ($errors !== []) {
            $this->response(422, 'Validation failed.', null, $errors);

            return;
        }

        $month = (int) $params['month'];
        $year = (int) $params['year'];
        $departmentId = !empty($params['department_id']) ? (int) $params['department_id'] : null;

        $fkAdminId = $this->resolveFkAdminId($branchID);
        if ($fkAdminId === null) {
            $this->response(422, 'Validation failed.', null, [
                ['field' => 'branch_id', 'message' => 'Unable to resolve tenant admin for this branch.']
            ]);

            return;
        }

        $staffRows = $this->StaffModel->getActiveStaffIdsForReport($branchID, $departmentId);
        if ($staffRows === []) {
            $this->response(422, 'Validation failed.', null, [
                ['field' => 'department_id', 'message' => 'No applicable active staff found for this request.']
            ]);

            return;
        }

        $dedupeContext = ['month' => $month, 'year' => $year, 'department_id' => $departmentId];
        $createdBy = isset($jwtData['ID']) ? (string) $jwtData['ID'] : null;

        try {
            $result = $this->backgroundjobservice->createJob(
                $fkAdminId,
                $branchID,
                self::JOB_TYPE,
                self::JOB_TYPE,
                $dedupeContext,
                $dedupeContext,
                count($staffRows),
                $createdBy
            );
        } catch (Throwable $throwable) {
            $this->logApiError('AttendanceReportGenerate::generate', uniqid('bjb_', true), $throwable);
            $this->response(500, 'Unable to start attendance report generation.', null, [
                ['field' => null, 'message' => 'Internal error.']
            ]);

            return;
        }

        if (!$result['created']) {
            $this->response(409, 'Attendance report generation is already in progress.', [
                'job_id' => $result['job']['job_id'],
                'status' => $result['job']['status']
            ], []);

            return;
        }

        $job = $result['job'];
        $this->dispatchStaffJobs($job, $staffRows, $month, $year);
    }

    /**
     * @param array<int,array<string,mixed>> $staffRows
     */
    private function dispatchStaffJobs(array $job, array $staffRows, int $month, int $year): void
    {
        $items = [];
        foreach ($staffRows as $row) {
            $staffId = (int) $row['id'];
            $items[] = [
                'item_type' => 'staff',
                'item_id'   => (string) $staffId,
                'payload'   => ['staff_id' => $staffId, 'month' => $month, 'year' => $year]
            ];
        }

        try {
            $this->backgroundjobservice->publishItems($job, self::JOB_TYPE, $items);
        } catch (Throwable $throwable) {
            $this->logApiError('AttendanceReportGenerate::dispatchStaffJobs', uniqid('bjb_', true), $throwable);
            $this->response(500, 'Attendance report job created but failed to dispatch.', [
                'job_id' => $job['job_id'],
                'status' => 'failed'
            ], [['field' => null, 'message' => 'Internal error.']]);

            return;
        }

        $this->response(200, 'Attendance report generation started.', [
            'job_id' => $job['job_id'],
            'status' => $job['status']
        ], []);
    }

    /**
     * @param array<string,mixed> $params
     * @return array<int,array<string,mixed>>
     */
    private function validateParams(array $params): array
    {
        $errors = [];

        if (empty($params['month']) || (int) $params['month'] < 1 || (int) $params['month'] > 12) {
            $errors[] = ['field' => 'month', 'message' => 'month must be between 1 and 12.'];
        }

        if (empty($params['year']) || (int) $params['year'] < 2000 || (int) $params['year'] > 2100) {
            $errors[] = ['field' => 'year', 'message' => 'year is required and must be valid.'];
        }

        if (isset($params['department_id']) && $params['department_id'] !== '' && (int) $params['department_id'] < 1) {
            $errors[] = ['field' => 'department_id', 'message' => 'department_id must be a positive integer.'];
        }

        return $errors;
    }

    private function resolveFkAdminId(int $branchID): ?int
    {
        return $this->BranchModel->getFkAdminIdFromMaster($branchID);
    }
}
