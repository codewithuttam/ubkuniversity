<?php
declare(strict_types=1);

require_once __DIR__ . '/accounts/AccountsControllerTestBase.php';
require_once APPPATH . 'controllers/api/Batch.php';

final class BatchTest extends AccountsControllerTestBase
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeController(Batch::class, $this->options());

        $this->assertInstanceOf(Batch::class, $controller);
        $this->assertNotNull($controller->BranchModel);
        $this->assertNotNull($controller->BatchModel);
        $this->assertNotNull($controller->SuperAdminModel);
        $this->assertNotNull($controller->AcademyModel);
        $this->assertNotNull($controller->CommonModel);
    }

    public function testAssignBatchTimeRejectsInvalidRequestMethod(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makeController(Batch::class, $options), 'assignBatchTime');
        $decoded = $this->assertJsonResponse($output, $thrown, 'assignBatchTime invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testFindBatchByClassReturnsSuccessAndNoData(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makeController(Batch::class, $options), 'findbatchByClass');
        $decoded = $this->assertJsonResponse($output, $thrown, 'findbatchByClass success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(1, $decoded['data']);

        $options['BatchModel']['fetchbatchbyClass'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(Batch::class, $options), 'findbatchByClass');
        $decoded = $this->assertJsonResponse($output, $thrown, 'findbatchByClass no data');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    private function options(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['class_id' => 9],
            'post' => [],
            'jwtData' => ['role' => 'school', 'ID' => 4, 'branchID' => 4, 'active_session' => 2025],
            'BatchModel' => [
                'fetchbatchbyClass' => [
                    ['id' => 1, 'label' => 'Morning'],
                ],
            ],
        ];
    }
}
