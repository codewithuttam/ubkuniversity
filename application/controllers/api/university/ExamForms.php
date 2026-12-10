<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityExamFormService.php';
require_once APPPATH . 'libraries/university/UniversityFeeDemandService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * Exam forms, eligibility, fees and seat numbers API (module U5a, E5-Q4..Q6).
 * Routes: application/config/routes.php (api/university/exam-forms...).
 * Docs: docs/api/university-module/exams.md.
 * Exam office: everything. Department staff: forms of programmes in their
 * scope (create, submit, verify, reject, record fees).
 * Needs tenant migration 20261208_009.
 */
class ExamForms extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_exam_forms';
    private ?UniversityExamFormService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityExamModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/exam-forms?session_id=&programme_id=&semester_no=&status=&fee_status=&student_academic_id=&q=&limit=&offset= | POST */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createForm($actor, $this->body()), 'Exam form created.', self::CONTEXT);

            return;
        }
        $filters = [];
        foreach (['session_id', 'programme_id', 'semester_no', 'status', 'fee_status', 'student_academic_id', 'q', 'limit', 'offset'] as $key) {
            $filters[$key] = $this->input->get($key, true);
        }
        $this->handle('GET', fn (array $actor) => $this->service()->forms($actor, $filters), 'Exam forms.', self::CONTEXT);
    }

    /** POST api/university/exam-sessions/{id}/forms/generate */
    public function generate(string $sessionId)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->generate($actor, (int) $sessionId, $this->body()), 'Exam forms generated.', self::CONTEXT);
    }

    /** POST api/university/exam-forms/recheck */
    public function recheck()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->recheck($actor, $this->body()), 'Eligibility re-checked.', self::CONTEXT);
    }

    /** POST api/university/exam-forms/bulk */
    public function bulk()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->bulk($actor, $this->body()), 'Bulk action finished.', self::CONTEXT);
    }

    /** GET api/university/exam-forms/{id} */
    public function form(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->formDetail($actor, (int) $id), 'Exam form.', self::CONTEXT);
    }

    /** POST api/university/exam-forms/{id}/(submit|verify|approve|reject|reopen|revoke) */
    public function action(string $id, string $action)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->action($actor, (int) $id, $action, $this->body()), 'Exam form updated.', self::CONTEXT);
    }

    /** POST api/university/exam-forms/{id}/courses/{formCourseId}/override */
    public function override(string $id, string $formCourseId)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->overrideCourse($actor, (int) $id, (int) $formCourseId, $this->body()), 'Eligibility overridden.', self::CONTEXT);
    }

    /** POST api/university/exam-forms/{id}/payments */
    public function payments(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->recordPayment($actor, (int) $id, $this->body()), 'Exam fee received.', self::CONTEXT);
    }

    /** POST api/university/exam-forms/{id}/payments/{paymentId}/cancel */
    public function cancelPayment(string $id, string $paymentId)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->cancelPayment($actor, (int) $id, (int) $paymentId, $this->body()), 'Payment cancelled.', self::CONTEXT);
    }

    /** POST api/university/exam-forms/{id}/waive */
    public function waive(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->waive($actor, (int) $id, $this->body()), 'Exam fee waived.', self::CONTEXT);
    }

    /** GET api/university/exam-fees?session_id=&format=csv */
    public function fees()
    {
        $filters = ['session_id' => $this->input->get('session_id', true), 'format' => $this->input->get('format', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->feeReport($actor, $filters), 'Exam fee collection.', self::CONTEXT);
    }

    /** GET | PUT api/university/exam-seat-series */
    public function seatSeries()
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->saveSeatSeries($actor, $this->body()), 'Seat number pattern saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->seatSeries($actor), 'Seat number pattern.', self::CONTEXT);
    }

    private function service(): UniversityExamFormService
    {
        if ($this->service === null) {
            require_once APPPATH . 'libraries/university/UniversityExamAccounting.php';
            $accounting = $this->UniversityExamModel->accountingInstalled() ? new UniversityExamCiAccounting($this) : null;
            $this->load->model('UniversityFeeModel');
            $fees = new UniversityFeeDemandService($this->UniversityFeeModel, null);
            // U7-Q8: the live overdue amount of the semester demand decides FEES_PENDING once student finance is live.
            $this->service = (new UniversityExamFormService($this->UniversityExamModel, new UniversityScopeService($this->UniversityScopeModel), $accounting, $this->auditCallback()))
                ->withFeeCheck(fn (int $registrationId): ?int => $fees->overdueOf($this->actor()['branch_id'], $registrationId));
        }

        return $this->service;
    }
}
