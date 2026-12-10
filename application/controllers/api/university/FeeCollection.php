<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityFeeCollectionService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * U7 collection: what a student can pay now, counter receipts (legacy receipt series, M5 voucher), use of the student advance and
 * receipt cancellation (finance office).
 * Routes: api/university/fee-accounts/{id}/quote, fee-receipts*, fee-advance/use. Docs: docs/api/university-module/student-finance.md.
 * Needs tenant migration 20261210_021.
 */
class FeeCollection extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_fee_collection';
    private ?UniversityFeeCollectionService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityFeeModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/fee-accounts/{student_academic_id}/quote?date= */
    public function quote(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->quote($actor, (int) $id, ['date' => $this->input->get('date', true)]), 'Payable now.', self::CONTEXT);
    }

    /** GET api/university/fee-receipts?student_academic_id=&from=&to=&mode=&status=&source=&account_role= | POST (collect) */
    public function receipts()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->collect($actor, $this->body()), 'Fee collected.', self::CONTEXT);

            return;
        }
        $filters = [];
        foreach (['student_academic_id', 'from', 'to', 'mode', 'status', 'source', 'account_role'] as $key) {
            $filters[$key] = $this->input->get($key, true);
        }
        $this->handle('GET', fn (array $actor) => $this->service()->receipts($actor, $filters), 'Fee receipts.', self::CONTEXT);
    }

    /** GET api/university/fee-receipts/{id} */
    public function receipt(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->receipt($actor, (int) $id), 'Fee receipt.', self::CONTEXT);
    }

    /** POST api/university/fee-receipts/{id}/cancel {reason} */
    public function cancel(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->cancelReceipt($actor, (int) $id, $this->body()), 'Fee receipt cancelled.', self::CONTEXT);
    }

    /** POST api/university/fee-advance/use {student_academic_id, line_ids?, amount?} */
    public function useAdvance()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->useAdvance($actor, $this->body()), 'Advance used.', self::CONTEXT);
    }

    private function service(): UniversityFeeCollectionService
    {
        return $this->service ??= new UniversityFeeCollectionService($this->UniversityFeeModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback(), $this->voucherPoster());
    }
}
