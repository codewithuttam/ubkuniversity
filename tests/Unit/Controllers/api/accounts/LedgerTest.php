<?php
declare(strict_types=1);

require_once __DIR__ . '/AccountsControllerTestBase.php';
require_once APPPATH . 'controllers/api/accounts/Ledger.php';

final class LedgerTest extends AccountsControllerTestBase
{
    public function testConstructorSmoke(): void
    {
        $controller = $this->makeController(Ledger::class, $this->options());
        $this->assertInstanceOf(Ledger::class, $controller);
        $this->assertNotNull($controller->AccountGroupModel);
    }

    public function testIndexSuccessWithFilters(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeController(Ledger::class, $this->options()), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'index success');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(2, $decoded['data']['pagination']['current_page']);
    }

    public function testViewSuccessAndMissing(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeController(Ledger::class, $this->options()), 'view', [4]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'view success');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->options();
        $options['AccountGroupModel']['get_account_ledger_by_id'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(Ledger::class, $options), 'view', [404]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'view missing');
        $this->assertSame('Failed', $decoded['Status']);
    }

    public function testSaveValidationFailureAndSuccess(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['form_validation_run'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(Ledger::class, $options), 'save');
        $decoded = $this->assertJsonResponse($output, $thrown, 'save validation');
        $this->assertSame('Failed', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['AccountGroupModel'] = [
            'insert_account_ledger' => 7,
            'get_account_ledger_by_id' => ['id' => 7, 'is_system' => 0, 'name' => 'Cash'],
        ];
        [$output, $thrown] = $this->invokeController($this->makeController(Ledger::class, $options), 'save');
        $decoded = $this->assertJsonResponse($output, $thrown, 'save success');
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testUpdateNotFoundSystemAndSuccess(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['AccountGroupModel']['get_account_ledger_by_id'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(Ledger::class, $options), 'update', [2]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'update missing');
        $this->assertSame('Failed', $decoded['Status']);

        $options['AccountGroupModel']['get_account_ledger_by_id'] = ['id' => 2, 'is_system' => 1];
        [$output, $thrown] = $this->invokeController($this->makeController(Ledger::class, $options), 'update', [2]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'update forbidden');
        $this->assertSame('Failed', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        [$output, $thrown] = $this->invokeController($this->makeController(Ledger::class, $options), 'update', [2]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'update success');
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testDeleteDropdownUnauthorizedAndInvalidRequest(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'DELETE';
        $options['AccountGroupModel']['delete_account_ledger'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(Ledger::class, $options), 'delete', [3]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'delete forbidden');
        $this->assertSame('Failed', $decoded['Status']);

        [$output, $thrown] = $this->invokeController($this->makeController(Ledger::class, $this->options()), 'dropdown');
        $decoded = $this->assertJsonResponse($output, $thrown, 'dropdown success');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->options();
        $options['jwtExceptionMessage'] = 'Unauthorized';
        [$output, $thrown] = $this->invokeController($this->makeController(Ledger::class, $options), 'dropdown');
        $decoded = $this->assertJsonResponse($output, $thrown, 'dropdown unauthorized');
        $this->assertSame('Failed', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        [$output, $thrown] = $this->invokeController($this->makeController(Ledger::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'index invalid request');
        $this->assertSame(400, $decoded['status']);
    }

    private function options(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['page' => 2, 'per_page' => 10, 'group_id' => 1, 'nature' => 'asset', 'status' => 'active'],
            'post' => ['group_id' => 1, 'name' => 'Cash', 'opening_balance_type' => 'Dr', 'status' => 'active'],
            'json' => ['group_id' => 1, 'name' => 'Cash', 'opening_balance_type' => 'Dr', 'status' => 'active'],
            'jwtData' => ['role' => 'school', 'ID' => 2, 'branchID' => 2],
            'AccountGroupModel' => [
                'get_account_ledgers' => [['id' => 1, 'name' => 'Cash', 'group_name' => 'Assets']],
                'get_total_rows' => 12,
                'get_account_ledger_by_id' => ['id' => 2, 'is_system' => 0, 'name' => 'Cash'],
                'insert_account_ledger' => 2,
                'update_account_ledger' => true,
                'delete_account_ledger' => true,
            ],
        ];
    }
}
