<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseStudentAppTest.php';
require_once APPPATH . 'controllers/api/student/studentAPP/Noticeboard.php';

final class NoticeboardTest extends StudentAppControllerBase
{
    public function testConstructorLoadsNotificationModel(): void
    {
        $controller = $this->makeStudentController(Noticeboard::class, $this->baseOptions());

        $this->assertInstanceOf(Noticeboard::class, $controller);
        $this->assertNotNull($controller->NotificationModel);
    }

    public function testIndexRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Noticeboard::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'noticeboard invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testIndexReturnsPaginatedNotices(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeStudentController(Noticeboard::class, $this->baseOptions()), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'noticeboard success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);
        $this->assertSame(3, $decoded['pagination']['total_pages']);
        $this->assertSame(1, $decoded['pagination']['current_page']);
    }

    public function testIndexReturnsNoDataFoundForEmptyDataset(): void
    {
        $options = $this->baseOptions();
        unset($options['NotificationModel_sequence_getStudentnoticelist']);
        $options['NotificationModel']['getStudentnoticelist'] = 0;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Noticeboard::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'noticeboard empty');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testIndexRejectsInvalidPageNumber(): void
    {
        $options = $this->baseOptions();
        $options['get']['page'] = 9;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Noticeboard::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'noticeboard invalid page');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg']);
    }

    public function testIndexRejectsUnauthorizedRole(): void
    {
        $options = $this->baseOptions();
        $options['jwtData']['role'] = 'parent';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Noticeboard::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'noticeboard unauthorized');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('Unauthorized Access', $decoded['msg']);
    }

    public function testIndexReturnsJwtAndDatabaseExceptions(): void
    {
        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'student auth failed';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Noticeboard::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'noticeboard jwt');
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('student auth failed', $decoded['msg']);

        $options = $this->baseOptions();
        $options['NotificationModel_throws'] = ['getStudentnoticelist' => 'notice query failed'];
        [$output, $thrown] = $this->invokeController($this->makeStudentController(Noticeboard::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'noticeboard exception');
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('notice query failed', $decoded['msg']);
    }

    private function baseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer student-token'],
            'jwtData' => ['role' => 'student', 'ID' => 21, 'branchID' => 7, 'active_session' => 2025],
            'get' => ['page' => 1, 'per_page' => 10],
            'NotificationModel_sequence_getStudentnoticelist' => [
                25,
                [
                    ['id' => 1, 'title' => 'Exam schedule'],
                    ['id' => 2, 'title' => 'Holiday circular'],
                ],
            ],
        ];
    }
}
