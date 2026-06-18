<?php
declare(strict_types=1);

require_once __DIR__ . '/BasePermissionControllerTest.php';
require_once APPPATH . 'controllers/api/permission/Menu.php';

final class MenuTest extends PermissionControllerBase
{
    public static function invalidMethodProvider(): array
    {
        return [
            ['index', 'POST'],
            ['addroles', 'GET'],
            ['editroles', 'GET'],
            ['rolestableList', 'POST'],
            ['getroleDropDown', 'POST'],
            ['addBranchPermission', 'GET'],
            ['getbranchPermissionData', 'POST'],
        ];
    }

    /**
     * @dataProvider invalidMethodProvider
     */
    public function testPublicMethodsRejectInvalidRequestMethod(string $method, string $requestMethod): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = $requestMethod;

        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), $method);
        $decoded = $this->assertJsonResponse($output, $thrown, $method . ' invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makePermissionController(Menu::class, $this->baseOptions());

        $this->assertInstanceOf(Menu::class, $controller);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->MenuModel);
    }

    public function testIndexReturnsRoleListForSuperadmin(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtData']['role'] = 'superadmin';

        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'index success');

        $this->assertCount(2, $decoded);
        $this->assertSame('Dashboard', $decoded[0]['label']);
    }

    public function testIndexReturnsEmptyRoleListWhenNoMenusExist(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtData']['role'] = 'superadmin';
        $options['MenuModel']['permissiondroupDown'] = [];

        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'index empty');

        $this->assertSame([], $decoded);
    }

    public function testIndexRejectsUnauthorizedRole(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtData']['role'] = 'admin';

        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'index unauthorized');

        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame(TRY_TO_UNAUTHORIZED_ACCESS, $decoded['msg']);
    }

    public function testIndexReturnsJwtAndDatabaseExceptions(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtExceptionMessage'] = 'invalid token';

        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'index jwt failure');
        $this->assertSame('invalid token', $decoded['message']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtData']['role'] = 'superadmin';
        $options['MenuModel_throws'] = ['permissiondroupDown' => 'menu query failed'];
        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'index exception');
        $this->assertSame('menu query failed', $decoded['message']);
    }

    public function testAddRolesCreatesRoleSuccessfully(): void
    {
        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $this->baseOptions()), 'addroles');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addroles success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Manager', $decoded['data']['name']);
        $this->assertSame(9, $decoded['data']['fk_admin_id']);
    }

    public function testAddRolesSupportsRoleCreatedForBranchStyleAdminPayload(): void
    {
        $capturedRole = null;
        $capturedAdmin = null;
        $options = $this->baseOptions();
        $options['MenuModel_callbacks']['addRole'] = static function (array $role, int $adminID) use (&$capturedRole, &$capturedAdmin): int {
            $capturedRole = $role;
            $capturedAdmin = $adminID;
            return 77;
        };

        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'addroles');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addroles branch admin');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(9, $capturedAdmin);
        $this->assertSame(0, $capturedRole['is_system']);
    }

    public function testAddRolesReturnsDuplicateForMissingNameAndDuplicateRole(): void
    {
        $options = $this->baseOptions();
        $options['post']['name'] = null;
        $options['MenuModel_callbacks']['addRole'] = static function (array $role, int $adminID): bool {
            return !empty($role['name']);
        };

        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'addroles');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addroles missing name');
        $this->assertSame('This role is already exist', $decoded['msg']);

        $options = $this->baseOptions();
        $options['MenuModel']['addRole'] = false;
        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'addroles');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addroles duplicate');
        $this->assertSame('This role is already exist', $decoded['msg']);
    }

    public function testAddRolesRejectsUnauthorizedRole(): void
    {
        $options = $this->baseOptions();
        $options['jwtData']['role'] = 'superadmin';

        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'addroles');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addroles unauthorized');

        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame(TRY_TO_UNAUTHORIZED_ACCESS, $decoded['msg']);
    }

    public function testAddRolesReturnsJwtAndDatabaseExceptions(): void
    {
        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'expired auth';

        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'addroles');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addroles jwt');
        $this->assertSame('expired auth', $decoded['message']);

        $options = $this->baseOptions();
        $options['MenuModel_throws'] = ['addRole' => 'insert failed'];
        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'addroles');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addroles exception');
        $this->assertSame('insert failed', $decoded['message']);
    }

    public function testEditRolesUpdatesRoleSuccessfully(): void
    {
        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $this->baseOptions()), 'editroles');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editroles success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Manager', $decoded['data'][0]['name']);
        $this->assertSame(1, $decoded['data'][0]['is_active']);
    }

    public function testEditRolesReturnsFailureForInvalidRoleIdAndDuplicateName(): void
    {
        $options = $this->baseOptions();
        $options['post']['role_id'] = null;
        $options['CommonModel_callbacks']['data_update'] = static function (string $table, array $setArray, array $where): bool {
            return !empty($where['id']);
        };

        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'editroles');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editroles invalid role');
        $this->assertSame('This role is already exist', $decoded['msg']);

        $options = $this->baseOptions();
        $options['CommonModel']['data_update'] = false;
        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'editroles');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editroles duplicate');
        $this->assertSame('This role is already exist', $decoded['msg']);
    }

    public function testEditRolesRejectsUnauthorizedRole(): void
    {
        $options = $this->baseOptions();
        $options['jwtData']['role'] = 'superadmin';

        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'editroles');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editroles unauthorized');

        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame(TRY_TO_UNAUTHORIZED_ACCESS, $decoded['msg']);
    }

    public function testEditRolesReturnsJwtAndDatabaseExceptions(): void
    {
        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'jwt failed';

        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'editroles');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editroles jwt');
        $this->assertSame('jwt failed', $decoded['message']);

        $options = $this->baseOptions();
        $options['CommonModel_throws'] = ['data_update' => 'update failed'];
        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'editroles');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editroles exception');
        $this->assertSame('update failed', $decoded['message']);
    }

    public function testRolesTableListReturnsRecords(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'rolestableList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'rolestableList success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);
    }

    public function testRolesTableListReturnsNoRecords(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['MenuModel']['getroletabelforAdmin'] = false;

        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'rolestableList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'rolestableList empty');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testRolesTableListRejectsUnauthorizedRole(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtData']['role'] = 'superadmin';

        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'rolestableList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'rolestableList unauthorized');

        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame(TRY_TO_UNAUTHORIZED_ACCESS, $decoded['msg']);
    }

    public function testRolesTableListReturnsJwtAndDatabaseExceptions(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtExceptionMessage'] = 'token missing';

        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'rolestableList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'rolestableList jwt');
        $this->assertSame('token missing', $decoded['message']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['MenuModel_throws'] = ['getroletabelforAdmin' => 'roles query failed'];
        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'rolestableList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'rolestableList exception');
        $this->assertSame('roles query failed', $decoded['message']);
    }

    public function testGetRoleDropDownReturnsDropdown(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'getroleDropDown');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getroleDropDown success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Manager', $decoded['data'][0]['label']);
    }

    public function testGetRoleDropDownReturnsEmptyDropdownAndNullAdminFilter(): void
    {
        $capturedAdminId = 0;
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtData']['ID'] = null;
        $options['MenuModel_callbacks']['getroleforAdmin'] = static function ($adminID) use (&$capturedAdminId): array {
            $capturedAdminId = $adminID;
            return [];
        };

        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'getroleDropDown');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getroleDropDown empty');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
        $this->assertNull($capturedAdminId);
    }

    public function testGetRoleDropDownReturnsJwtAndDatabaseExceptions(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtExceptionMessage'] = 'unauthorized';

        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'getroleDropDown');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getroleDropDown jwt');
        $this->assertSame('unauthorized', $decoded['message']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['MenuModel_throws'] = ['getroleforAdmin' => 'dropdown failed'];
        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'getroleDropDown');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getroleDropDown exception');
        $this->assertSame('dropdown failed', $decoded['message']);
    }

    public function testAddBranchPermissionAssignsPermissionsSuccessfully(): void
    {
        $options = $this->baseOptions();
        $options['CommonModel_callbacks']['data_insert'] = static function (string $table, array $payload) {
            if ($table === 'menu_permission') {
                return 501;
            }

            return true;
        };

        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'addBranchPermission');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addBranchPermission success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(7, $decoded['data'][0]['role_id']);
    }

    public function testAddBranchPermissionSupportsMultiplePermissionsAndUpdatesExistingAssignments(): void
    {
        $addPermissionCalls = 0;
        $menuInserts = 0;
        $submenuInserts = 0;
        $options = $this->baseOptions();
        $options['post']['permission'][] = [
            'menu_id' => 12,
            'submenu' => [
                ['submenu_id' => 103, 'view' => true],
            ],
        ];
        $options['MenuModel_callbacks']['addpermission'] = static function (int $adminID, int $roleID) use (&$addPermissionCalls): bool {
            $addPermissionCalls++;
            return true;
        };
        $options['CommonModel_callbacks']['data_insert'] = static function (string $table, array $payload) use (&$menuInserts, &$submenuInserts) {
            if ($table === 'menu_permission') {
                $menuInserts++;
                return 600 + $menuInserts;
            }

            if ($table === 'submenu_permission') {
                $submenuInserts++;
                return true;
            }

            return false;
        };

        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'addBranchPermission');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addBranchPermission multi');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(1, $addPermissionCalls);
        $this->assertSame(2, $menuInserts);
        $this->assertSame(3, $submenuInserts);
    }

    public function testAddBranchPermissionValidatesMissingPayloadAndPermissionArray(): void
    {
        $options = $this->baseOptions();
        $options['post'] = [];

        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'addBranchPermission');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addBranchPermission empty payload');
        $this->assertSame('please enter all required field', $decoded['msg']);

        $options = $this->baseOptions();
        unset($options['post']['permission']);
        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'addBranchPermission');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addBranchPermission missing permissions');
        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);

        $options = $this->baseOptions();
        $options['post']['permission'] = [];
        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'addBranchPermission');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addBranchPermission empty permissions');
        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
    }

    public function testAddBranchPermissionReturnsFailureForInvalidRoleOrFailedInsert(): void
    {
        $options = $this->baseOptions();
        $options['post']['role_id'] = null;
        $options['CommonModel_callbacks']['data_insert'] = static function (string $table, array $payload) {
            if ($table === 'menu_permission') {
                return false;
            }

            return false;
        };

        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'addBranchPermission');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addBranchPermission invalid role');
        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);

        $options = $this->baseOptions();
        $options['CommonModel_callbacks']['data_insert'] = static function (string $table, array $payload) {
            if ($table === 'menu_permission') {
                return 500;
            }

            return false;
        };
        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'addBranchPermission');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addBranchPermission failed submenu');
        $this->assertSame('failed', $decoded['Status']);
    }

    public function testAddBranchPermissionRejectsUnauthorizedRole(): void
    {
        $options = $this->baseOptions();
        $options['jwtData']['role'] = 'superadmin';

        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'addBranchPermission');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addBranchPermission unauthorized');

        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame('Try To unauthorized Access', $decoded['msg']);
    }

    public function testAddBranchPermissionReturnsJwtAndDatabaseExceptions(): void
    {
        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'permission token failed';

        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'addBranchPermission');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addBranchPermission jwt');
        $this->assertSame('permission token failed', $decoded['message']);

        $options = $this->baseOptions();
        $options['MenuModel_throws'] = ['addpermission' => 'permission reset failed'];
        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'addBranchPermission');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addBranchPermission exception');
        $this->assertSame('permission reset failed', $decoded['message']);
    }

    public function testGetBranchPermissionDataReturnsPermissionsWithSubmenus(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'getbranchPermissionData');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getbranchPermissionData success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);
        $this->assertCount(2, $decoded['data'][0]['submenu']);
        $this->assertSame([], $decoded['data'][1]['submenu']);
    }

    public function testGetBranchPermissionDataReturnsNoPermissionsForInvalidRole(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['get']['role_id'] = null;
        $options['MenuModel_callbacks']['getmenupermission'] = static function ($roleID, $adminID): bool {
            return !empty($roleID);
        };

        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'getbranchPermissionData');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getbranchPermissionData invalid role');
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['MenuModel']['getmenupermission'] = false;
        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'getbranchPermissionData');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getbranchPermissionData empty');
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testGetBranchPermissionDataRejectsUnauthorizedRole(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtData']['role'] = 'superadmin';

        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'getbranchPermissionData');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getbranchPermissionData unauthorized');

        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame('Try To unauthorized Access', $decoded['msg']);
    }

    public function testGetBranchPermissionDataReturnsJwtAndDatabaseExceptions(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtExceptionMessage'] = 'branch token failed';

        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'getbranchPermissionData');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getbranchPermissionData jwt');
        $this->assertSame('branch token failed', $decoded['message']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['MenuModel_throws'] = ['getSubmenu' => 'submenu query failed'];
        [$output, $thrown] = $this->invokeController($this->makePermissionController(Menu::class, $options), 'getbranchPermissionData');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getbranchPermissionData exception');
        $this->assertSame('submenu query failed', $decoded['message']);
    }

    private function baseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer permission-token'],
            'jwtData' => ['role' => 'admin', 'ID' => 9, 'branchID' => 4, 'active_session' => 2025],
            'get' => [
                'role_id' => 7,
            ],
            'post' => [
                'name' => 'Manager',
                'status' => 1,
                'role_id' => 7,
                'permission' => [
                    [
                        'menu_id' => 10,
                        'submenu' => [
                            ['submenu_id' => 101, 'add' => true, 'edit' => true, 'view' => true],
                            ['submenu_id' => 102, 'delete' => true, 'view' => true],
                        ],
                    ],
                ],
            ],
            'MenuModel' => [
                'permissiondroupDown' => [
                    ['value' => 1, 'label' => 'Dashboard'],
                    ['value' => 2, 'label' => 'Users'],
                ],
                'addRole' => 7,
                'getroletabelforAdmin' => [
                    ['id' => 7, 'name' => 'Manager', 'is_active' => 1],
                    ['id' => 8, 'name' => 'Operator', 'is_active' => 1],
                ],
                'getroleforAdmin' => [
                    ['value' => 7, 'label' => 'Manager'],
                ],
                'addpermission' => true,
                'getmenupermission' => [
                    ['id' => 201, 'menu_id' => 10],
                    ['id' => 202, 'menu_id' => 11],
                ],
            ],
            'MenuModel_callbacks' => [
                'getSubmenu' => static function (int $permissionId) {
                    if ($permissionId === 201) {
                        return [
                            ['sub_menu_id' => 101, 'add_permission' => 1, 'update_permission' => 1, 'delete_permission' => 0, 'view_permission' => 1],
                            ['sub_menu_id' => 102, 'add_permission' => 0, 'update_permission' => 0, 'delete_permission' => 1, 'view_permission' => 1],
                        ];
                    }

                    return false;
                },
            ],
            'CommonModel' => [
                'data_update' => true,
            ],
        ];
    }
}
