<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityScholarshipService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * U7 scholarships: awards with portal status (by hand or CSV import), sanction of institutional awards (M4 uni_fee_scholarship),
 * and bulk scholarship receipts (finance office).
 * Routes: api/university/scholarships*, scholarship-batches*. Docs: docs/api/university-module/student-finance.md. Needs tenant migration 20261210_021.
 */
class Scholarships extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_scholarships';
    private ?UniversityScholarshipService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityFeeModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/scholarships?student_academic_id=&scheme_id=&status=&academy_year_id=&source=&portal_app_id= | POST */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->create($actor, $this->body()), 'Scholarship recorded.', self::CONTEXT);

            return;
        }
        $filters = [];
        foreach (['student_academic_id', 'scheme_id', 'status', 'academy_year_id', 'source', 'portal_app_id'] as $key) {
            $filters[$key] = $this->input->get($key, true);
        }
        $this->handle('GET', fn (array $actor) => $this->service()->awards($actor, $filters), 'Scholarships.', self::CONTEXT);
    }

    /** GET | PUT api/university/scholarships/{id} */
    public function award(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->update($actor, (int) $id, $this->body()), 'Scholarship saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->award($actor, (int) $id), 'Scholarship.', self::CONTEXT);
    }

    /** POST api/university/scholarships/{id}/submit {amount_sanctioned} */
    public function submit(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->submit($actor, (int) $id, $this->body()), 'Scholarship sent for sanction.', self::CONTEXT);
    }

    /** POST api/university/scholarships/import {scheme_id, csv} */
    public function import()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->import($actor, $this->body()), 'Portal statuses imported.', self::CONTEXT);
    }

    /** GET api/university/scholarship-batches?scheme_id= | POST (receive) */
    public function batches()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->receiveBatch($actor, $this->body()), 'Scholarship money received.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->batches($actor, ['scheme_id' => $this->input->get('scheme_id', true)]), 'Scholarship batches.', self::CONTEXT);
    }

    /** GET api/university/scholarship-batches/{id} */
    public function batch(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->batch($actor, (int) $id), 'Scholarship batch.', self::CONTEXT);
    }

    /** POST api/university/scholarship-batches/{id}/cancel {reason} */
    public function cancelBatch(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->cancelBatch($actor, (int) $id, $this->body()), 'Scholarship batch cancelled.', self::CONTEXT);
    }

    private function service(): UniversityScholarshipService
    {
        return $this->service ??= new UniversityScholarshipService($this->UniversityFeeModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback(),
            $this->voucherPoster(), $this->buildWorkflowService());
    }
}
