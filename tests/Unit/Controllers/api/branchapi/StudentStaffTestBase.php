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
if (!defined('STUDENT_BASIC_INFORMATION_UPDATED')) {
    define('STUDENT_BASIC_INFORMATION_UPDATED', 'Student basic information updated');
}
if (!defined('STUDENT_GUARDIAN_DETAIL_UPDATED')) {
    define('STUDENT_GUARDIAN_DETAIL_UPDATED', 'Student guardian detail updated');
}

if (!function_exists('log_message')) {
    function log_message($level, $message): void
    {
    }
}

if (!function_exists('receiptNumber')) {
    function receiptNumber( $branchID): string
    {
        return (string) ($GLOBALS['student_staff_receipt_number'] ?? ('RCT-' . $branchID));
    }
}

if (!function_exists('getnew_Admission_Number')) {
    function getnew_Admission_Number($branchID)
    {
        if (array_key_exists('student_staff_admission_number', $GLOBALS)) {
            return $GLOBALS['student_staff_admission_number'];
        }

        return 'ADM/' . $branchID . '/0001';
    }
}

if (!function_exists('getRandomPassword')) {
    function getRandomPassword($chars_min = 6, $chars_max = 6, $use_upper_case = false, $include_numbers = true, $include_special_chars = false): string
    {
        return 'TempPass123';
    }
}

final class StudentStaffFakeExcel
{
    public static array $rows = [];

    public static function setRows(array $rows): void
    {
        self::$rows = $rows;
    }
}

if (!class_exists('PHPExcel_Style_NumberFormat', false)) {
    class PHPExcel_Style_NumberFormat
    {
        public static function toFormattedString($value, $format)
        {
            return $value;
        }
    }
}

if (!class_exists('PHPExcel_IOFactory', false)) {
    class PHPExcel_IOFactory
    {
        public static function load($file)
        {
            return new StudentStaffFakePHPExcelWorkbook(StudentStaffFakeExcel::$rows);
        }
    }
}

final class StudentStaffFakePHPExcelWorkbook
{
    private StudentStaffFakeActiveSheet $sheet;

    public function __construct(array $rows)
    {
        $this->sheet = new StudentStaffFakeActiveSheet($rows);
    }

    public function getActiveSheet(): StudentStaffFakeActiveSheet
    {
        return $this->sheet;
    }
}

final class StudentStaffFakeActiveSheet
{
    /** @var array<string, array{column:string,row:int,value:mixed}> */
    private array $cells = [];

    /** @param array<int, array<string, mixed>> $rows */
    public function __construct(array $rows)
    {
        if ($rows === []) {
            return;
        }

        $headers = array_keys($rows[0]);
        foreach ($headers as $index => $header) {
            $coord = $this->columnName($index + 1) . '1';
            $this->cells[$coord] = ['column' => $this->columnName($index + 1), 'row' => 1, 'value' => $header];
        }

        foreach ($rows as $rowIndex => $row) {
            $sheetRow = $rowIndex + 2;
            foreach ($headers as $index => $header) {
                $coord = $this->columnName($index + 1) . $sheetRow;
                $this->cells[$coord] = [
                    'column' => $this->columnName($index + 1),
                    'row' => $sheetRow,
                    'value' => $row[$header] ?? '',
                ];
            }
        }
    }

    /** @return string[] */
    public function getCellCollection(): array
    {
        return array_keys($this->cells);
    }

    public function getCell(string $coord): StudentStaffFakeCell
    {
        $cell = $this->cells[$coord] ?? ['column' => 'A', 'row' => 1, 'value' => ''];
        return new StudentStaffFakeCell($cell['column'], $cell['row'], $cell['value']);
    }

    private function columnName(int $index): string
    {
        $name = '';
        while ($index > 0) {
            $index--;
            $name = chr(65 + ($index % 26)) . $name;
            $index = intdiv($index, 26);
        }
        return $name;
    }
}

final class StudentStaffFakeCell
{
    public function __construct(
        private string $column,
        private int $row,
        private $value
    ) {
    }

    public function getColumn(): string
    {
        return $this->column;
    }

    public function getRow(): int
    {
        return $this->row;
    }

    public function getValue()
    {
        return $this->value;
    }
}

final class StudentStaffFakeInput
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
        $post = $this->options['post'] ?? [];
        return $key === null ? $post : ($post[$key] ?? null);
    }

    public function get(?string $key = null)
    {
        $get = $this->options['get'] ?? [];
        return $key === null ? $get : ($get[$key] ?? null);
    }
}

final class StudentStaffFakeJwt
{
    public function __construct(private array $options)
    {
    }

    public function DecodeToken($token): array
    {
        if (!empty($this->options['jwtThrows'])) {
            throw new Exception('Invalid token');
        }

        return $this->options['jwtData'] ?? [
            'role' => 'school',
            'ID' => 1,
            'branchID' => 1,
            'active_session' => 2025,
        ];
    }
}

final class StudentStaffFakeLoader
{
    public function __construct(private object $controller, private array $options)
    {
    }

    public function model(string $name): void
    {
    }

    public function helper(string $name): void
    {
    }

