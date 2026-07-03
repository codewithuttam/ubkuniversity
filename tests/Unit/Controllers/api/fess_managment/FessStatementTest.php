<?php
declare(strict_types=1);

require_once __DIR__ . '/../accounts/AccountsControllerTestBase.php';

if (!defined('INVALID_BRANCH_ID')) {
    define('INVALID_BRANCH_ID', 'INVALID BRANCH ID');
}

if (!function_exists('pushnotificationCommunicationNew')) {
    function pushnotificationCommunicationNew(string $title, string $message, string $token, string $type, int $branchID): void
    {
        $GLOBALS['fess_notifications'][] = compact('title', 'message', 'token', 'type', 'branchID');
    }
}

if (!class_exists('Feeshelper', false)) {
    class Feeshelper
    {
        public function getStudentExceptCourseDue(...$args)
        {
            $callback = $GLOBALS['fess_fees_helper_callbacks']['getStudentExceptCourseDue'] ?? null;
            return is_callable($callback) ? $callback(...$args) : ($GLOBALS['fess_fees_helper']['getStudentExceptCourseDue'] ?? []);
        }

        public function getStudentStudentPaidUpcomingFees(...$args)
        {
            $callback = $GLOBALS['fess_fees_helper_callbacks']['getStudentStudentPaidUpcomingFees'] ?? null;
            return is_callable($callback) ? $callback(...$args) : ($GLOBALS['fess_fees_helper']['getStudentStudentPaidUpcomingFees'] ?? []);
        }

        public function getTransportFeesDue(...$args)
        {
            $callback = $GLOBALS['fess_fees_helper_callbacks']['getTransportFeesDue'] ?? null;
            return is_callable($callback) ? $callback(...$args) : ($GLOBALS['fess_fees_helper']['getTransportFeesDue'] ?? []);
        }

        public function checkfine(...$args)
        {
            $callback = $GLOBALS['fess_fees_helper_callbacks']['checkfine'] ?? null;
            return is_callable($callback) ? $callback(...$args) : ($GLOBALS['fess_fees_helper']['checkfine'] ?? 0);
        }
    }
}

final class FessFakeJwt
{
    public function __construct(private array $options) {}

    public function DecodeToken($token)
    {
        if (!empty($this->options['jwtExceptionMessage'])) {
            throw new Exception((string) $this->options['jwtExceptionMessage']);
        }

        return $this->options['jwtData'] ?? ['role' => 'school', 'ID' => 11, 'branchID' => 22, 'active_session' => 2025];
    }

    public function GenerateToken(array $payload): string
    {
        return 'jwt-' . ($payload['id'] ?? 'x');
    }
}

final class FessFakeService
{
    public function __construct(private array $options, private string $prefix) {}

    public function __call(string $name, array $arguments)
    {
        $throwMap = $this->options[$this->prefix . '_throws'] ?? [];
        if (!empty($throwMap[$name])) {
            throw new Exception((string) $throwMap[$name]);
        }

        $callbacks = $this->options[$this->prefix . '_callbacks'] ?? [];
        if (isset($callbacks[$name]) && is_callable($callbacks[$name])) {
            return $callbacks[$name](...$arguments);
        }

        $returns = $this->options[$this->prefix . '_returns'] ?? [];
        if (array_key_exists($name, $returns)) {
            return $returns[$name];
        }

        return null;
    }
}

final class FessFakeModel
{
    public array $calls = [];

    public function __construct(private array $options, private string $name) {}

    public function __call(string $method, array $arguments)
    {
        $this->calls[] = [$method, $arguments];

        $throwMap = $this->options[$this->name . '_throws'] ?? [];
        if (!empty($throwMap[$method])) {
            throw new Exception((string) $throwMap[$method]);
        }

        $callbacks = $this->options[$this->name . '_callbacks'] ?? [];
        if (isset($callbacks[$method]) && is_callable($callbacks[$method])) {
            return $callbacks[$method](...$arguments);
        }

        $sequenceKey = $this->name . '_sequence_' . $method;
        if (isset($this->options[$sequenceKey]) && is_array($this->options[$sequenceKey]) && $this->options[$sequenceKey] !== []) {
            return array_shift($this->options[$sequenceKey]);
        }

        $returnMap = $this->options[$this->name] ?? [];
        if (array_key_exists($method, $returnMap)) {
            return $returnMap[$method];
        }

        return [];
    }
}

