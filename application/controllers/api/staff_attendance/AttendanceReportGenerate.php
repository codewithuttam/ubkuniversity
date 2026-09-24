<?php
defined('BASEPATH') || exit('No direct script access allowed');

class AttendanceReportGenerate extends MY_Controller
{
    private const JOB_TYPE = 'attendance.report';
    private const QUEUE_NAME = 'attendance.report';

    public function __construct()
    {
        parent::__construct();
        $this->load->library('BackgroundJobService');
        $this->load->model('Staff_model');
    }

    public function generate(): void
    {
        $params =  $this->validateRequest('POST');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
        $fkAdminId = (int) $jwtData['adminID'];
        $createdBy = (int) $jwtData['userID'];
        $validationErrors = $this->validateParams($params);
        if (!empty($validationErrors)) {
            $this->response(422, 'Validation failed.', null, $validationErrors);
            return;
        }

        $month = (int) $params['month'];
        $year = (int) $params['year'];
        $departmentId = !empty($params['department_id']) ? (int) $params['department_id'] : null;

        $staffRows = $this->Staff_model->getStaffListForReport($branchID, $departmentId);
        if (empty($staffRows)) {
            $this->response(404, 'No staff records found for selected criteria.', null, []);
            return;
        }

        $dedupeContext = [
            'month'         => $month,
            'year'          => $year,
            'department_id' => $departmentId
        ];
        $dedupeKey = $this->backgroundjobservice->buildDedupeKey($dedupeContext);

        try {
            $result = $this->backgroundjobservice->createJob(
                self::JOB_TYPE,
                self::QUEUE_NAME,
                $fkAdminId,
                $branchID,
                $dedupeKey,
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

    private function dispatchStaffJobs(array $job, array $staffRows, int $month, int $year): void
    {
        $items = [];
        foreach ($staffRows as $row) {
            $staffId = (int) $row['id'];
            $items[] = [
                'item_type' => 'staff',
                'item_id'   => (string) $staffId,
                'payload'   => [
                    'staff_id' => $staffId,
                    'month'    => $month,
                    'year'     => $year
                ]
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

    private function validateParams(array $params): array
    {
        $errors = [];
        if (empty($params['month']) || (int) $params['month'] < 1 || (int) $params['month'] > 12) {
            $errors[] = ['field' => 'month', 'message' => 'month must be between 1 and 12.'];
        }
        if (empty($params['year']) || (int) $params['year'] < 2000 || (int) $params['year'] > 2100) {
            $errors[] = ['field' => 'year', 'message' => 'year is required and must be valid.'];
        }
        return $errors;
    }
}