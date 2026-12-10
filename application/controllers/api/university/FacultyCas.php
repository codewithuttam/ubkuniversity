<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityFacultyCasService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * U11a CAS promotion: rules, eligibility, applications, scrutiny, committee and final approval (M4 uni_fac_cas).
 * Routes: api/university/cas-rules*, cas-eligibility*, cas-applications*, my-cas. Docs: docs/api/university-module/faculty-career.md. Needs tenant migration 20261210_022.
 */
class FacultyCas extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_faculty_cas';
    private ?UniversityFacultyCasService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityFacultyModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET | POST api/university/cas-rules */
    public function rules()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->saveRule($actor, null, $this->body()), 'CAS rule added.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->rules($actor), 'CAS rules.', self::CONTEXT);
    }

    /** POST api/university/cas-rules/sample */
    public function sample()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->sampleRules($actor), 'UGC 2018 CAS rules added. Check them and set the target designations.', self::CONTEXT);
    }

    /** PUT api/university/cas-rules/{id} */
    public function rule(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->saveRule($actor, (int) $id, $this->body()), 'CAS rule saved.', self::CONTEXT);
    }

    /** GET api/university/cas-eligibility?within_months=6 */
    public function eligibleList()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->eligibleList($actor, ['within_months' => $this->input->get('within_months', true)]), 'CAS eligibility.', self::CONTEXT);
    }

    /** GET api/university/cas-eligibility/{staff id} */
    public function eligibility(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->eligibility($actor, (int) $id), 'CAS eligibility.', self::CONTEXT);
    }

    /** GET api/university/cas-applications?staff_id=&status= | POST (apply) */
    public function applications()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->apply($actor, $this->body()), 'CAS application made.', self::CONTEXT);

            return;
        }
        $filters = ['staff_id' => $this->input->get('staff_id', true), 'status' => $this->input->get('status', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->applications($actor, $filters), 'CAS applications.', self::CONTEXT);
    }

    /** GET api/university/cas-applications/{id} */
    public function application(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->application($actor, (int) $id), 'CAS application.', self::CONTEXT);
    }

    /** POST api/university/cas-applications/{id}/(resubmit|withdraw|scrutiny|recommend) */
    public function action(string $id, string $action)
    {
        $messages = ['resubmit' => 'Application sent again.', 'withdraw' => 'Application withdrawn.', 'scrutiny' => 'Scrutiny recorded.', 'recommend' => 'Committee recorded.'];
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'resubmit':
                    return $this->service()->resubmit($actor, (int) $id);
                case 'withdraw':
                    return $this->service()->withdraw($actor, (int) $id, $this->body());
                case 'scrutiny':
                    return $this->service()->scrutiny($actor, (int) $id, $this->body());
                default:
                    return $this->service()->recommend($actor, (int) $id, $this->body());
            }
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

    /** PUT api/university/cas-applications/{id}/panel */
    public function panel(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->savePanel($actor, (int) $id, $this->body()), 'Committee members saved.', self::CONTEXT);
    }

    /** GET api/university/my-cas -> {eligibility, applications} */
    public function mine()
    {
        $this->handle('GET', fn (array $actor) => ['eligibility' => $this->service()->myEligibility($actor), 'applications' => $this->service()->applications($actor, [], true)], 'My CAS.', self::CONTEXT);
    }

    private function service(): UniversityFacultyCasService
    {
        return $this->service ??= new UniversityFacultyCasService($this->UniversityFacultyModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback(),
            $this->buildWorkflowService());
    }
}
