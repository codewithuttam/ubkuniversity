<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Generic job status/error API - one implementation for every job_type
 * (attendance.report today; notification.*, payroll.process, ... later).
 * Never job-type-specific (no attendance-job-status / sms-job-status /
 * email-job-status controllers).
 */
class BackgroundJobs extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->library('BackgroundJobService');
    }

    public function status(string $jobId): void
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        $job = $this->backgroundjobservice->getJob($jobId);

        if ($job === null || (int) $job['branch_id'] !== $branchID) {
            $this->response(404, 'Background job not found.', null, [['field' => 'job_id', 'message' => 'Not found.']]);

            return;
        }

        $this->response(200, 'Background job status fetched successfully.', [
            'job_id'          => $job['job_id'],
            'job_type'        => $job['job_type'],
            'status'          => $job['status'],
            'total_items'     => (int) $job['total_items'],
            'processed_items' => (int) $job['processed_items'],
            'failed_items'    => (int) $job['failed_items'],
            'progress'        => (float) $job['progress'],
            'created_at'      => $job['created_at'],
            'started_at'      => $job['started_at'],
            'completed_at'    => $job['completed_at']
        ], []);
    }

    public function errors(string $jobId): void
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        $job = $this->backgroundjobservice->getJob($jobId);

        if ($job === null || (int) $job['branch_id'] !== $branchID) {
            $this->response(404, 'Background job not found.', null, [['field' => 'job_id', 'message' => 'Not found.']]);

            return;
        }

        $page = max(1, (int) $this->input->get('page'));
        $limit = max(1, (int) ($this->input->get('limit') ?: 25));
        $offset = ($page - 1) * $limit;

        $errors = $this->backgroundjobservice->getErrors($jobId, $limit, $offset);

        $this->response(200, 'Background job errors fetched successfully.', [
            'job_id' => $jobId,
            'errors' => $errors
        ], []);
    }
}
