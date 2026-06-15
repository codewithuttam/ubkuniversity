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

final class TransportRemoveStudentTransportTest extends TestCase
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
            public function data_remove(string $table, array $where)
            {
                $this->calls[] = ['data_remove', $table, $where];
                return $this->options['removeResult'] ?? false;
            }
        };

        return $controller;
    }

    public function testReturnsBadRequestWhenNotDelete(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        ob_start();
        $controller->removeStudentTransport(10);
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testReturnsEmptyObjectWhenRemoveSucceeds(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'DELETE'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'removeResult' => true,
        ]);

        ob_start();
        $controller->removeStudentTransport(10);
        $output = ob_get_clean();

        $decoded = json_decode($output);
        $this->assertInstanceOf(stdClass::class, $decoded);
        $this->assertSame(['data_remove', 'student_transport_routes', ['id' => 10]], $controller->CommonModel->calls[0]);
    }

    public function testReturnsFailureWhenRemoveFails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'DELETE'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'removeResult' => false,
        ]);

        ob_start();
        $controller->removeStudentTransport(10);
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
        $this->assertSame('sorry please try again', $decoded['msg']);
    }

    public function testReturnsJwtExceptionMessageWhenDecodeFails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'DELETE'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->removeStudentTransport(10);
        $output = ob_get_clean();

        $this->assertSame(['status' => false, 'message' => 'Invalid token'], json_decode($output, true));
    }
}

