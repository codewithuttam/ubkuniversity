<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityFacultyLeaveService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * U11a long leave: study leave, sabbatical, extraordinary leave, deputation, lien (M4 uni_fac_special_leave).
 * Routes: api/university/special-leaves*, my-special-leaves. Docs: docs/api/university-module/faculty-career.md. Needs tenant migration 20261210_022.
 */
class FacultyLeaves extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_faculty_leaves';
    private ?UniversityFacultyLeaveService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityFacultyModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/special-leaves?staff_id=&status=&leave_kind=&on_date= | POST */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->create($actor, $this->body()), 'Long leave drafted.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->leaves($actor, $this->filters()), 'Long leave.', self::CONTEXT);
    }

    /** GET api/university/my-special-leaves */
    public function mine()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->leaves($actor, $this->filters(), true), 'My long leave.', self::CONTEXT);
    }

    /** GET | PUT api/university/special-leaves/{id} */
    public function leave(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->update($actor, (int) $id, $this->body()), 'Long leave saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->leave($actor, (int) $id), 'Long leave.', self::CONTEXT);
    }

    /** POST api/university/special-leaves/{id}/(submit|cancel|return) */
    public function action(string $id, string $action)
    {
        $messages = ['submit' => 'Long leave sent for approval.', 'cancel' => 'Long leave cancelled.', 'return' => 'Return to duty recorded.'];
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'submit':
                    return $this->service()->submit($actor, (int) $id);
                case 'cancel':
                    return $this->service()->cancel($actor, (int) $id);
                default:
                    return $this->service()->recordReturn($actor, (int) $id, $this->body());
            }
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

    private function filters(): array
    {
        $filters = [];
        foreach (['staff_id', 'status', 'leave_kind', 'on_date'] as $k) {
            $filters[$k] = $this->input->get($k, true);
        }

        return $filters;
    }

    private function service(): UniversityFacultyLeaveService
    {
        return $this->service ??= new UniversityFacultyLeaveService($this->UniversityFacultyModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback(),
            $this->buildWorkflowService());
    }
}
