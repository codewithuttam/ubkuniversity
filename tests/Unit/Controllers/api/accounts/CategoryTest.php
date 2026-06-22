<?php
declare(strict_types=1);

require_once __DIR__ . '/AccountsControllerTestBase.php';
require_once APPPATH . 'controllers/api/accounts/Category.php';

final class CategoryTest extends AccountsControllerTestBase
{
    public static function methodProvider(): array
    {
        return [
            ['addcategory', [], 'POST'],
            ['editcategory', [], 'POST'],
            ['removecategory', [1], 'DELETE'],
            ['categoryDropdown', [], 'GET'],
            ['subcategoryDropdown', [], 'GET'],
            ['fetchcategorybyid', [], 'GET'],
            ['fetchcategorytable', [], 'GET'],
            ['addsubcategory', [], 'POST'],
            ['editsubcategory', [], 'POST'],
            ['removesubcategory', [2], 'DELETE'],
            ['fetchallsubcategory', [], 'GET'],
            ['fetchsubcategorybyid', [], 'GET'],
            ['fetchsubcategorytable', [], 'GET'],
            ['addunit', [], 'POST'],
            ['editunit', [], 'POST'],
            ['removeunit', [3], 'DELETE'],
            ['unitDropdown', [], 'GET'],
            ['fetchunitbyid', [], 'GET'],
            ['fetchunit', [], 'GET'],
        ];
    }

    public static function branchRoleProvider(): array
    {
        return [
            ['addcategory', [], 'POST'],
            ['categoryDropdown', [], 'GET'],
            ['subcategoryDropdown', [], 'GET'],
            ['fetchcategorybyid', [], 'GET'],
            ['fetchcategorytable', [], 'GET'],
        ];
    }

    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeController(Category::class, $this->options());
        $this->assertInstanceOf(Category::class, $controller);
        $this->assertNotNull($controller->StoreModel);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->objOfJwt);
    }

    /**
     * @dataProvider methodProvider
     */
    public function testSuccessForEveryPublicMethod(string $method, array $args, string $requestMethod): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = $requestMethod;
        [$output, $thrown] = $this->invokeController($this->makeController(Category::class, $options), $method, $args);
        $this->assertJsonResponse($output, $thrown, $method . ' success');
    }

    /**
     * @dataProvider branchRoleProvider
     */
    public function testBranchRoleFallbackToBranchIdForNonSchoolUsers(string $method, array $args, string $requestMethod): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = $requestMethod;
        $options['jwtData'] = ['role' => 'employee', 'ID' => 8, 'branchID' => 4];
        [$output, $thrown] = $this->invokeController($this->makeController(Category::class, $options), $method, $args);
        $this->assertJsonResponse($output, $thrown, $method . ' non-school role');
    }

    /**
     * @dataProvider methodProvider
     */
    public function testInvalidRequestForEveryPublicMethod(string $method, array $args, string $requestMethod): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = $requestMethod === 'GET' ? 'POST' : 'GET';
        [$output, $thrown] = $this->invokeController($this->makeController(Category::class, $options), $method, $args);
        $decoded = $this->assertJsonResponse($output, $thrown, $method . ' invalid request');
        $this->assertSame(400, $decoded['status']);
    }

    public function testRequiredFieldFailures(): void
    {
        foreach (['addcategory', 'editcategory', 'addsubcategory', 'editsubcategory', 'addunit', 'editunit'] as $method) {
            $options = $this->options();
            $options['server']['REQUEST_METHOD'] = 'POST';
            $options['post']['name'] = '';
            [$output, $thrown] = $this->invokeController($this->makeController(Category::class, $options), $method);
            $decoded = $this->assertJsonResponse($output, $thrown, $method . ' required');
            $this->assertSame('failed', strtolower((string) ($decoded['Status'] ?? '')));
        }
    }

    public function testJwtFailuresReturnUnauthorizedJson(): void
    {
        foreach (['categoryDropdown', 'fetchcategorytable', 'fetchsubcategorytable', 'unitDropdown'] as $method) {
            $options = $this->options();
            $options['jwtExceptionMessage'] = 'INVALID TOKEN';
            [$output, $thrown] = $this->invokeController($this->makeController(Category::class, $options), $method);
            $this->assertJsonResponse($output, $thrown, $method . ' jwt failure');
        }
    }

    public function testPaginationAndEmptyListBranches(): void
    {
        $options = $this->options();
        $options['CommonModel']['getTotalRows'] = 0;
        [$output, $thrown] = $this->invokeController($this->makeController(Category::class, $options), 'fetchcategorytable');
        $decoded = $this->assertJsonResponse($output, $thrown, 'fetchcategorytable empty');
        $this->assertSame('Failed', $decoded['Status']);

        $options = $this->options();
        $options['get']['page'] = 0;
        [$output, $thrown] = $this->invokeController($this->makeController(Category::class, $options), 'fetchunit');
        $decoded = $this->assertJsonResponse($output, $thrown, 'fetchunit invalid page');
        $this->assertSame('Failed', $decoded['Status']);
    }

    public function testEmployeeRoleBranchesAndNullResponses(): void
    {
        $options = $this->options();
        $options['jwtData'] = ['role' => 'employee', 'ID' => 8, 'branchID' => 4];
        $options['CommonModel']['showalldata'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(Category::class, $options), 'fetchsubcategorybyid');
        $decoded = $this->assertJsonResponse($output, $thrown, 'fetchsubcategorybyid empty');
        $this->assertSame('Failed', $decoded['Status']);
    }

    private function options(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['id' => 1, 'page' => 1, 'per_page' => 10, 'category_id' => 1],
            'post' => [
                'id' => 1,
                'name' => 'Stationery',
                'description' => 'Desc',
                'category_id' => 1,
                'img' => 'img.png',
                'status' => 'active',
            ],
            'jwtData' => ['role' => 'school', 'ID' => 6, 'branchID' => 6],
            'StoreModel' => [],
            'CommonModel' => [
                'data_insert' => 15,
                'data_update' => true,
                'data_remove' => true,
                'getdropdown' => [['id' => 1, 'name' => 'Stationery']],
                'commonDropdown' => [['value' => 1, 'label' => 'Pens']],
                'fetch_all_table_new' => [['id' => 1, 'name' => 'Stationery']],
                'getTotalRows' => 5,
                'fetchfrontofficetable' => [['id' => 1, 'name' => 'Stationery']],
                'showalldata' => [['id' => 1, 'name' => 'Pens']],
            ],
        ];
    }
}
