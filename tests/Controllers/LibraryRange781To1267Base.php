<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if (!defined('BAD_REQUEST')) {
    define('BAD_REQUEST', 'BAD REQUEST');
}
if (!defined('PLEASE_TRY_AGAIN')) {
    define('PLEASE_TRY_AGAIN', 'PLEASE TRY AGAIN');
}
if (!defined('INVALID_TOKEN')) {
    define('INVALID_TOKEN', 'INVALID TOKEN');
}
if (!defined('NO_DATA_FOUND')) {
    define('NO_DATA_FOUND', 'NO DATA FOUND');
}
if (!defined('INVALID_PAGE_NUMBER')) {
    define('INVALID_PAGE_NUMBER', 'INVALID PAGE NUMBER');
}

if (!function_exists('pushnotificationCommunicationNew')) {
    function pushnotificationCommunicationNew($title, $message, $deviceToken, $type, $branchId): void
    {
        $GLOBALS['pushnotification_calls'][] = [
            'title' => $title,
            'message' => $message,
            'device_token' => $deviceToken,
            'type' => $type,
            'branch_id' => $branchId,
        ];
    }
}

if (!function_exists('receiptNumber')) {
    function receiptNumber($branchId): string
    {
        return 'RCPT-1';
    }
}

if (!function_exists('log_message')) {
    function log_message($level, $message): void
    {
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

abstract class LibraryRange781To1267TestCase extends TestCase
{
    protected function makeController(array $options): Library
    {
        if (!class_exists(Library::class, false)) {
            require APPPATH . 'controllers/api/branchapi/Library.php';
        }

        if (!class_exists(LibraryFineService::class, false)) {
            require APPPATH . 'libraries/LibraryFineService.php';
        }

        $controller = new class($options) extends Library {
            private array $options;

            public function __construct(array $options)
            {
                $this->options = $options;
                parent::__construct();
            }

            protected function getJwtData()
            {
                if (!empty($this->options['jwtExceptionMessage'])) {
                    throw new Exception((string) $this->options['jwtExceptionMessage']);
                }

                return $this->options['jwtData'] ?? [];
            }
        };

        $controller->rawInput = $options['rawInput'] ?? '';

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

            public function get(?string $key = null, bool $xssClean = false)
            {
                $get = $this->options['get'] ?? [];
                if ($key === null) {
                    return $get;
                }

                return $get[$key] ?? null;
            }

            public function post(?string $key = null, bool $xssClean = false)
            {
                $post = $this->options['post'] ?? [];
                if ($key === null) {
                    return $post;
                }

                return $post[$key] ?? null;
            }
        };

        $controller->CommonModel = new class($options) {
            public array $calls = [];
            private array $options;

            public function __construct(array $options)
            {
                $this->options = $options;
            }

            public function data_update(string $table, array $data, array $where)
            {
                $this->calls[] = ['data_update', $table, $data, $where];
                return $this->options['updateResult'] ?? true;
            }

            public function showalldata(string $table, $id, $branchID)
            {
                $this->calls[] = ['showalldata', $table, $id, $branchID];
                return $this->options['showData'] ?? false;
            }

            public function data_insert(string $table, array $data)
            {
                $this->calls[] = ['data_insert', $table, $data];
                return $this->options['insertResult'] ?? false;
            }
        };

        $controller->LibraryModel = new class($options) {
            public array $calls = [];
            private array $options;

            public function __construct(array $options)
            {
                $this->options = $options;
            }

            public function getAssignedBook($memberId, $branchID)
            {
                $this->calls[] = ['getAssignedBook', $memberId, $branchID];
                return $this->options['assignedBookIds'] ?? [];
            }

            public function libraryBooklist($branchID, $book, $catID, $subID, $classID, $memberId, $assignedBookIds)
            {
                $this->calls[] = ['libraryBooklist', $branchID, $book, $catID, $subID, $classID, $memberId, $assignedBookIds];
                return $this->options['bookListData'] ?? false;
            }

            public function returnDate($branchID)
            {
                $this->calls[] = ['returnDate', $branchID];
                return $this->options['returnDate'] ?? date('Y-m-d');
            }

            public function bookissue(array $data, $memberId, $branchID)
            {
                $this->calls[] = ['bookissue', $data, $memberId, $branchID];
                return $this->options['bookIssueResult'] ?? true;
            }

            public function bookreturn(array $data, $branchID, $bookIssueId)
            {
                $this->calls[] = ['bookreturn', $data, $branchID, $bookIssueId];
                return $this->options['bookReturnResult'] ?? true;
            }

            public function getTotalRowsofStudentwithBook($branchID, $classID, $sectionID, $startDate, $endDate)
            {
                $this->calls[] = ['getTotalRowsofStudentwithBook', $branchID, $classID, $sectionID, $startDate, $endDate];
                return $this->options['totalRows'] ?? 0;
            }

            public function libraryBooklistofStudent($branchID, $offset, $perPage, $classID, $sectionID, $startDate, $endDate)
            {
                $this->calls[] = ['libraryBooklistofStudent', $branchID, $offset, $perPage, $classID, $sectionID, $startDate, $endDate];
                return $this->options['studentBookListData'] ?? false;
            }

            public function issuedbooklistID($studentId, $branchID)
            {
                $this->calls[] = ['issuedbooklistID', $studentId, $branchID];
                return $this->options['issuedBookIds'] ?? false;
            }

            public function notissuedbooklist(array $issuedBooks, $branchID)
            {
                $this->calls[] = ['notissuedbooklist', $issuedBooks, $branchID];
                return $this->options['notIssuedBooks'] ?? false;
            }

            public function allbooklist($studentId, $branchID)
            {
                $this->calls[] = ['allbooklist', $studentId, $branchID];
                return $this->options['allBooks'] ?? false;
            }

            public function issuedbooklist($studentId, $branchID)
            {
                $this->calls[] = ['issuedbooklist', $studentId, $branchID];
                return $this->options['issuedBookListData'] ?? false;
            }

            public function fetchyeardropdown($branchID)
            {
                $this->calls[] = ['fetchyeardropdown', $branchID];
                return $this->options['yearDropdownData'] ?? false;
            }

            public function fetchmonthdropdown($year, $branchID)
            {
                $this->calls[] = ['fetchmonthdropdown', $year, $branchID];
                return $this->options['monthDropdownData'] ?? false;
            }

            public function libraryIDbyBarcode($barcode, $branchID)
            {
                $this->calls[] = ['libraryIDbyBarcode', $barcode, $branchID];
                return $this->options['memberIdData'] ?? false;
            }

            public function bookbyBarcode($barcode, $branchID)
            {
                $this->calls[] = ['bookbyBarcode', $barcode, $branchID];
                return $this->options['bookByBarcodeData'] ?? false;
            }

            public function memberDropdown($branchID, $classId, $sectionId)
            {
                $this->calls[] = ['memberDropdown', $branchID, $classId, $sectionId];
                return $this->options['memberDropdownData'] ?? false;
            }
        };

        $controller->FeesCollectionModel = new class($options) {
            private array $options;

            public function __construct(array $options)
            {
                $this->options = $options;
            }

            public function add_receipt_transction(array $receipt)
            {
                return $this->options['receiptId'] ?? false;
            }
        };

        $controller->BranchModel = new class($options) {
            private array $options;

            public function __construct(array $options)
            {
                $this->options = $options;
            }

            public function getBranchDetails($branchID)
            {
                return $this->options['branchDetails'] ?? [['branch_name' => 'Branch']];
            }
        };

        $controller->NotificationModel = new class($options) {
            private array $options;

            public function __construct(array $options)
            {
                $this->options = $options;
            }

            public function getpushNotificationStudentAndNameById($branchID, $studentID)
            {
                return $this->options['studentTokens'] ?? [];
            }
        };

        $controller->Account_model = new class {
            public function get_payment_mode_id_by_name($name)
            {
                return 1;
            }

            public function get_ledger_by_name($name, $type)
            {
                return ['id' => 1];
            }
        };

        $controller->accountingservice = new class {
            public function createVoucher(array $payload)
            {
                return 1;
            }
        };

        $controller->libraryfineservice = new class($options) {
            public array $calls = [];
            private array $options;

            public function __construct(array $options)
            {
                $this->options = $options;
            }

            public function processBookReturn(array $data)
            {
                $this->calls[] = ['processBookReturn', $data];

                if (array_key_exists('processBookReturnResult', $this->options)) {
                    return $this->options['processBookReturnResult'];
                }

                return [
                    'success' => true,
                    'message' => 'Book returned successfully',
                    'data' => [
                        'collection_type' => $data['collection_type'],
                        'fine_amount' => 0,
                        'paid_amount' => 0,
                        'due_amount' => 0,
                        'status' => null,
                        'receipt_id' => null,
                        'receipt_no' => null,
                        'voucher_id' => null,
                        'fine_ids' => [],
                        'books_returned' => count($data['books']),
                    ],
                ];
            }

            public function payFine(array $data)
            {
                $this->calls[] = ['payFine', $data];

                if (array_key_exists('payFineResult', $this->options)) {
                    return $this->options['payFineResult'];
                }

                return [
                    'success' => true,
                    'message' => 'Fine payment recorded successfully',
                    'data' => [
                        'fine_id' => $data['fine_id'],
                        'fine_amount' => 0,
                        'paid_amount' => $data['amount'],
                        'due_amount' => 0,
                        'status' => 'paid',
                        'receipt_id' => 1,
                        'receipt_no' => 'RCPT-1',
                        'voucher_id' => 1,
                    ],
                ];
            }

            public function getUnpaidFines(array $filters)
            {
                $this->calls[] = ['getUnpaidFines', $filters];

                if (array_key_exists('getUnpaidFinesResult', $this->options)) {
                    return $this->options['getUnpaidFinesResult'];
                }

                return [
                    'success' => true,
                    'message' => 'Unpaid library fines fetched successfully.',
                    'data' => [
                        'total' => 0,
                        'page' => (int) ($filters['page'] ?? 1),
                        'limit' => (int) ($filters['limit'] ?? 20),
                        'records' => [],
                    ],
                ];
            }

            public function getUnpaidFineDetails(int $studentId, int $branchId)
            {
                $this->calls[] = ['getUnpaidFineDetails', $studentId, $branchId];

                if (array_key_exists('getUnpaidFineDetailsResult', $this->options)) {
                    return $this->options['getUnpaidFineDetailsResult'];
                }

                return [
                    'success' => true,
                    'message' => 'Unpaid fine details fetched successfully.',
                    'data' => [],
                ];
            }
        };

        return $controller;
    }
}

abstract class BaseLibraryBooksearchBybooknameTest extends LibraryRange781To1267TestCase
{
    public function testReturnsBadRequestWhenNotGet(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        ob_start();
        $controller->booksearchBybookname();
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testReturnsBookSearchResults(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['book' => 'Phy', 'mermber_id' => 8, 'catID' => 1, 'sID' => 2, 'cID' => 3],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'assignedBookIds' => [10, 11],
            'bookListData' => [['id' => 12, 'book_title' => 'Physics']],
        ]);

        ob_start();
        $controller->booksearchBybookname();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Physics', $decoded[0]['book_title']);
        $this->assertSame(['getAssignedBook', 8, 99], $controller->LibraryModel->calls[0]);
    }

    public function testReturnsEmptyArrayWhenNoBooksMatch(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['book' => 'Phy', 'mermber_id' => 8, 'catID' => 1, 'sID' => 2, 'cID' => 3],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'assignedBookIds' => [],
            'bookListData' => false,
        ]);

        ob_start();
        $controller->booksearchBybookname();
        $output = ob_get_clean();

        $this->assertSame([], json_decode($output, true));
    }

    public function testReturnsInvalidTokenWhenJwtDecodeFails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->booksearchBybookname();
        $output = ob_get_clean();

        $this->assertSame(['status' => false, 'message' => INVALID_TOKEN], json_decode($output, true));
    }
}

