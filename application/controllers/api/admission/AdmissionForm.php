<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/admission/AdmissionBaseController.php';
require_once APPPATH . 'libraries/admission/AdmissionFormService.php';

/**
 * Online Admission -> Admission Form Settings (form builder + versions).
 * GET = admin + staff. POST = admin only (also enforced in api_access.php).
 * Docs: docs/Online Admssion/05-School-Admin-API-3-Admission-Form-Builder.md
 */
class AdmissionForm extends AdmissionBaseController
{
    private AdmissionFormService $forms;

    public function __construct()
    {
        parent::__construct();
        $this->forms = new AdmissionFormService();
    }

    // GET /api/admission/AdmissionForm/draft
    public function draft()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(fn () => ['Admission form draft', $this->forms->getDraft($actor['branch_id'], $actor['user_id'])]);
    }

    // POST /api/admission/AdmissionForm/saveDraft  {schema: {sections: [...]}}
    public function saveDraft()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(fn () => ['Form draft saved. Publish it to make it live.', $this->forms->saveDraft($actor['branch_id'], $actor['user_id'], $params['schema'] ?? null)]);
    }

    // POST /api/admission/AdmissionForm/resetDraft
    public function resetDraft()
    {
        $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(fn () => ['Form draft reset to the default template', $this->forms->resetDraft($actor['branch_id'], $actor['user_id'])]);
    }

    // POST /api/admission/AdmissionForm/publish  {session_ids?: [2, 3], note?}
    public function publish()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $sessionIDs = $params['session_ids'] ?? null;
        if ($sessionIDs !== null && !is_array($sessionIDs)) {
            $this->response(400, 'session_ids must be a list', []);
        }
        $this->run(function () use ($actor, $sessionIDs, $params) {
            $result = $this->forms->publish($actor['branch_id'], $actor['user_id'], $sessionIDs, $params['note'] ?? null);
            $message = $result['created_new_version']
                ? 'Form published as version ' . $result['version']['version_no']
                : 'No changes since version ' . $result['version']['version_no'] . '; sessions now use that version';
            return [$message, $result];
        });
    }

    // GET /api/admission/AdmissionForm/versions
    public function versions()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(fn () => ['Form versions', $this->forms->listVersions($actor['branch_id'])]);
    }

    // GET /api/admission/AdmissionForm/version?id=
    public function version()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(fn () => ['Form version', $this->forms->getVersion($actor['branch_id'], (int) $this->input->get('id'))]);
    }

    // POST /api/admission/AdmissionForm/assign  {session_id, version_id}
    public function assign()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(fn () => ['Form version assigned to the session', $this->forms->assign(
            $actor['branch_id'],
            $actor['user_id'],
            (int) ($params['session_id'] ?? 0),
            (int) ($params['version_id'] ?? 0)
        )]);
    }

    // GET /api/admission/AdmissionForm/preview?version_id=&class_id=   (no version_id = draft)
    public function preview()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $versionID = (int) $this->input->get('version_id') ?: null;
        $classID = (int) $this->input->get('class_id') ?: null;
        $this->run(fn () => ['Form preview', $this->forms->preview($actor['branch_id'], $actor['user_id'], $versionID, $classID)]);
    }
}
