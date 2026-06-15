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

final class TransportRouteTimetableShowdataTest extends TestCase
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
            public function get(string $key) { return $this->options['get'][$key] ?? null; }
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
            public function showalldata(string $table, $id, $branchID)
            {
                $this->calls[] = ['showalldata', $table, $id, $branchID];
                return $this->options['showData'] ?? false;
            }
        };
        return $controller;
    }

    public function testReturnsBadRequestWhenNotGet(): void
    {
        $controller = $this->makeController(['server' => ['REQUEST_METHOD' => 'POST']]);
        ob_start();
        $controller->routeTimetableShowdata();
        $output = ob_get_clean();
        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testReturnsRouteTimetableData(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['id' => 11],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'showData' => ['id' => 11, 'route_id' => 2],
        ]);
        ob_start();
        $controller->routeTimetableShowdata();
        $output = ob_get_clean();
        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Fees type data', $decoded['msg']);
        $this->assertSame(['showalldata', 'vehicle_routes', 11, 12], $controller->CommonModel->calls[0]);
    }

    public function testReturnsNoDataWhenTimetableMissing(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['id' => 11],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'showData' => false,
        ]);
        ob_start();
        $controller->routeTimetableShowdata();
        $output = ob_get_clean();
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('No data found', $decoded['msg']);
    }

    public function testReturnsJwtExceptionMessageWhenDecodeFails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['id' => 11],
            'jwtExceptionMessage' => 'Invalid token',
        ]);
        ob_start();
        $controller->routeTimetableShowdata();
        $output = ob_get_clean();
        $this->assertSame(['status' => false, 'message' => 'Invalid token'], json_decode($output, true));
    }
}