abstract class BaseLibraryIssueLibrarybookTest extends LibraryRange781To1267TestCase
{
    public function testReturnsBadRequestWhenNotPost(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        ob_start();
        $controller->issueLibrarybook();
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testIssuesLibraryBookSuccessfully(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode([
                'arg' => [
                    'member_id' => 8,
                    'books' => [
                        ['id' => 12, 'available_qty' => 3, 'return_date' => '2026-06-30'],
                    ],
                ],
            ]),
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'bookIssueResult' => true,
            'updateResult' => true,
            'studentTokens' => [],
        ]);

        ob_start();
        $controller->issueLibrarybook();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Book issued Successfully', $decoded['msg']);
        $this->assertSame(['data_update', 'books', ['available_qty' => 2], ['id' => 12]], $controller->CommonModel->calls[0]);
    }

    public function testReturnsFailedWhenBookIssueFails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode([
                'arg' => [
                    'member_id' => 8,
                    'books' => [
                        ['id' => 12, 'available_qty' => 3, 'return_date' => '2026-06-30'],
                    ],
                ],
            ]),
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'bookIssueResult' => false,
        ]);

        ob_start();
        $controller->issueLibrarybook();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(PLEASE_TRY_AGAIN, $decoded['msg']);
    }

    public function testReturnsFailedWhenBookIsUnavailable(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode([
                'arg' => [
                    'member_id' => 8,
                    'books' => [
                        ['id' => 12, 'available_qty' => 0, 'return_date' => '2026-06-30'],
                    ],
                ],
            ]),
            'jwtData' => ['role' => 'school', 'ID' => 12],
        ]);

        ob_start();
        $controller->issueLibrarybook();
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
            'rawInput' => json_encode(['arg' => ['member_id' => 8, 'books' => []]]),
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->issueLibrarybook();
        $output = ob_get_clean();

        $this->assertSame(['status' => false, 'message' => 'Invalid token'], json_decode($output, true));
    }
}

