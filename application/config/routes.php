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
// University recruitment (U11b, tenant migration 20261210_023). Docs: docs/api/university-module/recruitment.md
$route['api/university/rec-settings'] = 'api/university/RecruitmentSetup/settings';
$route['api/university/rec-setup-check'] = 'api/university/RecruitmentSetup/check';
$route['api/university/rec-options'] = 'api/university/RecruitmentSetup/options';
$route['api/university/rec-categories'] = 'api/university/RecruitmentSetup/categories';
$route['api/university/rec-categories/sample'] = 'api/university/RecruitmentSetup/sampleCategories';
$route['api/university/sanctioned-posts'] = 'api/university/RecruitmentSetup/posts';
$route['api/university/sanctioned-posts/(:num)'] = 'api/university/RecruitmentSetup/post/$1';
$route['api/university/rec-rosters'] = 'api/university/RecruitmentSetup/rosters';
$route['api/university/rec-rosters/(:num)'] = 'api/university/RecruitmentSetup/roster/$1';
$route['api/university/rec-rosters/(:num)/points/(:num)'] = 'api/university/RecruitmentSetup/point/$1/$2';
$route['api/university/rec-rosters/(:num)/(start-opening|complete-opening|opening)'] = 'api/university/RecruitmentSetup/rosterAction/$1/$2';
$route['api/university/rec-rosters/(:num)/opening/(:num)/delete'] = 'api/university/RecruitmentSetup/clearOpening/$1/$2';
$route['api/university/rec-criteria-sets'] = 'api/university/RecruitmentSetup/criteria';
$route['api/university/rec-criteria-sets/sample'] = 'api/university/RecruitmentSetup/sampleCriteria';
$route['api/university/rec-screening-schemes'] = 'api/university/RecruitmentSetup/schemes';
$route['api/university/rec-screening-schemes/sample'] = 'api/university/RecruitmentSetup/sampleScheme';
$route['api/university/rec-requisitions'] = 'api/university/RecruitmentAdverts/requisitions';
$route['api/university/rec-requisitions/(:num)'] = 'api/university/RecruitmentAdverts/requisition/$1';
$route['api/university/rec-requisitions/(:num)/(submit|cancel)'] = 'api/university/RecruitmentAdverts/requisitionAction/$1/$2';
$route['api/university/rec-adverts'] = 'api/university/RecruitmentAdverts/adverts';
$route['api/university/rec-adverts/(:num)'] = 'api/university/RecruitmentAdverts/advert/$1';
$route['api/university/rec-adverts/(:num)/lines'] = 'api/university/RecruitmentAdverts/line/$1';
$route['api/university/rec-adverts/(:num)/lines/(:num)/delete'] = 'api/university/RecruitmentAdverts/deleteLine/$1/$2';
$route['api/university/rec-adverts/(:num)/fees'] = 'api/university/RecruitmentAdverts/fees/$1';
$route['api/university/rec-adverts/(:num)/(submit|publish|corrigendum|cancel)'] = 'api/university/RecruitmentAdverts/action/$1/$2';
$route['api/university/rec-applications'] = 'api/university/RecruitmentApplications/index';
$route['api/university/rec-applications/(:num)'] = 'api/university/RecruitmentApplications/application/$1';
$route['api/university/rec-applications/(:num)/documents/(:num)'] = 'api/university/RecruitmentApplications/document/$1/$2';
$route['api/university/rec-applications/(:num)/scores'] = 'api/university/RecruitmentApplications/scores/$1';
$route['api/university/rec-lines/(:num)/(summary|checks|decide|provisional|final|auto-score|shortlist|call-letters)'] = 'api/university/RecruitmentApplications/line/$1/$2';
$route['api/university/rec-objections/(:num)/decide'] = 'api/university/RecruitmentApplications/objection/$1';
$route['api/university/rec-payments'] = 'api/university/RecruitmentApplications/payments';
$route['api/university/rec-payments/(:num)/refund'] = 'api/university/RecruitmentApplications/refund/$1';
$route['api/university/rec-lines/(:num)/committee'] = 'api/university/RecruitmentSelection/committee/$1';
$route['api/university/rec-lines/(:num)/committee/(:num)/(delete|conflict)'] = 'api/university/RecruitmentSelection/member/$1/$2/$3';
$route['api/university/rec-lines/(:num)/(selection|attendance|marks|merit|submit|publish|close)'] = 'api/university/RecruitmentSelection/line/$1/$2';
$route['api/university/rec-offers'] = 'api/university/RecruitmentSelection/offers';
$route['api/university/rec-offers/(:num)'] = 'api/university/RecruitmentSelection/offer/$1';
$route['api/university/rec-offers/(:num)/(lapse|join)'] = 'api/university/RecruitmentSelection/offerAction/$1/$2';
$route['api/university/rec-reports/score-sheet/(:num)'] = 'api/university/RecruitmentReports/scoreSheet/$1';
$route['api/university/rec-reports/(vacancies|roster-register|pipeline|fees|committees|hiring)'] = 'api/university/RecruitmentReports/report/$1';
$route['api/university/public/(:any)/recruitment/adverts'] = 'api/university/RecruitmentPublic/adverts/$1';
$route['api/university/public/(:any)/recruitment/categories'] = 'api/university/RecruitmentPublic/categories/$1';
$route['api/university/public/(:any)/recruitment/otp/send'] = 'api/university/RecruitmentPublic/otpSend/$1';
$route['api/university/public/(:any)/recruitment/otp/verify'] = 'api/university/RecruitmentPublic/otpVerify/$1';
$route['api/university/public/(:any)/recruitment/logout'] = 'api/university/RecruitmentPublic/logout/$1';
$route['api/university/public/(:any)/recruitment/profile'] = 'api/university/RecruitmentPublic/profile/$1';
$route['api/university/public/(:any)/recruitment/documents'] = 'api/university/RecruitmentPublic/upload/$1';
$route['api/university/public/(:any)/recruitment/documents/(:num)'] = 'api/university/RecruitmentPublic/download/$1/$2';
$route['api/university/public/(:any)/recruitment/documents/(:num)/delete'] = 'api/university/RecruitmentPublic/deleteDocument/$1/$2';
$route['api/university/public/(:any)/recruitment/applications'] = 'api/university/RecruitmentPublic/applications/$1';
$route['api/university/public/(:any)/recruitment/applications/(:num)'] = 'api/university/RecruitmentPublic/application/$1/$2';
$route['api/university/public/(:any)/recruitment/applications/(:num)/(submit|withdraw|objection|offer)'] = 'api/university/RecruitmentPublic/action/$1/$2/$3';
$route['api/university/public/(:any)/recruitment/applications/(:num)/(acknowledgement|call-letter|offer-letter)'] = 'api/university/RecruitmentPublic/pdf/$1/$2/$3';
$route['api/university/public/(:any)/recruitment/applications/(:num)/pay'] = 'api/university/RecruitmentPublic/pay/$1/$2';
$route['api/university/public/(:any)/recruitment/applications/(:num)/orders/([A-Za-z0-9-]+)'] = 'api/university/RecruitmentPublic/order/$1/$2/$3';
$route['api/university/public/(:any)/recruitment/applications/(:num)/orders/([A-Za-z0-9-]+)/(verify)'] = 'api/university/RecruitmentPublic/order/$1/$2/$3/$4';

