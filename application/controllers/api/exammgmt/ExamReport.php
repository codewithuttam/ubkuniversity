<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/exammgmt/ExamMgmtControllerTrait.php';

/**
 * Exam Management - report cards for a reportable exam: the shared data
 * contract, HTML preview, synchronous single-student PDF, bulk generation
 * through the existing background-job infrastructure (job_type
 * "exammgmt.report"), and authenticated file download.
 * Contract: docs/api/exam-management.md.
 */
class ExamReport extends MY_Controller
{
    use ExamMgmtControllerTrait;

    private const JOB_TYPE = 'exammgmt.report';
    private const QUEUE_NAME = 'exammgmt.report';

    public function __construct()
    {
        parent::__construct();
        $this->load->library('exammgmt/ExamReportService');
        $this->load->library('BackgroundJobService');
        $this->load->model('BranchModel');
    }

    public function data(int $examId, int $studentId): void
    {
        $this->validateRequest('GET');
        $tenant = $this->tenant();

        $this->respond('ExamReport::data', 'Report data fetched successfully.', function () use ($examId, $studentId, $tenant): array {
            $data = $this->examreportservice->data($examId, $tenant['branch_id'], [$studentId]);

            return $data[$studentId];
        });
    }

    public function preview(int $examId, int $studentId): void
    {
        $this->validateRequest('GET');
        $tenant = $this->tenant();

        try {
            $html = $this->examreportservice->previewHtml($examId, $tenant['branch_id'], $studentId);
        } catch (InvalidArgumentException $exception) {
            $this->response(str_ends_with($exception->getMessage(), 'not found.') ? 404 : 422, $exception->getMessage(), null, [['field' => null, 'message' => $exception->getMessage()]]);
            return;
        } catch (Throwable $throwable) {
            $this->logApiError('ExamReport::preview', uniqid('exm_', true), $throwable);
            $this->response(500, 'Unable to render report card preview.', null, [['field' => null, 'message' => 'Internal error.']]);
            return;
        }

        header('Content-Type: text/html; charset=UTF-8');
        echo $html;
        exit;
    }

    public function pdf(int $examId, int $studentId): void
    {
        $this->validateRequest('GET');
        $tenant = $this->tenant();

        try {
            $relativePath = $this->examreportservice->generatePdf($examId, $tenant['branch_id'], $studentId);
        } catch (InvalidArgumentException $exception) {
            $this->response(str_ends_with($exception->getMessage(), 'not found.') ? 404 : 422, $exception->getMessage(), null, [['field' => null, 'message' => $exception->getMessage()]]);
            return;
        } catch (Throwable $throwable) {
            $this->logApiError('ExamReport::pdf', uniqid('exm_', true), $throwable);
            $this->response(500, 'Unable to generate report card PDF.', null, [['field' => null, 'message' => 'Internal error.']]);
            return;
        }

        $this->streamPdf(FCPATH . $relativePath, 'inline');
    }

    public function download(int $examId, int $studentId): void
    {
        $this->validateRequest('GET');
        $tenant = $this->tenant();

        try {
            $path = $this->examreportservice->existingPdf($examId, $tenant['branch_id'], $studentId);
        } catch (InvalidArgumentException $exception) {
            $this->response(str_ends_with($exception->getMessage(), 'not found.') ? 404 : 422, $exception->getMessage(), null, [['field' => null, 'message' => $exception->getMessage()]]);
            return;
        }

        $this->streamPdf($path, 'attachment');
    }

    public function files(int $examId): void
    {
        $this->validateRequest('GET');
        $tenant = $this->tenant();

        $this->respond(
            'ExamReport::files',
            'Report card files fetched successfully.',
            fn () => $this->examreportservice->fileStatus($examId, $tenant['branch_id'], (int) $this->input->get('section_id'))
        );
    }

