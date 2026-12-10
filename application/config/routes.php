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

//=====University organisation structure API (module M2 / U1)---------->>
// Controller: application/controllers/api/university/OrgUnits.php
// Docs: docs/api/university-module/org-structure.md. Tables come from tenant
// migration 20261205_002_uni_org_units (503 until it has run).
$route['api/university/unit-types'] = 'api/university/OrgUnits/unitTypes';
$route['api/university/departments'] = 'api/university/OrgUnits/departments';
$route['api/university/org-units'] = 'api/university/OrgUnits/index';
$route['api/university/org-units/(:num)/campus'] = 'api/university/OrgUnits/campus/$1';
$route['api/university/org-units/(:num)'] = 'api/university/OrgUnits/unit/$1';

//=====University positions, staff scopes and approvals API (modules M3 / M4, U1c)---------->>
// Controllers: application/controllers/api/university/Scopes.php, Approvals.php
// Docs: docs/api/university-module/scopes-and-approvals.md. Tables come from
// tenant migrations 20261205_003 / 004 (503 until they have run).
$route['api/university/positions'] = 'api/university/Scopes/positions';
$route['api/university/positions/([a-z][a-z0-9_]{1,29})'] = 'api/university/Scopes/position/$1';
$route['api/university/scopes'] = 'api/university/Scopes/index';
$route['api/university/scopes/(:num)'] = 'api/university/Scopes/scope/$1';
$route['api/university/my-units'] = 'api/university/Scopes/myUnits';
$route['api/university/approval-chains'] = 'api/university/Approvals/chains';
$route['api/university/approval-chains/(:num)'] = 'api/university/Approvals/chain/$1';
$route['api/university/approval-chains/(:num)/(activate|deactivate)'] = 'api/university/Approvals/chainState/$1/$2';
$route['api/university/approvals'] = 'api/university/Approvals/index';
$route['api/university/approvals/inbox'] = 'api/university/Approvals/inbox';
$route['api/university/approvals/(:num)'] = 'api/university/Approvals/instance/$1';
$route['api/university/approvals/(:num)/(approve|reject|return|comment|resubmit|cancel)'] = 'api/university/Approvals/action/$1/$2';

