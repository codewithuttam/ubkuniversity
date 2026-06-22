<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if (!defined('BAD_REQUEST')) {
    define('BAD_REQUEST', 'BAD REQUEST');
}

if (!function_exists('genratevsgraph')) {
    function genratevsgraph($data, $label1, $label2): array
    {
        $labels = [];
        $income = [];
        $expense = [];

        foreach ((array) $data as $row) {
            $labels[] = (string) ($row['month'] ?? '');
            $income[] = $row['issue_books'] ?? 0;
            $expense[] = $row['return_books'] ?? 0;
        }

        return [
            'labels' => $labels,
            'datasets' => [
                ['label' => $label1, 'data' => $income],
                ['label' => $label2, 'data' => $expense],
            ],
        ];
    }
}

if (!function_exists('genratePieChartforadmin')) {
    function genratePieChartforadmin($data, $colors): array
    {
        return [
            'labels' => array_keys((array) $data),
            'datasets' => [
                [
                    'data' => array_values((array) $data),
                    'backgroundColor' => $colors,
                ],
            ],
        ];
    }
}

if (class_exists('DashBoard', false)) {
    return;
}

require_once APPPATH . 'controllers/api/branchapi/Dashboard.php';

/**
 * @runInSeparateProcess
 * @preserveGlobalState disabled
 */
final class DashboardTest extends TestCase
{
    public function testConstructorInitializesController(): void
    {
        $controller = new Dashboard();

        $this->assertInstanceOf(Dashboard::class, $controller);
        $this->assertNotNull($controller->load);
        $this->assertNotNull($controller->objOfJwt);
    }

    public static function publicMethodProvider(): array
    {
        $ref = new ReflectionClass(Dashboard::class);
        $methods = [];

        foreach ($ref->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->getDeclaringClass()->getName() !== Dashboard::class) {
                continue;
            }
            if ($method->getName() === '__construct') {
                continue;
            }
            $methods[] = [$method->getName()];
        }

