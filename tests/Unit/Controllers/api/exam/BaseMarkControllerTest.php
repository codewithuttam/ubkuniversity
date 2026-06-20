<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseExamControllerTest.php';

abstract class BaseMarkControllerTest extends BaseExamControllerTest
{
    protected function setUp(): void
    {
        parent::setUp();

        $GLOBALS['exam_helper_results'] = [
            'calculateTotalsForSubjectType' => [
                'Main' => ['theory' => 300, 'assessment' => 50, 'total' => 350],
                'Additional' => ['theory' => 50, 'assessment' => 10, 'total' => 60],
            ],
            'coscholastic_category' => [],
            'calculateGrade' => [
                ['from' => 0, 'to' => 32, 'grade' => 'F'],
                ['from' => 33, 'to' => 59, 'grade' => 'C'],
                ['from' => 60, 'to' => 79, 'grade' => 'B'],
                ['from' => 80, 'to' => 100, 'grade' => 'A'],
            ],
            'default_grade' => 'A',
        ];
        $GLOBALS['exam_helper_callbacks'] = [];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['exam_helper_results'], $GLOBALS['exam_helper_callbacks']);
        parent::tearDown();
    }

    protected function baseOptions(string $method = 'GET'): array
    {
        return [
            'server' => ['REQUEST_METHOD' => $method],
            'headers' => ['Authorization' => 'Bearer mark-token'],
            'get' => [
                'page' => 1,
                'per_page' => 10,
                'class_id' => 11,
                'section_id' => 3,
                'exam_id' => 201,
                'session_id' => 2025,
                'student_id' => 101,
            ],
            'post' => [],
            'jwtData' => ['role' => 'school', 'ID' => 5, 'branchID' => 9, 'active_session' => 2025],
        ];
    }

    protected function makeMarkController(array $overrides = []): object
    {
        return $this->makeExamController(Mark::class, $this->mergeOptions($this->baseOptions(), $overrides));
    }

    protected function invokeMark(string $method, array $overrides = [], array $args = []): array
    {
        $controller = $this->makeMarkController($overrides);
        http_response_code(200);
        [$output, $thrown] = $this->invokeController($controller, $method, $args);
        $decoded = $this->assertJsonResponse($output, $thrown, Mark::class . '::' . $method);

        return [$decoded, $controller, http_response_code(), $thrown, $output];
    }

    protected function invokeMarkRaw(string $method, array $overrides = [], array $args = []): array
    {
        $controller = $this->makeMarkController($overrides);
        http_response_code(200);
        [$output, $thrown] = $this->invokeController($controller, $method, $args);

        return [$output, $controller, http_response_code(), $thrown];
    }

    protected function invokePrivateStudentExamMarks(array $overrides = [], array $args = [5, 101, 201, 2025]): array
    {
        $controller = $this->makeMarkController($overrides);
        $method = new ReflectionMethod(Mark::class, 'getstudentExammarks');
        $method->setAccessible(true);

        return [$method->invokeArgs($controller, $args), $controller];
    }
}