// University curriculum (U2): programmes, class mapping, regulations, courses, schemes.
// Controllers: application/controllers/api/university/Programmes.php, Curriculum.php
// Docs: docs/api/university-module/curriculum.md
$route['api/university/curriculum-options'] = 'api/university/Programmes/options';
$route['api/university/programmes'] = 'api/university/Programmes/index';
$route['api/university/programmes/(:num)'] = 'api/university/Programmes/programme/$1';
$route['api/university/programmes/(:num)/classes'] = 'api/university/Programmes/classes/$1';
$route['api/university/regulations'] = 'api/university/Programmes/regulations';
$route['api/university/regulations/(:num)'] = 'api/university/Programmes/regulation/$1';
$route['api/university/regulations/(:num)/(submit|archive|new-version)'] = 'api/university/Programmes/regulationAction/$1/$2';
$route['api/university/courses'] = 'api/university/Curriculum/courses';
$route['api/university/courses/(:num)'] = 'api/university/Curriculum/course/$1';
$route['api/university/schemes'] = 'api/university/Curriculum/schemes';
$route['api/university/schemes/(:num)'] = 'api/university/Curriculum/scheme/$1';
$route['api/university/schemes/(:num)/(submit|archive|copy|close)'] = 'api/university/Curriculum/schemeAction/$1/$2';
// University student lifecycle (module U3: enrolment, status, semester and course registration, credit transfer, ABC).
// Controllers: application/controllers/api/university/Students.php, Registrations.php, Credits.php
// Docs: docs/api/university-module/students.md
$route['api/university/student-options'] = 'api/university/Students/options';
$route['api/university/student-number-series'] = 'api/university/Students/numberSeries';
$route['api/university/students'] = 'api/university/Students/index';
$route['api/university/students/not-enrolled'] = 'api/university/Students/notEnrolled';
$route['api/university/students/enrol-bulk'] = 'api/university/Students/enrolBulk';
$route['api/university/students/(:num)'] = 'api/university/Students/student/$1';
$route['api/university/students/(:num)/status'] = 'api/university/Students/status/$1';
$route['api/university/students/(:num)/eligibility'] = 'api/university/Students/eligibility/$1';
$route['api/university/semester-registrations'] = 'api/university/Registrations/index';
$route['api/university/semester-registrations/bulk'] = 'api/university/Registrations/bulk';
$route['api/university/semester-registrations/fees'] = 'api/university/Registrations/fees';
$route['api/university/semester-registrations/(:num)'] = 'api/university/Registrations/registration/$1';
$route['api/university/semester-registrations/(:num)/cancel'] = 'api/university/Registrations/cancel/$1';
$route['api/university/semester-registrations/(:num)/courses'] = 'api/university/Registrations/courses/$1';
$route['api/university/semester-registrations/(:num)/courses/(:num)/drop'] = 'api/university/Registrations/dropCourse/$1/$2';
$route['api/university/credit-transfers'] = 'api/university/Credits/transfers';
$route['api/university/credit-transfers/(:num)'] = 'api/university/Credits/transfer/$1';
$route['api/university/credit-transfers/(:num)/submit'] = 'api/university/Credits/submitTransfer/$1';
$route['api/university/abc-transactions'] = 'api/university/Credits/abc';
$route['api/university/abc-transactions/status'] = 'api/university/Credits/abcStatus';
$route['api/university/abc-transactions/export'] = 'api/university/Credits/abcExport';
// University academic calendar, timetable check and attendance (module U4).
// Controllers: application/controllers/api/university/Calendar.php, CourseAttendance.php
// Docs: docs/api/university-module/calendar-attendance.md
$route['api/university/term-calendars'] = 'api/university/Calendar/calendars';
$route['api/university/term-calendars/(:num)'] = 'api/university/Calendar/calendar/$1';
$route['api/university/term-calendars/(:num)/publish'] = 'api/university/Calendar/publish/$1';
$route['api/university/calendar-events'] = 'api/university/Calendar/events';
$route['api/university/calendar-events/(:num)'] = 'api/university/Calendar/event/$1';
$route['api/university/calendar'] = 'api/university/Calendar/merged';
$route['api/university/timetable-check'] = 'api/university/Calendar/timetableCheck';
$route['api/university/workload-norms'] = 'api/university/Calendar/norms';
$route['api/university/workload-norms/(:num)'] = 'api/university/Calendar/norm/$1';
$route['api/university/faculty-load'] = 'api/university/Calendar/facultyLoad';
$route['api/university/attendance'] = 'api/university/CourseAttendance/index';
$route['api/university/attendance/shortage'] = 'api/university/CourseAttendance/shortage';
$route['api/university/attendance-condonations'] = 'api/university/CourseAttendance/condonations';
$route['api/university/attendance-condonations/(:num)'] = 'api/university/CourseAttendance/condonation/$1';
$route['api/university/attendance-condonations/(:num)/submit'] = 'api/university/CourseAttendance/submitCondonation/$1';
$route['api/university/attendance-freezes'] = 'api/university/CourseAttendance/freezes';
$route['api/university/attendance-freezes/(:num)'] = 'api/university/CourseAttendance/freeze/$1';
$route['api/university/attendance-freezes/(:num)/reopen'] = 'api/university/CourseAttendance/reopen/$1';
$route['api/university/elective-lists/rebuild'] = 'api/university/CourseAttendance/rebuildElectives';
// University examinations part 1 (module U5a: sessions, timetable, forms and fees, seating, invigilation, hall tickets).
// Controllers: application/controllers/api/university/ExamSessions.php, ExamForms.php, ExamHalls.php, ExamVerify.php (public)
// Docs: docs/api/university-module/exams.md
$route['api/university/exam-options'] = 'api/university/ExamSessions/options';
$route['api/university/exam-sessions'] = 'api/university/ExamSessions/sessions';
$route['api/university/exam-sessions/(:num)'] = 'api/university/ExamSessions/session/$1';
$route['api/university/exam-sessions/(:num)/status'] = 'api/university/ExamSessions/status/$1';
$route['api/university/exam-sessions/(:num)/programmes'] = 'api/university/ExamSessions/programmes/$1';
$route['api/university/exam-sessions/(:num)/timetable'] = 'api/university/ExamSessions/timetable/$1';
$route['api/university/exam-sessions/(:num)/timetable/publish'] = 'api/university/ExamSessions/publishTimetable/$1';
$route['api/university/exam-sessions/(:num)/timetable-check'] = 'api/university/ExamSessions/timetableCheck/$1';
$route['api/university/exam-sessions/(:num)/slots'] = 'api/university/ExamSessions/slots/$1';
$route['api/university/exam-sessions/(:num)/slots/(:num)'] = 'api/university/ExamSessions/slot/$1/$2';
$route['api/university/exam-sessions/(:num)/papers'] = 'api/university/ExamSessions/papers/$1';
$route['api/university/exam-sessions/(:num)/papers/(:num)'] = 'api/university/ExamSessions/paper/$1/$2';
$route['api/university/exam-centres'] = 'api/university/ExamSessions/centres';
$route['api/university/exam-centres/(:num)'] = 'api/university/ExamSessions/centre/$1';
$route['api/university/exam-rooms'] = 'api/university/ExamSessions/rooms';
$route['api/university/exam-rooms/(:num)'] = 'api/university/ExamSessions/room/$1';
$route['api/university/exam-sessions/(:num)/forms/generate'] = 'api/university/ExamForms/generate/$1';
$route['api/university/exam-forms'] = 'api/university/ExamForms/index';
$route['api/university/exam-forms/recheck'] = 'api/university/ExamForms/recheck';
$route['api/university/exam-forms/bulk'] = 'api/university/ExamForms/bulk';
$route['api/university/exam-forms/(:num)'] = 'api/university/ExamForms/form/$1';
$route['api/university/exam-forms/(:num)/(submit|verify|approve|reject|reopen|revoke)'] = 'api/university/ExamForms/action/$1/$2';
$route['api/university/exam-forms/(:num)/courses/(:num)/override'] = 'api/university/ExamForms/override/$1/$2';
$route['api/university/exam-forms/(:num)/payments'] = 'api/university/ExamForms/payments/$1';
$route['api/university/exam-forms/(:num)/payments/(:num)/cancel'] = 'api/university/ExamForms/cancelPayment/$1/$2';
$route['api/university/exam-forms/(:num)/waive'] = 'api/university/ExamForms/waive/$1';
$route['api/university/exam-fees'] = 'api/university/ExamForms/fees';
$route['api/university/exam-seat-series'] = 'api/university/ExamForms/seatSeries';
$route['api/university/exam-sessions/(:num)/seating'] = 'api/university/ExamHalls/seating/$1';
$route['api/university/exam-sessions/(:num)/seating/generate'] = 'api/university/ExamHalls/generateSeating/$1';
$route['api/university/exam-sessions/(:num)/seating/clear'] = 'api/university/ExamHalls/clearSeating/$1';
$route['api/university/exam-sessions/(:num)/seating/(:num)/move'] = 'api/university/ExamHalls/moveSeat/$1/$2';
$route['api/university/exam-sessions/(:num)/room-chart'] = 'api/university/ExamHalls/roomChart/$1';
$route['api/university/exam-sessions/(:num)/door-list'] = 'api/university/ExamHalls/doorList/$1';
$route['api/university/exam-sessions/(:num)/invigilation'] = 'api/university/ExamHalls/duties/$1';
$route['api/university/exam-sessions/(:num)/invigilation/(:num)'] = 'api/university/ExamHalls/duty/$1/$2';
$route['api/university/exam-sessions/(:num)/remuneration'] = 'api/university/ExamHalls/remuneration/$1';
$route['api/university/my-exam-duties'] = 'api/university/ExamHalls/myDuties';
$route['api/university/exam-sessions/(:num)/hall-tickets/issue'] = 'api/university/ExamHalls/issue/$1';
$route['api/university/exam-forms/(:num)/hall-ticket'] = 'api/university/ExamHalls/ticket/$1';
$route['api/university/exam-forms/(:num)/hall-ticket/(reissue|cancel)'] = 'api/university/ExamHalls/ticketAction/$1/$2';
$route['api/university/hall-tickets/pdf'] = 'api/university/ExamHalls/pdf';
$route['api/university/exam-verify/(:any)'] = 'api/university/ExamVerify/verify/$1';
// University U5b: examiners, question papers, attendance, UFM, valuation, internal marks, marks register
$route['api/university/examiners'] = 'api/university/ExamPapers/examiners';
$route['api/university/examiners/(:num)'] = 'api/university/ExamPapers/examiner/$1';
$route['api/university/exam-sessions/(:num)/appointments'] = 'api/university/ExamPapers/appointments/$1';
$route['api/university/exam-sessions/(:num)/appointments/(:num)'] = 'api/university/ExamPapers/appointment/$1/$2';
$route['api/university/my-exam-appointments'] = 'api/university/ExamPapers/myAppointments';
$route['api/university/exam-sessions/(:num)/examiner-remuneration'] = 'api/university/ExamPapers/remuneration/$1';
$route['api/university/exam-sessions/(:num)/papers/(:num)/question-sets'] = 'api/university/ExamPapers/sets/$1/$2';
$route['api/university/exam-sessions/(:num)/papers/(:num)/question-sets/choose'] = 'api/university/ExamPapers/choose/$1/$2';
$route['api/university/exam-sessions/(:num)/papers/(:num)/question-sets/release'] = 'api/university/ExamPapers/release/$1/$2';
$route['api/university/exam-sessions/(:num)/question-sets/(:num)/moderate'] = 'api/university/ExamPapers/moderate/$1/$2';
$route['api/university/exam-sessions/(:num)/question-sets/(:num)/download'] = 'api/university/ExamPapers/download/$1/$2';
$route['api/university/exam-sessions/(:num)/question-sets/(:num)/log'] = 'api/university/ExamPapers/log/$1/$2';
$route['api/university/exam-sessions/(:num)/attendance'] = 'api/university/ExamConduct/attendance/$1';
$route['api/university/exam-sessions/(:num)/attendance/lock'] = 'api/university/ExamConduct/lock/$1';
$route['api/university/exam-sessions/(:num)/attendance-summary'] = 'api/university/ExamConduct/summary/$1';
$route['api/university/exam-sessions/(:num)/ufm-cases'] = 'api/university/ExamConduct/cases/$1';
$route['api/university/ufm-cases/(:num)'] = 'api/university/ExamConduct/caseItem/$1';
$route['api/university/ufm-cases/(:num)/submit'] = 'api/university/ExamConduct/submit/$1';
$route['api/university/ufm-cases/(:num)/evidence'] = 'api/university/ExamConduct/evidence/$1';
$route['api/university/ufm-cases/(:num)/evidence/(:num)'] = 'api/university/ExamConduct/evidenceFile/$1/$2';
$route['api/university/exam-sessions/(:num)/marks-settings'] = 'api/university/ExamEvaluation/settings/$1';
$route['api/university/exam-sessions/(:num)/papers/(:num)/code'] = 'api/university/ExamEvaluation/code/$1/$2';
$route['api/university/exam-sessions/(:num)/papers/(:num)/answer-books'] = 'api/university/ExamEvaluation/answerBooks/$1/$2';
$route['api/university/exam-sessions/(:num)/papers/(:num)/sticker-list'] = 'api/university/ExamEvaluation/stickers/$1/$2';
$route['api/university/exam-sessions/(:num)/papers/(:num)/bundles'] = 'api/university/ExamEvaluation/bundles/$1/$2';
$route['api/university/exam-sessions/(:num)/papers/(:num)/practical'] = 'api/university/ExamEvaluation/practical/$1/$2';
$route['api/university/exam-sessions/(:num)/papers/(:num)/practical/confirm'] = 'api/university/ExamEvaluation/confirmPractical/$1/$2';
$route['api/university/exam-sessions/(:num)/papers/(:num)/moderation'] = 'api/university/ExamEvaluation/moderation/$1/$2';
$route['api/university/exam-sessions/(:num)/papers/(:num)/lock'] = 'api/university/ExamEvaluation/lock/$1/$2';
$route['api/university/exam-sessions/(:num)/moderations'] = 'api/university/ExamEvaluation/moderations/$1';
$route['api/university/exam-sessions/(:num)/marks'] = 'api/university/ExamEvaluation/marks/$1';
$route['api/university/exam-sessions/(:num)/marks/change'] = 'api/university/ExamEvaluation/change/$1';
$route['api/university/exam-sessions/(:num)/marks/changes'] = 'api/university/ExamEvaluation/changes/$1';
$route['api/university/exam-sessions/(:num)/marks-progress'] = 'api/university/ExamEvaluation/progress/$1';
$route['api/university/exam-bundles/(:num)'] = 'api/university/ExamEvaluation/bundle/$1';
$route['api/university/exam-bundles/(:num)/assign'] = 'api/university/ExamEvaluation/assign/$1';
$route['api/university/exam-bundles/(:num)/marks'] = 'api/university/ExamEvaluation/bundleMarks/$1';
$route['api/university/exam-bundles/(:num)/submit'] = 'api/university/ExamEvaluation/submitBundle/$1';
$route['api/university/exam-bundles/(:num)/reopen'] = 'api/university/ExamEvaluation/reopenBundle/$1';
$route['api/university/my-exam-bundles'] = 'api/university/ExamEvaluation/myBundles';
$route['api/university/internal-sheets'] = 'api/university/InternalMarks/index';
$route['api/university/internal-sheets/generate'] = 'api/university/InternalMarks/generate';
$route['api/university/internal-sheets/(:num)'] = 'api/university/InternalMarks/sheet/$1';
$route['api/university/internal-sheets/(:num)/components'] = 'api/university/InternalMarks/components/$1';
$route['api/university/internal-sheets/(:num)/marks'] = 'api/university/InternalMarks/marks/$1';
$route['api/university/internal-sheets/(:num)/template'] = 'api/university/InternalMarks/template/$1';
$route['api/university/internal-sheets/(:num)/import'] = 'api/university/InternalMarks/import/$1';
$route['api/university/internal-sheets/(:num)/submit'] = 'api/university/InternalMarks/submit/$1';
$route['api/university/internal-sheets/(:num)/unlock'] = 'api/university/InternalMarks/unlock/$1';
// University results, rechecks and grade cards (U5c)
$route['api/university/exam-sessions/(:num)/result-batches'] = 'api/university/ExamResults/cohorts/$1';
$route['api/university/exam-sessions/(:num)/result-batches/check'] = 'api/university/ExamResults/check/$1';
$route['api/university/exam-sessions/(:num)/result-batches/process'] = 'api/university/ExamResults/process/$1';
$route['api/university/result-batches/(:num)'] = 'api/university/ExamResults/batch/$1';
$route['api/university/result-batches/(:num)/register'] = 'api/university/ExamResults/register/$1';
$route['api/university/result-batches/(:num)/summary'] = 'api/university/ExamResults/summary/$1';
$route['api/university/result-batches/(:num)/submit'] = 'api/university/ExamResults/submit/$1';
$route['api/university/result-batches/(:num)/grade-cards/issue'] = 'api/university/GradeCards/issue/$1';
$route['api/university/results'] = 'api/university/ExamResults/index';
$route['api/university/results/(:num)'] = 'api/university/ExamResults/result/$1';
$route['api/university/results/(:num)/release'] = 'api/university/ExamResults/release/$1';
$route['api/university/results/(:num)/grade-card'] = 'api/university/GradeCards/card/$1';
$route['api/university/students/(:num)/results'] = 'api/university/ExamResults/student/$1';
$route['api/university/result-revisions'] = 'api/university/ExamResults/revisions';
$route['api/university/result-revisions/(:num)/(submit|cancel)'] = 'api/university/ExamResults/revisionAction/$1/$2';
$route['api/university/recheck-applications'] = 'api/university/ExamRechecks/index';
$route['api/university/recheck-applications/(:num)'] = 'api/university/ExamRechecks/application/$1';
$route['api/university/recheck-applications/(:num)/payments'] = 'api/university/ExamRechecks/payment/$1';
$route['api/university/recheck-applications/(:num)/payments/(:num)/cancel'] = 'api/university/ExamRechecks/cancelPayment/$1/$2';
$route['api/university/recheck-applications/(:num)/waive'] = 'api/university/ExamRechecks/waive/$1';
$route['api/university/recheck-items/(:num)/(assign|marks|decide|issue|cancel)'] = 'api/university/ExamRechecks/item/$1/$2';
$route['api/university/my-revaluations'] = 'api/university/ExamRechecks/mine';
$route['api/university/grade-cards/pdf'] = 'api/university/GradeCards/pdf';
$route['api/university/grade-cards/(:num)/cancel'] = 'api/university/GradeCards/cancel/$1';
$route['api/university/grade-card-series'] = 'api/university/GradeCards/series';
// University vendor management (M7). Controller: application/controllers/api/university/Vendors.php
// Docs: docs/api/university-module/vendors.md. Same vendor rows as the school screen api/accounts/vendor.
$route['api/university/vendor-options'] = 'api/university/Vendors/options';
$route['api/university/vendor-number-settings'] = 'api/university/Vendors/numberSettings';
$route['api/university/vendors'] = 'api/university/Vendors/index';
$route['api/university/vendors/unregistered'] = 'api/university/Vendors/unregistered';
$route['api/university/vendors/(:num)'] = 'api/university/Vendors/vendor/$1';
$route['api/university/vendors/(:num)/(submit|status|reopen)'] = 'api/university/Vendors/$2/$1';
$route['api/university/vendors/(:num)/contacts'] = 'api/university/Vendors/contacts/$1';
$route['api/university/vendors/(:num)/contacts/(:num)'] = 'api/university/Vendors/contact/$1/$2';
$route['api/university/vendors/(:num)/addresses'] = 'api/university/Vendors/addresses/$1';
$route['api/university/vendors/(:num)/addresses/(:num)'] = 'api/university/Vendors/address/$1/$2';
$route['api/university/vendors/(:num)/bank-accounts'] = 'api/university/Vendors/bankAccounts/$1';
$route['api/university/vendors/(:num)/bank-accounts/(:num)'] = 'api/university/Vendors/bankAccount/$1/$2';
$route['api/university/vendors/(:num)/bank-accounts/(:num)/verify'] = 'api/university/Vendors/verifyBankAccount/$1/$2';
$route['api/university/vendors/(:num)/documents'] = 'api/university/Vendors/documents/$1';
$route['api/university/vendors/(:num)/documents/(:num)/download'] = 'api/university/Vendors/downloadDocument/$1/$2';
$route['api/university/vendors/(:num)/documents/(:num)/review'] = 'api/university/Vendors/reviewDocument/$1/$2';
$route['api/university/vendors/(:num)/verifications'] = 'api/university/Vendors/verifications/$1';
$route['api/university/vendors/(:num)/blacklist'] = 'api/university/Vendors/requestBlacklist/$1';
$route['api/university/vendors/(:num)/ratings'] = 'api/university/Vendors/ratings/$1';
$route['api/university/vendors/(:num)/complaints'] = 'api/university/Vendors/addComplaint/$1';
$route['api/university/vendor-blacklist'] = 'api/university/Vendors/blacklist';
$route['api/university/vendor-blacklist/(:num)/lift'] = 'api/university/Vendors/liftBlacklist/$1';
$route['api/university/vendor-complaints'] = 'api/university/Vendors/complaints';
$route['api/university/vendor-complaints/(:num)'] = 'api/university/Vendors/complaint/$1';
// University financial dimensions (M5) — docs/api/university-module/finance.md
$route['api/university/finance-options'] = 'api/university/Finance/options';
$route['api/university/fin-years'] = 'api/university/Finance/years';
$route['api/university/fin-years/(:num)'] = 'api/university/Finance/year/$1';
$route['api/university/fin-periods/(:num)/close'] = 'api/university/Finance/closePeriod/$1';
$route['api/university/fin-periods/(:num)/reopen'] = 'api/university/Finance/reopenPeriod/$1';
$route['api/university/(cost-centres|funds|budget-heads|projects)'] = 'api/university/Finance/items/$1';
$route['api/university/(cost-centres|funds|budget-heads|projects)/(:num)'] = 'api/university/Finance/item/$1/$2';
$route['api/university/ledger-defaults'] = 'api/university/Finance/ledgerDefaults';
$route['api/university/ledger-defaults/(:num)'] = 'api/university/Finance/ledgerDefault/$1';
$route['api/university/posting-rules'] = 'api/university/Finance/rules';
$route['api/university/posting-rules/(:num)'] = 'api/university/Finance/rule/$1';
$route['api/university/fin-postings'] = 'api/university/Finance/postings';
$route['api/university/entry-tags'] = 'api/university/Finance/entryTags';
$route['api/university/entry-tags/apply-defaults'] = 'api/university/Finance/applyDefaults';
$route['api/university/fin-reports/trial-balance'] = 'api/university/FinanceReports/trialBalance';
$route['api/university/fin-reports/fund-statement'] = 'api/university/FinanceReports/fundStatement';
$route['api/university/fin-reports/project-statement/(:num)'] = 'api/university/FinanceReports/projectStatement/$1';
$route['api/university/fin-reports/untagged'] = 'api/university/FinanceReports/untagged';
$route['api/university/fin-reports/changed-after-close/(:num)'] = 'api/university/FinanceReports/changedAfterClose/$1';
// University budgets (M6) — docs/api/university-module/budget.md
$route['api/university/budget-options'] = 'api/university/Budgets/options';
$route['api/university/budget-settings'] = 'api/university/Budgets/settings';
$route['api/university/budget-settings/heads/(:num)'] = 'api/university/Budgets/headSetting/$1';
$route['api/university/budget-settings/funds/(:num)'] = 'api/university/Budgets/fundSetting/$1';
$route['api/university/budget-calendars'] = 'api/university/Budgets/calendars';
$route['api/university/budget-calendars/(:num)'] = 'api/university/Budgets/calendar/$1';
$route['api/university/budget-calendars/(:num)/(open|close|finalise)'] = 'api/university/Budgets/calendarStatus/$1/$2';
$route['api/university/budget-proposals'] = 'api/university/Budgets/proposals';
$route['api/university/budget-proposals/(:num)'] = 'api/university/Budgets/proposal/$1';
$route['api/university/budget-proposals/(:num)/submit'] = 'api/university/Budgets/submitProposal/$1';
$route['api/university/budget-proposals/(:num)/approved-amounts'] = 'api/university/Budgets/approvedAmounts/$1';
$route['api/university/budget-proposals/(:num)/new-version'] = 'api/university/Budgets/newVersion/$1';
$route['api/university/budget-proposals/(:num)/cancel'] = 'api/university/Budgets/cancelProposal/$1';
$route['api/university/budget-allocations'] = 'api/university/Budgets/allocations';
$route['api/university/budget-allocations/(:num)/history'] = 'api/university/Budgets/history/$1';
$route['api/university/budget-availability'] = 'api/university/Budgets/availability';
$route['api/university/budget-changes'] = 'api/university/Budgets/changes';
$route['api/university/budget-changes/(:num)'] = 'api/university/Budgets/change/$1';
$route['api/university/budget-changes/(:num)/submit'] = 'api/university/Budgets/submitChange/$1';
$route['api/university/budget-changes/(:num)/cancel'] = 'api/university/Budgets/cancelChange/$1';
$route['api/university/budget-carry-forward'] = 'api/university/Budgets/carryForward';
$route['api/university/budget-carry-forward/preview'] = 'api/university/Budgets/carryForwardPreview';
$route['api/university/budget-commitments'] = 'api/university/Budgets/commitments';
$route['api/university/budget-commitments/(:num)/(adjust|release|close|cancel)'] = 'api/university/Budgets/commitmentAction/$1/$2';
$route['api/university/budget-reports/budget-vs-actual'] = 'api/university/BudgetReports/budgetVsActual';
$route['api/university/budget-reports/spent-without-budget'] = 'api/university/BudgetReports/spentWithoutBudget';
$route['api/university/budget-reports/consistency'] = 'api/university/BudgetReports/consistency';
// University procurement part 1 (M8a) — docs/api/university-module/procurement.md
$route['api/university/proc-options'] = 'api/university/Procurement/options';
$route['api/university/proc-methods'] = 'api/university/Procurement/methods';
$route['api/university/proc-methods/(:num)'] = 'api/university/Procurement/method/$1';
$route['api/university/proc-number-series'] = 'api/university/Procurement/numberSeries';
$route['api/university/proc-reports/open-orders'] = 'api/university/Procurement/openOrders';
$route['api/university/proc-reports/requisition-status'] = 'api/university/Procurement/requisitionStatus';
$route['api/university/requisitions'] = 'api/university/Requisitions/index';
$route['api/university/requisitions/(:num)'] = 'api/university/Requisitions/requisition/$1';
$route['api/university/requisitions/(:num)/(submit|cancel|close)'] = 'api/university/Requisitions/action/$1/$2';
$route['api/university/requisitions/(:num)/attachments'] = 'api/university/Requisitions/attachments/$1';
$route['api/university/requisitions/(:num)/attachments/(:num)/download'] = 'api/university/Requisitions/download/$1/$2';
$route['api/university/requisition-lines/open'] = 'api/university/Requisitions/openLines';
$route['api/university/requisition-lines/(:num)/close'] = 'api/university/Requisitions/closeLine/$1';
$route['api/university/purchase-orders'] = 'api/university/PurchaseOrders/index';
$route['api/university/purchase-orders/(:num)'] = 'api/university/PurchaseOrders/order/$1';
$route['api/university/purchase-orders/(:num)/quotations'] = 'api/university/PurchaseOrders/quotations/$1';
$route['api/university/purchase-orders/(:num)/(submit|amend|cancel)'] = 'api/university/PurchaseOrders/action/$1/$2';
$route['api/university/purchase-orders/(:num)/amend/withdraw'] = 'api/university/PurchaseOrders/withdrawAmendment/$1';
$route['api/university/purchase-orders/(:num)/versions'] = 'api/university/PurchaseOrders/versions/$1';
$route['api/university/purchase-orders/(:num)/pdf'] = 'api/university/PurchaseOrders/pdf/$1';
$route['api/university/purchase-orders/(:num)/attachments'] = 'api/university/PurchaseOrders/attachments/$1';
$route['api/university/purchase-orders/(:num)/attachments/(:num)/download'] = 'api/university/PurchaseOrders/download/$1/$2';
// M8b: goods receipts, service acceptance, vendor invoices, payments (docs/api/university-module/payables.md)
$route['api/university/purchase-orders/(:num)/short-close'] = 'api/university/GoodsReceipts/shortClose/$1';
$route['api/university/goods-receipts'] = 'api/university/GoodsReceipts/index';
$route['api/university/goods-receipts/receivable'] = 'api/university/GoodsReceipts/receivable';
$route['api/university/goods-receipts/(:num)'] = 'api/university/GoodsReceipts/receipt/$1';
$route['api/university/goods-receipts/(:num)/(inspect|accept|return|cancel)'] = 'api/university/GoodsReceipts/action/$1/$2';
$route['api/university/goods-receipts/(:num)/pdf'] = 'api/university/GoodsReceipts/pdf/$1';
$route['api/university/service-acceptances'] = 'api/university/GoodsReceipts/serviceAcceptance';
$route['api/university/proc-reports/grn-pending-invoice'] = 'api/university/GoodsReceipts/pendingInvoice';
$route['api/university/vendor-invoices'] = 'api/university/VendorInvoices/index';
$route['api/university/vendor-invoices/(:num)'] = 'api/university/VendorInvoices/invoice/$1';
$route['api/university/vendor-invoices/(:num)/(match|approve|submit-exception|cancel)'] = 'api/university/VendorInvoices/action/$1/$2';
$route['api/university/vendor-invoices/(:num)/attachment'] = 'api/university/VendorInvoices/attachment/$1';
$route['api/university/proc-settings'] = 'api/university/VendorPayments/settings';
$route['api/university/tds-rates'] = 'api/university/VendorPayments/tdsRates';
$route['api/university/tds-rates/(:num)'] = 'api/university/VendorPayments/tdsRate/$1';
$route['api/university/paying-accounts'] = 'api/university/VendorPayments/payingAccounts';
$route['api/university/vendor-payments'] = 'api/university/VendorPayments/index';
$route['api/university/vendor-payments/tds-preview'] = 'api/university/VendorPayments/tdsPreview';
$route['api/university/vendor-payments/(:num)'] = 'api/university/VendorPayments/payment/$1';
$route['api/university/vendor-payments/(:num)/(submit|cancel)'] = 'api/university/VendorPayments/action/$1/$2';
$route['api/university/vendor-payments/(:num)/pdf'] = 'api/university/VendorPayments/pdf/$1';
$route['api/university/proc-reports/(msme-dues|vendor-outstanding|tds-register)'] = 'api/university/VendorPayments/report/$1';
// M8c: tenders, committee, bids, award, EMD and performance security (docs/api/university-module/tenders.md)
$route['api/university/tender-settings'] = 'api/university/Tenders/settings';
$route['api/university/tender-lines/available'] = 'api/university/Tenders/availableLines';
$route['api/university/tenders'] = 'api/university/Tenders/index';
$route['api/university/tenders/(:num)'] = 'api/university/Tenders/tender/$1';
$route['api/university/tenders/(:num)/(submit|publish|corrigenda|cancel|retender)'] = 'api/university/Tenders/action/$1/$2';
$route['api/university/tenders/(:num)/members'] = 'api/university/Tenders/members/$1';
$route['api/university/tenders/(:num)/committee'] = 'api/university/Tenders/committee/$1';
$route['api/university/tenders/(:num)/stages/(opening|technical|financial)/(declare|sign)'] = 'api/university/Tenders/stage/$1/$2/$3';
$route['api/university/tenders/(:num)/pdf'] = 'api/university/Tenders/pdf/$1';
$route['api/university/tenders/(:num)/files'] = 'api/university/Tenders/files/$1';
$route['api/university/tenders/(:num)/files/(:num)/download'] = 'api/university/Tenders/download/$1/$2';
$route['api/university/tenders/(:num)/bids'] = 'api/university/Tenders/bids/$1';
$route['api/university/tenders/(:num)/bids/(:num)'] = 'api/university/Tenders/bid/$1/$2';
$route['api/university/tenders/(:num)/bids/(:num)/(withdraw|extend|evaluation|financial|negotiate)'] = 'api/university/Tenders/bidAction/$1/$2/$3';
$route['api/university/tenders/(:num)/comparative-statement'] = 'api/university/Tenders/comparative/$1';
$route['api/university/tenders/(:num)/comparative-statement/pdf'] = 'api/university/Tenders/comparativePdf/$1';
$route['api/university/tenders/(:num)/award'] = 'api/university/Tenders/recommend/$1';
$route['api/university/tenders/(:num)/award/submit'] = 'api/university/Tenders/submitAward/$1';
$route['api/university/tenders/(:num)/awards/(:num)/letter'] = 'api/university/Tenders/letter/$1/$2';
$route['api/university/tenders/(:num)/awards/(:num)/make-order'] = 'api/university/Tenders/makeOrder/$1/$2';
$route['api/university/proc-reports/tender-register'] = 'api/university/Tenders/register';
$route['api/university/tender-securities'] = 'api/university/TenderSecurities/index';
$route['api/university/tender-securities/(:num)'] = 'api/university/TenderSecurities/security/$1';
$route['api/university/tender-securities/(:num)/(receive|return|forfeit|invoke)'] = 'api/university/TenderSecurities/action/$1/$2';
$route['api/university/tender-bank-accounts'] = 'api/university/TenderSecurities/bankAccounts';
$route['api/university/proc-reports/(securities-expiring|emd-held)'] = 'api/university/TenderSecurities/report/$1';
// M9: expenses, advances, imprest, staff payments, vendor expense bills, schedules (docs/api/university-module/expenses.md)
$route['api/university/expense-settings'] = 'api/university/ExpenseSetup/settings';
$route['api/university/expense-categories'] = 'api/university/ExpenseSetup/categories';
$route['api/university/expense-categories/(:num)'] = 'api/university/ExpenseSetup/category/$1';
$route['api/university/travel-grades'] = 'api/university/ExpenseSetup/grades';
$route['api/university/travel-grades/(:num)'] = 'api/university/ExpenseSetup/grade/$1';
$route['api/university/travel-rules'] = 'api/university/ExpenseSetup/rules';
$route['api/university/travel-cities'] = 'api/university/ExpenseSetup/cities';
$route['api/university/travel-cities/(:num)'] = 'api/university/ExpenseSetup/city/$1';
$route['api/university/expense-requests'] = 'api/university/ExpenseClaims/requests';
$route['api/university/expense-requests/(:num)'] = 'api/university/ExpenseClaims/request/$1';
$route['api/university/expense-requests/(:num)/(submit|cancel)'] = 'api/university/ExpenseClaims/requestAction/$1/$2';
$route['api/university/expense-requests/(:num)/files'] = 'api/university/ExpenseClaims/requestFiles/$1';
$route['api/university/expense-claims'] = 'api/university/ExpenseClaims/claims';
$route['api/university/expense-claims/entitlement'] = 'api/university/ExpenseClaims/entitlement';
$route['api/university/expense-claims/(:num)'] = 'api/university/ExpenseClaims/claim/$1';
$route['api/university/expense-claims/(:num)/(submit|cancel|review|allow-late)'] = 'api/university/ExpenseClaims/claimAction/$1/$2';
$route['api/university/expense-claims/(:num)/files'] = 'api/university/ExpenseClaims/claimFiles/$1';
$route['api/university/expense-claims/(:num)/pdf'] = 'api/university/ExpenseClaims/pdf/$1';
$route['api/university/expense-files/(:num)/download'] = 'api/university/ExpenseClaims/download/$1';
$route['api/university/advances'] = 'api/university/Advances/index';
$route['api/university/advances/(:num)'] = 'api/university/Advances/advance/$1';
$route['api/university/advances/(:num)/(return|mark-recovery|recover)'] = 'api/university/Advances/advanceAction/$1/$2';
$route['api/university/imprests'] = 'api/university/Advances/imprests';
$route['api/university/imprests/(:num)'] = 'api/university/Advances/imprest/$1';
$route['api/university/imprests/(:num)/(submit|cancel|close)'] = 'api/university/Advances/imprestAction/$1/$2';
$route['api/university/expense-bank-accounts'] = 'api/university/Advances/bankAccounts';
$route['api/university/expense-payables'] = 'api/university/Advances/payables';
$route['api/university/expense-payments'] = 'api/university/Advances/payments';
$route['api/university/expense-payments/pay-run'] = 'api/university/Advances/payRun';
$route['api/university/expense-payments/advice'] = 'api/university/Advances/advice';
$route['api/university/expense-payments/advice/pdf'] = 'api/university/Advances/advicePdf';
$route['api/university/expense-payments/(:num)'] = 'api/university/Advances/payment/$1';
$route['api/university/expense-payments/(:num)/cancel'] = 'api/university/Advances/cancelPayment/$1';
$route['api/university/expense-reports/(advances-open|advances-overdue|recoveries|imprest-balances|by-unit|by-category|separations)'] = 'api/university/Advances/report/$1';
$route['api/university/expense-bills'] = 'api/university/ExpenseBills/index';
$route['api/university/expense-bills/(:num)'] = 'api/university/ExpenseBills/bill/$1';
$route['api/university/expense-bills/(:num)/(submit|cancel)'] = 'api/university/ExpenseBills/action/$1/$2';
$route['api/university/expense-bills/(:num)/files'] = 'api/university/ExpenseBills/files/$1';
$route['api/university/expense-bills/files/(:num)/download'] = 'api/university/ExpenseBills/download/$1';
$route['api/university/expense-schedules'] = 'api/university/ExpenseBills/schedules';
$route['api/university/expense-schedules/run'] = 'api/university/ExpenseBills/run';
$route['api/university/expense-schedules/(:num)'] = 'api/university/ExpenseBills/schedule/$1';