        return $methods;
    }

    /**
     * @dataProvider publicMethodProvider
     */
    public function testEachPublicMethodProducesJsonOnSmokeSuccess(string $methodName): void
    {
        $controller = $this->makeController();

        ob_start();
        $controller->{$methodName}();
        $output = (string) ob_get_clean();

        $this->assertJson($output, "Non-JSON output for {$methodName}: {$output}");
    }

    /**
     * @dataProvider publicMethodProvider
     */
    public function testEachPublicMethodHandlesInvalidRequestMethod(string $methodName): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        ob_start();
        $thrown = null;
        try {
            $controller->{$methodName}();
        } catch (Throwable $throwable) {
            $thrown = $throwable;
        }
        $output = (string) ob_get_clean();

        $this->assertJson($output, "Invalid request method did not produce JSON for {$methodName}");
        $decoded = json_decode($output, true);
        $this->assertTrue(is_array($decoded));
        $this->assertNotNull($thrown || ($decoded['status'] ?? null) === 400 || ($decoded['Status'] ?? null) === 'Failed');
    }

    /**
     * @dataProvider publicMethodProvider
     */
    public function testEachPublicMethodHandlesAuthFailure(string $methodName): void
    {
        $controller = $this->makeController([
            'headers' => ['Authorization' => 'Bearer invalid'],
            'jwtThrows' => true,
        ]);

        ob_start();
        $controller->{$methodName}();
        $output = (string) ob_get_clean();

        $this->assertJson($output, "Auth failure did not produce JSON for {$methodName}: {$output}");
    }

    public function testIndexReturnsDashboardMetrics(): void
    {
        $controller = $this->makeController();

        ob_start();
        $controller->index();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame(120, $decoded['student'] ?? null);
        $this->assertSame(10, $decoded['teacher_absent'] ?? null);
        $this->assertSame(5, $decoded['staff_absent'] ?? null);
    }

    public function testIndexRejectsMissingAuthorizationHeader(): void
    {
        $controller = $this->makeController([
            'headers' => [],
        ]);

        ob_start();
        $controller->index();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertFalse($decoded['status'] ?? true);
        $this->assertSame('Authorization header missing', $decoded['message'] ?? null);
    }

    public function testIndexSupportsSchoolRoleBranchIdResolution(): void
    {
        $controller = $this->makeController([
            'jwtData' => ['role' => 'school', 'ID' => 15, 'active_session' => 9],
        ]);

        ob_start();
        $controller->index();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame(120, $decoded['student'] ?? null);
    }

    public function testBranchStatusReturnsSuccessPayload(): void
    {
        $controller = $this->makeController([
            'jwtData' => ['role' => 'school', 'ID' => 15, 'active_session' => 9],
            'branchStatus' => ['branch_status' => 'inactive'],
        ]);

        ob_start();
        $controller->branchStatus();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status'] ?? null);
        $this->assertSame('inactive', $decoded['data']['branch_status'] ?? null);
    }

    public function testIncomeVsExpenseReturnsCachedGraph(): void
    {
        $cached = ['labels' => ['Jan'], 'datasets' => [['label' => 'Income', 'data' => [100]]]];
        $controller = $this->makeController([
            'redisCache' => [
                'branch:income_vs_expense_graph:7' => json_encode($cached),
            ],
        ]);

        ob_start();
        $controller->incomeVSexpenseBarChartforBranch();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame($cached, $decoded);
    }

    public function testIncomeVsExpenseReturnsEmptyDatasetWhenNoDataFound(): void
    {
        $controller = $this->makeController([
            'incomeData' => [],
            'expenseData' => [],
        ]);

        ob_start();
        $controller->incomeVSexpenseBarChartforBranch();
        $output = (string) ob_get_clean();

        $this->assertSame('{"labels":[],"datasets":[]}', $output);
    }

    public function testIncomeVsExpenseCoversSchoolAndExpenseOnlyMonthBranches(): void
    {
        $controller = $this->makeController([
            'jwtData' => ['role' => 'school', 'ID' => 15, 'active_session' => 9],
            'incomeData' => [
                ['month' => 1, 'issue_books' => 100],
            ],
            'expenseData' => [
                ['month' => 2, 'return_books' => 75],
            ],
        ]);

        ob_start();
        $controller->incomeVSexpenseBarChartforBranch();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame(['1', '2'], $decoded['labels'] ?? null);
    }

    public function testPaymentReceivePiechartReturnsChartData(): void
    {
        $controller = $this->makeController();

        ob_start();
        $controller->paymentreceivePiechart();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame(['cash', 'online'], $decoded['labels'] ?? null);
    }

    public function testPaymentReceivePiechartRejectsInvalidBranchId(): void
    {
        $controller = $this->makeController([
            'jwtData' => ['role' => 'admin', 'branchID' => 0, 'active_session' => 9],
        ]);

        ob_start();
        $controller->paymentreceivePiechart();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertFalse($decoded['status'] ?? true);
        $this->assertSame('invalid branch id', $decoded['message'] ?? null);
    }

    public function testPaymentReceivePiechartRejectsMissingAuthorizationHeader(): void
    {
        $controller = $this->makeController([
            'headers' => [],
        ]);

        ob_start();
        $controller->paymentreceivePiechart();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertFalse($decoded['status'] ?? true);
        $this->assertSame('Authorization header missing', $decoded['message'] ?? null);
    }

    public function testPaymentReceivePiechartReturnsEmptyDatasetWhenNoPaymentsExist(): void
    {
        $controller = $this->makeController([
            'pieData' => [],
        ]);

        ob_start();
        $controller->paymentreceivePiechart();
        $output = (string) ob_get_clean();

        $this->assertSame('{"labels":[],"datasets":[]}', $output);
    }

    public function testPaymentReceivePiechartUsesCachedChartForSchoolRole(): void
    {
        $cached = ['labels' => ['cash'], 'datasets' => [['data' => [1500]]]];
        $controller = $this->makeController([
            'jwtData' => ['role' => 'school', 'ID' => 15, 'active_session' => 9],
            'redisCache' => [
                'branch:payment_receive_pie:15:9' => json_encode($cached),
            ],
        ]);

        ob_start();
        $controller->paymentreceivePiechart();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame($cached, $decoded);
    }

    public function testPaymentReceivePiechartHandlesTruthyEmptyCollection(): void
    {
        $controller = $this->makeController([
            'pieData' => new ArrayObject([]),
        ]);

        ob_start();
        $controller->paymentreceivePiechart();
        $output = (string) ob_get_clean();

        $this->assertSame('{"labels":[],"datasets":[]}', $output);
    }

    public function testGetBranchNotificationsReturnsNotificationsAndCount(): void
    {
        $controller = $this->makeController([
            'notifications' => [
                ['title' => 'Fee reminder'],
                ['title' => 'Exam notice'],
            ],
            'notificationCount' => 2,
        ]);

        ob_start();
        $controller->getBranchNotifications();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status'] ?? null);
        $this->assertCount(2, $decoded['data']['notifications'] ?? []);
        $this->assertSame(2, $decoded['data']['noti_count'] ?? null);
    }

    public function testGetBranchNotificationsRejectsMissingAuthorizationHeader(): void
    {
        $controller = $this->makeController([
            'headers' => [],
        ]);

        ob_start();
        $controller->getBranchNotifications();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertFalse($decoded['status'] ?? true);
        $this->assertSame('Authorization header missing', $decoded['message'] ?? null);
    }

    public function testGetBranchNotificationsSupportsSchoolRoleBranchIdResolution(): void
    {
        $controller = $this->makeController([
            'jwtData' => ['role' => 'school', 'ID' => 15, 'active_session' => 9],
        ]);

        ob_start();
        $controller->getBranchNotifications();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status'] ?? null);
    }

    public function testGetStudentBirthdayReturnsSuccessResponse(): void
    {
        $controller = $this->makeController([
            'studentBirthdays' => [
                ['student_name' => 'Alice', 'dob' => '2015-06-15'],
            ],
        ]);

        ob_start();
        $controller->getStudentBirthday();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status'] ?? null);
        $this->assertSame('SUCCESS', $decoded['msg'] ?? null);
        $this->assertCount(1, $decoded['data'] ?? []);
    }

    public function testGetStudentBirthdayHandlesJwtException(): void
    {
        $controller = $this->makeController([
            'jwtThrows' => true,
        ]);

        ob_start();
        $controller->getStudentBirthday();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status'] ?? null);
        $this->assertSame('Invalid token', $decoded['msg'] ?? null);
    }

    private function makeController(array $options = []): Dashboard
    {
        $options = array_merge([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['session_id' => 9],
            'jwtData' => ['role' => 'admin', 'branchID' => 7, 'active_session' => 9],
            'incomeData' => [
                ['month' => 1, 'issue_books' => 100],
                ['month' => 2, 'issue_books' => 120],
            ],
            'expenseData' => [
                ['month' => 1, 'return_books' => 40],
                ['month' => 2, 'return_books' => 60],
            ],
            'pieData' => [
                ['payment_mode' => 'cash', 'total_amount' => 1500],
                ['payment_mode' => 'online', 'total_amount' => 500],
            ],
            'branchStatus' => ['branch_status' => 'active'],
            'notifications' => [
                ['title' => 'Welcome'],
            ],
            'notificationCount' => 1,
            'studentBirthdays' => [
                ['student_name' => 'Bob', 'dob' => '2014-01-01'],
            ],
            'redisCache' => [],
        ], $options);

        $controller = new Dashboard();
        $controller->input = new FakeDashboardInput($options);
        $controller->objOfJwt = new FakeDashboardJwt($options);
        $controller->DashboardModel = new FakeDashboardModel($options);
        $controller->redislib = new FakeDashboardRedis($options['redisCache']);
        $controller->RedisLib = $controller->redislib;

        return $controller;
    }
}

