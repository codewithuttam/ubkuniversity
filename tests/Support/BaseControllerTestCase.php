<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/MockFactory.php';
require_once APPPATH . 'core/MY_Controller.php';

class TestableRealMyController extends MY_Controller
{
    public array $jsonInputOverride = [];

    public function setJwtDecoder(CreatorJwt $decoder): void
    {
        $this->objOfJwt = $decoder;
    }

    public function getJwtDecoder(): CreatorJwt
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

abstract class BaseControllerTestCase extends TestCase
{
    protected string $apiLogFile;

    protected function setUp(): void
    {
        parent::setUp();

        CoreControllerMockFactory::boot();
        $this->apiLogFile = APPPATH . 'logs' . DIRECTORY_SEPARATOR . 'api_errors.log';

        if (file_exists($this->apiLogFile)) {
            unlink($this->apiLogFile);
        }

        unset($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);
    }

    protected function tearDown(): void
    {
        if (file_exists($this->apiLogFile)) {
            unlink($this->apiLogFile);
        }

        parent::tearDown();
    }

    protected function makeController(): TestableRealMyController
    {
        return new TestableRealMyController();
    }

    protected function decodeJsonOutput(string $output): array
    {
        $decoded = json_decode($output, true);
        $this->assertIsArray($decoded, 'Expected valid JSON output, got: ' . $output);

        return $decoded;
    }

    protected function invokeController(object $controller, string $method, array $args = []): array
    {
        $output = '';
        $thrown = null;

        ob_start();
        try {
            $controller->{$method}(...$args);
        } catch (Throwable $throwable) {
            $thrown = $throwable;
        } finally {
            $output = ob_get_clean() ?: '';
        }

        return [$output, $thrown];
    }
}
