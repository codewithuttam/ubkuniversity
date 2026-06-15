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
        public function __set(string $name, $value): void { $this->dynamic[$name] = $value; }
        public function __get(string $name) { return $this->dynamic[$name] ?? null; }
    }
}

final class TransportDriverDropdownTest extends TestCase
{
    private function makeController(array $options): Transport
    {
        if (!class_exists(Transport::class, false)) {
            require APPPATH . 'controllers/api/branchapi/Transport.php';
        }
        $controller = new Transport();
        $controller->input = new class($options) {
            public function __construct(private array $options) {}
            public function server(string $key) { return $this->options['server'][$key] ?? null; }
            public function request_headers(): array { return $this->options['headers'] ?? []; }
        };
        $controller->objOfJwt = new class($options) {
            public function __construct(private array $options) {}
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
            public function __construct(private array $options) {}
            public function commonDropdown(string $table, array $where, string $fields)
            {
                $this->calls[] = ['commonDropdown', $table, $where, $fields];
                return $this->options['dropdownData'] ?? false;
            }
        };
        return $controller;
    }

    public function testReturnsBadRequestWhenNotGet(): void
    {
        $controller = $this->makeController(['server' => ['REQUEST_METHOD' => 'POST']]);
        ob_start();
        $controller->driverDropdown();
        $output = ob_get_clean();
        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testReturnsDriverDropdownData(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'dropdownData' => [['value' => 1, 'label' => 'Driver One']],
        ]);
        ob_start();
        $controller->driverDropdown();
        $output = ob_get_clean();
        $this->assertSame([['value' => 1, 'label' => 'Driver One']], json_decode($output, true));
    }

    public function testReturnsEmptyArrayWhenNoDropdownDataFound(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'dropdownData' => false,
        ]);
        ob_start();
        $controller->driverDropdown();
        $output = ob_get_clean();
        $this->assertSame([], json_decode($output, true));
    }

    public function testReturnsJwtExceptionMessageWhenDecodeFails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtExceptionMessage' => 'Invalid token',
        ]);
        ob_start();
        $controller->driverDropdown();
        $output = ob_get_clean();
        $this->assertSame(['status' => false, 'message' => 'Invalid token'], json_decode($output, true));
    }
}

