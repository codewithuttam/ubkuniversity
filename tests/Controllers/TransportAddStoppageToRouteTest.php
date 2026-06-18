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
        $controller->TransportModel = new class($options) {
            public array $calls = [];
            public function __construct(private array $options) {}
            public function addstoppageToRoute($routeId, $addStoppage, $editStoppage, $deleteStoppage)
            {
                $this->calls[] = [$routeId, $addStoppage, $editStoppage, $deleteStoppage];
                return $this->options['addstoppageToRouteResult'] ?? false;
            }
        };

        return $controller;
    }

    public function testReturnsBadRequestWhenNotPost(): void
    {
        $controller = $this->makeController(['server' => ['REQUEST_METHOD' => 'GET']]);
        ob_start();
        $thrown = null;
        try {
            $controller->addstoppageToRoute();
        } catch (Throwable $t) {
            $thrown = $t;
        }
        $output = (string) ob_get_clean();
        $this->assertInstanceOf(Error::class, $thrown);
        $this->assertSame('__CI_BAD_REQUEST__', $thrown->getMessage());
        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testRequiresRouteId(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'post' => ['route_id' => '', 'add_stoppage' => [], 'edit_stoppage' => [], 'delete_stoppage' => []],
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
            'add_stoppage' => [['name' => 'Stop A']],
            'edit_stoppage' => [['id' => 9, 'name' => 'Stop B']],
            'delete_stoppage' => [4],
        ];
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'post' => $params,
            'addstoppageToRouteResult' => true,
        ]);
        ob_start();
        $controller->addstoppageToRoute();
        $output = ob_get_clean();
        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
        $this->assertSame('Route stoppage added successfully', $decoded['msg']);
        $this->assertCount(1, $controller->TransportModel->calls);
    }

    public function testReturnsFailedWhenFinalInsertFails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'post' => [
                'route_id' => 5,
                'add_stoppage' => [['name' => 'Stop A']],
                'edit_stoppage' => [],
                'delete_stoppage' => [],
            ],
            'addstoppageToRouteResult' => false,
        ]);
        ob_start();
        $controller->addstoppageToRoute();
        $output = ob_get_clean();
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('Route stoppage added failed', $decoded['msg']);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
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
