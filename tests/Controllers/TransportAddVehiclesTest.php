<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if (!defined('BAD_REQUEST')) {
    define('BAD_REQUEST', 'BAD REQUEST');
}
if (!defined('REQUIRED_FIELD')) {
    define('REQUIRED_FIELD', 'REQUIRED FIELD');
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

final class TransportAddVehiclesTest extends TestCase
{
    private function makeController(array $options): Transport
    {
        if (!class_exists(Transport::class, false)) {
            require APPPATH . 'controllers/api/branchapi/Transport.php';
        }

        $controller = new Transport();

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

            public function post(): array
            {
                return $this->options['post'] ?? [];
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

            public function data_insert(string $table, array $data)
            {
                $this->calls[] = ['data_insert', $table, $data];
                return $this->options['insertResult'] ?? false;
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
        $controller->addvehicles();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], $decoded);
    }

    public function testRequiresVehicleNumber(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'post' => [
                'number' => '',
                'model' => 'Bus',
                'manufacture_year' => '2020',
                'gps_url' => '',
                'note' => '',
                'seating_capacity' => '40',
            ],
        ]);

        ob_start();
        $controller->addvehicles();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);
    }

    public function testInsertsVehicleForSchoolRoleAndReturnsInsertedData(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'post' => [
                'number' => 'UP32AB1234',
                'model' => 'Bus',
                'manufacture_year' => '2020',
                'gps_url' => 'https://gps.example/1',
                'note' => 'ok',
                'seating_capacity' => '40',
            ],
            'insertResult' => 55,
        ]);

        ob_start();
        $controller->addvehicles();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Route added Successfully', $decoded['msg']);
        $this->assertSame(55, $decoded['data']['id']);
        $this->assertSame(12, $decoded['data']['fk_branchID']);

        $calls = $controller->CommonModel->calls;
        $this->assertCount(1, $calls);
        $this->assertSame('data_insert', $calls[0][0]);
        $this->assertSame('vehicles', $calls[0][1]);
        $this->assertSame('UP32AB1234', $calls[0][2]['vehicle_no']);
        $this->assertSame('Bus', $calls[0][2]['vehicle_model']);
        $this->assertSame('2020', $calls[0][2]['manufacture_year']);
        $this->assertSame('https://gps.example/1', $calls[0][2]['gps_url']);
        $this->assertSame('ok', $calls[0][2]['note']);
        $this->assertSame('40', $calls[0][2]['seating_capacity']);
        $this->assertSame(12, $calls[0][2]['fk_branchID']);
    }

    public function testReturns500WhenInsertFails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'post' => [
                'number' => 'UP32AB1234',
                'model' => 'Bus',
                'manufacture_year' => '2020',
                'gps_url' => '',
                'note' => '',
                'seating_capacity' => '40',
            ],
            'insertResult' => false,
        ]);

        ob_start();
        $controller->addvehicles();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
        $this->assertSame('somthing is wrong', $decoded['msg']);
    }

    public function testReturns401WhenJwtDecodeThrowsException(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'post' => [
                'number' => 'UP32AB1234',
                'model' => 'Bus',
                'manufacture_year' => '2020',
                'gps_url' => '',
                'note' => '',
                'seating_capacity' => '40',
            ],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->addvehicles();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame(false, $decoded['status']);
        $this->assertSame('Invalid token', $decoded['message']);
    }
}