abstract class BaseLibraryReturnedLibrarybookTest extends LibraryRange781To1267TestCase
{
    public function testReturnsBadRequestWhenNotPost(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        ob_start();
        $controller->returnedLibrarybook();
        $output = ob_get_clean();

        $this->assertSame(['Status' => 'Failed', 'data' => [], 'msg' => BAD_REQUEST], json_decode($output, true));
    }

    public function testReturnsBookSuccessfullyWithoutFine(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode([
                'arg' => [
                    'books' => json_encode([['id' => 12, 'book_issues_id' => 21, 'totalfine' => 0]]),
                    'member_id' => 8,
                    'fine' => false,
                    'amount' => 0,
                ],
            ]),
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99, 'active_session' => 2026],
            'studentTokens' => [],
        ]);

        ob_start();
        $controller->returnedLibrarybook();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('NO_FINE', $decoded['data']['collection_type']);

        [, $serviceData] = $controller->libraryfineservice->calls[0];
        $this->assertSame('NO_FINE', $serviceData['collection_type']);
        $this->assertSame(99, $serviceData['branch_id']);
        $this->assertSame(8, $serviceData['member_id']);
    }

    public function testMapsLegacyFineTrueToFinePaidCollectionType(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode([
                'arg' => [
                    'books' => json_encode([['id' => 12, 'book_issues_id' => 21, 'totalfine' => 100]]),
                    'member_id' => 8,
                    'fine' => true,
                    'amount' => 100,
                ],
            ]),
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99, 'active_session' => 2026],
            'studentTokens' => [],
        ]);

        ob_start();
        $controller->returnedLibrarybook();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        [, $serviceData] = $controller->libraryfineservice->calls[0];
        $this->assertSame('FINE_PAID', $serviceData['collection_type']);
        $this->assertEquals(100.0, $serviceData['amount']);
    }

    public function testAcceptsExplicitFinePayLaterCollectionType(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode([
                'arg' => [
                    'books' => json_encode([['id' => 12, 'book_issues_id' => 21, 'totalfine' => 100]]),
                    'member_id' => 8,
                    'collection_type' => 'FINE_PAY_LATER',
                    'amount' => 0,
                ],
            ]),
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99, 'active_session' => 2026],
            'processBookReturnResult' => [
                'success' => true,
                'message' => 'Book returned successfully',
                'data' => [
                    'collection_type' => 'FINE_PAY_LATER',
                    'fine_amount' => 100.0,
                    'paid_amount' => 0.0,
                    'due_amount' => 100.0,
                    'status' => 'unpaid',
                    'receipt_id' => null,
                    'receipt_no' => null,
                    'voucher_id' => null,
                    'fine_ids' => [789],
                    'books_returned' => 1,
                ],
            ],
            'studentTokens' => [],
        ]);

        ob_start();
        $controller->returnedLibrarybook();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('FINE_PAY_LATER', $decoded['data']['collection_type']);
        $this->assertEquals(100.0, $decoded['data']['due_amount']);
        $this->assertNull($decoded['data']['receipt_id']);
        [, $serviceData] = $controller->libraryfineservice->calls[0];
        $this->assertSame('FINE_PAY_LATER', $serviceData['collection_type']);
    }

    public function testReturnsFailedWhenServiceRejectsTheRequest(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode([
                'arg' => [
                    'books' => json_encode([['id' => 12, 'book_issues_id' => 21, 'totalfine' => 0]]),
                    'member_id' => 8,
                    'fine' => false,
                    'amount' => 0,
                ],
            ]),
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99, 'active_session' => 2026],
            'processBookReturnResult' => [
                'success' => false,
                'message' => 'Unable to return book id 12',
                'data' => [],
            ],
        ]);

        ob_start();
        $controller->returnedLibrarybook();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('Unable to return book id 12', $decoded['msg']);
    }

    public function testReturns401WhenJwtDecodeThrowsException(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode([
                'arg' => [
                    'books' => json_encode([]),
                    'member_id' => 8,
                    'fine' => false,
                    'amount' => 0,
                ],
            ]),
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->returnedLibrarybook();
        $output = ob_get_clean();

        $this->assertSame(['Status' => 'Failed', 'data' => [], 'msg' => 'Invalid token'], json_decode($output, true));
    }
}

