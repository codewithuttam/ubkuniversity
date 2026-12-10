<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityRecheckService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * Photocopy, re-totalling and revaluation API (module U5c, E5c-Q8).
 * Routes: application/config/routes.php (api/university/recheck-applications..., recheck-items..., my-revaluations).
 * Docs: docs/api/university-module/results.md.
 * Exam office: everything. Scoped staff: apply and take the fee for their
 * programmes. Evaluators: marks of the revaluations given to them.
 * Needs tenant migration 20261208_011.
 */
class ExamRechecks extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_exam_rechecks';
    private ?UniversityRecheckService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityResultModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/recheck-applications?session_id=&fee_status= | POST {items: [{result_course_id, type}]} */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->apply($actor, $this->body()), 'Recheck application created.', self::CONTEXT);

            return;
        }
        $filters = ['session_id' => $this->input->get('session_id', true), 'fee_status' => $this->input->get('fee_status', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->applications($actor, $filters), 'Recheck applications.', self::CONTEXT);
    }

    /** GET api/university/recheck-applications/{id} */
    public function application(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->applicationDetail($actor, (int) $id), 'Recheck application.', self::CONTEXT);
    }

    /** POST api/university/recheck-applications/{id}/payments */
    public function payment(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->recordPayment($actor, (int) $id, $this->body()), 'Recheck fee received.', self::CONTEXT);
    }

    /** POST api/university/recheck-applications/{id}/payments/{paymentId}/cancel {reason} */
    public function cancelPayment(string $id, string $paymentId)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->cancelPayment($actor, (int) $id, (int) $paymentId, $this->body()), 'Recheck fee payment cancelled.', self::CONTEXT);
    }

    /** POST api/university/recheck-applications/{id}/waive {reason} */
    public function waive(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->waive($actor, (int) $id, $this->body()), 'Recheck fee waived.', self::CONTEXT);
    }

    /** POST api/university/recheck-items/{id}/(assign|marks|decide|issue|cancel) */
    public function item(string $id, string $action)
    {
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'assign':
                    return $this->service()->assign($actor, (int) $id, $this->body());
                case 'marks':
                    return $this->service()->enterMarks($actor, (int) $id, $this->body());
                case 'decide':
                    return $this->service()->decide($actor, (int) $id, $this->body());
                case 'issue':
                    return $this->service()->issue($actor, (int) $id);
                default:
                    return $this->service()->cancel($actor, (int) $id, $this->body());
            }
        }, 'Recheck request updated.', self::CONTEXT);
    }

    /** GET api/university/my-revaluations */
    public function mine()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->myRevaluations($actor), 'My revaluations.', self::CONTEXT);
    }

    private function service(): UniversityRecheckService
    {
        if ($this->service === null) {
            $accounting = $this->UniversityResultModel->accountingInstalled() ? new UniversityExamCiAccounting($this) : null;
            $this->service = new UniversityRecheckService($this->UniversityResultModel, new UniversityScopeService($this->UniversityScopeModel), $accounting, $this->auditCallback());
        }

        return $this->service;
    }
}
