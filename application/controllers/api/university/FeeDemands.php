<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityFeeDemandService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * U7 demands: semester demands raised from the fee masters, opening and manual demands, revisions, one-student instalment plans,
 * the student fee account and the daily fee status recheck.
 * Routes: api/university/fee-demands*, fee-accounts/{id}. Docs: docs/api/university-module/student-finance.md. Needs tenant migration 20261210_021.
 */
class FeeDemands extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_fee_demands';
    private ?UniversityFeeDemandService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityFeeModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/fee-demands?student_academic_id=&status=&kind=&academy_year_id=&programme_id=&semester_no=&class_id=&limit=&offset= | POST (opening / manual) */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createDemand($actor, $this->body()), 'Fee demand added.', self::CONTEXT);

            return;
        }
        $filters = [];
        foreach (['student_academic_id', 'status', 'kind', 'academy_year_id', 'programme_id', 'semester_no', 'class_id', 'limit', 'offset'] as $key) {
            $filters[$key] = $this->input->get($key, true);
        }
        $this->handle('GET', fn (array $actor) => $this->service()->demands($actor, $filters), 'Fee demands.', self::CONTEXT);
    }

    /** POST api/university/fee-demands/raise */
    public function raise()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->raise($actor, $this->body()), 'Fee demands raised.', self::CONTEXT);
    }

    /** POST api/university/fee-demands/recheck (daily, from cron with an administrator token) */
    public function recheck()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->recheck($actor), 'Fee status rechecked.', self::CONTEXT);
    }

    /** GET api/university/fee-demands/{id} */
    public function demand(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->demand($actor, (int) $id), 'Fee demand.', self::CONTEXT);
    }

    /** POST api/university/fee-demands/{id}/(revise|cancel|plan) */
    public function action(string $id, string $action)
    {
        $messages = ['revise' => 'Fee demand revised.', 'cancel' => 'Fee demand cancelled.', 'plan' => 'Instalment plan sent for approval.'];
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'revise':
                    return $this->service()->revise($actor, (int) $id, $this->body());
                case 'cancel':
                    return $this->service()->cancelDemand($actor, (int) $id, $this->body());
                default:
                    return $this->service()->proposePlan($actor, (int) $id, $this->body());
            }
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

    /** GET api/university/fee-accounts/{student_academic_id} */
    public function account(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->account($actor, (int) $id), 'Student fee account.', self::CONTEXT);
    }

    private function service(): UniversityFeeDemandService
    {
        return $this->service ??= new UniversityFeeDemandService($this->UniversityFeeModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback(),
            $this->voucherPoster(), $this->buildWorkflowService());
    }
}
