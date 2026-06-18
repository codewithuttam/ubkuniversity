<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseTeacherAppTest.php';
require_once APPPATH . 'controllers/api/staff/teacherAPP/StaffLeave.php';

final class StaffLeaveTest extends TeacherAppControllerBase
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeTeacherController(StaffLeave::class, $this->baseOptions());

        $this->assertInstanceOf(StaffLeave::class, $controller);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->HumanResourceModel);
        $this->assertNotNull($controller->StaffModel);
    }

    public function testLeaveTypeDropdownRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StaffLeave::class, $options), 'leavetypeDropdown');
        $decoded = $this->assertJsonResponse($output, $thrown, 'leavetypeDropdown invalid method');

        $this->assertSame(400, $decoded['status']);
    }

    public function testLeaveTypeDropdownReturnsList(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StaffLeave::class, $this->baseOptions()), 'leavetypeDropdown');
        $decoded = $this->assertJsonResponse($output, $thrown, 'leavetypeDropdown success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);
        $this->assertSame('Casual Leave', $decoded['data'][0]['label']);
    }

    public function testLeaveTypeDropdownReturnsEmptyDataset(): void
    {
        $options = $this->baseOptions();
        $options['CommonModel']['commonDropdown'] = [];

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StaffLeave::class, $options), 'leavetypeDropdown');
        $decoded = $this->assertJsonResponse($output, $thrown, 'leavetypeDropdown empty');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testLeaveTypeDropdownReturnsJwtFailureResponse(): void
    {
        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'token expired';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StaffLeave::class, $options), 'leavetypeDropdown');
        $decoded = $this->assertJsonResponse($output, $thrown, 'leavetypeDropdown jwt');

        $this->assertFalse($decoded['status']);
        $this->assertSame('token expired', $decoded['message']);
    }

    public function testStaffLeaveTypeListRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StaffLeave::class, $options), 'staffleavetypelist');
        $decoded = $this->assertJsonResponse($output, $thrown, 'staffleavetypelist invalid method');

        $this->assertSame(400, $decoded['status']);
    }

    public function testStaffLeaveTypeListReturnsLeaveRequestData(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StaffLeave::class, $options), 'staffleavetypelist');
        $decoded = $this->assertJsonResponse($output, $thrown, 'staffleavetypelist success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(1, $decoded['data']);
        $this->assertSame('Casual Leave', $decoded['data'][0]['type']);
    }

    public function testStaffLeaveTypeListReturnsNoDataForInvalidLeaveId(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['StaffModel']['fetchleavetyperequest'] = [];

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StaffLeave::class, $options), 'staffleavetypelist');
        $decoded = $this->assertJsonResponse($output, $thrown, 'staffleavetypelist empty');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testStaffLeaveTypeListAllowsNullLeaveTypeInput(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['leave_type_id' => null], JSON_THROW_ON_ERROR);

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StaffLeave::class, $options), 'staffleavetypelist');
        $decoded = $this->assertJsonResponse($output, $thrown, 'staffleavetypelist null leave type');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(1, $decoded['data']);
    }

    public function testStaffLeaveTypeListReturnsJwtFailureResponse(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtExceptionMessage'] = 'invalid token';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StaffLeave::class, $options), 'staffleavetypelist');
        $decoded = $this->assertJsonResponse($output, $thrown, 'staffleavetypelist jwt');

        $this->assertSame('invalid token', $decoded['message']);
    }

    public function testApplyLeaveRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StaffLeave::class, $options), 'applyLeave');
        $decoded = $this->assertJsonResponse($output, $thrown, 'applyLeave invalid method');

        $this->assertSame(400, $decoded['status']);
    }

    public function testApplyLeaveValidatesRequiredFields(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([
            'leave_type' => '',
            'from_date' => '',
            'to_date' => '',
            'reason' => 'test',
            'file' => '',
        ], JSON_THROW_ON_ERROR);

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StaffLeave::class, $options), 'applyLeave');
        $decoded = $this->assertJsonResponse($output, $thrown, 'applyLeave required');

        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);
    }

    public function testApplyLeaveReturnsFailureWhenPrimaryInsertFails(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['CommonModel_callbacks']['data_insert'] = static function (string $table, array $data) {
            if ($table === 'staff_leave_request') {
                return false;
            }

            return 0;
        };

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StaffLeave::class, $options), 'applyLeave');
        $decoded = $this->assertJsonResponse($output, $thrown, 'applyLeave first insert failure');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(PLEASE_TRY_AGAIN, $decoded['msg']);
    }

    public function testApplyLeaveReturnsFailureWhenDetailInsertFails(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['CommonModel_callbacks']['data_insert'] = static function (string $table, array $data) {
            if ($table === 'staff_leave_request') {
                return 91;
            }

            return false;
        };

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StaffLeave::class, $options), 'applyLeave');
        $decoded = $this->assertJsonResponse($output, $thrown, 'applyLeave detail insert failure');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(PLEASE_TRY_AGAIN, $decoded['msg']);
    }

    public function testApplyLeaveReturnsSuccessPayload(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StaffLeave::class, $options), 'applyLeave');
        $decoded = $this->assertJsonResponse($output, $thrown, 'applyLeave success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(51, $decoded['data']);
        $this->assertSame('leave  added Successfully', $decoded['msg']);
    }

    public function testApplyLeaveReturnsJwtFailureResponse(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtExceptionMessage'] = 'token invalid';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StaffLeave::class, $options), 'applyLeave');
        $decoded = $this->assertJsonResponse($output, $thrown, 'applyLeave jwt');

        $this->assertSame('token invalid', $decoded['message']);
    }

    public function testLeaveTableRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StaffLeave::class, $options), 'leaveTable');
        $decoded = $this->assertJsonResponse($output, $thrown, 'leaveTable invalid method');

        $this->assertSame(400, $decoded['status']);
    }

    public function testLeaveTableReturnsNoDataForEmptyDataset(): void
    {
        $options = $this->baseOptions();
        $options['HumanResourceModel_callbacks']['fetchleaveapplytables'] = static function ($branchID, $staffID, $offset = null, $perPage = null) {
            return $offset === null ? 0 : [];
        };

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StaffLeave::class, $options), 'leaveTable');
        $decoded = $this->assertJsonResponse($output, $thrown, 'leaveTable empty');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testLeaveTableReturnsInvalidPageNumber(): void
    {
        $options = $this->baseOptions();
        $options['get']['page'] = 7;

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StaffLeave::class, $options), 'leaveTable');
        $decoded = $this->assertJsonResponse($output, $thrown, 'leaveTable invalid page');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg']);
    }

    public function testLeaveTableReturnsPaginatedLeaveList(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StaffLeave::class, $this->baseOptions()), 'leaveTable');
        $decoded = $this->assertJsonResponse($output, $thrown, 'leaveTable success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);
        $this->assertSame(1, $decoded['pagination']['current_page']);
    }

    public function testLeaveTableReturnsNoDataWhenPageSliceLookupFails(): void
    {
        $options = $this->baseOptions();
        $options['HumanResourceModel_callbacks']['fetchleaveapplytables'] = static function ($branchID, $staffID, $offset = null, $perPage = null) {
            if ($offset === null) {
                return 12;
            }

            return false;
        };

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StaffLeave::class, $options), 'leaveTable');
        $decoded = $this->assertJsonResponse($output, $thrown, 'leaveTable page fetch failure');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testLeaveTableReturnsInvalidTokenMessageOnJwtFailure(): void
    {
        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'bad token';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StaffLeave::class, $options), 'leaveTable');
        $decoded = $this->assertJsonResponse($output, $thrown, 'leaveTable jwt');

        $this->assertSame(INVALID_TOKEN, $decoded['message']);
    }

    private function baseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer teacher-token'],
            'jwtData' => ['role' => 'employee', 'ID' => 17, 'branchID' => 9, 'active_session' => 2025],
            'get' => ['page' => 1, 'per_page' => 10],
            'rawInput' => json_encode([
                'leave_type_id' => 2,
                'leave_type' => 2,
                'from_date' => '2026-06-10',
                'to_date' => '2026-06-12',
                'reason' => 'Medical leave',
                'file' => 'doctor-note.pdf',
            ], JSON_THROW_ON_ERROR),
            'CommonModel' => [
                'commonDropdown' => [
                    ['value' => 1, 'label' => 'Casual Leave'],
                    ['value' => 2, 'label' => 'Medical Leave'],
                ],
            ],
            'CommonModel_callbacks' => [
                'data_insert' => static function (string $table, array $data) {
                    if ($table === 'staff_leave_request') {
                        return 51;
                    }

                    if ($table === 'staff_leave_details') {
                        return 88;
                    }

                    return 0;
                },
            ],
            'StaffModel' => [
                'fetchleavetyperequest' => [
                    ['leave_type_id' => 2, 'type' => 'Casual Leave', 'remaining_leave' => 4],
                ],
            ],
            'HumanResourceModel_callbacks' => [
                'fetchleaveapplytables' => static function ($branchID, $staffID, $offset = null, $perPage = null) {
                    if ($offset === null) {
                        return 12;
                    }

                    return [
                        ['id' => 1001, 'status' => 'pending'],
                        ['id' => 1002, 'status' => 'approved'],
                    ];
                },
            ],
        ];
    }
}
