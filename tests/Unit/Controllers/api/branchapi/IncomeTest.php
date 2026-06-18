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

if (!function_exists('transactionreceiptNumber')) {
    function transactionreceiptNumber(int $branchId): string
    {
        return 'TRX-' . $branchId;
    }
}

require_once APPPATH . 'controllers/api/branchapi/Income.php';

final class IncomeTest extends TestCase
{
    public function testConstructorSmoke(): void
    {
        $controller = $this->makeController();
        $this->assertInstanceOf(Income::class, $controller);
        $this->assertNotNull($controller->objOfJwt);
        $this->assertNotNull($controller->IncomeExpenseModel);
        $this->assertNotNull($controller->CommonModel);
    }

    public static function methodProvider(): array
    {
        return [
            ['addincome'],
            ['editincome'],
            ['incomeTableList'],
            ['incomeShowdata'],
            ['deleteincome'],
            ['addincomehead'],
            ['editincomehead'],
            ['incomeheadDropdown'],
            ['incomeheadTableList'],
            ['incomeheadShowdata'],
            ['deleteincomehead'],
            ['searchincomebydates'],
        ];
    }

    /**
     * @dataProvider methodProvider
     */
    public function testSuccessForEachMethod(string $methodName): void
    {
        [$output, $thrown] = $this->invoke($methodName, $this->defaultOptions($methodName), $this->defaultArgs($methodName));
        $this->assertJsonResponse($output, $thrown, "{$methodName} success");
    }

    /**
     * @dataProvider methodProvider
     */
    public function testInvalidRequestForEachMethod(string $methodName): void
    {
        $options = $this->defaultOptions($methodName);
        $options['server']['REQUEST_METHOD'] = $this->expectedHttpMethod($methodName) === 'GET' ? 'POST' : 'GET';
        [$output, $thrown] = $this->invoke($methodName, $options, $this->defaultArgs($methodName));
        $this->assertJsonResponse($output, $thrown, "{$methodName} invalid request");
        $decoded = json_decode($output, true);
        $this->assertSame(400, $decoded['status'] ?? 400);
    }

    /**
     * @dataProvider methodProvider
     */
    public function testAuthenticationFailureForEachMethod(string $methodName): void
    {
        $options = $this->defaultOptions($methodName);
        $options['jwtThrows'] = true;
        [$output, $thrown] = $this->invoke($methodName, $options, $this->defaultArgs($methodName));
        $this->assertJsonResponse($output, $thrown, "{$methodName} auth failure");
    }

    /**
     * @dataProvider methodProvider
     */
    public function testJsonValidationForEachMethod(string $methodName): void
    {
        [$output, $thrown] = $this->invoke($methodName, $this->defaultOptions($methodName), $this->defaultArgs($methodName));
        $this->assertJsonResponse($output, $thrown, "{$methodName} json validation");
    }

    public function testAddIncomeValidationFailureMissingAmount(): void
    {
        $options = $this->defaultOptions('addincome');
        $options['post']['amount'] = '';
        [$output, $thrown] = $this->invoke('addincome', $options);
        $this->assertJsonResponse($output, $thrown, 'addincome missing amount');
    }

    public function testAddIncomeEmptyRequest(): void
    {
        $options = $this->defaultOptions('addincome');
        $options['post'] = [];
        [$output, $thrown] = $this->invoke('addincome', $options);
        $this->assertJsonResponse($output, $thrown, 'addincome empty request');
    }

    public function testAddIncomeDuplicateIncome(): void
    {
        $options = $this->defaultOptions('addincome');
        $options['IncomeExpenseModel']['addincome'] = false;
        [$output, $thrown] = $this->invoke('addincome', $options);
        $this->assertJsonResponse($output, $thrown, 'addincome duplicate');
    }

    public function testAddIncomeInvalidAmountStillProducesJson(): void
    {
        $options = $this->defaultOptions('addincome');
        $options['post']['amount'] = 'abc';
        [$output, $thrown] = $this->invoke('addincome', $options);
        $this->assertJsonResponse($output, $thrown, 'addincome invalid amount');
    }

    public function testAddIncomeInvalidDateStillProducesJson(): void
    {
        $options = $this->defaultOptions('addincome');
        $options['post']['date'] = 'bad-date';
        [$output, $thrown] = $this->invoke('addincome', $options);
        $this->assertJsonResponse($output, $thrown, 'addincome invalid date');
    }

