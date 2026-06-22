<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../../bootstrap.php';

if (!defined('BAD_REQUEST')) {
    define('BAD_REQUEST', 'BAD REQUEST');
}

final class MarketingFakeInput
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

    public function post(?string $key = null)
    {
        if (array_key_exists('post_raw', $this->options)) {
            return $key === null ? $this->options['post_raw'] : null;
        }

        $post = $this->options['post'] ?? [];
        return $key === null ? $post : ($post[$key] ?? null);
    }
}

final class MarketingFakeJwt
{
    public array $generatedPayloads = [];

    public function __construct(private array $options)
    {
    }

    public function DecodeToken($token): array
    {
        if (!empty($this->options['jwtDecodeExceptionMessage'])) {
            throw new Exception((string) $this->options['jwtDecodeExceptionMessage']);
        }

        return $this->options['jwtData'] ?? [
            'role' => 'marketing_person',
            'ID' => 5,
            'branchID' => 10,
            'active_session' => 2025,
        ];
    }

    public function GenerateToken($payload): string
    {
        if (!empty($this->options['jwtGenerateExceptionMessage'])) {
            throw new Exception((string) $this->options['jwtGenerateExceptionMessage']);
        }

        $this->generatedPayloads[] = (array) $payload;

        $callback = $this->options['jwtGenerateCallback'] ?? null;
        if (is_callable($callback)) {
            return (string) $callback($payload);
        }

        return (string) ($this->options['jwtToken'] ?? 'marketing-jwt-token');
    }
}

final class MarketingFakeModel
{
    public array $calls = [];
    private array $sequences = [];

    public function __construct(private array $options, private string $name)
    {
        foreach ($options as $key => $value) {
            $prefix = $this->name . '_sequence_';
            if (str_starts_with($key, $prefix) && is_array($value)) {
                $this->sequences[substr($key, strlen($prefix))] = $value;
            }
        }
    }

    public function __call(string $method, array $arguments)
    {
        $this->calls[] = [$method, $arguments];

        $throws = $this->options[$this->name . '_throws'] ?? [];
        if (isset($throws[$method])) {
            throw new Exception((string) $throws[$method]);
        }

        $callbacks = $this->options[$this->name . '_callbacks'] ?? [];
        if (isset($callbacks[$method]) && is_callable($callbacks[$method])) {
            return $callbacks[$method](...$arguments);
        }

        if (isset($this->sequences[$method]) && $this->sequences[$method] !== []) {
            return array_shift($this->sequences[$method]);
        }

        $returns = $this->options[$this->name] ?? [];
        if (array_key_exists($method, $returns)) {
            return $returns[$method];
        }

        return null;
    }
}

final class MarketingMockFactory
{
    public static function register(array $options): void
    {
        $GLOBALS['ci_test_model_factory'] = static function (string $name) use ($options) {
            return new MarketingFakeModel($options, $name);
        };

        $GLOBALS['ci_test_library_factory'] = static function (string $name) {
            return new stdClass();
        };

        $GLOBALS['ci_test_database_factory'] = static function () {
            return new stdClass();
        };
    }

    public static function reset(): void
    {
        unset(
            $GLOBALS['ci_test_model_factory'],
            $GLOBALS['ci_test_library_factory'],
            $GLOBALS['ci_test_database_factory']
        );
    }
}

abstract class BaseMarketingControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        MarketingMockFactory::reset();
    }

    protected function tearDown(): void
    {
        MarketingMockFactory::reset();
        parent::tearDown();
    }

    protected function defaultOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer marketing-token'],
            'post' => [
                'email' => 'marketer@example.com',
                'password' => 'Secret@123',
            ],
        ];
    }

    protected function makeController(string $className, array $options = []): object
    {
        $merged = array_replace_recursive($this->defaultOptions(), $options);
        MarketingMockFactory::register($merged);

        $controller = new $className();
        $controller->input = new MarketingFakeInput($merged);
        $controller->session = new stdClass();
        $controller->db = new stdClass();
        $controller->form_validation = new stdClass();
        $controller->objOfJwt = new MarketingFakeJwt($merged);

        return $controller;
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

    protected function decodeOutput(string $output): array
    {
        $decoded = json_decode($output, true);
        $this->assertIsArray($decoded, 'Expected valid JSON output, got: ' . $output);

        return $decoded;
    }
}
