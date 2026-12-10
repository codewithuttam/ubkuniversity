<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityRequisitionService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * University purchase requisitions (module M8a). Approval through
 * api/university/approvals (M4 chain uni_proc_requisition); on approval every
 * line's estimate is set aside in the budget (M6).
 * Routes: api/university/requisitions*, requisition-lines/*.
 * Docs: docs/api/university-module/procurement.md.
 * Needs tenant migrations 20261209_013, 014 and 015.
 */
class Requisitions extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_requisitions';
    private ?UniversityRequisitionService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityProcurementModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/requisitions?status=&org_unit_id=&year_id=&q= | POST {org_unit_id, purpose, lines, ...} */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createRequisition($actor, $this->body()), 'Requisition created.', self::CONTEXT);

            return;
        }
        $filters = [];
        foreach (['status', 'org_unit_id', 'year_id', 'q'] as $key) {
            $filters[$key] = $this->input->get($key, true);
        }
        $this->handle('GET', fn (array $actor) => $this->service()->requisitions($actor, $filters), 'Requisitions.', self::CONTEXT);
    }

    /** GET | PUT api/university/requisitions/{id} */
    public function requisition(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateRequisition($actor, (int) $id, $this->body()), 'Requisition saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->requisition($actor, (int) $id), 'Requisition.', self::CONTEXT);
    }

    /** POST api/university/requisitions/{id}/(submit|cancel|close) — close: {reason} */
    public function action(string $id, string $action)
    {
        $messages = ['submit' => 'Requisition sent for approval.', 'cancel' => 'Requisition cancelled.', 'close' => 'Requisition closed.'];
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'submit':
                    return $this->service()->submitRequisition($actor, (int) $id);
                case 'cancel':
                    return $this->service()->cancelRequisition($actor, (int) $id);
                default:
                    return $this->service()->closeRequisition($actor, (int) $id, $this->body());
            }
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

    /** POST api/university/requisitions/{id}/attachments (multipart: file, kind) */
    public function attachments(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->uploadAttachment($actor, (int) $id, ['kind' => $this->input->post('kind', true) ?: 'specification'], $this->uploadedFile()),
            'File uploaded.', self::CONTEXT);
    }

    /** GET api/university/requisitions/{id}/attachments/{fileId}/download */
    public function download(string $id, string $fileId)
    {
        $this->handle('GET', function (array $actor) use ($id, $fileId) {
            $file = $this->service()->downloadAttachment($actor, (int) $id, (int) $fileId);
            $this->sendFile($file['content'], $file['name'], $file['mime']);
        }, '', self::CONTEXT);
    }

    /** GET api/university/requisition-lines/open?org_unit_id= (purchase office work list) */
    public function openLines()
    {
        $filters = ['org_unit_id' => $this->input->get('org_unit_id', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->openLines($actor, $filters), 'Lines to order.', self::CONTEXT);
    }

    /** POST api/university/requisition-lines/{id}/close {reason} */
    public function closeLine(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->closeLine($actor, (int) $id, $this->body()), 'Line closed.', self::CONTEXT);
    }

    private function service(): UniversityRequisitionService
    {
        return $this->service ??= new UniversityRequisitionService($this->UniversityProcurementModel, new UniversityScopeService($this->UniversityScopeModel),
            $this->buildWorkflowService(), $this->auditCallback(), null, null, FCPATH . 'secure/uniproc/');
    }
}
