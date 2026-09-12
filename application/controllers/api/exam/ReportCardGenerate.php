<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Server-side report-card generation entrypoint. Mirrors
 * AttendanceReportGenerate's shape (validate -> resolve items -> createJob
 * -> publishItems -> respond) but generates one PDF per student via the
 * existing generic background-job worker instead of doing the work inline.
 * Job status/errors are NOT duplicated here - the frontend polls the
 * existing, unchanged GET api/background-jobs/{jobId} endpoint.
 *
 * A request naming one student_id is a single-student request, not a bulk
 * one - it runs synchronously in this request (still recorded as a
 * one-item job via BackgroundJobService for the same download_url/ledger
 * shape as the bulk path) rather than being published to the queue, per
 * the "don't send a single student to the background worker" requirement.
 * preview()/pdf() are the same synchronous, snapshot-aware path exposed as
 * fast read-only views: preview() returns rendered HTML with nothing
 * persisted, pdf() reuses generateSingleStudentSync() (so its file lands
 * at the exact path a completed bulk job would produce for that student).
 */
class ReportCardGenerate extends MY_Controller
{
    private const JOB_TYPE = 'report_card.generate';
    private const QUEUE_NAME = 'report_card.generate';

    public function __construct()
    {
        parent::__construct();
        $this->load->library('BackgroundJobService');
        $this->load->library('ReportCardTemplateResolver');
        $this->load->library('ReportCardGenerationService');
        $this->load->library('reportcard/ReportCardExamService');
        $this->load->model('ReportCardModel');
        $this->load->model('ExamModel');
        $this->load->model('BranchModel');
    }

    /**
     * Every other Exam Dashboard endpoint (subjects/components/classes/marks
     * entry) addresses an exam by report_card_exams.id and translates to the
     * legacy exam_name.id (fk_exam_id) internally before touching
     * exam_schedules/exam_type_marks - see ReportCardExamService::requireExam()
     * and ReportCardMarksEntryService. This generation controller received
     * the same report_card_exams.id from callers but, unlike the rest of the
     * module, never translated it - so it queried exam_name/exam_schedules
     * directly with the wrapper id, silently resolving a coincidentally
     * existing but unrelated legacy exam instead of erroring.
     *
     * exam_type also comes off this same report_card_exams row - it is the
     * one thing that decides which of the master template's groups
     * (periodic_test/half_yearly/annual) gets rendered; see
     * ReportCardDataService::buildTable().
     *
     * @return array{legacyExamId:int,examType:string}
     * @throws InvalidArgumentException when examId doesn't resolve to a report_card_exams row for this branch
     */
    private function resolveExamContext(int $examId, int $branchId): array
    {
        $exam = $this->reportcardexamservice->requireExam($examId, $branchId);

        return [
            'legacyExamId' => (int) $exam['fk_exam_id'],
            'examType' => (string) $exam['exam_type']
        ];
    }

