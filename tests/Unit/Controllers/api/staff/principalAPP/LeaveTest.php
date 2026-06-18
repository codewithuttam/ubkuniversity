<?php
declare(strict_types=1);

require_once __DIR__ . '/BasePrincipalAppTest.php';
require_once APPPATH . 'controllers/api/staff/principalAPP/Leave.php';

final class LeaveTest extends PrincipalAppControllerBase
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makePrincipalController(Leave::class, $this->baseOptions());

        $this->assertInstanceOf(Leave::class, $controller);
        $this->assertNotNull($controller->DashboardModel);
        $this->assertNotNull($controller->NotificationModel);
        $this->assertNotNull($controller->HumanResourceModel);
        $this->assertNotNull($controller->CommonModel);
    }

    public function testLeaveRequestTableRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Leave::class, $options), 'leaverequestTable');
        $decoded = $this->assertJsonResponse($output, $thrown, 'leaverequestTable invalid method');

        $this->assertSame(400, $decoded['status']);
    }

    public function testLeaveRequestTableReturnsSuccessPayload(): void
    {
        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Leave::class, $this->baseOptions()), 'leaverequestTable');
        $decoded = $this->assertJsonResponse($output, $thrown, 'leaverequestTable success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);
        $this->assertSame(1, $decoded['pagination']['current_page']);
    }

    public function testLeaveRequestTableReturnsEmptyDatasetAndInvalidPage(): void
    {
        $options = $this->baseOptions();
        $options['CommonModel']['getTotalRows'] = 0;

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Leave::class, $options), 'leaverequestTable');
        $decoded = $this->assertJsonResponse($output, $thrown, 'leaverequestTable empty');
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);

        $options = $this->baseOptions();
        $options['get']['page'] = 6;
        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Leave::class, $options), 'leaverequestTable');
        $decoded = $this->assertJsonResponse($output, $thrown, 'leaverequestTable invalid page');
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg']);
    }

    public function testLeaveRequestTableReturnsNoDataForInvalidLeaveIdPageSliceAndUnauthorizedAccess(): void
    {
        $options = $this->baseOptions();
        $options['HumanResourceModel']['fetchleaverequesttables'] = false;

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Leave::class, $options), 'leaverequestTable');
        $decoded = $this->assertJsonResponse($output, $thrown, 'leaverequestTable page slice empty');
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);

        $options = $this->baseOptions();
        $options['jwtData'] = ['role' => 'teacher', 'ID' => 5, 'branchID' => 9, 'active_session' => 2025];
        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Leave::class, $options), 'leaverequestTable');
        $decoded = $this->assertJsonResponse($output, $thrown, 'leaverequestTable unauthorized');
        $this->assertSame('Try To unauthorized Access', $decoded['msg']);
    }

    public function testLeaveRequestTableReturnsJwtFailureResponse(): void
    {
        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'token failed';

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Leave::class, $options), 'leaverequestTable');
        $decoded = $this->assertJsonResponse($output, $thrown, 'leaverequestTable jwt failure');

        $this->assertSame(INVALID_TOKEN, $decoded['message']);
    }

    public function testApproveLeaveRequestRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Leave::class, $options), 'approveleaveRequest');
        $decoded = $this->assertJsonResponse($output, $thrown, 'approveleaveRequest invalid method');

        $this->assertSame(400, $decoded['status']);
    }

    public function testApproveLeaveRequestReturnsSuccessForApprovedStatusAndSendsNotification(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([
            'id' => 55,
            'staff_id' => 12,
            'status' => 'approved',
        ], JSON_THROW_ON_ERROR);

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Leave::class, $options), 'approveleaveRequest');
        $decoded = $this->assertJsonResponse($output, $thrown, 'approveleaveRequest approved');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('approved', $decoded['data'][0]['status']);
        $this->assertSame('Leave Approved', $GLOBALS['principal_notifications'][0]['title']);
    }

    public function testApproveLeaveRequestReturnsSuccessForRejectedStatusWithoutNotificationToken(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['NotificationModel']['pushNotificationByStaffIds'] = [];
        $options['rawInput'] = json_encode([
            'id' => 55,
            'staff_id' => 12,
            'status' => 'rejected',
        ], JSON_THROW_ON_ERROR);

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Leave::class, $options), 'approveleaveRequest');
        $decoded = $this->assertJsonResponse($output, $thrown, 'approveleaveRequest rejected');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame([], $GLOBALS['principal_notifications']);
    }

    public function testApproveLeaveRequestReturnsFailureUnauthorizedAndJwtFailure(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['CommonModel']['data_update'] = false;

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Leave::class, $options), 'approveleaveRequest');
        $decoded = $this->assertJsonResponse($output, $thrown, 'approveleaveRequest update failure');
        $this->assertSame(PLEASE_TRY_AGAIN, $decoded['msg']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtData'] = ['role' => 'teacher', 'ID' => 5, 'branchID' => 9, 'active_session' => 2025];
        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Leave::class, $options), 'approveleaveRequest');
        $decoded = $this->assertJsonResponse($output, $thrown, 'approveleaveRequest unauthorized');
        $this->assertSame('Try To unauthorized Access', $decoded['msg']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtExceptionMessage'] = 'jwt failed';
        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Leave::class, $options), 'approveleaveRequest');
        $decoded = $this->assertJsonResponse($output, $thrown, 'approveleaveRequest jwt failure');
        $this->assertSame('jwt failed', $decoded['message']);
    }

    private function baseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer principal-token'],
            'jwtData' => ['role' => 'principal', 'ID' => 21, 'branchID' => 9, 'active_session' => 2025],
            'get' => ['page' => 1, 'per_page' => 10],
            'rawInput' => json_encode([
                'id' => 55,
                'staff_id' => 12,
                'status' => 'approved',
            ], JSON_THROW_ON_ERROR),
            'CommonModel' => [
                'getTotalRows' => 12,
                'data_update' => true,
            ],
            'HumanResourceModel' => [
                'fetchleaverequesttables' => [
                    ['id' => 1, 'status' => 'pending'],
                    ['id' => 2, 'status' => 'approved'],
                ],
            ],
            'NotificationModel' => [
                'pushNotificationByStaffIds' => ['device-token-1'],
            ],
        ];
    }
}
