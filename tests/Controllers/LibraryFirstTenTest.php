<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if (!defined('BAD_REQUEST')) {
    define('BAD_REQUEST', 'BAD REQUEST');
}
if (!defined('REQUIRED_FIELD')) {
    define('REQUIRED_FIELD', 'REQUIRED FIELD');
}
if (!defined('PLEASE_TRY_AGAIN')) {
    define('PLEASE_TRY_AGAIN', 'PLEASE TRY AGAIN');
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

if (!function_exists('generateBarcode')) {
    function generateBarcode(): string
    {
        return 'AUTO-BARCODE';
    }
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
                public function library(string $name): void {}
                public function database(string $name = '', bool $return = false)
                {
                    return null;
                }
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

abstract class LibraryControllerTestCase extends TestCase
{
    private array $postBackup = [];
    private array $filesBackup = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->postBackup = $_POST ?? [];
        $this->filesBackup = $_FILES ?? [];
        $_POST = [];
        $_FILES = [];
    }

    protected function tearDown(): void
    {
        $_POST = $this->postBackup;
        $_FILES = $this->filesBackup;
        parent::tearDown();
    }

    protected function setPost(array $post): void
    {
        $_POST = $post;
    }

    protected function setFiles(array $files): void
    {
        $_FILES = $files;
    }

    protected function makeController(array $options): Library
    {
        if (!class_exists(Library::class, false)) {
            require APPPATH . 'controllers/api/branchapi/Library.php';
        }

        $controller = new Library();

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

            public function post(?string $key = null)
            {
                $post = $this->options['post'] ?? [];
                if ($key === null) {
                    return $post;
                }

                return $post[$key] ?? null;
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
            private array $insertResults;

            public function __construct(array $options)
            {
                $this->options = $options;
                $this->insertResults = $options['insertResults'] ?? [];
            }

            public function data_insert(string $table, array $data)
            {
                $this->calls[] = ['data_insert', $table, $data];
                if ($this->insertResults !== []) {
                    return array_shift($this->insertResults);
                }

                return $this->options['insertResult'] ?? false;
            }

            public function data_update(string $table, array $data, array $where)
            {
                $this->calls[] = ['data_update', $table, $data, $where];
                return $this->options['updateResult'] ?? false;
            }

            public function showalldata(string $table, $id, $branchID)
            {
                $this->calls[] = ['showalldata', $table, $id, $branchID];
                return $this->options['showData'] ?? false;
            }

            public function getTotalRows(string $table, $branchID)
            {
                $this->calls[] = ['getTotalRows', $table, $branchID];
                return $this->options['totalRows'] ?? 0;
            }

            public function fetchfrontofficetable(string $table, $branchID, $offset, $perPage)
            {
                $this->calls[] = ['fetchfrontofficetable', $table, $branchID, $offset, $perPage];
                return $this->options['frontOfficeData'] ?? false;
            }

            public function data_remove(string $table, array $where)
            {
                $this->calls[] = ['data_remove', $table, $where];
                return $this->options['removeResult'] ?? false;
            }
        };

        $controller->LibraryModel = new class($options) {
            public array $calls = [];
            private array $options;

            public function __construct(array $options)
            {
                $this->options = $options;
            }

            public function fetchbooktable($branchID, $offset, $perPage)
            {
                $this->calls[] = ['fetchbooktable', $branchID, $offset, $perPage];
                return $this->options['bookTableData'] ?? false;
            }
        };

        $controller->csvreader = new class($options) {
            private array $options;

            public function __construct(array $options)
            {
                $this->options = $options;
            }

            public function parse_file(string $file): array
            {
                return $this->options['csvResult'] ?? [];
            }
        };

        return $controller;
    }
}

final class LibraryFirstTenTest extends LibraryControllerTestCase
{
    public function testFileIsDiscoveredWithoutWarnings(): void
    {
        $this->assertTrue(true);
    }
}

abstract class BaseLibraryAddBookTest extends LibraryControllerTestCase
{
    public function testReturnsBadRequestWhenNotPost(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        ob_start();
        $controller->addBook();
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testRequiresTitle(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => ['title' => ''],
        ]);

        ob_start();
        $controller->addBook();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);
    }

    public function testInsertsBookAndGeneratesBarcodeWhenMissing(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'post' => [
                'title' => 'Physics',
                'author' => 'Author',
                'publisher' => 'Pub',
                'quantity' => '3',
                'price' => '120',
                'fine' => '10',
                'subject_id' => '2',
                'barcode' => '',
                'class_id' => '8',
                'cat_id' => '4',
            ],
            'insertResult' => 77,
        ]);

        ob_start();
        $controller->addBook();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(77, $decoded['data']['id']);
        $this->assertSame('AUTO-BARCODE', $decoded['data']['barcode']);
        $this->assertSame('books added Successfully', $decoded['msg']);

        $calls = $controller->CommonModel->calls;
        $this->assertSame('books', $calls[0][1]);
        $this->assertSame(99, $calls[0][2]['fk_branchID']);
        $this->assertSame('AUTO-BARCODE', $calls[0][2]['barcode']);
    }

    public function testReturnsPleaseTryAgainWhenInsertFails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'post' => [
                'title' => 'Physics',
                'author' => 'Author',
                'publisher' => 'Pub',
                'quantity' => '3',
                'price' => '120',
                'fine' => '10',
                'subject_id' => '2',
                'barcode' => 'ABC',
                'class_id' => '8',
                'cat_id' => '4',
            ],
            'insertResult' => false,
        ]);

        ob_start();
        $controller->addBook();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(PLEASE_TRY_AGAIN, $decoded['msg']);
    }

    public function testReturns401WhenJwtDecodeThrowsException(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'post' => ['title' => 'Physics'],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->addBook();
        $output = ob_get_clean();

        $this->assertSame(
            ['status' => false, 'message' => 'Invalid token'],
            json_decode($output, true)
        );
    }
}

