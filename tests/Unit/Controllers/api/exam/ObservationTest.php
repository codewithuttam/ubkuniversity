<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseExamControllerTest.php';
require_once APPPATH . 'controllers/api/exam/Observation.php';

final class ObservationTest extends BaseExamControllerTest
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeExamController(Observation::class, $this->options());

        $this->assertInstanceOf(Observation::class, $controller);
        $this->assertNotNull($controller->ExamModel);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->BranchModel);
        $this->assertNotNull($controller->AttendaceModel);
        $this->assertNotNull($controller->objOfJwt);
    }

    public function testAddObservationTypeSuccessAndRequiredFieldFailure(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtData'] = ['branchID' => 2, 'title' => 'Discipline', 'remarks' => 'ok'];
        $options['CommonModel']['data_insert'] = 7;

        $controller = $this->makeExamController(Observation::class, $options);
        [$output, $thrown] = $this->invokeController($controller, 'addObservationType');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addObservationType success');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(7, $decoded['data']['id']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtData'] = ['branchID' => 2, 'title' => '', 'remarks' => 'x'];

        $controller = $this->makeExamController(Observation::class, $options);
        [$output, $thrown] = $this->invokeController($controller, 'addObservationType');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addObservationType required');
        $this->assertSame('failed', strtolower((string) $decoded['Status']));
    }

    private function options(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['branchID' => 1, 'title' => 'X', 'remarks' => 'Y'],
            'CommonModel' => ['data_insert' => 1],
            'ExamModel' => [],
            'BranchModel' => [],
            'AttendaceModel' => [],
        ];
    }
}

