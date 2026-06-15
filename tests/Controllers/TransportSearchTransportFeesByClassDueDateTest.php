<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if (!defined('BAD_REQUEST')) {
    define('BAD_REQUEST', 'BAD REQUEST');
}
if (!defined('NO_DATA_FOUND')) {
    define('NO_DATA_FOUND', 'NO DATA FOUND');
}
if (!defined('INVALID_PAGE_NUMBER')) {
    define('INVALID_PAGE_NUMBER', 'INVALID PAGE NUMBER');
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

final class TransportSearchTransportFeesByClassDueDateTest extends TestCase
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
        $controller->TransportModel = new class($options) {
            public array $calls = [];
            public function __construct(private array $options) {}
            public function searchTransportfeesByClassDueDaterow($branchID, $yearMonth, $class, $sectionID)
            {
                $this->calls[] = ['searchTransportfeesByClassDueDaterow', $branchID, $yearMonth, $class, $sectionID];
                return $this->options['totalRows'] ?? 0;
            }
            public function searchTransportfeesByClassDueDate($branchID, $yearMonth, $class, $sectionID, $offset, $perPage)
            {
                $this->calls[] = ['searchTransportfeesByClassDueDate', $branchID, $yearMonth, $class, $sectionID, $offset, $perPage];
                return $this->options['feesData'] ?? [];
            }
        };
        return $controller;
    }

    public function testReturnsBadRequestWhenNotGet(): void
    {
        $controller = $this->makeController(['server' => ['REQUEST_METHOD' => 'POST']]);
        ob_start();
        $controller->searchTransportfeesByClassDueDate();
        $output = ob_get_clean();
        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testReturnsNoDataWhenTotalRowsIsZero(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['page' => 1, 'per_page' => 10, 'date' => '2026-06', 'class_id' => 1, 'section_id' => 2],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'totalRows' => 0,
        ]);
        ob_start();
        $controller->searchTransportfeesByClassDueDate();
        $output = ob_get_clean();
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testReturnsInvalidPageNumberForOutOfRangePage(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['page' => 3, 'per_page' => 10, 'date' => '2026-06', 'class_id' => 1, 'section_id' => 2],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'totalRows' => 15,
        ]);
        ob_start();
        $controller->searchTransportfeesByClassDueDate();
        $output = ob_get_clean();
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg']);
    }

    public function testReturnsPaginatedDueFees(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['page' => 2, 'per_page' => 10, 'date' => '2026-06', 'class_id' => 1, 'section_id' => 2],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'totalRows' => 25,
            'feesData' => [['student_id' => 1, 'due_amount' => 500]],
        ]);
        ob_start();
        $controller->searchTransportfeesByClassDueDate();
        $output = ob_get_clean();
        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(2, $decoded['pagination']['current_page']);
        $this->assertSame(3, $decoded['pagination']['total_pages']);
        $this->assertSame(25, $decoded['pagination']['total_rows']);
    }

    public function testReturnsNoDataWhenDueFeesQueryIsEmpty(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['page' => 1, 'per_page' => 10, 'date' => '2026-06', 'class_id' => 1, 'section_id' => 2],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'totalRows' => 5,
            'feesData' => [],
        ]);
        ob_start();
        $controller->searchTransportfeesByClassDueDate();
        $output = ob_get_clean();
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testReturnsJwtExceptionMessageWhenDecodeFails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['page' => 1, 'per_page' => 10, 'date' => '2026-06', 'class_id' => 1, 'section_id' => 2],
            'jwtExceptionMessage' => 'Invalid token',
        ]);
        ob_start();
        $controller->searchTransportfeesByClassDueDate();
        $output = ob_get_clean();
        $this->assertSame(['status' => false, 'message' => 'Invalid token'], json_decode($output, true));
    }
}

