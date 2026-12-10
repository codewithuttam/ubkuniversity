<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityProgrammeService.php';
require_once APPPATH . 'libraries/university/UniversityCurriculumService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * University programmes, class mapping and regulations API (module U2).
 * Routes: application/config/routes.php (api/university/...).
 * Docs: docs/api/university-module/curriculum.md.
 * Reads: admin and staff. Writes and submission: branch administrator (service).
 * Needs tenant migration 20261206_005 (503 until it has run).
 */
class Programmes extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_programmes';
    private ?UniversityProgrammeService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityCurriculumModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/curriculum-options */
    public function options()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->options($actor), 'Curriculum options.', self::CONTEXT);
    }

    /** GET api/university/programmes?status=&level=&org_unit_id= | POST */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createProgramme($actor, $this->body()), 'Programme created.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->programmes($actor, [
            'status'      => $this->input->get('status', true),
            'level'       => $this->input->get('level', true),
            'org_unit_id' => $this->input->get('org_unit_id', true),
        ]), 'Programmes.', self::CONTEXT);
    }

    /** GET | PUT | DELETE api/university/programmes/{id} */
    public function programme(string $id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateProgramme($actor, (int) $id, $this->body()), 'Programme updated.', self::CONTEXT);

            return;
        }
        if ($method === 'DELETE') {
            $this->handle('DELETE', fn (array $actor) => $this->service()->deleteProgramme($actor, (int) $id), 'Programme deleted.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->programmeDetail($actor, (int) $id), 'Programme.', self::CONTEXT);
    }

    /** PUT api/university/programmes/{id}/classes */
    public function classes(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->saveClassMap($actor, (int) $id, $this->body()), 'Class mapping saved.', self::CONTEXT);
    }

    /** GET api/university/regulations?status= | POST */
    public function regulations()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createRegulation($actor, $this->body()), 'Regulation created.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->regulations($actor, ['status' => $this->input->get('status', true)]), 'Regulations.', self::CONTEXT);
    }

    /** GET | PUT | DELETE api/university/regulations/{id} */
    public function regulation(string $id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateRegulation($actor, (int) $id, $this->body()), 'Regulation updated.', self::CONTEXT);

            return;
        }
        if ($method === 'DELETE') {
            $this->handle('DELETE', fn (array $actor) => $this->service()->deleteRegulation($actor, (int) $id), 'Regulation deleted.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->regulationDetail($actor, (int) $id), 'Regulation.', self::CONTEXT);
    }

    /** POST api/university/regulations/{id}/{submit|archive|new-version} */
    public function regulationAction(string $id, string $action)
    {
        $calls = [
            'submit'      => ['submitRegulation', 'Regulation submitted for approval.'],
            'archive'     => ['archiveRegulation', 'Regulation archived.'],
            'new-version' => ['newRegulationVersion', 'New draft version created.'],
        ];
        if (!isset($calls[$action])) {
            $this->response(404, 'Unknown action.', null, [['field' => null, 'message' => 'Unknown action.', 'code' => 'NOT_FOUND']]);

            return;
        }
        [$method, $message] = $calls[$action];
        $this->handle('POST', fn (array $actor) => $this->service()->{$method}($actor, (int) $id), $message, self::CONTEXT);
    }

    private function service(): UniversityProgrammeService
    {
        if ($this->service === null) {
            $this->service = new UniversityProgrammeService($this->UniversityCurriculumModel, $this->buildWorkflowService(), $this->auditCallback());
        }

        return $this->service;
    }
}