    public function generate(): void
    {
        $params = $this->validateRequest('POST');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
        $fkAdminId = $this->BranchModel->getFkAdminIdFromMaster($branchID);
        $createdBy = (string) $jwtData['ID'];
        $sessionID = (int) ($jwtData['active_session'] ?? 0);

        if ($fkAdminId === null) {
            $this->response(422, 'Unable to resolve tenant admin for this branch.', null, [
                ['field' => null, 'message' => 'Unable to resolve tenant admin for this branch.']
            ]);
            return;
        }

        $validationErrors = $this->validateParams($params);
        if (!empty($validationErrors)) {
            $this->response(422, 'Validation failed.', null, $validationErrors);
            return;
        }

        $classId = (int) $params['class_id'];
        $sectionId = !empty($params['section_id']) ? (int) $params['section_id'] : null;
        $studentId = !empty($params['student_id']) ? (int) $params['student_id'] : null;
        $forceRegenerate = !empty($params['force_regenerate']);

        try {
            $examContext = $this->resolveExamContext((int) $params['exam_id'], $branchID);
        } catch (InvalidArgumentException $exception) {
            $this->response(422, $exception->getMessage(), null, [
                ['field' => 'exam_id', 'message' => $exception->getMessage()]
            ]);
            return;
        }
        $examId = $examContext['legacyExamId'];
        $examType = $examContext['examType'];

        try {
            $this->reportcardtemplateresolver->resolveForClass($classId);
        } catch (InvalidArgumentException $exception) {
            $this->response(422, $exception->getMessage(), null, [
                ['field' => 'class_id', 'message' => $exception->getMessage()]
            ]);
            return;
        }

        $students = $this->resolveRoster($branchID, $sessionID, $classId, $sectionId, $studentId);
        if (empty($students)) {
            $this->response(404, 'No students found for selected criteria.', null, []);
            return;
        }

        if ($studentId !== null) {
            $this->generateSingleAndRespond(
                $fkAdminId,
                $branchID,
                $createdBy,
                $examId,
                $classId,
                $sectionId,
                $studentId,
                $examType,
                $forceRegenerate
            );
            return;
        }

        $dedupeContext = [
            'exam_id' => $examId,
            'class_id' => $classId,
            'section_id' => $sectionId
        ];

        try {
            $result = $this->backgroundjobservice->createJob(
                $fkAdminId,
                $branchID,
                self::JOB_TYPE,
                self::QUEUE_NAME,
                $dedupeContext,
                ['exam_id' => $examId, 'class_id' => $classId],
                count($students),
                $createdBy
            );
        } catch (Throwable $throwable) {
            $this->logApiError('ReportCardGenerate::generate', uniqid('rcg_', true), $throwable);
            $this->response(500, 'Unable to start report card generation.', null, [
                ['field' => null, 'message' => 'Internal error.']
            ]);
            return;
        }

        if (!$result['created']) {
            $this->response(409, 'Report card generation is already in progress.', [
                'job_id' => $result['job']['job_id'],
                'status' => $result['job']['status']
            ], []);
            return;
        }

        $job = $result['job'];
        $this->dispatchStudentJobs($job, $students, $examId, $classId, $sectionId, $examType, $forceRegenerate);
    }

    public function downloads(string $jobId): void
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        $job = $this->backgroundjobservice->getJob($jobId);
        if ($job === null || (int) $job['branch_id'] !== $branchID) {
            $this->response(404, 'Background job not found.', null, [['field' => 'job_id', 'message' => 'Not found.']]);
            return;
        }

        $rows = $this->ReportCardModel->findByJobId($jobId);
        $data = array_map(static function (array $row) use ($jobId): array {
            return [
                'student_id' => (int) $row['student_id'],
                'status' => $row['status'],
                'file_name' => $row['file_name'],
                'download_url' => $row['status'] === 'generated'
                    ? 'api/exam/ReportCardGenerate/download/' . $jobId . '/' . $row['student_id']
                    : null,
                'error_message' => $row['error_message']
            ];
        }, $rows);

