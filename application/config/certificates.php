<?php
defined('BASEPATH') || exit('No direct script access allowed');

/*
| -------------------------------------------------------------------------
| Certificate Management module
| -------------------------------------------------------------------------
| Server-side settings that must NOT be editable by a school from the UI.
| School-editable options live in the certificate_settings table
| (PUT /api/certificates/settings).
*/

// Secure, non web-accessible storage for generated PDFs.
// application/secure/.htaccess denies all HTTP access to this tree.
$config['certificate_storage_root'] = APPPATH . 'secure/certificates/';

// Template assets (logo, signature, seal, background, image). Assets
// uploaded before this setting existed are still read from the secure root.
$config['certificate_asset_root'] = FCPATH . 'uploads/certificates/';

// Existing ERP upload folders the renderer may embed images from
// (relative to FCPATH). Only file names stored in ERP rows are appended -
// never a client supplied path.
$config['certificate_image_dirs'] = [
    'school_logo'   => 'uploads/branch/logo/',
    'student_photo' => 'uploads/student/profile/',
    'staff_photo'   => 'uploads/staff/Profile_picture/',
];

// Public page that verifies a certificate (usually the React app route).
// The QR code encodes <base>/<token>. Empty = this API's own
// /api/certificates/verify/<token> endpoint. A school can override it in
// certificate_settings.verification.base_url.
$config['certificate_verification_base_url'] = '';

// Hard limits that a school cannot raise through settings.
$config['certificate_max_bulk_entities'] = 500;
$config['certificate_max_bulk_download'] = 100;
$config['certificate_asset_max_bytes'] = 2 * 1024 * 1024;
$config['certificate_asset_max_dimension'] = 4000;
