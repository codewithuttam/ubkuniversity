<?php
declare(strict_types=1);

require_once __DIR__ . '/../accounts/AccountsControllerTestBase.php';

final class ApiStudentFakeJwt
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

        return $this->options['jwtData'] ?? ['role' => 'student', 'ID' => 1, 'branchID' => 1, 'active_session' => 1];
    }

    public function GenerateToken(array $payload): string
    {
        if (!empty($this->options['jwtGenerateExceptionMessage'])) {
            throw new Exception((string) $this->options['jwtGenerateExceptionMessage']);
        }

        $callback = $this->options['jwtGenerateCallback'] ?? null;
        if (is_callable($callback)) {
            return (string) $callback($payload);
        }

        return (string) ($this->options['jwtToken'] ?? 'student-jwt-token');
    }
}

final class ApiStudentFakeUpload
{
    public array $initializations = [];

    public function __construct(private array $options) {}

    public function do_upload(string $field): bool
    {
        return (bool) ($this->options['upload_do_upload'] ?? false);
    }

    public function display_errors(): string
    {
        return (string) ($this->options['upload_display_errors'] ?? 'Upload failed');
    }

    public function initialize(array $config): void
    {
        $this->initializations[] = $config;
    }

    public function data(): array
    {
        return $this->options['upload_data'] ?? ['file_name' => 'attachment.pdf'];
    }
}

final class ApiStudentFakeModel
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

        return $this->options['default_return'] ?? [];
    }
}

final class ApiStudentMockFactory
{
    public static function register(array $options, AccountsFakeFormValidation $formValidation, ApiStudentFakeUpload $upload): void
    {
        $GLOBALS['ci_test_model_factory'] = function (string $name) use ($options) {
            return new ApiStudentFakeModel($options, $name);
        };

        $GLOBALS['ci_test_library_factory'] = function (string $name) use ($options, $formValidation, $upload) {
            $lower = strtolower($name);

            return match ($lower) {
                'form_validation' => $formValidation,
                'upload' => $upload,
                default => new AccountsFakeService($options, $lower),
            };
        };

        $GLOBALS['ci_test_database_factory'] = function () use ($options) {
            return new AccountsFakeDb($options);
        };
    }
}