abstract class BaseLibraryPayLibraryFineTest extends LibraryRange781To1267TestCase
{
    public function testReturnsBadRequestWhenNotPost(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        ob_start();
        $controller->payLibraryFine();
        $output = ob_get_clean();

        $this->assertSame(['Status' => 'Failed', 'data' => [], 'msg' => BAD_REQUEST], json_decode($output, true));
    }

    public function testPaysAnExistingFineSuccessfully(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode([
                'arg' => [
                    'fine_id' => 789,
                    'member_id' => 8,
                    'amount' => 100,
                    'payment_type' => 'Cash',
                ],
            ]),
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99, 'active_session' => 2026],
            'payFineResult' => [
                'success' => true,
                'message' => 'Fine payment recorded successfully',
                'data' => [
                    'fine_id' => 789,
                    'fine_amount' => 100.0,
                    'paid_amount' => 100.0,
                    'due_amount' => 0.0,
                    'status' => 'paid',
                    'receipt_id' => 123,
                    'receipt_no' => 'RCPT-1',
                    'voucher_id' => 456,
                ],
            ],
        ]);

        ob_start();
        $controller->payLibraryFine();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('paid', $decoded['data']['status']);
        $this->assertEquals(0.0, $decoded['data']['due_amount']);

        [, $serviceData] = $controller->libraryfineservice->calls[0];
        $this->assertSame(789, $serviceData['fine_id']);
        $this->assertEquals(100.0, $serviceData['amount']);
        $this->assertSame(99, $serviceData['branch_id']);
    }

    public function testReturnsFailedForOverpayment(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode([
                'arg' => [
                    'fine_id' => 789,
                    'member_id' => 8,
                    'amount' => 500,
                    'payment_type' => 'Cash',
                ],
            ]),
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99, 'active_session' => 2026],
            'payFineResult' => [
                'success' => false,
                'message' => 'Payment exceeds due amount',
                'data' => [],
            ],
        ]);

        ob_start();
        $controller->payLibraryFine();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('Payment exceeds due amount', $decoded['msg']);
    }

    public function testReturns401WhenJwtDecodeThrowsException(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode([
                'arg' => ['fine_id' => 789, 'amount' => 100],
            ]),
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->payLibraryFine();
        $output = ob_get_clean();

        $this->assertSame(['Status' => 'Failed', 'data' => [], 'msg' => 'Invalid token'], json_decode($output, true));
    }
}

