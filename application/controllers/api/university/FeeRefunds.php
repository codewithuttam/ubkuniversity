<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityFeeRefundService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * U7 refunds: withdrawal refunds under the UGC slabs and refunds of the student advance; M4 uni_fee_refund; paid by the finance office.
 * Routes: api/university/fee-refunds*. Docs: docs/api/university-module/student-finance.md. Needs tenant migration 20261210_021.
 */
class FeeRefunds extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_fee_refunds';
    private ?UniversityFeeRefundService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityFeeModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/fee-refunds?student_academic_id=&status=&kind= | POST */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->create($actor, $this->body()), 'Refund worked out.', self::CONTEXT);

            return;
        }
        $filters = ['student_academic_id' => $this->input->get('student_academic_id', true), 'status' => $this->input->get('status', true), 'kind' => $this->input->get('kind', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->refunds($actor, $filters), 'Refunds.', self::CONTEXT);
    }

    /** GET api/university/fee-refunds/{id} */
    public function refund(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->refund($actor, (int) $id), 'Refund.', self::CONTEXT);
    }

    /** POST api/university/fee-refunds/{id}/(submit|cancel|pay) */
    public function action(string $id, string $action)
    {
        $messages = ['submit' => 'Refund sent for approval.', 'cancel' => 'Refund cancelled.', 'pay' => 'Refund paid.'];
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'submit':
                    return $this->service()->submit($actor, (int) $id, $this->body());
                case 'cancel':
                    return $this->service()->cancel($actor, (int) $id, $this->body());
                default:
                    return $this->service()->pay($actor, (int) $id, $this->body());
            }
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

    private function service(): UniversityFeeRefundService
    {
        return $this->service ??= new UniversityFeeRefundService($this->UniversityFeeModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback(),
            $this->voucherPoster(), $this->buildWorkflowService());
    }
}
