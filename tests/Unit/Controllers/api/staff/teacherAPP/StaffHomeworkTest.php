<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseTeacherAppTest.php';
require_once APPPATH . 'controllers/api/staff/teacherAPP/StaffHomework.php';

final class StaffHomeworkTest extends TeacherAppControllerBase
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeTeacherController(StaffHomework::class, $this->options());

        $this->assertInstanceOf(StaffHomework::class, $controller);
        $this->assertNotNull($controller->HomeworkModel);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->NotificationModel);
        $this->assertNotNull($controller->objOfJwt);
    }

    private function options(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token', 'authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'employee', 'ID' => 10, 'branchID' => 2, 'active_session' => 1],
            'HomeworkModel' => [],
            'CommonModel' => [],
            'NotificationModel' => [],
        ];
    }
}

