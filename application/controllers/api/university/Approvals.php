<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityWorkflowService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * University approval engine API (module M4 / U1c): approval chains
 * (definitions) and approval documents (instances, tasks, actions).
 * Routes: application/config/routes.php (api/university/...).
 * Docs: docs/api/university-module/scopes-and-approvals.md.
 * Chains: branch administrator only. Documents: admin and staff (the service
 * checks scope, task ownership and submitter).
 * Needs tenant migrations 20261205_003 and 004 (503 until they have run).
 */
class Approvals extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_approvals';
    private ?UniversityWorkflowService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityScopeModel');
        $this->load->model('UniversityWorkflowModel');
    }

    /** GET | POST api/university/approval-chains (POST with an existing code = new version) */
    public function chains()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createDefinition($actor, $this->body()), 'Approval chain saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->definitions($actor), 'Approval chains.', self::CONTEXT);
    }

    /** GET | PUT api/university/approval-chains/{id} */
    public function chain(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateDefinition($actor, (int) $id, $this->body()), 'Approval chain updated.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->definitionDetail($actor, (int) $id), 'Approval chain.', self::CONTEXT);
    }

    /** POST api/university/approval-chains/{id}/activate | deactivate */
    public function chainState(string $id, string $state)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->setActive($actor, (int) $id, $state === 'activate'), $state === 'activate' ? 'Approval chain activated.' : 'Approval chain deactivated.', self::CONTEXT);
    }

    /** GET api/university/approvals?status=&document_type= | POST api/university/approvals (submit) */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->submit($actor, $this->body()), 'Submitted for approval.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->instances($actor, [
            'status'        => $this->input->get('status', true),
            'document_type' => $this->input->get('document_type', true),
        ]), 'Approval documents.', self::CONTEXT);
    }

    /** GET api/university/approvals/inbox */
    public function inbox()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->inbox($actor), 'Waiting for my approval.', self::CONTEXT);
    }

    /** GET api/university/approvals/{id} */
    public function instance(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->instanceDetail($actor, (int) $id), 'Approval document.', self::CONTEXT);
    }

    /** POST api/university/approvals/{id}/{approve|reject|return|comment|resubmit|cancel} */
    public function action(string $id, string $action)
    {
        $messages = ['approve' => 'Approved.', 'reject' => 'Rejected.', 'return' => 'Sent back.', 'comment' => 'Comment added.', 'resubmit' => 'Resubmitted.', 'cancel' => 'Cancelled.'];
        if (!isset($messages[$action])) {
            $this->response(404, 'Unknown action.', null, [['field' => null, 'message' => 'Unknown action.', 'code' => 'NOT_FOUND']]);

            return;
        }
        $this->handle('POST', function (array $actor) use ($id, $action) {
            if ($action === 'resubmit') {
                return $this->service()->resubmit($actor, (int) $id, $this->body());
            }
            if ($action === 'cancel') {
                return $this->service()->cancel($actor, (int) $id, $this->body());
            }

            return $this->service()->act($actor, (int) $id, $action, $this->body());
        }, $messages[$action], self::CONTEXT);
    }

    private function service(): UniversityWorkflowService
    {
        if ($this->service === null) {
            $this->service = $this->buildWorkflowService();
        }

        return $this->service;
    }
}
