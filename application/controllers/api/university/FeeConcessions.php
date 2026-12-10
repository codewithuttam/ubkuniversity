<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityFeeConcessionService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * U7 concessions and freeships granted to students (M4 uni_fee_concession when the scheme needs approval).
 * Routes: api/university/fee-concessions*. Docs: docs/api/university-module/student-finance.md. Needs tenant migration 20261210_021.
 */
class FeeConcessions extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_fee_concessions';
    private ?UniversityFeeConcessionService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityFeeModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/fee-concessions?student_academic_id=&scheme_id=&status= | POST (grant) */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->grant($actor, $this->body()), 'Concession granted.', self::CONTEXT);

            return;
        }
        $filters = ['student_academic_id' => $this->input->get('student_academic_id', true), 'scheme_id' => $this->input->get('scheme_id', true), 'status' => $this->input->get('status', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->concessions($actor, $filters), 'Concessions.', self::CONTEXT);
    }

    /** GET api/university/fee-concessions/{id} */
    public function concession(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->concession($actor, (int) $id), 'Concession.', self::CONTEXT);
    }

    /** POST api/university/fee-concessions/{id}/(submit|withdraw) */
    public function action(string $id, string $action)
    {
        $this->handle('POST', fn (array $actor) => $action === 'submit' ? $this->service()->submit($actor, (int) $id) : $this->service()->withdraw($actor, (int) $id, $this->body()),
            $action === 'submit' ? 'Concession sent for approval.' : 'Concession withdrawn.', self::CONTEXT);
    }

    private function service(): UniversityFeeConcessionService
    {
        return $this->service ??= new UniversityFeeConcessionService($this->UniversityFeeModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback(),
            $this->voucherPoster(), $this->buildWorkflowService());
    }
}