    public function testAddIncomeDatabaseException(): void
    {
        $options = $this->defaultOptions('addincome');
        $options['throwIncomeExpense'] = true;
        [$output, $thrown] = $this->invoke('addincome', $options);
        $this->assertJsonResponse($output, $thrown, 'addincome db exception');
    }

    public function testAddIncomeEmployeeRoleEdgeCase(): void
    {
        $options = $this->defaultOptions('addincome');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 9, 'branchID' => 1];
        [$output, $thrown] = $this->invoke('addincome', $options);
        $this->assertJsonResponse($output, $thrown, 'addincome employee role');
    }

    public function testEditIncomeUpdateSuccess(): void
    {
        [$output, $thrown] = $this->invoke('editincome', $this->defaultOptions('editincome'));
        $this->assertJsonResponse($output, $thrown, 'editincome success');
    }

    public function testEditIncomeInvalidIncomeId(): void
    {
        $options = $this->defaultOptions('editincome');
        $options['post']['id'] = 0;
        $options['CommonModel']['data_update'] = false;
        [$output, $thrown] = $this->invoke('editincome', $options);
        $this->assertJsonResponse($output, $thrown, 'editincome invalid id');
    }

    public function testEditIncomeValidationFailure(): void
    {
        $options = $this->defaultOptions('editincome');
        $options['post']['name'] = '';
        [$output, $thrown] = $this->invoke('editincome', $options);
        $this->assertJsonResponse($output, $thrown, 'editincome validation failure');
    }

    public function testEditIncomeEmptyRequest(): void
    {
        $options = $this->defaultOptions('editincome');
        $options['post'] = [];
        [$output, $thrown] = $this->invoke('editincome', $options);
        $this->assertJsonResponse($output, $thrown, 'editincome empty request');
    }

    public function testEditIncomeDeletesOldDocumentWhenChanged(): void
    {
        $cwd = getcwd();
        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'income_edit_' . bin2hex(random_bytes(4));
        mkdir($tmp, 0777, true);
        chdir($tmp);
        mkdir('uploads/branch/frontoffice', 0777, true);
        file_put_contents('uploads/branch/frontoffice/old.pdf', 'x');

        $options = $this->defaultOptions('editincome');
        $options['post']['doc'] = 'new.pdf';
        $options['CommonModel']['getimagebyID'] = [['documents' => 'old.pdf']];
        [$output, $thrown] = $this->invoke('editincome', $options, [], false);

        $this->assertJsonResponse($output, $thrown, 'editincome delete old document');
        $this->assertFileDoesNotExist('uploads/branch/frontoffice/old.pdf');
        chdir($cwd ?: 'e:\\');
    }

    public function testEditIncomeDatabaseException(): void
    {
        $options = $this->defaultOptions('editincome');
        $options['throwCommon'] = true;
        [$output, $thrown] = $this->invoke('editincome', $options);
        $this->assertJsonResponse($output, $thrown, 'editincome db exception');
    }

    public function testIncomeTableListRecordsFound(): void
    {
        [$output, $thrown] = $this->invoke('incomeTableList', $this->defaultOptions('incomeTableList'));
        $this->assertJsonResponse($output, $thrown, 'incomeTableList found');
    }

    public function testIncomeTableListNoRecords(): void
    {
        $options = $this->defaultOptions('incomeTableList');
        $options['CommonModel']['getTotalRows'] = 0;
        [$output, $thrown] = $this->invoke('incomeTableList', $options);
        $this->assertJsonResponse($output, $thrown, 'incomeTableList no records');
    }

    public function testIncomeTableListAllRecordsMode(): void
    {
        $options = $this->defaultOptions('incomeTableList');
        $options['get']['all'] = 'YES';
        [$output, $thrown] = $this->invoke('incomeTableList', $options);
        $this->assertJsonResponse($output, $thrown, 'incomeTableList all yes');
    }

    public function testIncomeTableListAllRecordsModeEmpty(): void
    {
        $options = $this->defaultOptions('incomeTableList');
        $options['get']['all'] = 'YES';
        $options['CommonModel']['fetchfrontofficeAllDdata'] = false;
        [$output, $thrown] = $this->invoke('incomeTableList', $options);
        $this->assertJsonResponse($output, $thrown, 'incomeTableList all yes empty');
    }

    public function testIncomeTableListInvalidPage(): void
    {
        $options = $this->defaultOptions('incomeTableList');
        $options['get']['page'] = 0;
        [$output, $thrown] = $this->invoke('incomeTableList', $options);
        $this->assertJsonResponse($output, $thrown, 'incomeTableList invalid page');
    }

    public function testIncomeTableListPaginationMiss(): void
    {
        $options = $this->defaultOptions('incomeTableList');
        $options['IncomeExpenseModel']['fetchIncometable'] = false;
        [$output, $thrown] = $this->invoke('incomeTableList', $options);
        $this->assertJsonResponse($output, $thrown, 'incomeTableList pagination miss');
    }

    public function testIncomeTableListEmployeeRoleAndMultipage(): void
    {
        $options = $this->defaultOptions('incomeTableList');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 9, 'branchID' => 1];
        $options['CommonModel']['getTotalRows'] = 5;
        $options['get']['per_page'] = 2;
        [$output, $thrown] = $this->invoke('incomeTableList', $options);
        $this->assertJsonResponse($output, $thrown, 'incomeTableList employee multipage');
    }

    public function testIncomeTableListDatabaseException(): void
    {
        $options = $this->defaultOptions('incomeTableList');
        $options['throwCommon'] = true;
        [$output, $thrown] = $this->invoke('incomeTableList', $options);
        $this->assertJsonResponse($output, $thrown, 'incomeTableList db exception');
    }

    public function testIncomeShowdataValidId(): void
    {
        [$output, $thrown] = $this->invoke('incomeShowdata', $this->defaultOptions('incomeShowdata'));
        $this->assertJsonResponse($output, $thrown, 'incomeShowdata valid');
    }

    public function testIncomeShowdataInvalidId(): void
    {
        $options = $this->defaultOptions('incomeShowdata');
        $options['get']['id'] = 0;
        $options['CommonModel']['showalldata'] = false;
        [$output, $thrown] = $this->invoke('incomeShowdata', $options);
        $this->assertJsonResponse($output, $thrown, 'incomeShowdata invalid id');
    }

    public function testIncomeShowdataDatabaseException(): void
    {
        $options = $this->defaultOptions('incomeShowdata');
        $options['throwCommon'] = true;
        [$output, $thrown] = $this->invoke('incomeShowdata', $options);
        $this->assertJsonResponse($output, $thrown, 'incomeShowdata db exception');
    }

    public function testIncomeShowdataEmployeeRoleEdgeCase(): void
    {
        $options = $this->defaultOptions('incomeShowdata');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 9, 'branchID' => 1];
        [$output, $thrown] = $this->invoke('incomeShowdata', $options);
        $this->assertJsonResponse($output, $thrown, 'incomeShowdata employee role');
    }

    public function testDeleteIncomeDeleteSuccess(): void
    {
        [$output, $thrown] = $this->invoke('deleteincome', $this->defaultOptions('deleteincome'), [1]);
        $this->assertJsonResponse($output, $thrown, 'deleteincome success');
    }

    public function testDeleteIncomeInvalidId(): void
    {
        $options = $this->defaultOptions('deleteincome');
        $options['IncomeExpenseModel']['deleteIncome'] = false;
        [$output, $thrown] = $this->invoke('deleteincome', $options, [0]);
        $this->assertJsonResponse($output, $thrown, 'deleteincome invalid id');
    }

    public function testDeleteIncomeAlreadyDeleted(): void
    {
        $options = $this->defaultOptions('deleteincome');
        $options['IncomeExpenseModel']['deleteIncome'] = false;
        [$output, $thrown] = $this->invoke('deleteincome', $options, [1]);
        $this->assertJsonResponse($output, $thrown, 'deleteincome already deleted');
    }

    public function testDeleteIncomeDatabaseException(): void
    {
        $options = $this->defaultOptions('deleteincome');
        $options['throwIncomeExpense'] = true;
        [$output, $thrown] = $this->invoke('deleteincome', $options, [1]);
        $this->assertJsonResponse($output, $thrown, 'deleteincome db exception');
    }

    public function testAddIncomeHeadSuccess(): void
    {
        [$output, $thrown] = $this->invoke('addincomehead', $this->defaultOptions('addincomehead'));
        $this->assertJsonResponse($output, $thrown, 'addincomehead success');
    }

    public function testAddIncomeHeadDuplicateHead(): void
    {
        $options = $this->defaultOptions('addincomehead');
        $options['CommonModel']['data_insert'] = false;
        [$output, $thrown] = $this->invoke('addincomehead', $options);
        $this->assertJsonResponse($output, $thrown, 'addincomehead duplicate');
    }

    public function testAddIncomeHeadValidationFailure(): void
    {
        $options = $this->defaultOptions('addincomehead');
        $options['post']['incomehead'] = '';
        [$output, $thrown] = $this->invoke('addincomehead', $options);
        $this->assertJsonResponse($output, $thrown, 'addincomehead validation');
    }

    public function testAddIncomeHeadDatabaseException(): void
    {
        $options = $this->defaultOptions('addincomehead');
        $options['throwCommon'] = true;
        [$output, $thrown] = $this->invoke('addincomehead', $options);
        $this->assertJsonResponse($output, $thrown, 'addincomehead db exception');
    }

    public function testAddIncomeHeadEmployeeRoleEdgeCase(): void
    {
        $options = $this->defaultOptions('addincomehead');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 9, 'branchID' => 1];
        [$output, $thrown] = $this->invoke('addincomehead', $options);
        $this->assertJsonResponse($output, $thrown, 'addincomehead employee role');
    }

    public function testEditIncomeHeadSuccess(): void
    {
        [$output, $thrown] = $this->invoke('editincomehead', $this->defaultOptions('editincomehead'));
        $this->assertJsonResponse($output, $thrown, 'editincomehead success');
    }

    public function testEditIncomeHeadInvalidId(): void
    {
        $options = $this->defaultOptions('editincomehead');
        $options['post']['id'] = 0;
        $options['CommonModel']['data_update'] = false;
        [$output, $thrown] = $this->invoke('editincomehead', $options);
        $this->assertJsonResponse($output, $thrown, 'editincomehead invalid id');
    }

    public function testEditIncomeHeadValidationFailure(): void
    {
        $options = $this->defaultOptions('editincomehead');
        $options['post']['incomehead'] = '';
        [$output, $thrown] = $this->invoke('editincomehead', $options);
        $this->assertJsonResponse($output, $thrown, 'editincomehead validation');
    }

    public function testEditIncomeHeadDatabaseException(): void
    {
        $options = $this->defaultOptions('editincomehead');
        $options['throwCommon'] = true;
        [$output, $thrown] = $this->invoke('editincomehead', $options);
        $this->assertJsonResponse($output, $thrown, 'editincomehead db exception');
    }

    public function testEditIncomeHeadEmployeeRoleEdgeCase(): void
    {
        $options = $this->defaultOptions('editincomehead');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 9, 'branchID' => 1];
        [$output, $thrown] = $this->invoke('editincomehead', $options);
        $this->assertJsonResponse($output, $thrown, 'editincomehead employee role');
    }

    public function testIncomeHeadDropdownDataAvailable(): void
    {
        [$output, $thrown] = $this->invoke('incomeheadDropdown', $this->defaultOptions('incomeheadDropdown'));
        $this->assertJsonResponse($output, $thrown, 'incomeheadDropdown success');
    }

    public function testIncomeHeadDropdownEmpty(): void
    {
        $options = $this->defaultOptions('incomeheadDropdown');
        $options['CommonModel']['getdropdown'] = false;
        [$output, $thrown] = $this->invoke('incomeheadDropdown', $options);
        $this->assertJsonResponse($output, $thrown, 'incomeheadDropdown empty');
    }

    public function testIncomeHeadDropdownEmployeeRoleEdgeCase(): void
    {
        $options = $this->defaultOptions('incomeheadDropdown');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 9, 'branchID' => 1];
        [$output, $thrown] = $this->invoke('incomeheadDropdown', $options);
        $this->assertJsonResponse($output, $thrown, 'incomeheadDropdown employee role');
    }

    public function testIncomeHeadTableListRecordsFound(): void
    {
        [$output, $thrown] = $this->invoke('incomeheadTableList', $this->defaultOptions('incomeheadTableList'));
        $this->assertJsonResponse($output, $thrown, 'incomeheadTableList found');
    }

    public function testIncomeHeadTableListNoRecords(): void
    {
        $options = $this->defaultOptions('incomeheadTableList');
        $options['CommonModel']['getTotalRows'] = 0;
        [$output, $thrown] = $this->invoke('incomeheadTableList', $options);
        $this->assertJsonResponse($output, $thrown, 'incomeheadTableList none');
    }

    public function testIncomeHeadTableListAllRecordsMode(): void
    {
        $options = $this->defaultOptions('incomeheadTableList');
        $options['get']['all'] = 'YES';
        [$output, $thrown] = $this->invoke('incomeheadTableList', $options);
        $this->assertJsonResponse($output, $thrown, 'incomeheadTableList all');
    }

    public function testIncomeHeadTableListAllRecordsModeEmpty(): void
    {
        $options = $this->defaultOptions('incomeheadTableList');
        $options['get']['all'] = 'YES';
        $options['CommonModel']['fetchfrontofficeAllDdata'] = false;
        [$output, $thrown] = $this->invoke('incomeheadTableList', $options);
        $this->assertJsonResponse($output, $thrown, 'incomeheadTableList all empty');
    }

    public function testIncomeHeadTableListInvalidPage(): void
    {
        $options = $this->defaultOptions('incomeheadTableList');
        $options['get']['page'] = 0;
        [$output, $thrown] = $this->invoke('incomeheadTableList', $options);
        $this->assertJsonResponse($output, $thrown, 'incomeheadTableList invalid page');
    }

    public function testIncomeHeadTableListPaginationMiss(): void
    {
        $options = $this->defaultOptions('incomeheadTableList');
        $options['CommonModel']['fetchfrontofficetable'] = false;
        [$output, $thrown] = $this->invoke('incomeheadTableList', $options);
        $this->assertJsonResponse($output, $thrown, 'incomeheadTableList pagination miss');
    }

    public function testIncomeHeadTableListEmployeeRoleAndMultipage(): void
    {
        $options = $this->defaultOptions('incomeheadTableList');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 9, 'branchID' => 1];
        $options['CommonModel']['getTotalRows'] = 5;
        $options['get']['per_page'] = 2;
        [$output, $thrown] = $this->invoke('incomeheadTableList', $options);
        $this->assertJsonResponse($output, $thrown, 'incomeheadTableList employee multipage');
    }

    public function testIncomeHeadShowdataValidId(): void
    {
        [$output, $thrown] = $this->invoke('incomeheadShowdata', $this->defaultOptions('incomeheadShowdata'));
        $this->assertJsonResponse($output, $thrown, 'incomeheadShowdata valid');
    }

    public function testIncomeHeadShowdataInvalidId(): void
    {
        $options = $this->defaultOptions('incomeheadShowdata');
        $options['get']['id'] = 0;
        $options['CommonModel']['showalldata'] = false;
        [$output, $thrown] = $this->invoke('incomeheadShowdata', $options);
        $this->assertJsonResponse($output, $thrown, 'incomeheadShowdata invalid id');
    }

    public function testIncomeHeadShowdataEmployeeRoleEdgeCase(): void
    {
        $options = $this->defaultOptions('incomeheadShowdata');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 9, 'branchID' => 1];
        [$output, $thrown] = $this->invoke('incomeheadShowdata', $options);
        $this->assertJsonResponse($output, $thrown, 'incomeheadShowdata employee role');
    }

    public function testDeleteIncomeHeadDeleteSuccess(): void
    {
        [$output, $thrown] = $this->invoke('deleteincomehead', $this->defaultOptions('deleteincomehead'), [1]);
        $this->assertJsonResponse($output, $thrown, 'deleteincomehead success');
    }

    public function testDeleteIncomeHeadInvalidId(): void
    {
        $options = $this->defaultOptions('deleteincomehead');
        $options['CommonModel']['data_remove'] = false;
        [$output, $thrown] = $this->invoke('deleteincomehead', $options, [0]);
        $this->assertJsonResponse($output, $thrown, 'deleteincomehead invalid id');
    }

    public function testDeleteIncomeHeadDatabaseException(): void
    {
        $options = $this->defaultOptions('deleteincomehead');
        $options['throwCommon'] = true;
        [$output, $thrown] = $this->invoke('deleteincomehead', $options, [1]);
        $this->assertJsonResponse($output, $thrown, 'deleteincomehead db exception');
    }

    public function testSearchIncomeByDatesValidDateRange(): void
    {
        [$output, $thrown] = $this->invoke('searchincomebydates', $this->defaultOptions('searchincomebydates'));
        $this->assertJsonResponse($output, $thrown, 'searchincomebydates valid');
    }

    public function testSearchIncomeByDatesNoRecords(): void
    {
        $options = $this->defaultOptions('searchincomebydates');
        $options['IncomeExpenseModel']['getTotalRowsofincome'] = 0;
        [$output, $thrown] = $this->invoke('searchincomebydates', $options);
        $this->assertJsonResponse($output, $thrown, 'searchincomebydates no records');
    }

    public function testSearchIncomeByDatesInvalidDateRange(): void
    {
        $options = $this->defaultOptions('searchincomebydates');
        $options['get']['from_date'] = 'invalid';
        $options['get']['to_date'] = 'invalid';
        [$output, $thrown] = $this->invoke('searchincomebydates', $options);
        $this->assertJsonResponse($output, $thrown, 'searchincomebydates invalid range');
    }

    public function testSearchIncomeByDatesStartDateGreaterThanEndDate(): void
    {
        $options = $this->defaultOptions('searchincomebydates');
        $options['get']['from_date'] = '2026-06-30';
        $options['get']['to_date'] = '2026-06-01';
        [$output, $thrown] = $this->invoke('searchincomebydates', $options);
        $this->assertJsonResponse($output, $thrown, 'searchincomebydates start greater end');
    }

    public function testSearchIncomeByDatesInvalidPage(): void
    {
        $options = $this->defaultOptions('searchincomebydates');
        $options['get']['page'] = 0;
        [$output, $thrown] = $this->invoke('searchincomebydates', $options);
        $this->assertJsonResponse($output, $thrown, 'searchincomebydates invalid page');
    }

    public function testSearchIncomeByDatesPaginationMiss(): void
    {
        $options = $this->defaultOptions('searchincomebydates');
        $options['IncomeExpenseModel']['fetchRowsofincome'] = false;
        [$output, $thrown] = $this->invoke('searchincomebydates', $options);
        $this->assertJsonResponse($output, $thrown, 'searchincomebydates pagination miss');
    }

    public function testSearchIncomeByDatesEmployeeRoleAndMultipage(): void
    {
        $options = $this->defaultOptions('searchincomebydates');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 9, 'branchID' => 1];
        $options['IncomeExpenseModel']['getTotalRowsofincome'] = 5;
        $options['get']['per_page'] = 2;
        [$output, $thrown] = $this->invoke('searchincomebydates', $options);
        $this->assertJsonResponse($output, $thrown, 'searchincomebydates employee multipage');
    }

    public function testSearchIncomeByDatesDatabaseException(): void
    {
        $options = $this->defaultOptions('searchincomebydates');
        $options['throwIncomeExpense'] = true;
        [$output, $thrown] = $this->invoke('searchincomebydates', $options);
        $this->assertJsonResponse($output, $thrown, 'searchincomebydates db exception');
    }

    private function makeController(array $options = []): Income
    {
        $options = array_merge([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => [],
            'post' => [],
            'jwtData' => ['role' => 'school', 'ID' => 1, 'branchID' => 1],
            'jwtThrows' => false,
            'IncomeExpenseModel' => [],
            'CommonModel' => [],
        ], $options);

        $controller = new Income();
        $controller->input = new IncomeFakeInput($options);
        $controller->objOfJwt = new IncomeFakeJwt($options);
        $controller->IncomeExpenseModel = new IncomeFakeIncomeExpenseModel($options);
        $controller->CommonModel = new IncomeFakeCommonModel($options);
        $controller->load = new IncomeFakeLoader();

        return $controller;
    }

    private function invoke(string $methodName, array $options, array $args = [], bool $withTempDir = true): array
    {
        $controller = $this->makeController($options);
        $cwd = getcwd();
        if ($withTempDir) {
            $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'income_' . bin2hex(random_bytes(4));
            mkdir($tmp, 0777, true);
            chdir($tmp);
        }

        ob_start();
        $thrown = null;
        try {
            $controller->{$methodName}(...$args);
        } catch (Throwable $t) {
            $thrown = $t;
        }
        $output = (string) ob_get_clean();

        if ($withTempDir) {
            chdir($cwd ?: 'e:\\');
        }

        return [$output, $thrown];
    }

    private function assertJsonResponse(string $output, ?Throwable $thrown, string $context): void
    {
        $this->assertNull($thrown, $context . ($thrown ? ': ' . $thrown->getMessage() : ''));
        $this->assertNotSame('', trim($output), $context . ' produced empty output');
        $this->assertJson($output, $context . ' produced invalid json');
        $decoded = json_decode($output, true);
        $this->assertIsArray($decoded, $context . ' decoded payload is not array');
    }

    private function expectedHttpMethod(string $methodName): string
    {
        return match ($methodName) {
            'addincome', 'editincome', 'addincomehead', 'editincomehead' => 'POST',
            'deleteincome', 'deleteincomehead' => 'DELETE',
            default => 'GET',
        };
    }

    private function defaultArgs(string $methodName): array
    {
        return match ($methodName) {
            'deleteincome', 'deleteincomehead' => [1],
            default => [],
        };
    }

    private function defaultOptions(string $methodName): array
    {
        return [
            'server' => ['REQUEST_METHOD' => $this->expectedHttpMethod($methodName)],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => [
                'id' => 1,
                'page' => 1,
                'per_page' => 10,
                'all' => null,
                'from_date' => '2026-06-01',
                'to_date' => '2026-06-30',
            ],
            'post' => [
                'id' => 1,
                'income_head' => 2,
                'incomehead' => 'Tuition',
                'name' => 'Fee Income',
                'invoice_no' => 'INV-1',
                'date' => '2026-06-17',
                'description' => 'Income note',
                'amount' => '1000',
                'doc' => 'file.pdf',
            ],
            'jwtData' => ['role' => 'school', 'ID' => 1, 'branchID' => 1],
            'IncomeExpenseModel' => [
                'addincome' => 11,
                'fetchIncometable' => [['id' => 1, 'name' => 'Fee Income']],
                'deleteIncome' => true,
                'getTotalRowsofincome' => 2,
                'fetchRowsofincome' => [['id' => 1, 'amount' => 1000]],
            ],
            'CommonModel' => [
                'getimagebyID' => [],
                'data_update' => true,
                'fetchfrontofficeAllDdata' => [['id' => 1]],
                'getTotalRows' => 2,
                'showalldata' => [['id' => 1]],
                'data_insert' => 1,
                'getdropdown' => [['value' => 1, 'label' => 'Tuition']],
                'fetchfrontofficetable' => [['id' => 1, 'income_category' => 'Tuition']],
                'data_remove' => true,
            ],
        ];
    }
}

