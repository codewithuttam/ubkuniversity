<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/admission/AdmissionBaseController.php';
require_once APPPATH . 'libraries/admission/AdmissionReviewService.php';

/**
 * Online Admission -> Applications (school side): dashboard, list, detail,
 * history, internal remarks, documents, status actions, correction / info
 * requests, admin edits, enquiry "Send admission link".
 *
 * D8: GET = admin + staff (view only). Every POST = admin only
 * (api_access.php rule + adminActor() here).
 * Docs: docs/Online Admssion/09-School-Admin-API-4-Applications-Review.md
 *       docs/Online Admssion/10-School-Admin-API-5-Enquiry-Invite.md
 */
class AdmissionApplication extends AdmissionBaseController
{
    private AdmissionReviewService $review;

    public function __construct()
    {
        parent::__construct();
        $this->review = new AdmissionReviewService();
    }

    // GET /api/admission/AdmissionApplication/dashboard?session_id=
    public function dashboard()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(fn () => ['Admission dashboard', $this->review->dashboard($actor['branch_id'], (int) $this->input->get('session_id'))]);
    }

    // GET /api/admission/AdmissionApplication/list?session_id=&class_id=&status=&search=&page=&per_page=...
    public function list()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(fn () => ['Applications', $this->review->listApplications($actor['branch_id'], (array) $this->input->get())]);
    }

    // GET /api/admission/AdmissionApplication/detail?id=
    public function detail()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(fn () => ['Application', $this->review->detail($actor['branch_id'], (int) $this->input->get('id')) + ['can_manage' => $actor['is_admin']]]);
    }

    // GET /api/admission/AdmissionApplication/history?id=
    public function history()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(fn () => ['Application history', $this->review->history($actor['branch_id'], (int) $this->input->get('id'))]);
    }

    // GET /api/admission/AdmissionApplication/remarks?id=
    public function remarks()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(fn () => ['Internal remarks', $this->review->remarks($actor['branch_id'], (int) $this->input->get('id'))]);
    }

    // GET /api/admission/AdmissionApplication/document?id=&document_id=  (file)
    public function document()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(function () use ($actor) {
            $file = $this->review->documentFile($actor['branch_id'], (int) $this->input->get('id'), (int) $this->input->get('document_id'));
            $inline = in_array((string) $this->input->get('inline'), ['1', 'true'], true);
            header('Content-Type: ' . $file['mime']);
            header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . str_replace(['"', "\r", "\n"], '', $file['name']) . '"');
            header('Content-Length: ' . filesize($file['path']));
            header('X-Content-Type-Options: nosniff');
            header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
            header('Cache-Control: private, no-store');
            readfile($file['path']);
            exit;
        });
    }

    // POST /api/admission/AdmissionApplication/status  {id, action, public_message?, internal_remark?, fields?, documents?}
    public function status()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(fn () => ['Application updated', $this->review->changeStatus(
            $actor['branch_id'],
            $actor['user_id'],
            (int) ($params['id'] ?? 0),
            (string) ($params['action'] ?? ''),
            $params
        )]);
    }

    // POST /api/admission/AdmissionApplication/bulkStatus  {ids: [], action, public_message?, internal_remark?}
    public function bulkStatus()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(function () use ($actor, $params) {
            $result = $this->review->bulkStatus($actor['branch_id'], $actor['user_id'], $params['ids'] ?? null, (string) ($params['action'] ?? ''), $params);
            return [$result['updated'] . ' updated, ' . $result['failed'] . ' not changed', $result];
        });
    }

    // POST /api/admission/AdmissionApplication/remark  {id, remark}
    public function remark()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(fn () => ['Remark added', $this->review->addRemark($actor['branch_id'], $actor['user_id'], (int) ($params['id'] ?? 0), (string) ($params['remark'] ?? ''))]);
    }

    // POST /api/admission/AdmissionApplication/update  {id, values: {field_key: value}, reason}
    public function update()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(fn () => ['Application data updated', $this->review->update(
            $actor['branch_id'],
            $actor['user_id'],
            (int) ($params['id'] ?? 0),
            $params['values'] ?? null,
            (string) ($params['reason'] ?? '')
        )]);
    }

    // POST /api/admission/AdmissionApplication/inviteEnquiry  {enquiry_id, session_id?, class_id?}
    public function inviteEnquiry()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(function () use ($actor, $params) {
            $result = $this->review->inviteEnquiry($actor['branch_id'], $actor['user_id'], (int) ($params['enquiry_id'] ?? 0), (int) ($params['session_id'] ?? 0), (int) ($params['class_id'] ?? 0));
            return [$result['sms']['sent'] ? 'Admission link sent by SMS' : 'Admission link created. SMS not sent (activate the "Admission Invite" SMS template), share it on WhatsApp instead.', $result];
        });
    }

    // GET /api/admission/AdmissionApplication/enquiryStatus?enquiry_ids=1,2,3
    public function enquiryStatus()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(fn () => ['Enquiry admission status', $this->review->enquiryStatus($actor['branch_id'], (string) $this->input->get('enquiry_ids'))]);
    }
}
