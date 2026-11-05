<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/admission/AdmissionBaseController.php';
require_once APPPATH . 'libraries/admission/AdmissionSelectionService.php';

/**
 * Online Admission -> Merit list, selection, waiting list (Phase 7).
 * GET meritLists / meritList / exportMerit / seats = admin + staff.
 * generateMerit / publishMerit / deleteMerit / select / waitlist / promote = admin only.
 * Docs: docs/Online Admssion/15-School-Admin-API-10-Merit-Selection-Waiting-List.md
 */
class AdmissionSelection extends AdmissionBaseController
{
    private AdmissionSelectionService $selection;

    public function __construct()
    {
        parent::__construct();
        $this->selection = new AdmissionSelectionService();
    }

    // GET /api/admission/AdmissionSelection/meritLists?session_id=&class_id=
    public function meritLists()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(fn () => ['Merit lists', $this->selection->meritLists($actor['branch_id'], (int) $this->input->get('session_id'), (int) $this->input->get('class_id'))]);
    }

    // GET /api/admission/AdmissionSelection/meritList?id=
    public function meritList()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(fn () => ['Merit list', $this->selection->meritList($actor['branch_id'], (int) $this->input->get('id'))]);
    }

    // GET /api/admission/AdmissionSelection/exportMerit?id=&format=xlsx|pdf
    public function exportMerit()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(function () use ($actor) {
            $this->selection->exportMerit($actor['branch_id'], (int) $this->input->get('id'), strtolower((string) $this->input->get('format')));
        });
    }

    // GET /api/admission/AdmissionSelection/seats?session_id=&class_id=
    public function seats()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(fn () => ['Seats', $this->selection->seats($actor['branch_id'], (int) $this->input->get('session_id'), (int) $this->input->get('class_id'))]);
    }

    // POST /api/admission/AdmissionSelection/generateMerit  {session_id, class_id, round_id?, name?, components: [...], ...}
    public function generateMerit()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(fn () => ['Merit list generated (draft)', $this->selection->generateMerit($actor['branch_id'], $actor['user_id'], $params)]);
    }

    // POST /api/admission/AdmissionSelection/publishMerit  {id}
    public function publishMerit()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(fn () => ['Merit list published', $this->selection->publishMerit($actor['branch_id'], $actor['user_id'], (int) ($params['id'] ?? 0))]);
    }

    // POST /api/admission/AdmissionSelection/deleteMerit  {id}
    public function deleteMerit()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(fn () => ['Merit list deleted', $this->selection->deleteMerit($actor['branch_id'], (int) ($params['id'] ?? 0))]);
    }

    // POST /api/admission/AdmissionSelection/select  {application_ids: [], remark?, public_message?, ignore_seat_limit?}
    public function select()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(function () use ($actor, $params) {
            $result = $this->selection->select($actor['branch_id'], $actor['user_id'], $params);
            return [$result['selected'] . ' selected, ' . $result['failed'] . ' not changed', $result];
        });
    }

    // POST /api/admission/AdmissionSelection/waitlist  {application_ids: [] in order, remark?, public_message?}
    public function waitlist()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(function () use ($actor, $params) {
            $result = $this->selection->waitlist($actor['branch_id'], $actor['user_id'], $params);
            return [$result['waitlisted'] . ' added to the waiting list, ' . $result['failed'] . ' not changed', $result];
        });
    }

    // POST /api/admission/AdmissionSelection/promote  {session_id, class_id, count?}
    public function promote()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(function () use ($actor, $params) {
            $result = $this->selection->promote($actor['branch_id'], $actor['user_id'], $params);
            return [$result['selected'] . ' promoted from the waiting list', $result];
        });
    }
}