    public function library(string $name, array $params = []): void
    {
        $lower = strtolower($name);
        if ($lower === 'upload') {
            $this->controller->upload = new StudentStaffFakeUpload($this->options);
        } elseif ($lower === 'csvreader') {
            $this->controller->csvreader = new StudentStaffFakeCsvReader($this->options);
        } elseif ($lower === 'accountingservice') {
            $this->controller->accountingservice = new StudentStaffFakeAccountingService($this->options);
        } elseif ($lower === 'email') {
            $this->controller->email = new StudentStaffFakeEmail();
        }
    }
}

final class StudentStaffFakeUpload
{
    public function __construct(private array $options)
    {
    }

    public function do_upload(string $field): bool
    {
        return $this->options['uploadDoUpload'] ?? true;
    }

    public function initialize(array $config): void
    {
    }

    public function display_errors(): string
    {
        return (string) ($this->options['uploadError'] ?? 'upload failed');
    }

    public function data(): array
    {
        return $this->options['uploadData'] ?? ['full_path' => 'fake.xlsx'];
    }
}

final class StudentStaffFakeCsvReader
{
    public function __construct(private array $options)
    {
    }

    public function parse_file(string $file): array
    {
        return $this->options['csvRows'] ?? [];
    }
}

final class StudentStaffFakeAccountingService
{
    public function __construct(private array $options)
    {
    }

    public function createVoucher(array $payload): int
    {
        if (!empty($this->options['accountingThrows'])) {
            throw new Exception('Accounting error');
        }

        return (int) ($this->options['voucherId'] ?? 10);
    }
}

final class StudentStaffFakeActivityLog
{
    public array $saved = [];

    public function save(array $payload): bool
    {
        $this->saved[] = $payload;
        return true;
    }
}

final class StudentStaffFakeDb
{
    public function select(...$args): self { return $this; }
    public function where(...$args): self { return $this; }
    public function where_in(...$args): self { return $this; }
    public function join(...$args): self { return $this; }
    public function group_by(...$args): self { return $this; }
    public function order_by(...$args): self { return $this; }
    public function get(...$args): self { return $this; }
    public function row(): object { return (object) []; }
    public function result(): array { return []; }
    public function result_array(): array { return []; }
    public function num_rows(): int { return 0; }
    public function update(...$args): bool { return true; }
}

final class StudentStaffFakeSession
{
}

final class StudentStaffFakeFormValidation
{
    public function run(): bool
    {
        return true;
    }
}

final class StudentStaffFakeEmail
{
}

final class StudentStaffFakeModel
{
    private array $sequences = [];

    public function __construct(private string $namespace, private array $options)
    {
    }

    public function __call(string $name, array $args)
    {
        $throwFlag = 'throw' . $this->namespace;
        if (!empty($this->options[$throwFlag])) {
            throw new Exception('DB exception');
        }

        $namespaceOptions = $this->options[$this->namespace] ?? [];

        if (isset($namespaceOptions['by_table'][$name]) && isset($args[0]) && is_string($args[0])) {
            $table = $args[0];
            if (array_key_exists($table, $namespaceOptions['by_table'][$name])) {
                return $this->resolveValue($name . ':' . $table, $namespaceOptions['by_table'][$name][$table], $args);
            }
        }

        if (array_key_exists($name, $namespaceOptions)) {
            return $this->resolveValue($name, $namespaceOptions[$name], $args);
        }

        return true;
    }

    private function resolveValue(string $key, $value, array $args)
    {
        if ($value instanceof Closure) {
            return $value(...$args);
        }

        if (is_array($value) && array_key_exists('__sequence', $value)) {
            $index = $this->sequences[$key] ?? 0;
            $sequence = $value['__sequence'];
            $resolved = $sequence[min($index, count($sequence) - 1)];
            $this->sequences[$key] = $index + 1;
            return $resolved instanceof Closure ? $resolved(...$args) : $resolved;
        }

        return $value;
    }
}

trait StudentStaffTestTrait
{
    private function invokeController(object $controller, string $methodName, array $args = [], array $files = []): array
    {
        $previousFiles = $_FILES ?? [];
        $_FILES = $files;

        $cwd = getcwd();
        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'student_staff_' . bin2hex(random_bytes(4));
        mkdir($tmp, 0777, true);
        chdir($tmp);

        if (method_exists($controller, 'getTestOptions')) {
            $options = $controller->getTestOptions();
            if (isset($options['beforeInvoke']) && is_callable($options['beforeInvoke'])) {
                $options['beforeInvoke']($tmp, $controller);
            }
        }

        ob_start();
        $thrown = null;
        try {
            $controller->{$methodName}(...$args);
        } catch (Throwable $t) {
            $thrown = $t;
        }
        $output = (string) ob_get_clean();

        chdir($cwd ?: 'e:\\');
        $_FILES = $previousFiles;

        return [$output, $thrown];
    }

    private function assertJsonResponse(string $output, ?Throwable $thrown, string $context): array
    {
        if ($thrown !== null && $thrown->getMessage() !== '__CI_BAD_REQUEST__') {
            PHPUnit\Framework\Assert::fail($context . ': ' . $thrown->getMessage());
        }

        PHPUnit\Framework\Assert::assertNotSame('', trim($output), $context . ' produced empty output');
        PHPUnit\Framework\Assert::assertJson($output, $context . ' produced invalid JSON');
        $decoded = json_decode($output, true);
        PHPUnit\Framework\Assert::assertIsArray($decoded, $context . ' decoded JSON is not array');
        return $decoded;
    }
}
