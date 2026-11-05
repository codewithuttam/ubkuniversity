<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/admission/AdmissionBaseController.php';
require_once APPPATH . 'libraries/admission/AdmissionSettingsService.php';

/**
 * Online Admission -> Admission Settings (per academic session).
 * GET = admin + staff. POST = admin only (also enforced in api_access.php).
 * Docs: docs/Online Admssion/02-School-Admin-API-1-Admission-Settings.md
 */
class AdmissionSettings extends AdmissionBaseController
{
    private AdmissionSettingsService $settings;

    public function __construct()
    {
        parent::__construct();
        $this->settings = new AdmissionSettingsService();
    }

    // GET /api/admission/AdmissionSettings/list
    public function list()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(fn () => ['Admission settings list', $this->settings->listSettings($actor['branch_id'])]);
    }

    // GET /api/admission/AdmissionSettings/get?session_id=
    public function get()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $sessionID = (int) $this->input->get('session_id');
        $this->run(fn () => ['Admission settings', $this->settings->getForSession($actor['branch_id'], $sessionID)]);
    }

    // POST /api/admission/AdmissionSettings/save  {session_id, title?, start_date?, end_date?, ...}
    public function save()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(fn () => ['Admission settings saved successfully', $this->settings->save($actor['branch_id'], $actor['user_id'], $params)]);
    }

    // POST /api/admission/AdmissionSettings/classes  {session_id, classes: [...]}
    public function classes()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $classes = $params['classes'] ?? null;
        if (!is_array($classes)) {
            $this->response(400, 'classes must be a list', []);
        }
        $this->run(fn () => ['Admission classes saved successfully', $this->settings->saveClasses($actor['branch_id'], $actor['user_id'], (int) ($params['session_id'] ?? 0), $classes)]);
    }

    // POST /api/admission/AdmissionSettings/toggle  {session_id, is_enabled}
    public function toggle()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        if (!array_key_exists('is_enabled', $params)) {
            $this->response(400, REQUIRED_FIELD, []);
        }
        $enabled = in_array($params['is_enabled'], [true, 1, '1', 'true', 'yes'], true);
        $this->run(fn () => [
            $enabled ? 'Online admission enabled' : 'Online admission disabled',
            $this->settings->toggle($actor['branch_id'], $actor['user_id'], (int) ($params['session_id'] ?? 0), $enabled),
        ]);
    }
}