abstract class BaseLibraryGetUnpaidLibraryFinesTest extends LibraryRange781To1267TestCase
{
    public function testReturnsBadRequestWhenNotPost(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        ob_start();
        $controller->getUnpaidLibraryFines();
        $output = ob_get_clean();

        $this->assertSame(['Status' => 'Failed', 'data' => [], 'msg' => BAD_REQUEST], json_decode($output, true));
    }

    public function testReturnsUnpaidFinesWithNoFilters(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode(['arg' => []]),
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99, 'active_session' => 2026],
            'getUnpaidFinesResult' => [
                'success' => true,
                'message' => 'Unpaid library fines fetched successfully.',
                'data' => [
                    'total' => 1,
                    'page' => 1,
                    'limit' => 20,
                    'records' => [[
                        'student_id' => 101, 'admission_no' => 'ADM00101', 'student_name' => 'Rahul Sharma',
                        'class_id' => 5, 'class_name' => 'Class 5', 'section_id' => 2, 'section_name' => 'A',
                        'fine_count' => 2, 'total_fine_amount' => 700.0, 'total_paid_amount' => 400.0,
                        'total_due_amount' => 300.0,
                    ]],
                ],
            ],
        ]);

        ob_start();
        $controller->getUnpaidLibraryFines();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(1, $decoded['data']['total']);
        $this->assertSame('Rahul Sharma', $decoded['data']['records'][0]['student_name']);
        $this->assertEquals(300.0, $decoded['data']['records'][0]['total_due_amount']);

        [, $serviceFilters] = $controller->libraryfineservice->calls[0];
        $this->assertSame(99, $serviceFilters['branch_id']);
        $this->assertSame(2026, $serviceFilters['session_id']);
    }

    public function testForwardsClassSectionStudentAndNameFilters(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode([
                'arg' => [
                    'class_id' => 5, 'section_id' => 2, 'student_id' => 101,
                    'student_name' => 'rah', 'fine_id' => 789, 'page' => 2, 'limit' => 10,
                ],
            ]),
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99, 'active_session' => 2026],
        ]);

        ob_start();
        $controller->getUnpaidLibraryFines();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);

        [, $serviceFilters] = $controller->libraryfineservice->calls[0];
        $this->assertSame(5, $serviceFilters['class_id']);
        $this->assertSame(2, $serviceFilters['section_id']);
        $this->assertSame(101, $serviceFilters['student_id']);
        $this->assertSame('rah', $serviceFilters['student_name']);
        $this->assertSame(789, $serviceFilters['fine_id']);
        $this->assertSame(2, $serviceFilters['page']);
        $this->assertSame(10, $serviceFilters['limit']);
    }

    public function testReturnsEmptyRecordsWhenNoUnpaidFinesFound(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode(['arg' => ['student_name' => 'Nobody']]),
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99, 'active_session' => 2026],
            'getUnpaidFinesResult' => [
                'success' => true,
                'message' => 'No unpaid library fines found.',
                'data' => ['total' => 0, 'page' => 1, 'limit' => 20, 'records' => []],
            ],
        ]);

        ob_start();
        $controller->getUnpaidLibraryFines();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(0, $decoded['data']['total']);
        $this->assertSame([], $decoded['data']['records']);
    }

    public function testReturnsBadRequestForNonNumericClassId(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode(['arg' => ['class_id' => 'abc']]),
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99, 'active_session' => 2026],
        ]);

        ob_start();
        $controller->getUnpaidLibraryFines();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertCount(0, $controller->libraryfineservice->calls);
    }

    public function testReturnsBadRequestForInvalidPage(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode(['arg' => ['page' => 0]]),
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99, 'active_session' => 2026],
        ]);

        ob_start();
        $controller->getUnpaidLibraryFines();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('Page must be a positive integer', $decoded['msg']);
    }

    public function testReturns401WhenJwtDecodeThrowsException(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode(['arg' => []]),
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->getUnpaidLibraryFines();
        $output = ob_get_clean();

        $this->assertSame(['Status' => 'Failed', 'data' => [], 'msg' => 'Invalid token'], json_decode($output, true));
    }
}

