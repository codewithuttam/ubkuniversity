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
$route['api/timetable/save_menual'] = 'api/Timetable/saveManual';
$route['api/timetable/class/(:num)/section/(:num)'] = 'api/Timetable/classTimetable/$1/$2';
$route['api/timetable/teacher/(:num)'] = 'api/Timetable/teacherTimetable/$1';
$route['api/timetable/delete/(:num)/(:num)'] = 'api/Timetable/deleteTimetable/$1/$2';

//=====Hostel inventory: `return` is a PHP keyword, so the method is returnItem.
$route['api/hostel/HostelInventory/return'] = 'api/hostel/HostelInventory/returnItem';

//=====Asset allocation: `return` is a PHP keyword, so the method is returnAsset.
$route['api/asset/AssetAllocation/return'] = 'api/asset/AssetAllocation/returnAsset';

//=====Subject-wise (lecture-wise) Attendance API Routes---------->>
// Controllers: application/controllers/api/subject_attendance/. Enabled per
// institute by the feature student_attendance_mode = period | both.
// Docs: docs/api/subject-wise-attendance-{admin,teacherapp,students}.md
$route['api/subject_attendance/student/settings'] = 'api/subject_attendance/StudentSubjectAttendance/settings';
$route['api/subject_attendance/student/summary/export'] = 'api/subject_attendance/StudentSubjectAttendance/summaryExport';
$route['api/subject_attendance/student/summary'] = 'api/subject_attendance/StudentSubjectAttendance/summary';
$route['api/subject_attendance/student/semesters'] = 'api/subject_attendance/StudentSubjectAttendance/semesters';
$route['api/subject_attendance/student/subject/(:num)'] = 'api/subject_attendance/StudentSubjectAttendance/subject/$1';
$route['api/subject_attendance/student/day'] = 'api/subject_attendance/StudentSubjectAttendance/day';
$route['api/subject_attendance/settings'] = 'api/subject_attendance/SubjectAttendance/settings';
$route['api/subject_attendance/lectures'] = 'api/subject_attendance/SubjectAttendance/lectures';
$route['api/subject_attendance/roster'] = 'api/subject_attendance/SubjectAttendance/roster';
$route['api/subject_attendance/mark'] = 'api/subject_attendance/SubjectAttendance/mark';
$route['api/subject_attendance/lecture/(:num)'] = 'api/subject_attendance/SubjectAttendance/lecture/$1';
$route['api/subject_attendance/history'] = 'api/subject_attendance/SubjectAttendance/history';
$route['api/subject_attendance/substitutes'] = 'api/subject_attendance/SubjectAttendance/substitutes';
$route['api/subject_attendance/substitutes/(:num)'] = 'api/subject_attendance/SubjectAttendance/substitute/$1';
$route['api/subject_attendance/report/(:any)/export'] = 'api/subject_attendance/SubjectAttendance/export/$1';
$route['api/subject_attendance/report/semester'] = 'api/subject_attendance/SubjectAttendance/semester';
$route['api/subject_attendance/report/pending'] = 'api/subject_attendance/SubjectAttendance/pending';
$route['api/subject_attendance/report/summary'] = 'api/subject_attendance/SubjectAttendance/summary';
$route['api/subject_attendance/report/shortage'] = 'api/subject_attendance/SubjectAttendance/shortage';
$route['api/subject_attendance/report/register'] = 'api/subject_attendance/SubjectAttendance/register';
$route['api/subject_attendance/report/day'] = 'api/subject_attendance/SubjectAttendance/day';
$route['api/subject_attendance/report/student/(:num)'] = 'api/subject_attendance/SubjectAttendance/student/$1';

//=====Academic terms (semesters) API Routes---------->>
$route['api/academic_terms'] = 'api/academic_terms/AcademicTerms/index';
$route['api/academic_terms/(:num)'] = 'api/academic_terms/AcademicTerms/term/$1';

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
// Complete fees collection with head (fee-group-wise) + Excel - see docs/api/Complete-fees-collection-Withhead.md
$route['api/branchapi/fees-collection-head/report'] = 'api/branchapi/FeesCollectionHeadReport/report';
$route['api/branchapi/fees-collection-head/export'] = 'api/branchapi/FeesCollectionHeadReport/exportExcel';
// Report > Student Report (student details, filters, Excel/PDF) - see docs/api/student-report.md
$route['api/branchapi/student-report/filter-options'] = 'api/branchapi/StudentReport/filterOptions';
$route['api/branchapi/student-report/list'] = 'api/branchapi/StudentReport/list';
$route['api/branchapi/student-report/export-excel'] = 'api/branchapi/StudentReport/exportExcel';
$route['api/branchapi/student-report/export-pdf'] = 'api/branchapi/StudentReport/exportPdf';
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