// University M13 research projects and grants (tenant migration 20261210_024; docs/api/university-module/research.md)
$route['api/university/rsh-settings'] = 'api/university/ResearchSetup/settings';
$route['api/university/rsh-setup-check'] = 'api/university/ResearchSetup/check';
$route['api/university/rsh-options'] = 'api/university/ResearchSetup/options';
$route['api/university/rsh-agencies'] = 'api/university/ResearchSetup/agencies';
$route['api/university/rsh-head-types'] = 'api/university/ResearchSetup/headTypes';
$route['api/university/rsh-head-types/sample'] = 'api/university/ResearchSetup/sampleHeadTypes';
$route['api/university/rsh-fellowship-rates'] = 'api/university/ResearchSetup/rates';
$route['api/university/rsh-fellowship-rates/sample'] = 'api/university/ResearchSetup/sampleRates';
$route['api/university/rsh-centres'] = 'api/university/ResearchSetup/centres';
$route['api/university/rsh-centres/(:num)'] = 'api/university/ResearchSetup/centre/$1';
$route['api/university/rsh-centres/(:num)/(members|assets)'] = 'api/university/ResearchSetup/centreAction/$1/$2';
$route['api/university/rsh-proposals'] = 'api/university/ResearchGrants/proposals';
$route['api/university/rsh-proposals/(:num)'] = 'api/university/ResearchGrants/proposal/$1';
$route['api/university/rsh-proposals/(:num)/(submit|result)'] = 'api/university/ResearchGrants/proposalAction/$1/$2';
$route['api/university/rsh-proposals/(:num)/letter'] = 'api/university/ResearchGrants/letter/$1';
$route['api/university/rsh-(proposals|projects|centres)/(:num)/documents'] = 'api/university/ResearchGrants/documents/$1/$2';
$route['api/university/rsh-documents/(:num)/download'] = 'api/university/ResearchGrants/download/$1';
$route['api/university/rsh-projects'] = 'api/university/ResearchGrants/projects';
$route['api/university/rsh-projects/(:num)'] = 'api/university/ResearchGrants/project/$1';
$route['api/university/rsh-projects/(:num)/(people|clearances|revisions)'] = 'api/university/ResearchGrants/projectAction/$1/$2';
$route['api/university/my-projects'] = 'api/university/ResearchGrants/mine';
$route['api/university/rsh-revisions/(:num)'] = 'api/university/ResearchGrants/revision/$1';
$route['api/university/rsh-revisions/(:num)/(submit|cancel)'] = 'api/university/ResearchGrants/revisionAction/$1/$2';
$route['api/university/rsh-projects/(:num)/position'] = 'api/university/ResearchMoney/position/$1';
$route['api/university/rsh-projects/(:num)/statement'] = 'api/university/ResearchMoney/statement/$1';
$route['api/university/rsh-projects/(:num)/receipts'] = 'api/university/ResearchMoney/receipts/$1';
$route['api/university/rsh-receipts/(:num)/cancel'] = 'api/university/ResearchMoney/cancelReceipt/$1';
$route['api/university/rsh-utilisation'] = 'api/university/ResearchMoney/utilisation';
$route['api/university/rsh-projects/(:num)/ucs'] = 'api/university/ResearchMoney/ucs/$1';
$route['api/university/rsh-ucs/(:num)'] = 'api/university/ResearchMoney/uc/$1';
$route['api/university/rsh-ucs/(:num)/(submit|cancel|signed)'] = 'api/university/ResearchMoney/ucAction/$1/$2';
$route['api/university/rsh-ucs/(:num)/pdf'] = 'api/university/ResearchMoney/ucPdf/$1';
$route['api/university/rsh-projects/(:num)/refunds'] = 'api/university/ResearchMoney/refunds/$1';
$route['api/university/rsh-refunds/(:num)/cancel'] = 'api/university/ResearchMoney/cancelRefund/$1';
$route['api/university/rsh-projects/(:num)/(closure|close)'] = 'api/university/ResearchMoney/closure/$1';
$route['api/university/rsh-engagements'] = 'api/university/ResearchStaff/engagements';
$route['api/university/rsh-projects/(:num)/engagements'] = 'api/university/ResearchStaff/createEngagement/$1';
$route['api/university/rsh-engagements/(:num)'] = 'api/university/ResearchStaff/engagement/$1';
$route['api/university/rsh-engagements/(:num)/(submit|end)'] = 'api/university/ResearchStaff/engagementAction/$1/$2';
$route['api/university/rsh-engagements/(:num)/letter'] = 'api/university/ResearchStaff/letter/$1';
$route['api/university/rsh-pay-sheets'] = 'api/university/ResearchStaff/sheets';
$route['api/university/rsh-projects/(:num)/pay-sheets'] = 'api/university/ResearchStaff/createSheet/$1';
$route['api/university/rsh-pay-sheets/(:num)'] = 'api/university/ResearchStaff/sheet/$1';
$route['api/university/rsh-pay-sheets/(:num)/lines'] = 'api/university/ResearchStaff/lines/$1';
$route['api/university/rsh-pay-sheets/(:num)/(submit|cancel|payments)'] = 'api/university/ResearchStaff/sheetAction/$1/$2';
$route['api/university/rsh-consultancies'] = 'api/university/ResearchConsultancy/consultancies';
$route['api/university/rsh-consultancies/(:num)'] = 'api/university/ResearchConsultancy/consultancy/$1';
$route['api/university/rsh-consultancies/(:num)/(submit|complete|cancel|invoices|documents)'] = 'api/university/ResearchConsultancy/consultancyAction/$1/$2';
$route['api/university/rsh-invoices/(:num)/(cancel|receipts)'] = 'api/university/ResearchConsultancy/invoiceAction/$1/$2';
$route['api/university/rsh-invoices/(:num)/pdf'] = 'api/university/ResearchConsultancy/invoicePdf/$1';
$route['api/university/rsh-cons-receipts/(:num)/cancel'] = 'api/university/ResearchConsultancy/cancelReceipt/$1';
$route['api/university/rsh-distributions'] = 'api/university/ResearchConsultancy/distributions';
$route['api/university/rsh-distributions/(:num)'] = 'api/university/ResearchConsultancy/distribution/$1';
$route['api/university/rsh-distributions/(:num)/lines'] = 'api/university/ResearchConsultancy/distributionLines/$1';
$route['api/university/rsh-distributions/(:num)/(submit|cancel|payments)'] = 'api/university/ResearchConsultancy/distributionAction/$1/$2';
$route['api/university/rsh-iprs'] = 'api/university/ResearchIpr/iprs';
$route['api/university/rsh-iprs/(:num)'] = 'api/university/ResearchIpr/ipr/$1';
$route['api/university/rsh-iprs/(:num)/(events|licences|royalties|documents)'] = 'api/university/ResearchIpr/action/$1/$2';
$route['api/university/rsh-royalties/(:num)/cancel'] = 'api/university/ResearchIpr/cancelRoyalty/$1';
$route['api/university/rsh-outputs'] = 'api/university/ResearchOutputs/outputs';
$route['api/university/rsh-outputs/import'] = 'api/university/ResearchOutputs/import';
$route['api/university/rsh-outputs/(:num)'] = 'api/university/ResearchOutputs/output/$1';
$route['api/university/rsh-outputs/(:num)/ids'] = 'api/university/ResearchOutputs/ids/$1';
$route['api/university/rsh-outputs/(:num)/(students|links|verify)'] = 'api/university/ResearchOutputs/action/$1/$2';
$route['api/university/rsh-imports'] = 'api/university/ResearchOutputs/imports';
$route['api/university/rsh-reports/(dashboard|register|uc-due|ending|engagements-ending|overhead|grants|consultancy|publications|naac)'] = 'api/university/ResearchReports/report/$1';
$route['api/university/rsh-staff/(:num)/research'] = 'api/university/ResearchReports/staff/$1';

