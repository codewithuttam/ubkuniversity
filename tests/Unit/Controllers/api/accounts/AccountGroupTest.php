<?php
declare(strict_types=1);

require_once __DIR__ . '/AccountsControllerTestBase.php';
require_once APPPATH . 'controllers/api/accounts/AccountGroup.php';

final class AccountGroupTest extends AccountsControllerTestBase
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeController(AccountGroup::class, $this->options());
        $this->assertInstanceOf(AccountGroup::class, $controller);
        $this->assertNotNull($controller->AccountGroupModel);
        $this->assertNotNull($controller->form_validation);
    }

    public function testIndexSuccessWithPagination(): void
    {
        $options = $this->options();
        $options['AccountGroupModel'] = [
            'get_account_groups' => [['id' => 5, 'name' => 'Assets']],
            'get_total_rows' => 21,
        ];
        [$output, $thrown] = $this->invokeController($this->makeController(AccountGroup::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'index success');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(3, $decoded['data']['pagination']['current_page']);
    }

    public function testIndexUnauthorizedWhenJwtFails(): void
    {
        $options = $this->options();
        $options['jwtExceptionMessage'] = 'Unauthorized';
        [$output, $thrown] = $this->invokeController($this->makeController(AccountGroup::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'index unauthorized');
        $this->assertSame('Failed', $decoded['Status']);
    }

    public function testViewSuccessAndNotFound(): void
    {
        $options = $this->options();
        $options['AccountGroupModel'] = ['get_account_group_by_id' => ['id' => 9, 'name' => 'Income']];
        [$output, $thrown] = $this->invokeController($this->makeController(AccountGroup::class, $options), 'view', [9]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'view success');
        $this->assertSame('Success', $decoded['Status']);

        $options['AccountGroupModel'] = ['get_account_group_by_id' => false];
        [$output, $thrown] = $this->invokeController($this->makeController(AccountGroup::class, $options), 'view', [404]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'view not found');
        $this->assertSame('Failed', $decoded['Status']);
    }

    public function testSaveValidationFailureAndSuccess(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['form_validation_run'] = false;
        $options['validation_errors'] = 'Name is required';
        [$output, $thrown] = $this->invokeController($this->makeController(AccountGroup::class, $options), 'save');
        $decoded = $this->assertJsonResponse($output, $thrown, 'save validation');
        $this->assertSame('Failed', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['AccountGroupModel'] = [
            'insert_account_group' => 11,
            'get_account_group_by_id' => ['id' => 11, 'name' => 'Liability'],
        ];
        [$output, $thrown] = $this->invokeController($this->makeController(AccountGroup::class, $options), 'save');
        $decoded = $this->assertJsonResponse($output, $thrown, 'save success');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(11, $decoded['data']['account_group']['id']);
    }

    public function testUpdateNotFoundSystemAndSuccess(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['AccountGroupModel'] = ['get_account_group_by_id' => false];
        [$output, $thrown] = $this->invokeController($this->makeController(AccountGroup::class, $options), 'update', [7]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'update not found');
        $this->assertSame('Failed', $decoded['Status']);

        $options['AccountGroupModel'] = ['get_account_group_by_id' => ['id' => 7, 'is_system' => 1]];
        [$output, $thrown] = $this->invokeController($this->makeController(AccountGroup::class, $options), 'update', [7]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'update system');
        $this->assertSame('Failed', $decoded['Status']);

        $options['AccountGroupModel'] = [
            'get_account_group_by_id' => ['id' => 7, 'is_system' => 0, 'name' => 'Updated'],
            'update_account_group' => true,
        ];
        [$output, $thrown] = $this->invokeController($this->makeController(AccountGroup::class, $options), 'update', [7]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'update success');
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testDeleteForbiddenAndSuccess(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'DELETE';
        $options['AccountGroupModel'] = ['delete_account_group' => false];
        [$output, $thrown] = $this->invokeController($this->makeController(AccountGroup::class, $options), 'delete', [8]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'delete forbidden');
        $this->assertSame('Failed', $decoded['Status']);

        $options['AccountGroupModel'] = ['delete_account_group' => true];
        [$output, $thrown] = $this->invokeController($this->makeController(AccountGroup::class, $options), 'delete', [8]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'delete success');
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testInvalidRequestReturnsBadRequest(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        [$output, $thrown] = $this->invokeController($this->makeController(AccountGroup::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'invalid request');
        $this->assertSame(400, $decoded['status']);
    }

    private function options(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['page' => 3, 'per_page' => 10],
            'post' => ['name' => 'Assets', 'nature' => 'asset', 'parent_id' => 1],
            'json' => ['name' => 'Assets', 'nature' => 'asset', 'parent_id' => 1],
            'jwtData' => ['role' => 'school', 'ID' => 12, 'branchID' => 9],
            'AccountGroupModel' => [
                'get_account_groups' => [],
                'get_total_rows' => 0,
                'get_account_group_by_id' => ['id' => 1, 'is_system' => 0, 'name' => 'Assets'],
                'insert_account_group' => 1,
                'update_account_group' => true,
                'delete_account_group' => true,
            ],
        ];
    }

    protected function makeController(string $className, array $options = []): object
    {
        $options = array_replace_recursive($this->options(), $options);
        $options['server']['REQUEST_METHOD'] = $options['server']['REQUEST_METHOD'] ?? 'GET';

        return parent::makeController($className, $options);
    }
}
