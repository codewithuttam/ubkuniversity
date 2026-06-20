<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../Support/BaseReportControllerTest.php';
require_once APPPATH . 'controllers/api/report/FessReports.php';

final class FessReportsTest extends BaseReportControllerTest
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeReportController(FessReports::class);

        $this->assertInstanceOf(FessReports::class, $controller);
        $this->assertNotNull($controller->FeesCollectionModel);
        $this->assertNotNull($controller->FeesReportsModel);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->StudentModel);
        $this->assertNotNull($controller->StoreModel);
    }

    public function testIndexReturnsFeeCollectionReport(): void
    {
        [$decoded, , $status] = $this->invokeReport(FessReports::class, 'index', [
            'FeesCollectionModel' => [
                'getFeesMasterPaidGroupReports' => [['fees_receipt_id' => 1, 'receipt_no' => 'R1']],
                'AdmissionFeesCollection' => [['fees_receipt_id' => 2, 'receipt_no' => 'R2']],
                'getFeesMasterPaid' => [['fees_name' => 'Tuition']],
                'geTransportPaid' => [['fees_name' => 'Transport']],
            ],
            'StoreModel' => ['getstudentSelling' => [['fees_name' => 'Store']]],
        ]);

        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);
        $this->assertSame(1, $decoded['data'][0]['index']);
        $this->assertCount(3, $decoded['data'][0]['details']);
    }

    public function testIndexHandlesEmptyAndInvalidMethod(): void
    {
        [$decoded, , $status] = $this->invokeReport(FessReports::class, 'index', [
            'FeesCollectionModel' => [
                'getFeesMasterPaidGroupReports' => [],
                'AdmissionFeesCollection' => [],
            ],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);

        [$decoded, , $status] = $this->invokeReport(FessReports::class, 'index', [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testIndexUsesNonSchoolBranchIdAndHandlesException(): void
    {
        [$decoded, , $status] = $this->invokeReport(FessReports::class, 'index', [
            'jwtData' => ['role' => 'admin', 'ID' => 10, 'branchID' => 55],
            'FeesCollectionModel_callbacks' => [
                'getFeesMasterPaidGroupReports' => static function ($branchID) {
                    \PHPUnit\Framework\Assert::assertSame(55, $branchID);

                    return [['fees_receipt_id' => 10, 'receipt_no' => 'R-10']];
                },
            ],
            'FeesCollectionModel' => [
                'AdmissionFeesCollection' => [],
                'getFeesMasterPaid' => [],
                'geTransportPaid' => [],
            ],
            'StoreModel' => ['getstudentSelling' => []],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('R-10', $decoded['data'][0]['receipt_no']);

        [$decoded, , $status] = $this->invokeReport(FessReports::class, 'index', [
            'FeesCollectionModel_throws' => ['getFeesMasterPaidGroupReports' => 'fees index failed'],
        ]);
        $this->assertSame(401, $status);
        $this->assertFalse($decoded['status']);
        $this->assertSame('fees index failed', $decoded['message']);
    }

    public function testMonthlyFeesCollectionAmountReturnsDataAndException(): void
    {
        [$decoded, , $status] = $this->invokeReport(FessReports::class, 'monthlyFeesCollectionAmount', [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'FeesReportsModel' => ['monthlyFeesCollectionAmount' => [['month' => '2026-06', 'amount' => 5000]]],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame('2026-06', $decoded[0]['month']);

        [$decoded, , $status] = $this->invokeReport(FessReports::class, 'monthlyFeesCollectionAmount', [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'jwtExceptionMessage' => 'fees token failed',
        ]);
        $this->assertSame(401, $status);
        $this->assertFalse($decoded['status']);
        $this->assertSame('fees token failed', $decoded['message']);
    }

    public function testMonthlyFeesCollectionAmountHandlesInvalidMethodAndNonSchoolRole(): void
    {
        [$decoded, , $status] = $this->invokeReport(FessReports::class, 'monthlyFeesCollectionAmount', [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame(BAD_REQUEST, $decoded['message']);

        [$decoded, , $status] = $this->invokeReport(FessReports::class, 'monthlyFeesCollectionAmount', [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'jwtData' => ['role' => 'admin', 'ID' => 10, 'branchID' => 44],
            'FeesReportsModel_callbacks' => [
                'monthlyFeesCollectionAmount' => static function ($branchID) {
                    \PHPUnit\Framework\Assert::assertSame(44, $branchID);

                    return [['month' => '2026-07', 'amount' => 7000]];
                },
            ],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame('2026-07', $decoded[0]['month']);
    }

    public function testGetFeesReportsForAdminReturnsSummary(): void
    {
        $GLOBALS['report_module_helper_results']['getStudentStudentPaidUpcomingFeesFeesReport'] = [
            ['fees_name' => 'Tuition', 'group_name' => 'Monthly', 'due_amount' => 200, 'next_due_date' => '2026-06-10'],
        ];

        [$decoded, , $status] = $this->invokeReport(FessReports::class, 'getfeesReportsForAdmin', [
            'get' => [
                'session_id' => 2026,
                'class' => 10,
                'section' => 2,
                'student_id' => 501,
                'duration' => ['2026-04-01', '2026-12-31'],
                'report_type' => 'summary',
            ],
            'StudentModel' => [
                'studentDetailsByClassSection' => [[
                    'student_id' => 501,
                    'class_id' => 10,
                    'firstname' => 'John',
                ]],
            ],
            'CommonModel' => [
                'fetch_all_table_new' => [['start_date' => '2026-04-01', 'end_date' => '2026-12-31']],
            ],
            'FeesCollectionModel' => [
                'searchStudentTransportfees' => false,
                'getfeesMasterfees' => [[
                    'payment_status' => 'partially_paid',
                    'due_amount' => 50,
                    'receipt_no' => 'R-001',
                    'next_due_date' => '2026-06-15',
                    'total_paid_amount' => 300,
                    'fees_discount' => 20,
                    'total_fine' => 5,
                ]],
                'getReciptDetailsAdmissionDetailsReport' => [[
                    'total_payable_amount' => 400,
                    'receipt_amount' => 100,
                    'admission_discount' => 25,
                    'next_due_date' => '2026-06-05',
                ]],
            ],
        ]);

        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertEquals(400, $decoded['data'][0]['grand_total_paid']);
        $this->assertEquals(525, $decoded['data'][0]['total_upcoming_amount']);
    }

    public function testGetFeesReportsForAdminCoversTransportEmptyAdmissionAndException(): void
    {
        $GLOBALS['report_module_helper_results']['getStudentStudentPaidUpcomingFeesFeesReport'] = [
            ['fees_name' => 'Tuition', 'group_name' => 'Monthly', 'due_amount' => 200, 'next_due_date' => '2026-06-10'],
            ['fees_name' => 'Exam', 'group_name' => 'One Time', 'due_amount' => 75, 'next_due_date' => '2026-05-10'],
        ];
        $GLOBALS['report_module_helper_results']['getTransportFeesDue'] = [
            ['fees_name' => 'Transport', 'group_name' => 'Route A', 'due_amount' => 50, 'next_due_date' => '2026-04-10'],
        ];

        [$decoded, , $status] = $this->invokeReport(FessReports::class, 'getfeesReportsForAdmin', [
            'jwtData' => ['role' => 'admin', 'ID' => 10, 'branchID' => 99],
            'get' => [
                'session_id' => 2026,
                'class' => 10,
                'section' => 2,
                'student_id' => 501,
                'duration' => ['2026-04-01', '2026-12-31'],
                'report_type' => 'summary',
            ],
            'StudentModel' => [
                'studentDetailsByClassSection' => [[
                    'student_id' => 501,
                    'class_id' => 10,
                    'firstname' => 'Jane',
                ]],
            ],
            'CommonModel' => [
                'fetch_all_table_new' => [['start_date' => '2026-04-01', 'end_date' => '2026-12-31']],
            ],
            'FeesCollectionModel' => [
                'searchStudentTransportfees' => true,
                'getfeesMasterfees' => [[
                    'payment_status' => 'paid',
                    'due_amount' => 0,
                    'receipt_no' => 'R-002',
                    'next_due_date' => '2026-06-15',
                    'total_paid_amount' => 300,
                    'fees_discount' => 10,
                    'total_fine' => 3,
                ]],
                'getReciptDetailsAdmissionDetailsReport' => [],
            ],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(325, $decoded['data'][0]['total_upcoming_amount']);
        $this->assertSame(300, $decoded['data'][0]['grand_total_paid']);
        $this->assertCount(3, $decoded['data'][0]['upcoming_fees']);

        [$decoded, , $status] = $this->invokeReport(FessReports::class, 'getfeesReportsForAdmin', [
            'StudentModel_throws' => ['studentDetailsByClassSection' => 'admin report failed'],
        ]);
        $this->assertSame(401, $status);
        $this->assertFalse($decoded['status']);
        $this->assertSame('admin report failed', $decoded['message']);
    }

    public function testStudentLedgerHandlesMissingParamsAndSuccess(): void
    {
        [$decoded, , $status] = $this->invokeReport(FessReports::class, 'studentLedger', [
            'get' => ['student_id' => '', 'session_id' => ''],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);

        $GLOBALS['report_module_helper_results']['getstudentLedgerUpcomingReport'] = [[
            'fees_name' => 'Tuition',
            'group_name' => 'Monthly',
            'due_amount' => 200,
            'next_due_date' => '2026-06-10',
            'filiter_date' => '2026-06-10',
            'payment_type' => 'due',
        ]];
        $GLOBALS['report_module_helper_results']['checkfine'] = 10;

        [$decoded, , $status] = $this->invokeReport(FessReports::class, 'studentLedger', [
            'get' => ['student_id' => 501, 'session_id' => 2026],
            'CommonModel_callbacks' => [
                'fetch_all_table_new' => static function ($table, $where) {
                    return match ($table) {
                        'academy_years' => [['end_date' => '2026-12-31']],
                        'manage_fine' => [['fine_type' => 'daily']],
                        'fee_receipt_info' => [['prefix' => 'RCT']],
                        default => [],
                    };
                },
            ],
            'FeesCollectionModel' => [
                'getStudentinformation' => [[
                    'student_id' => 501,
                    'class_id' => 10,
                    'full_name' => 'John Doe',
                ]],
                'searchStudentTransportfees' => false,
                'student_history' => [],
                'getstudentLeadgerAdmissionDetails' => [[
                    'total_payable_amount' => 400,
                    'receipt_amount' => 100,
                    'admission_discount' => 25,
                    'next_due_date' => '2026-06-01',
                    'filiter_date' => '2026-06-01',
                    'payment_status' => 'partially_paid',
                    'receipt_no' => 'A-1',
                ]],
                'getfeesMasterfees' => [[
                    'receipt_type' => 'partially_paid',
                    'receipt_id' => 99,
                    'fees_receipt_id' => 99,
                    'filiter_date' => '2026-06-20',
                    'fees_discount' => 5,
                    'receipt_amount' => 150,
                    'due_amount' => 30,
                    'late_fine' => 2,
                    'payment_status' => 'partially_paid',
                    'receipt_no' => 'R-99',
                    'next_due_date' => '2026-06-20',
                    'total_paid_amount' => 150,
                    'total_fine' => 2,
                ]],
                'getFeesMasterPaid' => [],
                'getFeesTrasportPaid' => [],
            ],
        ]);

        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertNotEmpty($decoded['grand_total']);
        $this->assertNotEmpty($decoded['total_report']);
        $this->assertSame('John Doe', $decoded['data'][0]['full_name']);
    }

    public function testStudentLedgerCoversTransportHistoryDuplicatesAndException(): void
    {
        $GLOBALS['report_module_helper_callbacks']['getstudentLedgerUpcomingReport'] = static function (
            $studentId,
            $classId,
            $branchID,
            $searchDate,
            $sessionEnd,
            $sessionId
        ) {
            if ($sessionId === 2025) {
                return [[
                    'fees_name' => 'Previous Tuition',
                    'group_name' => 'History',
                    'due_amount' => 90,
                    'next_due_date' => '2025-12-10',
                    'filiter_date' => '2025-12-10',
                    'payment_type' => 'due',
                ]];
            }

            return [[
                'fees_name' => 'Current Tuition',
                'group_name' => 'Monthly',
                'due_amount' => 200,
                'next_due_date' => '2026-01-10',
                'filiter_date' => '2026-01-10',
                'payment_type' => 'due',
            ]];
        };
        $GLOBALS['report_module_helper_results']['getTransportFeesstudentLedger'] = [[
            'fees_name' => 'Transport',
            'group_name' => 'Route B',
            'due_amount' => 60,
            'next_due_date' => '2026-01-05',
            'filiter_date' => '2026-01-05',
            'payment_type' => 'due',
        ]];
        $GLOBALS['report_module_helper_results']['checkfine'] = 10;

        [$decoded, , $status] = $this->invokeReport(FessReports::class, 'studentLedger', [
            'jwtData' => ['role' => 'admin', 'ID' => 10, 'branchID' => 25],
            'get' => ['student_id' => 501, 'session_id' => 2026],
            'CommonModel_callbacks' => [
                'fetch_all_table_new' => static function ($table, $where) {
                    return match ($table) {
                        'academy_years' => [['end_date' => '2026-01-31']],
                        'manage_fine' => [['fine_type' => 'daily']],
                        'fee_receipt_info' => [['prefix' => 'RCT']],
                        default => [],
                    };
                },
            ],
            'FeesCollectionModel' => [
                'getStudentinformation' => [[
                    'student_id' => 501,
                    'class_id' => 10,
                    'full_name' => 'Jane Doe',
                ]],
                'searchStudentTransportfees' => true,
                'student_history' => [[
                    'class_id' => 9,
                    'start_date' => '2025-01-01',
                    'end_date' => '2025-12-31',
                    'session_id' => 2025,
                ]],
                'getstudentLeadgerAdmissionDetails' => [],
                'getfeesMasterfees' => [[
                    'receipt_type' => 'partially_paid',
                    'receipt_id' => 99,
                    'fees_receipt_id' => 99,
                    'filiter_date' => '2026-02-15',
                    'fees_discount' => 5,
                    'receipt_amount' => 150,
                    'due_amount' => 30,
                    'late_fine' => 2,
                    'payment_status' => 'partially_paid',
                    'receipt_no' => 'R-99',
                    'next_due_date' => '2026-02-15',
                    'total_paid_amount' => 150,
                    'total_fine' => 2,
                ]],
                'getFeesMasterPaid' => [[
                    'receipt_id' => 99,
                    'filiter_date' => '2026-02-15',
                    'fees_discount' => 5,
                    'receipt_amount' => 150,
                    'due_amount' => 30,
                    'late_fine' => 2,
                    'payment_status' => 'paid',
                    'receipt_type' => 'fees',
                    'fees_name' => 'Tuition',
                ]],
                'getFeesTrasportPaid' => [[
                    'receipt_id' => 99,
                    'filiter_date' => '2026-02-15',
                    'fees_discount' => 7,
                    'receipt_amount' => 50,
                    'due_amount' => 10,
                    'late_fine' => 1,
                    'payment_status' => 'paid',
                    'receipt_type' => 'transport',
                    'fees_name' => 'Transport',
                ]],
            ],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Jane Doe', $decoded['data'][0]['full_name']);
        $this->assertNotEmpty($decoded['total_report']);
        $this->assertNotEmpty($decoded['grand_total']);

        [$decoded, , $status] = $this->invokeReport(FessReports::class, 'studentLedger', [
            'get' => ['student_id' => 501, 'session_id' => 2026],
            'CommonModel_throws' => ['fetch_all_table_new' => 'ledger failed'],
            'FeesCollectionModel' => [
                'getStudentinformation' => [[
                    'student_id' => 501,
                    'class_id' => 10,
                ]],
            ],
        ]);
        $this->assertSame(401, $status);
        $this->assertFalse($decoded['status']);
        $this->assertSame('ledger failed', $decoded['message']);
    }
}
