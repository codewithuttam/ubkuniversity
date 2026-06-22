<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseStudentControllerTest.php';

/**
 * @runInSeparateProcess
 * @preserveGlobalState disabled
 */
final class DashBoardTest extends ApiStudentControllerBase
{
    private function requireController(): void
    {
        require_once APPPATH . 'controllers/api/student/DashBoard.php';
    }

    public function testConstructorLoadsDependencies(): void
    {
        $this->requireController();
        $controller = $this->makeStudentController(DashBoard::class, $this->options());

        $this->assertInstanceOf(DashBoard::class, $controller);
        $this->assertNotNull($controller->StudentAppModel);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->objOfJwt);
    }

    public function testUpdateTokenSuccessAndMissingToken(): void
    {
        $this->requireController();
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['device_token' => 'abc'], JSON_THROW_ON_ERROR);
        $options['StudentAppModel']['student_common_update'] = true;

        $controller = $this->makeStudentController(DashBoard::class, $options);
        [$output, $thrown] = $this->invokeController($controller, 'update_token');
        $decoded = $this->assertJsonResponse($output, $thrown, 'update_token success');
        $this->assertSame('Success', $decoded['Status'] ?? null, 'Output: ' . $output);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([], JSON_THROW_ON_ERROR);

        $controller = $this->makeStudentController(DashBoard::class, $options);
        [$output, $thrown] = $this->invokeController($controller, 'update_token');
        $decoded = $this->assertJsonResponse($output, $thrown, 'update_token missing token');
        $this->assertSame('Failed ', $decoded['Status'] ?? null, 'Output: ' . $output);
    }

    public function testUpdateTokenReturnsFailedWhenModelUpdateFails(): void
    {
        $this->requireController();
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['device_token' => 'abc'], JSON_THROW_ON_ERROR);
        $options['StudentAppModel']['student_common_update'] = false;

        $controller = $this->makeStudentController(DashBoard::class, $options);
        [$output, $thrown] = $this->invokeController($controller, 'update_token');
        $decoded = $this->assertJsonResponse($output, $thrown, 'update_token model failure');

        $this->assertSame('Failed ', $decoded['Status'] ?? null, 'Output: ' . $output);
    }

    public function testUpdateTokenReturnsUnauthorizedWhenJwtFails(): void
    {
        $this->requireController();
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtExceptionMessage'] = 'invalid token';

        $controller = $this->makeStudentController(DashBoard::class, $options);
        [$output, $thrown] = $this->invokeController($controller, 'update_token');
        $decoded = $this->assertJsonResponse($output, $thrown, 'update_token jwt failure');

        $this->assertFalse($decoded['status'] ?? true, 'Output: ' . $output);
        $this->assertSame('invalid token', $decoded['message'] ?? null, 'Output: ' . $output);
    }

    private function options(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'student', 'ID' => 10, 'branchID' => 3, 'active_session' => 1],
            'StudentAppModel' => ['student_common_update' => true],
            'CommonModel' => [],
        ];
    }
}