// University U8 PhD and research scholars (tenant migration 20261211_025; docs/api/university-module/phd.md)
$route['api/university/phd-settings'] = 'api/university/PhdSetup/settings';
$route['api/university/phd-setup-check'] = 'api/university/PhdSetup/setupCheck';
$route['api/university/phd-options'] = 'api/university/PhdSetup/options';
$route['api/university/phd-supervisors'] = 'api/university/PhdSetup/supervisors';
$route['api/university/phd-supervisors/(:num)'] = 'api/university/PhdSetup/supervisor/$1';
$route['api/university/phd-supervisors/(:num)/status'] = 'api/university/PhdSetup/supervisorStatus/$1';
$route['api/university/phd-vacancies'] = 'api/university/PhdSetup/vacancies';
$route['api/university/phd-drcs'] = 'api/university/PhdSetup/drcs';
$route['api/university/phd-drcs/(:num)'] = 'api/university/PhdSetup/drc/$1';
$route['api/university/phd-drcs/(:num)/dissolve'] = 'api/university/PhdSetup/dissolve/$1';
$route['api/university/phd-fellowship-schemes'] = 'api/university/PhdSetup/schemes';
$route['api/university/phd-fellowship-schemes/(:num)'] = 'api/university/PhdSetup/scheme/$1';
$route['api/university/phd-fellowship-schemes/(:num)/rates'] = 'api/university/PhdSetup/rate/$1';
$route['api/university/phd-examiners'] = 'api/university/PhdSetup/examiners';
$route['api/university/phd-examiners/(:num)'] = 'api/university/PhdSetup/examiner/$1';
$route['api/university/phd-scholars/not-registered'] = 'api/university/PhdScholars/notRegistered';
$route['api/university/phd-scholars'] = 'api/university/PhdScholars/scholars';
$route['api/university/phd-scholars/(:num)'] = 'api/university/PhdScholars/scholar/$1';
$route['api/university/phd-scholars/(:num)/events'] = 'api/university/PhdScholars/events/$1';
$route['api/university/phd-scholars/(:num)/supervisions'] = 'api/university/PhdScholars/proposeSupervision/$1';
$route['api/university/phd-scholars/(:num)/rac'] = 'api/university/PhdScholars/rac/$1';
$route['api/university/phd-scholars/(:num)/coursework'] = 'api/university/PhdScholars/coursework/$1';
$route['api/university/phd-scholars/(:num)/flag'] = 'api/university/PhdScholars/flag/$1';
$route['api/university/phd-scholars/(:num)/documents'] = 'api/university/PhdScholars/upload/$1';
$route['api/university/phd-documents/(:num)'] = 'api/university/PhdScholars/document/$1';
$route['api/university/phd-supervisions'] = 'api/university/PhdScholars/supervisions';
$route['api/university/phd-supervisions/(:num)/(submit|end)'] = 'api/university/PhdScholars/supervisionAction/$1/$2';
$route['api/university/phd-meetings'] = 'api/university/PhdScholars/meetings';
$route['api/university/phd-meetings/(:num)'] = 'api/university/PhdScholars/meeting/$1';
$route['api/university/phd-meetings/(:num)/documents'] = 'api/university/PhdScholars/meetingUpload/$1';
$route['api/university/my-scholars'] = 'api/university/PhdScholars/mine';
$route['api/university/phd-(proposals|progress|requests)'] = 'api/university/PhdProgress/index/$1';
$route['api/university/phd-scholars/(:num)/(proposals|progress|requests)'] = 'api/university/PhdProgress/create/$1/$2';
$route['api/university/phd-(proposals|progress|requests)/(:num)'] = 'api/university/PhdProgress/item/$1/$2';
$route['api/university/phd-(proposals|progress|requests)/(:num)/(submit|forward|withdraw|review|rate|cancel)'] = 'api/university/PhdProgress/action/$1/$2/$3';
$route['api/university/phd-scholars/(:num)/seminars'] = 'api/university/PhdProgress/seminars/$1';
$route['api/university/phd-scholars/(:num)/plagiarism'] = 'api/university/PhdThesis/plagiarism/$1';
$route['api/university/phd-scholars/(:num)/theses'] = 'api/university/PhdThesis/submit/$1';
$route['api/university/phd-theses'] = 'api/university/PhdThesis/theses';
$route['api/university/phd-theses/(:num)'] = 'api/university/PhdThesis/thesis/$1';
$route['api/university/phd-theses/(:num)/(no-dues|accept|return|reject|viva|award)'] = 'api/university/PhdThesis/thesisAction/$1/$2';
$route['api/university/phd-theses/(:num)/panel'] = 'api/university/PhdThesis/panel/$1';
$route['api/university/phd-theses/(:num)/panel/(submit|send|reserve)'] = 'api/university/PhdThesis/panelAction/$1/$2';
$route['api/university/phd-panel/(:num)/report'] = 'api/university/PhdThesis/report/$1';
$route['api/university/phd-vivas/(:num)'] = 'api/university/PhdThesis/viva/$1';
$route['api/university/phd-awards'] = 'api/university/PhdThesis/awards';
$route['api/university/phd-awards/(:num)'] = 'api/university/PhdThesis/award/$1';
$route['api/university/phd-awards/(:num)/certificate'] = 'api/university/PhdThesis/certificate/$1';
$route['api/university/phd-awards/(:num)/shodhganga'] = 'api/university/PhdThesis/shodhganga/$1';
$route['api/university/phd-fellowships'] = 'api/university/PhdFellowships/fellowships';
$route['api/university/phd-scholars/(:num)/fellowships'] = 'api/university/PhdFellowships/award/$1';
$route['api/university/phd-fellowships/(:num)'] = 'api/university/PhdFellowships/fellowship/$1';
$route['api/university/phd-fellowships/(:num)/(upgrade|suspend|resume|end|engagement|continuations)'] = 'api/university/PhdFellowships/fellowshipAction/$1/$2';
$route['api/university/phd-continuations/(:num)/certificate'] = 'api/university/PhdFellowships/continuationCertificate/$1';
$route['api/university/phd-contingency'] = 'api/university/PhdFellowships/claims';
$route['api/university/phd-scholars/(:num)/contingency'] = 'api/university/PhdFellowships/createClaim/$1';
$route['api/university/phd-contingency/(:num)'] = 'api/university/PhdFellowships/claim/$1';
$route['api/university/phd-contingency/(:num)/(submit|forward|cancel|payment)'] = 'api/university/PhdFellowships/claimAction/$1/$2';
$route['api/university/phd-examiner-pays'] = 'api/university/PhdFellowships/pays';
$route['api/university/phd-theses/(:num)/examiner-pays'] = 'api/university/PhdFellowships/createPay/$1';
$route['api/university/phd-examiner-pays/(:num)'] = 'api/university/PhdFellowships/pay/$1';
$route['api/university/phd-examiner-pays/(:num)/(submit|cancel|payment)'] = 'api/university/PhdFellowships/payAction/$1/$2';
$route['api/university/phd-reports/(dashboard|register|supervisor-load|progress-due|period-alerts|evaluation|figures)'] = 'api/university/PhdReports/report/$1';
$route['api/university/my-phd'] = 'api/university/PhdSelf/index';
$route['api/university/my-phd/(proposals|progress|requests|contingency|fellowships|theses)']['GET'] = 'api/university/PhdSelf/lists/$1';
$route['api/university/my-phd/(proposals|progress|requests|contingency|theses)']['POST'] = 'api/university/PhdSelf/create/$1';
$route['api/university/my-phd/(proposals|progress|requests|contingency)/(:num)'] = 'api/university/PhdSelf/update/$1/$2';
$route['api/university/my-phd/(proposals|progress|requests|contingency)/(:num)/(submit|withdraw|cancel)'] = 'api/university/PhdSelf/action/$1/$2/$3';
$route['api/university/my-phd/documents'] = 'api/university/PhdSelf/upload';
$route['api/university/my-phd/documents/(:num)'] = 'api/university/PhdSelf/document/$1';
$route['api/university/my-phd/certificate'] = 'api/university/PhdSelf/certificate';
//=====University U6: degrees, transcripts and convocation (tenant migration 20261211_026) ---------->>
// Controllers: application/controllers/api/university/Award*.php, Convocations.php. Docs: docs/api/university-module/awards.md.
// The QR check of U6 documents is the existing public exam-verify page (tokens "<branch>-D...").
$route['api/university/award-settings'] = 'api/university/AwardSetup/settings';
$route['api/university/award-settings/check'] = 'api/university/AwardSetup/check';
$route['api/university/award-settings/images'] = 'api/university/AwardSetup/images';
$route['api/university/award-options'] = 'api/university/AwardSetup/options';
$route['api/university/clearance-sections'] = 'api/university/AwardSetup/sections';
$route['api/university/clearance-sections/(:num)'] = 'api/university/AwardSetup/section/$1';
$route['api/university/document-series'] = 'api/university/AwardSetup/series';
$route['api/university/clearances'] = 'api/university/AwardClearances/index';
$route['api/university/clearances/(:num)'] = 'api/university/AwardClearances/show/$1';
$route['api/university/clearance-items/bulk-clear'] = 'api/university/AwardClearances/bulkClear';
$route['api/university/clearance-items/(:num)/(clear|object)'] = 'api/university/AwardClearances/act/$1/$2';
$route['api/university/my-clearance-items'] = 'api/university/AwardClearances/mine';
$route['api/university/students/(:num)/award-check'] = 'api/university/Awards/check/$1';
$route['api/university/award-lists'] = 'api/university/Awards/lists';
$route['api/university/award-lists/(:num)'] = 'api/university/Awards/awardList/$1';
$route['api/university/award-lists/(:num)/(students|submit|historic|close)'] = 'api/university/Awards/listAction/$1/$2';
$route['api/university/awards'] = 'api/university/Awards/index';
$route['api/university/awards/(:num)'] = 'api/university/Awards/award/$1';
$route['api/university/awards/(:num)/(confirm-name|recheck|reissue)'] = 'api/university/Awards/awardAction/$1/$2';
$route['api/university/award-withdrawals'] = 'api/university/Awards/withdrawals';
$route['api/university/award-withdrawals/(:num)'] = 'api/university/Awards/withdrawal/$1';
$route['api/university/award-withdrawals/(:num)/resubmit'] = 'api/university/Awards/resubmitWithdrawal/$1';
$route['api/university/documents'] = 'api/university/AwardDocuments/index';
$route['api/university/documents/pdf'] = 'api/university/AwardDocuments/pdf';
$route['api/university/documents/(:num)'] = 'api/university/AwardDocuments/show/$1';
$route['api/university/documents/(:num)/cancel'] = 'api/university/AwardDocuments/cancel/$1';
$route['api/university/students/(:num)/transcript'] = 'api/university/AwardDocuments/transcript/$1';
$route['api/university/document-requests'] = 'api/university/AwardDocuments/requests';
$route['api/university/document-requests/(:num)'] = 'api/university/AwardDocuments/request/$1';
$route['api/university/document-requests/(:num)/files'] = 'api/university/AwardDocuments/addFile/$1';
$route['api/university/document-requests/(:num)/files/(:num)'] = 'api/university/AwardDocuments/file/$1/$2';
$route['api/university/document-requests/(:num)/(submit|issue|dispatch|cancel)'] = 'api/university/AwardDocuments/requestAction/$1/$2';
$route['api/university/convocations'] = 'api/university/Convocations/index';
$route['api/university/convocations/(:num)'] = 'api/university/Convocations/show/$1';
$route['api/university/convocations/(:num)/eligible'] = 'api/university/Convocations/eligible/$1';
$route['api/university/convocations/(:num)/registrations'] = 'api/university/Convocations/registrations/$1';
$route['api/university/convocations/(:num)/degree-roll'] = 'api/university/Convocations/degreeRoll/$1';
$route['api/university/convocations/(:num)/(lists|status|seats|print-degrees|attendance|medal-lists)'] = 'api/university/Convocations/action/$1/$2';
$route['api/university/convocation-registrations/(:num)'] = 'api/university/Convocations/registration/$1';
$route['api/university/convocation-registrations/(:num)/(cancel|deliver)'] = 'api/university/Convocations/registrationAction/$1/$2';
$route['api/university/medals'] = 'api/university/Convocations/medals';
$route['api/university/medals/(:num)'] = 'api/university/Convocations/medal/$1';
$route['api/university/medal-lists/(:num)'] = 'api/university/Convocations/medalList/$1';
$route['api/university/medal-lists/(:num)/(submit|certificates)'] = 'api/university/Convocations/medalListAction/$1/$2';
$route['api/university/medal-winners/(:num)/remove'] = 'api/university/Convocations/removeWinner/$1';
$route['api/university/nad-batches'] = 'api/university/AwardReports/batches';
$route['api/university/nad-batches/(:num)'] = 'api/university/AwardReports/batch/$1';
$route['api/university/nad-batches/(:num)/(csv|zip)'] = 'api/university/AwardReports/export/$1/$2';
$route['api/university/nad-batches/(:num)/(uploaded|outcome)'] = 'api/university/AwardReports/action/$1/$2';
$route['api/university/award-reports/(:any)'] = 'api/university/AwardReports/report/$1';
$route['api/university/my-documents'] = 'api/university/AwardSelf/index';
$route['api/university/my-documents/awards/(:num)/confirm-name'] = 'api/university/AwardSelf/confirmName/$1';
$route['api/university/my-documents/convocations'] = 'api/university/AwardSelf/convocations';
$route['api/university/my-documents/convocations/(:num)/register'] = 'api/university/AwardSelf/register/$1';
$route['api/university/my-documents/registrations/(:num)/cancel'] = 'api/university/AwardSelf/cancelRegistration/$1';
$route['api/university/my-documents/requests'] = 'api/university/AwardSelf/requests';
$route['api/university/my-documents/requests/(:num)'] = 'api/university/AwardSelf/request/$1';
$route['api/university/my-documents/requests/(:num)/files'] = 'api/university/AwardSelf/addFile/$1';
$route['api/university/my-documents/requests/(:num)/(submit|cancel)'] = 'api/university/AwardSelf/requestAction/$1/$2';
$route['api/university/my-documents/documents/(:num)/copy'] = 'api/university/AwardSelf/copy/$1';
//=====University M15: committees and governance (tenant migration 20261212_027) ---------->>
// Controllers: application/controllers/api/university/Gov*.php. Docs: docs/api/university-module/governance.md.
$route['api/university/gov-options'] = 'api/university/GovBodies/options';
$route['api/university/gov-matter-types'] = 'api/university/GovBodies/matterTypes';
$route['api/university/gov-matter-types/(:num)'] = 'api/university/GovBodies/matterType/$1';
$route['api/university/gov-bodies'] = 'api/university/GovBodies/index';
$route['api/university/gov-bodies/template'] = 'api/university/GovBodies/template';
$route['api/university/gov-bodies/(:num)'] = 'api/university/GovBodies/show/$1';
$route['api/university/gov-bodies/(:num)/(dissolve|reconstitute)'] = 'api/university/GovBodies/bodyAction/$1/$2';
$route['api/university/gov-bodies/(:num)/seats'] = 'api/university/GovBodies/seats/$1';
$route['api/university/gov-bodies/(:num)/members-on'] = 'api/university/GovBodies/membersOn/$1';
$route['api/university/gov-bodies/(:num)/powers'] = 'api/university/GovBodies/powers/$1';
$route['api/university/gov-seats/(:num)'] = 'api/university/GovBodies/seat/$1';
$route['api/university/gov-seats/(:num)/end'] = 'api/university/GovBodies/endSeat/$1';
$route['api/university/gov-constitutions/(:num)/order'] = 'api/university/GovBodies/order/$1';
$route['api/university/gov-meetings'] = 'api/university/GovMeetings/index';
$route['api/university/gov-meetings/(:num)'] = 'api/university/GovMeetings/show/$1';
$route['api/university/gov-meetings/(:num)/items'] = 'api/university/GovMeetings/items/$1';
$route['api/university/gov-meetings/(:num)/items/(:num)'] = 'api/university/GovMeetings/removeItem/$1/$2';
$route['api/university/gov-meetings/(:num)/order'] = 'api/university/GovMeetings/order/$1';
$route['api/university/gov-meetings/(:num)/notice'] = 'api/university/GovMeetings/notice/$1';
$route['api/university/gov-meetings/(:num)/attendance'] = 'api/university/GovMeetings/attendance/$1';
$route['api/university/gov-meetings/(:num)/open'] = 'api/university/GovMeetings/open/$1';
$route['api/university/gov-meetings/(:num)/adjourned-sitting'] = 'api/university/GovMeetings/adjourned/$1';
$route['api/university/gov-meetings/(:num)/cancel'] = 'api/university/GovMeetings/cancel/$1';
$route['api/university/gov-meetings/(:num)/(notice-pdf|attendance-sheet)'] = 'api/university/GovMeetings/pdf/$1/$2';
$route['api/university/gov-meetings/(:num)/proceedings'] = 'api/university/GovResolutions/proceedings/$1';
$route['api/university/gov-meetings/(:num)/minutes/(approve|circulate)'] = 'api/university/GovResolutions/minutes/$1/$2';
$route['api/university/gov-meetings/(:num)/minutes/comments'] = 'api/university/GovResolutions/comments/$1';
$route['api/university/gov-meetings/(:num)/minutes/signed'] = 'api/university/GovResolutions/signed/$1';
$route['api/university/gov-meetings/(:num)/minutes-pdf'] = 'api/university/GovResolutions/minutesPdf/$1';
$route['api/university/gov-items'] = 'api/university/GovItems/index';
$route['api/university/gov-items/place-task'] = 'api/university/GovItems/placeTask';
$route['api/university/gov-items/(:num)'] = 'api/university/GovItems/show/$1';
$route['api/university/gov-items/(:num)/(accept|return|withdraw)'] = 'api/university/GovItems/itemAction/$1/$2';
$route['api/university/gov-items/(:num)/papers'] = 'api/university/GovItems/papers/$1';
$route['api/university/gov-items/(:num)/interests'] = 'api/university/GovItems/interests/$1';
$route['api/university/gov-items/(:num)/decision'] = 'api/university/GovResolutions/decision/$1';
$route['api/university/gov-papers/(:num)'] = 'api/university/GovItems/paper/$1';
$route['api/university/gov-resolutions'] = 'api/university/GovResolutions/index';
$route['api/university/gov-resolutions/(:num)'] = 'api/university/GovResolutions/show/$1';
$route['api/university/gov-resolutions/(:num)/extract'] = 'api/university/GovResolutions/extract/$1';
$route['api/university/gov-resolutions/(:num)/actions'] = 'api/university/GovActions/add/$1';
$route['api/university/gov-circulations'] = 'api/university/GovCirculations/index';
$route['api/university/gov-circulations/(:num)'] = 'api/university/GovCirculations/show/$1';
$route['api/university/gov-circulations/(:num)/vote'] = 'api/university/GovCirculations/vote/$1';
$route['api/university/gov-circulations/(:num)/(close|withdraw)'] = 'api/university/GovCirculations/circulationAction/$1/$2';
$route['api/university/gov-emergency-actions'] = 'api/university/GovCirculations/emergencies';
$route['api/university/gov-emergency-actions/(:num)/undo'] = 'api/university/GovCirculations/undo/$1';
$route['api/university/gov-actions'] = 'api/university/GovActions/index';
$route['api/university/gov-actions/(:num)'] = 'api/university/GovActions/show/$1';
$route['api/university/gov-actions/(:num)/(complete|drop)'] = 'api/university/GovActions/actionStatus/$1/$2';
$route['api/university/gov-reports/(:any)'] = 'api/university/GovReports/report/$1';
$route['api/university/gov-trail'] = 'api/university/GovReports/trail';
$route['api/university/my-committees'] = 'api/university/GovSelf/index';
//=====University M18: grievance and case management (tenant migration 20261212_028) ---------->>
// Controllers: application/controllers/api/university/Case*.php (CasePublic is public). Docs: docs/api/university-module/cases.md.
$route['api/university/case-options'] = 'api/university/CaseTypes/options';
$route['api/university/case-types'] = 'api/university/CaseTypes/index';
$route['api/university/case-types/from-template'] = 'api/university/CaseTypes/fromTemplate';
$route['api/university/case-types/(:num)'] = 'api/university/CaseTypes/show/$1';
$route['api/university/case-types/(:num)/routes'] = 'api/university/CaseTypes/routes/$1';
$route['api/university/case-types/(:num)/categories'] = 'api/university/CaseTypes/categories/$1';
$route['api/university/case-awareness'] = 'api/university/CaseTypes/awareness';
$route['api/university/cases'] = 'api/university/Cases/index';
$route['api/university/cases/panel'] = 'api/university/Cases/panel';
$route['api/university/cases/(:num)'] = 'api/university/Cases/show/$1';
$route['api/university/cases/(:num)/(move|acknowledge|parties|extend|withdrawal|close)'] = 'api/university/Cases/caseAction/$1/$2';
$route['api/university/cases/(:num)/access-log'] = 'api/university/Cases/accessLog/$1';
$route['api/university/cases/(:num)/(panel|recuse|conflict|notices|statements|hearings|interim)'] = 'api/university/CaseInquiry/action/$1/$2';
$route['api/university/cases/(:num)/files'] = 'api/university/CaseInquiry/upload/$1';
$route['api/university/cases/(:num)/files/(:num)'] = 'api/university/CaseInquiry/file/$1/$2';
$route['api/university/cases/(:num)/files/(:num)/visibility'] = 'api/university/CaseInquiry/visibility/$1/$2';
$route['api/university/cases/(:num)/interim/(:num)/(recommend|decide)'] = 'api/university/CaseInquiry/interim/$1/$2/$3';
$route['api/university/cases/(:num)/(decide|conciliate|issue|action|appeal)'] = 'api/university/CaseDecisions/action/$1/$2';
$route['api/university/cases/(:num)/letter/(first|appeal)'] = 'api/university/CaseDecisions/letter/$1/$2';
$route['api/university/case-reports/(:any)'] = 'api/university/CaseReports/report/$1';
$route['api/university/my-cases'] = 'api/university/CaseSelf/index';
$route['api/university/my-cases/options'] = 'api/university/CaseSelf/options';
$route['api/university/my-cases/panel'] = 'api/university/CaseSelf/panel';
$route['api/university/my-cases/(:num)'] = 'api/university/CaseSelf/show/$1';
$route['api/university/my-cases/(:num)/(statements|requests|interim|appeal)'] = 'api/university/CaseSelf/action/$1/$2';
$route['api/university/my-cases/(:num)/files'] = 'api/university/CaseSelf/upload/$1';
$route['api/university/my-cases/(:num)/files/(:num)'] = 'api/university/CaseSelf/file/$1/$2';
$route['api/university/my-cases/(:num)/letter/(first|appeal)'] = 'api/university/CaseSelf/letter/$1/$2';
$route['api/university/public/(:any)/grievance-cells'] = 'api/university/CasePublic/cells/$1';
//=====University U12a: student discipline and anti-ragging (tenant migration 20261212_029) ---------->>
// Controllers: application/controllers/api/university/Welfare*.php. Docs: docs/api/university-module/discipline.md.
$route['api/university/welfare-settings'] = 'api/university/WelfareDiscipline/settings';
$route['api/university/welfare-register'] = 'api/university/WelfareDiscipline/register';
$route['api/university/squad-visits'] = 'api/university/WelfareDiscipline/visits';
$route['api/university/cases/(:num)/ragging-details'] = 'api/university/WelfareDiscipline/ragging/$1';
$route['api/university/cases/(:num)/squad-report'] = 'api/university/WelfareDiscipline/squadReport/$1';
$route['api/university/welfare-reports/anti-ragging'] = 'api/university/WelfareDiscipline/report';
$route['api/university/cases/(:num)/penalties'] = 'api/university/WelfarePenalties/ofCase/$1';
$route['api/university/welfare-penalties'] = 'api/university/WelfarePenalties/index';
$route['api/university/welfare-penalties/to-act'] = 'api/university/WelfarePenalties/toAct';
$route['api/university/welfare-penalties/(:num)/lift'] = 'api/university/WelfarePenalties/lift/$1';
$route['api/university/affidavits'] = 'api/university/WelfareAffidavits/index';
$route['api/university/affidavits/(:num)/file'] = 'api/university/WelfareAffidavits/file/$1';
$route['api/university/affidavits/(:num)/(verify|reject)'] = 'api/university/WelfareAffidavits/decide/$1/$2';
$route['api/university/affidavit-compliance'] = 'api/university/WelfareAffidavits/compliance';
$route['api/university/my-welfare'] = 'api/university/WelfareSelf/index';
$route['api/university/my-welfare/affidavits'] = 'api/university/WelfareSelf/affidavit';
$route['api/university/my-welfare/affidavits/(:num)/file'] = 'api/university/WelfareSelf/file/$1';
// U12b mentoring, counselling, PwD register, welfare schemes (docs/api/university-module/welfare-support.md)
$route['api/university/mentors'] = 'api/university/WelfareMentoring/mentors';
$route['api/university/mentors/(:num)'] = 'api/university/WelfareMentoring/mentor/$1';
$route['api/university/mentor-allocations'] = 'api/university/WelfareMentoring/allocations';
$route['api/university/mentor-allocations/bulk'] = 'api/university/WelfareMentoring/bulk';
$route['api/university/mentor-allocations/(:num)/end'] = 'api/university/WelfareMentoring/endAllocation/$1';
$route['api/university/mentor-meetings'] = 'api/university/WelfareMentoring/meetings';
$route['api/university/mentor-concerns'] = 'api/university/WelfareMentoring/concerns';
$route['api/university/mentor-concerns/(:num)/close'] = 'api/university/WelfareMentoring/closeConcern/$1';
$route['api/university/my-mentees'] = 'api/university/WelfareMentoring/mine';
$route['api/university/mentoring-report'] = 'api/university/WelfareMentoring/report';
$route['api/university/counselling'] = 'api/university/WelfareCounselling/index';
$route['api/university/counselling/(:num)'] = 'api/university/WelfareCounselling/show/$1';
$route['api/university/counselling/(:num)/take'] = 'api/university/WelfareCounselling/take/$1';
$route['api/university/counselling/(:num)/sessions'] = 'api/university/WelfareCounselling/session/$1';
$route['api/university/counselling/(:num)/(close|decline)'] = 'api/university/WelfareCounselling/finish/$1/$2';
$route['api/university/counselling-referred'] = 'api/university/WelfareCounselling/referred';
$route['api/university/counselling-stats'] = 'api/university/WelfareCounselling/stats';
$route['api/university/pwd-profiles'] = 'api/university/WelfarePwd/index';
$route['api/university/pwd-profiles/(:num)'] = 'api/university/WelfarePwd/show/$1';
$route['api/university/pwd-profiles/(:num)/file'] = 'api/university/WelfarePwd/file/$1';
$route['api/university/pwd-profiles/(:num)/(verify|reject)'] = 'api/university/WelfarePwd/decide/$1/$2';
$route['api/university/pwd-profiles/(:num)/accommodations'] = 'api/university/WelfarePwd/accommodation/$1';
$route['api/university/pwd-accommodations'] = 'api/university/WelfarePwd/forSession';
$route['api/university/pwd-accommodations/(:num)/withdraw'] = 'api/university/WelfarePwd/withdraw/$1';
$route['api/university/pwd-report'] = 'api/university/WelfarePwd/report';
$route['api/university/welfare-schemes'] = 'api/university/WelfareSchemes/index';
$route['api/university/welfare-schemes/(:num)'] = 'api/university/WelfareSchemes/update/$1';
$route['api/university/welfare-schemes/(:num)/beneficiaries'] = 'api/university/WelfareSchemes/beneficiaries/$1';
$route['api/university/scheme-beneficiaries/(:num)/delete'] = 'api/university/WelfareSchemes/deleteBeneficiary/$1';
$route['api/university/scheme-report'] = 'api/university/WelfareSchemes/report';
$route['api/university/my-welfare/counselling'] = 'api/university/WelfareSelf/counselling';
$route['api/university/my-welfare/pwd'] = 'api/university/WelfareSelf/pwd';
$route['api/university/my-welfare/pwd/file'] = 'api/university/WelfareSelf/pwdFile';

