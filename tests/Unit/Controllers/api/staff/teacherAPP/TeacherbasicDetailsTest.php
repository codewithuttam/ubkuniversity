<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseTeacherAppTest.php';
require_once APPPATH . 'controllers/api/staff/teacherAPP/TeacherbasicDetails.php';

final class TeacherbasicDetailsTest extends TeacherAppControllerBase
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeTeacherController(TeacherbasicDetails::class, $this->baseOptions());

        $this->assertInstanceOf(TeacherbasicDetails::class, $controller);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->StaffModel);
        $this->assertNotNull($controller->HumanResourceModel);
    }

    public function testTeacherSubjectListRejectsInvalidMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(TeacherbasicDetails::class, $options), 'teachersubjectlist');
        $decoded = $this->assertJsonResponse($output, $thrown, 'teachersubjectlist invalid method');

        $this->assertSame(400, $decoded['status']);
    }

    public function testTeacherSubjectListReturnsSubjectData(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeTeacherController(TeacherbasicDetails::class, $this->baseOptions()), 'teachersubjectlist');
        $decoded = $this->assertJsonResponse($output, $thrown, 'teachersubjectlist success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);
        $this->assertSame('Mathematics', $decoded['data'][0]['subject_name']);
    }

    public function testTeacherSubjectListReturnsNoData(): void
    {
        $options = $this->baseOptions();
        $options['StaffModel']['getteachersubjectlist'] = [];

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(TeacherbasicDetails::class, $options), 'teachersubjectlist');
        $decoded = $this->assertJsonResponse($output, $thrown, 'teachersubjectlist empty');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testTeacherSubjectListReturnsJwtFailureResponse(): void
    {
        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'unauthorized';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(TeacherbasicDetails::class, $options), 'teachersubjectlist');
        $decoded = $this->assertJsonResponse($output, $thrown, 'teachersubjectlist jwt');

        $this->assertSame('unauthorized', $decoded['message']);
    }

    public function testGetTeacherSubjectsAccordingToClassRejectsInvalidMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(TeacherbasicDetails::class, $options), 'getteacherSubjectsaccordingtoClass');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getteacherSubjectsaccordingtoClass invalid method');

        $this->assertSame(400, $decoded['status']);
    }

    public function testGetTeacherSubjectsAccordingToClassReturnsFilteredSubjects(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeTeacherController(TeacherbasicDetails::class, $this->baseOptions()), 'getteacherSubjectsaccordingtoClass');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getteacherSubjectsaccordingtoClass success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(1, $decoded['data']);
        $this->assertSame(3, $decoded['data'][0]['class_id']);
    }

    public function testGetTeacherSubjectsAccordingToClassReturnsNoDataForInvalidClass(): void
    {
        $options = $this->baseOptions();
        $options['StaffModel']['getteacherSubjectsaccordingtoClass'] = [];

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(TeacherbasicDetails::class, $options), 'getteacherSubjectsaccordingtoClass');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getteacherSubjectsaccordingtoClass empty');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testGetTeacherSubjectsAccordingToClassReturnsJwtFailureResponse(): void
    {
        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'token expired';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(TeacherbasicDetails::class, $options), 'getteacherSubjectsaccordingtoClass');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getteacherSubjectsaccordingtoClass jwt');

        $this->assertSame('token expired', $decoded['message']);
    }

    public function testGetTeacherLeaveDetailsRejectsInvalidMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(TeacherbasicDetails::class, $options), 'getteacherLeavedeatils');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getteacherLeavedeatils invalid method');

        $this->assertSame(400, $decoded['status']);
    }

    public function testGetTeacherLeaveDetailsFormatsAttendanceAndLeaveData(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeTeacherController(TeacherbasicDetails::class, $this->baseOptions()), 'getteacherLeavedeatils');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getteacherLeavedeatils success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('09:00 AM', $decoded['data']['intime']);
        $this->assertSame('06:00 PM', $decoded['data']['outtime']);
        $this->assertSame(4, $decoded['data']['total_leave']);
    }

    public function testGetTeacherLeaveDetailsHandlesNullLeaveAndMissingAttendance(): void
    {
        $options = $this->baseOptions();
        $options['HumanResourceModel']['getLeaveDetails'] = [
            'total_leave' => null,
            'total_leave_request' => null,
        ];
        $options['HumanResourceModel']['getTodaysattendenceDetails'] = [];

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(TeacherbasicDetails::class, $options), 'getteacherLeavedeatils');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getteacherLeavedeatils fallback');

        $this->assertSame('0', $decoded['data']['total_leave']);
        $this->assertSame('--:--', $decoded['data']['intime']);
        $this->assertSame('null', $decoded['data']['staff_attendance_type_id']);
    }

    public function testGetTeacherLeaveDetailsFormatsNullAttendanceTimes(): void
    {
        $options = $this->baseOptions();
        $options['HumanResourceModel']['getTodaysattendenceDetails'] = [[
            'staff_attendance_type_id' => 'present',
            'intime' => null,
            'outtime' => null,
            'date' => '2026-06-18',
        ]];

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(TeacherbasicDetails::class, $options), 'getteacherLeavedeatils');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getteacherLeavedeatils null times');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('--:--', $decoded['data']['intime']);
        $this->assertSame('--:--', $decoded['data']['outtime']);
    }

    public function testGetTeacherLeaveDetailsReturnsJwtFailureResponse(): void
    {
        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'forbidden';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(TeacherbasicDetails::class, $options), 'getteacherLeavedeatils');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getteacherLeavedeatils jwt');

        $this->assertSame('forbidden', $decoded['message']);
    }

    public function testGetTeacherLeaveDetailsReturnsExceptionMessage(): void
    {
        $options = $this->baseOptions();
        $options['HumanResourceModel_throws'] = ['getLeaveDetails' => 'leave summary failed'];

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(TeacherbasicDetails::class, $options), 'getteacherLeavedeatils');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getteacherLeavedeatils exception');

        $this->assertSame('leave summary failed', $decoded['message']);
    }

    public function testUpdateTokenRejectsInvalidMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(TeacherbasicDetails::class, $options), 'update_token');
        $decoded = $this->assertJsonResponse($output, $thrown, 'update_token invalid method');

        $this->assertSame(400, $decoded['status']);
    }

    public function testUpdateTokenReturnsSuccessResponse(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(TeacherbasicDetails::class, $options), 'update_token');
        $decoded = $this->assertJsonResponse($output, $thrown, 'update_token success');

        $this->assertSame('Success', $decoded['Status']);
    }

    public function testUpdateTokenReturnsFailureResponse(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['CommonModel']['data_update'] = false;

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(TeacherbasicDetails::class, $options), 'update_token');
        $decoded = $this->assertJsonResponse($output, $thrown, 'update_token failure');

        $this->assertSame('Failed ', $decoded['Status']);
    }

    public function testUpdateTokenReturnsJwtFailureResponse(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtExceptionMessage'] = 'unauthorized';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(TeacherbasicDetails::class, $options), 'update_token');
        $decoded = $this->assertJsonResponse($output, $thrown, 'update_token jwt');

        $this->assertSame('unauthorized', $decoded['message']);
    }

    public function testUpdateTokenReturnsExceptionMessage(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['CommonModel_throws'] = ['data_update' => 'device token failed'];

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(TeacherbasicDetails::class, $options), 'update_token');
        $decoded = $this->assertJsonResponse($output, $thrown, 'update_token exception');

        $this->assertSame('device token failed', $decoded['message']);
    }

    public function testGetTeacherProfileRejectsInvalidMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(TeacherbasicDetails::class, $options), 'getTeacherProfile');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getTeacherProfile invalid method');

        $this->assertSame(400, $decoded['status']);
    }

    public function testGetTeacherProfileReturnsProfileData(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeTeacherController(TeacherbasicDetails::class, $this->baseOptions()), 'getTeacherProfile');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getTeacherProfile success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Teacher One', $decoded['data'][0]['name']);
    }

    public function testGetTeacherProfileReturnsNoDataForInvalidTeacherId(): void
    {
        $options = $this->baseOptions();
        $options['StaffModel']['getstaffdetails1'] = [];

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(TeacherbasicDetails::class, $options), 'getTeacherProfile');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getTeacherProfile empty');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testGetTeacherProfileReturnsUnauthorizedResponse(): void
    {
        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'Unauthorized';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(TeacherbasicDetails::class, $options), 'getTeacherProfile');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getTeacherProfile jwt');

        $this->assertSame('Unauthorized', $decoded['message']);
    }

    private function baseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer teacher-token'],
            'jwtData' => ['role' => 'employee', 'ID' => 31, 'branchID' => 4, 'active_session' => 2025],
            'get' => ['session_id' => 2025, 'class_id' => 3],
            'rawInput' => json_encode(['device_token' => 'device-token-001'], JSON_THROW_ON_ERROR),
            'CommonModel' => [
                'data_update' => true,
            ],
            'StaffModel' => [
                'getteachersubjectlist' => [
                    ['subject_id' => 1, 'subject_name' => 'Mathematics'],
                    ['subject_id' => 2, 'subject_name' => 'Science'],
                ],
                'getteacherSubjectsaccordingtoClass' => [
                    ['subject_id' => 1, 'subject_name' => 'Mathematics', 'class_id' => 3],
                ],
                'getstaffdetails1' => [
                    ['id' => 31, 'name' => 'Teacher One', 'email' => 'teacher@example.com'],
                ],
            ],
            'HumanResourceModel' => [
                'getLeaveDetails' => [
                    'total_leave' => 4,
                    'total_leave_request' => 1,
                ],
                'getTodaysattendenceDetails' => [[
                    'staff_attendance_type_id' => 'present',
                    'intime' => '2026-06-18 09:00:00',
                    'outtime' => '2026-06-18 18:00:00',
                    'date' => '2026-06-18',
                ]],
            ],
        ];
    }
}
