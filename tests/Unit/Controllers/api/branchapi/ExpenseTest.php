<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if (!defined('BAD_REQUEST')) {
    define('BAD_REQUEST', 'BAD REQUEST');
}
if (!defined('REQUIRED_FIELD')) {
    define('REQUIRED_FIELD', 'REQUIRED_FIELD');
}
if (!defined('NO_DATA_FOUND')) {
    define('NO_DATA_FOUND', 'NO_DATA_FOUND');
}
if (!defined('INVALID_PAGE_NUMBER')) {
    define('INVALID_PAGE_NUMBER', 'INVALID_PAGE_NUMBER');
}
if (!defined('INVALID_TOKEN')) {
    define('INVALID_TOKEN', 'INVALID TOKEN');
}
if (!defined('PLEASE_TRY_AGAIN')) {
    define('PLEASE_TRY_AGAIN', 'PLEASE_TRY_AGAIN');
}

if (!function_exists('voucherNumber')) {
    function voucherNumber($branchID): string
    {
        return 'VCH-' . (string) $branchID;
    }
}

if (!function_exists('transactionreceiptNumber')) {
    function transactionreceiptNumber($branchID): string
    {
        return 'TXN-' . (string) $branchID;
    }
}

require_once APPPATH . 'controllers/api/branchapi/Expense.php';

final class ExpenseTest extends TestCase
{
    public function testConstructorInitializesController(): void
    {
        $controller = new Expense();

        $this->assertInstanceOf(Expense::class, $controller);
        $this->assertNotNull($controller->load);
        $this->assertNotNull($controller->objOfJwt);
    }

    public static function publicMethodProvider(): array
    {
        $ref = new ReflectionClass(Expense::class);
        $out = [];

        foreach ($ref->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->getDeclaringClass()->getName() !== Expense::class) {
                continue;
            }
            if ($method->getName() === '__construct') {
                continue;
            }
            $out[] = [$method->getName()];
        }

