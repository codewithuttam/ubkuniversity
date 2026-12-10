<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityFacultyPayService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * U11a pay: pay changes (M4 uni_fac_pay_change), applying due changes, arrears, increment and revision runs (M4 uni_fac_increment_run).
 * Routes: api/university/pay-changes*, increment-runs*. Docs: docs/api/university-module/faculty-career.md. Needs tenant migration 20261210_022.
 */
class FacultyPay extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_faculty_pay';
    private ?UniversityFacultyPayService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityFacultyModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/pay-changes?staff_id=&status=&change_kind=&run_id= | POST */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createChange($actor, $this->body()), 'Pay change drafted.', self::CONTEXT);

            return;
        }
        $filters = [];
        foreach (['staff_id', 'status', 'change_kind', 'run_id'] as $k) {
            $filters[$k] = $this->input->get($k, true);
        }
        $this->handle('GET', fn (array $actor) => $this->service()->changes($actor, $filters), 'Pay changes.', self::CONTEXT);
    }

    /** POST api/university/pay-changes/apply-due */
    public function applyDue()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->applyDue($actor), 'Due pay changes applied.', self::CONTEXT);
    }

    /** GET api/university/pay-changes/{id} */
    public function change(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->change($actor, (int) $id), 'Pay change.', self::CONTEXT);
    }

    /** POST api/university/pay-changes/{id}/(submit|cancel) */
    public function action(string $id, string $action)
    {
        $this->handle('POST', fn (array $actor) => $action === 'submit' ? $this->service()->submitChange($actor, (int) $id) : $this->service()->cancelChange($actor, (int) $id, $this->body()),
            $action === 'submit' ? 'Pay change sent for approval.' : 'Pay change cancelled.', self::CONTEXT);
    }

    /** GET api/university/pay-changes/{id}/arrears */
    public function arrears(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->arrears($actor, (int) $id), 'Arrears statement.', self::CONTEXT);
    }

    /** GET api/university/increment-runs?status= | POST */
    public function runs()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createRun($actor, $this->body()), 'Run drafted.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->runs($actor, ['status' => $this->input->get('status', true)]), 'Increment and revision runs.', self::CONTEXT);
    }

    /** POST api/university/increment-runs/preview */
    public function preview()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->preview($actor, $this->body()), 'Run preview.', self::CONTEXT);
    }

    /** GET api/university/increment-runs/{id} */
    public function run(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->run($actor, (int) $id), 'Run.', self::CONTEXT);
    }

    /** POST api/university/increment-runs/{id}/(submit|cancel) */
    public function runAction(string $id, string $action)
    {
        $this->handle('POST', fn (array $actor) => $action === 'submit' ? $this->service()->submitRun($actor, (int) $id) : $this->service()->cancelRun($actor, (int) $id),
            $action === 'submit' ? 'Run sent for approval.' : 'Run cancelled.', self::CONTEXT);
    }

    private function service(): UniversityFacultyPayService
    {
        return $this->service ??= new UniversityFacultyPayService($this->UniversityFacultyModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback(),
            $this->buildWorkflowService());
    }
}