        $this->response(200, 'Report card files fetched successfully.', $data, []);
    }

    public function download(string $jobId, int $studentId): void
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        $job = $this->backgroundjobservice->getJob($jobId);
        if ($job === null || (int) $job['branch_id'] !== $branchID) {
            $this->response(404, 'Background job not found.', null, [['field' => 'job_id', 'message' => 'Not found.']]);
            return;
        }

        $record = $this->ReportCardModel->findByJobAndStudent($jobId, $studentId);
        if ($record === null || $record['status'] !== 'generated' || empty($record['file_path'])) {
            $this->response(404, 'Report card file not found.', null, [['field' => 'student_id', 'message' => 'Not found.']]);
            return;
        }

        $fullPath = FCPATH . $record['file_path'];
        if (!is_file($fullPath)) {
            $this->response(404, 'Report card file not found on disk.', null, [['field' => 'student_id', 'message' => 'Not found.']]);
            return;
        }

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . basename($fullPath) . '"');
        header('Content-Length: ' . filesize($fullPath));
        readfile($fullPath);
        exit;
    }

    /**
     * Fast, read-only report view: snapshot-aware reportData rendered
     * straight to HTML, nothing written to disk or to the job ledger. This
     * is the "view immediately" path from a stored snapshot - GET
     * api/exam/ReportCardGenerate/preview/{studentId}?exam_id=X[&force=1].
     */
    public function preview(int $studentId): void
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        $examId = (int) $this->input->get('exam_id');
        $forceRegenerate = !empty($this->input->get('force'));

        if ($examId <= 0) {
            $this->response(422, 'exam_id is required.', null, [
                ['field' => 'exam_id', 'message' => 'exam_id is required.']
            ]);
            return;
        }

        $student = $this->resolveStudentClass($branchID, $studentId);
        if ($student === null) {
            $this->response(404, 'Student not found.', null, [
                ['field' => 'student_id', 'message' => 'Not found.']
            ]);
            return;
        }

        try {
            $examContext = $this->resolveExamContext($examId, $branchID);
            $template = $this->reportcardtemplateresolver->resolveForClass($student['class_id']);
            $reportData = $this->reportcardgenerationservice->getReportData(
                $branchID,
                $examContext['legacyExamId'],
                $student['class_id'],
                $student['section_id'],
                $studentId,
                $template,
                $examContext['examType'],
                $forceRegenerate
            );
            $html = $this->reportcardrenderer->renderHtml($template, $reportData);
        } catch (InvalidArgumentException $exception) {
            $this->response(422, $exception->getMessage(), null, [
                ['field' => null, 'message' => $exception->getMessage()]
            ]);
            return;
        } catch (Throwable $throwable) {
            $this->logApiError('ReportCardGenerate::preview', uniqid('rcp_', true), $throwable);
            $this->response(500, 'Unable to render report card preview.', null, [
                ['field' => null, 'message' => 'Internal error.']
            ]);
            return;
        }

        header('Content-Type: text/html; charset=UTF-8');
        echo $html;
        exit;
    }

    /**
     * Synchronous single-student PDF, snapshot-aware. Reuses
     * generateSingleStudentSync() (the same path generate() takes for a
     * single student_id), so the file lands at the exact path a completed
     * bulk job would have produced - GET
     * api/exam/ReportCardGenerate/pdf/{studentId}?exam_id=X[&force=1].
     */
    public function pdf(int $studentId): void
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
        $fkAdminId = $this->BranchModel->getFkAdminIdFromMaster($branchID);
        $createdBy = (string) $jwtData['ID'];

        $examId = (int) $this->input->get('exam_id');
        $forceRegenerate = !empty($this->input->get('force'));

        if ($examId <= 0) {
            $this->response(422, 'exam_id is required.', null, [
                ['field' => 'exam_id', 'message' => 'exam_id is required.']
            ]);
            return;
        }

        if ($fkAdminId === null) {
            $this->response(422, 'Unable to resolve tenant admin for this branch.', null, [
                ['field' => null, 'message' => 'Unable to resolve tenant admin for this branch.']
            ]);
            return;
        }

        $student = $this->resolveStudentClass($branchID, $studentId);
        if ($student === null) {
            $this->response(404, 'Student not found.', null, [
                ['field' => 'student_id', 'message' => 'Not found.']
            ]);
            return;
        }

        try {
            $examContext = $this->resolveExamContext($examId, $branchID);
            $result = $this->generateSingleStudentSync(
                $fkAdminId,
                $branchID,
                $createdBy,
                $examContext['legacyExamId'],
                $student['class_id'],
                $student['section_id'],
                $studentId,
                $examContext['examType'],
                $forceRegenerate
            );
        } catch (InvalidArgumentException $exception) {
            $this->response(422, $exception->getMessage(), null, [
                ['field' => null, 'message' => $exception->getMessage()]
            ]);
            return;
        } catch (Throwable $throwable) {
            $this->logApiError('ReportCardGenerate::pdf', uniqid('rcpdf_', true), $throwable);
            $this->response(500, 'Unable to generate report card PDF.', null, [
                ['field' => null, 'message' => 'Internal error.']
            ]);
            return;
        }

        $record = $result['record'];
        if ($record === null || $record['status'] !== 'generated' || empty($record['file_path'])) {
            $this->response(500, 'Report card PDF was not generated.', null, [
                ['field' => null, 'message' => $record['error_message'] ?? 'Unknown error.']
            ]);
            return;
        }

        $fullPath = FCPATH . $record['file_path'];
        if (!is_file($fullPath)) {
            $this->response(404, 'Report card file not found on disk.', null, [
                ['field' => 'student_id', 'message' => 'Not found.']
            ]);
            return;
        }

        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . basename($fullPath) . '"');
        header('Content-Length: ' . filesize($fullPath));
        readfile($fullPath);
        exit;
    }

    /**
     * generate()'s branch for a request naming one student_id: runs
     * synchronously (no queue publish) and responds immediately, per the
     * "don't send a single student to the background worker" requirement.
     */
    private function generateSingleAndRespond(
        int $fkAdminId,
        int $branchId,
        string $createdBy,
        int $examId,
        int $classId,
        ?int $sectionId,
        int $studentId,
        string $examType,
        bool $forceRegenerate
    ): void {
        try {
            $result = $this->generateSingleStudentSync(
                $fkAdminId,
                $branchId,
                $createdBy,
                $examId,
                $classId,
                $sectionId,
                $studentId,
                $examType,
                $forceRegenerate
            );
        } catch (InvalidArgumentException $exception) {
            $this->response(422, $exception->getMessage(), null, [
                ['field' => 'class_id', 'message' => $exception->getMessage()]
            ]);
            return;
        } catch (Throwable $throwable) {
            $this->logApiError('ReportCardGenerate::generateSingleAndRespond', uniqid('rcg_', true), $throwable);
            $this->response(500, 'Unable to generate report card.', null, [
                ['field' => null, 'message' => 'Internal error.']
            ]);
            return;
        }

        $record = $result['record'];
        if ($record === null || $record['status'] !== 'generated') {
            $this->response(500, 'Report card generation failed.', ['job_id' => $result['job_id']], [
                ['field' => null, 'message' => $record['error_message'] ?? 'Unknown error.']
            ]);
            return;
        }

        $this->response(200, 'Report card generated.', [
            'job_id' => $result['job_id'],
            'status' => 'generated',
            'download_url' => 'api/exam/ReportCardGenerate/download/' . $result['job_id'] . '/' . $studentId
        ], []);
    }

    /**
     * Executes one student's generation in-process (never published to
     * RabbitMQ) while still recording it through the existing
     * BackgroundJobService as a one-item job, so it produces the same
     * job_id/ledger/download_url shape the bulk path does. Shared by
     * generate()'s single-student branch and pdf().
     *
     * @return array{job_id:string,record:array<string,mixed>|null}
     */
    private function generateSingleStudentSync(
        int $fkAdminId,
        int $branchId,
        string $createdBy,
        int $examId,
        int $classId,
        ?int $sectionId,
        int $studentId,
        string $examType,
        bool $forceRegenerate
    ): array {
        $dedupeContext = [
            'exam_id' => $examId,
            'class_id' => $classId,
            'section_id' => $sectionId,
            'student_id' => $studentId
        ];

        $result = $this->backgroundjobservice->createJob(
            $fkAdminId,
            $branchId,
            self::JOB_TYPE,
            self::QUEUE_NAME,
            $dedupeContext,
            ['exam_id' => $examId, 'class_id' => $classId, 'student_id' => $studentId],
            1,
            $createdBy
        );

        $job = $result['job'];
        $jobId = (string) $job['job_id'];

        if (!$result['created']) {
            return ['job_id' => $jobId, 'record' => $this->ReportCardModel->findByJobAndStudent($jobId, $studentId)];
        }

        try {
            $this->reportcardgenerationservice->generateForStudent(
                $jobId,
                $branchId,
                $examId,
                $classId,
                $sectionId,
                $studentId,
                $examType,
                $forceRegenerate
            );
            $this->backgroundjobservice->recordSuccess($jobId);
        } catch (InvalidArgumentException $exception) {
            $this->backgroundjobservice->recordFailure($jobId, 'student', (string) $studentId, 1, null, $exception->getMessage());
            throw $exception;
        } catch (Throwable $throwable) {
            $this->backgroundjobservice->recordFailure($jobId, 'student', (string) $studentId, 1, null, $throwable->getMessage());
            throw $throwable;
        }

        return ['job_id' => $jobId, 'record' => $this->ReportCardModel->findByJobAndStudent($jobId, $studentId)];
    }

    /**
     * @return array{class_id:int,section_id:?int}|null
     */
    private function resolveStudentClass(int $branchId, int $studentId): ?array
    {
        $rows = $this->ExamModel->getstudentdatabyIDs($branchId, $studentId);
        $row = $rows[0] ?? null;

        if ($row === null) {
            return null;
        }

        return [
            'class_id' => (int) $row['class_id'],
            'section_id' => isset($row['section_id']) ? (int) $row['section_id'] : null
        ];
    }

    /**
     * @param array<string,mixed> $job
     * @param array<int,int> $studentIds
     */
    private function dispatchStudentJobs(
        array $job,
        array $studentIds,
        int $examId,
        int $classId,
        ?int $sectionId,
        string $examType,
        bool $forceRegenerate
    ): void {
        $items = [];
        foreach ($studentIds as $studentId) {
            $items[] = [
                'item_type' => 'student',
                'item_id' => (string) $studentId,
                'payload' => [
                    'job_id' => $job['job_id'],
                    'student_id' => $studentId,
                    'exam_id' => $examId,
                    'class_id' => $classId,
                    'section_id' => $sectionId,
                    'exam_type' => $examType,
                    'force_regenerate' => $forceRegenerate
                ]
            ];
        }

        try {
            $this->backgroundjobservice->publishItems($job, self::JOB_TYPE, $items);
        } catch (Throwable $throwable) {
            $this->logApiError('ReportCardGenerate::dispatchStudentJobs', uniqid('rcg_', true), $throwable);
            $this->response(500, 'Report card job created but failed to dispatch.', [
                'job_id' => $job['job_id'],
                'status' => 'failed'
            ], [['field' => null, 'message' => 'Internal error.']]);
            return;
        }

        $this->response(200, 'Report card generation started.', [
            'job_id' => $job['job_id'],
            'status' => $job['status']
        ], []);
    }

    /**
     * @return array<int,int>
     */
    private function resolveRoster(int $branchId, int $sessionId, int $classId, ?int $sectionId, ?int $studentId): array
    {
        $this->db
            ->select('student_session.student_id')
            ->distinct()
            ->from('student_session')
            ->join('classes', 'classes.id = student_session.class_id')
            ->where('student_session.class_id', $classId)
            ->where('classes.fk_branchID', $branchId)
            ->where('student_session.current_status', 'Active');

        if ($sessionId > 0) {
            $this->db->where('student_session.session_id', $sessionId);
        }

        if ($sectionId !== null) {
            $this->db->where('student_session.section_id', $sectionId);
        }

        if ($studentId !== null) {
            $this->db->where('student_session.student_id', $studentId);
        }

        $rows = $this->db->get()->result_array();

        return array_map(static fn (array $row): int => (int) $row['student_id'], $rows);
    }

    /**
     * @param array<string,mixed> $params
     * @return array<int,array<string,string|null>>
     */
    private function validateParams(array $params): array
    {
        $errors = [];
        if (empty($params['exam_id'])) {
            $errors[] = ['field' => 'exam_id', 'message' => 'exam_id is required.'];
        }
        if (empty($params['class_id'])) {
            $errors[] = ['field' => 'class_id', 'message' => 'class_id is required.'];
        }
        return $errors;
    }
}
