<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if (!defined('BAD_REQUEST')) {
    define('BAD_REQUEST', 'BAD REQUEST');
}
if (!defined('REQUIRED_FIELD')) {
    define('REQUIRED_FIELD', 'REQUIRED FIELD');
}
if (!defined('PLEASE_TRY_AGAIN')) {
    define('PLEASE_TRY_AGAIN', 'PLEASE TRY AGAIN');
}

if (!class_exists('CI_Controller', false)) {
    class CI_Controller
    {
        public $load;
        private array $dynamic = [];

        public function __construct()
        {
            $this->load = new class {
                public function model(string $name): void {}
                public function helper(string $name): void {}
                public function database(string $name = '', bool $return = false) { return null; }
            };
        }

        public function __set(string $name, $value): void
        {
            $this->dynamic[$name] = $value;
        }

        public function __get(string $name)
        {
            return $this->dynamic[$name] ?? null;
        }
    }
}

final class FeesCollectionEditFeesTypeTest extends TestCase
{
    private function makeController(array $options): FeesCollection
    {
        if (!class_exists(FeesCollection::class, false)) {
            require APPPATH . 'controllers/api/branchapi/FeesCollection.php';
        }

        $controller = new FeesCollection();

        $controller->input = new class($options) {
            private array $options;

            public function __construct(array $options)
            {
                $this->options = $options;
            }

            public function server(string $key)
            {
                return $this->options['server'][$key] ?? null;
            }

            public function request_headers(): array
            {
                return $this->options['headers'] ?? [];
            }

            public function post(?string $key = null)
            {
                $post = $this->options['post'] ?? [];

                if ($key === null) {
                    return $post;
                }

                return $post[$key] ?? null;
            }
        };

        $controller->objOfJwt = new class($options) {
            private array $options;

            public function __construct(array $options)
            {
                $this->options = $options;
            }

            public function DecodeToken($token)
            {
                if (!empty($this->options['jwtExceptionMessage'])) {
                    throw new Exception((string) $this->options['jwtExceptionMessage']);
                }

                return $this->options['jwtData'] ?? [];
            }
        };

        $controller->CommonModel = new class($options) {
            public array $calls = [];
            private array $options;

            public function __construct(array $options)
            {
                $this->options = $options;
            }

            public function data_update(string $table, array $data, array $where)
            {
                $this->calls[] = ['data_update', $table, $data, $where];
                return $this->options['updateResult'] ?? false;
            }
        };

        return $controller;
    }

    public function testReturnsBadRequestWhenNotPost(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        ob_start();
        $controller->editfeesType();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], $decoded);
    }

    public function testRequiresNameAndDuration(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => [
                'id' => 9,
                'name' => '',
                'duration' => '',
            ],
        ]);

        ob_start();
        $controller->editfeesType();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);
    }

    public function testUpdatesFeesTypeAndReturnsUpdatedData(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'post' => [
                'id' => 9,
                'name' => 'Transport',
                'duration' => 'Yearly',
                'code' => 'TRN',
                'description' => 'Updated fee',
            ],
            'updateResult' => true,
        ]);

        ob_start();
        $controller->editfeesType();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Fees type updated Successfully', $decoded['msg']);
        $this->assertSame(9, $decoded['data'][0]['id']);
        $this->assertSame('Transport', $decoded['data'][0]['type']);
        $this->assertSame('Yearly', $decoded['data'][0]['fees_duration']);
        $this->assertSame('TRN', $decoded['data'][0]['code']);
        $this->assertSame('Updated fee', $decoded['data'][0]['description']);

        $calls = $controller->CommonModel->calls;
        $this->assertCount(1, $calls);
        $this->assertSame('data_update', $calls[0][0]);
        $this->assertSame('feetype', $calls[0][1]);
        $this->assertSame(['id' => 9], $calls[0][3]);
    }

    public function testReturns500WhenUpdateFails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'post' => [
                'id' => 9,
                'name' => 'Transport',
                'duration' => 'Monthly',
            ],
            'updateResult' => false,
        ]);

        ob_start();
        $controller->editfeesType();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
        $this->assertSame(PLEASE_TRY_AGAIN, $decoded['msg']);
    }

    public function testReturns401WhenJwtDecodeThrowsException(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'post' => [
                'id' => 9,
                'name' => 'Transport',
                'duration' => 'Monthly',
            ],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->editfeesType();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame(false, $decoded['status']);
        $this->assertSame('Invalid token', $decoded['message']);
    }
}
