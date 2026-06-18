<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseStudentAppTest.php';
require_once APPPATH . 'controllers/api/student/studentAPP/Notificationlist.php';

final class NotificationlistTest extends StudentAppControllerBase
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeStudentController(Notificationlist::class, $this->baseOptions());

        $this->assertInstanceOf(Notificationlist::class, $controller);
        $this->assertNotNull($controller->StudentModel);
        $this->assertNotNull($controller->NotificationModel);
    }

    public function testIndexRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Notificationlist::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'notification invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testIndexReturnsPaginatedNotifications(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeStudentController(Notificationlist::class, $this->baseOptions()), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'notification success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);
        $this->assertSame(3, $decoded['pagination']['total_pages']);
    }

    public function testIndexReturnsNoDataFound(): void
    {
        $options = $this->baseOptions();
        unset($options['NotificationModel_sequence_getstudentNotification']);
        $options['NotificationModel']['getstudentNotification'] = 0;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Notificationlist::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'notification empty');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testIndexRejectsInvalidPageNumber(): void
    {
        $options = $this->baseOptions();
        $options['get']['page'] = 9;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Notificationlist::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'notification invalid page');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg']);
    }

    public function testIndexRejectsUnauthorizedRole(): void
    {
        $options = $this->baseOptions();
        $options['jwtData']['role'] = 'parent';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Notificationlist::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'notification unauthorized');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('Try To unauthorized Access', $decoded['msg']);
    }

    public function testIndexSupportsMissingStudentAndBranchIds(): void
    {
        $capturedArgs = [];
        $options = $this->baseOptions();
        $options['jwtData']['ID'] = null;
        $options['jwtData']['branchID'] = null;
        $options['NotificationModel_callbacks']['getstudentNotification'] = static function ($branchID, $studentID, $offset = null, $perPage = null) use (&$capturedArgs) {
            $capturedArgs[] = [$branchID, $studentID, $offset, $perPage];
            if ($offset === null) {
                return 1;
            }

            return [['id' => 1, 'title' => 'General']];
        };

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Notificationlist::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'notification missing ids');

        $this->assertSame([null, null, null, null], $capturedArgs[0]);
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testIndexReturnsJwtAndDatabaseExceptions(): void
    {
        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'notification token failed';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Notificationlist::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'notification jwt');
        $this->assertSame('notification token failed', $decoded['message']);

        $options = $this->baseOptions();
        $options['NotificationModel_throws'] = ['getstudentNotification' => 'notification query failed'];
        [$output, $thrown] = $this->invokeController($this->makeStudentController(Notificationlist::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'notification exception');
        $this->assertSame('notification query failed', $decoded['message']);
    }

    public function testIndexReturnsNoDataWhenPagedFetchIsEmpty(): void
    {
        $options = $this->baseOptions();
        $options['NotificationModel_sequence_getstudentNotification'] = [25, false];

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Notificationlist::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'notification paged empty');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    private function baseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer student-token'],
            'jwtData' => ['role' => 'student', 'ID' => 21, 'branchID' => 7, 'active_session' => 2025],
            'get' => ['page' => 1, 'per_page' => 10],
            'NotificationModel_sequence_getstudentNotification' => [
                25,
                [
                    ['id' => 1, 'title' => 'Assignment alert'],
                    ['id' => 2, 'title' => 'Library reminder'],
                ],
            ],
        ];
    }
}
