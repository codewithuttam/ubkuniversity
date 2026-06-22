<?php
declare(strict_types=1);

require_once __DIR__ . '/../../Support/BaseModelTestCase.php';
require_once __DIR__ . '/../../Support/MockFactories/AdminModelDbFactory.php';
require_once APPPATH . 'models/AdminModel.php';

final class AdminModelTest extends BaseModelTestCase
{
    public function testConstructLoadsDatabaseConnection(): void
    {
        [$model, $db, $loader] = $this->makeModel();

        $this->assertInstanceOf(AdminModel::class, $model);
        $this->assertSame($db, $model->db);
        $this->assertSame(1, $loader->databaseCalls);
    }

    public function testServicedropdownReturnsServices(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'num_rows' => 2,
                'result_array' => [
                    ['value' => 1, 'label' => 'ERP'],
                    ['value' => 2, 'label' => 'CRM'],
                ],
            ],
        ]);

        $result = $model->servicedropdown();

        $this->assertCount(2, $result);
        $this->assertSame([
            'select', 'from', 'order_by', 'get',
        ], $this->callNames($db));
    }

    public function testServicedropdownReturnsFalseForEmptyOrNull(): void
    {
        [$modelEmpty] = $this->makeModel([
            'get' => ['num_rows' => 0, 'result_array' => []],
        ]);
        $this->assertFalse($modelEmpty->servicedropdown());

        [$modelNull] = $this->makeModel([
            'get' => ['num_rows' => 0, 'result_array' => null],
        ]);
        $this->assertFalse($modelNull->servicedropdown());
    }

    public function testServicedropdownReturnsNullWhenRowsExistButResultArrayIsNull(): void
    {
        [$model] = $this->makeModel([
            'get' => ['num_rows' => 1, 'result_array' => null],
        ]);

        $this->assertNull($model->servicedropdown());
    }

    public function testServicedropdownPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'service dropdown failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('service dropdown failed');

        $model->servicedropdown();
    }

    public function testGetbranchDropdownReturnsBranches(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'num_rows' => 2,
                'result_array' => [
                    ['value' => 10, 'label' => 'Main Branch'],
                    ['value' => 11, 'label' => 'North Branch'],
                ],
            ],
        ]);

        $result = $model->getbranchDropdown(5);

        $this->assertCount(2, $result);
        $this->assertSame([
            'select', 'from', 'where', 'order_by', 'get',
        ], $this->callNames($db));
    }

    public function testGetbranchDropdownReturnsFalseForEmptyOrNull(): void
    {
        [$modelEmpty] = $this->makeModel([
            'get' => ['num_rows' => 0, 'result_array' => []],
        ]);
        $this->assertFalse($modelEmpty->getbranchDropdown(999));

        [$modelNull] = $this->makeModel([
            'get' => ['num_rows' => 0, 'result_array' => null],
        ]);
        $this->assertFalse($modelNull->getbranchDropdown(999));
    }

    public function testGetbranchDropdownReturnsNullWhenRowsExistButResultArrayIsNull(): void
    {
        [$model] = $this->makeModel([
            'get' => ['num_rows' => 1, 'result_array' => null],
        ]);

        $this->assertNull($model->getbranchDropdown(1));
    }

    public function testGetbranchDropdownPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'branch dropdown failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('branch dropdown failed');

        $model->getbranchDropdown(1);
    }

    public function testGetAdminPermissionMenuReturnsPermissionRows(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'num_rows' => 2,
                'result_array' => [
                    ['menu_id' => 1, 'name' => 'Dashboard'],
                    ['menu_id' => 2, 'name' => 'Settings'],
                ],
            ],
        ]);

        $result = $model->getAdminPermissionMenu(8, 99);

        $this->assertCount(2, $result);
        $this->assertSame([
            'select', 'from', 'join', 'where', 'get',
        ], $this->callNames($db));
    }

    public function testGetAdminPermissionMenuReturnsFalseForNoRows(): void
    {
        [$model] = $this->makeModel([
            'get' => ['num_rows' => 0, 'result_array' => []],
        ]);

        $this->assertFalse($model->getAdminPermissionMenu(8, 0));
    }

    public function testGetAdminPermissionMenuReturnsNullWhenRowsExistButResultArrayIsNull(): void
    {
        [$model] = $this->makeModel([
            'get' => ['num_rows' => 1, 'result_array' => null],
        ]);

        $this->assertNull($model->getAdminPermissionMenu(8, 0));
    }

    public function testGetAdminPermissionMenuPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'permission menu failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('permission menu failed');

        $model->getAdminPermissionMenu(8, 0);
    }

    public function testGetmenuReturnsMenuRows(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'num_rows' => 1,
                'result_array' => [
                    ['menu_id' => 5, 'permissionID' => 15, 'permission_key' => 'yes'],
                ],
            ],
        ]);

        $result = $model->getmenu(9, 3);

        $this->assertSame('yes', $result[0]['permission_key']);
        $this->assertSame([
            'select', 'from', 'join', 'join', 'where', 'where', 'where', 'where', 'order_by', 'get',
        ], $this->callNames($db));
    }

    public function testGetmenuReturnsFalseForNoRows(): void
    {
        [$model] = $this->makeModel([
            'get' => ['num_rows' => 0, 'result_array' => []],
        ]);

        $this->assertFalse($model->getmenu(9, 999));
    }

    public function testGetmenuReturnsNullWhenRowsExistButResultArrayIsNull(): void
    {
        [$model] = $this->makeModel([
            'get' => ['num_rows' => 1, 'result_array' => null],
        ]);

        $this->assertNull($model->getmenu(9, 3));
    }

    public function testGetmenuPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'get menu failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('get menu failed');

        $model->getmenu(9, 3);
    }

    public function testGetAdminMenuReturnsGroupedDistinctMenus(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'num_rows' => 1,
                'result_array' => [
                    ['value' => 7, 'label' => 'Reports'],
                ],
            ],
        ]);

        $result = $model->getAdminMenu(5);

        $this->assertSame([['value' => 7, 'label' => 'Reports']], $result);
        $this->assertSame([
            'distinct', 'select', 'from', 'join', 'where', 'where', 'order_by', 'group_by', 'get',
        ], $this->callNames($db));
    }

    public function testGetAdminMenuReturnsFalseOrNullForEmptyResponses(): void
    {
        [$modelEmpty] = $this->makeModel([
            'get' => ['num_rows' => 0, 'result_array' => []],
        ]);
        $this->assertFalse($modelEmpty->getAdminMenu(0));

        [$modelNull] = $this->makeModel([
            'get' => ['num_rows' => 1, 'result_array' => null],
        ]);
        $this->assertNull($modelNull->getAdminMenu(0));
    }

    public function testGetAdminMenuPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'admin menu failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('admin menu failed');

        $model->getAdminMenu(1);
    }

    public function testGetSubmenubyMenuidExistingReturnsRows(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'num_rows' => 2,
                'result_array' => [
                    ['submenu_id' => 11, 'name' => 'View', 'parent_id' => 3],
                    ['submenu_id' => 12, 'name' => 'Edit', 'parent_id' => 3],
                ],
            ],
        ]);

        $result = $model->getSubmenubyMenuidExisting(4, 3, 2);

        $this->assertCount(2, $result);
        $this->assertSame([
            'distinct', 'select', 'from', 'join', 'join', 'join', 'where', 'where', 'where', 'where', 'where', 'group_by', 'order_by', 'get',
        ], $this->callNames($db));
    }

    public function testGetSubmenubyMenuidExistingReturnsFalseOrNullForEmptyResponses(): void
    {
        [$modelEmpty] = $this->makeModel([
            'get' => ['num_rows' => 0, 'result_array' => []],
        ]);
        $this->assertFalse($modelEmpty->getSubmenubyMenuidExisting(4, 3, 2));

        [$modelNull] = $this->makeModel([
            'get' => ['num_rows' => 1, 'result_array' => null],
        ]);
        $this->assertNull($modelNull->getSubmenubyMenuidExisting(4, 3, 2));
    }

    public function testGetSubmenubyMenuidExistingPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'existing submenu failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('existing submenu failed');

        $model->getSubmenubyMenuidExisting(4, 3, 2);
    }

    public function testGetSubmenubyMenuidExistingBranchReturnsRows(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'num_rows' => 1,
                'result_array' => [
                    ['submenu_name' => 'Admissions', 'icons' => 'fa fa-user'],
                ],
            ],
        ]);

        $result = $model->getSubmenubyMenuidExistingBranch(3, 2);

        $this->assertSame('Admissions', $result[0]['submenu_name']);
        $this->assertSame([
            'distinct', 'select', 'from', 'join', 'join', 'join', 'where', 'where', 'where', 'group_by', 'order_by', 'get',
        ], $this->callNames($db));
    }

    public function testGetSubmenubyMenuidExistingBranchReturnsFalseOrNullForEmptyResponses(): void
    {
        [$modelEmpty] = $this->makeModel([
            'get' => ['num_rows' => 0, 'result_array' => []],
        ]);
        $this->assertFalse($modelEmpty->getSubmenubyMenuidExistingBranch(0, 0));

        [$modelNull] = $this->makeModel([
            'get' => ['num_rows' => 1, 'result_array' => null],
        ]);
        $this->assertNull($modelNull->getSubmenubyMenuidExistingBranch(3, 2));
    }

    public function testGetSubmenubyMenuidExistingBranchPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'branch submenu failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('branch submenu failed');

        $model->getSubmenubyMenuidExistingBranch(3, 2);
    }

    public function testGetSubmenubyIdReturnsRows(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'num_rows' => 1,
                'result_array' => [
                    ['submenu_id' => 9, 'name' => 'Create'],
                ],
            ],
        ]);

        $result = $model->getSubmenubyId(3, [1, 2]);

        $this->assertSame([['submenu_id' => 9, 'name' => 'Create']], $result);
        $this->assertSame([
            'select', 'from', 'where', 'where_not_in', 'where', 'order_by', 'get',
        ], $this->callNames($db));
    }

    public function testGetSubmenubyIdReturnsFalseOrNullForEmptyResponses(): void
    {
        [$modelEmpty] = $this->makeModel([
            'get' => ['num_rows' => 0, 'result_array' => []],
        ]);
        $this->assertFalse($modelEmpty->getSubmenubyId(3, []));

        [$modelNull] = $this->makeModel([
            'get' => ['num_rows' => 1, 'result_array' => null],
        ]);
        $this->assertNull($modelNull->getSubmenubyId(3, [1]));
    }

    public function testGetSubmenubyIdPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'submenu by id failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('submenu by id failed');

        $model->getSubmenubyId(3, [1]);
    }

    public function testAdminLoginReturnsRows(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'num_rows' => 1,
                'result_array' => [
                    ['id' => 5, 'email_id' => 'admin@example.com'],
                ],
            ],
        ]);

        $result = $model->adminLogin('admin@example.com');

        $this->assertSame('admin@example.com', $result[0]['email_id']);
        $this->assertSame([
            'select', 'from', 'where', 'get',
        ], $this->callNames($db));
    }

    public function testAdminLoginReturnsFalseForNoRows(): void
    {
        [$model] = $this->makeModel([
            'get' => ['num_rows' => 0, 'result_array' => []],
        ]);

        $this->assertFalse($model->adminLogin('missing@example.com'));
    }

    public function testAdminLoginReturnsNullWhenRowsExistButResultArrayIsNull(): void
    {
        [$model] = $this->makeModel([
            'get' => ['num_rows' => 1, 'result_array' => null],
        ]);

        $this->assertNull($model->adminLogin('null@example.com'));
    }

    public function testAdminLoginPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'admin login failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('admin login failed');

        $model->adminLogin('admin@example.com');
    }

    public function testGetbranchDetailsReturnsBranchRows(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'num_rows' => 2,
                'result_array' => [
                    ['id' => 1, 'branch_name' => 'Main'],
                    ['id' => 2, 'branch_name' => 'North'],
                ],
            ],
        ]);

        $result = $model->getbranchDetails(7, 10, 0);

        $this->assertCount(2, $result);
        $this->assertSame([
            'select', 'where', 'from', 'limit', 'get',
        ], $this->callNames($db));
    }

    public function testGetbranchDetailsReturnsFalseOrNullForEmptyResponses(): void
    {
        [$modelEmpty] = $this->makeModel([
            'get' => ['num_rows' => 0, 'result_array' => []],
        ]);
        $this->assertFalse($modelEmpty->getbranchDetails(7, 10, 0));

        [$modelNull] = $this->makeModel([
            'get' => ['num_rows' => 1, 'result_array' => null],
        ]);
        $this->assertNull($modelNull->getbranchDetails(7, 10, 0));
    }

    public function testGetbranchDetailsPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'branch details failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('branch details failed');

        $model->getbranchDetails(7, 10, 0);
    }

    public function testTotalActiveStudentsByBranchIdsReturnsCount(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'row' => (object) ['total' => 12],
            ],
        ]);

        $result = $model->totalActiveStudentsByBranchIds([1, 2, 3]);

        $this->assertSame(12, $result);
        $this->assertSame([
            'select', 'from', 'join', 'where', 'where_in', 'get',
        ], $this->callNames($db));
    }

    public function testTotalActiveStudentsByBranchIdsReturnsZeroForZeroTotal(): void
    {
        [$model] = $this->makeModel([
            'get' => [
                'row' => (object) ['total' => 0],
            ],
        ]);

        $this->assertSame(0, $model->totalActiveStudentsByBranchIds([]));
    }

    public function testTotalActiveStudentsByBranchIdsPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'student count failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('student count failed');

        $model->totalActiveStudentsByBranchIds([1]);
    }

    private function makeModel(array $dbConfig = []): array
    {
        return $this->instantiateModel(AdminModel::class, AdminModelDbFactory::make($dbConfig));
    }

    private function callNames(AdminModelQueryBuilderDouble $db): array
    {
        return array_map(static fn (array $call): string => $call['method'], $db->calls);
    }
}
