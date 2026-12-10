<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityResultService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * Result processing, publication, release and revisions API (module U5c,
 * E5c-Q1..Q7).
 * Routes: application/config/routes.php (api/university/exam-sessions/{id}/result-batches..., result-batches, results, result-revisions).
 * Docs: docs/api/university-module/results.md.
 * Exam office: everything. HOD / dean: read results of programmes in their
 * scope. Needs tenant migration 20261208_011.
 */
class ExamResults extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_exam_results';
    private ?UniversityResultService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityResultModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/exam-sessions/{id}/result-batches */
    public function cohorts(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->cohorts($actor, (int) $id), 'Result batches.', self::CONTEXT);
    }

    /** GET api/university/exam-sessions/{id}/result-batches/check?programme_id=&semester_no= */
    public function check(string $id)
    {
        $filters = $this->query(['programme_id', 'semester_no']);
        $this->handle('GET', fn (array $actor) => $this->service()->check($actor, (int) $id, $filters), 'Result check.', self::CONTEXT);
    }

    /** POST api/university/exam-sessions/{id}/result-batches/process {programme_id, semester_no} */
    public function process(string $id)
    {
        @set_time_limit(300);
        $this->handle('POST', fn (array $actor) => $this->service()->process($actor, (int) $id, $this->body()), 'Results processed.', self::CONTEXT);
    }

    /** GET api/university/result-batches/{id} */
    public function batch(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->batchDetail($actor, (int) $id), 'Result batch.', self::CONTEXT);
    }

    /** GET api/university/result-batches/{id}/register?format=json|csv|pdf */
    public function register(string $id)
    {
        $format = (string) $this->input->get('format', true);
        $this->handle('GET', function (array $actor) use ($id, $format) {
            $out = $this->service()->register($actor, (int) $id, in_array($format, ['csv', 'pdf'], true) ? $format : 'json');
            if (isset($out['file'])) {
                $this->sendFile($out['file'], $out['filename'], $out['mime']);
            }

            return $out;
        }, 'Result register.', self::CONTEXT);
    }

    /** GET api/university/result-batches/{id}/summary */
    public function summary(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->summary($actor, (int) $id), 'Result summary.', self::CONTEXT);
    }

    /** POST api/university/result-batches/{id}/submit */
    public function submit(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->submit($actor, (int) $id), 'Results submitted for publication.', self::CONTEXT);
    }

    /** GET api/university/results?session_id=&programme_id=&semester_no=&status=&batch_id= */
    public function index()
    {
        $filters = $this->query(['session_id', 'programme_id', 'semester_no', 'status', 'batch_id']);
        $this->handle('GET', fn (array $actor) => $this->service()->results($actor, $filters), 'Results.', self::CONTEXT);
    }

    /** GET api/university/results/{id} */
    public function result(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->resultDetail($actor, (int) $id), 'Result.', self::CONTEXT);
    }

    /** POST api/university/results/{id}/release {reason} */
    public function release(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->release($actor, (int) $id, $this->body()), 'Result released.', self::CONTEXT);
    }

    /** GET api/university/students/{id}/results */
    public function student(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->studentResults($actor, (int) $id), 'Student results.', self::CONTEXT);
    }

    /** GET api/university/result-revisions?status=&session_id= | POST {result_id, form_course_id, field, paper_id|component_id, new_value, reason} */
    public function revisions()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createRevision($actor, $this->body()), 'Result revision created.', self::CONTEXT);

            return;
        }
        $filters = $this->query(['status', 'session_id']);
        $this->handle('GET', fn (array $actor) => $this->service()->revisions($actor, $filters), 'Result revisions.', self::CONTEXT);
    }

    /** POST api/university/result-revisions/{id}/(submit|cancel) */
    public function revisionAction(string $id, string $action)
    {
        $this->handle('POST', fn (array $actor) => $action === 'submit'
            ? $this->service()->submitRevision($actor, (int) $id)
            : $this->service()->cancelRevision($actor, (int) $id), 'Result revision updated.', self::CONTEXT);
    }

    private function query(array $keys): array
    {
        $out = [];
        foreach ($keys as $key) {
            $out[$key] = $this->input->get($key, true);
        }

        return $out;
    }

    private function service(): UniversityResultService
    {
        if ($this->service === null) {
            require_once APPPATH . 'libraries/certificates/CertificatePdfService.php';
            $this->config->load('certificates', true);
            $config = (array) $this->config->item('certificates');
            $this->service = new UniversityResultService(
                $this->UniversityResultModel,
                new UniversityScopeService($this->UniversityScopeModel),
                $this->buildWorkflowService(),
                new CertificatePdfService((string) ($config['certificate_storage_root'] ?? (APPPATH . 'cache/univexam'))),
                $this->auditCallback()
            );
        }

        return $this->service;
    }
}
