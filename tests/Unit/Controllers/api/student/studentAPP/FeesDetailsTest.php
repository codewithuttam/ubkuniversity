<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseStudentAppTest.php';
require_once APPPATH . 'controllers/api/student/studentAPP/FeesDetails.php';

final class FeesDetailsTest extends StudentAppControllerBase
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeStudentController(FeesDetails::class, $this->options());

        $this->assertInstanceOf(FeesDetails::class, $controller);
        $this->assertNotNull($controller->FeesCollectionModel);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->objOfJwt);
    }

    private function options(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'student', 'ID' => 10, 'branchID' => 2, 'active_session' => 1],
            'FeesCollectionModel' => [],
            'CommonModel' => [],
        ];
    }
}

