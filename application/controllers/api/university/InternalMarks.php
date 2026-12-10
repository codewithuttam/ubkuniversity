<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityExamInternalService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * Internal-assessment sheets API (module U5b, E5b-Q8).
 * Routes: application/config/routes.php (api/university/internal-sheets ...).
 * Docs: docs/api/university-module/exam-marks.md.
 * Teachers: the sheets of the courses they teach. Unit scope holders: the
 * sheets in their scope. Exam office: generate and unlock.
 * Needs tenant migration 20261208_010.
 */
class InternalMarks extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_internal_marks';
    private ?UniversityExamInternalService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityExamMarksModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/internal-sheets?academy_year_id=&course_id=&class_id=&term=&status=&mine=1 */
    public function index()
    {
        $filters = $this->query(['academy_year_id', 'course_id', 'class_id', 'term', 'status', 'mine']);
        $this->handle('GET', fn (array $actor) => $this->service()->sheets($actor, $filters), 'Internal-marks sheets.', self::CONTEXT);
    }

    /** POST api/university/internal-sheets/generate */
    public function generate()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->generate($actor, $this->body()), 'Internal-marks sheets generated.', self::CONTEXT);
    }

    /** GET | PUT api/university/internal-sheets/{id} */
    public function sheet(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateSheet($actor, (int) $id, $this->body()), 'Sheet updated.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->sheetDetail($actor, (int) $id), 'Internal-marks sheet.', self::CONTEXT);
    }

    /** PUT api/university/internal-sheets/{id}/components {components: [...]} */
    public function components(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->saveComponents($actor, (int) $id, $this->body()), 'Components saved.', self::CONTEXT);
    }

    /** PUT api/university/internal-sheets/{id}/marks {rows: [...]} */
    public function marks(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->saveMarks($actor, (int) $id, $this->body()), 'Internal marks saved.', self::CONTEXT);
    }

    /** GET api/university/internal-sheets/{id}/template -> text/csv */
    public function template(string $id)
    {
        $this->handle('GET', function (array $actor) use ($id) {
            $file = $this->service()->template($actor, (int) $id);
            $this->sendFile($file['csv'], $file['filename'], 'text/csv; charset=utf-8');
        }, '', self::CONTEXT);
    }

    /** POST api/university/internal-sheets/{id}/import {csv} */
    public function import(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->import($actor, (int) $id, $this->body()), 'Internal marks imported.', self::CONTEXT);
    }

    /** POST api/university/internal-sheets/{id}/submit */
    public function submit(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->submit($actor, (int) $id), 'Sheet submitted for approval.', self::CONTEXT);
    }

    /** POST api/university/internal-sheets/{id}/unlock {reason} */
    public function unlock(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->unlock($actor, (int) $id, $this->body()), 'Sheet unlocked.', self::CONTEXT);
    }

    private function query(array $keys): array
    {
        $out = [];
        foreach ($keys as $key) {
            $out[$key] = $this->input->get($key, true);
        }

        return $out;
    }

    private function service(): UniversityExamInternalService
    {
        if ($this->service === null) {
            $this->service = new UniversityExamInternalService(
                $this->UniversityExamMarksModel,
                new UniversityScopeService($this->UniversityScopeModel),
                $this->buildWorkflowService(),
                $this->auditCallback()
            );
        }

        return $this->service;
    }
}
