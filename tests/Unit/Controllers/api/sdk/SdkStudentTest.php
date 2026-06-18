<?php
declare(strict_types=1);

require_once __DIR__ . '/SdkControllerTestBase.php';
require_once APPPATH . 'controllers/api/sdk/SdkStudent.php';

final class SdkStudentTest extends SdkControllerTestBase
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeSdkController(SdkStudent::class, $this->options());
        $this->assertInstanceOf(SdkStudent::class, $controller);
        $this->assertNotNull($controller->StudentModel);
        $this->assertNotNull($controller->MenuModel);
    }

    public function testAddStudentBranches(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'GET';
        [$output, $thrown] = $this->invokeController($this->makeSdkController(SdkStudent::class, $options), 'addstudent');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addstudent invalid method');
        $this->assertSame(400, $decoded['status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        [$output, $thrown] = $this->invokeController($this->makeSdkController(SdkStudent::class, $options), 'addstudent');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addstudent success male');
        $this->assertSame('Success', $decoded['Status']);

        $options['rawInput'] = json_encode([
            'id' => 5,
            'gender' => 'F',
            'roll_no' => '2',
            'firstname' => 'Jane',
            'lastname' => 'Doe',
            'admission_date' => '2025-01-10',
            'session_id' => 2025,
            'class_id' => 1,
            'section_id' => 2,
        ], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeSdkController(SdkStudent::class, $options), 'addstudent');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addstudent success female');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtData'] = ['role' => 'employee', 'ID' => 2, 'branchID' => 18];
        $options['rawInput'] = json_encode([], JSON_THROW_ON_ERROR);
        $options['post'] = [
            'id' => 5,
            'gender' => 'M',
            'roll_no' => '1',
            'firstname' => 'John',
            'lastname' => 'Doe',
            'admission_date' => '2025-01-10',
            'session_id' => 2025,
            'class_id' => 1,
            'section_id' => 2,
        ];
        [$output, $thrown] = $this->invokeController($this->makeSdkController(SdkStudent::class, $options), 'addstudent');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addstudent employee fallback');
        $this->assertSame('Success', $decoded['Status']);

        $options['StudentModel']['addStudentsdk'] = false;
        [$output, $thrown] = $this->invokeController($this->makeSdkController(SdkStudent::class, $options), 'addstudent');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addstudent failure');
        $this->assertSame('failed', strtolower((string) $decoded['Status']));

        $options['jwtExceptionMessage'] = 'JWT failed';
        [$output, $thrown] = $this->invokeController($this->makeSdkController(SdkStudent::class, $options), 'addstudent');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addstudent jwt failure');
        $this->assertSame('JWT failed', $decoded['message']);
    }

    public function testUpdateStudentBranches(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['id' => '', 'roll_no' => ''], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeSdkController(SdkStudent::class, $options), 'updatestudent');
        $decoded = $this->assertJsonResponse($output, $thrown, 'updatestudent required');
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        [$output, $thrown] = $this->invokeController($this->makeSdkController(SdkStudent::class, $options), 'updatestudent');
        $decoded = $this->assertJsonResponse($output, $thrown, 'updatestudent success');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtData'] = ['role' => 'employee', 'ID' => 2, 'branchID' => 18];
        $options['rawInput'] = json_encode([], JSON_THROW_ON_ERROR);
        $options['post'] = [
            'id' => 5,
            'gender' => 'F',
            'roll_no' => '1',
            'firstname' => 'Jane',
            'lastname' => 'Doe',
            'admission_date' => '2025-01-10',
            'session_id' => 2025,
            'class_id' => 1,
            'section_id' => 2,
        ];
        [$output, $thrown] = $this->invokeController($this->makeSdkController(SdkStudent::class, $options), 'updatestudent');
        $decoded = $this->assertJsonResponse($output, $thrown, 'updatestudent employee female fallback');
        $this->assertSame('Success', $decoded['Status']);

        $options['jwtExceptionMessage'] = 'student invalid';
        [$output, $thrown] = $this->invokeController($this->makeSdkController(SdkStudent::class, $options), 'updatestudent');
        $decoded = $this->assertJsonResponse($output, $thrown, 'updatestudent jwt failure');
        $this->assertSame('student invalid', $decoded['message']);
    }

    public function testStudentBulkAddBranches(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'GET';
        [$output, $thrown] = $this->invokeController($this->makeSdkController(SdkStudent::class, $options), 'studentBulkAdd');
        $decoded = $this->assertJsonResponse($output, $thrown, 'studentBulkAdd invalid method');
        $this->assertSame(400, $decoded['status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        [$output, $thrown] = $this->invokeController($this->makeSdkController(SdkStudent::class, $options), 'studentBulkAdd');
        $decoded = $this->assertJsonResponse($output, $thrown, 'studentBulkAdd success');
        $this->assertSame('Success', $decoded['msg']);

        $options['MenuModel_throws'] = ['getMenuList' => 'menu failure'];
        [$output, $thrown] = $this->invokeController($this->makeSdkController(SdkStudent::class, $options), 'studentBulkAdd');
        $decoded = $this->assertJsonResponse($output, $thrown, 'studentBulkAdd exception');
        $this->assertSame('menu failure', $decoded['msg']);
    }

    private function options(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 18, 'branchID' => 18],
            'rawInput' => json_encode([
                'id' => 5,
                'gender' => 'M',
                'roll_no' => '1',
                'firstname' => 'John',
                'lastname' => 'Doe',
                'admission_date' => '2025-01-10',
                'session_id' => 2025,
                'class_id' => 1,
                'section_id' => 2,
            ], JSON_THROW_ON_ERROR),
            'StudentModel' => [
                'addStudentsdk' => ['student_id' => 5],
                'updateStudentSdk' => ['student_id' => 5],
            ],
            'MenuModel' => [
                'getMenuList' => [['menu_id' => 1, 'label' => 'Import']],
                'getSubmenulist' => [['menu_id' => 2, 'label' => 'Template']],
            ],
        ];
    }
}
