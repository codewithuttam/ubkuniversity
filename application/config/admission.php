<?php
defined('BASEPATH') || exit('No direct script access allowed');

/*
| -------------------------------------------------------------------------
| Online Admission
| -------------------------------------------------------------------------
| public_base_url  The public React admission app. The school's link is
|                  public_base_url . {school_code}
|                  e.g. https://easy.ubkerp.com/admission/GIS82
| reserved_codes   Words a school may not take as its code (they would
|                  clash with app routes).
| sms_driver       'sms' = send through the tenant sms_setting gateway;
|                  'log' = do not send, write the SMS to
|                  application/logs/admission-sms-YYYY-MM-DD.log and return
|                  the OTP in the API response as dev_otp. 'log' is forced
|                  off in production.
| upload_root      Private folder for applicant documents (denied over HTTP).
*/
$isProduction = defined('ENVIRONMENT') && ENVIRONMENT === 'production';
$config['admission'] = array(
    'public_base_url' => $isProduction
        ? 'https://easy.ubkerp.com/admission/'
        : 'http://localhost:3000/admission/',
    // Dev sends real SMS too (gateway from the tenant sms_setting table).
    // Set to 'log' to test without sending.
    'sms_driver' => 'sms',
    'otp_ttl_minutes' => 10,
    'otp_max_attempts' => 5,
    'otp_resend_seconds' => 60,
    'otp_max_per_mobile_15min' => 3,
    'otp_max_per_ip_hour' => 10,
    'token_ttl_minutes' => 120,
    'max_drafts_per_mobile' => 3,
    'invite_ttl_days' => 30,          // enquiry "Send admission link" validity (D9)
    // Phase 9: copy the applicant photo to the ERP image server (upload.php)
    // on conversion. Off outside production so tests never upload there.
    'photo_copy_enabled' => $isProduction,
    'upload_root' => FCPATH . 'secure/admission/',
    'reserved_codes' => array(
        'admin', 'api', 'app', 'apply', 'login', 'logout', 'public', 'track',
        'status', 'help', 'support', 'www', 'erp', 'ubk', 'ubkerp', 'school',
        'test', 'demo', 'new', 'edit', 'settings',
    ),
);
unset($isProduction);
