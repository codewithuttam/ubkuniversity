<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if (!defined('BAD_REQUEST')) {
    define('BAD_REQUEST', 'BAD REQUEST');
}
if (!defined('REQUIRED_FIELD')) {
    define('REQUIRED_FIELD', 'REQUIRED FIELD');
}
if (!defined('NO_DATA_FOUND')) {
    define('NO_DATA_FOUND', 'NO DATA FOUND');
}
if (!defined('INVALID_PAGE_NUMBER')) {
    define('INVALID_PAGE_NUMBER', 'INVALID PAGE NUMBER');
}
if (!defined('INVALID_TOKEN')) {
    define('INVALID_TOKEN', 'INVALID TOKEN');
}
if (!defined('PLEASE_TRY_AGAIN')) {
    define('PLEASE_TRY_AGAIN', 'PLEASE TRY AGAIN');
}
if (!defined('PRODUCT_ADDED_SUCCESSFULL')) {
    define('PRODUCT_ADDED_SUCCESSFULL', 'PRODUCT ADDED SUCCESSFULLY');
}

if (!function_exists('validation_errors')) {
    function validation_errors(): string
    {
        return (string) ($GLOBALS['ci_validation_errors'] ?? 'Validation failed');
    }
}

if (!function_exists('generateBarcode')) {
    function generateBarcode(): string
    {
        return (string) ($GLOBALS['accounts_test_generate_barcode'] ?? 'BARCODE-001');
    }
}

if (!function_exists('receiptNumber')) {
    function receiptNumber($branchID): string
    {
        return (string) ($GLOBALS['accounts_test_receipt_number'] ?? ('RCT-' . $branchID));
    }
}

if (!function_exists('log_message')) {
    function log_message(string $level, string $message): void
    {
        $GLOBALS['accounts_test_logs'][] = compact('level', 'message');
    }
}

if (!class_exists('AccountsReportService', false)) {
    class AccountsReportService
    {
    }
}

final class AccountsFakeAccountsReportService extends AccountsReportService
{
    public function __construct(private array $options) {}

    public function __call(string $name, array $arguments)
    {
        $throwMap = $this->options['accountsreportservice_throws'] ?? [];
        if (!empty($throwMap[$name])) {
            throw new Exception((string) $throwMap[$name]);
        }

        $returnMap = $this->options['accountsreportservice_returns'] ?? [];
        if (array_key_exists($name, $returnMap)) {
            return $returnMap[$name];
        }

        return [];
    }
}

final class AccountsFakeInput
{
    public function __construct(private array $options) {}

    public function server(string $key)
    {
        return $this->options['server'][$key] ?? null;
    }

    public function get(?string $key = null)
    {
        if ($key === null) {
            return $this->options['get'] ?? [];
        }

        return $this->options['get'][$key] ?? null;
    }

    public function post(?string $key = null)
    {
        if ($key === null) {
            return $this->options['post'] ?? [];
        }

        return $this->options['post'][$key] ?? null;
    }

    public function request_headers(): array
    {
        return $this->options['headers'] ?? [];
    }
}

final class AccountsFakeJwt
{
    public function __construct(private array $options) {}

    public function DecodeToken($token)
    {
        if (!empty($this->options['jwtExceptionMessage'])) {
            throw new Exception((string) $this->options['jwtExceptionMessage']);
        }

        return $this->options['jwtData'] ?? ['role' => 'school', 'ID' => 1, 'branchID' => 1, 'active_session' => 1];
    }
}

final class AccountsFakeFormValidation
{
    public array $rules = [];
    public array $data = [];

    public function __construct(private array $options) {}

    public function set_data(array $data): void
    {
        $this->data = $data;
    }

    public function set_rules(string $field, string $label, string $rules): void
    {
        $this->rules[] = compact('field', 'label', 'rules');
    }

    public function run(): bool
    {
        $GLOBALS['ci_validation_errors'] = (string) ($this->options['validation_errors'] ?? 'Validation failed');

        return (bool) ($this->options['form_validation_run'] ?? true);
    }
}

final class AccountsFakeUpload
{
    public array $initializedWith = [];

    public function __construct(private array $options) {}

    public function do_upload(string $field): bool
    {
        return (bool) ($this->options['upload_do_upload'] ?? false);
    }

    public function initialize(array $config): void
    {
        $this->initializedWith[] = $config;
    }

    public function data(): array
    {
        return $this->options['upload_data'] ?? ['file_name' => 'attachment.pdf'];
    }
}

final class AccountsFakeDb
{
    public array $calls = [];

    public function __construct(private array $options) {}

    public function __call(string $name, array $arguments)
    {
        $this->calls[] = [$name, $arguments];

        if (in_array($name, ['select', 'where', 'where_in', 'join', 'group_by', 'order_by', 'limit', 'insert', 'update', 'delete'], true)) {
            return $this;
        }

        if ($name === 'trans_status') {
            return $this->options['db_trans_status'] ?? true;
        }

        if (in_array($name, ['trans_start', 'trans_complete', 'trans_rollback'], true)) {
            return null;
        }

        if ($name === 'get') {
            return new class($this->options) {
                public function __construct(private array $options) {}
                public function row()
                {
                    return $this->options['db_row'] ?? null;
                }
                public function result(): array
                {
                    return $this->options['db_result'] ?? [];
                }
                public function result_array(): array
                {
                    return $this->options['db_result_array'] ?? [];
                }
                public function num_rows(): int
                {
                    return (int) ($this->options['db_num_rows'] ?? 0);
                }
            };
        }

        return $this->options['db_' . $name] ?? null;
    }
}