        return $out;
    }

    /**
     * @dataProvider publicMethodProvider
     */
    public function testEachPublicMethodProducesJsonOnSmokeSuccess(string $methodName): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => $this->guessRequestMethod($methodName)],
        ]);
        $args = $this->buildArgs($methodName);

        ob_start();
        $controller->{$methodName}(...$args);
        $output = (string) ob_get_clean();

        $this->assertJson($output, "Non-JSON output for {$methodName}: {$output}");
    }

    /**
     * @dataProvider publicMethodProvider
     */
    public function testEachPublicMethodHandlesAuthFailure(string $methodName): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => $this->guessRequestMethod($methodName)],
            'headers' => ['Authorization' => 'Bearer invalid'],
            'jwtThrows' => true,
        ]);
        $args = $this->buildArgs($methodName);

        ob_start();
        $controller->{$methodName}(...$args);
        $output = (string) ob_get_clean();

        $this->assertJson($output, "Auth failure did not produce JSON for {$methodName}: {$output}");
    }

    /**
     * @dataProvider publicMethodProvider
     */
    public function testEachPublicMethodHandlesEmptyInput(string $methodName): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => $this->guessRequestMethod($methodName)],
            'get' => [],
            'post' => [],
        ]);
        $args = $this->buildArgs($methodName);

        ob_start();
        $controller->{$methodName}(...$args);
        $output = (string) ob_get_clean();

        $this->assertJson($output, "Empty input did not produce JSON for {$methodName}: {$output}");
    }

    /**
     * @dataProvider publicMethodProvider
     */
    public function testEachPublicMethodRejectsInvalidRequestMethod(string $methodName): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => $this->wrongRequestMethod($methodName)],
        ]);
        $args = $this->buildArgs($methodName);

        ob_start();
        $controller->{$methodName}(...$args);
        $output = (string) ob_get_clean();

        $this->assertJson($output, "Invalid method did not produce JSON for {$methodName}: {$output}");
        $decoded = json_decode($output, true);
        $this->assertSame(400, $decoded['status'] ?? null);
    }

    /**
     * @dataProvider publicMethodProvider
     */
    public function testEachPublicMethodSupportsSchoolRolePath(string $methodName): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => $this->guessRequestMethod($methodName)],
            'jwtData' => [
                'role' => 'school',
                'ID' => 15,
                'branchID' => 15,
            ],
        ]);
        $args = $this->buildArgs($methodName);

        ob_start();
        $controller->{$methodName}(...$args);
        $output = (string) ob_get_clean();

        $this->assertJson($output, "School role path did not produce JSON for {$methodName}: {$output}");
    }

    public function testAddExpenseHeadSuccess(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        ob_start();
        $controller->addexpensehead();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status'] ?? null);
        $this->assertSame(101, $decoded['data']['inserted_id'] ?? null);
    }

    public function testAddExpenseHeadRejectsMissingRequiredField(): void
    {
        $post = $this->defaultPost();
        $post['expensehead'] = '';
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => $post,
        ]);

        ob_start();
        $controller->addexpensehead();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('failed', $decoded['Status'] ?? null);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg'] ?? null);
    }

    public function testAddExpenseHeadHandlesInsertFailure(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'dataInsert' => ['expense_head' => false],
        ]);

        ob_start();
        $controller->addexpensehead();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status'] ?? null);
    }

    public function testEditExpenseHeadHandlesMissingField(): void
    {
        $post = $this->defaultPost();
        $post['expensehead'] = '';
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => $post,
        ]);

        ob_start();
        $controller->editexpensehead();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('failed', $decoded['Status'] ?? null);
    }

    public function testEditExpenseHeadHandlesUpdateFailure(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'dataUpdate' => ['expense_head' => false],
        ]);

        ob_start();
        $controller->editexpensehead();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status'] ?? null);
        $this->assertSame(PLEASE_TRY_AGAIN, $decoded['msg'] ?? null);
    }

    public function testExpenseHeadTableListCoversAllYesBranch(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => ['page' => 1, 'per_page' => 10, 'all' => 'YES'],
        ]);

        ob_start();
        $controller->expenseheadTableList();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status'] ?? null);
        $this->assertNotEmpty($decoded['data'] ?? []);
    }

    public function testExpenseHeadTableListRejectsInvalidPage(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => ['page' => 99, 'per_page' => 10, 'all' => 'NO'],
            'totalRows' => ['expense_head' => 5],
        ]);

        ob_start();
        $controller->expenseheadTableList();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status'] ?? null);
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg'] ?? null);
    }

    public function testExpenseHeadDropdownHandlesNoData(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'dropdown' => ['expense_head' => false],
        ]);

        ob_start();
        $controller->expenseheadDropdown();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status'] ?? null);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg'] ?? null);
    }

    public function testExpenseHeadTableListHandlesNoRows(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => ['page' => 1, 'per_page' => 10, 'all' => 'NO'],
            'totalRows' => ['expense_head' => 0],
        ]);

        ob_start();
        $controller->expenseheadTableList();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status'] ?? null);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg'] ?? null);
    }

    public function testExpenseHeadTableListHandlesAllYesNoData(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => ['page' => 1, 'per_page' => 10, 'all' => 'YES'],
            'allData' => ['expense_head' => false, 'expenses' => [['id' => 1, 'name' => 'Printer Paper']]],
        ]);

        ob_start();
        $controller->expenseheadTableList();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status'] ?? null);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg'] ?? null);
    }

    public function testExpenseHeadTableListHandlesPagedFetchFailure(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => ['page' => 1, 'per_page' => 10, 'all' => 'NO'],
            'totalRows' => ['expense_head' => 15],
            'pagedData' => ['expense_head' => false],
        ]);

        ob_start();
        $controller->expenseheadTableList();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status'] ?? null);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg'] ?? null);
    }

    public function testExpenseHeadShowdataHandlesNoData(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'showData' => ['expense_head' => false, 'expenses' => [['id' => 1, 'name' => 'Printer Paper']]],
        ]);

        ob_start();
        $controller->expenseheadShowdata();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status'] ?? null);
    }

    public function testDeleteExpenseHeadReturnsEmptyObjectOnSuccess(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'DELETE'],
        ]);

        ob_start();
        $controller->deleteexpensehead(1);
        $output = (string) ob_get_clean();

        $this->assertSame('{}', trim($output));
    }

    public function testDeleteExpenseHeadHandlesDeleteFailure(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'DELETE'],
            'remove' => ['expense_head' => false],
        ]);

        ob_start();
        $controller->deleteexpensehead(1);
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status'] ?? null);
    }

    public function testAddExpenseSuccess(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        ob_start();
        $controller->addexpense();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status'] ?? null);
        $this->assertSame(501, $decoded['data']['id'] ?? null);
    }

    public function testAddExpenseRejectsMissingRequiredField(): void
    {
        $post = $this->defaultPost();
        $post['amount'] = '';
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => $post,
        ]);

        ob_start();
        $controller->addexpense();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status'] ?? null);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg'] ?? null);
    }

    public function testAddExpenseHandlesInsertFailure(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'addexpenseReturn' => false,
        ]);

        ob_start();
        $controller->addexpense();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status'] ?? null);
    }

    public function testEditExpenseSuccess(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        ob_start();
        $controller->editexpense();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status'] ?? null);
    }

    public function testEditExpenseRejectsMissingRequiredField(): void
    {
        $post = $this->defaultPost();
        $post['amount'] = '';
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => $post,
        ]);

        ob_start();
        $controller->editexpense();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status'] ?? null);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg'] ?? null);
    }

    public function testEditExpenseHandlesUpdateFailureAndImageBranch(): void
    {
        $uploadDir = dirname(__DIR__, 5) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'branch' . DIRECTORY_SEPARATOR . 'frontoffice';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        $filePath = $uploadDir . DIRECTORY_SEPARATOR . 'old-bill.pdf';
        file_put_contents($filePath, 'temp');

        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'editExpenseReturn' => false,
            'images' => [
                'expenses' => [
                    ['documents' => 'old-bill.pdf'],
                ],
            ],
        ]);

        ob_start();
        $controller->editexpense();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status'] ?? null);
        $this->assertFileDoesNotExist($filePath);
    }

    public function testExpenseTableListCoversAllYesBranch(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => ['page' => 1, 'per_page' => 10, 'all' => 'YES'],
        ]);

        ob_start();
        $controller->expenseTableList();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status'] ?? null);
        $this->assertNotEmpty($decoded['data'] ?? []);
    }

    public function testExpenseTableListRejectsInvalidPage(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => ['page' => 99, 'per_page' => 10, 'all' => 'NO'],
            'totalRows' => ['expenses' => 5],
        ]);

        ob_start();
        $controller->expenseTableList();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status'] ?? null);
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg'] ?? null);
    }

    public function testExpenseTableListHandlesNoRows(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => ['page' => 1, 'per_page' => 10, 'all' => 'NO'],
            'totalRows' => ['expenses' => 0],
        ]);

        ob_start();
        $controller->expenseTableList();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status'] ?? null);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg'] ?? null);
    }

    public function testExpenseTableListHandlesAllYesNoData(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => ['page' => 1, 'per_page' => 10, 'all' => 'YES'],
            'allData' => ['expense_head' => [['id' => 1, 'exp_category' => 'Stationery']], 'expenses' => false],
        ]);

        ob_start();
        $controller->expenseTableList();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status'] ?? null);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg'] ?? null);
    }

    public function testExpenseTableListHandlesPagedFetchFailure(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => ['page' => 1, 'per_page' => 10, 'all' => 'NO'],
            'totalRows' => ['expenses' => 15],
            'expenseTableData' => false,
        ]);

        ob_start();
        $controller->expenseTableList();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status'] ?? null);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg'] ?? null);
    }

    public function testExpenseShowdataHandlesNoData(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'showData' => ['expense_head' => [['id' => 1, 'exp_category' => 'Stationery']], 'expenses' => false],
        ]);

        ob_start();
        $controller->expenseShowdata();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status'] ?? null);
    }

    public function testDeleteExpenseReturnsEmptyObjectOnSuccess(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'DELETE'],
        ]);

        ob_start();
        $controller->deleteExpense(1);
        $output = (string) ob_get_clean();

        $this->assertSame('{}', trim($output));
    }

    public function testDeleteExpenseHandlesDeleteFailure(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'DELETE'],
            'deleteExpenseReturn' => false,
        ]);

        ob_start();
        $controller->deleteExpense(1);
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status'] ?? null);
    }

    public function testSearchExpenseByDatesReturnsPaginationPayload(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => [
                'page' => 1,
                'per_page' => 10,
                'from_date' => '2026-06-01',
                'to_date' => '2026-06-30',
            ],
        ]);

        ob_start();
        $controller->searchexpensebydates();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status'] ?? null);
        $this->assertArrayHasKey('pagination', $decoded);
    }

    public function testSearchExpenseByDatesRejectsInvalidPage(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => [
                'page' => 99,
                'per_page' => 10,
                'from_date' => '2026-06-01',
                'to_date' => '2026-06-30',
            ],
            'expenseSearchTotalRows' => 5,
        ]);

        ob_start();
        $controller->searchexpensebydates();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status'] ?? null);
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg'] ?? null);
    }

    public function testSearchExpenseByDatesHandlesNoRows(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => [
                'page' => 1,
                'per_page' => 10,
                'from_date' => '2026-06-01',
                'to_date' => '2026-06-30',
            ],
            'expenseSearchTotalRows' => 0,
        ]);

        ob_start();
        $controller->searchexpensebydates();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status'] ?? null);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg'] ?? null);
    }

    public function testSearchExpenseByDatesHandlesNoPagedSearchResult(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => [
                'page' => 1,
                'per_page' => 10,
                'from_date' => '2026-06-01',
                'to_date' => '2026-06-30',
            ],
            'expenseSearchTotalRows' => 2,
            'expenseSearchData' => false,
        ]);

        ob_start();
        $controller->searchexpensebydates();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status'] ?? null);
    }

    public function testSearchExpenseByDatesCoversMultiPageBranch(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => [
                'page' => 1,
                'per_page' => 10,
                'from_date' => '2026-06-01',
                'to_date' => '2026-06-30',
            ],
            'expenseSearchTotalRows' => 25,
        ]);

        ob_start();
        $controller->searchexpensebydates();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status'] ?? null);
        $this->assertSame(3, $decoded['pagination']['total_pages'] ?? null);
    }

    public function testExpenseVoucherByIdReturnsReceiptPayload(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        ob_start();
        $controller->expenseVoucherbyID();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status'] ?? null);
        $this->assertArrayHasKey('receipt_info', $decoded);
        $this->assertArrayHasKey('receipt_settings', $decoded);
    }

    public function testExpenseVoucherByIdHandlesNoData(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'expenseVoucherData' => false,
        ]);

        ob_start();
        $controller->expenseVoucherbyID();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status'] ?? null);
    }

    private function makeController(array $options = []): Expense
    {
        $options = array_replace_recursive(
            [
                'server' => ['REQUEST_METHOD' => 'GET'],
                'headers' => ['Authorization' => 'Bearer token'],
                'get' => $this->defaultGet(),
                'post' => $this->defaultPost(),
                'jwtData' => $this->jwtData(),
                'dataInsert' => ['expense_head' => 101],
                'dataUpdate' => ['expense_head' => true],
                'dropdown' => ['expense_head' => [['id' => 1, 'exp_category' => 'Stationery']]],
                'allData' => [
                    'expense_head' => [['id' => 1, 'exp_category' => 'Stationery']],
                    'expenses' => [['id' => 1, 'name' => 'Printer Paper']],
                ],
                'totalRows' => ['expense_head' => 15, 'expenses' => 15],
                'pagedData' => ['expense_head' => [['id' => 1, 'exp_category' => 'Stationery']]],
                'showData' => [
                    'expense_head' => [['id' => 1, 'exp_category' => 'Stationery']],
                    'expenses' => [['id' => 1, 'name' => 'Printer Paper']],
                ],
                'remove' => ['expense_head' => true],
                'images' => ['expenses' => []],
                'fetchAllNew' => [
                    'fee_receipt_info' => [['school_name' => 'Easy ERP']],
                ],
                'addexpenseReturn' => 501,
                'editExpenseReturn' => true,
                'expenseTableData' => [['id' => 1, 'name' => 'Printer Paper']],
                'deleteExpenseReturn' => true,
                'expenseSearchTotalRows' => 2,
                'expenseSearchData' => [['id' => 1, 'amount' => '2500']],
                'expenseVoucherData' => [['id' => 1, 'voucher_number' => 'VCH-7']],
                'receiptSettings' => ['currency' => 'INR'],
            ],
            $options
        );

        $controller = new Expense();
        $controller->input = new FakeExpenseInput($options);
        $controller->objOfJwt = new FakeExpenseJwt($options);
        $controller->CommonModel = new FakeExpenseCommonModel($options);
        $controller->IncomeExpenseModel = new FakeIncomeExpenseModel($options);
        $controller->FeesCollectionModel = new FakeExpenseFeesCollectionModel($options);

        return $controller;
    }

    private function buildArgs(string $methodName): array
    {
        $ref = new ReflectionMethod(Expense::class, $methodName);
        $args = [];
        foreach ($ref->getParameters() as $param) {
            $args[] = 1;
        }

        return $args;
    }

    private function guessRequestMethod(string $methodName): string
    {
        $lower = strtolower($methodName);
        if (str_contains($lower, 'delete')) {
            return 'DELETE';
        }
        if (str_starts_with($lower, 'add') || str_starts_with($lower, 'edit')) {
            return 'POST';
        }

        return 'GET';
    }

    private function wrongRequestMethod(string $methodName): string
    {
        $method = $this->guessRequestMethod($methodName);

        return match ($method) {
            'POST' => 'GET',
            'DELETE' => 'GET',
            default => 'POST',
        };
    }

    private function defaultGet(): array
    {
        return [
            'id' => 1,
            'page' => 1,
            'per_page' => 10,
            'all' => 'NO',
            'from_date' => '2026-06-01',
            'to_date' => '2026-06-30',
        ];
    }

    private function defaultPost(): array
    {
        return [
            'id' => 1,
            'expensehead' => 'Stationery',
            'description' => 'Office stationery',
            'expense_head' => 1,
            'name' => 'Printer Paper',
            'vendor' => 2,
            'payment_mode' => 'cash',
            'date' => '2026-06-15',
            'note' => 'Office expense',
            'amount' => '2500',
            'doc' => 'bill.pdf',
        ];
    }

    private function jwtData(): array
    {
        return [
            'role' => 'admin',
            'ID' => 11,
            'branchID' => 7,
        ];
    }
}

