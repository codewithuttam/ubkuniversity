<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../Support/BaseReportControllerTest.php';
require_once APPPATH . 'controllers/api/report/Activity.php';

final class ActivityTest extends BaseReportControllerTest
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeReportController(Activity::class);

        $this->assertInstanceOf(Activity::class, $controller);
        $this->assertNotNull($controller->CommonModel);
    }

    public function testIndexReturnsPaginatedActivityLog(): void
    {
        $GLOBALS['report_module_helper_results']['withpagination'] = [
            'Status' => 'Success',
            'data' => [['id' => 1, 'activity' => 'Login']],
            'page' => 2,
        ];

        [$decoded, , $status] = $this->invokeReport(Activity::class, 'index', [
            'get' => ['page' => 2, 'per_page' => 5, 'duration' => ['2026-06-01', '2026-06-30']],
        ]);

        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Login', $decoded['data'][0]['activity']);
        $this->assertSame(2, $decoded['page']);
    }

    public function testIndexRejectsInvalidMethod(): void
    {
        [$decoded, , $status] = $this->invokeReport(Activity::class, 'index', [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        $this->assertSame(400, $status);
        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testIndexReturnsJwtFailure(): void
    {
        [$decoded, , $status] = $this->invokeReport(Activity::class, 'index', [
            'jwtExceptionMessage' => 'invalid token',
        ]);

        $this->assertSame(401, $status);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('invalid token', $decoded['msg']);
    }
}
