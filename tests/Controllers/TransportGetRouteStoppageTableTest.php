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

final class TransportGetRouteStoppageTableTest extends TestCase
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
        $controller->TransportModel = new class($options) {
            public array $calls = [];
            public function __construct(private array $options) {}
            public function getroute($branchID)
            {
                $this->calls[] = ['getroute', $branchID];
                return $this->options['routes'] ?? [];
            }
            public function getrouteStoppageDatabyRouteID($routeID)
            {
                $this->calls[] = ['getrouteStoppageDatabyRouteID', $routeID];
                return $this->options['stoppages'][$routeID] ?? false;
            }
        };
        return $controller;
    }

    public function testReturnsBadRequestWhenNotGet(): void
    {
        $controller = $this->makeController(['server' => ['REQUEST_METHOD' => 'POST']]);
        ob_start();
        $controller->getrouteStoppagetable();
        $output = ob_get_clean();
        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testReturnsRouteStoppageTableWithChildrenAndIndexes(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'routes' => [
                ['id' => 1, 'route_title' => 'A'],
                ['id' => 2, 'route_title' => 'B'],
            ],
            'stoppages' => [
                1 => [['stop_name' => 'Stop A']],
                2 => [['stop_name' => 'Stop B']],
            ],
        ]);
        ob_start();
        $controller->getrouteStoppagetable();
        $output = ob_get_clean();
        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(1, $decoded['data'][0]['index']);
        $this->assertSame([['stop_name' => 'Stop B']], $decoded['data'][1]['children']);
    }

    public function testReturnsFailedWhenNoRoutesExist(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'routes' => [],
        ]);
        ob_start();
        $controller->getrouteStoppagetable();
        $output = ob_get_clean();
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
    }

    public function testReturnsJwtExceptionMessageWhenDecodeFails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtExceptionMessage' => 'Invalid token',
        ]);
        ob_start();
        $controller->getrouteStoppagetable();
        $output = ob_get_clean();
        $this->assertSame(['status' => false, 'message' => 'Invalid token'], json_decode($output, true));
    }
}