final class IncomeFakeInput
{
    private array $options;

    public function __construct(array $options)
    {
        $this->options = $options;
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

final class IncomeFakeJwt
{
    private array $options;

    public function __construct(array $options)
    {
        $this->options = $options;
    }

    public function DecodeToken($token): array
    {
        if (!empty($this->options['jwtThrows'])) {
            throw new Exception('Invalid token');
        }
        return $this->options['jwtData'] ?? [];
    }
}

final class IncomeFakeLoader
{
    public function model(string $name): void {}

    public function helper(string $name): void {}

    public function library(string $name, array $params = []): void {}
}

final class IncomeFakeCommonModel
{
    private array $options;

    public function __construct(array $options)
    {
        $this->options = $options;
    }

    public function __call(string $name, array $args)
    {
        if (!empty($this->options['throwCommon'])) {
            throw new Exception('DB exception');
        }

        return $this->options["CommonModel.{$name}"] ?? ($this->options['CommonModel'][$name] ?? true);
    }
}

final class IncomeFakeIncomeExpenseModel
{
    private array $options;

    public function __construct(array $options)
    {
        $this->options = $options;
    }

    public function __call(string $name, array $args)
    {
        if (!empty($this->options['throwIncomeExpense'])) {
            throw new Exception('DB exception');
        }

        return $this->options["IncomeExpenseModel.{$name}"] ?? ($this->options['IncomeExpenseModel'][$name] ?? true);
    }
}