    /**
     * Bulk: one background-job item per student. Optional body:
     * {"section_id": 2}. Progress is read from the generic
     * GET /api/background-jobs/{job_id}; finished files from GET files/{examId}.
     */
    public function generate(int $examId): void
    {
        $params = $this->validateRequest('POST');
        $tenant = $this->tenant();
        $sectionId = (int) ($params['section_id'] ?? 0);

        $fkAdminId = $this->BranchModel->getFkAdminIdFromMaster($tenant['branch_id']);
        if ($fkAdminId === null) {
            $this->response(422, 'Unable to resolve tenant admin for this branch.', null, [['field' => null, 'message' => 'Unable to resolve tenant admin for this branch.']]);
            return;
        }

        try {
            $studentIds = $this->examreportservice->rosterIds($examId, $tenant['branch_id'], $sectionId);
            if ($studentIds === []) {
                $this->response(404, 'No students found for this exam.', null, []);
                return;
            }

            $result = $this->backgroundjobservice->createJob(
                $fkAdminId,
                $tenant['branch_id'],
                self::JOB_TYPE,
                self::QUEUE_NAME,
                ['exam_id' => $examId, 'section_id' => $sectionId ?: null],
                ['exam_id' => $examId],
                count($studentIds),
                $tenant['user_id']
            );
        } catch (InvalidArgumentException $exception) {
            $this->response(str_ends_with($exception->getMessage(), 'not found.') ? 404 : 422, $exception->getMessage(), null, [['field' => null, 'message' => $exception->getMessage()]]);
            return;
        } catch (Throwable $throwable) {
            $this->logApiError('ExamReport::generate', uniqid('exm_', true), $throwable);
            $this->response(500, 'Unable to start report card generation.', null, [['field' => null, 'message' => 'Internal error.']]);
            return;
        }

        if (!$result['created']) {
            $this->response(409, 'Report card generation is already in progress.', [
                'job_id' => $result['job']['job_id'],
                'status' => $result['job']['status']
            ], []);
            return;
        }

        $items = array_map(static fn (int $studentId): array => [
            'item_type' => 'student',
            'item_id' => (string) $studentId,
            'payload' => ['exam_id' => $examId, 'student_id' => $studentId]
        ], $studentIds);

        try {
            $this->backgroundjobservice->publishItems($result['job'], self::JOB_TYPE, $items);
        } catch (Throwable $throwable) {
            $this->logApiError('ExamReport::generate', uniqid('exm_', true), $throwable);
            $this->response(500, 'Report card job created but failed to dispatch.', [
                'job_id' => $result['job']['job_id'],
                'status' => 'failed'
            ], [['field' => null, 'message' => 'Internal error.']]);
            return;
        }

        $this->response(200, 'Report card generation started.', [
            'job_id' => $result['job']['job_id'],
            'status' => $result['job']['status'],
            'total' => count($studentIds)
        ], []);
    }

    /**
     * Force-generate: builds the PDFs synchronously in this request instead
     * of queueing a background job - for when the worker can't be restarted
     * (e.g. after a deploy on the live server) or isn't running. Optional
     * body: {"section_id": 2} and/or {"student_ids": [47, 64]}; with neither,
     * the whole class is regenerated. Files are overwritten, same as
     * generate. Slower than generate for a large class, so prefer a section
     * or an explicit student list.
     */
    public function forceGenerate(int $examId): void
    {
        $params = $this->validateRequest('POST');
        $tenant = $this->tenant();
        $sectionId = (int) ($params['section_id'] ?? 0);
        $requested = array_values(array_unique(array_map('intval', (array) ($params['student_ids'] ?? []))));

        set_time_limit(0);

        $this->respond('ExamReport::forceGenerate', 'Report cards generated.', function () use ($examId, $tenant, $sectionId, $requested): array {
            $roster = $this->examreportservice->rosterIds($examId, $tenant['branch_id'], $sectionId);

            if ($requested !== []) {
                $outside = array_values(array_diff($requested, $roster));
                if ($outside !== []) {
                    throw new InvalidArgumentException(sprintf('Student(s) %s are not active students of this exam\'s class%s.', implode(', ', $outside), $sectionId > 0 ? ' and section' : ''));
                }
                $roster = $requested;
            }

            if ($roster === []) {
                throw new InvalidArgumentException('No students found for this exam.');
            }

            return $this->examreportservice->forceGenerate($examId, $tenant['branch_id'], $roster);
        });
    }

    private function streamPdf(string $path, string $disposition): void
    {
        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . $disposition . '; filename="' . basename($path) . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }
}
