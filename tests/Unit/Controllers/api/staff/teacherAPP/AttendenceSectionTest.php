<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseTeacherAppTest.php';
require_once APPPATH . 'controllers/api/staff/teacherAPP/AttendenceSection.php';

final class AttendenceSectionTest extends TeacherAppControllerBase
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeTeacherController(AttendenceSection::class, $this->options());

        $this->assertInstanceOf(AttendenceSection::class, $controller);
        $this->assertNotNull($controller->StaffModel);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->AcademyModel);
        $this->assertNotNull($controller->AttendaceModel);
        $this->assertNotNull($controller->StudentModel);
    }

    public function testGetClassDropdownReturnsData(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'GET';
        [$output, $thrown] = $this->invokeController($this->makeTeacherController(AttendenceSection::class, $options), 'getclassDropdownforTeacher');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getclassDropdownforTeacher success');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(1, $decoded['data']);
    }

    private function options(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer teacher-token'],
            'jwtData' => ['role' => 'teacher', 'ID' => 12, 'branchID' => 4, 'active_session' => 2025],
            'get' => ['class_id' => 3, 'section_id' => 1, 'month' => '06', 'year' => '2026', 'session_id' => 2025],
            'AcademyModel' => [
                'classDropdownaccordingTeacher' => [
                    ['value' => 3, 'label' => 'Class 3'],
                ],
            ],
            'StudentModel' => [],
            'StaffModel' => [],
            'CommonModel' => [],
            'AttendaceModel' => [],
        ];
    }
}
