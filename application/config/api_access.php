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
    // HDFC checkout create/verify/status - Payment.php limits a student to
    // their own staged orders.
    'api/payment/payment' => $withStudent,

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
    'api/payment_gateway/paymentprocess::getpaymentconfig' => array('admin'),
    'api/payment/paymentreconcile' => array('admin'),   // missed txn enquiry (SabPaisa / HDFC) + receipt
    'api/staff_separation/' => array('admin'),
    // Institution words / features: settings and saving (profile is above).
    'api/institutionprofile' => array('admin'),
    // Library card numbers. cardNumberConfig stays admin/staff (staff read
    // the settings); its POST (save) checks for admin in the controller.
    'api/branchapi/library::correctcardnumber' => array('admin'),
    'api/branchapi/library::cardnumberaudit' => array('admin'),
);

unset($adminStaff, $withStudent);