//=====Staff Leaving / Separation + Final Settlement API Routes---------->>
// Controller: application/controllers/api/staff_separation/StaffSeparations.php
// Docs: docs/api/STAFF_SEPARATION_API.md. Tables come from the manually
// applied database/staff_separation_migration.sql (503 until it is run).
$route['api/staff_separation/eligible-staff'] = 'api/staff_separation/StaffSeparations/eligibleStaff';
$route['api/staff_separation/separations'] = 'api/staff_separation/StaffSeparations/index';
$route['api/staff_separation/separations/(:num)'] = 'api/staff_separation/StaffSeparations/separation/$1';
$route['api/staff_separation/separations/(:num)/settlement/calculate'] = 'api/staff_separation/StaffSeparations/action/$1/settlement-calculate';
$route['api/staff_separation/separations/(:num)/settlement/approve'] = 'api/staff_separation/StaffSeparations/action/$1/settlement-approve';
$route['api/staff_separation/separations/(:num)/settlement/pay'] = 'api/staff_separation/StaffSeparations/action/$1/settlement-pay';
$route['api/staff_separation/separations/(:num)/(approve|reject|cancel|reopen|correct|finalize)'] = 'api/staff_separation/StaffSeparations/action/$1/$2';


$route['api/background-jobs/(:any)/errors'] = 'api/BackgroundJobs/errors/$1';
$route['api/background-jobs/(:any)'] = 'api/BackgroundJobs/status/$1';

//=====Payment Gateway API Routes (HDFC SmartGateway/Juspay)---------->>
// JWT-authenticated (Payment) vs server-to-server (PaymentWebhook) - see
// application/controllers/api/payment/ for details.
$route['api/payment/create'] = 'api/payment/Payment/create';
$route['api/payment/verify'] = 'api/payment/Payment/verify';
$route['api/payment/status/(:any)'] = 'api/payment/Payment/status/$1';
$route['api/payment/webhook/hdfc'] = 'api/payment/PaymentWebhook/hdfc';
// Admin: re-check missed online payments (recipt_genrated = 'NO') with the school's gateway.
$route['api/payment/reconcile/gateways'] = 'api/payment/PaymentReconcile/gateways';
$route['api/payment/reconcile/pending'] = 'api/payment/PaymentReconcile/pendingOrders';
$route['api/payment/reconcile/check'] = 'api/payment/PaymentReconcile/enquiry';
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
// Razorpay / Axis Bank: Checkout callback_url (web redirect mode) + webhook.
$route['api/payment/return/razorpay/(:any)/(:any)'] = 'api/payment/PaymentWebhook/razorpayReturn/$1/$2';
$route['api/payment/razorpaywebhook/(:num)'] = 'api/payment/PaymentWebhook/razorpaywebhook/$1';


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
//=====Certificate Management API Routes---------->>
// Controllers: application/controllers/api/certificates/. Docs (frontend):
// docs/api/CERTIFICATE_MANAGEMENT_API.md. Tables come from the separate,
// manually executed package database/migrations/certificates/ - until it is
// run for a tenant every route except /status answers 503
// CERTIFICATE_MODULE_NOT_INSTALLED. Verb-ambiguous paths route to one
// dispatcher method that branches on REQUEST_METHOD; literal sub-paths
// (bulk-action, bulk-download) stay above the (:num) routes.
$route['api/certificates/status'] = 'api/certificates/CertificateSettings/status';
$route['api/certificates/settings'] = 'api/certificates/CertificateSettings/settings';
$route['api/certificates/reports'] = 'api/certificates/CertificateSettings/reports';
$route['api/certificates/audit-logs'] = 'api/certificates/CertificateSettings/auditLogs';
$route['api/certificates/types'] = 'api/certificates/CertificateTypes/index';
$route['api/certificates/types/(:num)'] = 'api/certificates/CertificateTypes/type/$1';
$route['api/certificates/placeholders'] = 'api/certificates/CertificateTypes/placeholders';
$route['api/certificates/templates'] = 'api/certificates/CertificateTemplates/index';
$route['api/certificates/templates/(:num)'] = 'api/certificates/CertificateTemplates/template/$1';
$route['api/certificates/templates/(:num)/duplicate'] = 'api/certificates/CertificateTemplates/duplicate/$1';
$route['api/certificates/templates/(:num)/publish'] = 'api/certificates/CertificateTemplates/publish/$1';
$route['api/certificates/templates/(:num)/versions'] = 'api/certificates/CertificateTemplates/versions/$1';
$route['api/certificates/assets'] = 'api/certificates/CertificateAssets/index';
$route['api/certificates/assets/(:num)'] = 'api/certificates/CertificateAssets/asset/$1';
$route['api/certificates/entities'] = 'api/certificates/CertificateRequests/entities';
$route['api/certificates/preview'] = 'api/certificates/CertificateRequests/preview';
$route['api/certificates/generate'] = 'api/certificates/CertificateRequests/generate';
$route['api/certificates/bulk-generate'] = 'api/certificates/CertificateRequests/bulkGenerate';
$route['api/certificates/requests'] = 'api/certificates/CertificateRequests/index';
$route['api/certificates/requests/bulk-action'] = 'api/certificates/CertificateRequests/bulkAction';
$route['api/certificates/requests/(:num)'] = 'api/certificates/CertificateRequests/request/$1';
$route['api/certificates/requests/(:num)/submit'] = 'api/certificates/CertificateRequests/submit/$1';
$route['api/certificates/requests/(:num)/approve'] = 'api/certificates/CertificateRequests/approve/$1';
$route['api/certificates/requests/(:num)/reject'] = 'api/certificates/CertificateRequests/reject/$1';
$route['api/certificates/requests/(:num)/return'] = 'api/certificates/CertificateRequests/returnRequest/$1';
$route['api/certificates/requests/(:num)/cancel'] = 'api/certificates/CertificateRequests/cancel/$1';
$route['api/certificates/requests/(:num)/issue'] = 'api/certificates/CertificateRequests/issue/$1';
$route['api/certificates/issued'] = 'api/certificates/CertificateIssued/index';
$route['api/certificates/issued/bulk-download'] = 'api/certificates/CertificateIssued/bulkDownload';
$route['api/certificates/issued/(:num)'] = 'api/certificates/CertificateIssued/show/$1';
$route['api/certificates/issued/(:num)/download'] = 'api/certificates/CertificateIssued/download/$1';
$route['api/certificates/issued/(:num)/reprint'] = 'api/certificates/CertificateIssued/reprint/$1';
$route['api/certificates/issued/(:num)/history'] = 'api/certificates/CertificateIssued/history/$1';
$route['api/certificates/(:num)/revoke'] = 'api/certificates/CertificateIssued/revoke/$1';
$route['api/certificates/verify/(:any)'] = 'api/certificates/CertificateVerify/verify/$1';

