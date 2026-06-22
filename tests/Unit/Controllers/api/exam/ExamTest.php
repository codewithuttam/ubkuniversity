<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseExamControllerTest.php';
require_once APPPATH . 'controllers/api/exam/Exam.php';

final class ExamTest extends BaseExamControllerTest
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeExamController(Exam::class, $this->options());

        $this->assertInstanceOf(Exam::class, $controller);
        $this->assertNotNull($controller->ExamModel);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->BranchModel);
        $this->assertNotNull($controller->AttendaceModel);
        $this->assertNotNull($controller->StudentModel);
        $this->assertNotNull($controller->AcademyModel);
        $this->assertNotNull($controller->objOfJwt);
    }

    public function testEditExamScheduleSuccessAndFailure(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['ExamModel']['editExamSchedule'] = true;
        $controller = $this->makeExamController(Exam::class, $options);

        [$output, $thrown] = $this->invokeController($controller, 'editExamSchedule');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editExamSchedule success');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['ExamModel']['editExamSchedule'] = false;
        $controller = $this->makeExamController(Exam::class, $options);

        [$output, $thrown] = $this->invokeController($controller, 'editExamSchedule');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editExamSchedule failure');
        $this->assertSame('Failed', $decoded['Status']);
    }

    /**
     * @dataProvider simpleExamUpdateMethodsProvider
     */
    public function testSimpleExamUpdateMethodsReturnSuccess(string $method, array $get): void
    {
        $options = $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => $get,
            'CommonModel' => ['data_update' => true],
        ]);
        $controller = $this->makeExamController(Exam::class, $options);

        [$output, $thrown] = $this->invokeController($controller, $method);
        $decoded = $this->assertJsonResponse($output, $thrown, $method . ' success');

        $this->assertSame('Success', $decoded['Status']);
    }

    public static function simpleExamUpdateMethodsProvider(): array
    {
        return [
            'examSlUpdate' => ['examSlUpdate', ['id' => 10, 'slno' => 3]],
            'examSubjectGroup' => ['examSubjectGroup', ['id' => 10, 'group_id' => 7]],
            'examisMainadditional' => ['examisMainadditional', ['id' => 10, 'main_additional' => 'Main']],
        ];
    }

    private function options(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 1, 'branchID' => 1, 'active_session' => 1],
            'ExamModel' => ['editExamSchedule' => true],
            'CommonModel' => [],
            'BranchModel' => [],
            'AttendaceModel' => [],
            'StudentModel' => [],
            'AcademyModel' => [],
        ];
    }
}
