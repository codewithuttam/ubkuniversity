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

abstract class LibraryRange537To779TestCase extends TestCase
{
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

            public function get(string $key)
            {
                return $this->options['get'][$key] ?? null;
            }

            public function post(?string $key = null)
            {
                $post = $this->options['post'] ?? [];
                if ($key === null) {
                    return $post;
                }

                return $post[$key] ?? null;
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

            public function data_remove(string $table, array $where)
            {
                $this->calls[] = ['data_remove', $table, $where];
                return $this->options['removeResult'] ?? false;
            }

            public function getdropdown(string $table, $branchID, string $key, string $label)
            {
                $this->calls[] = ['getdropdown', $table, $branchID, $key, $label];
                return $this->options['dropdownData'] ?? false;
            }

            public function data_insert(string $table, array $data)
            {
                $this->calls[] = ['data_insert', $table, $data];
                return $this->options['insertResult'] ?? false;
            }
        };

        $controller->StudentModel = new class($options) {
            public array $calls = [];
            private array $options;

            public function __construct(array $options)
            {
                $this->options = $options;
            }

            public function getstudentTotalRows($branchID, $classID, $sectionID, $academySessionId)
            {
                $this->calls[] = ['getstudentTotalRows', $branchID, $classID, $sectionID, $academySessionId];
                return $this->options['totalRows'] ?? 0;
            }
        };

        $controller->LibraryModel = new class($options) {
            public array $calls = [];
            private array $options;

            public function __construct(array $options)
            {
                $this->options = $options;
            }

            public function fetchstudenttablefoLibrary($branchID, $offset, $perPage, $classID, $sectionID)
            {
                $this->calls[] = ['fetchstudenttablefoLibrary', $branchID, $offset, $perPage, $classID, $sectionID];
                return $this->options['studentTableData'] ?? false;
            }

            public function studentlistforlibrary($branchID, $libraryID)
            {
                $this->calls[] = ['studentlistforlibrary', $branchID, $libraryID];
                return $this->options['studentSearchData'] ?? false;
            }
        };

        return $controller;
    }
}

abstract class BaseLibraryDeleteBookCategoryTest extends LibraryRange537To779TestCase
{
    public function testReturnsBadRequestWhenNotDelete(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        ob_start();
        $controller->deleteBookCategory(10);
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testDeletesBookCategorySuccessfully(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'DELETE'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'removeResult' => true,
        ]);

        ob_start();
        $controller->deleteBookCategory(10);
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertTrue($decoded['data']);
        $this->assertSame('Data deleted Successfully', $decoded['msg']);
        $this->assertSame(['data_remove', 'book_category', ['id' => 10]], $controller->CommonModel->calls[0]);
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
        $controller->deleteBookCategory(10);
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
        $controller->deleteBookCategory(10);
        $output = ob_get_clean();

        $this->assertSame(['status' => false, 'message' => 'Invalid token'], json_decode($output, true));
    }
}

abstract class BaseLibraryBookCategorydropdownTest extends LibraryRange537To779TestCase
{
    public function testReturnsBadRequestWhenNotGet(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        ob_start();
        $controller->bookCategorydropdown();
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testReturnsBookCategoryDropdownData(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'dropdownData' => [
                ['id' => 1, 'name' => 'Science'],
            ],
        ]);

        ob_start();
        $controller->bookCategorydropdown();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Science', $decoded[0]['name']);
        $this->assertSame(['getdropdown', 'book_category', 12, 'id', 'name'], $controller->CommonModel->calls[0]);
    }

    public function testReturnsEmptyArrayWhenNoDropdownDataFound(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'dropdownData' => false,
        ]);

        ob_start();
        $controller->bookCategorydropdown();
        $output = ob_get_clean();

        $this->assertSame([], json_decode($output, true));
    }

    public function testReturnsJwtExceptionMessageWhenDecodeFails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->bookCategorydropdown();
        $output = ob_get_clean();

        $this->assertSame(['status' => false, 'message' => 'Invalid token'], json_decode($output, true));
    }
}

abstract class BaseLibraryStudenttableForLibraryTest extends LibraryRange537To779TestCase
{
    public function testReturnsBadRequestWhenNotGet(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        ob_start();
        $controller->studenttableForLibrary();
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testReturnsNoDataWhenTotalRowsIsZero(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['page' => 1, 'per_page' => 10, 'cID' => 2, 'sID' => 3, 'session_id' => 4],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'totalRows' => 0,
        ]);

