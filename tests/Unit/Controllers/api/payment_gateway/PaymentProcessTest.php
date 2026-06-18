<?php
declare(strict_types=1);

require_once __DIR__ . '/../accounts/AccountsControllerTestBase.php';
require_once APPPATH . 'controllers/api/payment_gateway/PaymentProcess.php';

final class PaymentProcessFakeJwt
{
    public function __construct(private array $options) {}

    public function DecodeToken($token)
    {
        if (!empty($this->options['jwtExceptionMessage'])) {
            throw new Exception((string) $this->options['jwtExceptionMessage']);
        }

        $callback = $this->options['jwtDecodeCallback'] ?? null;
        if (is_callable($callback)) {
            return $callback($token);
        }

        return $this->options['jwtData'] ?? ['role' => 'school', 'ID' => 10, 'branchID' => 20, 'active_session' => 2025];
    }
}

final class PaymentProcessTest extends AccountsControllerTestBase
{
    public static function invalidMethodProvider(): array
    {
        return [
            ['index', 'GET'],
            ['getPaymentGatewayList', 'POST'],
            ['switchPaymentGateway', 'GET'],
            ['storebeforepaymentGateway', 'GET'],
        ];
    }

    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeController(PaymentProcess::class, $this->options());
        $this->assertInstanceOf(PaymentProcess::class, $controller);
        $this->assertNotNull($controller->FeesCollectionModel);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->feesaccountingservice);
    }

    /**
     * @dataProvider invalidMethodProvider
     */
    public function testInvalidRequestMethods(string $method, string $requestMethod): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = $requestMethod;
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentProcess::class, $options), $method);
        $decoded = $this->assertJsonResponse($output, $thrown, $method . ' invalid request');
        $this->assertSame(400, $decoded['status']);
    }

    public function testIndexSuccessFailureEmployeeAndJwtFailure(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentProcess::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'index success');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['CommonModel']['dataupdateInsert'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentProcess::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'index failure');
        $this->assertSame('failed', strtolower((string) $decoded['Status']));

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtData'] = ['role' => 'employee', 'ID' => 5, 'branchID' => 20];
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentProcess::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'index employee');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtExceptionMessage'] = 'JWT failed';
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentProcess::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'index jwt failure');
        $this->assertSame('JWT failed', $decoded['message']);
    }

    public function testGetPaymentGatewayListSuccessFailureEmployeeAndException(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentProcess::class, $this->options()), 'getPaymentGatewayList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getPaymentGatewayList success');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->options();
        $options['CommonModel']['fetch_all_table_new'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentProcess::class, $options), 'getPaymentGatewayList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getPaymentGatewayList failure');
        $this->assertSame('failed', strtolower((string) $decoded['Status']));

        $options = $this->options();
        $options['jwtData'] = ['role' => 'employee', 'ID' => 6, 'branchID' => 20];
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentProcess::class, $options), 'getPaymentGatewayList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getPaymentGatewayList employee');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->options();
        $options['CommonModel_throws'] = ['fetch_all_table_new' => 'db error'];
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentProcess::class, $options), 'getPaymentGatewayList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getPaymentGatewayList exception');
        $this->assertSame('db error', $decoded['message']);
    }

    public function testSwitchPaymentGatewayRequiredUnsupportedDefaultAndDuplicate(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([
            'student_id' => '',
            'academy_session_id' => '',
            'service_provider' => '',
            'amount' => 0,
        ], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentProcess::class, $options), 'switchPaymentGateway');
        $decoded = $this->assertJsonResponse($output, $thrown, 'switchPaymentGateway required');
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);

        foreach (['Razorpay', 'HDFC', 'Pinelab'] as $provider) {
            $options = $this->options();
            $options['server']['REQUEST_METHOD'] = 'POST';
            $body = json_decode($options['rawInput'], true, 512, JSON_THROW_ON_ERROR);
            $body['service_provider'] = $provider;
            $options['rawInput'] = json_encode($body, JSON_THROW_ON_ERROR);
            [$output, $thrown] = $this->invokeController($this->makeController(PaymentProcess::class, $options), 'switchPaymentGateway');
            $decoded = $this->assertJsonResponse($output, $thrown, 'switchPaymentGateway unsupported ' . $provider);
            $this->assertSame('Unsupported payment gateway', $decoded['msg']);
        }

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $body = json_decode($options['rawInput'], true, 512, JSON_THROW_ON_ERROR);
        $body['service_provider'] = 'UnknownGateway';
        $options['rawInput'] = json_encode($body, JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentProcess::class, $options), 'switchPaymentGateway');
        $decoded = $this->assertJsonResponse($output, $thrown, 'switchPaymentGateway default failure');
        $this->assertSame('failed', strtolower((string) $decoded['Status']));

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['FeesCollectionModel']['collectFessmasterPaymentOnlineDetails'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentProcess::class, $options), 'switchPaymentGateway');
        $decoded = $this->assertJsonResponse($output, $thrown, 'switchPaymentGateway duplicate transaction');
        $this->assertSame('Failed', $decoded['Status']);
    }

    public function testSwitchPaymentGatewaySabPaisaSuccessEmployeeAndGatewayException(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentProcess::class, $options), 'switchPaymentGateway');
        $decoded = $this->assertJsonResponse($output, $thrown, 'switchPaymentGateway sabpaisa success');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(81, $decoded['fees_recipt_id']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtData'] = ['role' => 'employee', 'ID' => 5, 'branchID' => 20];
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentProcess::class, $options), 'switchPaymentGateway');
        $decoded = $this->assertJsonResponse($output, $thrown, 'switchPaymentGateway employee success');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['feesaccountingservice_throws'] = ['createFeesMasterReceiptVoucher' => 'gateway timeout'];
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentProcess::class, $options), 'switchPaymentGateway');
        $decoded = $this->assertJsonResponse($output, $thrown, 'switchPaymentGateway gateway exception');
        $this->assertSame('gateway timeout', $decoded['message']);
    }

    public function testStoreBeforePaymentGatewayRequiredDecodeMismatchStoreFailureAndSuccess(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([
            'order_id' => '',
            'udf3' => '',
            'udf5' => '[]',
            'amount' => 0,
            'udf6' => 0,
            'udf7' => '',
        ], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentProcess::class, $options), 'storebeforepaymentGateway');
        $decoded = $this->assertJsonResponse($output, $thrown, 'storebeforepaymentGateway required');
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtDecodeCallback'] = static function ($token) {
            if ($token === 'bad-token') {
                throw new Exception('invalid checksum');
            }
            return ['role' => 'school', 'ID' => 10, 'branchID' => 20, 'active_session' => 2025];
        };
        $body = json_decode($options['rawInput'], true, 512, JSON_THROW_ON_ERROR);
        $body['udf5'] = json_encode(['bad-token'], JSON_THROW_ON_ERROR);
        $options['rawInput'] = json_encode($body, JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentProcess::class, $options), 'storebeforepaymentGateway');
        $decoded = $this->assertJsonResponse($output, $thrown, 'storebeforepaymentGateway malformed callback');
        $this->assertSame('invalid checksum', $decoded['message']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $body = json_decode($options['rawInput'], true, 512, JSON_THROW_ON_ERROR);
        $body['amount'] = 999;
        $options['rawInput'] = json_encode($body, JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentProcess::class, $options), 'storebeforepaymentGateway');
        $decoded = $this->assertJsonResponse($output, $thrown, 'storebeforepaymentGateway mismatch');
        $this->assertSame('Failed2', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['FeesCollectionModel']['storeHdfcbeforepaymentGateway'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentProcess::class, $options), 'storebeforepaymentGateway');
        $decoded = $this->assertJsonResponse($output, $thrown, 'storebeforepaymentGateway store failure');
        $this->assertSame('Failed1', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentProcess::class, $options), 'storebeforepaymentGateway');
        $decoded = $this->assertJsonResponse($output, $thrown, 'storebeforepaymentGateway success');
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testStoreBeforePaymentGatewayJwtAndModelException(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtExceptionMessage'] = 'JWT failure';
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentProcess::class, $options), 'storebeforepaymentGateway');
        $decoded = $this->assertJsonResponse($output, $thrown, 'storebeforepaymentGateway jwt failure');
        $this->assertSame('JWT failure', $decoded['message']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['FeesCollectionModel_throws'] = ['storeHdfcbeforepaymentGateway' => 'db exception'];
        [$output, $thrown] = $this->invokeController($this->makeController(PaymentProcess::class, $options), 'storebeforepaymentGateway');
        $decoded = $this->assertJsonResponse($output, $thrown, 'storebeforepaymentGateway db exception');
        $this->assertSame('db exception', $decoded['message']);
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
            return new AccountsFakeModel($options, $name);
        };
        $GLOBALS['ci_test_library_factory'] = function (string $name) use ($options, $formValidation, $upload) {
            $lower = strtolower($name);
            return match ($lower) {
                'form_validation' => $formValidation,
                'upload' => $upload,
                'feesaccountingservice' => new AccountsFakeService($options, $lower),
                default => new AccountsFakeService($options, $lower),
            };
        };
        $GLOBALS['ci_test_database_factory'] = static fn() => $db;

        $controller = new $className();
        $controller->input = $input;
        $controller->db = $db;
        $controller->output = $output;
        $controller->form_validation = $formValidation;
        $controller->upload = $upload;
        $controller->objOfJwt = new PaymentProcessFakeJwt($options);
        $controller->rawInput = $options['rawInput'] ?? '';

        return $controller;
    }

    private function options(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 10, 'branchID' => 20, 'active_session' => 2025],
            'rawInput' => json_encode([
                'data' => ['provider' => 'SabPaisa', 'merchant' => 'merchant-1'],
                'student_id' => 99,
                'academy_session_id' => 2025,
                'service_provider' => 'SabPaisa',
                'amount' => 500,
                'sabpaisaTxnId' => 'SP-001',
                'clientTxnId' => 'CTX-001',
                'order_id' => 'ORD-001',
                'udf3' => 99,
                'udf4' => 2025,
                'udf5' => json_encode(['order-token-1', 'order-token-2'], JSON_THROW_ON_ERROR),
                'udf6' => 20,
                'udf7' => 'Late fee',
            ], JSON_THROW_ON_ERROR),
            'CommonModel' => [
                'dataupdateInsert' => true,
                'fetch_all_table_new' => [['id' => 1, 'provider' => 'SabPaisa']],
            ],
            'FeesCollectionModel' => [
                'collectFessmasterPaymentOnlineDetails' => [
                    'receipt_id' => 81,
                    'payment_receipt' => [
                        'receipt_date' => '2025-01-10',
                        'receipt_no' => 'RCT-20',
                        'total_fine' => 0,
                    ],
                    'fees_data' => [
                        ['fee_id' => 1, 'amount' => 500],
                    ],
                ],
                'storeHdfcbeforepaymentGateway' => true,
            ],
            'feesaccountingservice_returns' => [
                'createFeesMasterReceiptVoucher' => 1001,
            ],
            'jwtDecodeCallback' => static function ($token) {
                if ($token === 'order-token-1') {
                    return ['due_amount' => 200];
                }
                if ($token === 'order-token-2') {
                    return ['due_amount' => 280];
                }

                return ['role' => 'school', 'ID' => 10, 'branchID' => 20, 'active_session' => 2025];
            },
        ];
    }
}