abstract class BaseLibraryGetUnpaidLibraryFineDetailsTest extends LibraryRange781To1267TestCase
{
    public function testReturnsBadRequestWhenNotPost(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        ob_start();
        $controller->getUnpaidLibraryFineDetails();
        $output = ob_get_clean();

        $this->assertSame(['Status' => 'Failed', 'data' => [], 'msg' => BAD_REQUEST], json_decode($output, true));
    }

    public function testReturnsRequiredFieldWhenStudentIdMissing(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode(['arg' => []]),
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
        ]);

        ob_start();
        $controller->getUnpaidLibraryFineDetails();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);
    }

    public function testReturnsFineDetailsForStudent(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode(['arg' => ['student_id' => 101]]),
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'getUnpaidFineDetailsResult' => [
                'success' => true,
                'message' => 'Unpaid fine details fetched successfully.',
                'data' => [[
                    'fine_id' => 789, 'book_title' => 'Physics', 'issue_date' => '2026-06-01',
                    'return_date' => '2026-06-15', 'fine_amount' => 500.0, 'paid_amount' => 200.0,
                    'due_amount' => 300.0, 'status' => 'partial',
                ]],
            ],
        ]);

        ob_start();
        $controller->getUnpaidLibraryFineDetails();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(789, $decoded['data'][0]['fine_id']);
        $this->assertSame('partial', $decoded['data'][0]['status']);

        [, $studentId, $branchId] = $controller->libraryfineservice->calls[0];
        $this->assertSame(101, $studentId);
        $this->assertSame(99, $branchId);
    }

    public function testReturns401WhenJwtDecodeThrowsException(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode(['arg' => ['student_id' => 101]]),
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->getUnpaidLibraryFineDetails();
        $output = ob_get_clean();

        $this->assertSame(['Status' => 'Failed', 'data' => [], 'msg' => 'Invalid token'], json_decode($output, true));
    }
}

