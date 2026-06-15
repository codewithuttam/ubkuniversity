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

final class TransportGetCheckedVehicleDataTest extends TestCase
{
    private function makeController(array $options): Transport
    {
        if (!class_exists(Transport::class, false)) {
            require APPPATH . 'controllers/api/branchapi/Transport.php';
        }

        $controller = new Transport();

        $controller->input = new class($options) {
            public function __construct(private array $options) {}

            public function server(string $key)
            {
                return $this->options['server'][$key] ?? null;
            }

            public function request_headers(): array
            {
                return $this->options['headers'] ?? [];
            }

            public function get(string $key)
            {
                return $this->options['get'][$key] ?? null;
            }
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

        $controller->TransportModel = new class($options) {
            public array $calls = [];

            public function __construct(private array $options) {}

            public function getchechkedVehicleData($branchID, $routeID)
            {
                $this->calls[] = ['getchechkedVehicleData', $branchID, $routeID];
                return $this->options['checkedVehicleData'] ?? false;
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
        $controller->getchechkedVehicleData();
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testReturnsCheckedVehicleData(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['route_id' => 7, 'session_id' => 2026],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'checkedVehicleData' => [
                ['vehicle_id' => 4, 'checked' => true],
            ],
        ]);

        ob_start();
        $controller->getchechkedVehicleData();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame([['vehicle_id' => 4, 'checked' => true]], $decoded['data']);
        $this->assertSame(['getchechkedVehicleData', 12, 7], $controller->TransportModel->calls[0]);
    }

    public function testReturnsNoDataWhenCheckedVehiclesMissing(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['route_id' => 7, 'session_id' => 2026],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'checkedVehicleData' => false,
        ]);

        ob_start();
        $controller->getchechkedVehicleData();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('No data found', $decoded['msg']);
    }

    public function testReturnsInvalidTokenWhenJwtDecodeFails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['route_id' => 7],
            'jwtExceptionMessage' => 'bad token',
        ]);

        ob_start();
        $controller->getchechkedVehicleData();
        $output = ob_get_clean();

        $this->assertSame(['status' => false, 'message' => INVALID_TOKEN], json_decode($output, true));
    }
}

