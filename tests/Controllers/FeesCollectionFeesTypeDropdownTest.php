<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if (!defined('BAD_REQUEST')) {
    define('BAD_REQUEST', 'BAD REQUEST');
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

final class FeesCollectionFeesTypeDropdownTest extends TestCase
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

        $controller->FeesCollectionModel = new class($options) {
            public array $calls = [];
            private array $options;

            public function __construct(array $options)
            {
                $this->options = $options;
            }

            public function getfeestype(int $branchId)
            {
                $this->calls[] = ['getfeestype', $branchId];
                return $this->options['feesTypeResult'] ?? false;
            }
        };

        return $controller;
    }

    public function testReturnsBadRequestWhenNotGet(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        ob_start();
        $controller->feesTypeDropdown();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], $decoded);
    }

    public function testReturnsDropdownDataForEmployeeBranch(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'feesTypeResult' => [
                ['id' => 1, 'type' => 'Tuition'],
                ['id' => 2, 'type' => 'Transport'],
            ],
        ]);

        ob_start();
        $controller->feesTypeDropdown();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertCount(2, $decoded);
        $this->assertSame(1, $decoded[0]['id']);
        $this->assertSame('Tuition', $decoded[0]['type']);
        $this->assertSame(2, $decoded[1]['id']);
        $this->assertSame('Transport', $decoded[1]['type']);

        $calls = $controller->FeesCollectionModel->calls;
        $this->assertCount(1, $calls);
        $this->assertSame('getfeestype', $calls[0][0]);
        $this->assertSame(99, $calls[0][1]);
    }

    public function testReturnsEmptyArrayWhenNoDropdownDataFound(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'feesTypeResult' => false,
        ]);

        ob_start();
        $controller->feesTypeDropdown();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame([], $decoded);

        $calls = $controller->FeesCollectionModel->calls;
        $this->assertCount(1, $calls);
        $this->assertSame(12, $calls[0][1]);
    }

    public function testReturns401WhenJwtDecodeThrowsException(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->feesTypeDropdown();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame(false, $decoded['status']);
        $this->assertSame('Invalid token', $decoded['message']);
    }
}
