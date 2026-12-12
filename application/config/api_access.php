<?php
defined('BASEPATH') || exit('No direct script access allowed');

/*
| -------------------------------------------------------------------------
| API access policy (route -> allowed login audiences)
| -------------------------------------------------------------------------
| Enforced for every routed controller method by hooks/Api_access_gate.php,
| before the action runs. Audiences come from the verified JWT
| (CreatorJwt::audienceOf):
|   admin       branch administrator login (role "school")
|   staff       staff / teacher / principal logins
|   student     student app (also used by parents)
|   marketing   marketing staff app
|   superadmin  superadmin panel
|
| Keys are lower-case and matched against the resolved route, most specific
| first: "dir/class::method", then "dir/class", then "dir/" prefixes, then
| 'default'. A route that matches nothing gets 'default', so a new
| controller is admin/staff-only until it is listed here - student, parent
| and unknown-role tokens are never allowed unless a rule names them.
|
| 'public' means no token is required; such methods must authenticate the
| caller some other way (login credentials, webhook signature, ...).
*/

$adminStaff = array('admin', 'staff');
$withStudent = array('admin', 'staff', 'student');

$config['enabled'] = true;

$config['default'] = $adminStaff;

$config['rules'] = array(
    // ---- Public: logins, token refresh, webhooks, certificate verification
    'welcome' => 'public',
    'api/branch::branchlogin' => 'public',
    'api/branch::stafflogin' => 'public',
    'api/branch::verifytwofactorlogin' => 'public',
    'api/sdk/schoollogin::index' => 'public',
    'api/sdk/schoollogin::refreshtoken' => 'public',
    'api/staff/login::stafflogin' => 'public',
    'api/staff/login::checkstaffwithemail' => 'public',
    'api/staff/principalapp/login::index' => 'public',
    'api/marketing/marketingstafflogin::index' => 'public',
    'api/student/login::studentlogin' => 'public',
    'api/student/login::studentexistence' => 'public',
    'api/student/login::forgotpassword' => 'public',   // requires a verified Firebase phone OTP token
    'api/payment/paymentwebhook' => 'public',          // gateway callbacks, own signature/Basic auth
    'api/public_data::getsabpaisacallback' => 'public',
    'api/certificates/certificateverify' => 'public',  // QR verification page

    // ---- Student / parent app
    'api/student/' => array('student'),
    'api/student/login' => array('student'),           // resetpassword (change own password)
    'api/student/homework' => $adminStaff,             // teacher app: create/update/delete homework
    'api/student/homework::homeworklist' => array('student'),
    'api/student/homework::submithomework' => array('student'),
    'api/student/homework::uploadprofilepic' => array('student'),
    'api/student/studentdetails' => $adminStaff,       // admin: student login credentials, categories
    'api/student/notice' => $withStudent,
    // Shared endpoints the student app calls outside api/student/
    'api/branch::branchdetailsforstudent' => $withStudent,
    'api/branchapi/dashboard::branchstatus' => $withStudent,
    'api/branchapi/generalsettings::getlegalpage' => $withStudent,
    'api/branchapi/homeworks::uploadhomework' => $withStudent,
    'api/branchapi/student::uploadprofilepic' => $withStudent,
    'api/timetable::classtimetable' => $withStudent,
    'api/institutionprofile::profile' => $withStudent,   // college/school words, refreshed after login
    // Subject-wise attendance: staff/teacher endpoints stay admin+staff (the
    // service limits teachers to their own lectures); the student app only
    // reads its own data through StudentSubjectAttendance.
    'api/subject_attendance/' => $adminStaff,
    'api/subject_attendance/studentsubjectattendance' => array('student'),
    // Semesters: GET for admin + staff, changes checked for role "school" in
    // the controller. Students get their semesters from the route above.
    'api/academic_terms/' => $adminStaff,
    // HDFC checkout create/verify/status - Payment.php limits a student to
    // their own staged orders.
    'api/payment/payment' => $withStudent,
    // SabPaisa checkout checksum - the student app signs its own payment
    // request; branch comes from the token, secret key never leaves the server.
    'api/payment_gateway/paymentprocess::getchecksum' => $withStudent,

    // ---- Marketing app
    'api/marketing/' => array('marketing'),

    // ---- Superadmin
    'api/superadmin' => array('superadmin', 'admin', 'staff'),   // uploadFile is used by the teacher app
    'api/superadminapi/' => array('superadmin', 'admin', 'staff'),

    // ---- Branch-administrator only
    'api/permission/menu::addroles' => array('admin'),
    'api/permission/menu::editroles' => array('admin'),
    'api/permission/menu::addbranchpermission' => array('admin'),
    'api/payment_gateway/paymentprocess::savegatewayconfig' => array('admin'),
    'api/payment_gateway/paymentprocess::switchpaymentgateway' => array('admin'),
    // Returns only FRONTEND_CONFIG_FIELDS (no secret key); the student app needs it for checkout.
    'api/payment_gateway/paymentprocess::getpaymentconfig' => array('admin', 'student'),
    // Returns only id/gateway/status for the branch; the student app picks the active gateway from it.
    'api/payment_gateway/paymentprocess::getpaymentgatewaylist' => array('admin', 'student'),
    'api/hostel/hostelfee::delete' => array('admin'),                  // delete generated hostel fees
    'api/payment/paymentreconcile' => array('admin'),   // missed txn enquiry (SabPaisa / HDFC) + receipt
    'api/staff_separation/' => array('admin'),
    'api/university/' => $adminStaff,                  // org structure: staff may read; writes are admin only (service)
    'api/university/examverify' => 'public',           // hall ticket QR verification (token checked by ExamVerify)
    'api/university/studentfees' => array('student'),  // U7 student self-service: own fee account and online payment (student checked again in code)
    'api/university/recruitmentpublic' => 'public',      // U11b candidate portal: school from the URL code, candidate token checked in the controller
    'api/university/phdself' => array('student'),      // U8 scholar self-service: own PhD record (student checked again in code)
    'api/university/awardself' => array('student'),    // U6 student self-service: own awards, clearance, requests, convocation (student checked again in code)
    'api/university/caseself' => $withStudent,          // M18 "My cases": students and staff file and follow their own cases (party checked in code; admin refused there)
    'api/university/casepublic' => 'public',            // M18 public grievance cells page: school from the admission code in the URL, no case data
    'api/university/welfareself' => array('student'),  // U12 "My welfare": own penalties and anti-ragging affidavits (student checked again in code)
    // Institution words / features: settings and saving (profile is above).
    'api/institutionprofile' => array('admin'),
    // Library card numbers. cardNumberConfig stays admin/staff (staff read
    // the settings); its POST (save) checks for admin in the controller.
    'api/branchapi/library::correctcardnumber' => array('admin'),
    'api/branchapi/library::cardnumberaudit' => array('admin'),
    // Online Admission. Public form endpoints need no token (the school
    // comes from the school_code in the URL). D8: staff are view-only, so
    // every endpoint that changes something is admin-only.
    'api/admission/admissionpublic' => 'public',
    'api/admission/admissionapply' => 'public',   // applicant OTP token checked in the controller
    'api/admission/admissionsettings::save' => array('admin'),
    'api/admission/admissionsettings::classes' => array('admin'),
    'api/admission/admissionsettings::toggle' => array('admin'),
    'api/admission/admissionlink::code' => array('admin'),
    'api/admission/admissionlink::status' => array('admin'),
    'api/admission/admissionform::savedraft' => array('admin'),
    'api/admission/admissionform::resetdraft' => array('admin'),
    'api/admission/admissionform::publish' => array('admin'),
    'api/admission/admissionform::assign' => array('admin'),
    // Applications (Phase 5): GET = admin + staff (view), every change = admin
    'api/admission/admissionapplication::status' => array('admin'),
    'api/admission/admissionapplication::bulkstatus' => array('admin'),
    'api/admission/admissionapplication::remark' => array('admin'),
    'api/admission/admissionapplication::update' => array('admin'),
    'api/admission/admissionapplication::inviteenquiry' => array('admin'),
    // Documents, rounds, shortlist (Phase 6): GET = admin + staff, changes = admin
    'api/admission/admissiondocuments::verify' => array('admin'),
    'api/admission/admissionrounds::save' => array('admin'),
    'api/admission/admissionrounds::delete' => array('admin'),
    'api/admission/admissionshortlist::shortlist' => array('admin'),
    'api/admission/admissionshortlist::remove' => array('admin'),
    'api/admission/admissionshortlist::assign' => array('admin'),
    // Interviews, entrance exams, merit + selection (Phase 7): GET = admin + staff, changes = admin
    'api/admission/admissioninterview::schedule' => array('admin'),
    'api/admission/admissioninterview::reschedule' => array('admin'),
    'api/admission/admissioninterview::result' => array('admin'),
    'api/admission/admissioninterview::cancel' => array('admin'),
    'api/admission/admissionentranceexam::save' => array('admin'),
    'api/admission/admissionentranceexam::delete' => array('admin'),
    'api/admission/admissionentranceexam::assign' => array('admin'),
    'api/admission/admissionentranceexam::unassign' => array('admin'),
    'api/admission/admissionentranceexam::marks' => array('admin'),
    'api/admission/admissionselection::generatemerit' => array('admin'),
    'api/admission/admissionselection::publishmerit' => array('admin'),
    'api/admission/admissionselection::deletemerit' => array('admin'),
    'api/admission/admissionselection::select' => array('admin'),
    'api/admission/admissionselection::waitlist' => array('admin'),
    'api/admission/admissionselection::promote' => array('admin'),
    // Payments (Phase 8) + conversion (Phase 9): GET = admin + staff, changes = admin
    'api/admission/admissionpayment::requestfee' => array('admin'),
    'api/admission/admissionpayment::recordoffline' => array('admin'),
    'api/admission/admissionpayment::waive' => array('admin'),
    'api/admission/admissionpayment::refund' => array('admin'),
    'api/admission/admissionpayment::recheck' => array('admin'),
    'api/admission/admissionconversion::convert' => array('admin'),
    'api/admission/admissionconversion::resendlogin' => array('admin'),
);

unset($adminStaff, $withStudent);
