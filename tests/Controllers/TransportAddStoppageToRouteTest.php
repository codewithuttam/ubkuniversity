<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if (!defined('BAD_REQUEST')) {
    define('BAD_REQUEST', 'BAD REQUEST');
}
if (!defined('REQUIRED_FIELD')) {
    define('REQUIRED_FIELD', 'REQUIRED FIELD');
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

final class TransportAddStoppageToRouteTest extends TestCase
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
            public function post() { return $this->options['post'] ?? []; }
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
            private int $index = 0;
            public function __construct(private array $options) {}
            public function data_insert(string $table, array $data)
            {
                $this->calls[] = ['data_insert', $table, $data];
                $results = $this->options['insertResults'] ?? [false];
                $result = $results[$this->index] ?? end($results);
                $this->index++;
                return $result;
            }
        };

        return $controller;
    }

    public function testReturnsBadRequestWhenNotPost(): void
    {
        $controller = $this->makeController(['server' => ['REQUEST_METHOD' => 'GET']]);
        ob_start();
        $controller->addstoppageToRoute();
        $output = ob_get_clean();
        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testRequiresRouteId(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'post' => ['route_id' => '', 'stoppage' => []],
        ]);
        ob_start();
        $controller->addstoppageToRoute();
        $output = ob_get_clean();
        $decoded = json_decode($output, true);
        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);
    }

    public function testAddsStoppagesSuccessfully(): void
    {
        $params = [
            'route_id' => 5,
            'stoppage' => [
                ['name' => 'Stop A', 'pickTime' => '08:00', 'drop_time' => '15:00'],
                ['name' => 'Stop B', 'pickTime' => '08:30', 'drop_time' => '15:30'],
            ],
        ];
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'post' => $params,
            'insertResults' => [true, true],
        ]);
        ob_start();
        $controller->addstoppageToRoute();
        $output = ob_get_clean();
        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame([$params], $decoded['data']);
        $this->assertCount(2, $controller->CommonModel->calls);
    }

    public function testReturnsFailedWhenFinalInsertFails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'post' => [
                'route_id' => 5,
                'stoppage' => [
                    ['name' => 'Stop A', 'pickTime' => '08:00', 'drop_time' => '15:00'],
                    ['name' => 'Stop B', 'pickTime' => '08:30', 'drop_time' => '15:30'],
                ],
            ],
            'insertResults' => [true, false],
        ]);
        ob_start();
        $controller->addstoppageToRoute();
        $output = ob_get_clean();
        $this->assertSame('Failed', json_decode($output, true)['Status']);
    }

    public function testReturnsInvalidTokenWhenJwtDecodeFails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtExceptionMessage' => 'bad token',
        ]);
        ob_start();
        $controller->addstoppageToRoute();
        $output = ob_get_clean();
        $this->assertSame(['status' => false, 'message' => INVALID_TOKEN], json_decode($output, true));
    }
}

