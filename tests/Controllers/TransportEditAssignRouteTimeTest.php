<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if (!defined('BAD_REQUEST')) {
    define('BAD_REQUEST', 'BAD REQUEST');
}
if (!defined('INVALID_TOKEN')) {
    define('INVALID_TOKEN', 'INVALID TOKEN');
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

final class TransportEditAssignRouteTimeTest extends TestCase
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
            public function post(string $key) { return $this->options['post'][$key] ?? null; }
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
        $controller = $this->makeController(['server' => ['REQUEST_METHOD' => 'GET']]);
        ob_start();
        $controller->editAssignRouteTime();
        $output = ob_get_clean();
        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testUpdatesAssignedRouteTimeSuccessfully(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'post' => [
                'id' => 9,
                'route_id' => 1,
                'driver_id' => 2,
                'vehicle_id' => 3,
                'start_time' => '08:00',
                'drop_time' => '15:00',
                'type' => 'drop',
            ],
            'updateResult' => true,
        ]);
        ob_start();
        $controller->editAssignRouteTime();
        $output = ob_get_clean();
        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Route Time Assigned Successfully', $decoded['msg']);
        $this->assertSame(['data_update', 'vehicle_routes', $decoded['data'][0], ['id' => 9]], $controller->CommonModel->calls[0]);
    }

    public function testReturnsFailedWhenUpdateFails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'post' => [
                'id' => 9,
                'route_id' => 1,
                'driver_id' => 2,
                'vehicle_id' => 3,
                'start_time' => '08:00',
                'drop_time' => '15:00',
                'type' => 'drop',
            ],
            'updateResult' => false,
        ]);
        ob_start();
        $controller->editAssignRouteTime();
        $output = ob_get_clean();
        $decoded = json_decode($output, true);
        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
        $this->assertSame('please try again latter', $decoded['msg']);
    }

    public function testReturnsInvalidTokenWhenJwtDecodeFails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtExceptionMessage' => 'bad token',
        ]);
        ob_start();
        $controller->editAssignRouteTime();
        $output = ob_get_clean();
        $this->assertSame(['status' => false, 'message' => INVALID_TOKEN], json_decode($output, true));
    }
}