require_once APPPATH . 'controllers/api/fess_managment/FessStatement.php';

final class FessStatementTest extends AccountsControllerTestBase
{
    public static function invalidMethodProvider(): array
    {
        return [
            ['index', [], 'POST'],
            ['searchfeesByClassBatchDueDate', [], 'POST'],
            ['searchfeesByDueDateStatus', [], 'POST'],
            ['getStudentFeesDetails', [], 'GET'],
            ['collect_payment', [], 'GET'],
            ['collectFessmasterPayment', [], 'GET'],
            ['payment_recipt', [], 'POST'],
            ['getReciptDetailsFeesMaster', [], 'POST'],
            ['PartiallyPaidRecipt', [], 'POST'],
            ['getReciptDetailsStore', [], 'POST'],
            ['getaddmissionFees', [], 'POST'],
            ['PartiallyPaid', [], 'GET'],
            ['PartiallyPaidFeesMaster', [], 'GET'],
            ['getStudenttranstionlog', [], 'POST'],
            ['branchHeader', [], 'POST'],
            ['addFine', [], 'GET'],
            ['editFine', [], 'GET'],
            ['getfineDetailsById', [], 'POST'],
            ['getfineList', [], 'POST'],
            ['deleteFine', [1], 'POST'],
            ['editEmiReceipt', [], 'GET'],
            ['editPreviousDue', [], 'GET'],
            ['editFeesReceipt', [], 'GET'],
        ];
    }

    public static function authFailureProvider(): array
    {
        return [
            ['searchfeesByClassBatchDueDate', [], 'GET'],
            ['searchfeesByDueDateStatus', [], 'GET'],
            ['getStudentFeesDetails', [], 'POST'],
            ['collect_payment', [], 'POST'],
            ['collectFessmasterPayment', [], 'POST'],
            ['payment_recipt', [], 'GET'],
            ['getReciptDetailsFeesMaster', [], 'GET'],
            ['PartiallyPaidRecipt', [], 'GET'],
            ['getReciptDetailsStore', [], 'GET'],
            ['getaddmissionFees', [], 'GET'],
            ['PartiallyPaid', [], 'POST'],
            ['PartiallyPaidFeesMaster', [], 'POST'],
            ['getStudenttranstionlog', [], 'GET'],
            ['branchHeader', [], 'GET'],
            ['addFine', [], 'POST'],
            ['editFine', [], 'POST'],
            ['getfineDetailsById', [], 'GET'],
            ['getfineList', [], 'GET'],
            ['deleteFine', [1], 'DELETE'],
            ['editEmiReceipt', [], 'POST'],
            ['editPreviousDue', [], 'POST'],
            ['editFeesReceipt', [], 'POST'],
        ];
    }

