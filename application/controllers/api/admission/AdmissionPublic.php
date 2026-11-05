<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/admission/AdmissionPortalService.php';
require_once APPPATH . 'libraries/admission/AdmissionSettingsService.php';
require_once APPPATH . 'libraries/admission/AdmissionFormService.php';

/**
 * PUBLIC online-admission endpoints - no ERP login. The school comes only
 * from the {school_code} in the URL (AdmissionPortalService, master DB);
 * the request can never pick a schema or branch. Every "not found /
 * inactive / not installed" case is the same 404 so codes can't be probed.
 *
 * Routes (config/routes.php): /api/admission/public/{school_code}/school
 *                              /api/admission/public/{school_code}/form
 * Docs: docs/Online Admssion/04-Public-API-1-Admission-Page-School-Info.md,
 *       docs/Online Admssion/06-Public-API-2-Admission-Form.md
 */
class AdmissionPublic extends MY_Controller
{
    // GET /api/admission/public/{school_code}/school
    public function school(string $code = '')
    {
        if ($this->input->server('REQUEST_METHOD') !== 'GET') {
            $this->response(405, 'Method not allowed', []);
        }
        try {
            $portal = (new AdmissionPortalService())->resolveAndActivate($code);
            $info = (new AdmissionSettingsService())->publicInfo($portal['school_id']);

            header('Cache-Control: public, max-age=60');
            $this->response(200, 'School admission information', [
                'school_code' => $portal['school_code'],
                'code_changed' => $portal['code_changed'],
            ] + $info);
        } catch (AdmissionException $exception) {
            $this->response($exception->getHttpCode(), $exception->getMessage(), []);
        } catch (Throwable $throwable) {
            log_message('error', 'AdmissionPublic::school Error: ' . $throwable->getMessage());
            $this->response(404, AdmissionPortalService::NOT_FOUND, []);
        }
    }

    // GET /api/admission/public/{school_code}/form?session_id=&class_id=
    public function form(string $code = '')
    {
        if ($this->input->server('REQUEST_METHOD') !== 'GET') {
            $this->response(405, 'Method not allowed', []);
        }
        try {
            $sessionID = (int) $this->input->get('session_id');
            $classID = (int) $this->input->get('class_id');
            if ($sessionID <= 0 || $classID <= 0) {
                $this->response(400, 'session_id and class_id are required', []);
            }
            $portal = (new AdmissionPortalService())->resolveAndActivate($code);
            $form = (new AdmissionFormService())->publicForm($portal['school_id'], $sessionID, $classID);

            header('Cache-Control: public, max-age=60');
            $this->response(200, 'Admission form', ['school_code' => $portal['school_code']] + $form);
        } catch (AdmissionException $exception) {
            // 503 "not installed" is shown to the public as the same 404.
            if ($exception->getHttpCode() === 503) {
                $this->response(404, AdmissionPortalService::NOT_FOUND, []);
            }
            $this->response($exception->getHttpCode(), $exception->getMessage(), []);
        } catch (Throwable $throwable) {
            log_message('error', 'AdmissionPublic::form Error: ' . $throwable->getMessage());
            $this->response(404, AdmissionPortalService::NOT_FOUND, []);
        }
    }
}
