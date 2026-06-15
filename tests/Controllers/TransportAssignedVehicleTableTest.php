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

final class TransportAssignedVehicleTableTest extends TestCase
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

            public function getvehicle_list_routes($branchID)
            {
                $this->calls[] = ['getvehicle_list_routes', $branchID];
                return $this->options['routes'] ?? false;
            }

            public function getassignedVehicleTable($branchID, $vehicleID)
            {
                $this->calls[] = ['getassignedVehicleTable', $branchID, $vehicleID];
                return $this->options['vehicleChildren'][$vehicleID] ?? [];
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
        $controller->assignedVehicleTable();
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testReturnsAssignedVehicleTableWithChildrenAndIndex(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'routes' => [
                ['vehicle_id' => 3, 'route_title' => 'A'],
                ['vehicle_id' => 4, 'route_title' => 'B'],
            ],
            'vehicleChildren' => [
                3 => [['student_id' => 101]],
                4 => [['student_id' => 102], ['student_id' => 103]],
            ],
        ]);

        ob_start();
        $controller->assignedVehicleTable();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(1, $decoded['data'][0]['index']);
        $this->assertSame(2, $decoded['data'][1]['index']);
        $this->assertSame([['student_id' => 101]], $decoded['data'][0]['children']);
        $this->assertSame([['student_id' => 102], ['student_id' => 103]], $decoded['data'][1]['children']);
    }

    public function testReturnsNoDataWhenRoutesAreMissing(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'routes' => false,
        ]);

        ob_start();
        $controller->assignedVehicleTable();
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
            'jwtExceptionMessage' => 'bad token',
        ]);

        ob_start();
        $controller->assignedVehicleTable();
        $output = ob_get_clean();

        $this->assertSame(['status' => false, 'message' => INVALID_TOKEN], json_decode($output, true));
    }
}