abstract class BaseLibraryUploadCsvTest extends LibraryControllerTestCase
{
    public function testReturnsBadRequestWhenNotPost(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        ob_start();
        $controller->uploadcsv();
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testReturnsChooseFileWhenFileIsMissing(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
        ]);

        ob_start();
        $controller->uploadcsv();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('please choose a file', $decoded['msg']);
    }

    public function testReturnsCsvUploadErrorForWrongExtension(): void
    {
        $this->setFiles([
            'file' => ['name' => 'books.txt', 'tmp_name' => 'C:\\temp\\books.txt'],
        ]);

        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
        ]);

        ob_start();
        $controller->uploadcsv();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('please upload a csv file', $decoded['msg']);
    }

    public function testReturnsValidationFailureWhenCsvDataIsIncomplete(): void
    {
        $this->setFiles([
            'file' => ['name' => 'books.csv', 'tmp_name' => 'C:\\temp\\books.csv'],
        ]);

        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'csvResult' => [
                ['title' => '', 'quantity' => '3', 'price' => '120', 'author' => 'Author'],
            ],
        ]);

        ob_start();
        $controller->uploadcsv();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('Validation failed for Books', $decoded['msg']);
    }

    public function testUploadsCsvBooksSuccessfully(): void
    {
        $this->setFiles([
            'file' => ['name' => 'books.csv', 'tmp_name' => 'C:\\temp\\books.csv'],
        ]);

        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'post' => ['subject_id' => '2', 'class_id' => '8', 'cat_id' => '4'],
            'csvResult' => [
                [
                    'title' => 'Physics',
                    'author' => 'Author',
                    'publisher' => 'Pub',
                    'quantity' => '3',
                    'price' => '120',
                    'fine' => '10',
                    'barcode' => '',
                ],
            ],
            'insertResult' => 14,
        ]);

        ob_start();
        $controller->uploadcsv();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(14, $decoded['data']);
        $this->assertSame('books added Successfully', $decoded['msg']);

        $calls = $controller->CommonModel->calls;
        $this->assertSame('books', $calls[0][1]);
        $this->assertSame('AUTO-BARCODE', $calls[0][2]['barcode']);
        $this->assertSame(99, $calls[0][2]['fk_branchID']);
    }

    public function testReturns401WhenJwtDecodeThrowsException(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->uploadcsv();
        $output = ob_get_clean();

        $this->assertSame(
            ['status' => false, 'message' => 'Invalid token'],
            json_decode($output, true)
        );
    }
}

