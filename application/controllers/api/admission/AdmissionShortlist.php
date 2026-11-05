<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/admission/AdmissionBaseController.php';
require_once APPPATH . 'libraries/admission/AdmissionShortlistService.php';

/**
 * Online Admission -> Shortlisted students (Phase 6).
 * GET list / export / staff = admin + staff. shortlist / remove / assign = admin only.
 * Docs: docs/Online Admssion/12-School-Admin-API-7-Rounds-and-Shortlist.md
 */
class AdmissionShortlist extends AdmissionBaseController
{
    private AdmissionShortlistService $shortlist;

    public function __construct()
    {
        parent::__construct();
        $this->shortlist = new AdmissionShortlistService();
    }

    // GET /api/admission/AdmissionShortlist/list?session_id=&class_id=&round_id=&assigned_staff_id=&criteria=&search=&page=
    public function list()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(fn () => ['Shortlisted applications', $this->shortlist->listShortlist($actor['branch_id'], (array) $this->input->get())]);
    }

    // GET /api/admission/AdmissionShortlist/export?format=xlsx|pdf&...same filters as list
    public function export()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(function () use ($actor) {
            $this->shortlist->export($actor['branch_id'], (array) $this->input->get(), strtolower((string) $this->input->get('format')));
        });
    }

    // GET /api/admission/AdmissionShortlist/staff  (assigned staff picker)
    public function staff()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(fn () => ['Staff', $this->shortlist->staffOptions($actor['branch_id'])]);
    }

    // POST /api/admission/AdmissionShortlist/shortlist
    // {application_ids: [], round_id?, criteria?: [], remark?, assigned_staff_id?, public_message?}
    public function shortlist()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(function () use ($actor, $params) {
            $result = $this->shortlist->shortlist($actor['branch_id'], $actor['user_id'], $params);
            return [$result['shortlisted'] . ' shortlisted, ' . $result['failed'] . ' not changed', $result];
        });
    }

    // POST /api/admission/AdmissionShortlist/remove  {application_id, round_id?, reason?}
    public function remove()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(fn () => ['Removed from shortlist', $this->shortlist->remove(
            $actor['branch_id'],
            $actor['user_id'],
            (int) ($params['application_id'] ?? 0),
            isset($params['round_id']) && is_numeric($params['round_id']) ? (int) $params['round_id'] : null,
            (string) ($params['reason'] ?? '')
        )]);
    }

    // POST /api/admission/AdmissionShortlist/assign  {application_ids: [], assigned_staff_id, round_id?}
    public function assign()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(fn () => ['Assigned staff updated', $this->shortlist->assign($actor['branch_id'], $actor['user_id'], $params)]);
    }
}
