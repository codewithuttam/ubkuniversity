<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityCurriculumService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * University course catalogue and programme schemes API (module U2).
 * Routes: application/config/routes.php (api/university/...).
 * Docs: docs/api/university-module/curriculum.md.
 * Reads: admin and staff. Writes and submission: branch administrator (service).
 * Needs tenant migrations 20261206_005 and 006 (503 until they have run).
 */
class Curriculum extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_curriculum';
    private ?UniversityCurriculumService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityCurriculumModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/courses?q=&course_type=&org_unit_id=&status= | POST */
    public function courses()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createCourse($actor, $this->body()), 'Course created.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->courses($actor, [
            'q'           => $this->input->get('q', true),
            'course_type' => $this->input->get('course_type', true),
            'org_unit_id' => $this->input->get('org_unit_id', true),
            'status'      => $this->input->get('status', true),
        ]), 'Courses.', self::CONTEXT);
    }

    /** GET | PUT | DELETE api/university/courses/{id} */
    public function course(string $id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateCourse($actor, (int) $id, $this->body()), 'Course updated.', self::CONTEXT);

            return;
        }
        if ($method === 'DELETE') {
            $this->handle('DELETE', fn (array $actor) => $this->service()->deleteCourse($actor, (int) $id), 'Course deleted.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->courseDetail($actor, (int) $id), 'Course.', self::CONTEXT);
    }

    /** GET api/university/schemes?programme_id=&regulation_id=&status= | POST */
    public function schemes()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createScheme($actor, $this->body()), 'Scheme created.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->schemes($actor, [
            'programme_id'  => $this->input->get('programme_id', true),
            'regulation_id' => $this->input->get('regulation_id', true),
            'status'        => $this->input->get('status', true),
        ]), 'Schemes.', self::CONTEXT);
    }

    /** GET | PUT | DELETE api/university/schemes/{id} */
    public function scheme(string $id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateScheme($actor, (int) $id, $this->body()), 'Scheme updated.', self::CONTEXT);

            return;
        }
        if ($method === 'DELETE') {
            $this->handle('DELETE', fn (array $actor) => $this->service()->deleteScheme($actor, (int) $id), 'Scheme deleted.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->schemeDetail($actor, (int) $id), 'Scheme.', self::CONTEXT);
    }

    /** POST api/university/schemes/{id}/{submit|archive|copy|close} */
    public function schemeAction(string $id, string $action)
    {
        $messages = ['submit' => 'Scheme submitted for approval.', 'archive' => 'Scheme archived.', 'copy' => 'Scheme copied.', 'close' => 'Scheme closed to later batches.'];
        if (!isset($messages[$action])) {
            $this->response(404, 'Unknown action.', null, [['field' => null, 'message' => 'Unknown action.', 'code' => 'NOT_FOUND']]);

            return;
        }
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'submit':
                    return $this->service()->submitScheme($actor, (int) $id);
                case 'archive':
                    return $this->service()->archiveScheme($actor, (int) $id);
                case 'copy':
                    return $this->service()->copyScheme($actor, (int) $id, $this->body());
                default:
                    return $this->service()->closeSchemeBatches($actor, (int) $id, $this->body());
            }
        }, $messages[$action], self::CONTEXT);
    }

    private function service(): UniversityCurriculumService
    {
        if ($this->service === null) {
            $this->service = new UniversityCurriculumService($this->UniversityCurriculumModel, $this->buildWorkflowService(), $this->auditCallback());
        }

        return $this->service;
    }
}
