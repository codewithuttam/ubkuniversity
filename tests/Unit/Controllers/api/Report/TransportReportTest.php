<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../Support/BaseReportControllerTest.php';
require_once APPPATH . 'controllers/api/report/TransportReport.php';

final class TransportReportTest extends BaseReportControllerTest
{
    public function testIndexReturnsTransportFeeReport(): void
    {
        [$decoded, , $status] = $this->invokeReport(TransportReport::class, 'index', [
            'jwtData' => ['role' => 'admin', 'ID' => 10, 'branchID' => 33],
            'get' => [
                'session_id' => 2026,
                'class' => 10,
                'section' => 2,
                'student_id' => 501,
                'duration' => ['2026-01-01', '2026-06-30'],
            ],
            'TransportModel' => [
                'studentDetailsByClassSection' => [[
                    'student_id' => 501,
                    'start_date' => '2026-02-01',
                    'rootCost' => 500,
                ]],
                'getStudentPaidTansportFees' => [['amount' => 100], ['amount' => 50]],
                'getStudentDueTansportFees' => [['amount' => 75]],
                'getStudentupcomingTansportFeess' => [['amount' => 125]],
            ],
            'CommonModel' => ['fetch_all_table_new' => [['end_date' => '2026-05']]],
        ]);

        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(150, $decoded['data'][0]['total_paid']);
        $this->assertSame(75, $decoded['data'][0]['total_due']);
        $this->assertSame(125, $decoded['data'][0]['total_upcoming_amount']);
    }

    public function testIndexSetsPaidToNullWhenNoTransportPaymentsExist(): void
    {
        [$decoded, , $status] = $this->invokeReport(TransportReport::class, 'index', [
            'get' => [
                'session_id' => 2026,
                'class' => 10,
                'section' => 2,
                'student_id' => 501,
                'duration' => ['2026-01-01', '2026-06-30'],
            ],
            'TransportModel' => [
                'studentDetailsByClassSection' => [[
                    'student_id' => 501,
                    'start_date' => '2026-02-01',
                    'rootCost' => 500,
                ]],
                'getStudentPaidTansportFees' => [],
                'getStudentDueTansportFees' => [],
                'getStudentupcomingTansportFeess' => [],
            ],
            'CommonModel' => ['fetch_all_table_new' => [['end_date' => '2026-05']]],
        ]);

        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertNull($decoded['data'][0]['paid']);
    }

    public function testIndexHandlesEmptyInvalidMethodAndException(): void
    {
        [$decoded, , $status] = $this->invokeReport(TransportReport::class, 'index', [
            'TransportModel' => ['studentDetailsByClassSection' => []],
            'CommonModel' => ['fetch_all_table_new' => [['end_date' => '2026-12']]],
            'get' => ['duration' => ['2026-01-01', '2026-12-31']],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame([], $decoded['data']);

        [$decoded, , $status] = $this->invokeReport(TransportReport::class, 'index', [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame(BAD_REQUEST, $decoded['message']);

        [$decoded, , $status] = $this->invokeReport(TransportReport::class, 'index', [
            'get' => ['duration' => ['2026-01-01', '2026-12-31']],
            'TransportModel_throws' => ['studentDetailsByClassSection' => 'transport failed'],
            'CommonModel' => ['fetch_all_table_new' => [['end_date' => '2026-12']]],
        ]);
        $this->assertSame(401, $status);
        $this->assertFalse($decoded['status']);
        $this->assertSame('transport failed', $decoded['message']);
    }
}
