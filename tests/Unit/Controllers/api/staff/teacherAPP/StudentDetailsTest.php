<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseTeacherAppTest.php';
require_once APPPATH . 'controllers/api/staff/teacherAPP/StudentDetails.php';

final class StudentDetailsTest extends TeacherAppControllerBase
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeTeacherController(StudentDetails::class, $this->baseOptions());

        $this->assertInstanceOf(StudentDetails::class, $controller);
        $this->assertNotNull($controller->StaffModel);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->AcademyModel);
        $this->assertNotNull($controller->AttendaceModel);
        $this->assertNotNull($controller->StudentModel);
    }

    public function testStudentSearchRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StudentDetails::class, $options), 'studentsearchbyClassSection');
        $decoded = $this->assertJsonResponse($output, $thrown, 'studentsearchbyClassSection invalid method');

        $this->assertSame(400, $decoded['status']);
    }

    public function testStudentSearchReturnsStudentListForSchoolRole(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StudentDetails::class, $options), 'studentsearchbyClassSection');
        $decoded = $this->assertJsonResponse($output, $thrown, 'studentsearchbyClassSection success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(1, $decoded['data']);
        $this->assertSame('Alice', $decoded['data'][0]['student_name']);
    }

    public function testStudentSearchUsesEmployeeBranchId(): void
    {
        $capturedBranchId = null;
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtData'] = ['role' => 'employee', 'ID' => 22, 'branchID' => 44, 'active_session' => 2025];
        $options['StudentModel_callbacks']['studentsearchbyClassSection'] = static function ($classID, $sectionID, $branchID) use (&$capturedBranchId): array {
            $capturedBranchId = $branchID;

            return [['student_name' => 'Bob']];
        };

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StudentDetails::class, $options), 'studentsearchbyClassSection');
        $decoded = $this->assertJsonResponse($output, $thrown, 'studentsearchbyClassSection employee');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(44, $capturedBranchId);
    }

    public function testStudentSearchReturnsEmptyResponseForInvalidClassOrSection(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['StudentModel']['studentsearchbyClassSection'] = [];

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StudentDetails::class, $options), 'studentsearchbyClassSection');
        $decoded = $this->assertJsonResponse($output, $thrown, 'studentsearchbyClassSection empty');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
        $this->assertSame('No data found.', $decoded['msg']);
    }

    public function testStudentSearchReturnsInvalidTokenMessageOnJwtFailure(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtExceptionMessage'] = 'unauthorized';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StudentDetails::class, $options), 'studentsearchbyClassSection');
        $decoded = $this->assertJsonResponse($output, $thrown, 'studentsearchbyClassSection jwt failure');

        $this->assertFalse($decoded['status']);
        $this->assertSame(INVALID_TOKEN, $decoded['message']);
    }

    public function testSessionDropdownRejectsInvalidMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StudentDetails::class, $options), 'sessiondropdown');
        $decoded = $this->assertJsonResponse($output, $thrown, 'sessiondropdown invalid method');

        $this->assertSame(400, $decoded['status']);
    }

    public function testSessionDropdownReturnsJsonList(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StudentDetails::class, $options), 'sessiondropdown');
        $decoded = $this->assertJsonResponse($output, $thrown, 'sessiondropdown success');

        $this->assertCount(2, $decoded);
        $this->assertSame('2025-26', $decoded[0]['label']);
    }

    public function testSessionDropdownSupportsEmployeeRoleBranch(): void
    {
        $capturedBranchId = null;
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtData'] = ['role' => 'employee', 'ID' => 22, 'branchID' => 44, 'active_session' => 2025];
        $options['StudentModel_callbacks']['sessiondropdown'] = static function ($branchID) use (&$capturedBranchId): array {
            $capturedBranchId = $branchID;

            return [['value' => 2026, 'label' => '2026-27']];
        };

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StudentDetails::class, $options), 'sessiondropdown');
        $decoded = $this->assertJsonResponse($output, $thrown, 'sessiondropdown employee');

        $this->assertSame(44, $capturedBranchId);
        $this->assertSame('2026-27', $decoded[0]['label']);
    }

    public function testSessionDropdownReturnsEmptyJsonArrayWhenNoDataExists(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['StudentModel']['sessiondropdown'] = [];

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StudentDetails::class, $options), 'sessiondropdown');
        $decoded = $this->assertJsonResponse($output, $thrown, 'sessiondropdown empty');

        $this->assertSame([], $decoded);
    }

    public function testSessionDropdownReturnsInvalidTokenMessageOnJwtFailure(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtExceptionMessage'] = 'bad token';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StudentDetails::class, $options), 'sessiondropdown');
        $decoded = $this->assertJsonResponse($output, $thrown, 'sessiondropdown jwt failure');

        $this->assertSame(INVALID_TOKEN, $decoded['message']);
    }

    public function testPromoteStudentRejectsInvalidMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StudentDetails::class, $options), 'promotestudent');
        $decoded = $this->assertJsonResponse($output, $thrown, 'promotestudent invalid method');

        $this->assertSame(400, $decoded['status']);
    }

    public function testPromoteStudentValidatesRequiredFields(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([
            'session_id' => '',
            'class_id' => '',
            'students' => [],
        ], JSON_THROW_ON_ERROR);

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StudentDetails::class, $options), 'promotestudent');
        $decoded = $this->assertJsonResponse($output, $thrown, 'promotestudent required');

        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame('Please fill all the fields.', $decoded['msg']);
    }

    public function testPromoteStudentReturnsSuccessForSchoolRole(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StudentDetails::class, $options), 'promotestudent');
        $decoded = $this->assertJsonResponse($output, $thrown, 'promotestudent success');

        $this->assertSame('success', $decoded['Status']);
        $this->assertTrue($decoded['success']);
        $this->assertSame('Student Promoted Successfully.', $decoded['msg']);
    }

    public function testPromoteStudentUsesEmployeeBranchId(): void
    {
        $capturedBranchId = null;
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtData'] = ['role' => 'employee', 'ID' => 22, 'branchID' => 44, 'active_session' => 2025];
        $options['StudentModel_callbacks']['promotestudent'] = static function ($sessionId, $classId, $students, $branchID) use (&$capturedBranchId): bool {
            $capturedBranchId = $branchID;

            return true;
        };

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StudentDetails::class, $options), 'promotestudent');
        $decoded = $this->assertJsonResponse($output, $thrown, 'promotestudent employee');

        $this->assertSame('success', $decoded['Status']);
        $this->assertSame(44, $capturedBranchId);
    }

    public function testPromoteStudentReturnsFailureWhenModelReturnsFalse(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['StudentModel']['promotestudent'] = false;

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StudentDetails::class, $options), 'promotestudent');
        $decoded = $this->assertJsonResponse($output, $thrown, 'promotestudent failure');

        $this->assertSame('failed', $decoded['Status']);
        $this->assertFalse($decoded['success']);
    }

    public function testPromoteStudentReturnsInvalidTokenMessageOnException(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['StudentModel_throws'] = ['promotestudent' => 'db exception'];

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(StudentDetails::class, $options), 'promotestudent');
        $decoded = $this->assertJsonResponse($output, $thrown, 'promotestudent exception');

        $this->assertFalse($decoded['status']);
        $this->assertSame(INVALID_TOKEN, $decoded['message']);
    }

    private function baseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer teacher-token'],
            'jwtData' => ['role' => 'school', 'ID' => 18, 'branchID' => 18, 'active_session' => 2025],
            'get' => ['class_id' => 3, 'section_id' => 1],
            'rawInput' => json_encode([
                'session_id' => 2026,
                'class_id' => 9,
                'students' => [1001, 1002],
            ], JSON_THROW_ON_ERROR),
            'StudentModel' => [
                'studentsearchbyClassSection' => [
                    ['student_id' => 1001, 'student_name' => 'Alice'],
                ],
                'sessiondropdown' => [
                    ['value' => 2025, 'label' => '2025-26'],
                    ['value' => 2026, 'label' => '2026-27'],
                ],
                'promotestudent' => true,
            ],
        ];
    }
}