// Report Card Studio - template designer storage.
// See docs/api/REPORT_CARD_DESIGNER_TEMPLATE_API.md
$route['api/reportcard/designer/templates'] = 'api/reportcard/ReportCardDesignerTemplates/templates';
$route['api/reportcard/designer/templates/(:any)/duplicate'] = 'api/reportcard/ReportCardDesignerTemplates/duplicate/$1';
$route['api/reportcard/designer/templates/(:any)'] = 'api/reportcard/ReportCardDesignerTemplates/template/$1';

// Online Admission - public (no login) endpoints. The school comes only from
// {school_code}; see docs/Online Admssion/README.md.
$route['api/admission/public/(:any)/school'] = 'api/admission/AdmissionPublic/school/$1';
$route['api/admission/public/(:any)/form'] = 'api/admission/AdmissionPublic/form/$1';
// Applicant (OTP token in X-Applicant-Token) - AdmissionApply.
$route['api/admission/public/(:any)/otp/send'] = 'api/admission/AdmissionApply/otpSend/$1';
$route['api/admission/public/(:any)/otp/verify'] = 'api/admission/AdmissionApply/otpVerify/$1';
$route['api/admission/public/(:any)/logout'] = 'api/admission/AdmissionApply/logout/$1';
$route['api/admission/public/(:any)/track'] = 'api/admission/AdmissionApply/track/$1';
$route['api/admission/public/(:any)/invite'] = 'api/admission/AdmissionApply/invite/$1';
$route['api/admission/public/(:any)/applications']['GET'] = 'api/admission/AdmissionApply/mine/$1';
$route['api/admission/public/(:any)/applications']['POST'] = 'api/admission/AdmissionApply/create/$1';
$route['api/admission/public/(:any)/applications/(:num)'] = 'api/admission/AdmissionApply/show/$1/$2';
$route['api/admission/public/(:any)/applications/(:num)/save'] = 'api/admission/AdmissionApply/save/$1/$2';
$route['api/admission/public/(:any)/applications/(:num)/documents'] = 'api/admission/AdmissionApply/upload/$1/$2';
$route['api/admission/public/(:any)/applications/(:num)/documents/(:num)'] = 'api/admission/AdmissionApply/download/$1/$2/$3';
$route['api/admission/public/(:any)/applications/(:num)/documents/(:num)/delete'] = 'api/admission/AdmissionApply/deleteDocument/$1/$2/$3';
$route['api/admission/public/(:any)/applications/(:num)/submit'] = 'api/admission/AdmissionApply/submit/$1/$2';
$route['api/admission/public/(:any)/applications/(:num)/acknowledgement'] = 'api/admission/AdmissionApply/acknowledgement/$1/$2';
// Phase 8 payments + Phase 9 selection letter (applicant)
$route['api/admission/public/(:any)/applications/(:num)/payments'] = 'api/admission/AdmissionApply/payments/$1/$2';
$route['api/admission/public/(:any)/applications/(:num)/payments/status'] = 'api/admission/AdmissionApply/paymentStatus/$1/$2';
$route['api/admission/public/(:any)/applications/(:num)/payments/(:num)/receipt'] = 'api/admission/AdmissionApply/paymentReceipt/$1/$2/$3';
$route['api/admission/public/(:any)/applications/(:num)/pay'] = 'api/admission/AdmissionApply/pay/$1/$2';
$route['api/admission/public/(:any)/applications/(:num)/letter'] = 'api/admission/AdmissionApply/letter/$1/$2';
$route['api/admission/public/(:any)/payment-return'] = 'api/admission/AdmissionApply/paymentReturn/$1';
$route['api/admission/public/(:any)/payment-return/sabpaisa'] = 'api/admission/AdmissionApply/paymentReturnSabPaisa/$1';
