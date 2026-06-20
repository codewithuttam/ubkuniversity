<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../Support/BaseReportControllerTest.php';
require_once APPPATH . 'controllers/api/report/AdmissionReports.php';

final class AdmissionReportsTest extends BaseReportControllerTest
{
    public function testIndexReturnsAdmissionReportAndEmptyState(): void
    {
        [$decoded, , $status] = $this->invokeReport(AdmissionReports::class, 'index', [
            'AdmissionReportModel' => ['AdmissionReports' => [['student_id' => 101], ['student_id' => 102]]],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(2, $decoded['grand_total']);

        [$decoded, , $status] = $this->invokeReport(AdmissionReports::class, 'index', [
            'AdmissionReportModel' => ['AdmissionReports' => []],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
    }

    public function testIndexUsesBranchIdForNonSchoolRoleAndHandlesException(): void
    {
        [$decoded, , $status] = $this->invokeReport(AdmissionReports::class, 'index', [
            'jwtData' => ['role' => 'admin', 'ID' => 10, 'branchID' => 77],
            'AdmissionReportModel_callbacks' => [
                'AdmissionReports' => static function ($branchID, $duration, $sessionId, $class, $section, $studentId) {
                    \PHPUnit\Framework\Assert::assertSame(77, $branchID);
                    \PHPUnit\Framework\Assert::assertNull($duration);
                    \PHPUnit\Framework\Assert::assertNull($sessionId);
                    \PHPUnit\Framework\Assert::assertNull($class);
                    \PHPUnit\Framework\Assert::assertNull($section);
                    \PHPUnit\Framework\Assert::assertNull($studentId);

                    return [['student_id' => 901]];
                },
            ],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(901, $decoded['data'][0]['student_id']);

        [$decoded, , $status] = $this->invokeReport(AdmissionReports::class, 'index', [
            'AdmissionReportModel_throws' => ['AdmissionReports' => 'admission index failed'],
        ]);
        $this->assertSame(401, $status);
        $this->assertFalse($decoded['status']);
        $this->assertSame('admission index failed', $decoded['message']);
    }

    public function testMedicalReportAndMonthlyCountReturnData(): void
    {
        [$decoded, , $status] = $this->invokeReport(AdmissionReports::class, 'medicalReport', [
            'AdmissionReportModel' => ['medicalReport' => [['student_id' => 301, 'condition' => 'Fit']]],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Fit', $decoded['data'][0]['condition']);

        [$decoded, , $status] = $this->invokeReport(AdmissionReports::class, 'MonthlyAdmissionCount', [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'AdmissionReportModel' => ['MonthlyAdmissionCount' => [['month' => '2026-06', 'count' => 5]]],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame('2026-06', $decoded[0]['month']);
    }

    public function testAdmissionReportsHandleInvalidMethodAndException(): void
    {
        [$decoded, , $status] = $this->invokeReport(AdmissionReports::class, 'index', [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame(BAD_REQUEST, $decoded['message']);

        [$decoded, , $status] = $this->invokeReport(AdmissionReports::class, 'medicalReport', [
            'AdmissionReportModel_throws' => ['medicalReport' => 'admission db failed'],
        ]);
        $this->assertSame(401, $status);
        $this->assertFalse($decoded['status']);
        $this->assertSame('admission db failed', $decoded['message']);
    }

    public function testMedicalReportCoversInvalidMethodEmptyStateAndNonSchoolRole(): void
    {
        [$decoded, , $status] = $this->invokeReport(AdmissionReports::class, 'medicalReport', [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame(BAD_REQUEST, $decoded['message']);

        [$decoded, , $status] = $this->invokeReport(AdmissionReports::class, 'medicalReport', [
            'jwtData' => ['role' => 'admin', 'ID' => 10, 'branchID' => 88],
            'AdmissionReportModel_callbacks' => [
                'medicalReport' => static function ($branchID) {
                    \PHPUnit\Framework\Assert::assertSame(88, $branchID);

                    return [];
                },
            ],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
    }

    public function testMonthlyAdmissionCountHandlesInvalidMethodExceptionAndNonSchoolRole(): void
    {
        [$decoded, , $status] = $this->invokeReport(AdmissionReports::class, 'MonthlyAdmissionCount', [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame(BAD_REQUEST, $decoded['message']);

        [$decoded, , $status] = $this->invokeReport(AdmissionReports::class, 'MonthlyAdmissionCount', [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'jwtData' => ['role' => 'admin', 'ID' => 10, 'branchID' => 66],
            'AdmissionReportModel_callbacks' => [
                'MonthlyAdmissionCount' => static function ($branchID) {
                    \PHPUnit\Framework\Assert::assertSame(66, $branchID);

                    return [['month' => '2026-07', 'count' => 7]];
                },
            ],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame('2026-07', $decoded[0]['month']);

        [$decoded, , $status] = $this->invokeReport(AdmissionReports::class, 'MonthlyAdmissionCount', [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'AdmissionReportModel_throws' => ['MonthlyAdmissionCount' => 'monthly count failed'],
        ]);
        $this->assertSame(401, $status);
        $this->assertFalse($decoded['status']);
        $this->assertSame('monthly count failed', $decoded['message']);
    }
}