        ob_start();
        $controller->studenttableForLibrary();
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
            'get' => ['page' => 3, 'per_page' => 2, 'cID' => 2, 'sID' => 3, 'session_id' => 4],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'totalRows' => 3,
        ]);

        ob_start();
        $controller->studenttableForLibrary();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg']);
    }

    public function testReturnsPaginatedStudentData(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['page' => 1, 'per_page' => 2, 'cID' => 2, 'sID' => 3, 'session_id' => 4],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'totalRows' => 3,
            'studentTableData' => [
                ['student_name' => 'Aman'],
            ],
        ]);

        ob_start();
        $controller->studenttableForLibrary();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Aman', $decoded['data'][0]['student_name']);
        $this->assertEquals(2.0, $decoded['pagination']['total_pages']);
        $this->assertSame(
            ['fetchstudenttablefoLibrary', 99, 0, 2, 2, 3],
            $controller->LibraryModel->calls[0]
        );
    }

    public function testReturnsNoDataWhenTableFetchFails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['page' => 1, 'per_page' => 2, 'cID' => 2, 'sID' => 3, 'session_id' => 4],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'totalRows' => 3,
            'studentTableData' => false,
        ]);

        ob_start();
        $controller->studenttableForLibrary();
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
            'get' => ['page' => 1, 'per_page' => 2, 'cID' => 2, 'sID' => 3, 'session_id' => 4],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->studenttableForLibrary();
        $output = ob_get_clean();

        $this->assertSame(['status' => false, 'message' => INVALID_TOKEN], json_decode($output, true));
    }
}

abstract class BaseLibraryStudentsearchByNameIDTest extends LibraryRange537To779TestCase
{
    public function testReturnsBadRequestWhenNotGet(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        ob_start();
        $controller->studentsearchByNameID();
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testReturnsStudentSearchData(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['id' => 'LIB-1'],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'studentSearchData' => [
                ['student_name' => 'Aman'],
            ],
        ]);

        ob_start();
        $controller->studentsearchByNameID();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Aman', $decoded[0]['student_name']);
        $this->assertSame(['studentlistforlibrary', 99, 'LIB-1'], $controller->LibraryModel->calls[0]);
    }

    public function testReturnsEmptyArrayWhenLibraryIdIsMissing(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['id' => ''],
            'jwtData' => ['role' => 'school', 'ID' => 12],
        ]);

        ob_start();
        $controller->studentsearchByNameID();
        $output = ob_get_clean();

        $this->assertSame([], json_decode($output, true));
    }

    public function testReturnsEmptyArrayWhenSearchFindsNoStudent(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['id' => 'LIB-1'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'studentSearchData' => false,
        ]);

        ob_start();
        $controller->studentsearchByNameID();
        $output = ob_get_clean();

        $this->assertSame([], json_decode($output, true));
    }

    public function testReturnsInvalidTokenWhenJwtDecodeFails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['id' => 'LIB-1'],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->studentsearchByNameID();
        $output = ob_get_clean();

        $this->assertSame(['status' => false, 'message' => INVALID_TOKEN], json_decode($output, true));
    }
}

abstract class BaseLibraryAddmembershipforStudentTest extends LibraryRange537To779TestCase
{
    public function testReturnsBadRequestWhenNotPost(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        ob_start();
        $controller->addmembershipforStudent();
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testRequiresLibraryNumber(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => ['id' => 8, 'library_num' => ''],
        ]);

        ob_start();
        $controller->addmembershipforStudent();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);
    }

    public function testAddsMembershipSuccessfully(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'post' => ['id' => 8, 'library_num' => 'LIB-1'],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'insertResult' => 17,
        ]);

        ob_start();
        $controller->addmembershipforStudent();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(17, $decoded['data']);
        $this->assertSame('Library Number added Successfully', $decoded['msg']);
        $this->assertSame('libarary_members', $controller->CommonModel->calls[0][1]);
    }

    public function testReturnsFailureWhenInsertFails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'post' => ['id' => 8, 'library_num' => 'LIB-1'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'insertResult' => false,
        ]);

        ob_start();
        $controller->addmembershipforStudent();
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
            'post' => ['id' => 8, 'library_num' => 'LIB-1'],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->addmembershipforStudent();
        $output = ob_get_clean();

        $this->assertSame(['status' => false, 'message' => 'Invalid token'], json_decode($output, true));
    }
}

abstract class BaseLibraryRemovemembershipforStudentTest extends LibraryRange537To779TestCase
{
    public function testReturnsBadRequestWhenNotDelete(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        ob_start();
        $controller->removemembershipforStudent(10);
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testRemovesMembershipSuccessfully(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'DELETE'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'removeResult' => true,
        ]);

        ob_start();
        $controller->removemembershipforStudent(10);
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertTrue($decoded['data']);
        $this->assertSame('Membership removed Successfully', $decoded['msg']);
        $this->assertSame(['data_remove', 'libarary_members', ['id' => 10]], $controller->CommonModel->calls[0]);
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
        $controller->removemembershipforStudent(10);
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(PLEASE_TRY_AGAIN, $decoded['msg']);
    }

    public function testReturns401WhenJwtDecodeThrowsException(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'DELETE'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->removemembershipforStudent(10);
        $output = ob_get_clean();

        $this->assertSame(['status' => false, 'message' => 'Invalid token'], json_decode($output, true));
    }
}