final class FakeExpenseInput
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

    public function get(string $key = null)
    {
        if ($key === null) {
            return $this->options['get'] ?? [];
        }

        return $this->options['get'][$key] ?? null;
    }

    public function post(string $key = null)
    {
        if ($key === null) {
            return $this->options['post'] ?? [];
        }

        return $this->options['post'][$key] ?? null;
    }
}

final class FakeExpenseJwt
{
    public function __construct(private array $options)
    {
    }

    public function DecodeToken(string $auth): array
    {
        if (!empty($this->options['jwtThrows']) || stripos($auth, 'invalid') !== false) {
            throw new Exception('Invalid token');
        }

        return $this->options['jwtData'] ?? [];
    }
}

final class FakeExpenseCommonModel
{
    public function __construct(private array $options)
    {
    }

    public function data_insert(string $table, array $data)
    {
        return $this->options['dataInsert'][$table] ?? false;
    }

    public function data_update(string $table, array $data, array $where): bool
    {
        return (bool) ($this->options['dataUpdate'][$table] ?? false);
    }

    public function getdropdown(string $table, int $branchID, string $idField, string $labelField)
    {
        return $this->options['dropdown'][$table] ?? false;
    }

    public function fetchfrontofficeAllDdata(string $table, int $branchID)
    {
        return $this->options['allData'][$table] ?? false;
    }

