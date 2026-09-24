<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * One student's exam-tree report card (job_type "exammgmt.report").
 * Orchestration only - every rule lives in ExamReportService. The worker
 * has already activated the tenant DB. Idempotent: it just regenerates and
 * overwrites uploads/exammgmt_report/{branch}/{exam}/{student}.pdf.
 */
class ExamReportGenerationHandler implements JobHandlerInterface
{
    /** @var CI_Controller */
    private $ci;

    public function __construct()
    {
        $this->ci = get_instance();
    }

    public function handle(array $tenant, array $payload, int $attempt): void
    {
        $branchId = (int) ($tenant['branch_id'] ?? 0);
        $examId = (int) ($payload['exam_id'] ?? 0);
        $studentId = (int) ($payload['student_id'] ?? 0);

        if ($branchId <= 0 || $examId <= 0 || $studentId <= 0) {
            throw new NonRetryableJobException('Invalid branch, exam or student.');
        }

        $this->ci->load->library('exammgmt/ExamReportService');

        try {
            $this->ci->examreportservice->generatePdf($examId, $branchId, $studentId);
        } catch (InvalidArgumentException $exception) {
            throw new NonRetryableJobException($exception->getMessage(), 0, $exception);
        } catch (Throwable $throwable) {
            throw new RetryableJobException($throwable->getMessage(), 0, $throwable);
        }
    }
}
