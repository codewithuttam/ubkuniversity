<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Orchestrates one student's report-card generation: resolve template ->
 * get report data (snapshot-aware, see getReportData()) -> render HTML ->
 * render PDF (existing Generate_pdf_helper / Dompdf, the same pipeline
 * already proven for invoices in main_helper.php::send_invoice()) ->
 * record the result. Called by ReportCardGenerationHandler (one call per
 * queued job item) and directly by ReportCardGenerate for the synchronous
 * single-student flow.
 *
 * Idempotent by construction: ReportCardModel::upsertGenerated()/
 * upsertFailed() key on (job_id, student_id), so redelivering the same
 * message just regenerates and overwrites the same row/file.
 */
class ReportCardGenerationService
{
    private const UPLOAD_BASE = 'uploads/report_card/';

    /** @var CI_Controller */
    private $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->library('ReportCardTemplateResolver');
        $this->ci->load->library('ReportCardDataService');
        $this->ci->load->library('ReportCardRenderer');
        $this->ci->load->model('ReportCardModel');
        $this->ci->load->model('ReportCardSnapshotModel');
        $this->ci->load->helper('Generate_pdf_helper');
    }

    /**
     * "Calculate once, store the result, view many times": reuses a stored
     * snapshot when one exists for the same template (id + temp_json
     * content, via template_hash), skipping ReportCardDataService's
     * per-subject/per-column mark calculation entirely. A snapshot is
     * considered stale only by template change - marks/attendance edits
     * aren't auto-detected (checking them would mean re-running the same
     * expensive fetch this cache exists to avoid) so $forceRegenerate is
     * how a caller asks for a fresh calculation after editing marks.
     *
     * @param array{template_id:int,name:string,temp_json:array<string,mixed>} $template
     * @return array<string,mixed>
     */
    public function getReportData(
        int $branchId,
        int $examId,
        int $classId,
        ?int $sectionId,
        int $studentId,
        array $template,
        string $examType,
        bool $forceRegenerate = false
    ): array {
        // examType is folded into the cache key (not just temp_json content)
        // so snapshots built before exam_type-based group filtering existed
        // - or under a different exam_type - are treated as stale and
        // recalculated rather than silently reused.
        $templateHash = md5((string) json_encode($template['temp_json']) . '|examType=' . $examType);

        if (!$forceRegenerate) {
            $snapshot = $this->ci->ReportCardSnapshotModel->find($branchId, $examId, $studentId);

            if (
                $snapshot !== null
                && (int) $snapshot['fk_template_id'] === $template['template_id']
                && $snapshot['template_hash'] === $templateHash
            ) {
                log_message('info', sprintf(
                    'Report card snapshot reused for branch %d, exam %d, student %d.',
                    $branchId,
                    $examId,
                    $studentId
                ));

                return (array) json_decode((string) $snapshot['snapshot_json'], true);
            }
        }

        $reportData = $this->ci->reportcarddataservice->buildForStudent(
            $branchId,
            $examId,
            $classId,
            $studentId,
            $template,
            $examType
        );

        $this->ci->ReportCardSnapshotModel->upsert([
            'fk_branch_id' => $branchId,
            'fk_exam_id' => $examId,
            'class_id' => $classId,
            'section_id' => $sectionId,
            'student_id' => $studentId,
            'fk_template_id' => $template['template_id'],
            'template_hash' => $templateHash,
            'snapshot_json' => json_encode($reportData),
            'warnings_json' => json_encode($this->ci->reportcarddataservice->getWarnings()),
            'generated_at' => date('Y-m-d H:i:s')
        ]);

        log_message('info', sprintf(
            'Report card snapshot %s for branch %d, exam %d, student %d.',
            $forceRegenerate ? 'regenerated' : 'created',
            $branchId,
            $examId,
            $studentId
        ));

        return $reportData;
    }

    /**
     * @throws InvalidArgumentException template/data resolution failures (non-retryable)
     * @throws Throwable any other failure (retryable) - re-thrown after recording it
     */
    public function generateForStudent(
        string $jobId,
        int $branchId,
        int $examId,
        int $classId,
        ?int $sectionId,
        int $studentId,
        string $examType,
        bool $forceRegenerate = false
    ): void {
        $record = [
            'job_id' => $jobId,
            'fk_branch_id' => $branchId,
            'fk_exam_id' => $examId,
            'class_id' => $classId,
            'section_id' => $sectionId,
            'student_id' => $studentId,
            'fk_template_id' => 0
        ];

        try {
            $template = $this->ci->reportcardtemplateresolver->resolveForClass($classId);
            $record['fk_template_id'] = $template['template_id'];

            $reportData = $this->getReportData(
                $branchId,
                $examId,
                $classId,
                $sectionId,
                $studentId,
                $template,
                $examType,
                $forceRegenerate
            );

            $html = $this->ci->reportcardrenderer->renderHtml($template, $reportData);

            $savePath = self::UPLOAD_BASE . $branchId . '/' . $examId . '/';
            $fileName = $studentId . '.pdf';

            $pdfHelper = new Generate_pdf_helper();
            $pdfHelper->html_to_pdf($html, $savePath, $fileName);

            $this->ci->ReportCardModel->upsertGenerated(array_merge($record, [
                'file_path' => $savePath . $fileName,
                'file_name' => $fileName
            ]));
        } catch (Throwable $throwable) {
            $this->ci->ReportCardModel->upsertFailed(array_merge($record, [
                'error_message' => $throwable->getMessage()
            ]));

            throw $throwable;
        }
    }
}