    public static function employeeRoleProvider(): array
    {
        return [
            ['index', [], 'GET'],
            ['searchfeesByClassBatchDueDate', [], 'GET'],
            ['searchfeesByDueDateStatus', [], 'GET'],
            ['getStudentFeesDetails', [], 'POST'],
            ['collect_payment', [], 'POST'],
            ['collectFessmasterPayment', [], 'POST'],
            ['payment_recipt', [], 'GET'],
            ['getReciptDetailsFeesMaster', [], 'GET'],
            ['PartiallyPaidRecipt', [], 'GET'],
            ['getReciptDetailsStore', [], 'GET'],
            ['getaddmissionFees', [], 'GET'],
            ['PartiallyPaid', [], 'POST'],
            ['PartiallyPaidFeesMaster', [], 'POST'],
            ['getStudenttranstionlog', [], 'GET'],
            ['branchHeader', [], 'GET'],
            ['addFine', [], 'POST'],
            ['getfineDetailsById', [], 'GET'],
            ['getfineList', [], 'GET'],
            ['deleteFine', [2], 'DELETE'],
            ['editPreviousDue', [], 'POST'],
        ];
    }

    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeController(FessStatement::class, $this->options());
        $this->assertInstanceOf(FessStatement::class, $controller);
        $this->assertNotNull($controller->FeesCollectionModel);
        $this->assertNotNull($controller->NotificationModel);
        $this->assertNotNull($controller->feesaccountingservice);
    }

    /**
     * @dataProvider invalidMethodProvider
     */
    public function testEveryPublicMethodRejectsInvalidRequestMethod(string $method, array $args, string $requestMethod): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = $requestMethod;
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), $method, $args);
        $decoded = $this->assertJsonResponse($output, $thrown, $method . ' invalid request');
        $this->assertContains((string) ($decoded['status'] ?? 400), ['400', '']);
    }

    /**
     * @dataProvider authFailureProvider
     */
    public function testCatchBasedMethodsReturnJsonOnJwtFailure(string $method, array $args, string $requestMethod): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = $requestMethod;
        $options['jwtExceptionMessage'] = 'Token failure';
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), $method, $args);
        $decoded = $this->assertJsonResponse($output, $thrown, $method . ' jwt failure');
        $this->assertSame('Token failure', (string) ($decoded['message'] ?? ''));
    }

    /**
     * @dataProvider employeeRoleProvider
     */
    public function testEmployeeRoleBranchesAcrossMethods(string $method, array $args, string $requestMethod): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = $requestMethod;
        $options['jwtData'] = ['role' => 'employee', 'ID' => 7, 'branchID' => 22, 'active_session' => 2025];
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), $method, $args);
        $decoded = $this->assertJsonResponse($output, $thrown, $method . ' employee branch');
        $this->assertNotEmpty($decoded);
    }

    public function testIndexSuccessAndJwtFailure(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $this->options()), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'index success');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->options();
        $options['jwtExceptionMessage'] = 'Unauthorized';
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'index');
        $this->assertSame('', $output);
        $this->assertInstanceOf(Exception::class, $thrown);
        $this->assertSame('Unauthorized', $thrown->getMessage());
    }

    public function testSearchfeesByClassBatchDueDateBranches(): void
    {
        $options = $this->options();
        $options['get']['keywords'] = 'ABC Student';
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'searchfeesByClassBatchDueDate');
        $decoded = $this->assertJsonResponse($output, $thrown, 'searchfeesByClassBatchDueDate keyword');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->options();
        $options['get']['keywords'] = '';
        $options['get']['date'] = '';
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'searchfeesByClassBatchDueDate');
        $decoded = $this->assertJsonResponse($output, $thrown, 'searchfeesByClassBatchDueDate required');
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);

        $options = $this->options();
        $options['get']['keywords'] = '';
        $options['FeesCollectionModel_callbacks']['student_history_fess_status'] = static fn() => [
            ['class_id' => 2, 'section_id' => 1, 'start_date' => '2024-01-01', 'end_date' => '2024-03-31', 'session_id' => 2024],
        ];
        $GLOBALS['fess_fees_helper_callbacks']['getStudentExceptCourseDue'] = static function (...$args) {
            return isset($args[5]) && $args[5] === '2024-01-01' ? [55] : [10];
        };
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'searchfeesByClassBatchDueDate');
        $decoded = $this->assertJsonResponse($output, $thrown, 'searchfeesByClassBatchDueDate previous due');
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testSearchfeesByDueDateStatusSuccessEmptyAndInvalidPage(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $this->options()), 'searchfeesByDueDateStatus');
        $decoded = $this->assertJsonResponse($output, $thrown, 'searchfeesByDueDateStatus success');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->options();
        $options['FeesCollectionModel']['searchfeesByDueDateStatus_rows'] = 0;
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'searchfeesByDueDateStatus');
        $decoded = $this->assertJsonResponse($output, $thrown, 'searchfeesByDueDateStatus empty');
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);

        $options = $this->options();
        $options['get']['page'] = 99;
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'searchfeesByDueDateStatus');
        $decoded = $this->assertJsonResponse($output, $thrown, 'searchfeesByDueDateStatus invalid page');
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg']);
    }

    public function testGetStudentFeesDetailsRequiredSuccessAndNoData(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['student_id' => '', 'search_date' => '', 'class_id' => 0, 'session_id' => ''], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'getStudentFeesDetails');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getStudentFeesDetails required');
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([
            'student_id' => 5,
            'search_date' => '2025-01-10',
            'class_id' => 1,
            'session_id' => 2025,
        ], JSON_THROW_ON_ERROR);
        $options['FeesCollectionModel']['student_history'] = [
            ['class_id' => 1, 'start_date' => '2024-01-01', 'end_date' => '2024-03-31', 'session_id' => 2024],
        ];
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'getStudentFeesDetails');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getStudentFeesDetails success');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertNotEmpty($decoded['upcoming_payments']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([
            'student_id' => 5,
            'search_date' => '2025-01-10',
            'class_id' => 1,
            'session_id' => 2025,
        ], JSON_THROW_ON_ERROR);
        $options['FeesCollectionModel_callbacks']['getStudentFeesDetails'] = static fn() => [];
        $options['FeesCollectionModel_callbacks']['getStudentinformation'] = static fn() => [];
        $options['FeesCollectionModel_callbacks']['getFeesMasterPaidGroup'] = static fn() => [];
        $options['FeesCollectionModel']['searchStudentTransportfees'] = false;
        $options['FeesCollectionModel']['receipt_settings'] = [['previois_fees' => 0]];
        $GLOBALS['fess_fees_helper']['getStudentStudentPaidUpcomingFees'] = [];
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'getStudentFeesDetails');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getStudentFeesDetails no data');
        $this->assertSame('failed', strtolower((string) $decoded['Status']));
    }

    public function testCollectPaymentRequiredAndFailureBranches(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['arg' => ['emi_id' => '', 'payment_type' => '', 'student_id' => '']], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'collect_payment');
        $decoded = $this->assertJsonResponse($output, $thrown, 'collect_payment required');
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['FeesCollectionModel']['collect_payment'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'collect_payment');
        $decoded = $this->assertJsonResponse($output, $thrown, 'collect_payment collect failure');
        $this->assertSame('failed', strtolower((string) $decoded['Status']));

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['FeesCollectionModel']['add_receipt_transction'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'collect_payment');
        $decoded = $this->assertJsonResponse($output, $thrown, 'collect_payment receipt failure');
        $this->assertSame('failed', strtolower((string) $decoded['Status']));

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'collect_payment');
        $decoded = $this->assertJsonResponse($output, $thrown, 'collect_payment success');
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testCollectFessmasterPaymentRequiredFailureAndSuccess(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['arg' => ['data' => '[]', 'payment_type' => '', 'student_id' => '', 'session_id' => '']], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'collectFessmasterPayment');
        $decoded = $this->assertJsonResponse($output, $thrown, 'collectFessmasterPayment required');
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['FeesCollectionModel']['collectFessmasterPayment'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'collectFessmasterPayment');
        $decoded = $this->assertJsonResponse($output, $thrown, 'collectFessmasterPayment failure');
        $this->assertSame('failed', strtolower((string) $decoded['Status']));

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'collectFessmasterPayment');
        $decoded = $this->assertJsonResponse($output, $thrown, 'collectFessmasterPayment success');
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testReceiptEndpointsSuccessAndFailurePaths(): void
    {
        foreach ([
            'payment_recipt',
            'getReciptDetailsFeesMaster',
            'PartiallyPaidRecipt',
            'getReciptDetailsStore',
            'getaddmissionFees',
            'getStudenttranstionlog',
            'branchHeader',
            'getfineList',
        ] as $method) {
            [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $this->options()), $method);
            $decoded = $this->assertJsonResponse($output, $thrown, $method . ' success');
            $this->assertNotEmpty($decoded);
        }

        $options = $this->options();
        $options['get']['admission_id'] = '';
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'payment_recipt');
        $decoded = $this->assertJsonResponse($output, $thrown, 'payment_recipt required');
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);

        $options = $this->options();
        $options['FeesCollectionModel']['getReciptDetailsFeesMaster'] = false;
        $options['FeesCollectionModel']['getFeesTrasportPaidPrint'] = [];
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'getReciptDetailsFeesMaster');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getReciptDetailsFeesMaster empty');
        $this->assertSame('failed', strtolower((string) $decoded['Status']));

        $options = $this->options();
        $options['FeesCollectionModel']['PartiallyPaidRecipt'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'PartiallyPaidRecipt');
        $decoded = $this->assertJsonResponse($output, $thrown, 'PartiallyPaidRecipt empty');
        $this->assertSame('failed', strtolower((string) $decoded['Status']));
    }

    public function testPartiallyPaidAdmissionBranches(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['arg' => ['payment_type' => '', 'admission_id' => '', 'student_id' => '', 'session_id' => '', 'next_due_date' => '', 'receipt_date' => '', 'recipt_id' => '', 'dueamount' => 0]], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'PartiallyPaid');
        $decoded = $this->assertJsonResponse($output, $thrown, 'PartiallyPaid required');
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['FeesCollectionModel']['PartiallyPaid'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'PartiallyPaid');
        $decoded = $this->assertJsonResponse($output, $thrown, 'PartiallyPaid failure');
        $this->assertSame('failed', strtolower((string) $decoded['Status']));

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'PartiallyPaid');
        $decoded = $this->assertJsonResponse($output, $thrown, 'PartiallyPaid success');
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testPartiallyPaidFeesMasterValidationAndSuccess(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = '{}';
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'PartiallyPaidFeesMaster');
        $decoded = $this->assertJsonResponse($output, $thrown, 'PartiallyPaidFeesMaster invalid body');
        $this->assertSame('Failed', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['headers']['Authorization'] = '';
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'PartiallyPaidFeesMaster');
        $decoded = $this->assertJsonResponse($output, $thrown, 'PartiallyPaidFeesMaster missing auth');
        $this->assertSame(INVALID_TOKEN, $decoded['message']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtData']['branchID'] = 0;
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'PartiallyPaidFeesMaster');
        $decoded = $this->assertJsonResponse($output, $thrown, 'PartiallyPaidFeesMaster invalid branch');
        $this->assertSame(INVALID_BRANCH_ID, $decoded['msg']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $body = json_decode($options['rawInput'], true, 512, JSON_THROW_ON_ERROR);
        $body['arg']['next_due_date'] = '01-01-2026';
        $options['rawInput'] = json_encode($body, JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'PartiallyPaidFeesMaster');
        $decoded = $this->assertJsonResponse($output, $thrown, 'PartiallyPaidFeesMaster invalid next due date');
        $this->assertSame('invalid next due date', $decoded['msg']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['FeesCollectionModel']['PartiallyPaidFeesMaster'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'PartiallyPaidFeesMaster');
        $decoded = $this->assertJsonResponse($output, $thrown, 'PartiallyPaidFeesMaster failure');
        $this->assertSame('failed', strtolower((string) $decoded['Status']));

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'PartiallyPaidFeesMaster');
        $decoded = $this->assertJsonResponse($output, $thrown, 'PartiallyPaidFeesMaster success');
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testAdditionalReceiptAndFineFallbackBranches(): void
    {
        $options = $this->options();
        $options['get']['receipt_id'] = '';
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'getReciptDetailsFeesMaster');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getReciptDetailsFeesMaster required');
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);

        $options = $this->options();
        $options['FeesCollectionModel']['getReciptDetailsFeesMaster'] = false;
        $options['FeesCollectionModel']['getFeesTrasportPaidPrint'] = [['id' => 91, 'name' => 'Transport']];
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'getReciptDetailsFeesMaster');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getReciptDetailsFeesMaster transport only');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->options();
        $options['FeesCollectionModel']['getFeesTrasportPaidPrint'] = [['id' => 1, 'name' => 'Transport']];
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'getReciptDetailsFeesMaster');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getReciptDetailsFeesMaster merged transport');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->options();
        $options['get']['receipt_id'] = '';
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'PartiallyPaidRecipt');
        $decoded = $this->assertJsonResponse($output, $thrown, 'PartiallyPaidRecipt required');
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);

        $options = $this->options();
        $options['get']['receipt_id'] = '';
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'getReciptDetailsStore');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getReciptDetailsStore required');
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);

        $options = $this->options();
        $options['FeesCollectionModel']['getReciptDetailsStore'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'getReciptDetailsStore');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getReciptDetailsStore failure');
        $this->assertSame('failed', strtolower((string) $decoded['Status']));

        $options = $this->options();
        $options['get']['class_id'] = '';
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'getaddmissionFees');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getaddmissionFees required');
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);

        $options = $this->options();
        $options['FeesCollectionModel']['getaddmissionFees'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'getaddmissionFees');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getaddmissionFees failure');
        $this->assertSame('failed', strtolower((string) $decoded['Status']));

        $options = $this->options();
        $options['CommonModel']['data_insert'] = false;
        $options['server']['REQUEST_METHOD'] = 'POST';
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'addFine');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addFine failure');
        $this->assertSame('failed', strtolower((string) $decoded['Status']));
    }

    public function testTransportPaidAndPartialPaymentBranches(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([
            'student_id' => 5,
            'search_date' => '2025-01-10',
            'class_id' => 1,
            'session_id' => 2025,
        ], JSON_THROW_ON_ERROR);
        $options['FeesCollectionModel']['getFeesTrasportPaid'] = [['id' => 81, 'fees_name' => 'Transport', 'group_name' => 'Bus']];
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'getStudentFeesDetails');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getStudentFeesDetails transport paid');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $body = json_decode($options['rawInput'], true, 512, JSON_THROW_ON_ERROR);
        $body['arg']['dueamount'] = 50;
        $options['rawInput'] = json_encode($body, JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'PartiallyPaid');
        $decoded = $this->assertJsonResponse($output, $thrown, 'PartiallyPaid partial branch');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $body = json_decode($options['rawInput'], true, 512, JSON_THROW_ON_ERROR);
        $body['arg']['dueamount'] = 25;
        $body['arg']['amount'] = 50;
        $body['arg']['discount'] = 75;
        $options['rawInput'] = json_encode($body, JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'PartiallyPaidFeesMaster');
        $decoded = $this->assertJsonResponse($output, $thrown, 'PartiallyPaidFeesMaster partial branch');
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testFineEndpointsAndDeleteBranches(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['post']['fine_amount'] = '';
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'addFine');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addFine required');
        $this->assertSame('Failed', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['post']['fine_amount'] = 999999;
        $options['post']['fine_start_after_nodays'] = 999;
        $options['post']['to_days'] = 999;
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'addFine');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addFine success');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['headers']['Authorization'] = '';
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'editFine');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editFine missing auth');
        $this->assertStringContainsString('Authorization', $decoded['message']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtData']['ID'] = 0;
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'editFine');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editFine invalid branch');
        $this->assertSame(INVALID_BRANCH_ID, $decoded['message']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['post']['fine_id'] = '';
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'editFine');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editFine missing fine id');
        $this->assertSame(REQUIRED_FIELD, $decoded['message']);

        $options = $this->options();
        $options['CommonModel']['data_update'] = false;
        $options['server']['REQUEST_METHOD'] = 'POST';
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'editFine');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editFine failure');
        $this->assertSame('failed', strtolower((string) $decoded['Status']));

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['get']['fine_id'] = '';
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'getfineDetailsById');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getfineDetailsById required');
        $this->assertStringContainsString('Fine ID', $decoded['message']);

        $options = $this->options();
        $options['CommonModel_callbacks']['fetch_all_table_new'] = static function (string $table, array $where): array {
            if ($table === 'manage_fine') {
                return [];
            }
            return [['header' => 'School']];
        };
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'getfineDetailsById');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getfineDetailsById empty');
        $this->assertSame(PLEASE_TRY_AGAIN, $decoded['message']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'DELETE';
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'deleteFine', [0]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'deleteFine required');
        $this->assertStringContainsString('Fine ID', $decoded['message']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'DELETE';
        $options['CommonModel']['data_remove'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'deleteFine', [2]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'deleteFine failure');
        $this->assertSame('failed', strtolower((string) $decoded['Status']));

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'DELETE';
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'deleteFine', [2]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'deleteFine success');
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testReceiptEditEndpoints(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['admission_id' => '', 'receipt_amount' => 0], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'editEmiReceipt');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editEmiReceipt required');
        $this->assertStringContainsString('Admission ID', $decoded['message']);

        $options['rawInput'] = json_encode(['admission_id' => 10, 'receipt_amount' => 150], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'editEmiReceipt');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editEmiReceipt success');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['student_id' => '', 'previous_title' => 'Old Due', 'previous_due' => 100], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'editPreviousDue');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editPreviousDue required');
        $this->assertStringContainsString('Student ID', $decoded['message']);

        $options['rawInput'] = json_encode(['student_id' => 5, 'previous_title' => 'Old Due', 'previous_due' => 500], JSON_THROW_ON_ERROR);
        $options['FeesCollectionModel']['editPreviousDue'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'editPreviousDue');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editPreviousDue failure');
        $this->assertSame('Failed', $decoded['Status']);

        $options['FeesCollectionModel']['editPreviousDue'] = true;
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'editPreviousDue');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editPreviousDue success');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['receipt_id' => '', 'receipt_amount' => 10], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'editFeesReceipt');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editFeesReceipt required');
        $this->assertStringContainsString('Receipt ID', $decoded['message']);

        $options['rawInput'] = json_encode(['receipt_id' => 21, 'receipt_amount' => 250], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), 'editFeesReceipt');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editFeesReceipt success');
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testDatabaseExceptionPathsReturnUnauthorizedJson(): void
    {
        foreach (['index', 'payment_recipt', 'addFine', 'getfineList'] as $method) {
            $options = $this->options();
            $options['CommonModel_throws'] = ['fetch_all_table_new' => 'db failed'];
            [$output, $thrown] = $this->invokeController($this->makeController(FessStatement::class, $options), $method);
            $decoded = $this->assertJsonResponse($output, $thrown, $method . ' db exception');
            $this->assertNotEmpty($decoded['message'] ?? $decoded['msg'] ?? $decoded['Status'] ?? null);
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['fess_notifications'] = [];
        $GLOBALS['fess_fees_helper'] = [
            'getStudentExceptCourseDue' => [],
            'getStudentStudentPaidUpcomingFees' => [
                ['id' => 1, 'next_due_date' => '2025-01-15', 'due_amount' => 100, 'fees_name' => 'Tuition', 'group_name' => 'A'],
            ],
            'getTransportFeesDue' => [
                ['id' => 2, 'next_due_date' => '2025-01-20', 'due_amount' => 50, 'fees_name' => 'Transport', 'group_name' => 'Bus'],
            ],
            'checkfine' => 5,
        ];
        $GLOBALS['fess_fees_helper_callbacks'] = [];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['fess_notifications'], $GLOBALS['fess_fees_helper'], $GLOBALS['fess_fees_helper_callbacks']);
        parent::tearDown();
    }

    protected function makeController(string $className, array $options = []): object
    {
        $options = array_replace_recursive($this->options(), $options);
        $input = new AccountsFakeInput($options);
        $db = new AccountsFakeDb($options);
        $output = new AccountsFakeOutput();
        $upload = new AccountsFakeUpload($options);
        $formValidation = new AccountsFakeFormValidation($options);

        $GLOBALS['ci_test_model_factory'] = function (string $name) use ($options) {
            return new FessFakeModel($options, $name);
        };
        $GLOBALS['ci_test_library_factory'] = function (string $name) use ($options, $formValidation, $upload) {
            $lower = strtolower($name);
            return match ($lower) {
                'form_validation' => $formValidation,
                'upload' => $upload,
                'accountingservice', 'feesaccountingservice' => new FessFakeService($options, $lower),
                default => new FessFakeService($options, $lower),
            };
        };
        $GLOBALS['ci_test_database_factory'] = static fn() => $db;

        $controller = new $className();
        $controller->input = $input;
        $controller->db = $db;
        $controller->output = $output;
        $controller->form_validation = $formValidation;
        $controller->upload = $upload;
        $controller->objOfJwt = new FessFakeJwt($options);
        $controller->rawInput = $options['rawInput'] ?? '';

        return $controller;
    }

    private function options(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => [
                'year' => '2025',
                'month' => '01',
                'page' => 1,
                'per_page' => 10,
                'class_id' => 1,
                'section_id' => 1,
                'session_id' => 2025,
                'batch_id' => 1,
                'date' => '2025-01-10',
                'payment_status' => 'due',
                'admission_id' => 'ADM-1',
                'receipt_id' => 15,
                'student_id' => 5,
                'student_cat_id' => 2,
                'fine_id' => 1,
                'keywords' => '',
            ],
            'post' => [
                'fine_amount' => 100,
                'fine_type' => 'daily',
                'fine_start_after_nodays' => 3,
                'to_days' => 10,
                'fine_id' => 1,
            ],
            'rawInput' => json_encode([
                'arg' => [
                    'emi_id' => 7,
                    'payment_type' => 'Cash',
                    'student_id' => 5,
                    'amount' => 500,
                    'notes' => 'Paid',
                    'attchement' => 'receipt.png',
                    'emi_discount' => 10,
                    'data' => json_encode([['fee_id' => 1, 'amount' => 300]], JSON_THROW_ON_ERROR),
                    'session_id' => 2025,
                    'main_amount' => 510,
                    'total_fine' => 0,
                    'fine_details' => '',
                    'receipt_date' => '2025-01-10',
                    'next_due_date' => '2025-02-10',
                    'admission_id' => 'ADM-1',
                    'recipt_id' => 21,
                    'parent_recipt_id' => 20,
                    'dueamount' => 100,
                    'discount' => 0,
                    'previous_title' => 'Old Due',
                    'previous_due' => 100,
                ],
            ], JSON_THROW_ON_ERROR),
            'jwtData' => ['role' => 'school', 'ID' => 11, 'branchID' => 22, 'active_session' => 2025],
            'FeesCollectionModel' => [
                'get_courceFeesDue_months_rows' => ['data' => [1, 2]],
                'get_courceFeesDue_months' => [['id' => 1, 'name' => 'Due 1']],
                'searchfeesByFeesMasterStudentIds' => [['id' => 3, 'name' => 'Master Due']],
                'searchfeesByFeesMasterStudentIdsPaidStudents' => ['data' => [['id' => 4, 'name' => 'Paid']], 'id' => [4]],
                'serachStudent' => ['rows' => 1, 'data' => [['id' => 9, 'name' => 'Student']]],
                'searchfeesByClassBatchDueDate_rows' => ['data' => [1]],
                'searchfeesByClassBatchDueDate' => [['id' => 1, 'name' => 'Due']],
                'student_history_fess_status' => [],
                'searchfeesByFeesMasterStudentIdsDueStudents' => [['id' => 6, 'name' => 'Previous Due']],
                'searchfeesByDueDateStatus_rows' => 2,
                'searchfeesByDueDateStatus' => [['id' => 1, 'name' => 'Due Status']],
                'receipt_settings' => [['previois_fees' => 1]],
                'searchStudentTransportfees' => true,
                'student_history' => [],
                'getStudentFeesDetails' => [['id' => 1, 'emi_amount' => 100]],
                'getReciptDetailsAdmissionDetails' => [['id' => 1]],
                'getStudentinformation' => [['id' => 5, 'full_name' => 'John Doe']],
                'getFeesMasterPaidGroup' => [['fees_receipt_id' => 10]],
                'getFeesMasterPaid' => [['id' => 1, 'name' => 'Paid Fee']],
                'getFeesTrasportPaid' => [],
                'paymentHistoryFeesMasterSum' => (object) ['total_paid' => 100, 'total_discount' => 0],
                'collect_payment' => true,
                'getEmiDetails' => [['Fees_info' => 'EMI', 'emi_discount' => 0, 'emi_amount' => 100]],
                'add_receipt_transction' => true,
                'collectFessmasterPayment' => 55,
                'getReciptDetails' => [['id' => 1, 'receipt_no' => 'RCT-22']],
                'paymentHistory' => [['id' => 1]],
                'getReciptDetailsFeesMaster' => [['id' => 1, 'Fees_info' => 'Master']],
                'getFeesTrasportPaidPrint' => [],
                'paymentHistoryFeesMaster' => [['id' => 1]],
                'PartiallyPaidRecipt' => [['id' => 1]],
                'getReciptDetailsStore' => [['id' => 1]],
                'getaddmissionFees' => [['amount' => 100], ['amount' => 50]],
                'PartiallyPaid' => 66,
                'PartiallyPaidFeesMaster' => 77,
                'getStudenttranstionlog' => [['id' => 1, 'amount' => 500]],
                'editEmiReceipt' => true,
                'editPreviousDue' => true,
                'editFeesReceipt' => true,
            ],
            'CommonModel' => [
                'data_insert' => true,
                'data_update' => true,
                'data_remove' => true,
            ],
            'CommonModel_callbacks' => [
                'fetch_all_table_new' => static function (string $table, array $where): array {
                    return match ($table) {
                        'academy_years' => [['end_date' => '2025-03-31']],
                        'fee_receipt_info' => [['header' => 'School Header']],
                        'manage_fine' => [['id' => 1, 'fine_type' => 'daily', 'fine_amount' => 100]],
                        default => [['id' => 1]],
                    };
                },
            ],
            'NotificationModel' => [
                'getpushNotificationStudentAndNameById' => [['full_name' => 'John Doe', 'device_token' => 'token-1']],
            ],
            'BranchModel' => [
                'getBranchDetails' => [['branch_name' => 'Main Branch']],
            ],
            'Account_model' => [
                'get_payment_mode_id_by_name' => 1,
                'get_ledger_by_name' => ['id' => 10],
            ],
            'accountingservice_returns' => ['createVoucher' => 99],
            'feesaccountingservice_returns' => ['createFeesMasterReceiptVoucher' => 101],
        ];
    }
}
