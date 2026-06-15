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

final class TransportRouteTableListTest extends TestCase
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

            public function get(string $key)
            {
                return $this->options['get'][$key] ?? null;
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

            public function fetch_all_table_new(string $table, array $where)
            {
                $this->calls[] = ['fetch_all_table_new', $table, $where];
                return $this->options['allData'] ?? false;
            }

            public function getTotalRows(string $table, $branchID)
            {
                $this->calls[] = ['getTotalRows', $table, $branchID];
                return $this->options['totalRows'] ?? 0;
            }

            public function fetch_all_table_Pagination(string $table, array $where, $limit, $offset)
            {
                $this->calls[] = ['fetch_all_table_Pagination', $table, $where, $limit, $offset];
                return $this->options['pageData'] ?? false;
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
        $controller->routeTableList();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], $decoded);
    }

    public function testReturnsAllRoutesWhenAllFlagIsYes(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['all' => 'YES'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'allData' => [
                ['id' => 1, 'route_title' => 'A'],
                ['id' => 2, 'route_title' => 'B'],
            ],
        ]);

        ob_start();
        $controller->routeTableList();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);

        $calls = $controller->CommonModel->calls;
        $this->assertSame(['fetch_all_table_new', 'transport_route', ['fk_branchID' => 12]], $calls[0]);
    }

    public function testReturnsNoDataWhenAllFlagIsYesAndNoRowsFound(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['all' => 'YES'],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'allData' => false,
        ]);

        ob_start();
        $controller->routeTableList();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testReturnsNoDataWhenTotalRowsIsZero(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['page' => 1, 'per_page' => 10],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'totalRows' => 0,
        ]);

        ob_start();
        $controller->routeTableList();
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
            'get' => ['page' => 3, 'per_page' => 10],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'totalRows' => 15,
        ]);

        ob_start();
        $controller->routeTableList();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg']);
    }

    public function testReturnsPaginatedRoutesWithPaginationMeta(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['page' => 2, 'per_page' => 10],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'totalRows' => 25,
            'pageData' => [
                ['id' => 11, 'route_title' => 'Route 11'],
            ],
        ]);

        ob_start();
        $controller->routeTableList();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(2, $decoded['pagination']['current_page']);
        $this->assertSame(3, $decoded['pagination']['total_pages']);
        $this->assertSame(25, $decoded['pagination']['total_rows']);

        $calls = $controller->CommonModel->calls;
        $this->assertSame(['fetch_all_table_Pagination', 'transport_route', ['fk_branchID' => 99], 10, 10], $calls[1]);
    }

    public function testReturnsNoDataWhenPaginationQueryFails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['page' => 1, 'per_page' => 10],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'totalRows' => 5,
            'pageData' => false,
        ]);

        ob_start();
        $controller->routeTableList();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testReturnsInvalidTokenWhenJwtDecodeFails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['page' => 1, 'per_page' => 10],
            'jwtExceptionMessage' => 'Bad token',
        ]);

        ob_start();
        $controller->routeTableList();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame(false, $decoded['status']);
        $this->assertSame(INVALID_TOKEN, $decoded['message']);
    }
}