    public function getTotalRows(string $table, int $branchID): int
    {
        return (int) ($this->options['totalRows'][$table] ?? 0);
    }

    public function fetchfrontofficetable(string $table, int $branchID, int $offset, int $perPage)
    {
        return $this->options['pagedData'][$table] ?? false;
    }

    public function showalldata(string $table, int $id, int $branchID)
    {
        return $this->options['showData'][$table] ?? false;
    }

    public function data_remove(string $table, array $where): bool
    {
        return (bool) ($this->options['remove'][$table] ?? false);
    }

    public function getimagebyID(string $field, string $table, array $where)
    {
        return $this->options['images'][$table] ?? [];
    }

    public function fetch_all_table_new(string $table, array $where)
    {
        return $this->options['fetchAllNew'][$table] ?? [];
    }
}

final class FakeIncomeExpenseModel
{
    public function __construct(private array $options)
    {
    }

    public function addexpense(array $expenseData, array $transactionData)
    {
        return $this->options['addexpenseReturn'] ?? false;
    }

    public function edit_expense(array $expenseData, int $id): bool
    {
        return (bool) ($this->options['editExpenseReturn'] ?? false);
    }

    public function fetchExpensetable(int $branchID, int $offset, int $perPage)
    {
        return $this->options['expenseTableData'] ?? false;
    }

    public function deleteExpense(int $id): bool
    {
        return (bool) ($this->options['deleteExpenseReturn'] ?? false);
    }

    public function getTotalRowsofexpense(int $branchID, ?string $fromDate, ?string $toDate): int
    {
        return (int) ($this->options['expenseSearchTotalRows'] ?? 0);
    }

    public function searchexpensebydate(int $branchID, int $offset, int $perPage, ?string $fromDate, ?string $toDate)
    {
        return $this->options['expenseSearchData'] ?? false;
    }

    public function getExpenseVoucher(int $id)
    {
        return $this->options['expenseVoucherData'] ?? false;
    }
}

final class FakeExpenseFeesCollectionModel
{
    public function __construct(private array $options)
    {
    }

    public function receipt_settings(int $branchID)
    {
        return $this->options['receiptSettings'] ?? [];
    }
}
