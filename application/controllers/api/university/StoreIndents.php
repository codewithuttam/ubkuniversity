<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityStoreIndentService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * M10 indents (M4 uni_inv_indent), issues against them or direct, returns and acknowledgement.
 * Routes: api/university/store-indents*, stock-issues[/{id}/(return|acknowledge)].
 * Docs: docs/api/university-module/inventory.md. Needs tenant migrations 20261209_013 to 016 and 019.
 */
class StoreIndents extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_store_indents';
    private ?UniversityStoreIndentService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityInventoryModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/store-indents?status=&store_id=&org_unit_id=&mine= | POST */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createIndent($actor, $this->body()), 'Indent raised.', self::CONTEXT);

            return;
        }
        $filters = ['status' => $this->input->get('status', true), 'store_id' => $this->input->get('store_id', true), 'org_unit_id' => $this->input->get('org_unit_id', true), 'mine' => $this->input->get('mine', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->indents($actor, $filters), 'Indents.', self::CONTEXT);
    }

    /** GET | PUT api/university/store-indents/{id} */
    public function indent(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateIndent($actor, (int) $id, $this->body()), 'Indent saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->indent($actor, (int) $id), 'Indent.', self::CONTEXT);
    }

    /** POST api/university/store-indents/{id}/(submit|review|cancel|close|issue) */
    public function action(string $id, string $action)
    {
        $messages = ['submit' => 'Indent sent for approval.', 'review' => 'Quantities lowered.', 'cancel' => 'Indent cancelled.', 'close' => 'Indent short-closed.', 'issue' => 'Issued.'];
        $this->handle('POST', function (array $actor) use ($id, $action) {
            $s = $this->service();
            switch ($action) {
                case 'submit':
                    return $s->submitIndent($actor, (int) $id);
                case 'review':
                    return $s->reviewIndent($actor, (int) $id, $this->body());
                case 'cancel':
                    return $s->cancelIndent($actor, (int) $id, $this->body());
                case 'close':
                    return $s->closeIndent($actor, (int) $id, $this->body());
            }

            return $s->issueIndent($actor, (int) $id, $this->body());
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

    /** POST api/university/stock-issues (direct issue without an indent) */
    public function issues()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->directIssue($actor, $this->body()), 'Issued.', self::CONTEXT);
    }

    /** POST api/university/stock-issues/{id}/(return|acknowledge) */
    public function issueAction(string $id, string $action)
    {
        $this->handle('POST', fn (array $actor) => $action === 'return' ? $this->service()->returnIssue($actor, (int) $id, $this->body()) : $this->service()->acknowledge($actor, (int) $id),
            $action === 'return' ? 'Returned to store.' : 'Issue acknowledged.', self::CONTEXT);
    }

    private function service(): UniversityStoreIndentService
    {
        return $this->service ??= new UniversityStoreIndentService($this->UniversityInventoryModel, new UniversityScopeService($this->UniversityScopeModel), $this->buildWorkflowService(), $this->auditCallback());
    }
}
