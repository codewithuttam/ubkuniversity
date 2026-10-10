<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
defined('BASEPATH') OR exit('No direct script access allowed');


$route['default_controller'] = 'welcome/';
$route['payment'] = 'api/admin/Admin/fetchPaymentLinkData';

//=====Timetable API Routes---------->>
$route['api/timetable/save'] = 'api/Timetable/save';
$route['api/timetable/class/(:num)/section/(:num)'] = 'api/Timetable/classTimetable/$1/$2';
$route['api/timetable/teacher/(:num)'] = 'api/Timetable/teacherTimetable/$1';
$route['api/timetable/delete/(:num)/(:num)'] = 'api/Timetable/deleteTimetable/$1/$2';

// Backward-compatible aliases for renamed API methods
$route['api/branchapi/frontoffice/delete_enquiry/(:num)'] = 'api/branchapi/Frontoffice/deleteEnquiry/$1';
$route['api/branchapi/frontoffice/deletevisitors_purpose/(:num)'] = 'api/branchapi/Frontoffice/deleteVisitorsPurpose/$1';
$route['api/branchapi/academy/assign_class_subjects'] = 'api/branchapi/Academy/assignClassSubjects';
$route['api/branchapi/academy/addcoscholastic_category'] = 'api/branchapi/Academy/addCoscholasticCategory';
$route['api/branchapi/academy/getcoscholastic_category'] = 'api/branchapi/Academy/getCoscholasticCategory';
$route['api/branchapi/academy/add_coscholastic_skill'] = 'api/branchapi/Academy/addCoscholasticSkill';
$route['api/branchapi/library/BookCategorytable'] = 'api/branchapi/Library/bookCategoryTable';
// Transport bulk-upload endpoints moved out of Transport (was 82 methods) into
// TransportBulkUpload, keeping the public URLs under transport/ unchanged.
$route['api/branchapi/transport/assignTransportRoutesStudentBulk'] = 'api/branchapi/TransportBulkUpload/assignTransportRoutesStudentBulk';
$route['api/branchapi/transport/uploadroutebyCSV'] = 'api/branchapi/TransportBulkUpload/uploadroutebyCSV';
// Human-readable (no database ids) transport bulk assignment - see
// TransportBulkAssignService for the shared resolution/import logic.
$route['api/branchapi/transport/downloadBulkTemplate'] = 'api/branchapi/TransportBulkUpload/downloadBulkTemplate';
$route['api/branchapi/transport/validateBulkUpload'] = 'api/branchapi/TransportBulkUpload/validateBulkUpload';
$route['api/branchapi/transport/confirmBulkImport'] = 'api/branchapi/TransportBulkUpload/confirmBulkImport';
$route['api/branchapi/transport/downloadBulkErrorReport'] = 'api/branchapi/TransportBulkUpload/downloadBulkErrorReport';
$route['api/branchapi/transport/assignTransportRoutesManualBulk'] = 'api/branchapi/TransportBulkUpload/assignTransportRoutesManualBulk';
// Dynamic student Excel export (pick columns via checkboxes) - see docs/api/student-export-excel.md
$route['api/branchapi/student/export-columns'] = 'api/branchapi/StudentExport/exportColumns';
$route['api/branchapi/student/export-excel'] = 'api/branchapi/StudentExport/exportExcel';
// $route['404_override'] = '';
// $route['translate_uri_dashes'] = FALSE;

//=====Admin Page Routes---------->>

$route['api/accounting/vouchers'] = 'api/accounts/VoucherEntry/vouchers';
$route['api/accounting/vouchers/next-number'] = 'api/accounts/VoucherEntry/nextNumber';
$route['api/accounting/vouchers/(:num)/print'] = 'api/accounts/VoucherEntry/print/$1';
$route['api/accounting/vouchers/(:num)'] = 'api/accounts/VoucherEntry/voucher/$1';
$route['api/accounting/ledgers/search'] = 'api/accounts/VoucherEntry/ledgerSearch';
$route['api/accounting/payment-modes'] = 'api/accounts/VoucherEntry/paymentModes';

