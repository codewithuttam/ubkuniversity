<?php
declare(strict_types=1);

require_once __DIR__ . '/../accounts/AccountsControllerTestBase.php';

final class SdkFakeJwt
{
    public function __construct(private array $options) {}

    public function DecodeToken($token)
    {
        if (!empty($this->options['jwtExceptionMessage'])) {
            throw new Exception((string) $this->options['jwtExceptionMessage']);
        }

        return $this->options['jwtData'] ?? ['role' => 'school', 'ID' => 1, 'branchID' => 1, 'active_session' => 1];
    }

    public function RefreshToken($token)
    {
        if (!empty($this->options['refreshTokenExceptionMessage'])) {
            throw new Exception((string) $this->options['refreshTokenExceptionMessage']);
        }

        return $this->options['refreshTokenResult'] ?? false;
    }
}

final class SdkFakeBranchAuthService
{
    public function __construct(private array $options) {}

    public function loginNow(string $email, string $schema)
    {
        $throwMap = $this->options['branchauthservice_throws'] ?? [];
        if (!empty($throwMap['loginNow'])) {
            throw new Exception((string) $throwMap['loginNow']);
        }

        return $this->options['branchauthservice_returns']['loginNow'] ?? [
            'authToken' => 'auth-token',
            'refreshToken' => 'refresh-token',
            'expires_in' => 3600,
            'data' => [['branch_id' => 1]],
        ];
    }
}

final class SdkFakeActivityLog
{
    public array $entries = [];

    public function save(array $entry): void
    {
        $this->entries[] = $entry;
        $GLOBALS['sdk_activity_log'][] = $entry;
    }
}

final class SdkFakeModel
{
    public array $calls = [];

    public function __construct(private array $options, private string $name) {}

    public function __call(string $name, array $arguments)
    {
        $this->calls[] = [$name, $arguments];

        $throwMap = $this->options[$this->name . '_throws'] ?? [];
        if (!empty($throwMap[$name])) {
            throw new Exception((string) $throwMap[$name]);
        }

        $callbacks = $this->options[$this->name . '_callbacks'] ?? [];
        if (isset($callbacks[$name]) && is_callable($callbacks[$name])) {
            return $callbacks[$name](...$arguments);
        }

        $sequenceKey = $this->name . '_sequence_' . $name;
        if (isset($this->options[$sequenceKey]) && is_array($this->options[$sequenceKey]) && $this->options[$sequenceKey] !== []) {
            return array_shift($this->options[$sequenceKey]);
        }

        $returnMap = $this->options[$this->name] ?? [];
        if (array_key_exists($name, $returnMap)) {
            return $returnMap[$name];
        }

        return $this->options['default_return'] ?? [];
    }
}

abstract class SdkControllerTestBase extends AccountsControllerTestBase
{
    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['sdk_activity_log'] = [];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['sdk_activity_log']);
        parent::tearDown();
    }

    protected function makeSdkController(string $className, array $options = []): object
    {
        $input = new AccountsFakeInput($options);
        $db = new AccountsFakeDb($options);
        $output = new AccountsFakeOutput();
        $upload = new AccountsFakeUpload($options);
        $formValidation = new AccountsFakeFormValidation($options);
        $activityLog = new SdkFakeActivityLog();

        $GLOBALS['ci_test_model_factory'] = function (string $name) use ($options) {
            return new SdkFakeModel($options, $name);
        };
        $GLOBALS['ci_test_library_factory'] = function (string $name) use ($options, $formValidation, $upload) {
            $lower = strtolower($name);
            return match ($lower) {
                'form_validation' => $formValidation,
                'upload' => $upload,
                'branchauthservice' => new SdkFakeBranchAuthService($options),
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
        $controller->activitylog = $activityLog;
        $controller->objOfJwt = new SdkFakeJwt($options);
        $controller->rawInput = $options['rawInput'] ?? '';

        return $controller;
    }
}
