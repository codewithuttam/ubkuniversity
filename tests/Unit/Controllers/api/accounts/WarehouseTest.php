<?php
declare(strict_types=1);

require_once __DIR__ . '/AccountsControllerTestBase.php';
require_once APPPATH . 'controllers/api/accounts/Warehouse.php';

final class WarehouseTest extends AccountsControllerTestBase
{
    public function testConstructorSmoke(): void
    {
        $controller = $this->makeController(Warehouse::class, $this->options());
        $this->assertInstanceOf(Warehouse::class, $controller);
        $this->assertNotNull($controller->CommonModel);
    }

    public function testAddListEditFetchAndRemoveSuccess(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        [$output, $thrown] = $this->invokeController($this->makeController(Warehouse::class, $options), 'add');
        $this->assertJsonResponse($output, $thrown, 'add success');

        [$output, $thrown] = $this->invokeController($this->makeController(Warehouse::class, $this->options()), 'list');
        $this->assertJsonResponse($output, $thrown, 'list success');

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        [$output, $thrown] = $this->invokeController($this->makeController(Warehouse::class, $options), 'edit');
        $this->assertJsonResponse($output, $thrown, 'edit success');

        [$output, $thrown] = $this->invokeController($this->makeController(Warehouse::class, $this->options()), 'fetchbyid');
        $this->assertJsonResponse($output, $thrown, 'fetchbyid success');

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'DELETE';
        [$output, $thrown] = $this->invokeController($this->makeController(Warehouse::class, $options), 'remove', [1]);
        $this->assertJsonResponse($output, $thrown, 'remove success');
    }

    public function testValidationEmptyResultsJwtFailureAndInvalidPage(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['post']['title'] = '';
        $options['post']['id'] = '';
        [$output, $thrown] = $this->invokeController($this->makeController(Warehouse::class, $options), 'edit');
        $decoded = $this->assertJsonResponse($output, $thrown, 'edit required');
        $this->assertSame('failed', strtolower((string) ($decoded['Status'] ?? '')));

        $options = $this->options();
        $options['CommonModel']['getTotalRows'] = 0;
        [$output, $thrown] = $this->invokeController($this->makeController(Warehouse::class, $options), 'list');
        $decoded = $this->assertJsonResponse($output, $thrown, 'list empty');
        $this->assertSame('Failed', $decoded['Status']);

        $options = $this->options();
        $options['jwtExceptionMessage'] = 'INVALID TOKEN';
        [$output, $thrown] = $this->invokeController($this->makeController(Warehouse::class, $options), 'fetchbyid');
        $this->assertJsonResponse($output, $thrown, 'fetchbyid jwt failure');

        $options = $this->options();
        $options['get']['page'] = 0;
        [$output, $thrown] = $this->invokeController($this->makeController(Warehouse::class, $options), 'list');
        $decoded = $this->assertJsonResponse($output, $thrown, 'list invalid page');
        $this->assertSame('Failed', $decoded['Status']);
    }

    private function options(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['id' => 1, 'page' => 1, 'per_page' => 10],
            'post' => ['id' => 1, 'title' => 'Main Warehouse', 'description' => 'Primary'],
            'jwtData' => ['role' => 'school', 'ID' => 2, 'branchID' => 2],
            'StoreModel' => [],
            'CommonModel' => [
                'data_insert' => 1,
                'data_update' => true,
                'fetch_all_table_new' => [['id' => 1, 'title' => 'Main Warehouse']],
                'data_remove' => true,
                'getTotalRows' => 4,
                'fetchfrontofficetable' => [['id' => 1, 'title' => 'Main Warehouse']],
            ],
        ];
    }
}