//=====University U13a: legal cases (tenant migration 20261213_032) ---------->>
// Controllers: application/controllers/api/university/Legal*.php. Docs: docs/api/university-module/legal-cases.md.
$route['api/university/legal-options'] = 'api/university/LegalSetup/options';
$route['api/university/legal-settings'] = 'api/university/LegalSetup/settings';
$route['api/university/legal-courts'] = 'api/university/LegalSetup/courts';
$route['api/university/legal-courts/(:num)'] = 'api/university/LegalSetup/court/$1';
$route['api/university/legal-advocates'] = 'api/university/LegalSetup/advocates';
$route['api/university/legal-advocates/(:num)'] = 'api/university/LegalSetup/advocate/$1';
$route['api/university/legal-cases'] = 'api/university/LegalCases/index';
$route['api/university/legal-cases/(:num)'] = 'api/university/LegalCases/show/$1';
$route['api/university/legal-cases/(:num)/(dispose|appeal-decision|close)'] = 'api/university/LegalCases/action/$1/$2';
$route['api/university/legal-cases/(:num)/files'] = 'api/university/LegalCases/upload/$1';
$route['api/university/legal-cases/(:num)/files/(:num)'] = 'api/university/LegalCases/file/$1/$2';
$route['api/university/legal-cases/(:num)/summary'] = 'api/university/LegalCases/summary/$1';
$route['api/university/legal-cases/(:num)/(hearings|orders|tasks)'] = 'api/university/LegalDiary/add/$1/$2';
$route['api/university/legal-hearings/(:num)/record'] = 'api/university/LegalDiary/record/$1';
$route['api/university/legal-tasks'] = 'api/university/LegalDiary/tasks';
$route['api/university/legal-tasks/(:num)'] = 'api/university/LegalDiary/task/$1';
$route['api/university/legal-tasks/(:num)/(done|drop)'] = 'api/university/LegalDiary/finish/$1/$2';
$route['api/university/legal-cause-list'] = 'api/university/LegalDiary/causeList';
$route['api/university/legal-attention'] = 'api/university/LegalDiary/attention';
$route['api/university/legal-cases/(:num)/(engagements|fees)'] = 'api/university/LegalFees/add/$1/$2';
$route['api/university/legal-engagements/(:num)/end'] = 'api/university/LegalFees/end/$1';
$route['api/university/legal-fees/(:num)/(bill|delete)'] = 'api/university/LegalFees/fee/$1/$2';
$route['api/university/legal-reports/(pending|contingent-liability|fees)'] = 'api/university/LegalReports/report/$1';
$route['api/university/my-legal-work'] = 'api/university/LegalReports/mine';
// Student panel services (docs/api/student-panel-services.md). StudentRequest and StudentExam/getAdmitCard|getTranscript use default routing;
// these four map the panel paths to Student* controllers (a plain Hostel/Events class would clash with other controllers).
$route['api/student/studentAPP/Events'] = 'api/student/studentAPP/StudentEvents/index';
$route['api/student/studentAPP/Events/register'] = 'api/student/studentAPP/StudentEvents/register';
$route['api/student/studentAPP/Scholarship'] = 'api/student/studentAPP/StudentScholarship/index';
$route['api/student/studentAPP/Hostel'] = 'api/student/studentAPP/StudentHostel/index';
$route['api/student/studentAPP/Canteen/(menu|bills)'] = 'api/student/studentAPP/StudentCanteen/$1';
