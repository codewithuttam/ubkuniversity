<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseStudentAppTest.php';
require_once APPPATH . 'controllers/api/student/studentAPP/PayOnline.php';

final class PayOnlineTest extends StudentAppControllerBase
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeStudentController(PayOnline::class, $this->options());

        $this->assertInstanceOf(PayOnline::class, $controller);
        $this->assertNotNull($controller->FeesCollectionModel);
        $this->assertNotNull($controller->StudentModel);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->GeneralSettingModel);
        $this->assertNotNull($controller->BranchModel);
        $this->assertNotNull($controller->NotificationModel);
        $this->assertNotNull($controller->FeesAccountingService);
        $this->assertNotNull($controller->objOfJwt);
    }

    private function options(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'student', 'ID' => 10, 'branchID' => 2, 'active_session' => 1],
            'FeesCollectionModel' => [],
            'StudentModel' => [],
            'CommonModel' => [],
            'GeneralSettingModel' => [],
            'BranchModel' => [],
            'NotificationModel' => [],
        ];
    }
}