abstract class BaseLibrarySearchStudentandBookTest extends LibraryRange781To1267TestCase
{
    public function testReturnsBadRequestWhenNotGet(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        ob_start();
        $controller->searchStudentandBook();
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testReturnsNoDataWhenTotalRowsIsZero(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['page' => 1, 'per_page' => 10, 'section_id' => 2, 'class_id' => 3, 'start_date' => '2026-06-01', 'end_date' => '2026-06-30'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'totalRows' => 0,
        ]);

        ob_start();
        $controller->searchStudentandBook();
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
            'get' => ['page' => 3, 'per_page' => 2, 'section_id' => 2, 'class_id' => 3, 'start_date' => '2026-06-01', 'end_date' => '2026-06-30'],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'totalRows' => 3,
        ]);

        ob_start();
        $controller->searchStudentandBook();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg']);
    }

    public function testReturnsPaginatedStudentBooksWithFineCalculation(): void
    {
        $lateDate = date('Y-m-d', time() - 86400);

        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['page' => 1, 'per_page' => 2, 'section_id' => 2, 'class_id' => 3, 'start_date' => '2026-06-01', 'end_date' => '2026-06-30'],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'totalRows' => 3,
            'studentBookListData' => [[
                'return_date' => $lateDate,
                'issue_date' => '2026-06-01',
                'fine_amount' => '5',
            ]],
        ]);

        ob_start();
        $controller->searchStudentandBook();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(1, $decoded['data'][0]['day_late']);
        $this->assertEquals(5.0, $decoded['data'][0]['totalfine']);
        $this->assertEquals(2.0, $decoded['pagination']['total_pages']);
    }

    public function testReturnsNoDataWhenSearchQueryFails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['page' => 1, 'per_page' => 2, 'section_id' => 2, 'class_id' => 3, 'start_date' => '2026-06-01', 'end_date' => '2026-06-30'],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'totalRows' => 3,
            'studentBookListData' => false,
        ]);

        ob_start();
        $controller->searchStudentandBook();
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
            'get' => ['page' => 1, 'per_page' => 2, 'section_id' => 2, 'class_id' => 3, 'start_date' => '2026-06-01', 'end_date' => '2026-06-30'],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->searchStudentandBook();
        $output = ob_get_clean();

        $this->assertSame(['status' => false, 'message' => INVALID_TOKEN], json_decode($output, true));
    }
}

abstract class BaseLibraryNotissuedBooklistbyIDTest extends LibraryRange781To1267TestCase
{
    public function testReturnsBadRequestWhenNotPost(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        ob_start();
        $controller->notissuedBooklistbyID();
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testReturnsNotIssuedBookList(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode(['id' => 8]),
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'issuedBookIds' => [['book_id' => 10], ['book_id' => 11]],
            'notIssuedBooks' => [['id' => 12, 'book_title' => 'Physics']],
        ]);

        ob_start();
        $controller->notissuedBooklistbyID();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Physics', $decoded['data'][0]['book_title']);
    }

    public function testReturnsAllBooksWhenNoIssuedBooksExist(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode(['id' => 8]),
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'issuedBookIds' => false,
            'allBooks' => [['id' => 13, 'book_title' => 'Chemistry']],
        ]);

        ob_start();
        $controller->notissuedBooklistbyID();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Chemistry', $decoded['data'][0]['book_title']);
    }

    public function testReturnsPleaseTryAgainWhenFallbackListFails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode(['id' => 8]),
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'issuedBookIds' => false,
            'allBooks' => false,
        ]);

        ob_start();
        $controller->notissuedBooklistbyID();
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
            'rawInput' => json_encode(['id' => 8]),
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->notissuedBooklistbyID();
        $output = ob_get_clean();

        $this->assertSame(['status' => false, 'message' => 'Invalid token'], json_decode($output, true));
    }
}

abstract class BaseLibraryIssuedBookListTest extends LibraryRange781To1267TestCase
{
    public function testReturnsBadRequestWhenNotGet(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        ob_start();
        $controller->issuedBookList();
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testReturnsIssuedBookListWithLateFineCalculation(): void
    {
        $lateDate = date('Y-m-d', time() - 86400);
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['id' => 8],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'issuedBookListData' => [[
                'return_date' => $lateDate,
                'issue_date' => '2026-06-01',
                'fine_amount' => '5',
            ]],
        ]);

        ob_start();
        $controller->issuedBookList();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Issued book list', $decoded['msg']);
        $this->assertSame(1, $decoded['data'][0]['day_late']);
        $this->assertEquals(5.0, $decoded['data'][0]['totalfine']);
    }

    public function testReturnsNoBooksAssignedWhenListIsEmpty(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['id' => 8],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'issuedBookListData' => false,
        ]);

        ob_start();
        $controller->issuedBookList();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
        $this->assertSame('No Books Assigned', $decoded['msg']);
    }

    public function testReturns401WhenJwtDecodeThrowsException(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['id' => 8],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->issuedBookList();
        $output = ob_get_clean();

        $this->assertSame(['status' => false, 'message' => 'Invalid token'], json_decode($output, true));
    }
}

