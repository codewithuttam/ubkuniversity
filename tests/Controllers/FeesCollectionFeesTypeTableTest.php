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

final class FeesCollectionFeesTypeTableTest extends TestCase
{
    private function makeController(array $options): FeesCollection
    {
        if (!class_exists(FeesCollection::class, false)) {
            require APPPATH . 'controllers/api/branchapi/FeesCollection.php';
        }

        $controller = new FeesCollection();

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

            public function get(string $key)
            {
                return $this->options['get'][$key] ?? null;
            }

            public function request_headers(): array
            {
                return $this->options['headers'] ?? [];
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

            public function fetchfrontofficeAllDdata(string $table, int $branchId)
            {
                $this->calls[] = ['fetchfrontofficeAllDdata', $table, $branchId];
                return $this->options['allDataResult'] ?? false;
            }

            public function getTotalRows(string $table, int $branchId)
            {
                $this->calls[] = ['getTotalRows', $table, $branchId];
                return $this->options['totalRows'] ?? 0;
            }

            public function fetchfrontofficetable(string $table, int $branchId, int $offset, $perPage)
            {
                $this->calls[] = ['fetchfrontofficetable', $table, $branchId, $offset, $perPage];
                return $this->options['tableDataResult'] ?? false;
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
        $controller->feesTypeTable();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], $decoded);
    }

    public function testReturnsAllDataWhenAllFlagIsYes(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => ['all' => 'YES'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'employee', 'branchID' => 99],
            'allDataResult' => [
                ['id' => 1, 'type' => 'Tuition'],
                ['id' => 2, 'type' => 'Transport'],
            ],
        ]);

        ob_start();
        $controller->feesTypeTable();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);
        $this->assertSame('Tuition', $decoded['data'][0]['type']);

        $calls = $controller->CommonModel->calls;
        $this->assertCount(1, $calls);
        $this->assertSame(['fetchfrontofficeAllDdata', 'feetype', 99], $calls[0]);
    }

    public function testReturnsNoDataWhenAllFlagIsYesAndNothingFound(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => ['all' => 'YES'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'allDataResult' => false,
        ]);

        ob_start();
        $controller->feesTypeTable();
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
            'get' => ['page' => '1', 'per_page' => '10'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'employee', 'branchID' => 99],
            'totalRows' => 0,
        ]);

        ob_start();
        $controller->feesTypeTable();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testReturnsInvalidPageNumberForOutOfRangePage(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => ['page' => '5', 'per_page' => '2'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'employee', 'branchID' => 99],
            'totalRows' => 3,
        ]);

        ob_start();
        $controller->feesTypeTable();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg']);
    }

    public function testReturnsPaginatedDataWithPaginationMeta(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => ['page' => '2', 'per_page' => '2'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'employee', 'branchID' => 99],
            'totalRows' => 5,
            'tableDataResult' => [
                ['id' => 3, 'type' => 'Exam'],
                ['id' => 4, 'type' => 'Lab'],
            ],
        ]);

        ob_start();
        $controller->feesTypeTable();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);
        $this->assertSame('2', $decoded['pagination']['current_page']);
        $this->assertSame(3, $decoded['pagination']['total_pages']);
        $this->assertSame(5, $decoded['pagination']['total_rows']);

        $calls = $controller->CommonModel->calls;
        $this->assertSame(['getTotalRows', 'feetype', 99], $calls[0]);
        $this->assertSame(['fetchfrontofficetable', 'feetype', 99, 2, '2'], $calls[1]);
    }

    public function testReturnsNoDataWhenPaginatedFetchReturnsNothing(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => ['page' => '1', 'per_page' => '10'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'employee', 'branchID' => 99],
            'totalRows' => 2,
            'tableDataResult' => false,
        ]);

        ob_start();
        $controller->feesTypeTable();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testReturnsUnauthorizedWhenJwtDecodeThrowsException(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => ['page' => '1', 'per_page' => '10'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->feesTypeTable();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame(false, $decoded['status']);
        $this->assertSame(INVALID_TOKEN, $decoded['message']);
    }
}