//=====Attendance + Leave + Holiday + Penalty API Routes---------->>
// Controllers live at application/controllers/api/staff_attendance/. CI3
// routes by literal URI segment (no hyphen-to-PascalCase translation and
// no verb-based dispatch), so every kebab-case resource path below needs
// an explicit route. Verb-ambiguous URIs (GET+PUT / GET+PUT+DELETE on the
// same path) route to one dispatcher method that branches on
// REQUEST_METHOD internally - see record()/rule()/type()/holiday()/
// request() in the respective controllers.

$route['api/staff_attendance/attendance'] = 'api/staff_attendance/Attendance/list';
$route['api/staff_attendance/attendance/absent'] = 'api/staff_attendance/Attendance/absent';
$route['api/staff_attendance/attendance/process'] = 'api/staff_attendance/Attendance/process';
$route['api/staff_attendance/attendance/rebuild-summary'] = 'api/staff_attendance/Attendance/rebuildSummary';
$route['api/staff_attendance/attendance/report/monthly/generate'] = 'api/staff_attendance/AttendanceReportGenerate/generate';
$route['api/staff_attendance/attendance/date/(:any)'] = 'api/staff_attendance/Attendance/byDate/$1';
$route['api/staff_attendance/attendance/staff/(:num)'] = 'api/staff_attendance/Attendance/byStaff/$1';
$route['api/staff_attendance/attendance/(:num)'] = 'api/staff_attendance/Attendance/record/$1';

$route['api/staff_attendance/attendance/report/daily'] = 'api/staff_attendance/AttendanceReport/daily';
$route['api/staff_attendance/attendance/report/monthly'] = 'api/staff_attendance/AttendanceReport/monthly';
$route['api/staff_attendance/attendance/report/payroll'] = 'api/staff_attendance/AttendanceReport/payroll';
$route['api/staff_attendance/attendance/report/staff/(:num)'] = 'api/staff_attendance/AttendanceReport/staff/$1';

$route['api/staff_attendance/attendance-summary'] = 'api/staff_attendance/AttendanceSummary/list';
$route['api/staff_attendance/attendance-summary/monthly'] = 'api/staff_attendance/AttendanceSummary/monthly';
$route['api/staff_attendance/attendance-summary/staff/(:num)'] = 'api/staff_attendance/AttendanceSummary/byStaff/$1';
$route['api/staff_attendance/attendance-summary/staff/(:num)/absent-details'] = 'api/staff_attendance/AttendanceSummaryDetails/absent/$1';
$route['api/staff_attendance/attendance-summary/staff/(:num)/penalty-details'] = 'api/staff_attendance/AttendanceSummaryDetails/penalty/$1';
$route['api/staff_attendance/attendance-summary/staff/(:num)/penalty-remove'] = 'api/staff_attendance/AttendancePenaltyRemove/remove/$1';

$route['api/staff_attendance/attendance-penalties/rules'] = 'api/staff_attendance/AttendancePenalties/index';
$route['api/staff_attendance/attendance-penalties/rules/(:num)'] = 'api/staff_attendance/AttendancePenalties/rule/$1';

$route['api/staff_attendance/leave-types'] = 'api/staff_attendance/LeaveTypes/index';
$route['api/staff_attendance/leave-types/(:num)'] = 'api/staff_attendance/LeaveTypes/type/$1';

$route['api/staff_attendance/leave-requests'] = 'api/staff_attendance/LeaveRequests/index';
$route['api/staff_attendance/leave-requests/(:num)/approve'] = 'api/staff_attendance/LeaveRequests/approve/$1';
$route['api/staff_attendance/leave-requests/(:num)/reject'] = 'api/staff_attendance/LeaveRequests/reject/$1';
$route['api/staff_attendance/leave-requests/(:num)/cancel'] = 'api/staff_attendance/LeaveRequests/cancel/$1';
$route['api/staff_attendance/leave-requests/(:num)'] = 'api/staff_attendance/LeaveRequests/request/$1';

$route['api/staff_attendance/leave-balances'] = 'api/staff_attendance/LeaveBalances/list';
$route['api/staff_attendance/leave-balances/initialize'] = 'api/staff_attendance/LeaveBalances/initialize';
$route['api/staff_attendance/leave-balances/adjust'] = 'api/staff_attendance/LeaveBalances/adjust';
$route['api/staff_attendance/leave-balances/staff/(:num)'] = 'api/staff_attendance/LeaveBalances/byStaff/$1';

