<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityExamEvaluationService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * Coding, valuation, practical marks, moderation and the marks register API
 * (module U5b, E5b-Q6..Q10).
 * Routes: application/config/routes.php (api/university/exam-sessions/{id}/marks..., exam-bundles ...).
 * Docs: docs/api/university-module/exam-marks.md.
 * Exam office: everything. Evaluators: their own bundles. Practical examiners:
 * the practical sheet of their paper. Needs tenant migration 20261208_010.
 */
class ExamEvaluation extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_exam_evaluation';
    private ?UniversityExamEvaluationService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityExamMarksModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET | PUT api/university/exam-sessions/{id}/marks-settings */
    public function settings(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->saveMarksSettings($actor, (int) $id, $this->body()), 'Marks settings saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->marksSettings($actor, (int) $id), 'Marks settings.', self::CONTEXT);
    }

    /** POST api/university/exam-sessions/{id}/papers/{paperId}/code */
    public function code(string $id, string $paperId)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->codePaper($actor, (int) $id, (int) $paperId), 'Answer books coded.', self::CONTEXT);
    }

    /** GET api/university/exam-sessions/{id}/papers/{paperId}/answer-books?key=1 */
    public function answerBooks(string $id, string $paperId)
    {
        $filters = $this->query(['key']);
        $this->handle('GET', fn (array $actor) => $this->service()->answerBooks($actor, (int) $id, (int) $paperId, $filters), 'Answer books.', self::CONTEXT);
    }

    /** GET api/university/exam-sessions/{id}/papers/{paperId}/sticker-list */
    public function stickers(string $id, string $paperId)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->stickerList($actor, (int) $id, (int) $paperId), 'Dummy-number sticker list.', self::CONTEXT);
    }

    /** GET api/university/exam-sessions/{id}/papers/{paperId}/bundles */
    public function bundles(string $id, string $paperId)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->bundles($actor, (int) $id, (int) $paperId), 'Bundles.', self::CONTEXT);
    }

    /** GET api/university/exam-bundles/{id} — the valuation sheet */
    public function bundle(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->bundleSheet($actor, (int) $id), 'Valuation sheet.', self::CONTEXT);
    }

    /** POST api/university/exam-bundles/{id}/assign {appointment_id} */
    public function assign(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->assignBundle($actor, (int) $id, $this->body()), 'Bundle assigned.', self::CONTEXT);
    }

    /** PUT api/university/exam-bundles/{id}/marks {marks: [...]} */
    public function bundleMarks(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->saveValuations($actor, (int) $id, $this->body()), 'Marks saved.', self::CONTEXT);
    }

    /** POST api/university/exam-bundles/{id}/submit */
    public function submitBundle(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->submitBundle($actor, (int) $id), 'Bundle submitted.', self::CONTEXT);
    }

    /** POST api/university/exam-bundles/{id}/reopen {reason} */
    public function reopenBundle(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->reopenBundle($actor, (int) $id, $this->body()), 'Bundle reopened.', self::CONTEXT);
    }

    /** GET api/university/my-exam-bundles */
    public function myBundles()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->myBundles($actor), 'My valuation bundles.', self::CONTEXT);
    }

    /** GET | PUT api/university/exam-sessions/{id}/papers/{paperId}/practical */
    public function practical(string $id, string $paperId)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->savePractical($actor, (int) $id, (int) $paperId, $this->body()), 'Practical marks saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->practicalSheet($actor, (int) $id, (int) $paperId), 'Practical marks sheet.', self::CONTEXT);
    }

    /** POST api/university/exam-sessions/{id}/papers/{paperId}/practical/confirm {appointment_id? (exam office)} */
    public function confirmPractical(string $id, string $paperId)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->confirmPractical($actor, (int) $id, (int) $paperId, $this->body()), 'Practical marks confirmed.', self::CONTEXT);
    }

    /** POST api/university/exam-sessions/{id}/papers/{paperId}/moderation {method, value, reason} */
    public function moderation(string $id, string $paperId)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->requestModeration($actor, (int) $id, (int) $paperId, $this->body()), 'Moderation submitted for approval.', self::CONTEXT);
    }

    /** GET api/university/exam-sessions/{id}/moderations */
    public function moderations(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->moderations($actor, (int) $id), 'Moderations.', self::CONTEXT);
    }

    /** POST api/university/exam-sessions/{id}/papers/{paperId}/lock */
    public function lock(string $id, string $paperId)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->lockPaper($actor, (int) $id, (int) $paperId), 'Marks locked.', self::CONTEXT);
    }

    /** GET api/university/exam-sessions/{id}/marks?course_id=&programme_id=&status=&page=&per_page= */
    public function marks(string $id)
    {
        $filters = $this->query(['course_id', 'programme_id', 'status', 'page', 'per_page']);
        $this->handle('GET', fn (array $actor) => $this->service()->marks($actor, (int) $id, $filters), 'Marks.', self::CONTEXT);
    }

    /** POST api/university/exam-sessions/{id}/marks/change {paper_id, form_course_id, marks, reason} */
    public function change(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->changeMark($actor, (int) $id, $this->body()), 'Mark changed.', self::CONTEXT);
    }

    /** GET api/university/exam-sessions/{id}/marks/changes?form_course_id= */
    public function changes(string $id)
    {
        $filters = $this->query(['form_course_id']);
        $this->handle('GET', fn (array $actor) => $this->service()->changeLog($actor, (int) $id, $filters), 'Mark change log.', self::CONTEXT);
    }

    /** GET api/university/exam-sessions/{id}/marks-progress */
    public function progress(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->progress($actor, (int) $id), 'Marks progress.', self::CONTEXT);
    }

    private function query(array $keys): array
    {
        $out = [];
        foreach ($keys as $key) {
            $out[$key] = $this->input->get($key, true);
        }

        return $out;
    }

    private function service(): UniversityExamEvaluationService
    {
        if ($this->service === null) {
            $this->service = new UniversityExamEvaluationService(
                $this->UniversityExamMarksModel,
                new UniversityScopeService($this->UniversityScopeModel),
                $this->buildWorkflowService(),
                $this->auditCallback()
            );
        }

        return $this->service;
    }
}
