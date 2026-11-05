<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/admission/AdmissionBaseController.php';
require_once APPPATH . 'libraries/admission/AdmissionInterviewService.php';

/**
 * Online Admission -> Interviews (Phase 7).
 * GET list / detail = admin + staff. schedule / reschedule / result / cancel = admin only.
 * Docs: docs/Online Admssion/13-School-Admin-API-8-Interviews.md
 */
class AdmissionInterview extends AdmissionBaseController
{
    private AdmissionInterviewService $interviews;

    public function __construct()
    {
        parent::__construct();
        $this->interviews = new AdmissionInterviewService();
    }

    // GET /api/admission/AdmissionInterview/list?session_id=&class_id=&date=&status=&panel_staff_id=&search=&page=
    public function list()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(fn () => ['Interviews', $this->interviews->listInterviews($actor['branch_id'], (array) $this->input->get())]);
    }

    // GET /api/admission/AdmissionInterview/detail?interview_id=
    public function detail()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(function () use ($actor) {
            $this->interviews->assertInstalled();
            return ['Interview', $this->interviews->interview($actor['branch_id'], (int) $this->input->get('interview_id'))];
        });
    }

    // POST /api/admission/AdmissionInterview/schedule
    public function schedule()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(function () use ($actor, $params) {
            $result = $this->interviews->schedule($actor['branch_id'], $actor['user_id'], $params);
            return [$result['scheduled'] . ' scheduled, ' . $result['failed'] . ' not changed', $result];
        });
    }

    // POST /api/admission/AdmissionInterview/reschedule  {interview_id, scheduled_at, reason?, ...}
    public function reschedule()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(fn () => ['Interview rescheduled', $this->interviews->reschedule($actor['branch_id'], $actor['user_id'], $params)]);
    }

    // POST /api/admission/AdmissionInterview/result  {interview_id, status: completed|absent, marks?, max_marks?, remark?}
    public function result()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(fn () => ['Interview result saved', $this->interviews->result($actor['branch_id'], $actor['user_id'], $params)]);
    }

    // POST /api/admission/AdmissionInterview/cancel  {interview_id, reason?}
    public function cancel()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(fn () => ['Interview cancelled', $this->interviews->cancel($actor['branch_id'], $actor['user_id'], (int) ($params['interview_id'] ?? 0), (string) ($params['reason'] ?? ''))]);
    }
}