$route['api/staff_attendance/holidays'] = 'api/staff_attendance/Holidays/index';
$route['api/staff_attendance/holidays/(:num)/roles/(:num)'] = 'api/staff_attendance/Holidays/removeRole/$1/$2';
$route['api/staff_attendance/holidays/(:num)/roles'] = 'api/staff_attendance/Holidays/roles/$1';
$route['api/staff_attendance/holidays/(:num)'] = 'api/staff_attendance/Holidays/holiday/$1';

$route['api/staff_attendance/payroll/department-register'] = 'api/staff_attendance/DepartmentPayrollReport/register';
$route['api/staff_attendance/payroll/department-register/print'] = 'api/staff_attendance/DepartmentPayrollReport/print';
$route['api/staff_attendance/payroll/department-register/export'] = 'api/staff_attendance/DepartmentPayrollReport/exportExcel';

//=====Generic Background Job API Routes---------->>
// Generic across every job_type (attendance.report today; notification.*,
// payroll.process, ... later) - never job-type-specific endpoints. The
// "/errors" route must stay above the bare job_id route, since CI3 routes
// match literal segments in declaration order and job_id is (:any).


$route['api/staff_attendance/report/generate'] = 'api/staff_attendance/AttendanceReportGenerate/generate';


$route['api/background-jobs/(:any)/errors'] = 'api/BackgroundJobs/errors/$1';
$route['api/background-jobs/(:any)'] = 'api/BackgroundJobs/status/$1';

//=====Payment Gateway API Routes (HDFC SmartGateway/Juspay)---------->>
// JWT-authenticated (Payment) vs server-to-server (PaymentWebhook) - see
// application/controllers/api/payment/ for details.
$route['api/payment/create'] = 'api/payment/Payment/create';
$route['api/payment/verify'] = 'api/payment/Payment/verify';
$route['api/payment/status/(:any)'] = 'api/payment/Payment/status/$1';
$route['api/payment/webhook/hdfc'] = 'api/payment/PaymentWebhook/hdfc';
$route['api/payment/sabReturn/(:any)'] = 'api/payment/PaymentWebhook/sabReturn/$1';
$route['api/payment/sabReturn/'] = 'api/payment/PaymentWebhook/sabReturn/';
$route['api/payment/sabwebhook/(:num)'] = 'api/payment/PaymentWebhook/sabwebhook/$1';
$route['api/payment/hdfcwebhook/(:num)'] = 'api/payment/PaymentWebhook/hdfcwebhook/$1';
// Browser-return landing target HDFC redirects to after hosted checkout -
// see HdfcSmartGateway::buildGatewayReturnUrl() / PaymentWebhook::hdfcReturn().
// branch_id/order_id travel as path segments, not query params - HDFC's
// bank/ACS redirect back to return_url drops the query string (confirmed via
// Apache access log: the actual callback hits this path with no "?" at all),
// so anything that needs to survive the round trip has to live in the path.
$route['api/payment/return/hdfc/(:any)/(:any)'] = 'api/payment/PaymentWebhook/hdfcReturn/$1/$2';
// Legacy/fallback route for any in-flight order created before this change.
$route['api/payment/return/hdfc'] = 'api/payment/PaymentWebhook/hdfcReturn';


//=====Google Authenticator (2FA) API Routes---------->>
// Admin login step 2 + authenticator management. Fees modify/delete endpoints
// are gated in MY_Controller via application/config/two_factor.php.
// Docs: docs/api/two-factor-authentication.md
$route['api/two-factor/verify-login'] = 'api/Branch/verifyTwoFactorLogin';
$route['api/two-factor/status'] = 'api/TwoFactor/status';
$route['api/two-factor/setup'] = 'api/TwoFactor/setup';
$route['api/two-factor/enable'] = 'api/TwoFactor/enable';
$route['api/two-factor/disable'] = 'api/TwoFactor/disable';
$route['api/two-factor/recovery-codes'] = 'api/TwoFactor/regenerateRecoveryCodes';