final class FakeDashboardInput
{
    public function __construct(private array $options)
    {
    }

    public function server(string $key)
    {
        return $this->options['server'][$key] ?? null;
    }

    public function request_headers(): array
    {
        return $this->options['headers'] ?? [];
    }

    public function get(string $key = null)
    {
        if ($key === null) {
            return $this->options['get'] ?? [];
        }

        return $this->options['get'][$key] ?? null;
    }

    public function post(string $key = null)
    {
        if ($key === null) {
            return $this->options['post'] ?? [];
        }

        return $this->options['post'][$key] ?? null;
    }
}

final class FakeDashboardJwt
{
    public function __construct(private array $options)
    {
    }

    public function DecodeToken(string $auth): array
    {
        if (!empty($this->options['jwtThrows']) || stripos($auth, 'invalid') !== false) {
            throw new Exception('Invalid token');
        }

        return $this->options['jwtData'] ?? [];
    }
}

final class FakeDashboardRedis
{
    private array $cache;

    public function __construct(array $cache = [])
    {
        $this->cache = $cache;
    }

    public function get(string $key)
    {
        return $this->cache[$key] ?? null;
    }

    public function set(string $key, string $value, int $ttl): void
    {
        $this->cache[$key] = $value;
    }
}

final class FakeDashboardModel
{
    public function __construct(private array $options)
    {
    }

    public function gettotalstudent(int $branchId, int $sessionId): int
    {
        return 120;
    }

    public function gettotalstaff(int $branchId): int
    {
        return 30;
    }

    public function gettotalteacher(int $branchId): int
    {
        return 20;
    }

    public function todayattendenceCount(int $branchId): int
    {
        return 90;
    }

    public function teacherAttendanceCount(int $branchId, int $type = 0): int
    {
        return $type === 3 ? 10 : 25;
    }

    public function todayabsentCount(int $branchId): int
    {
        return 30;
    }

    public function gettodayincome(int $branchId): int
    {
        return 5000;
    }

    public function gettodayexpense(): int
    {
        return 2000;
    }

    public function getmonthlyincome(int $branchId): int
    {
        return 35000;
    }

    public function getmonthlyexpense(): int
    {
        return 12000;
    }

    public function branchNotificationCount(int $branchId): int
    {
        return (int) ($this->options['notificationCount'] ?? 1);
    }

    public function branchStatus(int $branchId): array
    {
        return (array) ($this->options['branchStatus'] ?? []);
    }

    public function getIncomeAndFeeCollectionForBranch(int $branchId): array
    {
        return (array) ($this->options['incomeData'] ?? []);
    }

    public function getExpenseForBranch(): array
    {
        return (array) ($this->options['expenseData'] ?? []);
    }

    public function getpaymentreceivePiechartforAdmin(int $branchId, int $sessionId)
    {
        return $this->options['pieData'] ?? [];
    }

    public function getDetailsBranchNotification(int $branchId): array
    {
        return (array) ($this->options['notifications'] ?? []);
    }

    public function getStudentBirthday(): array
    {
        return (array) ($this->options['studentBirthdays'] ?? []);
    }
}
