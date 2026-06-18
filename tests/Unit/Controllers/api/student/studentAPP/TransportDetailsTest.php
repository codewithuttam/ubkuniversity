<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseStudentAppTest.php';
require_once APPPATH . 'controllers/api/student/studentAPP/TransportDetails.php';

final class TransportDetailsTest extends StudentAppControllerBase
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeStudentController(TransportDetails::class, $this->baseOptions());

        $this->assertInstanceOf(TransportDetails::class, $controller);
        $this->assertNotNull($controller->StudentModel);
        $this->assertNotNull($controller->TransportModel);
        $this->assertNotNull($controller->CommonModel);
    }

    public function testIndexRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(TransportDetails::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'transport index invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testIndexReturnsTransportSummary(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeStudentController(TransportDetails::class, $this->baseOptions()), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'transport index success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(150.5, $decoded['data'][0]['total_paid']);
        $this->assertSame(125.75, $decoded['data'][0]['total_due']);
        $this->assertSame(220.25, $decoded['data'][0]['total_upcoming_amount']);
        $this->assertCount(2, $decoded['data'][0]['paid']);
    }

    public function testIndexReturnsSuccessForEmptyStudentDataset(): void
    {
        $options = $this->baseOptions();
        $options['TransportModel']['studentDetailsByClassSection'] = [];

        [$output, $thrown] = $this->invokeController($this->makeStudentController(TransportDetails::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'transport index empty');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
    }

    public function testIndexRejectsUnauthorizedRole(): void
    {
        $options = $this->baseOptions();
        $options['jwtData']['role'] = 'parent';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(TransportDetails::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'transport index unauthorized');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('Try To unauthorized Access', $decoded['msg']);
    }

    public function testIndexSupportsMissingIdsAndSessionParameter(): void
    {
        $capturedArgs = [];
        $options = $this->baseOptions();
        $options['jwtData']['ID'] = null;
        $options['jwtData']['branchID'] = null;
        unset($options['get']['session_id']);
        $options['CommonModel_callbacks']['fetch_all_table_new'] = static function (string $table, array $where): array {
            return [['start_date' => '2026-01-01', 'end_date' => '2026-12-31']];
        };
        $options['TransportModel_callbacks']['studentDetailsByClassSection'] = static function ($class, $section, $studentId, $branchId, $sessionId) use (&$capturedArgs): array {
            $capturedArgs = [$studentId, $branchId, $sessionId];
            return [];
        };

        [$output, $thrown] = $this->invokeController($this->makeStudentController(TransportDetails::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'transport index missing ids');

        $this->assertSame([null, null, null], $capturedArgs);
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testIndexReturnsJwtAndDatabaseExceptions(): void
    {
        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'transport token failed';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(TransportDetails::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'transport index jwt');
        $this->assertSame('transport token failed', $decoded['message']);

        $options = $this->baseOptions();
        $options['TransportModel_throws'] = ['studentDetailsByClassSection' => 'transport query failed'];
        [$output, $thrown] = $this->invokeController($this->makeStudentController(TransportDetails::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'transport index exception');
        $this->assertSame('transport query failed', $decoded['message']);
    }

    public function testIndexHandlesNoPaidFeesBranch(): void
    {
        $options = $this->baseOptions();
        $options['TransportModel']['getStudentPaidTansportFees'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(TransportDetails::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'transport index no paid fees');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame([], $decoded['data'][0]['paid']);
    }

    public function testStudentRouteDetailsRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(TransportDetails::class, $options), 'studentRoutedetails');
        $decoded = $this->assertJsonResponse($output, $thrown, 'route invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testStudentRouteDetailsReturnsRouteData(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeStudentController(TransportDetails::class, $this->baseOptions()), 'studentRoutedetails');
        $decoded = $this->assertJsonResponse($output, $thrown, 'route success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(1, $decoded['data']);
    }

    public function testStudentRouteDetailsReturnsNoDataFound(): void
    {
        $options = $this->baseOptions();
        $options['TransportModel']['getStudentrouteDetails'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(TransportDetails::class, $options), 'studentRoutedetails');
        $decoded = $this->assertJsonResponse($output, $thrown, 'route empty');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testStudentRouteDetailsRejectsUnauthorizedRole(): void
    {
        $options = $this->baseOptions();
        $options['jwtData']['role'] = 'teacher';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(TransportDetails::class, $options), 'studentRoutedetails');
        $decoded = $this->assertJsonResponse($output, $thrown, 'route unauthorized');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('Try To unauthorized Access', $decoded['msg']);
    }

    public function testStudentRouteDetailsReturnsJwtAndDatabaseExceptions(): void
    {
        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'route token failed';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(TransportDetails::class, $options), 'studentRoutedetails');
        $decoded = $this->assertJsonResponse($output, $thrown, 'route jwt');
        $this->assertSame('route token failed', $decoded['message']);

        $options = $this->baseOptions();
        $options['TransportModel_throws'] = ['getStudentrouteDetails' => 'route query failed'];
        [$output, $thrown] = $this->invokeController($this->makeStudentController(TransportDetails::class, $options), 'studentRoutedetails');
        $decoded = $this->assertJsonResponse($output, $thrown, 'route exception');
        $this->assertSame('route query failed', $decoded['message']);
    }

    private function baseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer student-token'],
            'jwtData' => ['role' => 'student', 'ID' => 21, 'branchID' => 7, 'active_session' => 2025],
            'get' => ['session_id' => 2025],
            'CommonModel' => [
                'fetch_all_table_new' => [[
                    'start_date' => '2026-01-01',
                    'end_date' => '2026-12-31',
                ]],
            ],
            'TransportModel' => [
                'studentDetailsByClassSection' => [[
                    'start_date' => '2026-02-01',
                    'rootCost' => 500.50,
                ]],
                'getStudentPaidTansportFees' => [
                    ['amount' => 100.25],
                    ['amount' => 50.25],
                ],
                'getStudentDueTansportFees' => [
                    ['amount' => 75.25],
                    ['amount' => 50.50],
                ],
                'getStudentupcomingTansportFeess' => [
                    ['amount' => 120.25],
                    ['amount' => 100.00],
                ],
                'getStudentrouteDetails' => [
                    ['route' => 'North Route', 'vehicle' => 'Bus 1'],
                ],
            ],
        ];
    }
}
