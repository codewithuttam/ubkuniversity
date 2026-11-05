<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/admission/AdmissionBaseController.php';
require_once APPPATH . 'libraries/admission/AdmissionConversionService.php';

/**
 * Online Admission -> Selection letter + convert to ERP student (Phase 9).
 * GET letter / preview / logs / step3 = admin + staff. convert / resendLogin = admin only.
 * Docs: docs/Online Admssion/17-School-Admin-API-12-Selection-Letter-and-Conversion.md
 */
class AdmissionConversion extends AdmissionBaseController
{
    private AdmissionConversionService $conversion;

    public function __construct()
    {
        parent::__construct();
        $this->conversion = new AdmissionConversionService();
    }

    // GET /api/admission/AdmissionConversion/letter?id=  (PDF)
    public function letter()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(function () use ($actor) {
            $pdf = $this->conversion->letterPdf($actor['branch_id'], (int) $this->input->get('id'), null);
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $pdf['filename'] . '"');
            header('Cache-Control: private, no-store');
            header('X-Content-Type-Options: nosniff');
            header('Content-Length: ' . strlen($pdf['pdf']));
            echo $pdf['pdf'];
            exit;
        });
    }

    // GET /api/admission/AdmissionConversion/preview?id=
    public function preview()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(fn () => ['Conversion preview', $this->conversion->preview($actor['branch_id'], (int) $this->input->get('id'))]);
    }

    // POST /api/admission/AdmissionConversion/convert  {id, section_id, admission_date?, roll_no?, force?, force_reason?}
    public function convert()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(function () use ($actor, $params) {
            $result = $this->conversion->convert($actor['branch_id'], $actor['user_id'], $params);
            return [$result['already_converted'] ? 'Already converted' : 'Student created: admission number ' . $result['student']['admission_no'], $result];
        });
    }

    // POST /api/admission/AdmissionConversion/resendLogin  {id}
    public function resendLogin()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(function () use ($actor, $params) {
            $result = $this->conversion->resendLogin($actor['branch_id'], (int) ($params['id'] ?? 0));
            return [$result['login_sms']['sent'] ? 'Login details sent by SMS' : 'SMS not sent (activate the "Admission Login" SMS template)', $result];
        });
    }

    // GET /api/admission/AdmissionConversion/step3?id=  (D4 pre-fill for the existing Step 3 fee screen)
    public function step3()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(fn () => ['Step 3 pre-fill', $this->conversion->step3($actor['branch_id'], (int) $this->input->get('id'))]);
    }

    // GET /api/admission/AdmissionConversion/logs?id=
    public function logs()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(fn () => ['Conversion logs', $this->conversion->logs($actor['branch_id'], (int) $this->input->get('id'))]);
    }
}
