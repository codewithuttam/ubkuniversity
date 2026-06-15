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

final class TransportGetStudentTransportFeesDetailsTest extends TestCase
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

        $controller->CommonModel = new class($options) {
            public array $calls = [];
            public function __construct(private array $options) {}
            public function fetch_all_table_new(string $table, array $where)
            {
                $this->calls[] = ['fetch_all_table_new', $table, $where];
                return $this->options['sessionDetails'] ?? [];
            }
        };

        $controller->TransportModel = new class($options) {
            public array $calls = [];
            public function __construct(private array $options) {}
            public function studentDetailsByClassSection($class, $section, $studentID, $branchID, $sessionID)
            {
                $this->calls[] = ['studentDetailsByClassSection', $class, $section, $studentID, $branchID, $sessionID];
                return $this->options['studentData'] ?? [];
            }
            public function getStudentPaidTansportFees($studentID, $branchID, $endYearMonth, $startYearMonth)
            {
                $this->calls[] = ['getStudentPaidTansportFees', $studentID, $branchID, $endYearMonth, $startYearMonth];
                return $this->options['paidFees'] ?? false;
            }
            public function getStudentDueTansportFees($studentID, $branchID, $startYearMonth, $rootCost)
            {
                $this->calls[] = ['getStudentDueTansportFees', $studentID, $branchID, $startYearMonth, $rootCost];
                return $this->options['dueFees'] ?? false;
            }
            public function getStudentupcomingTansportFeess($studentID, $branchID, $endYearMonth, $rootCost)
            {
                $this->calls[] = ['getStudentupcomingTansportFeess', $studentID, $branchID, $endYearMonth, $rootCost];
                return $this->options['upcomingFees'] ?? false;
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
        $controller->getStudentTransportFeesDetails();
        $output = ob_get_clean();

        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], json_decode($output, true));
    }

    public function testReturnsAggregatedStudentTransportFeesDetails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['student_id' => 10, 'session_id' => 7],
            'jwtData' => ['role' => 'employee', 'ID' => 5, 'branchID' => 99],
            'sessionDetails' => [[
                'start_date' => '2026-04-01',
                'end_date' => '2027-03-31',
            ]],
            'studentData' => [[
                'student_id' => 10,
                'start_date' => '2026-05-15',
                'rootCost' => 500,
            ]],
            'paidFees' => [
                ['amount' => 100.25],
                ['amount' => 99.75],
            ],
            'dueFees' => [
                ['amount' => 50],
                ['amount' => 25.5],
            ],
            'upcomingFees' => [
                ['amount' => 75.25],
            ],
        ]);

        ob_start();
        $controller->getStudentTransportFeesDetails();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertEquals(200.0, $decoded['data'][0]['total_paid']);
        $this->assertEquals(75.5, $decoded['data'][0]['total_due']);
        $this->assertEquals(75.25, $decoded['data'][0]['total_upcoming_amount']);
        $this->assertSame('2026-05', $controller->TransportModel->calls[1][4]);
        $this->assertSame('2027-03', $controller->TransportModel->calls[1][3]);
    }

    public function testSetsPaidToNullWhenNoPaidFeesExist(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['student_id' => 10, 'session_id' => 7],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'sessionDetails' => [[
                'start_date' => '2026-04-01',
                'end_date' => '2027-03-31',
            ]],
            'studentData' => [[
                'student_id' => 10,
                'start_date' => '2026-04-01',
                'rootCost' => 500,
            ]],
            'paidFees' => false,
            'dueFees' => false,
            'upcomingFees' => false,
        ]);

        ob_start();
        $controller->getStudentTransportFeesDetails();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertNull($decoded['data'][0]['paid']);
        $this->assertEquals(0.0, $decoded['data'][0]['total_paid']);
        $this->assertEquals(0.0, $decoded['data'][0]['total_due']);
        $this->assertEquals(0.0, $decoded['data'][0]['total_upcoming_amount']);
    }

    public function testReturnsJwtExceptionMessageWhenDecodeFails(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        ob_start();
        $controller->getStudentTransportFeesDetails();
        $output = ob_get_clean();

        $this->assertSame(['status' => false, 'message' => 'Invalid token'], json_decode($output, true));
    }
}