// M10: inventory and stores (docs/api/university-module/inventory.md)
$route['api/university/store-options'] = 'api/university/Stores/options';
$route['api/university/store-settings'] = 'api/university/Stores/settings';
$route['api/university/store-settings/go-live'] = 'api/university/Stores/goLive';
$route['api/university/store-sync'] = 'api/university/Stores/sync';
$route['api/university/stores'] = 'api/university/Stores/index';
$route['api/university/stores/(:num)'] = 'api/university/Stores/store/$1';
$route['api/university/stores/(:num)/bins'] = 'api/university/Stores/bins/$1';
$route['api/university/stores/(:num)/keepers'] = 'api/university/Stores/keepers/$1';
$route['api/university/store-bins/(:num)'] = 'api/university/Stores/bin/$1';
$route['api/university/store-keepers/(:num)'] = 'api/university/Stores/keeper/$1';
$route['api/university/store-items'] = 'api/university/Stores/items';
$route['api/university/store-items/(:num)'] = 'api/university/Stores/item/$1';
$route['api/university/store-reorder-rules'] = 'api/university/Stores/reorderRules';
$route['api/university/store-reorder-rules/(:num)'] = 'api/university/Stores/reorderRule/$1';
$route['api/university/stock-documents'] = 'api/university/StockMoves/index';
$route['api/university/stock-documents/(:num)'] = 'api/university/StockMoves/document/$1';
$route['api/university/stock-documents/(:num)/(submit|cancel)'] = 'api/university/StockMoves/action/$1/$2';
$route['api/university/stock-documents/(:num)/pdf'] = 'api/university/StockMoves/pdf/$1';
$route['api/university/stock-openings'] = 'api/university/StockMoves/openings';
$route['api/university/stock-openings/from-products'] = 'api/university/StockMoves/openingFromProducts';
$route['api/university/stock-adjustments'] = 'api/university/StockMoves/adjustments';
$route['api/university/stock-transfers'] = 'api/university/StockMoves/transfers';
$route['api/university/stock-transfers/(:num)/(receive|cancel)'] = 'api/university/StockMoves/transferAction/$1/$2';
$route['api/university/store-indents'] = 'api/university/StoreIndents/index';
$route['api/university/store-indents/(:num)'] = 'api/university/StoreIndents/indent/$1';
$route['api/university/store-indents/(:num)/(submit|review|cancel|close|issue)'] = 'api/university/StoreIndents/action/$1/$2';
$route['api/university/stock-issues'] = 'api/university/StoreIndents/issues';
$route['api/university/stock-issues/(:num)/(return|acknowledge)'] = 'api/university/StoreIndents/issueAction/$1/$2';
$route['api/university/stock-counts'] = 'api/university/StockCounts/index';
$route['api/university/stock-counts/(:num)'] = 'api/university/StockCounts/count/$1';
$route['api/university/stock-counts/(:num)/(start|record|sign|submit|cancel)'] = 'api/university/StockCounts/action/$1/$2';
$route['api/university/stock-counts/(:num)/pdf'] = 'api/university/StockCounts/pdf/$1';
$route['api/university/store-reports/reorder/requisition'] = 'api/university/StoreReports/requisition';
$route['api/university/store-reports/(stock-on-hand|item-ledger|movement|consumption|expiry|non-moving|in-transit|serials|count-variances|reorder|consistency)'] = 'api/university/StoreReports/report/$1';
// M11 fixed assets (docs/api/university-module/assets.md)
$route['api/university/assets'] = 'api/university/UniAssets/index';
$route['api/university/assets/options'] = 'api/university/UniAssets/options';
$route['api/university/assets/settings'] = 'api/university/UniAssets/settings';
$route['api/university/assets/go-live'] = 'api/university/UniAssets/goLive';
$route['api/university/assets/categories'] = 'api/university/UniAssets/categories';
$route['api/university/assets/categories/(:num)/rule'] = 'api/university/UniAssets/rule/$1';
$route['api/university/assets/queue'] = 'api/university/UniAssets/queue';
$route['api/university/assets/queue/(:num)/register'] = 'api/university/UniAssets/register/$1';
$route['api/university/assets/fix-costs'] = 'api/university/UniAssets/fixCosts';
$route['api/university/assets/opening'] = 'api/university/UniAssets/opening';
$route['api/university/assets/donations'] = 'api/university/UniAssets/donations';
$route['api/university/assets/(:num)'] = 'api/university/UniAssets/asset/$1';
$route['api/university/assets/(:num)/(take-over|moves|lift-condemnation)'] = 'api/university/UniAssets/action/$1/$2';
$route['api/university/asset-moves'] = 'api/university/UniAssets/moves';
$route['api/university/asset-moves/(:num)/(accept|reject|cancel)'] = 'api/university/UniAssets/moveAction/$1/$2';
$route['api/university/asset-depreciation-runs'] = 'api/university/AssetDepreciationRuns/index';
$route['api/university/asset-depreciation-runs/(:num)'] = 'api/university/AssetDepreciationRuns/run/$1';
$route['api/university/asset-depreciation-runs/(:num)/(post|discard|undo)'] = 'api/university/AssetDepreciationRuns/action/$1/$2';
$route['api/university/asset-condemnations'] = 'api/university/AssetCondemnations/index';
$route['api/university/asset-condemnations/(:num)'] = 'api/university/AssetCondemnations/condemnation/$1';
$route['api/university/asset-condemnations/(:num)/(record|sign|submit|cancel)'] = 'api/university/AssetCondemnations/action/$1/$2';
$route['api/university/asset-auctions'] = 'api/university/AssetCondemnations/auctions';
$route['api/university/asset-auctions/(:num)'] = 'api/university/AssetCondemnations/auction/$1';
$route['api/university/asset-auctions/(:num)/(bidders|bids|submit|cancel)'] = 'api/university/AssetCondemnations/auctionAction/$1/$2';
$route['api/university/asset-auction-lots/(:num)/dispose'] = 'api/university/AssetCondemnations/disposeLot/$1';
$route['api/university/asset-disposals'] = 'api/university/AssetCondemnations/disposals';
$route['api/university/asset-disposals/(:num)'] = 'api/university/AssetCondemnations/disposal/$1';
$route['api/university/asset-contracts'] = 'api/university/AssetContracts/index';
$route['api/university/asset-contracts/(:num)'] = 'api/university/AssetContracts/contract/$1';
$route['api/university/asset-contracts/(:num)/(cancel|claims)'] = 'api/university/AssetContracts/action/$1/$2';
$route['api/university/asset-claims'] = 'api/university/AssetContracts/claims';
$route['api/university/asset-claims/(:num)/close'] = 'api/university/AssetContracts/closeClaim/$1';
$route['api/university/asset-reports/(schedule|register|dead-stock|awaiting|expiring|uncovered|condemned|disposals|consistency)'] = 'api/university/AssetReportsUni/report/$1';
// U7 student finance (docs/api/university-module/student-finance.md)
$route['api/university/fee-settings'] = 'api/university/FeeSetup/settings';
$route['api/university/fee-settings/go-live'] = 'api/university/FeeSetup/goLive';
$route['api/university/fee-setup-check'] = 'api/university/FeeSetup/check';
$route['api/university/fee-types'] = 'api/university/FeeSetup/feeTypes';
$route['api/university/fee-types/(:num)'] = 'api/university/FeeSetup/feeType/$1';
$route['api/university/fee-plans'] = 'api/university/FeeSetup/plans';
$route['api/university/fee-plans/(:num)'] = 'api/university/FeeSetup/plan/$1';
$route['api/university/fee-concession-schemes'] = 'api/university/FeeSetup/schemes/concession';
$route['api/university/fee-concession-schemes/(:num)'] = 'api/university/FeeSetup/scheme/concession/$1';
$route['api/university/scholarship-schemes'] = 'api/university/FeeSetup/schemes/scholarship';
$route['api/university/scholarship-schemes/(:num)'] = 'api/university/FeeSetup/scheme/scholarship/$1';
$route['api/university/fee-refund-policies'] = 'api/university/FeeSetup/policies';
$route['api/university/fee-refund-policies/ugc-default'] = 'api/university/FeeSetup/ugcDefault';
$route['api/university/fee-refund-policies/(:num)'] = 'api/university/FeeSetup/policy/$1';
$route['api/university/fee-demands'] = 'api/university/FeeDemands/index';
$route['api/university/fee-demands/raise'] = 'api/university/FeeDemands/raise';
$route['api/university/fee-demands/recheck'] = 'api/university/FeeDemands/recheck';
$route['api/university/fee-demands/(:num)'] = 'api/university/FeeDemands/demand/$1';
$route['api/university/fee-demands/(:num)/(revise|cancel|plan)'] = 'api/university/FeeDemands/action/$1/$2';
$route['api/university/fee-accounts/(:num)'] = 'api/university/FeeDemands/account/$1';
$route['api/university/fee-accounts/(:num)/quote'] = 'api/university/FeeCollection/quote/$1';
$route['api/university/fee-receipts'] = 'api/university/FeeCollection/receipts';
$route['api/university/fee-receipts/(:num)'] = 'api/university/FeeCollection/receipt/$1';
$route['api/university/fee-receipts/(:num)/cancel'] = 'api/university/FeeCollection/cancel/$1';
$route['api/university/fee-advance/use'] = 'api/university/FeeCollection/useAdvance';
$route['api/university/fee-concessions'] = 'api/university/FeeConcessions/index';
$route['api/university/fee-concessions/(:num)'] = 'api/university/FeeConcessions/concession/$1';
$route['api/university/fee-concessions/(:num)/(submit|withdraw)'] = 'api/university/FeeConcessions/action/$1/$2';
$route['api/university/scholarships'] = 'api/university/Scholarships/index';
$route['api/university/scholarships/import'] = 'api/university/Scholarships/import';
$route['api/university/scholarships/(:num)'] = 'api/university/Scholarships/award/$1';
$route['api/university/scholarships/(:num)/submit'] = 'api/university/Scholarships/submit/$1';
$route['api/university/scholarship-batches'] = 'api/university/Scholarships/batches';
$route['api/university/scholarship-batches/(:num)'] = 'api/university/Scholarships/batch/$1';
$route['api/university/scholarship-batches/(:num)/cancel'] = 'api/university/Scholarships/cancelBatch/$1';
$route['api/university/fee-refunds'] = 'api/university/FeeRefunds/index';
$route['api/university/fee-refunds/(:num)'] = 'api/university/FeeRefunds/refund/$1';
$route['api/university/fee-refunds/(:num)/(submit|cancel|pay)'] = 'api/university/FeeRefunds/action/$1/$2';
$route['api/university/fee-reports/(dues|ageing|defaulters|collections|income|concessions|scholarships|refunds|advances|consistency)'] = 'api/university/FeeReports/report/$1';
$route['api/university/student-fees/account'] = 'api/university/StudentFees/account';
$route['api/university/student-fees/quote'] = 'api/university/StudentFees/quote';
$route['api/university/student-fees/pay'] = 'api/university/StudentFees/pay';
$route['api/university/student-fees/orders/(UFE[A-Za-z0-9-]+)'] = 'api/university/StudentFees/order/$1';
$route['api/university/student-fees/orders/(UFE[A-Za-z0-9-]+)/verify'] = 'api/university/StudentFees/verify/$1';
// U11a faculty career (docs/api/university-module/faculty-career.md)
$route['api/university/fac-settings'] = 'api/university/FacultySetup/settings';
$route['api/university/fac-settings/go-live'] = 'api/university/FacultySetup/goLive';
$route['api/university/fac-setup-check'] = 'api/university/FacultySetup/check';
$route['api/university/fac-options'] = 'api/university/FacultySetup/options';
$route['api/university/pay-levels'] = 'api/university/FacultySetup/levels';
$route['api/university/pay-levels/sample'] = 'api/university/FacultySetup/sample';
$route['api/university/pay-levels/(:num)'] = 'api/university/FacultySetup/level/$1';
$route['api/university/da-rates'] = 'api/university/FacultySetup/daRates';
$route['api/university/da-rates/(:num)'] = 'api/university/FacultySetup/daRate/$1';
$route['api/university/fac-designation-map'] = 'api/university/FacultySetup/designationMap';
$route['api/university/fac-designation-map/(:num)'] = 'api/university/FacultySetup/designation/$1';
$route['api/university/fac-profiles'] = 'api/university/FacultyProfiles/index';
$route['api/university/fac-profiles/missing'] = 'api/university/FacultyProfiles/missing';
$route['api/university/fac-profiles/(:num)'] = 'api/university/FacultyProfiles/profile/$1';
$route['api/university/fac-profiles/(:num)/qualifications'] = 'api/university/FacultyProfiles/qualifications/$1';
$route['api/university/fac-profiles/(:num)/qualifications/(:num)'] = 'api/university/FacultyProfiles/qualification/$1/$2';
$route['api/university/fac-profiles/(:num)/qualifications/(:num)/verify'] = 'api/university/FacultyProfiles/verifyQualification/$1/$2';
$route['api/university/fac-profiles/(:num)/nominees'] = 'api/university/FacultyProfiles/nominees/$1';
$route['api/university/fac-profiles/(:num)/documents'] = 'api/university/FacultyProfiles/documents/$1';
$route['api/university/fac-profiles/(:num)/documents/(:num)'] = 'api/university/FacultyProfiles/document/$1/$2';
$route['api/university/service-book/(:num)'] = 'api/university/FacultyProfiles/book/$1';
$route['api/university/service-book/(:num)/pdf'] = 'api/university/FacultyProfiles/pdf/$1';
$route['api/university/my-fac-profile'] = 'api/university/FacultyProfiles/mine';
$route['api/university/my-service-book'] = 'api/university/FacultyProfiles/myBook';
$route['api/university/pay-changes'] = 'api/university/FacultyPay/index';
$route['api/university/pay-changes/apply-due'] = 'api/university/FacultyPay/applyDue';
$route['api/university/pay-changes/(:num)'] = 'api/university/FacultyPay/change/$1';
$route['api/university/pay-changes/(:num)/(submit|cancel)'] = 'api/university/FacultyPay/action/$1/$2';
$route['api/university/pay-changes/(:num)/arrears'] = 'api/university/FacultyPay/arrears/$1';
$route['api/university/increment-runs'] = 'api/university/FacultyPay/runs';
$route['api/university/increment-runs/preview'] = 'api/university/FacultyPay/preview';
$route['api/university/increment-runs/(:num)'] = 'api/university/FacultyPay/run/$1';
$route['api/university/increment-runs/(:num)/(submit|cancel)'] = 'api/university/FacultyPay/runAction/$1/$2';
$route['api/university/research-outputs'] = 'api/university/FacultyResearch/outputs';
$route['api/university/research-outputs/(:num)'] = 'api/university/FacultyResearch/output/$1';
$route['api/university/research-outputs/(:num)/(submit|verify)'] = 'api/university/FacultyResearch/outputAction/$1/$2';
$route['api/university/my-research-outputs'] = 'api/university/FacultyResearch/myOutputs';
$route['api/university/appraisal-forms'] = 'api/university/FacultyResearch/forms';
$route['api/university/appraisal-forms/sample'] = 'api/university/FacultyResearch/sampleForm';
$route['api/university/appraisal-forms/(:num)'] = 'api/university/FacultyResearch/form/$1';
$route['api/university/appraisal-forms/(:num)/(activate|new-version)'] = 'api/university/FacultyResearch/formAction/$1/$2';
$route['api/university/appraisals'] = 'api/university/FacultyResearch/appraisals';
$route['api/university/appraisals/(:num)'] = 'api/university/FacultyResearch/appraisal/$1';
$route['api/university/appraisals/(:num)/scores'] = 'api/university/FacultyResearch/scores/$1';
$route['api/university/appraisals/(:num)/submit'] = 'api/university/FacultyResearch/submit/$1';
$route['api/university/appraisals/(:num)/review'] = 'api/university/FacultyResearch/review/$1';
$route['api/university/my-appraisals'] = 'api/university/FacultyResearch/myAppraisals';
$route['api/university/cas-rules'] = 'api/university/FacultyCas/rules';
$route['api/university/cas-rules/sample'] = 'api/university/FacultyCas/sample';
$route['api/university/cas-rules/(:num)'] = 'api/university/FacultyCas/rule/$1';
$route['api/university/cas-eligibility'] = 'api/university/FacultyCas/eligibleList';
$route['api/university/cas-eligibility/(:num)'] = 'api/university/FacultyCas/eligibility/$1';
$route['api/university/cas-applications'] = 'api/university/FacultyCas/applications';
$route['api/university/cas-applications/(:num)'] = 'api/university/FacultyCas/application/$1';
$route['api/university/cas-applications/(:num)/(resubmit|withdraw|scrutiny|recommend)'] = 'api/university/FacultyCas/action/$1/$2';
$route['api/university/cas-applications/(:num)/panel'] = 'api/university/FacultyCas/panel/$1';
$route['api/university/my-cas'] = 'api/university/FacultyCas/mine';
$route['api/university/special-leaves'] = 'api/university/FacultyLeaves/index';
$route['api/university/special-leaves/(:num)'] = 'api/university/FacultyLeaves/leave/$1';
$route['api/university/special-leaves/(:num)/(submit|cancel|return)'] = 'api/university/FacultyLeaves/action/$1/$2';
$route['api/university/my-special-leaves'] = 'api/university/FacultyLeaves/mine';
$route['api/university/fac-reports/(strength|increments-due|probation|retirements|appraisal-status|research|contributions|on-leave|bonds|consistency)'] = 'api/university/FacultyReports/report/$1';