final class AccountsFakeOutput
{
    public int $status = 200;
    public string $contentType = 'application/json';
    public string $output = '';

    public function set_status_header(int $status): self
    {
        $this->status = $status;
        http_response_code($status);

        return $this;
    }

    public function set_content_type(string $contentType): self
    {
        $this->contentType = $contentType;

        return $this;
    }

    public function set_output(string $output): self
    {
        $this->output = $output;
        echo $output;

        return $this;
    }
}

final class AccountsFakeService
{
    public function __construct(private array $options, private string $prefix = 'service') {}

    public function __call(string $name, array $arguments)
    {
        $throwMap = $this->options[$this->prefix . '_throws'] ?? [];
        if (!empty($throwMap[$name])) {
            throw new Exception((string) $throwMap[$name]);
        }

        $returnMap = $this->options[$this->prefix . '_returns'] ?? [];
        if (array_key_exists($name, $returnMap)) {
            return $returnMap[$name];
        }

        return [];
    }
}

final class AccountsFakeModel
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

        $sequenceKey = $this->name . '_sequence_' . $name;
        if (isset($this->options[$sequenceKey]) && is_array($this->options[$sequenceKey])) {
            $value = array_shift($this->options[$sequenceKey]);
            $this->options[$sequenceKey] = $this->options[$sequenceKey];
            return $value;
        }

        $returnMap = $this->options[$this->name] ?? [];
        if (array_key_exists($name, $returnMap)) {
            return $returnMap[$name];
        }

        return $this->options['default_return'] ?? [];
    }
}

abstract class AccountsControllerTestBase extends TestCase
{
    private ?string $originalCwd = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalCwd = getcwd() ?: null;
        $_FILES = [];
        $GLOBALS['ci_validation_errors'] = 'Validation failed';
        $GLOBALS['accounts_test_logs'] = [];
        $GLOBALS['ci_test_throw_on_response'] = true;
        unset(
            $GLOBALS['ci_test_model_factory'],
            $GLOBALS['ci_test_library_factory'],
            $GLOBALS['ci_test_database_factory'],
            $GLOBALS['accounts_test_generate_barcode'],
            $GLOBALS['accounts_test_receipt_number']
        );
    }

    protected function tearDown(): void
    {
        if ($this->originalCwd !== null && is_dir($this->originalCwd)) {
            @chdir($this->originalCwd);
        }

        $_FILES = [];
        unset(
            $GLOBALS['ci_test_model_factory'],
            $GLOBALS['ci_test_library_factory'],
            $GLOBALS['ci_test_database_factory'],
            $GLOBALS['accounts_test_generate_barcode'],
            $GLOBALS['accounts_test_receipt_number'],
            $GLOBALS['ci_test_throw_on_response']
        );

        parent::tearDown();
    }

    protected function invokeController(object $controller, string $methodName, array $args = [], array $files = []): array
    {
        $_FILES = $files;
        $thrown = null;
        ob_start();
        try {
            $controller->{$methodName}(...$args);
        } catch (Throwable $throwable) {
            $thrown = $throwable;
        }
        $output = (string) ob_get_clean();
        $_FILES = [];

        return [$output, $thrown];
    }

    protected function assertJsonResponse(string $output, ?Throwable $thrown, string $context): array
    {
        if ($thrown !== null && !in_array($thrown->getMessage(), ['__CI_BAD_REQUEST__', '__CI_RESPONSE__'], true)) {
            $this->fail($context . ' threw unexpected exception: ' . $thrown->getMessage());
        }

        $decoded = json_decode($output, true);
        $this->assertIsArray($decoded, $context . ' should return JSON. Output: ' . $output);

        return $decoded;
    }

    protected function makeController(string $className, array $options = []): object
    {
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
                'accountsreportservice' => new AccountsFakeAccountsReportService($options),
                'accountingservice' => new AccountsFakeService($options, $lower),
                default => new AccountsFakeService($options, $lower),
            };
        };
        $GLOBALS['ci_test_database_factory'] = static fn() => $db;

        $controller = new $className();
        $controller->input = $input;
        $controller->db = $db;
        $controller->output = $output;
        $controller->form_validation = $controller->form_validation ?? $formValidation;
        $controller->upload = $controller->upload ?? $upload;
        $controller->objOfJwt = new AccountsFakeJwt($options);
        $controller->rawInput = $options['rawInput'] ?? '';

        if (isset($options['beforeInvoke']) && is_callable($options['beforeInvoke'])) {
            $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'accounts_' . bin2hex(random_bytes(4));
            if (!is_dir($tmp)) {
                mkdir($tmp, 0777, true);
            }
            chdir($tmp);
            $options['beforeInvoke']($tmp, $controller);
        }

        return $controller;
    }
}
