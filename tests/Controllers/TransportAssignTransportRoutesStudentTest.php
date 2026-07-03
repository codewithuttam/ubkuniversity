<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if (!defined('BAD_REQUEST')) {
    define('BAD_REQUEST', 'BAD REQUEST');
}
if (!defined('REQUIRED_FIELD')) {
    define('REQUIRED_FIELD', 'REQUIRED FIELD');
}

if (!function_exists('pushnotificationCommunicationNew')) {
    function pushnotificationCommunicationNew($title, $message, $deviceToken, $type, $branchID): void
    {
        $GLOBALS['pushnotification_calls'][] = [
            'title' => $title,
            'message' => $message,
            'device_token' => $deviceToken,
            'type' => $type,
            'branch_id' => $branchID,
        ];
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

final class TransportAssignTransportRoutesStudentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['pushnotification_calls'] = [];
    }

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

        $controller->FeesCollectionModel = new class($options) {
            public array $calls = [];
            private array $options;

            public function __construct(array $options)
            {
                $this->options = $options;
            }

            public function add_receipt_transctions(array $data)
            {
                $this->calls[] = ['add_receipt_transctions', $data];
                return $this->options['receiptResult'] ?? false;
            }
        };

        $controller->BranchModel = new class($options) {
            public function __construct(private array $options) {}

            public function getBranchDetails($branchID)
            {
                return $this->options['branchDetails'] ?? [['branch_name' => 'Principal']];
            }
        };

        $controller->NotificationModel = new class($options) {
            public function __construct(private array $options) {}

            public function getpushNotificationStudentTransportAndNameById($branchID, $studentID)
            {
                return $this->options['studentToken'] ?? [];
            }
        };

        $controller->CommonModel = new class($options) {
            public array $calls = [];
            public function __construct(private array $options) {}

            public function data_insert(string $table, array $data)
            {
                $this->calls[] = ['data_insert', $table, $data];
                return $this->options['notificationInsertResult'] ?? 1;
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
        $controller->assignTransportRoutesStudent();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], $decoded);
    }

    public function testRequiresRouteAndStudentId(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => [
                'fk_route_id' => '',
                'student_id' => '',
            ],
        ]);

        ob_start();
        $controller->assignTransportRoutesStudent();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);
    }

    public function testReturnsFailureWhenStudentAlreadyAssigned(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'post' => [
                'fk_route_id' => 4,
                'student_id' => 10,
                'vehicle_id' => 2,
                'start_date' => '2026-06-12',
                'stop_id' => 8,
                'rootCost' => '500',
            ],
            'receiptResult' => false,
        ]);

        ob_start();
        $controller->assignTransportRoutesStudent();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('This student already assigned to a route', $decoded['msg']);
    }

    public function testAssignsTransportSuccessfullyWithoutNotificationToken(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'post' => [
                'fk_route_id' => 4,
                'student_id' => 10,
                'vehicle_id' => 2,
                'start_date' => '2026-06-12',
                'stop_id' => 8,
                'rootCost' => '500',
            ],
            'receiptResult' => 15,
            'studentToken' => [],
        ]);

        ob_start();
        $controller->assignTransportRoutesStudent();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Transport assigned Successfully', $decoded['msg']);
        $this->assertCount(0, $GLOBALS['pushnotification_calls']);
        $this->assertSame([], $controller->CommonModel->calls);
    }

    public function testAssignsTransportAndSendsNotification(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'post' => [
                'fk_route_id' => 4,
                'student_id' => 10,
                'vehicle_id' => 2,
                'start_date' => '2026-06-12',
                'stop_id' => 8,
                'rootCost' => '500',
            ],
            'receiptResult' => 15,
            'branchDetails' => [['branch_name' => 'UBK School']],
            'studentToken' => [[
                'stop_name' => 'Main Stop',
                'route_title' => 'Route A',
                'full_name' => 'John Doe',
                'device_token' => 'device-123',
            ]],
            'notificationInsertResult' => 44,
        ]);

        ob_start();
        $controller->assignTransportRoutesStudent();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Transport assigned Successfully', $decoded['msg']);
        $this->assertCount(1, $GLOBALS['pushnotification_calls']);
        $this->assertSame('Transport Assiged', $GLOBALS['pushnotification_calls'][0]['title']);
        $this->assertSame('device-123', $GLOBALS['pushnotification_calls'][0]['device_token']);

        $calls = $controller->CommonModel->calls;
        $this->assertCount(1, $calls);
        $this->assertSame('notification_table', $calls[0][1]);
        $this->assertSame(10, $calls[0][2]['student_id']);
        $this->assertSame(12, $calls[0][2]['fk_branchID']);
        $this->assertSame('student', $calls[0][2]['type']);
    }

    public function testReturns401WhenJwtDecodeThrowsException(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'post' => [
                'fk_route_id' => 4,
                'student_id' => 10,
            ],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->assignTransportRoutesStudent();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame(false, $decoded['status']);
        $this->assertSame('Invalid token', $decoded['message']);
    }
}