abstract class BaseLibraryYeardropdownforLibraryTest extends LibraryRange781To1267TestCase
{
    public function testReturnsBadRequestWhenNotPost(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        ob_start();
        $controller->yeardropdownforLibrary();
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testReturnsYearDropdownData(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode([]),
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'yearDropdownData' => [['year' => '2026']],
        ]);

        ob_start();
        $controller->yeardropdownforLibrary();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('2026', $decoded['data'][0]['year']);
    }

    public function testReturnsNoDataWhenYearDropdownIsEmpty(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode([]),
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'yearDropdownData' => false,
        ]);

        ob_start();
        $controller->yeardropdownforLibrary();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testReturns401WhenJwtDecodeThrowsException(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode([]),
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->yeardropdownforLibrary();
        $output = ob_get_clean();

        $this->assertSame(['status' => false, 'message' => 'Invalid token'], json_decode($output, true));
    }
}

abstract class BaseLibraryMonthdropdownforLibraryTest extends LibraryRange781To1267TestCase
{
    public function testReturnsBadRequestWhenNotPost(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        ob_start();
        $controller->monthdropdownforLibrary();
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testReturnsMonthDropdownData(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode(['year' => '2026']),
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'monthDropdownData' => [['month' => 'June']],
        ]);

        ob_start();
        $controller->monthdropdownforLibrary();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('June', $decoded['data'][0]['month']);
    }

    public function testReturnsNoDataWhenMonthDropdownIsEmpty(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode(['year' => '2026']),
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'monthDropdownData' => false,
        ]);

        ob_start();
        $controller->monthdropdownforLibrary();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testReturns401WhenJwtDecodeThrowsException(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode(['year' => '2026']),
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->monthdropdownforLibrary();
        $output = ob_get_clean();

        $this->assertSame(['status' => false, 'message' => 'Invalid token'], json_decode($output, true));
    }
}

abstract class BaseLibraryStudentMemberIdTest extends LibraryRange781To1267TestCase
{
    public function testReturnsBadRequestWhenNotGet(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        ob_start();
        $controller->studentMemberId();
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testReturnsStudentMemberIdData(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['barcode' => 'B-1'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'memberIdData' => [['library_card_no' => 'LIB-1']],
        ]);

        ob_start();
        $controller->studentMemberId();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('LIB-1', $decoded['data'][0]['library_card_no']);
    }

    public function testReturnsNoDataWhenBarcodeIsMissing(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['barcode' => 'B-1'],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'memberIdData' => false,
        ]);

        ob_start();
        $controller->studentMemberId();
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
            'get' => ['barcode' => 'B-1'],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->studentMemberId();
        $output = ob_get_clean();

        $this->assertSame(['status' => false, 'message' => INVALID_TOKEN], json_decode($output, true));
    }
}

abstract class BaseLibraryBookSearchByBarCodeTest extends LibraryRange781To1267TestCase
{
    public function testReturnsBadRequestWhenNotGet(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        ob_start();
        $controller->bookSearchByBarCode();
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testReturnsBookDataByBarcode(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['barcode' => 'B-1'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'bookByBarcodeData' => [['book_title' => 'Physics']],
        ]);

        ob_start();
        $controller->bookSearchByBarCode();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Physics', $decoded['data'][0]['book_title']);
    }

    public function testReturnsNoDataWhenBarcodeIsMissing(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['barcode' => 'B-1'],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'bookByBarcodeData' => false,
        ]);

        ob_start();
        $controller->bookSearchByBarCode();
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
            'get' => ['barcode' => 'B-1'],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->bookSearchByBarCode();
        $output = ob_get_clean();

        $this->assertSame(['status' => false, 'message' => INVALID_TOKEN], json_decode($output, true));
    }
}

abstract class BaseLibraryMemberDropdownTest extends LibraryRange781To1267TestCase
{
    public function testReturnsBadRequestWhenNotGet(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        ob_start();
        $controller->memberDropdown();
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testReturnsMemberDropdownData(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['class' => 2, 'section' => 3],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'memberDropdownData' => [['full_name' => 'John Doe']],
        ]);

        ob_start();
        $controller->memberDropdown();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('John Doe', $decoded[0]['full_name']);
    }

    public function testReturnsFailedPayloadWhenDropdownIsEmpty(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['class' => 2, 'section' => 3],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'memberDropdownData' => false,
        ]);

        ob_start();
        $controller->memberDropdown();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
    }

    public function testReturns401WhenJwtDecodeThrowsException(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['class' => 2, 'section' => 3],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->memberDropdown();
        $output = ob_get_clean();

        $this->assertSame(['status' => false, 'message' => 'Invalid token'], json_decode($output, true));
    }
}
