<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Orchestrates one student's report-card PDF generation. Contains zero
 * report-card business logic itself - it validates the payload then
 * delegates entirely to ReportCardGenerationService, the single source of
 * truth for template resolution, data assembly, calculation and rendering.
 * BackgroundJobWorker has already activated the tenant's database (from the
 * envelope) before calling handle(), so this never switches databases
 * itself. Idempotency is provided by that service's upsert into
 * report_card_generations keyed on (job_id, student_id), so redelivering
 * the same message just regenerates and overwrites the same file/row.
 */
class ReportCardGenerationHandler implements JobHandlerInterface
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
        $jobId = (string) ($payload['job_id'] ?? '');
        $examId = (int) ($payload['exam_id'] ?? 0);
        $classId = (int) ($payload['class_id'] ?? 0);
        $sectionId = isset($payload['section_id']) && $payload['section_id'] !== null
            ? (int) $payload['section_id']
            : null;
        $studentId = (int) ($payload['student_id'] ?? 0);
        $examType = (string) ($payload['exam_type'] ?? '');
        $forceRegenerate = (bool) ($payload['force_regenerate'] ?? false);

        $this->validate($jobId, $examId, $classId, $studentId, $examType);

        $this->ci->load->library('ReportCardGenerationService');

        try {
            $this->ci->reportcardgenerationservice->generateForStudent(
                $jobId,
                $branchId,
                $examId,
                $classId,
                $sectionId,
                $studentId,
                $examType,
                $forceRegenerate
            );
        } catch (InvalidArgumentException $exception) {
            throw new NonRetryableJobException($exception->getMessage(), 0, $exception);
        } catch (Throwable $throwable) {
            throw new RetryableJobException($throwable->getMessage(), 0, $throwable);
        }
    }

    private function validate(
        string $jobId,
        int $examId,
        int $classId,
        int $studentId,
        string $examType
    ): void {
        if ($jobId === '') {
            throw new NonRetryableJobException('Invalid job_id.');
        }

        if ($examId <= 0) {
            throw new NonRetryableJobException('Invalid exam_id.');
        }

        if ($classId <= 0) {
            throw new NonRetryableJobException('Invalid class_id.');
        }

        if ($studentId <= 0) {
            throw new NonRetryableJobException('Invalid student_id.');
        }

        if ($examType === '') {
            throw new NonRetryableJobException('Invalid exam_type.');
        }
    }
}
