<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/admission/AdmissionBaseController.php';
require_once APPPATH . 'libraries/admission/AdmissionShortlistService.php';

/**
 * Online Admission -> Selection rounds per session (Phase 6).
 * GET list = admin + staff. save / delete = admin only.
 * Docs: docs/Online Admssion/12-School-Admin-API-7-Rounds-and-Shortlist.md
 */
class AdmissionRounds extends AdmissionBaseController
{
    private AdmissionShortlistService $shortlist;

    public function __construct()
    {
        parent::__construct();
        $this->shortlist = new AdmissionShortlistService();
    }

    // GET /api/admission/AdmissionRounds/list?session_id=
    public function list()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(fn () => ['Selection rounds', $this->shortlist->rounds($actor['branch_id'], (int) $this->input->get('session_id'))]);
    }

    // POST /api/admission/AdmissionRounds/save  {session_id, id?, name, round_type, sequence?, is_active?}
    public function save()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(fn () => ['Round saved', $this->shortlist->saveRound($actor['branch_id'], $actor['user_id'], $params)]);
    }

    // POST /api/admission/AdmissionRounds/delete  {id}
    public function delete()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(fn () => ['Round deleted', $this->shortlist->deleteRound($actor['branch_id'], (int) ($params['id'] ?? 0))]);
    }
}