abstract class BaseLibraryEditBookTest extends LibraryControllerTestCase
{
    public function testReturnsBadRequestWhenNotPost(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        ob_start();
        $controller->editbook();
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testRequiresTitle(): void
    {
        $this->setPost(['id' => '5', 'title' => '']);
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        ob_start();
        $controller->editbook();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);
    }

    public function testUpdatesBookSuccessfully(): void
    {
        $this->setPost([
            'id' => '5',
            'title' => 'Physics',
            'author' => 'Author',
            'publisher' => 'Pub',
            'quantity' => '3',
            'price' => '120',
            'fine' => '10',
            'subject_id' => '2',
            'barcode' => 'BAR-1',
            'class_id' => '8',
            'cat_id' => '4',
        ]);

        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'updateResult' => 5,
        ]);

        ob_start();
        $controller->editbook();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Books updated Successfully', $decoded['msg']);
        $this->assertSame(5, $decoded['data'][0]['id']);

        $calls = $controller->CommonModel->calls;
        $this->assertSame(['id' => '5'], $calls[0][3]);
    }

    public function testReturnsFailureWhenUpdateFails(): void
    {
        $this->setPost([
            'id' => '5',
            'title' => 'Physics',
            'author' => 'Author',
            'publisher' => 'Pub',
            'quantity' => '3',
            'price' => '120',
            'fine' => '10',
            'subject_id' => '2',
            'barcode' => 'BAR-1',
            'class_id' => '8',
            'cat_id' => '4',
        ]);

        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'updateResult' => false,
        ]);

        ob_start();
        $controller->editbook();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('sorry please try again', $decoded['msg']);
    }

    public function testReturns401WhenJwtDecodeThrowsException(): void
    {
        $this->setPost(['id' => '5', 'title' => 'Physics']);
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->editbook();
        $output = ob_get_clean();

        $this->assertSame(
            ['status' => false, 'message' => 'Invalid token'],
            json_decode($output, true)
        );
    }
}

abstract class BaseLibraryBooksShowdataTest extends LibraryControllerTestCase
{
    public function testReturnsBadRequestWhenNotGet(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        ob_start();
        $controller->booksShowdata();
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testReturnsRawBookDataForSchoolRole(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['id' => 11],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'showData' => ['id' => 11, 'book_title' => 'Physics'],
        ]);

        ob_start();
        $controller->booksShowdata();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame(11, $decoded['id']);
        $this->assertSame('Physics', $decoded['book_title']);
        $this->assertSame(['showalldata', 'books', 11, 12], $controller->CommonModel->calls[0]);
    }

    public function testReturnsNoDataWhenBookIsMissing(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['id' => 11],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'showData' => false,
        ]);

        ob_start();
        $controller->booksShowdata();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('No data found', $decoded['msg']);
    }

    public function testReturns401WhenJwtDecodeThrowsException(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['id' => 11],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->booksShowdata();
        $output = ob_get_clean();

        $this->assertSame(
            ['status' => false, 'message' => 'Invalid token'],
            json_decode($output, true)
        );
    }
}

abstract class BaseLibraryBookTableTest extends LibraryControllerTestCase
{
    public function testReturnsBadRequestWhenNotGet(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        ob_start();
        $controller->booktable();
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testReturnsNoDataWhenTotalRowsIsZero(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['page' => 1, 'per_page' => 10],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'totalRows' => 0,
        ]);

