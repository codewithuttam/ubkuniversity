<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if (!defined('BAD_REQUEST')) {
    define('BAD_REQUEST', 'BAD REQUEST');
}
if (!defined('REQUIRED_FIELD')) {
    define('REQUIRED_FIELD', 'REQUIRED FIELD');
}
if (!defined('PLEASE_TRY_AGAIN')) {
    define('PLEASE_TRY_AGAIN', 'PLEASE TRY AGAIN');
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

if (!function_exists('log_message')) {
    function log_message($level, $message): void
    {
    }
}

if (!class_exists('Payrole_helper', false)) {
    class Payrole_helper
    {
        public function getStaffPayroleByMonth($month, $year, $staffID, $sessionID, $branchID): bool
        {
            $ci = get_instance();
            if (!$ci || !isset($ci->HumanResourceModel)) {
                return false;
            }

            return (bool) $ci->HumanResourceModel->checkpayrollStatusByMonths($month, $year, $staffID, $sessionID, $branchID);
        }

        public function getStaffPayrole($month, $year, $staffID, $sessionID, $branchID): array
        {
            return [
                'id' => (int) $staffID,
                'basic_salary' => 25000,
                'Total_Late_Absent' => 0,
                'no_of_absent' => 0,
                'total_half_day' => 0,
                'total_late_day' => 0,
                'Total_Fullday_Working' => 0,
                'Total_Fullday_Salary' => 0,
                'Total_halfday_Salary' => 0,
                'Total_overtime_Salary' => 0,
                'Total_Payable_Amount' => 0,
            ];
        }
    }
}

final class TestLoader
{
    public function model(string $name): void {}
    public function helper(string $name): void {}
    public function library(string $name, array $params = []): void {}
    public function database(string $name = '', bool $return = false) { return null; }
}

final class TestCIInstance
{
    public TestLoader $load;
    public $CommonModel;
    public $HumanResourceModel;
    public $AttendaceModel;

    public function __construct($commonModel, $humanResourceModel, $attendaceModel)
    {
        $this->load = new TestLoader();
        $this->CommonModel = $commonModel;
        $this->HumanResourceModel = $humanResourceModel;
        $this->AttendaceModel = $attendaceModel;
    }
}

if (!function_exists('get_instance')) {
    function get_instance()
    {
        return $GLOBALS['__ci_instance'] ?? null;
    }
}

final class PhpInputStream
{
    public static string $content = '';
    private int $position = 0;
    private bool $isInput = false;
    private $handle = null;

    public function stream_open($path, $mode, $options, &$opened_path): bool
    {
        $this->position = 0;
        $this->isInput = $path === 'php://input';
        $this->handle = null;

        if (!$this->isInput) {
            $this->handle = tmpfile();
        }
        return true;
    }

    public function stream_read($count): string
    {
        if ($this->isInput) {
            $result = substr(self::$content, $this->position, $count);
            $this->position += strlen($result);
            return $result;
        }

        if (!is_resource($this->handle)) {
            return '';
        }

        return (string) fread($this->handle, $count);
    }

    public function stream_eof(): bool
    {
        if ($this->isInput) {
            return $this->position >= strlen(self::$content);
        }

        if (!is_resource($this->handle)) {
            return true;
        }

        return feof($this->handle);
    }

    public function stream_write($data): int
    {
        if ($this->isInput) {
            return 0;
        }

        if (!is_resource($this->handle)) {
            return 0;
        }

        return (int) fwrite($this->handle, (string) $data);
    }

    public function stream_stat(): array
    {
        if ($this->isInput) {
            return [];
        }

        if (!is_resource($this->handle)) {
            return [];
        }

        $stat = fstat($this->handle);
        return is_array($stat) ? $stat : [];
    }

    public function stream_seek($offset, $whence = SEEK_SET): bool
    {
        if ($this->isInput) {
            $length = strlen(self::$content);
            $new = $whence === SEEK_CUR ? $this->position + $offset : ($whence === SEEK_END ? $length + $offset : $offset);
            if ($new < 0 || $new > $length) {
                return false;
            }
            $this->position = $new;
            return true;
        }

        if (!is_resource($this->handle)) {
            return false;
        }

        return fseek($this->handle, $offset, $whence) === 0;
    }

    public function stream_close(): void
    {
        if (is_resource($this->handle)) {
            fclose($this->handle);
        }
    }
}

final class InputStub
{
    private array $options;

    public function __construct(array $options) { $this->options = $options; }
    public function server(string $key) { return $this->options['server'][$key] ?? null; }
    public function request_headers(): array { return $this->options['headers'] ?? []; }
    public function get(string $key) { return $this->options['get'][$key] ?? null; }
    public function post(?string $key = null)
    {
        $post = $this->options['post'] ?? [];
        return $key === null ? $post : ($post[$key] ?? null);
    }
}

final class JwtStub
{
    private array $options;
    public function __construct(array $options) { $this->options = $options; }
    public function DecodeToken($token)
    {
        if (!empty($this->options['jwtExceptionMessage'])) {
            throw new Exception((string) $this->options['jwtExceptionMessage']);
        }
        return $this->options['jwtData'] ?? [];
    }
}

final class CommonModelStub
{
    private array $options;
    public function __construct(array $options) { $this->options = $options; }

    public function data_insert(string $table, array $data)
    {
        if (!empty($this->options['commonInsertException'])) {
            throw new Exception((string) $this->options['commonInsertException']);
        }
        if (array_key_exists('commonInsertSequence', $this->options)) {
            $seq = $this->options['commonInsertSequence'];
            if (is_array($seq) && count($seq) > 0) {
                $value = array_shift($seq);
                $this->options['commonInsertSequence'] = $seq;
                return $value;
            }
        }
        return $this->options['commonInsertResult'] ?? false;
    }

    public function data_update(string $table, array $data, array $where): bool
    {
        if (!empty($this->options['commonUpdateException'])) {
            throw new Exception((string) $this->options['commonUpdateException']);
        }
        return (bool) ($this->options['commonUpdateResult'] ?? false);
    }

    public function data_remove(string $table, array $where)
    {
        if (!empty($this->options['commonRemoveException'])) {
            throw new Exception((string) $this->options['commonRemoveException']);
        }
        return $this->options['commonRemoveResult'] ?? false;
    }

    public function showalldata(string $table, $id, $branchID)
    {
        if (!empty($this->options['commonShowException'])) {
            throw new Exception((string) $this->options['commonShowException']);
        }
        return $this->options['commonShowResult'] ?? false;
    }

    public function getdropdown(string $table, $branchID, string $idField, string $valueField)
    {
        if (!empty($this->options['commonDropdownException'])) {
            throw new Exception((string) $this->options['commonDropdownException']);
        }
        return $this->options['commonDropdownResult'] ?? false;
    }

    public function getTotalRows(string $table, $branchID): int
    {
        if (!empty($this->options['commonTotalRowsException'])) {
            throw new Exception((string) $this->options['commonTotalRowsException']);
        }
        return (int) ($this->options['commonTotalRows'] ?? 0);
    }

    public function fetchfrontofficetable(string $table, $branchID, int $offset, int $perPage)
    {
        if (!empty($this->options['commonFetchTableException'])) {
            throw new Exception((string) $this->options['commonFetchTableException']);
        }
        return $this->options['commonFetchTableResult'] ?? false;
    }

    public function fetch_all_table_new(string $table, array $where)
    {
        if (!empty($this->options['commonFetchAllException'])) {
            throw new Exception((string) $this->options['commonFetchAllException']);
        }
        $byTable = $this->options['commonFetchAllByTable'] ?? [];
        return is_array($byTable) && array_key_exists($table, $byTable) ? $byTable[$table] : ($this->options['commonFetchAllResult'] ?? []);
    }
}

final class HumanResourceModelStub
{
    private array $options;
    public function __construct(array $options) { $this->options = $options; }

    public function fetchleaveapplytables($branchID, int $offset, int $perPage)
    {
        if (!empty($this->options['hrLeaveApplyException'])) {
            throw new Exception((string) $this->options['hrLeaveApplyException']);
        }
        return $this->options['hrLeaveApplyResult'] ?? false;
    }

    public function fetchleaverequesttables($branchID, int $offset, int $perPage)
    {
        if (!empty($this->options['hrLeaveRequestException'])) {
            throw new Exception((string) $this->options['hrLeaveRequestException']);
        }
        return $this->options['hrLeaveRequestResult'] ?? false;
    }

    public function getstaffpayrolllist($role, $branchID, $yearMonth)
    {
        if (!empty($this->options['hrPayrollListException'])) {
            throw new Exception((string) $this->options['hrPayrollListException']);
        }
        return $this->options['hrPayrollListResult'] ?? [];
    }

    public function getstaffpayrolldetails($id, $branchID, $year, $month)
    {
        if (!empty($this->options['hrPayrollDetailsException'])) {
            throw new Exception((string) $this->options['hrPayrollDetailsException']);
        }
        return $this->options['hrPayrollDetailsResult'] ?? false;
    }

    public function getstaffAllowenece($id, $branchID) { return $this->options['hrStaffAllowanceResult'] ?? []; }
    public function getstaffdeduction($id, $branchID) { return $this->options['hrStaffDeductionResult'] ?? []; }
    public function stafftotalLeave($id, $branchID, $year, $month) { return $this->options['hrStaffTotalLeaveResult'] ?? []; }

    public function getexpenseHead($branchID)
    {
        if (!empty($this->options['hrExpenseHeadException'])) {
            throw new Exception((string) $this->options['hrExpenseHeadException']);
        }
        return $this->options['hrExpenseHeadResult'] ?? 1;
    }

    public function addtopayslip(array $insert, array $expense, array $transaction, $month): bool
    {
        if (!empty($this->options['hrAddToPayslipException'])) {
            throw new Exception((string) $this->options['hrAddToPayslipException']);
        }
        return (bool) ($this->options['hrAddToPayslipResult'] ?? false);
    }

    public function getmonthlypayroleReport($role, $branchID, $month, $year)
    {
        if (!empty($this->options['hrMonthlyPayrollException'])) {
            throw new Exception((string) $this->options['hrMonthlyPayrollException']);
        }
        return $this->options['hrMonthlyPayrollResult'] ?? false;
    }

    public function payslip($payslipId)
    {
        if (!empty($this->options['hrPayslipException'])) {
            throw new Exception((string) $this->options['hrPayslipException']);
        }
        return $this->options['hrPayslipResult'] ?? false;
    }

    public function checkpayrollStatusByMonths($month, $year, $staffID, $sessionID, $branchID)
    {
        return $this->options['hrCheckPayrollStatusResult'] ?? false;
    }

    public function fetchstaffpayroll($staffID, $year, $month, $branchID): array
    {
        return $this->options['hrFetchStaffPayrollResult'] ?? [
            'net_amount' => 30000,
            'full_name' => 'John Doe',
            'basic_pay' => 25000,
            'status' => 'due',
        ];
    }

    public function payroll_dedection($branchID, $staffID) { return $this->options['hrPayrollDeductionResult'] ?? 0; }
    public function payroll_allowances($branchID, $staffID) { return $this->options['hrPayrollAllowancesResult'] ?? 0; }
    public function getpayrollid($month, $year, $staffID, $sessionID, $branchID) { return $this->options['hrGetPayrollIdResult'] ?? 55; }
}

final class AttendaceModelStub
{
    private array $options;
    public function __construct(array $options) { $this->options = $options; }
    public function getAttendenceReporforPayroll($staffID, $branchID, $month, $year, $sessionID): array
    {
        return $this->options['attendanceReport'] ?? ['presents' => 20, 'absents' => 1, 'holidays' => 2, 'leaves' => 1];
    }
}

final class AccountModelStub
{
    private array $options;
    public array $vouchers = [];
    public function __construct(array $options) { $this->options = $options; }
    public function get_payment_mode_id_by_name(string $name) { return $this->options['paymentModeId'] ?? 1; }
    public function get_ledger_by_name(string $name, string $type)
    {
        $map = $this->options['ledgerByName'] ?? [];
        $key = $type . ':' . $name;
        return is_array($map) && array_key_exists($key, $map) ? $map[$key] : false;
    }
}

final class AccountingServiceStub
{
    private array $options;
    public array $calls = [];
    public function __construct(array $options) { $this->options = $options; }
    public function createVoucher(array $payload): void
    {
        $this->calls[] = $payload;
        if (!empty($this->options['accountingException'])) {
            throw new Exception((string) $this->options['accountingException']);
        }
    }
}

final class HumanResourceTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once APPPATH . 'helpers/main_helper.php';

        if (in_array('php', stream_get_wrappers(), true)) {
            stream_wrapper_unregister('php');
        }
        stream_wrapper_register('php', PhpInputStream::class);
    }

    public static function tearDownAfterClass(): void
    {
        if (in_array('php', stream_get_wrappers(), true)) {
            stream_wrapper_unregister('php');
        }
        stream_wrapper_restore('php');
    }

    protected function setUp(): void
    {
        parent::setUp();
        $_POST = [];
        PhpInputStream::$content = '';
        unset($GLOBALS['__ci_instance']);
        $this->resetPhpInputStream();
    }

    private function makeController(array $options): HumanResource
    {
        if (!class_exists(HumanResource::class, false)) {
            require APPPATH . 'controllers/api/branchapi/HumanResource.php';
        }

        $controller = new HumanResource();
        $controller->input = new InputStub($options);
        $controller->objOfJwt = new JwtStub($options);
        $controller->CommonModel = new CommonModelStub($options);
        $controller->HumanResourceModel = new HumanResourceModelStub($options);
        $controller->AttendaceModel = new AttendaceModelStub($options);
        $controller->Account_model = new AccountModelStub($options);
        $controller->accountingservice = new AccountingServiceStub($options);

        $GLOBALS['__ci_instance'] = new TestCIInstance($controller->CommonModel, $controller->HumanResourceModel, $controller->AttendaceModel);

        return $controller;
    }

    private function invoke(object $controller, string $method, array $args = []): array
    {
        ob_start();
        $controller->{$method}(...$args);
        $raw = (string) ob_get_clean();
        return [$raw, json_decode($raw, true)];
    }

    private function setPhpInput(array $payload): void
    {
        PhpInputStream::$content = (string) json_encode($payload);
    }

    private function resetPhpInputStream(): void
    {
        if (in_array('php', stream_get_wrappers(), true)) {
            stream_wrapper_unregister('php');
        }
        stream_wrapper_register('php', PhpInputStream::class);
    }

    private function assertSubset($expected, $actual, string $path = '$'): void
    {
        if (is_array($expected)) {
            $this->assertIsArray($actual, $path);
            foreach ($expected as $key => $value) {
                $this->assertArrayHasKey($key, $actual, $path . '.' . (string) $key);
                $this->assertSubset($value, $actual[$key], $path . '.' . (string) $key);
            }
            return;
        }
        $this->assertSame($expected, $actual, $path);
    }

    public function testConstruct(): void
    {
        $controller = $this->makeController(['server' => ['REQUEST_METHOD' => 'GET']]);
        $this->assertInstanceOf(HumanResource::class, $controller);
        $this->assertNotNull($controller->objOfJwt);
    }

    public function testEndpointMatrixCoversAllPublicMethods(): void
    {
        $now = (new DateTime())->format('Y-m-d');
        $oneMonthAgo = (new DateTime('-1 month'))->format('Y-m-d');

        $matrix = [
            ['adddesignation', [], 'POST', ['_POST' => ['title' => 'Teacher']], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonInsertResult' => 1], ['Status' => 'Success']],
            ['adddesignation', [], 'POST', ['_POST' => ['title' => '']], [], ['Status' => 'failed']],
            ['adddesignation', [], 'GET', [], [], ['status' => 400]],
            ['adddesignation', [], 'POST', ['_POST' => ['title' => 'Teacher']], ['jwtExceptionMessage' => 'Invalid token'], ['status' => false]],
            ['adddesignation', [], 'POST', ['_POST' => ['title' => 'Teacher']], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonInsertException' => 'DB error'], ['status' => false]],
            ['adddesignation', [], 'POST', ['_POST' => ['title' => 'Teacher']], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonInsertResult' => false], ['Status' => 'Failed']],

            ['editdesignation', [], 'POST', ['_POST' => ['id' => 1, 'title' => 'T']], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonUpdateResult' => true], ['Status' => 'Success']],
            ['editdesignation', [], 'POST', ['_POST' => ['id' => 1, 'title' => '']], [], ['Status' => 'failed']],
            ['editdesignation', [], 'GET', [], [], ['status' => 400]],
            ['editdesignation', [], 'POST', ['_POST' => ['id' => 1, 'title' => 'T']], ['jwtExceptionMessage' => 'Invalid token'], ['status' => false]],
            ['editdesignation', [], 'POST', ['_POST' => ['id' => 1, 'title' => 'T']], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonUpdateException' => 'DB error'], ['status' => false]],
            ['editdesignation', [], 'POST', ['_POST' => ['id' => 1, 'title' => 'T']], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonUpdateResult' => false], ['Status' => 'Failed']],

            ['designationShowdata', [], 'GET', ['get' => ['id' => 1]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonShowResult' => ['Status' => 'Success', 'data' => ['id' => 1]]], ['Status' => 'Success']],
            ['designationShowdata', [], 'GET', ['get' => ['id' => null]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonShowResult' => false], ['Status' => 'Failed']],
            ['designationShowdata', [], 'POST', [], [], ['status' => 400]],
            ['designationShowdata', [], 'GET', ['get' => ['id' => 1]], ['jwtExceptionMessage' => 'Invalid token'], ['status' => false]],
            ['designationShowdata', [], 'GET', ['get' => ['id' => 1]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonShowException' => 'DB error'], ['status' => false]],
            ['designationShowdata', [], 'GET', ['get' => ['id' => 1]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonShowResult' => false], ['Status' => 'Failed']],

            ['deletedesignation', [1], 'DELETE', [], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonRemoveResult' => true], ['Status' => 'Success']],
            ['deletedesignation', [1], 'DELETE', [], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonRemoveResult' => false], ['Status' => 'Failed']],
            ['deletedesignation', [1], 'GET', [], [], ['status' => 400]],
            ['deletedesignation', [1], 'DELETE', [], ['jwtExceptionMessage' => 'Invalid token'], ['status' => false]],
            ['deletedesignation', [1], 'DELETE', [], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonRemoveException' => 'DB error'], ['status' => false]],
            ['deletedesignation', [1], 'DELETE', [], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonRemoveResult' => false], ['Status' => 'Failed']],

            ['designationDropdown', [], 'GET', [], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonDropdownResult' => [['id' => 1]]], [0 => ['id' => 1]]],
            ['designationDropdown', [], 'GET', [], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonDropdownResult' => false], []],
            ['designationDropdown', [], 'POST', [], [], ['status' => 400]],
            ['designationDropdown', [], 'GET', [], ['jwtExceptionMessage' => 'Invalid token'], ['status' => false]],
            ['designationDropdown', [], 'GET', [], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonDropdownException' => 'DB error'], ['status' => false]],
            ['designationDropdown', [], 'GET', [], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonDropdownResult' => false], []],

            ['designationTable', [], 'GET', ['get' => ['page' => 1, 'per_page' => 10]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonTotalRows' => 1, 'commonFetchTableResult' => [['id' => 1]]], ['Status' => 'Success']],
            ['designationTable', [], 'GET', ['get' => ['page' => 0, 'per_page' => 10]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonTotalRows' => 1], ['Status' => 'Failed', 'msg' => INVALID_PAGE_NUMBER]],
            ['designationTable', [], 'POST', [], [], ['status' => 400]],
            ['designationTable', [], 'GET', ['get' => ['page' => 1, 'per_page' => 10]], ['jwtExceptionMessage' => 'Invalid token'], ['status' => false, 'message' => INVALID_TOKEN]],
            ['designationTable', [], 'GET', ['get' => ['page' => 1, 'per_page' => 10]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonTotalRowsException' => 'DB error'], ['status' => false, 'message' => INVALID_TOKEN]],
            ['designationTable', [], 'GET', ['get' => ['page' => 1, 'per_page' => 10]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonTotalRows' => 0], ['Status' => 'Failed']],

            ['adddepartment', [], 'POST', ['post' => ['title' => 'Science']], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonInsertResult' => 1], ['Status' => 'Success']],
            ['adddepartment', [], 'POST', ['post' => ['title' => '']], [], ['Status' => 'failed']],
            ['adddepartment', [], 'GET', [], [], ['status' => 400]],
            ['adddepartment', [], 'POST', ['post' => ['title' => 'Science']], ['jwtExceptionMessage' => 'Invalid token'], ['status' => false]],
            ['adddepartment', [], 'POST', ['post' => ['title' => 'Science']], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonInsertException' => 'DB error'], ['status' => false]],
            ['adddepartment', [], 'POST', ['post' => ['title' => 'Science']], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonInsertResult' => false], ['Status' => 'Failed']],

            ['departmenttypeTable', [], 'GET', ['get' => ['page' => 1, 'per_page' => 10]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonTotalRows' => 1, 'commonFetchTableResult' => [['id' => 1]]], ['Status' => 'Success']],
            ['departmenttypeTable', [], 'GET', ['get' => ['page' => 0, 'per_page' => 10]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonTotalRows' => 1], ['Status' => 'Failed', 'msg' => INVALID_PAGE_NUMBER]],
            ['departmenttypeTable', [], 'POST', [], [], ['status' => 400]],
            ['departmenttypeTable', [], 'GET', ['get' => ['page' => 1, 'per_page' => 10]], ['jwtExceptionMessage' => 'Invalid token'], ['status' => false, 'message' => INVALID_TOKEN]],
            ['departmenttypeTable', [], 'GET', ['get' => ['page' => 1, 'per_page' => 10]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonFetchTableException' => 'DB error', 'commonTotalRows' => 1], ['status' => false, 'message' => INVALID_TOKEN]],
            ['departmenttypeTable', [], 'GET', ['get' => ['page' => 1, 'per_page' => 10]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonTotalRows' => 0], ['Status' => 'Failed']],

            ['editdepartment', [], 'POST', ['_POST' => ['id' => 1, 'title' => 'X']], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonUpdateResult' => true], ['Status' => 'Success']],
            ['editdepartment', [], 'POST', ['_POST' => ['id' => 1, 'title' => '']], [], ['Status' => 'failed']],
            ['editdepartment', [], 'GET', [], [], ['status' => 400]],
            ['editdepartment', [], 'POST', ['_POST' => ['id' => 1, 'title' => 'X']], ['jwtExceptionMessage' => 'Invalid token'], ['status' => false]],
            ['editdepartment', [], 'POST', ['_POST' => ['id' => 1, 'title' => 'X']], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonUpdateException' => 'DB error'], ['status' => false]],
            ['editdepartment', [], 'POST', ['_POST' => ['id' => 1, 'title' => 'X']], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonUpdateResult' => false], ['Status' => 'Failed']],

            ['deletedepartment', [1], 'DELETE', [], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonRemoveResult' => true], ['Status' => 'Success']],
            ['deletedepartment', [1], 'DELETE', [], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonRemoveResult' => false], ['Status' => 'Failed']],
            ['deletedepartment', [1], 'GET', [], [], ['status' => 400]],
            ['deletedepartment', [1], 'DELETE', [], ['jwtExceptionMessage' => 'Invalid token'], ['status' => false]],
            ['deletedepartment', [1], 'DELETE', [], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonRemoveException' => 'DB error'], ['status' => false]],
            ['deletedepartment', [1], 'DELETE', [], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonRemoveResult' => false], ['Status' => 'Failed']],

            ['departmentDropdown', [], 'GET', [], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonDropdownResult' => [['id' => 1]]], [0 => ['id' => 1]]],
            ['departmentDropdown', [], 'GET', [], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonDropdownResult' => false], []],
            ['departmentDropdown', [], 'POST', [], [], ['status' => 400]],
            ['departmentDropdown', [], 'GET', [], ['jwtExceptionMessage' => 'Invalid token'], ['status' => false]],
            ['departmentDropdown', [], 'GET', [], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonDropdownException' => 'DB error'], ['status' => false]],
            ['departmentDropdown', [], 'GET', [], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonDropdownResult' => false], []],

            ['departmentShowdata', [], 'GET', ['get' => ['id' => 1]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonShowResult' => ['Status' => 'Success']], ['Status' => 'Success']],
            ['departmentShowdata', [], 'GET', ['get' => ['id' => 1]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonShowResult' => false], ['Status' => 'Failed']],
            ['departmentShowdata', [], 'POST', [], [], ['status' => 400]],
            ['departmentShowdata', [], 'GET', ['get' => ['id' => 1]], ['jwtExceptionMessage' => 'Invalid token'], ['status' => false]],
            ['departmentShowdata', [], 'GET', ['get' => ['id' => 1]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonShowException' => 'DB error'], ['status' => false]],
            ['departmentShowdata', [], 'GET', ['get' => ['id' => 1]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonShowResult' => false], ['Status' => 'Failed']],

            ['addleavetype', [], 'POST', ['_POST' => ['title' => 'Sick']], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonInsertResult' => 1], ['Status' => 'Success']],
            ['addleavetype', [], 'POST', ['_POST' => ['title' => '']], [], ['Status' => 'failed']],
            ['addleavetype', [], 'GET', [], [], ['status' => 400]],
            ['addleavetype', [], 'POST', ['_POST' => ['title' => 'Sick']], ['jwtExceptionMessage' => 'Invalid token'], ['status' => false]],
            ['addleavetype', [], 'POST', ['_POST' => ['title' => 'Sick']], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonInsertException' => 'DB error'], ['status' => false]],
            ['addleavetype', [], 'POST', ['_POST' => ['title' => 'Sick']], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonInsertResult' => false], ['Status' => 'Failed']],

            ['editleavetype', [], 'POST', ['_POST' => ['id' => 1, 'title' => 'Casual']], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonUpdateResult' => true], [0 => ['id' => 1]]],
            ['editleavetype', [], 'POST', ['_POST' => ['id' => 1, 'title' => '']], [], ['Status' => 'failed']],
            ['editleavetype', [], 'GET', [], [], ['status' => 400]],
            ['editleavetype', [], 'POST', ['_POST' => ['id' => 1, 'title' => 'Casual']], ['jwtExceptionMessage' => 'Invalid token'], ['status' => false]],
            ['editleavetype', [], 'POST', ['_POST' => ['id' => 1, 'title' => 'Casual']], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonUpdateException' => 'DB error'], ['status' => false]],
            ['editleavetype', [], 'POST', ['_POST' => ['id' => 1, 'title' => 'Casual']], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonUpdateResult' => false], ['Status' => 'Failed']],

            ['LeavetypeTable', [], 'GET', ['get' => ['page' => 1, 'per_page' => 10]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonTotalRows' => 1, 'commonFetchTableResult' => [['id' => 1]]], ['Status' => 'Success']],
            ['LeavetypeTable', [], 'GET', ['get' => ['page' => 0, 'per_page' => 10]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonTotalRows' => 1], ['Status' => 'Failed', 'msg' => INVALID_PAGE_NUMBER]],
            ['LeavetypeTable', [], 'POST', [], [], ['status' => 400]],
            ['LeavetypeTable', [], 'GET', ['get' => ['page' => 1, 'per_page' => 10]], ['jwtExceptionMessage' => 'Invalid token'], ['status' => false, 'message' => INVALID_TOKEN]],
            ['LeavetypeTable', [], 'GET', ['get' => ['page' => 1, 'per_page' => 10]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonTotalRowsException' => 'DB error'], ['status' => false, 'message' => INVALID_TOKEN]],
            ['LeavetypeTable', [], 'GET', ['get' => ['page' => 1, 'per_page' => 10]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonTotalRows' => 0], ['Status' => 'Failed']],

            ['deleteleavetype', [1], 'DELETE', [], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonRemoveResult' => true], ['Status' => 'Success']],
            ['deleteleavetype', [1], 'DELETE', [], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonRemoveResult' => false], ['Status' => 'Failed']],
            ['deleteleavetype', [1], 'GET', [], [], ['status' => 400]],
            ['deleteleavetype', [1], 'DELETE', [], ['jwtExceptionMessage' => 'Invalid token'], ['status' => false]],
            ['deleteleavetype', [1], 'DELETE', [], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonRemoveException' => 'DB error'], ['status' => false]],
            ['deleteleavetype', [1], 'DELETE', [], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonRemoveResult' => false], ['Status' => 'Failed']],

            ['leavetypeShowdata', [], 'GET', ['get' => ['id' => 1]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonShowResult' => ['Status' => 'Success']], ['Status' => 'Success']],
            ['leavetypeShowdata', [], 'GET', ['get' => ['id' => 1]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonShowResult' => false], ['Status' => 'Failed']],
            ['leavetypeShowdata', [], 'POST', [], [], ['status' => 400]],
            ['leavetypeShowdata', [], 'GET', ['get' => ['id' => 1]], ['jwtExceptionMessage' => 'Invalid token'], ['status' => false]],
            ['leavetypeShowdata', [], 'GET', ['get' => ['id' => 1]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonShowException' => 'DB error'], ['status' => false]],
            ['leavetypeShowdata', [], 'GET', ['get' => ['id' => 1]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonShowResult' => false], ['Status' => 'Failed']],

            ['leavetypeDropdown', [], 'GET', [], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonDropdownResult' => [['id' => 1]]], [0 => ['id' => 1]]],
            ['leavetypeDropdown', [], 'GET', [], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonDropdownResult' => false], ['Status' => 'Failed']],
            ['leavetypeDropdown', [], 'POST', [], [], ['status' => 400]],
            ['leavetypeDropdown', [], 'GET', [], ['jwtExceptionMessage' => 'Invalid token'], ['status' => false]],
            ['leavetypeDropdown', [], 'GET', [], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonDropdownException' => 'DB error'], ['status' => false]],
            ['leavetypeDropdown', [], 'GET', [], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonDropdownResult' => false], ['Status' => 'Failed']],

            ['applyLeave', [], 'POST', ['_POST' => ['apply_date' => $now, 'leave_type' => 1, 'to_date' => $now, 'from_date' => $now, 'reason' => '', 'file' => ''], 'post' => ['staffID' => 1]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonInsertSequence' => [1, true]], ['Status' => 'Success']],
            ['applyLeave', [], 'POST', ['_POST' => ['apply_date' => '', 'leave_type' => '', 'to_date' => '', 'from_date' => '']], [], ['Status' => 'failed']],
            ['applyLeave', [], 'GET', [], [], ['status' => 400]],
            ['applyLeave', [], 'POST', ['_POST' => ['apply_date' => $now, 'leave_type' => 1, 'to_date' => $now, 'from_date' => $now, 'reason' => '', 'file' => '']], ['jwtExceptionMessage' => 'Invalid token'], ['status' => false]],
            ['applyLeave', [], 'POST', ['_POST' => ['apply_date' => $now, 'leave_type' => 1, 'to_date' => $now, 'from_date' => $now, 'reason' => '', 'file' => '']], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonInsertException' => 'DB error'], ['status' => false]],
            ['applyLeave', [], 'POST', ['_POST' => ['apply_date' => $now, 'leave_type' => 1, 'to_date' => $now, 'from_date' => $now, 'reason' => '', 'file' => ''], 'post' => ['staffID' => 1]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonInsertSequence' => [false]], ['Status' => 'Failed']],

            ['LeaveTable', [], 'GET', ['get' => ['page' => 1, 'per_page' => 10]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonTotalRows' => 1, 'hrLeaveApplyResult' => [['id' => 1]]], ['Status' => 'Success']],
            ['LeaveTable', [], 'GET', ['get' => ['page' => 0, 'per_page' => 10]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonTotalRows' => 1], ['Status' => 'Failed', 'msg' => INVALID_PAGE_NUMBER]],
            ['LeaveTable', [], 'POST', [], [], ['status' => 400]],
            ['LeaveTable', [], 'GET', ['get' => ['page' => 1, 'per_page' => 10]], ['jwtExceptionMessage' => 'Invalid token'], ['status' => false, 'message' => INVALID_TOKEN]],
            ['LeaveTable', [], 'GET', ['get' => ['page' => 1, 'per_page' => 10]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'hrLeaveApplyException' => 'DB error', 'commonTotalRows' => 1], ['status' => false, 'message' => INVALID_TOKEN]],
            ['LeaveTable', [], 'GET', ['get' => ['page' => 1, 'per_page' => 10]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonTotalRows' => 0], ['Status' => 'Failed']],

            ['leaverequestTable', [], 'GET', ['get' => ['page' => 1, 'per_page' => 10]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonTotalRows' => 1, 'hrLeaveRequestResult' => [['id' => 1]]], ['Status' => 'Success']],
            ['leaverequestTable', [], 'GET', ['get' => ['page' => 0, 'per_page' => 10]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonTotalRows' => 1], ['Status' => 'Failed', 'msg' => INVALID_PAGE_NUMBER]],
            ['leaverequestTable', [], 'POST', [], [], ['status' => 400]],
            ['leaverequestTable', [], 'GET', ['get' => ['page' => 1, 'per_page' => 10]], ['jwtExceptionMessage' => 'Invalid token'], ['status' => false, 'message' => INVALID_TOKEN]],
            ['leaverequestTable', [], 'GET', ['get' => ['page' => 1, 'per_page' => 10]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'hrLeaveRequestException' => 'DB error', 'commonTotalRows' => 1], ['status' => false, 'message' => INVALID_TOKEN]],
            ['leaverequestTable', [], 'GET', ['get' => ['page' => 1, 'per_page' => 10]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonTotalRows' => 0], ['Status' => 'Failed']],

            ['approveleaveRequest', [], 'POST', ['post' => ['id' => 1, 'status' => 'approved']], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonUpdateResult' => true], ['Status' => 'Success']],
            ['approveleaveRequest', [], 'POST', ['post' => ['id' => null, 'status' => '']], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonUpdateResult' => false], ['Status' => 'Failed']],
            ['approveleaveRequest', [], 'GET', [], [], ['status' => 400]],
            ['approveleaveRequest', [], 'POST', ['post' => ['id' => 1, 'status' => 'approved']], ['jwtExceptionMessage' => 'Invalid token'], ['status' => false]],
            ['approveleaveRequest', [], 'POST', ['post' => ['id' => 1, 'status' => 'approved']], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonUpdateException' => 'DB error'], ['status' => false]],
            ['approveleaveRequest', [], 'POST', ['post' => ['id' => 1, 'status' => 'approved']], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonUpdateResult' => false], ['Status' => 'Failed']],

            ['getpayrolebyRole', [], 'GET', ['get' => ['role' => 'teacher', 'year' => '2026', 'month' => '01', 'session' => 1]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'hrPayrollListResult' => [['id' => 1]], 'hrCheckPayrollStatusResult' => true], [0 => ['status' => 'paid']]],
            ['getpayrolebyRole', [], 'GET', ['get' => ['role' => '', 'year' => '', 'month' => '', 'session' => '']], ['jwtData' => ['role' => 'school', 'ID' => 12], 'hrPayrollListResult' => []], []],
            ['getpayrolebyRole', [], 'POST', [], [], ['status' => 400]],
            ['getpayrolebyRole', [], 'GET', [], ['jwtExceptionMessage' => 'Invalid token'], ['status' => false]],
            ['getpayrolebyRole', [], 'GET', [], ['jwtData' => ['role' => 'school', 'ID' => 12], 'hrPayrollListException' => 'DB error'], ['status' => false]],
            ['getpayrolebyRole', [], 'GET', ['get' => ['role' => 'teacher', 'year' => '2026', 'month' => '01', 'session' => 1]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'hrPayrollListResult' => []], []],

            ['getpayrollbyID', [], 'GET', ['get' => ['staff_id' => 1, 'year' => '2026', 'month' => '01', 'session_id' => 1]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'hrPayrollDetailsResult' => [['id' => 1]]], [0 => ['id' => 1]]],
            ['getpayrollbyID', [], 'GET', ['get' => ['staff_id' => null, 'year' => '', 'month' => '', 'session_id' => '']], ['jwtData' => ['role' => 'school', 'ID' => 12], 'hrPayrollDetailsResult' => false], ['Status' => 'Failed']],
            ['getpayrollbyID', [], 'POST', [], [], ['status' => 400]],
            ['getpayrollbyID', [], 'GET', ['get' => ['staff_id' => 1, 'year' => '2026', 'month' => '01', 'session_id' => 1]], ['jwtExceptionMessage' => 'Invalid token'], ['status' => false]],
            ['getpayrollbyID', [], 'GET', ['get' => ['staff_id' => 1, 'year' => '2026', 'month' => '01', 'session_id' => 1]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'hrPayrollDetailsException' => 'DB error'], ['status' => false]],
            ['getpayrollbyID', [], 'GET', ['get' => ['staff_id' => 1, 'year' => '2026', 'month' => '01', 'session_id' => 1]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'hrPayrollDetailsResult' => false], ['Status' => 'Failed']],

            ['monthlyPayRolereport', [], 'GET', ['get' => ['role' => 'teacher', 'year' => '2026', 'month' => '01']], ['jwtData' => ['role' => 'school', 'ID' => 12], 'hrMonthlyPayrollResult' => ['total' => 1]], ['Status' => 'Success']],
            ['monthlyPayRolereport', [], 'GET', ['get' => ['role' => '', 'year' => '', 'month' => '']], ['jwtData' => ['role' => 'school', 'ID' => 12], 'hrMonthlyPayrollResult' => false], ['Status' => 'Failed']],
            ['monthlyPayRolereport', [], 'POST', [], [], ['status' => 400]],
            ['monthlyPayRolereport', [], 'GET', [], ['jwtExceptionMessage' => 'Invalid token'], ['status' => false]],
            ['monthlyPayRolereport', [], 'GET', [], ['jwtData' => ['role' => 'school', 'ID' => 12], 'hrMonthlyPayrollException' => 'DB error'], ['status' => false]],
            ['monthlyPayRolereport', [], 'GET', ['get' => ['role' => 'teacher', 'year' => '2026', 'month' => '01']], ['jwtData' => ['role' => 'school', 'ID' => 12], 'hrMonthlyPayrollResult' => false], ['Status' => 'Failed']],

            ['getStaffPayroleByStaffID', [], 'GET', ['get' => ['staff_id' => 1, 'session_id' => 1]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonFetchAllByTable' => ['academy_years' => [['start_date' => $oneMonthAgo]], 'staff' => [['date_of_joining' => $oneMonthAgo]]]], [0 => ['id' => 1]]],
            ['getStaffPayroleByStaffID', [], 'GET', ['get' => ['staff_id' => 1, 'session_id' => 1]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonFetchAllByTable' => ['academy_years' => [['start_date' => $oneMonthAgo]], 'staff' => []]], ['Status' => 'Failed']],
            ['getStaffPayroleByStaffID', [], 'POST', [], [], ['status' => 400]],
            ['getStaffPayroleByStaffID', [], 'GET', ['get' => ['staff_id' => 1, 'session_id' => 1]], ['jwtExceptionMessage' => 'Invalid token'], ['status' => false]],
            ['getStaffPayroleByStaffID', [], 'GET', ['get' => ['staff_id' => 1, 'session_id' => 1]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonFetchAllException' => 'DB error'], ['status' => false]],
            ['getStaffPayroleByStaffID', [], 'GET', ['get' => ['staff_id' => 1, 'session_id' => 1]], ['jwtData' => ['role' => 'school', 'ID' => 12], 'commonFetchAllByTable' => ['academy_years' => [['start_date' => $oneMonthAgo]], 'staff' => []]], ['Status' => 'Failed']],

        ];

        foreach ($matrix as $case) {
            [$method, $args, $httpMethod, $inputOverrides, $options, $expectedSubset] = $case;

            $_POST = $inputOverrides['_POST'] ?? [];
            $options['server']['REQUEST_METHOD'] = $httpMethod;
            if (!empty($inputOverrides['get'])) {
                $options['get'] = $inputOverrides['get'];
            }
            if (!empty($inputOverrides['post'])) {
                $options['post'] = $inputOverrides['post'];
            }
            $options['headers'] = $options['headers'] ?? ['Authorization' => 'Bearer token'];
            if (!empty($inputOverrides['phpInput'])) {
                $this->resetPhpInputStream();
                $this->setPhpInput($inputOverrides['phpInput']);
            } else {
                PhpInputStream::$content = '';
            }

            $controller = $this->makeController($options);
            [, $decoded] = $this->invoke($controller, $method, $args);
            $this->assertSubset($expectedSubset, $decoded, $method . '.' . $httpMethod);
        }
    }

    public function testCreateStaffPayrollAccountingVoucherBranches(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'ledgerByName' => [
                'asset:Main Bank Account' => ['id' => 11],
                'expense:Staff Salary Expense' => ['id' => 12],
            ],
        ]);

        $ref = new ReflectionClass($controller);
        $method = $ref->getMethod('createStaffPayrollAccountingVoucher');
        $method->setAccessible(true);

        $result = $method->invoke($controller, 12, 1, '2026-01-01', ['payment_type' => 'Cash'], 0.0);
        $this->assertFalse($result);

        $result = $method->invoke($controller, 12, 1, '2026-01-01', ['payment_type' => 'Cash', 'full_name' => 'John', 'month' => 'Jan', 'year' => '2026'], 100.0);
        $this->assertTrue($result);
        $this->assertNotEmpty($controller->accountingservice->calls);
        $this->assertSame('Payment', $controller->accountingservice->calls[0]['voucher_type']);

        $controller2 = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'ledgerByName' => [
                'asset:Cash Account' => ['id' => 10],
                'expense:Staff Salary Expense' => ['id' => 12],
            ],
            'accountingException' => 'Accounting down',
        ]);

        $ref2 = new ReflectionClass($controller2);
        $method2 = $ref2->getMethod('createStaffPayrollAccountingVoucher');
        $method2->setAccessible(true);
        $result = $method2->invoke($controller2, 12, 1, '2026-01-01', ['payment_type' => 'Bank'], 100.0);
        $this->assertTrue($result);
    }

    public function testGeneratePayslipSuccessResponseShape(): void
    {
        $this->setPhpInput([
            'arg' => [
                'id' => 1,
                'Total_Payable_Amount' => 100,
                'year' => '2026',
                'month' => 'January',
                'net_amount' => 200,
                'basic_salary' => 150,
                'payment_type' => 'Cash',
                'notes' => '',
                'full_name' => 'John',
            ],
        ]);

        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'hrAddToPayslipResult' => true,
            'hrExpenseHeadResult' => 1,
            'commonFetchAllByTable' => ['settings' => [['trans_id_prefix' => 'TX']]],
        ]);

        [$raw, $decoded] = $this->invoke($controller, 'generatePayslip');

        $this->assertIsArray($decoded, $raw);
        $this->assertArrayHasKey('Status', $decoded, $raw);
        $this->assertSame('Success', $decoded['Status'], $raw);
    }

    public function testGeneratePayslipValidationFailure(): void
    {
        $this->setPhpInput(['arg' => ['id' => '', 'Total_Payable_Amount' => '', 'year' => '', 'month' => '']]);

        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
        ]);

        [, $decoded] = $this->invoke($controller, 'generatePayslip');
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(PLEASE_TRY_AGAIN, $decoded['msg']);
    }

    public function testGeneratePayslipInvalidMethod(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        [, $decoded] = $this->invoke($controller, 'generatePayslip');
        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], $decoded);
    }

    public function testGeneratePayslipUnauthorized(): void
    {
        $this->setPhpInput(['arg' => ['id' => 1, 'Total_Payable_Amount' => 100, 'year' => '2026', 'month' => 'January']]);

        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        [, $decoded] = $this->invoke($controller, 'generatePayslip');
        $this->assertSame(false, $decoded['status']);
        $this->assertSame('Invalid token', $decoded['message']);
    }

    public function testGeneratePayslipDatabaseException(): void
    {
        $this->setPhpInput([
            'arg' => [
                'id' => 1,
                'Total_Payable_Amount' => 100,
                'year' => '2026',
                'month' => 'January',
                'net_amount' => 200,
                'basic_salary' => 150,
                'payment_type' => 'Cash',
                'notes' => '',
                'full_name' => 'John',
            ],
        ]);

        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'hrAddToPayslipException' => 'DB error',
            'commonFetchAllByTable' => ['settings' => [['trans_id_prefix' => 'TX']]],
        ]);

        [, $decoded] = $this->invoke($controller, 'generatePayslip');
        $this->assertSame(false, $decoded['status']);
        $this->assertSame('DB error', $decoded['message']);
    }

    public function testGeneratePayslipEmptyData(): void
    {
        $this->setPhpInput([
            'arg' => [
                'id' => 1,
                'Total_Payable_Amount' => 100,
                'year' => '2026',
                'month' => 'January',
                'net_amount' => 200,
                'basic_salary' => 150,
                'payment_type' => 'Cash',
                'notes' => '',
                'full_name' => 'John',
            ],
        ]);

        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'hrAddToPayslipResult' => false,
            'commonFetchAllByTable' => ['settings' => [['trans_id_prefix' => 'TX']]],
        ]);

        [, $decoded] = $this->invoke($controller, 'generatePayslip');
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(PLEASE_TRY_AGAIN, $decoded['msg']);
    }

    public function testPayslipSuccess(): void
    {
        $this->setPhpInput(['payslipId' => 1]);

        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'hrPayslipResult' => [['id' => 1]],
            'commonFetchAllByTable' => [
                'fee_receipt_info' => [['x' => 1]],
                'staff_payroll_breakup' => [['amount' => 1]],
            ],
        ]);

        [, $decoded] = $this->invoke($controller, 'payslip');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertIsArray($decoded['receipt_info']);
        $this->assertSame(1, $decoded['data'][0]['id']);
        $this->assertArrayHasKey('allowances', $decoded['data'][0]);
        $this->assertArrayHasKey('Dedection', $decoded['data'][0]);
    }

    public function testPayslipValidationFailure(): void
    {
        $this->setPhpInput(['payslipId' => null]);

        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'hrPayslipResult' => false,
            'commonFetchAllByTable' => [
                'fee_receipt_info' => [['x' => 1]],
            ],
        ]);

        [, $decoded] = $this->invoke($controller, 'payslip');
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testPayslipInvalidMethod(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        [, $decoded] = $this->invoke($controller, 'payslip');
        $this->assertSame(['status' => 400, 'message' => BAD_REQUEST], $decoded);
    }

    public function testPayslipUnauthorized(): void
    {
        $this->setPhpInput(['payslipId' => 1]);

        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtExceptionMessage' => 'Invalid token',
        ]);

        [, $decoded] = $this->invoke($controller, 'payslip');
        $this->assertSame(false, $decoded['status']);
        $this->assertSame('Invalid token', $decoded['message']);
    }

    public function testPayslipDatabaseException(): void
    {
        $this->setPhpInput(['payslipId' => 1]);

        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'hrPayslipException' => 'DB error',
        ]);

        [, $decoded] = $this->invoke($controller, 'payslip');
        $this->assertSame(false, $decoded['status']);
        $this->assertSame('DB error', $decoded['message']);
    }

    public function testPayslipEmptyData(): void
    {
        $this->setPhpInput(['payslipId' => 1]);

        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 12],
            'hrPayslipResult' => false,
            'commonFetchAllByTable' => [
                'fee_receipt_info' => [],
            ],
        ]);

        [, $decoded] = $this->invoke($controller, 'payslip');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertFalse($decoded['data']);
    }
}
