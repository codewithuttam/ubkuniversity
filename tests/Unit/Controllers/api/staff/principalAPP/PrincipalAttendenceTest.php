<?php
declare(strict_types=1);

require_once __DIR__ . '/BasePrincipalAppTest.php';

/**
 * @runInSeparateProcess
 * @preserveGlobalState disabled
 */
final class PrincipalAttendenceTest extends PrincipalAppControllerBase
{
    private function requireController(): void
    {
        require_once APPPATH . 'controllers/api/staff/principalAPP/Attendence.php';
    }

    public function testConstructorLoadsDependencies(): void
    {
        $this->requireController();
        $controller = $this->makePrincipalController(Attendence::class, $this->options());

        $this->assertInstanceOf(Attendence::class, $controller);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->AttendaceModel);
        $this->assertNotNull($controller->StaffModel);
    }

    private function options(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer principal-token'],
            'jwtData' => ['role' => 'principal', 'ID' => 11, 'branchID' => 4, 'active_session' => 2025],
            'get' => ['month' => '06', 'year' => '2026', 'id' => 22, 'session_id' => 2025],
            'AttendaceModel' => [
                'getAttendenceReportofstaffApp' => [
                    ['date' => '2026-06-01', 'attendance' => 'Present'],
                ],
            ],
            'StaffModel' => [],
            'CommonModel' => [],
        ];
    }
}
