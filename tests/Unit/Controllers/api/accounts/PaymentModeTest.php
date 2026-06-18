<?php
declare(strict_types=1);

require_once __DIR__ . '/AccountsControllerTestBase.php';
require_once APPPATH . 'controllers/api/accounts/PaymentMode.php';

final class PaymentModeTest extends AccountsControllerTestBase
{
    public function testConstructorSmoke(): void
    {
        $controller = $this->makeController(PaymentMode::class, $this->options());
        $this->assertInstanceOf(PaymentMode::class, $controller);
        $this->assertNotNull($controller->AccountGroupModel);
    }

    public function testIndexSuccessAndUnauthorized(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentMode::class, $this->options()), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'index success');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->options();
        $options['jwtExceptionMessage'] = 'Unauthorized';
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentMode::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'index unauthorized');
        $this->assertSame('Failed', $decoded['Status']);
    }

    public function testViewSuccessAndNotFound(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentMode::class, $this->options()), 'view', [2]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'view success');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->options();
        $options['AccountGroupModel']['get_payment_mode_by_id'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentMode::class, $options), 'view', [404]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'view missing');
        $this->assertSame('Failed', $decoded['Status']);
    }

    public function testSaveValidationFailureAndSuccess(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['form_validation_run'] = false;
        $options['validation_errors'] = 'Name required';
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentMode::class, $options), 'save');
        $decoded = $this->assertJsonResponse($output, $thrown, 'save validation');
        $this->assertSame('Failed', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['AccountGroupModel'] = [
            'insert_payment_mode' => 5,
            'get_payment_mode_by_id' => ['id' => 5, 'name' => 'UPI'],
        ];
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentMode::class, $options), 'save');
        $decoded = $this->assertJsonResponse($output, $thrown, 'save success');
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testUpdateMissingAndSuccess(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['AccountGroupModel']['get_payment_mode_by_id'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentMode::class, $options), 'update', [8]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'update missing');
        $this->assertSame('Failed', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentMode::class, $options), 'update', [8]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'update success');
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testDeleteAndInvalidRequest(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'DELETE';
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentMode::class, $options), 'delete', [3]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'delete success');
        $this->assertSame('Success', $decoded['Status']);

        [$output, $thrown] = $this->invokeController($this->makeController(PaymentMode::class, $this->options()), 'delete', [3]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'delete invalid request');
        $this->assertSame(400, $decoded['status']);
    }

    private function options(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'post' => ['name' => 'Cash', 'status' => 'active'],
            'json' => ['name' => 'Cash', 'status' => 'active'],
            'jwtData' => ['role' => 'school', 'ID' => 1, 'branchID' => 1],
            'AccountGroupModel' => [
                'get_payment_modes' => [['id' => 1, 'name' => 'Cash']],
                'get_payment_mode_by_id' => ['id' => 2, 'name' => 'Bank'],
                'insert_payment_mode' => 2,
                'update_payment_mode' => true,
                'delete_payment_mode' => true,
            ],
        ];
    }
}
