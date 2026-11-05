<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/admission/AdmissionBaseController.php';
require_once APPPATH . 'libraries/admission/AdmissionDocumentReviewService.php';

/**
 * Online Admission -> Document verification (Phase 6).
 * GET list = admin + staff. POST verify = admin only (api_access.php + adminActor()).
 * The file itself: AdmissionApplication/document.
 * Docs: docs/Online Admssion/11-School-Admin-API-6-Document-Verification.md
 */
class AdmissionDocuments extends AdmissionBaseController
{
    private AdmissionDocumentReviewService $docs;

    public function __construct()
    {
        parent::__construct();
        $this->docs = new AdmissionDocumentReviewService();
    }

    // GET /api/admission/AdmissionDocuments/list?application_id=
    public function list()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(fn () => ['Application documents', $this->docs->documents($actor['branch_id'], (int) $this->input->get('application_id'))]);
    }

    // POST /api/admission/AdmissionDocuments/verify
    // {application_id, documents: [{id, status, remark}], request_correction?, public_message?, internal_remark?}
    public function verify()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $correction = in_array($params['request_correction'] ?? false, [true, 1, '1', 'true', 'yes'], true)
            ? ['public_message' => (string) ($params['public_message'] ?? ''), 'internal_remark' => (string) ($params['internal_remark'] ?? '')]
            : null;
        $this->run(function () use ($actor, $params, $correction) {
            $result = $this->docs->verify($actor['branch_id'], $actor['user_id'], (int) ($params['application_id'] ?? 0), $params['documents'] ?? null, $correction);
            return [$correction !== null ? 'Documents reviewed and correction requested' : 'Documents reviewed', $result];
        });
    }
}
