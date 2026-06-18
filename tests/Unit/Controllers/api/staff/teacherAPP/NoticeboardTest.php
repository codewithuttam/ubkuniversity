<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseTeacherAppTest.php';
require_once APPPATH . 'controllers/api/staff/teacherAPP/Noticeboard.php';

final class NoticeboardTest extends TeacherAppControllerBase
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeTeacherController(Noticeboard::class, $this->options());

        $this->assertInstanceOf(Noticeboard::class, $controller);
        $this->assertNotNull($controller->NotificationModel);
        $this->assertNotNull($controller->CommonModel);
    }

    public function testIndexRejectsInvalidRequestMethod(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(Noticeboard::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'noticeboard invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testIndexReturnsEmptyDatasetWhenNoNoticesExist(): void
    {
        $options = $this->options();
        $options['NotificationModel_callbacks']['getStaffnoticelist'] = static function (int $branchID, ?int $offset = null, ?int $perPage = null) {
            return $offset === null ? 0 : [];
        };

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(Noticeboard::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'noticeboard empty dataset');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testIndexReturnsInvalidPageMessage(): void
    {
        $options = $this->options();
        $options['get']['page'] = 9;

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(Noticeboard::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'noticeboard invalid page');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg']);
    }

    public function testIndexReturnsNoDataWhenPageSliceLookupFails(): void
    {
        $options = $this->options();
        $options['NotificationModel_callbacks']['getStaffnoticelist'] = static function (int $branchID, ?int $offset = null, ?int $perPage = null) {
            if ($offset === null) {
                return 11;
            }

            return false;
        };

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(Noticeboard::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'noticeboard page fetch failure');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testIndexReturnsPaginatedNoticeList(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeTeacherController(Noticeboard::class, $this->options()), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'noticeboard success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);
        $this->assertSame(1, $decoded['pagination']['current_page']);
        $this->assertSame(2, $decoded['pagination']['total_pages']);
        $this->assertSame(15, $decoded['pagination']['total_rows']);
    }

    public function testIndexReturnsJwtFailureResponse(): void
    {
        $options = $this->options();
        $options['jwtExceptionMessage'] = 'token expired';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(Noticeboard::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'noticeboard jwt failure');

        $this->assertFalse($decoded['status']);
        $this->assertSame('token expired', $decoded['message']);
    }

    public function testIndexReturnsDatabaseExceptionResponse(): void
    {
        $options = $this->options();
        $options['NotificationModel_throws'] = ['getStaffnoticelist' => 'query failed'];

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(Noticeboard::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'noticeboard exception');

        $this->assertFalse($decoded['status']);
        $this->assertSame('query failed', $decoded['message']);
    }

    private function options(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer teacher-token'],
            'jwtData' => ['role' => 'employee', 'ID' => 14, 'branchID' => 7, 'active_session' => 2025],
            'get' => ['page' => 1, 'per_page' => 10],
            'NotificationModel_callbacks' => [
                'getStaffnoticelist' => static function (int $branchID, ?int $offset = null, ?int $perPage = null) {
                    if ($offset === null) {
                        return 15;
                    }

                    return [
                        ['id' => 101, 'title' => 'First notice', 'fk_branchID' => $branchID],
                        ['id' => 102, 'title' => 'Second notice', 'fk_branchID' => $branchID],
                    ];
                },
            ],
        ];
    }
}