        ob_start();
        $controller->booktable();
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
            'get' => ['page' => 3, 'per_page' => 2],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'totalRows' => 3,
        ]);

        ob_start();
        $controller->booktable();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg']);
    }

    public function testReturnsPaginatedBookData(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['page' => 1, 'per_page' => 2],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'totalRows' => 3,
            'bookTableData' => [
                ['id' => 1, 'book_title' => 'Physics'],
            ],
        ]);

        ob_start();
        $controller->booktable();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Physics', $decoded['data'][0]['book_title']);
        $this->assertEquals(2.0, $decoded['pagination']['total_pages']);
        $this->assertSame(['fetchbooktable', 99, 0, 2], $controller->LibraryModel->calls[0]);
    }

    public function testReturnsNoDataWhenTableFetchFails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['page' => 1, 'per_page' => 2],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'totalRows' => 3,
            'bookTableData' => false,
        ]);

        ob_start();
        $controller->booktable();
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
            'get' => ['page' => 1, 'per_page' => 2],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->booktable();
        $output = ob_get_clean();

        $this->assertSame(
            ['status' => false, 'message' => INVALID_TOKEN],
            json_decode($output, true)
        );
    }
}

abstract class BaseLibraryDeleteBooksTest extends LibraryControllerTestCase
{
    public function testReturnsBadRequestWhenNotDelete(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        ob_start();
        $controller->deletebooks(10);
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testDeletesBookSuccessfully(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'DELETE'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'removeResult' => true,
        ]);

        ob_start();
        $controller->deletebooks(10);
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertTrue($decoded['data']);
        $this->assertSame('Data deleted Successfully', $decoded['msg']);
        $this->assertSame(['data_remove', 'books', ['id' => 10]], $controller->CommonModel->calls[0]);
    }

    public function testReturnsFailureWhenDeleteFails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'DELETE'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'removeResult' => false,
        ]);

        ob_start();
        $controller->deletebooks(10);
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('sorry please try again', $decoded['msg']);
    }

    public function testReturns401WhenJwtDecodeThrowsException(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'DELETE'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->deletebooks(10);
        $output = ob_get_clean();

        $this->assertSame(
            ['status' => false, 'message' => 'Invalid token'],
            json_decode($output, true)
        );
    }
}

abstract class BaseLibraryAddBookCategoryTest extends LibraryControllerTestCase
{
    public function testReturnsBadRequestWhenNotPost(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        ob_start();
        $controller->addBookCategory();
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testRequiresTitle(): void
    {
        $this->setPost(['title' => '']);
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        ob_start();
        $controller->addBookCategory();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);
    }

    public function testAddsBookCategorySuccessfully(): void
    {
        $this->setPost(['title' => 'Science']);
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'insertResult' => 8,
        ]);

        ob_start();
        $controller->addBookCategory();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(8, $decoded['data']['id']);
        $this->assertSame('books category added Successfully', $decoded['msg']);
        $this->assertSame('Science', $controller->CommonModel->calls[0][2]['name']);
    }

    public function testReturnsFailureWhenInsertFails(): void
    {
        $this->setPost(['title' => 'Science']);
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'insertResult' => false,
        ]);

        ob_start();
        $controller->addBookCategory();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(PLEASE_TRY_AGAIN, $decoded['msg']);
    }

    public function testReturns401WhenJwtDecodeThrowsException(): void
    {
        $this->setPost(['title' => 'Science']);
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->addBookCategory();
        $output = ob_get_clean();

        $this->assertSame(
            ['status' => false, 'message' => 'Invalid token'],
            json_decode($output, true)
        );
    }
}

abstract class BaseLibraryEditBookCategoryTest extends LibraryControllerTestCase
{
    public function testReturnsBadRequestWhenNotPost(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        ob_start();
        $controller->editBookCategory();
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testRequiresTitle(): void
    {
        $this->setPost(['id' => '4', 'title' => '']);
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        ob_start();
        $controller->editBookCategory();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);
    }

