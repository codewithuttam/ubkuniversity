<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if (!defined('BASEPATH')) {
    define('BASEPATH', __DIR__ . DIRECTORY_SEPARATOR);
}

if (!defined('ENVIRONMENT')) {
    define('ENVIRONMENT', 'testing');
}

if (!defined('FCPATH')) {
    define('FCPATH', dirname(__DIR__, 3) . DIRECTORY_SEPARATOR);
}

if (!defined('APPPATH')) {
    define('APPPATH', FCPATH . 'application' . DIRECTORY_SEPARATOR);
}

if (!defined('BAD_REQUEST')) {
    define('BAD_REQUEST', 'BAD REQUEST');
}

if (!class_exists('CI_Controller', false)) {
    class CI_Controller
    {
        private array $dynamic = [];

        public function __construct()
        {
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

require_once APPPATH . 'libraries/CreatorJwt.php';
require_once APPPATH . 'core/MY_Controller.php';

final class MyControllerFakeInput
{
    public function __construct(private array $server = [], private array $headers = [])
    {
    }

    public function server(string $key)
    {
        return $this->server[$key] ?? null;
    }

    public function request_headers(): array
    {
        return $this->headers;
    }
}

final class MyControllerFakeJwt extends CreatorJwt
{
    public function __construct(private ?array $data = null, private ?Throwable $throwable = null)
    {
    }

    public function DecodeToken($token): array
    {
        if ($this->throwable !== null) {
            throw $this->throwable;
        }

        return $this->data ?? ['branchID' => 7];
    }
}

final class TestableMyController extends MY_Controller
{
    public array $jsonInputOverride = [];

    public function setJwtDecoder(object $decoder): void
    {
        $this->objOfJwt = $decoder;
    }

    public function getJwtDecoder(): object
    {
        return $this->objOfJwt;
    }

    public function callValidateRequest(string $method): void
    {
        $this->validateRequest($method);
    }

    public function callGetJwtData()
    {
        return $this->getJwtData();
    }

    public function callRequireJwtData()
    {
        return $this->requireJwtData();
    }

    public function callResponse(int $code, string $message, array $data = []): void
    {
        $this->response($code, $message, $data);
    }

    public function callLogApiError(string $context, string $errorId, Throwable $throwable): void
    {
        $this->logApiError($context, $errorId, $throwable);
    }

    public function callGetRawRequestBody(): string
    {
        return $this->getRawRequestBody();
    }

    public function callGetJsonBody(): array
    {
        return $this->getJsonBody();
    }

    public function getJsonInput(): array
    {
        return $this->jsonInputOverride;
    }
}

final class MYControllerTest extends TestCase
{
    private string $logFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->logFile = APPPATH . 'logs' . DIRECTORY_SEPARATOR . 'api_errors.log';
        if (file_exists($this->logFile)) {
            unlink($this->logFile);
        }
    }

    protected function tearDown(): void
    {
        if (file_exists($this->logFile)) {
            unlink($this->logFile);
        }

        parent::tearDown();
    }

    public function testConstructInitializesJwtLibrary(): void
    {
        $controller = new TestableMyController();

        $this->assertInstanceOf(CreatorJwt::class, $controller->getJwtDecoder());
    }

    public function testValidateRequestAllowsMatchingMethod(): void
    {
        $controller = new TestableMyController();
        $controller->input = new MyControllerFakeInput(['REQUEST_METHOD' => 'POST']);

        ob_start();
        $controller->callValidateRequest('POST');
        $output = (string) ob_get_clean();

        $this->assertSame('', $output);
    }

    public function testValidateRequestReturnsBadRequestJsonForMismatch(): void
    {
        $controller = new TestableMyController();
        $controller->input = new MyControllerFakeInput(['REQUEST_METHOD' => 'GET']);

        ob_start();
        $controller->callValidateRequest('POST');
        $output = (string) ob_get_clean();
        $decoded = json_decode($output, true);

        $this->assertSame(400, http_response_code());
        $this->assertSame('Failed', $decoded['Status'] ?? $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['msg'] ?? $decoded['message']);
    }

    public function testGetJwtDataSupportsAuthorizationHeaderVariants(): void
    {
        $controller = new TestableMyController();
        $controller->input = new MyControllerFakeInput([], ['authorization' => 'Bearer token']);
        $controller->setJwtDecoder(new MyControllerFakeJwt(['branchID' => 12, 'role' => 'school']));

        $decoded = $controller->callGetJwtData();

        $this->assertSame(12, $decoded['branchID']);
        $this->assertSame('school', $decoded['role']);
    }

    public function testRequireJwtDataReturnsDecodedPayload(): void
    {
        $controller = new TestableMyController();
        $controller->input = new MyControllerFakeInput([], ['Authorization' => 'Bearer token']);
        $controller->setJwtDecoder(new MyControllerFakeJwt(['branchID' => 4]));

        $decoded = $controller->callRequireJwtData();

        $this->assertSame(['branchID' => 4], $decoded);
    }

    public function testRequireJwtDataReturnsUnauthorizedJsonOnFailure(): void
    {
        $controller = new TestableMyController();
        $controller->input = new MyControllerFakeInput([], ['Authorization' => 'Bearer bad']);
        $controller->setJwtDecoder(new MyControllerFakeJwt(null, new Exception('bad token')));

        ob_start();
        $decoded = $controller->callRequireJwtData();
        $output = (string) ob_get_clean();
        $json = json_decode($output, true);

        $this->assertNull($decoded);
        $this->assertSame('Failed', $json['Status']);
        $this->assertSame('Unauthorized', $json['msg']);
    }

    public function testResponseFormatsSuccessPayload(): void
    {
        $controller = new TestableMyController();

        ob_start();
        $controller->callResponse(200, 'OK', ['id' => 1]);
        $output = (string) ob_get_clean();
        $decoded = json_decode($output, true);

        $this->assertSame(200, http_response_code());
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(['id' => 1], $decoded['data']);
    }

    public function testLogApiErrorWritesContextToLogFile(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/api/test';

        $controller = new TestableMyController();
        $controller->callLogApiError('unit-test', 'ERR-1', new RuntimeException('boom'));

        $this->assertFileExists($this->logFile);
        $contents = (string) file_get_contents($this->logFile);
        $this->assertStringContainsString('[unit-test][ERR-1][GET /api/test] boom', $contents);
    }

    public function testGetRawRequestBodyUsesInjectedRawInput(): void
    {
        $controller = new TestableMyController();
        $controller->rawInput = '{"hello":"world"}';

        $this->assertSame('{"hello":"world"}', $controller->callGetRawRequestBody());
    }

    public function testGetRawRequestBodyFallsBackToEmptyPhpInput(): void
    {
        $controller = new TestableMyController();

        $this->assertSame('', $controller->callGetRawRequestBody());
    }

    public function testGetJsonBodyUsesJsonInputOverrideBeforeRawInput(): void
    {
        $controller = new TestableMyController();
        $controller->jsonInputOverride = ['via' => 'override'];
        $controller->rawInput = '{"via":"raw"}';

        $this->assertSame(['via' => 'override'], $controller->callGetJsonBody());
    }

    public function testGetJsonBodyReturnsDecodedRawPayloadOrEmptyArray(): void
    {
        $controller = new TestableMyController();
        $controller->rawInput = '{"branchID":9}';
        $this->assertSame(['branchID' => 9], $controller->callGetJsonBody());

        $controller->rawInput = 'not-json';
        $this->assertSame([], $controller->callGetJsonBody());
    }

    public function testGetJsonBodyReturnsEmptyArrayWhenBodyIsEmpty(): void
    {
        $controller = new TestableMyController();
        $controller->rawInput = '';

        $this->assertSame([], $controller->callGetJsonBody());
    }
}
