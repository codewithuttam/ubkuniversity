<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseStaffControllerTest.php';
require_once APPPATH . 'controllers/api/staff/Attendence.php';

final class AttendenceTest extends StaffControllerBase
{
    public static function invalidMethodProvider(): array
    {
        return [
            ['getStaffDropDownByRoleId', 'POST'],
            ['stafflistforAttendenceForMultipleShift', 'POST'],
            ['stafflistforAttendence', 'POST'],
            ['addattendencetoStaffbyBranch', 'GET'],
            ['addattendencetoStaffbyBranchForMultiShift', 'GET'],
            ['addstaffAttendenceforTopic', 'GET'],
            ['dailyAttendanceMultipleShift', 'POST'],
            ['dailyAttendance', 'POST'],
            ['staffMenualAttendance', 'GET'],
        ];
    }

    /**
     * @dataProvider invalidMethodProvider
     */
    public function testInvalidRequestMethods(string $method, string $requestMethod): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = $requestMethod;

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), $method);
        $decoded = $this->assertJsonResponse($output, $thrown, $method . ' invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeStaffController(Attendence::class, $this->baseOptions());

        $this->assertInstanceOf(Attendence::class, $controller);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->AttendaceModel);
        $this->assertNotNull($controller->StaffModel);
    }

    public function testGetStaffDropDownByRoleIdReturnsValidDropdown(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'getStaffDropDownByRoleId');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getStaffDropDownByRoleId success');

        $this->assertCount(2, $decoded);
        $this->assertSame('Staff One', $decoded[0]['label']);
    }

    public function testGetStaffDropDownByRoleIdReturnsEmptyForInvalidRoleAndNoStaff(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['StaffModel']['getDropdownByRole'] = [];

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'getStaffDropDownByRoleId');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getStaffDropDownByRoleId empty');

        $this->assertSame([], $decoded);
    }

    public function testGetStaffDropDownByRoleIdUsesTokenBranchForBranchMismatchChecks(): void
    {
        $capturedWhere = null;
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtData'] = ['role' => 'school', 'ID' => 15, 'branchID' => 99, 'active_session' => 2025];
        $options['StaffModel_callbacks']['getDropdownByRole'] = static function (array $where) use (&$capturedWhere): array {
            $capturedWhere = $where;

            return [];
        };

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'getStaffDropDownByRoleId');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getStaffDropDownByRoleId branch mismatch');

        $this->assertSame([], $decoded);
        $this->assertSame(99, $capturedWhere['fk_branchID']);
        $this->assertSame(3, $capturedWhere['fk_roleid']);
    }

    public function testGetStaffDropDownByRoleIdReturnsJwtFailureAndDatabaseException(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtExceptionMessage'] = 'invalid auth';

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'getStaffDropDownByRoleId');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getStaffDropDownByRoleId jwt failure');
        $this->assertSame('invalid auth', $decoded['message']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['StaffModel_throws'] = ['getDropdownByRole' => 'db failure'];
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'getStaffDropDownByRoleId');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getStaffDropDownByRoleId db exception');
        $this->assertSame('db failure', $decoded['message']);
    }

    public function testStaffListForAttendenceForMultipleShiftReturnsRecords(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'stafflistforAttendenceForMultipleShift');
        $decoded = $this->assertJsonResponse($output, $thrown, 'stafflistforAttendenceForMultipleShift success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertNotEmpty($decoded['data']['staff']);
        $this->assertSame('holiday-info', $decoded['data']['holiday']['name']);
    }

    public function testStaffListForAttendenceForMultipleShiftSupportsMultipleShiftPayload(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['AttendaceModel']['searchStaffAttendencebyRoleForMultiShift'] = [
            ['staff_id' => 11, 'shift_id' => 1],
            ['staff_id' => 11, 'shift_id' => 2],
        ];

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'stafflistforAttendenceForMultipleShift');
        $decoded = $this->assertJsonResponse($output, $thrown, 'stafflistforAttendenceForMultipleShift multi shift');

        $this->assertCount(2, $decoded['data']['staff']);
    }

    public function testStaffListForAttendenceForMultipleShiftReturnsNoRecordsForInvalidRequestOrInvalidShift(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['AttendaceModel']['searchStaffAttendencebyRoleForMultiShift'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'stafflistforAttendenceForMultipleShift');
        $decoded = $this->assertJsonResponse($output, $thrown, 'stafflistforAttendenceForMultipleShift no records');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testStaffListForAttendenceForMultipleShiftReturnsJwtFailure(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtExceptionMessage'] = 'token failed';

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'stafflistforAttendenceForMultipleShift');
        $decoded = $this->assertJsonResponse($output, $thrown, 'stafflistforAttendenceForMultipleShift jwt');

        $this->assertSame(INVALID_TOKEN, $decoded['message']);
    }

    public function testStaffListForAttendenceReturnsRecords(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'stafflistforAttendence');
        $decoded = $this->assertJsonResponse($output, $thrown, 'stafflistforAttendence success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertNotEmpty($decoded['data']['staff']);
        $this->assertSame('holiday-info', $decoded['data']['holiday']['name']);
    }

    public function testStaffListForAttendenceReturnsNoRecordsForInvalidDateOrShift(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['AttendaceModel']['searchStaffAttendencebyRole'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'stafflistforAttendence');
        $decoded = $this->assertJsonResponse($output, $thrown, 'stafflistforAttendence no records');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testStaffListForAttendenceReturnsJwtFailureAndDatabaseException(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtExceptionMessage'] = 'jwt expired';

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'stafflistforAttendence');
        $decoded = $this->assertJsonResponse($output, $thrown, 'stafflistforAttendence jwt');
        $this->assertSame(INVALID_TOKEN, $decoded['message']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['AttendaceModel_throws'] = ['searchStaffAttendencebyRole' => 'query error'];
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'stafflistforAttendence');
        $decoded = $this->assertJsonResponse($output, $thrown, 'stafflistforAttendence exception');
        $this->assertSame(INVALID_TOKEN, $decoded['message']);
    }

    public function testAddAttendenceToStaffByBranchSavesAttendanceForSchool(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'addattendencetoStaffbyBranch');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addattendencetoStaffbyBranch school success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Staff attendence added', $decoded['msg']);
    }

    public function testAddAttendenceToStaffByBranchSavesAttendanceForStaffUser(): void
    {
        $capturedData = [];
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtData'] = ['role' => 'employee', 'ID' => 77, 'branchID' => 8, 'active_session' => 2025];
        $options['AttendaceModel_callbacks']['staffAttendenceStatusupdate'] = static function (array $data, int $branchID) use (&$capturedData): bool {
            $capturedData[] = [$data, $branchID];
            return true;
        };

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'addattendencetoStaffbyBranch');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addattendencetoStaffbyBranch employee success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('by staff', $capturedData[0][0]['remark']);
        $this->assertSame(8, $capturedData[0][1]);
    }

    public function testAddAttendenceToStaffByBranchReturnsFailureForDuplicateInvalidStaffOrEmptyPayload(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['AttendaceModel']['staffAttendenceStatusupdate'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'addattendencetoStaffbyBranch');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addattendencetoStaffbyBranch duplicate');
        $this->assertSame('Failed', $decoded['Status']);

        $options['rawInput'] = json_encode([], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'addattendencetoStaffbyBranch');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addattendencetoStaffbyBranch empty payload');
        $this->assertSame('Failed', $decoded['Status']);
    }

    public function testAddAttendenceToStaffByBranchReturnsJwtFailureAndDatabaseException(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtExceptionMessage'] = 'unauthorized';

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'addattendencetoStaffbyBranch');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addattendencetoStaffbyBranch jwt');
        $this->assertSame('unauthorized', $decoded['message']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['AttendaceModel_throws'] = ['staffAttendenceStatusupdate' => 'db exception'];
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'addattendencetoStaffbyBranch');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addattendencetoStaffbyBranch exception');
        $this->assertSame('db exception', $decoded['message']);
    }

    public function testAddAttendenceToStaffByBranchForMultiShiftSavesAttendance(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'addattendencetoStaffbyBranchForMultiShift');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addattendencetoStaffbyBranchForMultiShift success');

        $this->assertSame('Success', $decoded['Status']);
    }

    public function testAddAttendenceToStaffByBranchForMultiShiftSupportsEmployeeBranch(): void
    {
        $capturedData = [];
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtData'] = ['role' => 'employee', 'ID' => 77, 'branchID' => 8, 'active_session' => 2025];
        $options['AttendaceModel_callbacks']['staffAttendenceStatusupdateForMultiShift'] = static function (array $data, int $branchID) use (&$capturedData): bool {
            $capturedData[] = [$data, $branchID];
            return true;
        };

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'addattendencetoStaffbyBranchForMultiShift');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addattendencetoStaffbyBranchForMultiShift employee success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('by staff', $capturedData[0][0]['remark']);
    }

    public function testAddAttendenceToStaffByBranchForMultiShiftReturnsFailureForDuplicateOrInvalidShift(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['AttendaceModel']['staffAttendenceStatusupdateForMultiShift'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'addattendencetoStaffbyBranchForMultiShift');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addattendencetoStaffbyBranchForMultiShift duplicate');
        $this->assertSame('Failed', $decoded['Status']);

        $options['rawInput'] = json_encode([], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'addattendencetoStaffbyBranchForMultiShift');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addattendencetoStaffbyBranchForMultiShift empty payload');
        $this->assertSame('Failed', $decoded['Status']);
    }

    public function testAddAttendenceToStaffByBranchForMultiShiftReturnsJwtFailureAndDatabaseException(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtExceptionMessage'] = 'token missing';

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'addattendencetoStaffbyBranchForMultiShift');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addattendencetoStaffbyBranchForMultiShift jwt');
        $this->assertSame('token missing', $decoded['message']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['AttendaceModel_throws'] = ['staffAttendenceStatusupdateForMultiShift' => 'write failed'];
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'addattendencetoStaffbyBranchForMultiShift');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addattendencetoStaffbyBranchForMultiShift exception');
        $this->assertSame('write failed', $decoded['message']);
    }

    public function testAddStaffAttendenceForTopicSavesTopicAttendance(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([
            'topic_timetable_id' => 101,
            'staff_id' => 11,
            'date' => '2026-06-18',
            'attendence_type_id' => 1,
            'in_time' => '09:05',
            'out_time' => '17:00',
            'status' => 'active',
        ], JSON_THROW_ON_ERROR);

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'addstaffAttendenceforTopic');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addstaffAttendenceforTopic success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Student attendence added', $decoded['msg']);
    }

    public function testAddStaffAttendenceForTopicSupportsPostFallback(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([], JSON_THROW_ON_ERROR);
        $options['post'] = [
            'topic_timetable_id' => 101,
            'staff_id' => 11,
            'date' => '2026-06-18',
            'attendence_type_id' => 1,
            'in_time' => '09:05',
            'out_time' => '17:00',
            'status' => 'active',
        ];

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'addstaffAttendenceforTopic');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addstaffAttendenceforTopic post fallback');

        $this->assertSame('Success', $decoded['Status']);
    }

    public function testAddStaffAttendenceForTopicSupportsEmployeeBranch(): void
    {
        $capturedBranchId = null;
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtData'] = ['role' => 'employee', 'ID' => 22, 'branchID' => 8, 'active_session' => 2025];
        $options['rawInput'] = json_encode([
            'topic_timetable_id' => 101,
            'staff_id' => 11,
            'date' => '2026-06-18',
            'attendence_type_id' => 1,
            'in_time' => '09:05',
            'out_time' => '17:00',
            'status' => 'active',
        ], JSON_THROW_ON_ERROR);
        $options['AttendaceModel_callbacks']['addAttendenceforTopic'] = static function (array $data, int $branchID, string $status) use (&$capturedBranchId): bool {
            $capturedBranchId = $branchID;
            return true;
        };

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'addstaffAttendenceforTopic');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addstaffAttendenceforTopic employee branch');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(8, $capturedBranchId);
    }

    public function testAddStaffAttendenceForTopicReturnsMissingFieldAndDuplicateFailure(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([], JSON_THROW_ON_ERROR);
        $options['post'] = [];

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'addstaffAttendenceforTopic');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addstaffAttendenceforTopic empty payload');
        $this->assertSame('Please enter all required field', $decoded['msg']);

        $options['rawInput'] = json_encode([
            'topic_timetable_id' => 999,
            'staff_id' => 11,
            'date' => '2026-06-18',
            'attendence_type_id' => 1,
            'in_time' => '09:05',
            'out_time' => '17:00',
            'status' => 'active',
        ], JSON_THROW_ON_ERROR);
        $options['AttendaceModel']['addAttendenceforTopic'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'addstaffAttendenceforTopic');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addstaffAttendenceforTopic duplicate');
        $this->assertSame('Failed', $decoded['Status']);
    }

    public function testAddStaffAttendenceForTopicReturnsJwtFailureAndDatabaseException(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtExceptionMessage'] = 'invalid token';

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'addstaffAttendenceforTopic');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addstaffAttendenceforTopic jwt');
        $this->assertSame('invalid token', $decoded['message']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['AttendaceModel_throws'] = ['addAttendenceforTopic' => 'topic db failure'];
        $options['rawInput'] = json_encode([
            'topic_timetable_id' => 101,
            'staff_id' => 11,
            'date' => '2026-06-18',
            'attendence_type_id' => 1,
            'in_time' => '09:05',
            'out_time' => '17:00',
            'status' => 'active',
        ], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'addstaffAttendenceforTopic');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addstaffAttendenceforTopic exception');
        $this->assertSame('topic db failure', $decoded['message']);
    }

    public function testDailyAttendanceMultipleShiftReturnsHolidaySummary(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $GLOBALS['staff_helper_results']['checkHolidays'] = ['name' => 'Summer Break'];

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'dailyAttendanceMultipleShift');
        $decoded = $this->assertJsonResponse($output, $thrown, 'dailyAttendanceMultipleShift holiday');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertTrue($decoded['holiday']['isholidays']);
        $this->assertSame('Summer Break', $decoded['holiday']['holidays']['name']);
    }

    public function testDailyAttendanceMultipleShiftReturnsReportForMultipleShifts(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $GLOBALS['staff_helper_results']['weekdaysoff'] = 'Sunday';
        $GLOBALS['staff_helper_results']['get_timeDiffrence'] = ['badge' => '00:15'];

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'dailyAttendanceMultipleShift');
        $decoded = $this->assertJsonResponse($output, $thrown, 'dailyAttendanceMultipleShift report');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Sunday', $decoded['holiday']['weekdaysoff']);
        $this->assertSame('late', $decoded['data'][0]['attendance_data'][1]['attendance_status']);
        $this->assertCount(2, $decoded['shifts']);
    }

    public function testDailyAttendanceMultipleShiftSupportsEmployeeRoleAndGoodStatus(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtData'] = ['role' => 'employee', 'ID' => 22, 'branchID' => 8, 'active_session' => 2025];
        $GLOBALS['staff_helper_results']['get_timeDiffrence'] = ['badge' => 'Good'];

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'dailyAttendanceMultipleShift');
        $decoded = $this->assertJsonResponse($output, $thrown, 'dailyAttendanceMultipleShift employee good');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Good', $decoded['data'][0]['attendance_data'][1]['attendance_status']);
    }

    public function testDailyAttendanceMultipleShiftHandlesEmptyCheckinAndAbsentAttendance(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['AttendaceModel_callbacks']['staffAttendanceMultipleShift'] = static function ($branchID, $attendanceDate, $staffID) {
            if ($staffID === 11) {
                return [[
                    'staff_attendance_type_id' => 1,
                    'intime' => '',
                    'outtime' => '',
                    'shift_start_to' => '09:00',
                    'start_time' => '09:00',
                    'office_shift_id' => 1,
                    'shift_name' => 'Morning',
                ]];
            }

            return [[
                'staff_attendance_type_id' => 2,
                'intime' => '',
                'outtime' => '',
                'shift_start_to' => '09:00',
                'start_time' => '09:00',
                'office_shift_id' => 2,
                'shift_name' => 'Evening',
            ]];
        };

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'dailyAttendanceMultipleShift');
        $decoded = $this->assertJsonResponse($output, $thrown, 'dailyAttendanceMultipleShift empty checkin absent');

        $this->assertSame('Good', $decoded['data'][0]['attendance_data'][1]['attendance_status']);
        $this->assertSame('Absent', $decoded['data'][1]['attendance_data'][2]['attendance']);
    }

    public function testDailyAttendanceMultipleShiftReturnsLeaveAndEmptyReportCases(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['AttendaceModel_callbacks']['staffAttendanceMultipleShift'] = static function ($branchID, $date, $staffID) {
            return false;
        };
        $GLOBALS['staff_helper_results']['checkEmployeeLeave'] = ['status' => 'approved'];

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'dailyAttendanceMultipleShift');
        $decoded = $this->assertJsonResponse($output, $thrown, 'dailyAttendanceMultipleShift leave');
        $this->assertSame('true', $decoded['data'][0]['leavestatus']);

        $options['StaffModel']['stafflistattendance'] = [];
        $GLOBALS['staff_helper_results']['checkEmployeeLeave'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'dailyAttendanceMultipleShift');
        $decoded = $this->assertJsonResponse($output, $thrown, 'dailyAttendanceMultipleShift empty');
        $this->assertSame([], $decoded['data']);
    }

    public function testDailyAttendanceMultipleShiftReturnsJwtFailureAndInvalidBranch(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtExceptionMessage'] = 'unauthorized';

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'dailyAttendanceMultipleShift');
        $decoded = $this->assertJsonResponse($output, $thrown, 'dailyAttendanceMultipleShift jwt');
        $this->assertSame('unauthorized', $decoded['message']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['StaffModel_throws'] = ['stafflistattendance' => 'invalid branch'];
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'dailyAttendanceMultipleShift');
        $decoded = $this->assertJsonResponse($output, $thrown, 'dailyAttendanceMultipleShift invalid branch');
        $this->assertSame('invalid branch', $decoded['message']);
    }

    public function testDailyAttendanceReturnsHolidaySummary(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $GLOBALS['staff_helper_results']['checkHolidays'] = ['name' => 'Festival'];

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'dailyAttendance');
        $decoded = $this->assertJsonResponse($output, $thrown, 'dailyAttendance holiday');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('true', $decoded['holiday']['isholidays']);
    }

    public function testDailyAttendanceReturnsAttendanceReport(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $GLOBALS['staff_helper_results']['weekdaysoff'] = 'Sunday';
        $GLOBALS['staff_helper_results']['get_timeDiffrence'] = ['badge' => '00:10'];

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'dailyAttendance');
        $decoded = $this->assertJsonResponse($output, $thrown, 'dailyAttendance report');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('late', $decoded['data'][0]['attendance_status']);
        $this->assertSame('Sunday', $decoded['holiday']['weekdaysoff']);
    }

    public function testDailyAttendanceSupportsEmployeeRoleAndGoodStatus(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtData'] = ['role' => 'employee', 'ID' => 22, 'branchID' => 8, 'active_session' => 2025];
        $GLOBALS['staff_helper_results']['get_timeDiffrence'] = ['badge' => 'Good'];

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'dailyAttendance');
        $decoded = $this->assertJsonResponse($output, $thrown, 'dailyAttendance employee good');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Good', $decoded['data'][0]['attendance_status']);
    }

    public function testDailyAttendanceHandlesEmptyCheckinAndAbsentAttendance(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['AttendaceModel_callbacks']['staffAttendence'] = static function ($branchID, $attendanceDate, $staffID) {
            if ($staffID === 11) {
                return [[
                    'staff_attendance_type_id' => 1,
                    'intime' => '',
                    'outtime' => '',
                ]];
            }

            return [[
                'staff_attendance_type_id' => 2,
                'intime' => '',
                'outtime' => '',
            ]];
        };

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'dailyAttendance');
        $decoded = $this->assertJsonResponse($output, $thrown, 'dailyAttendance empty checkin absent');

        $this->assertSame('Good', $decoded['data'][0]['attendance_status']);
        $this->assertSame('Absent', $decoded['data'][1]['attendance']);
    }

    public function testDailyAttendanceReturnsLeaveAndEmptyCases(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['AttendaceModel_callbacks']['staffAttendence'] = static function ($branchID, $date, $staffID) {
            return false;
        };
        $GLOBALS['staff_helper_results']['checkEmployeeLeave'] = ['status' => 'approved'];

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'dailyAttendance');
        $decoded = $this->assertJsonResponse($output, $thrown, 'dailyAttendance leave');
        $this->assertSame('true', $decoded['data'][0]['leavestatus']);

        $options['StaffModel']['stafflistattendance'] = [];
        $GLOBALS['staff_helper_results']['checkEmployeeLeave'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'dailyAttendance');
        $decoded = $this->assertJsonResponse($output, $thrown, 'dailyAttendance empty');
        $this->assertSame([], $decoded['data']);
    }

    public function testDailyAttendanceReturnsJwtFailureAndInvalidBranch(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtExceptionMessage'] = 'token expired';

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'dailyAttendance');
        $decoded = $this->assertJsonResponse($output, $thrown, 'dailyAttendance jwt');
        $this->assertSame('token expired', $decoded['message']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['StaffModel_throws'] = ['getInoutsetting' => 'invalid branch id'];
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'dailyAttendance');
        $decoded = $this->assertJsonResponse($output, $thrown, 'dailyAttendance invalid branch');
        $this->assertSame('invalid branch id', $decoded['message']);
    }

    public function testStaffMenualAttendanceSavesManualAttendanceForEmployee(): void
    {
        $captured = null;
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtData'] = ['role' => 'employee', 'ID' => 22, 'branchID' => 8, 'active_session' => 2025];
        $options['AttendaceModel_callbacks']['staffMenualAttendance'] = static function (array $attendanceData) use (&$captured): bool {
            $captured = $attendanceData;
            return true;
        };

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'staffMenualAttendance');
        $decoded = $this->assertJsonResponse($output, $thrown, 'staffMenualAttendance employee success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(8, $captured['fk_branchID']);
    }

    public function testStaffMenualAttendanceSupportsSchoolAndPostFallback(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([], JSON_THROW_ON_ERROR);
        $options['post'] = [
            'staffID' => 12,
            'shift_id' => 2,
            'attendance_date' => '2026-06-18',
            'intime' => '09:00',
            'outime' => '17:00',
        ];

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'staffMenualAttendance');
        $decoded = $this->assertJsonResponse($output, $thrown, 'staffMenualAttendance school success');

        $this->assertSame('Success', $decoded['Status']);
    }

    public function testStaffMenualAttendanceReturnsDuplicateFailureAndJwtFailure(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['AttendaceModel']['staffMenualAttendance'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'staffMenualAttendance');
        $decoded = $this->assertJsonResponse($output, $thrown, 'staffMenualAttendance duplicate');
        $this->assertSame('Failed', $decoded['Status']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtExceptionMessage'] = 'unauthorized';
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Attendence::class, $options), 'staffMenualAttendance');
        $decoded = $this->assertJsonResponse($output, $thrown, 'staffMenualAttendance jwt');
        $this->assertSame('unauthorized', $decoded['message']);
    }

    private function baseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer staff-token'],
            'jwtData' => ['role' => 'school', 'ID' => 5, 'branchID' => 5, 'active_session' => 2025],
            'get' => [
                'role_id' => 3,
                'role' => 3,
                'date' => '2026-06-18',
                'shift_id' => 1,
                'attendance_date' => '2026-06-18',
            ],
            'post' => [
                'staffID' => 11,
                'shift_id' => 1,
                'attendance_date' => '2026-06-18',
                'intime' => '09:00',
                'outime' => '17:00',
                'topic_timetable_id' => 101,
                'staff_id' => 11,
                'date' => '2026-06-18',
                'attendence_type_id' => 1,
                'in_time' => '09:05',
                'out_time' => '17:00',
                'status' => 'active',
            ],
            'rawInput' => json_encode([
                [
                    'staff_id' => 11,
                    'date' => '2026-06-18',
                    'attendence_type_id' => 1,
                    'in_time' => '09:05',
                    'out_time' => '17:00',
                    'shift_id' => 1,
                ],
                [
                    'staff_id' => 12,
                    'date' => '2026-06-18',
                    'attendence_type_id' => 1,
                    'in_time' => '09:10',
                    'out_time' => '17:05',
                    'shift_id' => 2,
                ],
            ], JSON_THROW_ON_ERROR),
            'StaffModel' => [
                'getDropdownByRole' => [
                    ['value' => 11, 'label' => 'Staff One'],
                    ['value' => 12, 'label' => 'Staff Two'],
                ],
                'stafflistattendance' => [
                    ['id' => 11, 'name' => 'Staff One'],
                    ['id' => 12, 'name' => 'Staff Two'],
                ],
                'getInoutsetting' => [
                    ['in_to' => '09:00'],
                ],
            ],
            'AttendaceModel' => [
                'getTotalRowsofstaff' => 2,
                'searchStaffAttendencebyRoleForMultiShift' => [
                    ['staff_id' => 11, 'shift_id' => 1, 'name' => 'Staff One'],
                ],
                'holidayForErp' => ['name' => 'holiday-info'],
                'searchStaffAttendencebyRole' => [
                    ['staff_id' => 11, 'name' => 'Staff One'],
                ],
                'staffAttendenceStatusupdate' => true,
                'staffAttendenceStatusupdateForMultiShift' => true,
                'addAttendenceforTopic' => true,
                'staffMenualAttendance' => true,
            ],
            'AttendaceModel_callbacks' => [
                'staffAttendanceMultipleShift' => static function ($branchID, $attendanceDate, $staffID) {
                    if ($staffID === 11) {
                        return [
                            [
                                'staff_attendance_type_id' => 1,
                                'intime' => '2026-06-18 09:05:00',
                                'outtime' => '2026-06-18 17:00:00',
                                'shift_start_to' => '09:00',
                                'start_time' => '09:00',
                                'office_shift_id' => 1,
                                'shift_name' => 'Morning',
                            ],
                        ];
                    }

                    return false;
                },
                'staffAttendence' => static function ($branchID, $attendanceDate, $staffID) {
                    if ($staffID === 11) {
                        return [
                            [
                                'staff_attendance_type_id' => 1,
                                'intime' => '2026-06-18 09:05:00',
                                'outtime' => '2026-06-18 17:00:00',
                            ],
                        ];
                    }

                    return false;
                },
            ],
            'CommonModel' => [
                'fetch_all_table_new' => [
                    ['id' => 1, 'name' => 'Morning'],
                    ['id' => 2, 'name' => 'Evening'],
                ],
            ],
        ];
    }
}
