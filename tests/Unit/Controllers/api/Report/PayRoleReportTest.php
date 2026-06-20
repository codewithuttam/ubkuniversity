<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../Support/BaseReportControllerTest.php';
require_once APPPATH . 'controllers/api/report/PayRoleReport.php';

final class PayRoleReportTest extends BaseReportControllerTest
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeReportController(PayRoleReport::class);

        $this->assertInstanceOf(PayRoleReport::class, $controller);
        $this->assertNotNull($controller->PayrollModel);
    }

    public function testIndexReturnsPayrollReport(): void
    {
        [$decoded, , $status] = $this->invokeReport(PayRoleReport::class, 'index', [
            'get' => ['staff_id' => 7, 'duration' => ['2026-01-01', '2026-03-31']],
            'PayrollModel' => [
                'staffpayrollReportEmployee' => [['salary_month' => '2026-01', 'net_salary' => 12500]],
            ],
        ]);

        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('2026-01', $decoded['data'][0]['salary_month']);
    }

    public function testIndexReturnsEmptyDataset(): void
    {
        [$decoded, , $status] = $this->invokeReport(PayRoleReport::class, 'index', [
            'get' => ['staff_id' => 7, 'duration' => ['bad', 'month']],
            'PayrollModel' => ['staffpayrollReportEmployee' => []],
        ]);

        $this->assertSame(200, $status);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
    }

    public function testIndexHandlesInvalidMethodAndJwtFailure(): void
    {
        [$decoded, , $status] = $this->invokeReport(PayRoleReport::class, 'index', [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame(BAD_REQUEST, $decoded['message']);

        [$decoded, , $status] = $this->invokeReport(PayRoleReport::class, 'index', [
            'jwtExceptionMessage' => 'unauthorized',
        ]);
        $this->assertSame(401, $status);
        $this->assertFalse($decoded['status']);
        $this->assertSame('unauthorized', $decoded['message']);
    }
}