    public function testUpdatesBookCategorySuccessfully(): void
    {
        $this->setPost(['id' => '4', 'title' => 'Science']);
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'updateResult' => 1,
        ]);

        ob_start();
        $controller->editBookCategory();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Science', $decoded['data'][0]['name']);
        $this->assertSame('4', $decoded['data'][0]['id']);
        $this->assertSame('Books category updated Successfully', $decoded['msg']);
    }

    public function testReturnsFailureWhenUpdateFails(): void
    {
        $this->setPost(['id' => '4', 'title' => 'Science']);
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'updateResult' => false,
        ]);

        ob_start();
        $controller->editBookCategory();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('sorry please try again', $decoded['msg']);
    }

    public function testReturns401WhenJwtDecodeThrowsException(): void
    {
        $this->setPost(['id' => '4', 'title' => 'Science']);
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->editBookCategory();
        $output = ob_get_clean();

        $this->assertSame(
            ['status' => false, 'message' => 'Invalid token'],
            json_decode($output, true)
        );
    }
}

abstract class BaseLibraryBookCategoryShowdataTest extends LibraryControllerTestCase
{
    public function testReturnsBadRequestWhenNotGet(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        ob_start();
        $controller->bookCategoryShowdata();
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testReturnsCategoryData(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['id' => 4],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'showData' => ['id' => 4, 'name' => 'Science'],
        ]);

        ob_start();
        $controller->bookCategoryShowdata();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Science', $decoded['data']['name']);
        $this->assertSame(['showalldata', 'book_category', 4, 12], $controller->CommonModel->calls[0]);
    }

    public function testReturnsNoDataWhenCategoryIsMissing(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['id' => 4],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'showData' => false,
        ]);

        ob_start();
        $controller->bookCategoryShowdata();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('No data found', $decoded['msg']);
    }

    public function testReturns401WhenJwtDecodeThrowsException(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['id' => 4],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->bookCategoryShowdata();
        $output = ob_get_clean();

        $this->assertSame(
            ['status' => false, 'message' => 'Invalid token'],
            json_decode($output, true)
        );
    }
}

abstract class BaseLibraryBookCategoryTableTest extends LibraryControllerTestCase
{
    public function testReturnsBadRequestWhenNotGet(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        ob_start();
        $controller->BookCategorytable();
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testReturnsNoDataWhenTotalRowsIsZero(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['page' => 1, 'per_page' => 10],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'totalRows' => 0,
        ]);

        ob_start();
        $controller->BookCategorytable();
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
            'get' => ['page' => 3, 'per_page' => 2],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'totalRows' => 3,
        ]);

        ob_start();
        $controller->BookCategorytable();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg']);
    }

    public function testReturnsPaginatedCategoryData(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['page' => 1, 'per_page' => 2],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'totalRows' => 3,
            'frontOfficeData' => [
                ['id' => 4, 'name' => 'Science'],
            ],
        ]);

        ob_start();
        $controller->BookCategorytable();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Science', $decoded['data'][0]['name']);
        $this->assertEquals(2.0, $decoded['pagination']['total_pages']);
        $this->assertSame(
            ['fetchfrontofficetable', 'book_category', 99, 0, 2],
            $controller->CommonModel->calls[1]
        );
    }

    public function testReturnsNoDataWhenTableFetchFails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['page' => 1, 'per_page' => 2],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'totalRows' => 3,
            'frontOfficeData' => false,
        ]);

        ob_start();
        $controller->BookCategorytable();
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
            'get' => ['page' => 1, 'per_page' => 2],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->BookCategorytable();
        $output = ob_get_clean();

        $this->assertSame(
            ['status' => false, 'message' => INVALID_TOKEN],
            json_decode($output, true)
        );
    }
}
