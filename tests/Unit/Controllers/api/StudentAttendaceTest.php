<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../Support/BaseApiControllerTest.php';
require_once APPPATH . 'controllers/api/StudentAttendace.php';

final class StudentAttendaceTest extends BaseApiControllerTest
{
    public static function invalidMethodProvider(): array
    {
        return [
            ['index', 'GET'],
            ['studentlistforBranchbyClass', 'POST'],
            ['addattendencebyBranch', 'GET'],
            ['studentattendenceDetails', 'GET'],
            ['subjectwiseAttendence', 'GET'],
            ['getStududentMonthlyByIdforApp', 'POST'],
            ['emergency_leave', 'GET'],
        ];
    }

    /**
     * @dataProvider invalidMethodProvider
     */
    public function testInvalidRequestMethodsReturnBadRequest(string $method, string $requestMethod): void
    {
        [$decoded] = $this->invokeStudentAttendace($method, [
            'server' => ['REQUEST_METHOD' => $requestMethod],
        ]);

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeApiController(StudentAttendace::class, $this->baseOptions());

        $this->assertInstanceOf(StudentAttendace::class, $controller);
        $this->assertNotNull($controller->StudentAppModel);
        $this->assertNotNull($controller->AttendaceModel);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->objOfJwt);
    }

    public function testIndexReturnsAttendanceReportAndHandlesEmptyDataset(): void
    {
        [$decoded] = $this->invokeStudentAttendace('index');
        $this->assertSame([['date' => '2026-06-01', 'status' => 'P']], $decoded['presents']);
        $this->assertSame([], $decoded['absents']);

        [$decoded] = $this->invokeStudentAttendace('index', [
            'AttendaceModel' => ['get_studenetAttendace' => []],
        ]);
        $this->assertSame([], $decoded['presents']);
    }

    public function testIndexHandlesMissingFieldsInvalidMonthJwtAndDatabaseException(): void
    {
        [$decoded] = $this->invokeStudentAttendace('index', [
            'rawInput' => json_encode([], JSON_THROW_ON_ERROR),
        ]);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);

        [$decoded] = $this->invokeStudentAttendace('index', [
            'rawInput' => json_encode(['student_Session_id' => 901, 'month_year' => 'not-a-month'], JSON_THROW_ON_ERROR),
        ]);
        $this->assertSame('Invalid month', $decoded['msg']);

        [$decoded] = $this->invokeStudentAttendace('index', [
            'jwtExceptionMessage' => 'index token failed',
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('index token failed', $decoded['message']);

        [$decoded] = $this->invokeStudentAttendace('index', [
            'AttendaceModel_throws' => ['get_studenetAttendace' => 'attendance query failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('attendance query failed', $decoded['message']);
    }

    public function testStudentListForBranchByClassReturnsStudentsForSchoolAndEmployee(): void
    {
        [$decoded] = $this->invokeStudentAttendace('studentlistforBranchbyClass', [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);
        $this->assertSame(901, $decoded['student'][0]['student_session_id']);
        $this->assertFalse($decoded['sunday']);

        [$decoded] = $this->invokeStudentAttendace('studentlistforBranchbyClass', [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'jwtData' => ['role' => 'employee', 'ID' => 7, 'branchID' => 15, 'active_session' => 2025],
        ]);
        $this->assertSame(901, $decoded['student'][0]['student_session_id']);
    }

    public function testStudentListForBranchByClassHandlesMissingParamsEmptyDataAndException(): void
    {
        [$decoded] = $this->invokeStudentAttendace('studentlistforBranchbyClass', [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => ['cID' => '', 'sID' => '', 'date' => '', 'session_id' => ''],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);

        [$decoded] = $this->invokeStudentAttendace('studentlistforBranchbyClass', [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'AttendaceModel' => ['searchAttendenceClassSection' => false],
        ]);
        $this->assertSame([], $decoded);

        [$decoded] = $this->invokeStudentAttendace('studentlistforBranchbyClass', [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'jwtExceptionMessage' => 'invalid list token',
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame(INVALID_TOKEN, $decoded['message']);
    }

    public function testAddAttendanceByBranchSavesBulkAttendanceAndCoversEmployeeBranch(): void
    {
        [$decoded] = $this->invokeStudentAttendace('addattendencebyBranch', [
            'jwtData' => ['role' => 'employee', 'ID' => 7, 'branchID' => 15, 'active_session' => 2025],
            'rawInput' => json_encode([
                'class_id' => 10,
                'section_id' => 1,
                'session_id' => 2025,
                'date' => '2026-06-19',
                'attendenceData' => [
                    ['student_session_id' => 901, 'attendence_type_id' => ''],
                    ['student_session_id' => 902, 'attendence_type_id' => '4'],
                ],
            ], JSON_THROW_ON_ERROR),
            'AttendaceModel_callbacks' => [
                'studentsessiondetails' => static function ($studentSessionId, $branchID) {
                    return [[
                        'firstname' => $studentSessionId === 901 ? 'John' : 'Jane',
                        'lastname' => 'Doe',
                        'section_id' => 1,
                        'class_id' => 10,
                        'device_token' => $studentSessionId === 901 ? 'token-1' : '',
                        'student_id' => $studentSessionId === 901 ? 101 : 102,
                    ]];
                },
            ],
        ]);

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data'][0]);
        $this->assertCount(1, $GLOBALS['student_attendance_push_calls']);
    }

    public function testAddAttendanceByBranchHandlesValidationAndBusinessRuleFailures(): void
    {
        [$decoded] = $this->invokeStudentAttendace('addattendencebyBranch', [
            'rawInput' => json_encode([], JSON_THROW_ON_ERROR),
        ]);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);

        [$decoded] = $this->invokeStudentAttendace('addattendencebyBranch', [
            'rawInput' => json_encode([
                'class_id' => 10,
                'section_id' => 1,
                'date' => 'not-a-date',
                'attendenceData' => [['student_session_id' => 901, 'attendence_type_id' => '1']],
            ], JSON_THROW_ON_ERROR),
        ]);
        $this->assertSame('Invalid date', $decoded['msg']);

        [$decoded] = $this->invokeStudentAttendace('addattendencebyBranch', [
            'rawInput' => json_encode([
                'class_id' => 10,
                'section_id' => 1,
                'date' => '2999-06-19',
                'attendenceData' => [['student_session_id' => 901, 'attendence_type_id' => '1']],
            ], JSON_THROW_ON_ERROR),
        ]);
        $this->assertSame('Future date attendance is not allowed', $decoded['msg']);

        [$decoded] = $this->invokeStudentAttendace('addattendencebyBranch', [
            'rawInput' => json_encode([
                'class_id' => 10,
                'section_id' => 1,
                'session_id' => 2025,
                'date' => '2026-06-19',
                'attendenceData' => [['student_session_id' => 901, 'attendence_type_id' => '1']],
            ], JSON_THROW_ON_ERROR),
            'AttendaceModel' => ['holidayForErp' => [['name' => 'Holiday']]],
        ]);
        $this->assertSame('Holiday attendance is not allowed', $decoded['msg']);

        [$decoded] = $this->invokeStudentAttendace('addattendencebyBranch', [
            'jwtData' => ['role' => 'employee', 'ID' => 7, 'branchID' => 0, 'active_session' => 2025],
            'rawInput' => json_encode([
                'class_id' => 10,
                'section_id' => 1,
                'date' => '2026-06-19',
                'attendenceData' => [['student_session_id' => 901, 'attendence_type_id' => '1']],
            ], JSON_THROW_ON_ERROR),
        ]);
        $this->assertSame('Unauthorized', $decoded['Status']);
    }

    public function testAddAttendanceByBranchHandlesInvalidStudentStatusFailureAndExceptions(): void
    {
        [$decoded] = $this->invokeStudentAttendace('addattendencebyBranch', [
            'rawInput' => json_encode([
                'class_id' => 10,
                'section_id' => 1,
                'date' => '2026-06-19',
                'attendenceData' => [['student_session_id' => '', 'attendence_type_id' => '1']],
            ], JSON_THROW_ON_ERROR),
        ]);
        $this->assertSame('Invalid student id', $decoded['msg']);

        [$decoded] = $this->invokeStudentAttendace('addattendencebyBranch', [
            'rawInput' => json_encode([
                'class_id' => 10,
                'section_id' => 1,
                'date' => '2026-06-19',
                'attendenceData' => [['student_session_id' => 901, 'attendence_type_id' => '9']],
            ], JSON_THROW_ON_ERROR),
        ]);
        $this->assertSame('Invalid attendance status', $decoded['msg']);

        [$decoded] = $this->invokeStudentAttendace('addattendencebyBranch', [
            'rawInput' => json_encode([
                'class_id' => 10,
                'section_id' => 1,
                'date' => '2026-06-19',
                'attendenceData' => [['student_session_id' => 901, 'attendence_type_id' => '1']],
            ], JSON_THROW_ON_ERROR),
            'AttendaceModel' => ['studentsessiondetails' => []],
        ]);
        $this->assertSame('Invalid student id', $decoded['msg']);

        [$decoded] = $this->invokeStudentAttendace('addattendencebyBranch', [
            'rawInput' => json_encode([
                'class_id' => 10,
                'section_id' => 1,
                'date' => '2026-06-19',
                'attendenceData' => [['student_session_id' => 901, 'attendence_type_id' => '1']],
            ], JSON_THROW_ON_ERROR),
            'AttendaceModel' => ['studentAttendenceStatusupdate' => false],
        ]);
        $this->assertSame('Failed', $decoded['Status']);

        [$decoded] = $this->invokeStudentAttendace('addattendencebyBranch', [
            'jwtExceptionMessage' => 'attendance token failed',
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('attendance token failed', $decoded['message']);

        [$decoded] = $this->invokeStudentAttendace('addattendencebyBranch', [
            'AttendaceModel_throws' => ['studentAttendenceStatusupdate' => 'attendance save failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('attendance save failed', $decoded['message']);
    }

    public function testStudentAttendanceDetailsReturnsDataAndHandlesFailures(): void
    {
        [$decoded] = $this->invokeStudentAttendace('studentattendenceDetails');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('2026-06-19', $decoded['data'][0]['date']);

        [$decoded] = $this->invokeStudentAttendace('studentattendenceDetails', [
            'rawInput' => json_encode([], JSON_THROW_ON_ERROR),
        ]);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);

        [$decoded] = $this->invokeStudentAttendace('studentattendenceDetails', [
            'AttendaceModel' => ['studentAttendenceDetails' => false],
        ]);
        $this->assertSame('Failed', $decoded['Status']);

        [$decoded] = $this->invokeStudentAttendace('studentattendenceDetails', [
            'jwtExceptionMessage' => 'detail token failed',
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame(INVALID_TOKEN, $decoded['message']);
    }

    public function testSubjectwiseAttendanceHandlesSuccessAndValidationFailures(): void
    {
        [$decoded] = $this->invokeStudentAttendace('subjectwiseAttendence', [
            'jwtData' => ['role' => 'employee', 'ID' => 7, 'branchID' => 15, 'active_session' => 2025],
        ]);
        $this->assertSame('Success', $decoded['Status']);

        [$decoded] = $this->invokeStudentAttendace('subjectwiseAttendence', [
            'rawInput' => json_encode([], JSON_THROW_ON_ERROR),
        ]);
        $this->assertSame('Failed', $decoded['Status']);

        [$decoded] = $this->invokeStudentAttendace('subjectwiseAttendence', [
            'rawInput' => json_encode(['subject_id' => '', 'date' => '', 'attendence' => []], JSON_THROW_ON_ERROR),
        ]);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);

        [$decoded] = $this->invokeStudentAttendace('subjectwiseAttendence', [
            'rawInput' => json_encode([
                'subject_id' => 50,
                'date' => '2026-06-19',
                'attendence' => [['student_id' => '', 'attendance_type_id' => '1']],
            ], JSON_THROW_ON_ERROR),
        ]);
        $this->assertSame('Invalid student id', $decoded['msg']);

        [$decoded] = $this->invokeStudentAttendace('subjectwiseAttendence', [
            'AttendaceModel' => ['studentSubjectAttendenceStatusupdate' => false],
        ]);
        $this->assertSame('Failed', $decoded['Status']);

        [$decoded] = $this->invokeStudentAttendace('subjectwiseAttendence', [
            'jwtExceptionMessage' => 'subject token failed',
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('subject token failed', $decoded['message']);
    }

    public function testMonthlyAttendanceForAppReturnsReportAndCoversEmployeeRole(): void
    {
        [$decoded] = $this->invokeStudentAttendace('getStududentMonthlyByIdforApp', [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Jun', $decoded['data']['monthName']);
        $this->assertCount(30, $decoded['data']['resultlist']);

        [$decoded] = $this->invokeStudentAttendace('getStududentMonthlyByIdforApp', [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'jwtData' => ['role' => 'employee', 'ID' => 7, 'branchID' => 15, 'active_session' => 2025],
        ]);
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testMonthlyAttendanceForAppHandlesValidationNoDataAndException(): void
    {
        [$decoded] = $this->invokeStudentAttendace('getStududentMonthlyByIdforApp', [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => ['session' => '', 'year' => '', 'month' => '', 'id' => ''],
        ]);
        $this->assertSame(REQUIRED_FIELD, $decoded['message']);

        [$decoded] = $this->invokeStudentAttendace('getStududentMonthlyByIdforApp', [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => ['session' => 2025, 'year' => 2026, 'month' => 13, 'id' => 101],
        ]);
        $this->assertSame('Invalid month', $decoded['message']);

        [$decoded] = $this->invokeStudentAttendace('getStududentMonthlyByIdforApp', [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => ['session' => 2025, 'year' => '20', 'month' => 6, 'id' => 101],
        ]);
        $this->assertSame('Invalid year', $decoded['message']);

        [$decoded] = $this->invokeStudentAttendace('getStududentMonthlyByIdforApp', [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'AttendaceModel' => ['studentData' => false],
        ]);
        $this->assertSame('failed', $decoded['Status']);

        [$decoded] = $this->invokeStudentAttendace('getStududentMonthlyByIdforApp', [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'jwtExceptionMessage' => 'monthly token failed',
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('monthly token failed', $decoded['message']);
    }

    public function testEmergencyLeaveHandlesSuccessValidationFailureAndExceptions(): void
    {
        [$decoded] = $this->invokeStudentAttendace('emergency_leave');
        $this->assertSame('Success', $decoded['Status']);

        [$decoded] = $this->invokeStudentAttendace('emergency_leave', [
            'rawInput' => json_encode([], JSON_THROW_ON_ERROR),
        ]);
        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);

        [$decoded] = $this->invokeStudentAttendace('emergency_leave', [
            'CommonModel' => ['data_update' => false],
        ]);
        $this->assertSame('failed', $decoded['Status']);

        [$decoded] = $this->invokeStudentAttendace('emergency_leave', [
            'jwtExceptionMessage' => 'leave token failed',
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('leave token failed', $decoded['message']);

        [$decoded] = $this->invokeStudentAttendace('emergency_leave', [
            'CommonModel_throws' => ['data_update' => 'leave update failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('leave update failed', $decoded['message']);
    }

    private function invokeStudentAttendace(string $method, array $overrides = []): array
    {
        $options = $this->mergeOptions($this->baseOptions(), $overrides);
        $controller = $this->makeApiController(StudentAttendace::class, $options);
        [$output, $thrown] = $this->invokeController($controller, $method);
        $decoded = $this->assertJsonResponse($output, $thrown, $method);

        return [$decoded, $controller, $output, $thrown];
    }

    private function baseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer attendance-token'],
            'get' => [
                'sID' => 1,
                'cID' => 10,
                'date' => '2026-06-19',
                'session_id' => 2025,
                'session' => 2025,
                'year' => 2026,
                'month' => 6,
                'id' => 101,
            ],
            'post' => [],
            'rawInput' => json_encode([
                'student_Session_id' => 901,
                'month_year' => '2026-06',
                'student_id' => 101,
                'class_id' => 10,
                'section_id' => 1,
                'session_id' => 2025,
                'date' => '2026-06-19',
                'subject_id' => 50,
                'attendence' => [
                    ['student_id' => 101, 'attendance_type_id' => '1'],
                ],
                'attendenceData' => [
                    ['student_session_id' => 901, 'attendence_type_id' => '1'],
                ],
                'id' => 77,
                'message' => 'Need to leave early',
                'outtime' => '14:30:00',
            ], JSON_THROW_ON_ERROR),
            'jwtData' => ['role' => 'school', 'ID' => 5, 'branchID' => 5, 'active_session' => 2025],
            'AttendaceModel' => [
                'get_studenetAttendace' => [['date' => '2026-06-01', 'status' => 'P']],
                'searchAttendenceClassSection' => [['student_session_id' => 901, 'name' => 'John Doe']],
                'holidayForErp' => false,
                'studentsessiondetails' => [[
                    'firstname' => 'John',
                    'lastname' => 'Doe',
                    'section_id' => 1,
                    'class_id' => 10,
                    'device_token' => 'device-1',
                    'student_id' => 101,
                ]],
                'studentAttendenceStatusupdate' => true,
                'studentAttendenceDetails' => [['date' => '2026-06-19', 'attendence_type_id' => 1]],
                'studentSubjectAttendenceStatusupdate' => true,
                'getmonthlyHoliday' => [['date' => '2026-06-15', 'name' => 'Holiday']],
                'getSunday' => ['2026-06-07', '2026-06-14'],
                'studentData' => [[
                    'student_session_id' => 901,
                    'studentId' => 101,
                    'firstname' => 'John',
                    'lastname' => 'Doe',
                ]],
            ],
            'AttendaceModel_callbacks' => [
                'searchAttendanceByMonth' => static function ($class, $section, $date, $branchID, $studentSessionId) {
                    return substr((string) $date, -3) === '-01'
                        ? [[
                            'attendence_type_id' => 1,
                            'attendance_date' => $date,
                            'Student_id' => 101,
                            'intime' => '09:00:00',
                            'outtime' => '15:00:00',
                        ]]
                        : false;
                },
                'getTotalPresentAbsent' => static function ($month, $year, $branchID, $studentSessionId, $type) {
                    return match ($type) {
                        1 => 10,
                        4 => 2,
                        3 => 1,
                        default => 0,
                    };
                },
            ],
            'CommonModel' => [
                'data_insert' => 5001,
                'data_update' => true,
            ],
            'StudentAppModel' => [],
        ];
    }
}
