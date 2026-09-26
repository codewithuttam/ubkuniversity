<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Renders and stores report cards for a reportable exam node. Everything
 * template-related is the existing pipeline (marksheet_template JSON ->
 * ReportCardRenderer -> Dompdf); this class only resolves the node's
 * template, asks ExamReportDataProvider for the data, and writes files.
 *
 * Files land at uploads/exammgmt_report/{branch}/{exam}/{student}.pdf and
 * are only ever served through an authenticated controller endpoint (they
 * carry student PII), never as a static URL.
 */
class ExamReportService
{
    private const UPLOAD_BASE = 'uploads/exammgmt_report/';

    /** @var CI_Controller */
    private $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->database();
        $this->ci->load->helper('Generate_pdf_helper');
        $this->ci->load->library('ReportCardRenderer');
        $this->ci->load->library('reportcard/LegacyExamRepository');
        $this->ci->load->library('exammgmt/ExamTreeService');
        $this->ci->load->library('exammgmt/ExamReportDataProvider');
    }

    /**
     * @param array<int,int> $studentIds
     * @return array<int,array<string,mixed>> studentId => reportData
     */
    public function data(int $examId, int $branchId, array $studentIds): array
    {
        $exam = $this->requireReportable($examId, $branchId);

        return $this->ci->examreportdataprovider->build($examId, $branchId, $studentIds, $this->template($exam));
    }

    public function previewHtml(int $examId, int $branchId, int $studentId): string
    {
        $exam = $this->requireReportable($examId, $branchId);
        $this->assertStudentInClass($exam, $branchId, $studentId);

        $template = $this->template($exam);
        $data = $this->ci->examreportdataprovider->build($examId, $branchId, [$studentId], $template);

        return $this->ci->reportcardrenderer->renderHtml($template, $data[$studentId]);
    }

    /**
     * @return string path relative to FCPATH
     */
    public function generatePdf(int $examId, int $branchId, int $studentId): string
    {
        $exam = $this->requireGeneratable($examId, $branchId);
        $this->assertStudentInClass($exam, $branchId, $studentId);

        $template = $this->template($exam);
        $data = $this->ci->examreportdataprovider->build($examId, $branchId, [$studentId], $template);

        return $this->writePdf($template, $data[$studentId], $examId, $branchId, $studentId);
    }

    /**
     * Force-generate: renders the PDFs inside the current request instead
     * of through the background worker, so it always runs the code that is
     * deployed right now (a long-running worker keeps whatever code it was
     * started with until it is restarted). Template and exam data are
     * loaded once for the whole batch; one student failing does not stop
     * the rest.
     *
     * @param array<int,int> $studentIds already limited to the exam's class roster
     * @return array{total:int,generated:array<int,int>,failed:array<int,array{student_id:int,message:string}>}
     */
    public function forceGenerate(int $examId, int $branchId, array $studentIds): array
    {
        $exam = $this->requireGeneratable($examId, $branchId);
        $template = $this->template($exam);
        $data = $this->ci->examreportdataprovider->build($examId, $branchId, $studentIds, $template);

        $generated = [];
        $failed = [];
        foreach ($studentIds as $studentId) {
            try {
                $this->writePdf($template, $data[$studentId], $examId, $branchId, $studentId);
                $generated[] = $studentId;
            } catch (Throwable $throwable) {
                log_message('error', sprintf('ExamReport force-generate exam %d student %d: %s', $examId, $studentId, $throwable->getMessage()));
                $failed[] = [
                    'student_id' => $studentId,
                    'message' => $throwable instanceof InvalidArgumentException ? $throwable->getMessage() : 'Internal error.'
                ];
            }
        }

        return ['total' => count($studentIds), 'generated' => $generated, 'failed' => $failed];
    }

    /**
     * @param array<string,mixed> $template
     * @param array<string,mixed> $reportData
     * @return string path relative to FCPATH
     */
    private function writePdf(array $template, array $reportData, int $examId, int $branchId, int $studentId): string
    {
        $html = $this->ci->reportcardrenderer->renderHtml($template, $reportData);

        $savePath = self::UPLOAD_BASE . $branchId . '/' . $examId . '/';
        $fileName = $studentId . '.pdf';

        $pdfHelper = new Generate_pdf_helper();
        $pdfHelper->html_to_pdf($html, $savePath, $fileName);

        return $savePath . $fileName;
    }

    /**
     * Active student ids for the exam's class (optionally one section) -
     * what a bulk generate fans out over.
     *
     * @return array<int,int>
     */
    public function rosterIds(int $examId, int $branchId, int $sectionId = 0): array
    {
        $exam = $this->ci->examtreeservice->requireExam($examId, $branchId);
        $roster = $this->ci->legacyexamrepository->classSectionRoster($branchId, (int) $exam['class_id'], $sectionId, (int) $exam['session_id']);

        return array_map(static fn (array $student): int => (int) $student['id'], $roster);
    }

    /**
     * @return array<int,array{student_id:int,generated:bool,generated_at:?string}>
     */
    public function fileStatus(int $examId, int $branchId, int $sectionId = 0): array
    {
        $status = [];
        foreach ($this->rosterIds($examId, $branchId, $sectionId) as $studentId) {
            $path = FCPATH . self::UPLOAD_BASE . $branchId . '/' . $examId . '/' . $studentId . '.pdf';
            $exists = is_file($path);

            $status[] = [
                'student_id' => $studentId,
                'generated' => $exists,
                'generated_at' => $exists ? date('Y-m-d H:i:s', (int) filemtime($path)) : null
            ];
        }

        return $status;
    }

    /**
     * @return string absolute path of an existing generated PDF
     */
    public function existingPdf(int $examId, int $branchId, int $studentId): string
    {
        $this->ci->examtreeservice->requireExam($examId, $branchId);
        $path = FCPATH . self::UPLOAD_BASE . $branchId . '/' . $examId . '/' . $studentId . '.pdf';

        if (!is_file($path)) {
            throw new InvalidArgumentException('That report card has not been generated yet.');
        }

        return $path;
    }

    /**
     * @return array<string,mixed>
     */
    private function requireReportable(int $examId, int $branchId): array
    {
        $exam = $this->ci->examtreeservice->requireExam($examId, $branchId);

        if ((int) $exam['is_reportable'] !== 1) {
            throw new InvalidArgumentException(sprintf('Exam "%s" is not marked reportable.', $exam['name']));
        }

        return $exam;
    }

    /**
     * @return array<string,mixed>
     */
    private function requireGeneratable(int $examId, int $branchId): array
    {
        $exam = $this->requireReportable($examId, $branchId);

        if (!in_array($exam['status'], ['ready', 'published', 'locked'], true)) {
            throw new InvalidArgumentException(sprintf('Exam "%s" is still a draft - run the readiness check before generating report cards.', $exam['name']));
        }

        return $exam;
    }

    /**
     * @param array<string,mixed> $exam
     */
    private function assertStudentInClass(array $exam, int $branchId, int $studentId): void
    {
        if (!$this->ci->legacyexamrepository->studentInClassSection($branchId, $studentId, (int) $exam['class_id'], 0, (int) $exam['session_id'])) {
            throw new InvalidArgumentException(sprintf('Student %d is not an active student of this exam\'s class.', $studentId));
        }
    }

    /**
     * @param array<string,mixed> $exam
     * @return array{template_id:int,name:string,temp_json:array<string,mixed>}
     */
    private function template(array $exam): array
    {
        if ($exam['fk_template_id'] === null) {
            throw new InvalidArgumentException(sprintf('Exam "%s" has no report-card template chosen.', $exam['name']));
        }

        $row = $this->ci->db
            ->select('id, name, temp_json')
            ->from('marksheet_template')
            ->where('id', (int) $exam['fk_template_id'])
            ->limit(1)
            ->get()
            ->row_array();

        if (!$row) {
            throw new InvalidArgumentException(sprintf('Report-card template %d no longer exists.', (int) $exam['fk_template_id']));
        }

        $decoded = json_decode(trim((string) ($row['temp_json'] ?? '')), true);
        if (!is_array($decoded)) {
            throw new InvalidArgumentException(sprintf('Template "%s" has no valid temp_json.', $row['name']));
        }

        return ['template_id' => (int) $row['id'], 'name' => (string) $row['name'], 'temp_json' => $decoded];
    }
}
