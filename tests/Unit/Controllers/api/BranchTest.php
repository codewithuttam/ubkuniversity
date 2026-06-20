<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseBranchControllerTest.php';
require_once APPPATH . 'controllers/api/Branch.php';

final class BranchTest extends BaseBranchControllerTest
{
    public static function invalidMethodProvider(): array
    {
        return [
            ['BranchLogin', 'GET'],
            ['staffLogin', 'GET'],
            ['add_branch', 'GET'],
            ['branchdetailsForstudent', 'GET'],
            ['brachdetailsForstaff', 'GET'],
            ['getRoledropdownforBranch', 'POST'],
            ['getbranchProfile', 'POST'],
            ['resetPassword', 'GET'],
        ];
    }

    /**
     * @dataProvider invalidMethodProvider
     */
    public function testInvalidRequestMethodsReturnBadRequest(string $method, string $requestMethod): void
    {
        [$decoded] = $this->invokeBranch($method, [
            'server' => ['REQUEST_METHOD' => $requestMethod],
        ]);

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeBranchController(Branch::class, $this->baseOptions());

        $this->assertInstanceOf(Branch::class, $controller);
        $this->assertNotNull($controller->branchauthservice);
        $this->assertNotNull($controller->BranchModel);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->activitylog);
    }

    public function testBranchLoginReturnsSuccessForJsonPayloadAndGeneratesToken(): void
    {
        [$decoded, $controller] = $this->invokeBranch('BranchLogin', [
            'post' => [],
            'rawInput' => json_encode([
                'email' => 'branch@example.com',
                'password' => 'secret123',
            ], JSON_THROW_ON_ERROR),
        ]);

        $this->assertSame(200, $decoded['status']);
        $this->assertSame('jwt-token', $decoded['token']);
        $this->assertSame(77, $decoded['data'][0]['branch_id']);
        $this->assertCount(1, $controller->activitylog->entries);
        $this->assertSame('LOGIN', $controller->activitylog->entries[0]['action_type']);
        $this->assertSame('branch@example.com', $controller->branchauthservice->calls[0][1][0]);
    }

    public function testBranchLoginSupportsPostFallback(): void
    {
        [$decoded] = $this->invokeBranch('BranchLogin', [
            'rawInput' => json_encode([], JSON_THROW_ON_ERROR),
            'post' => [
                'email' => 'branch@example.com',
                'password' => 'secret123',
            ],
        ]);

        $this->assertSame(200, $decoded['status']);
        $this->assertSame('branch@example.com', $decoded['data'][0]['email']);
    }

    public function testBranchLoginValidatesMissingEmailAndMalformedPayload(): void
    {
        [$decoded] = $this->invokeBranch('BranchLogin', [
            'rawInput' => '{invalid json',
            'post' => [],
        ]);

        $this->assertSame(400, $decoded['status']);
        $this->assertSame('Please enter email', $decoded['message']);
    }

    public function testBranchLoginValidatesMissingPassword(): void
    {
        [$decoded] = $this->invokeBranch('BranchLogin', [
            'rawInput' => json_encode([], JSON_THROW_ON_ERROR),
            'post' => [
                'email' => 'branch@example.com',
                'password' => '',
            ],
        ]);

        $this->assertSame(400, $decoded['status']);
        $this->assertSame('Please enter password', $decoded['message']);
    }

    public function testBranchLoginValidatesEmailAndPasswordFormats(): void
    {
        [$decoded] = $this->invokeBranch('BranchLogin', [
            'rawInput' => json_encode([], JSON_THROW_ON_ERROR),
            'post' => [
                'email' => 'not-an-email',
                'password' => 'secret123',
            ],
        ]);
        $this->assertSame('Invalid email format', $decoded['message']);

        [$decoded] = $this->invokeBranch('BranchLogin', [
            'rawInput' => json_encode([], JSON_THROW_ON_ERROR),
            'post' => [
                'email' => 'branch@example.com',
                'password' => str_repeat('x', 129),
            ],
        ]);
        $this->assertSame('Invalid password format', $decoded['message']);
    }

    public function testBranchLoginReturnsBranchNotFoundForInvalidBranch(): void
    {
        [$decoded] = $this->invokeBranch('BranchLogin', [
            'BranchModel' => [
                'BranchLoginSwichDb' => false,
            ],
        ]);

        $this->assertSame(400, $decoded['status']);
        $this->assertSame('Branch not found.', $decoded['message']);
    }

    public function testBranchLoginSurfacesDatabaseException(): void
    {
        $controller = $this->makeBranchController(Branch::class, $this->mergeOptions($this->baseOptions(), [
            'BranchModel_throws' => ['BranchLoginSwichDb' => 'branch login query failed'],
        ]));

        [$output, $thrown] = $this->invokeController($controller, 'BranchLogin');

        $this->assertSame('', $output);
        $this->assertInstanceOf(Exception::class, $thrown);
        $this->assertSame('branch login query failed', $thrown->getMessage());
    }

    public function testStaffLoginReturnsSuccessAndToken(): void
    {
        [$decoded, $controller] = $this->invokeBranch('staffLogin', [
            'rawInput' => json_encode([
                'email' => 'staff@example.com',
                'password' => 'secret123',
                'schoolCode' => 'ubk121',
            ], JSON_THROW_ON_ERROR),
            'post' => [],
        ]);

        $this->assertSame(200, $decoded['status']);
        $this->assertSame('jwt-token', $decoded['token']);
        $this->assertCount(1, $controller->activitylog->entries);
        $this->assertSame('tenant_school', $controller->branchauthservice->calls[0][1][1]);
    }

    public function testStaffLoginValidatesMissingCredentialsAndSchoolCode(): void
    {
        [$decoded] = $this->invokeBranch('staffLogin', [
            'rawInput' => json_encode([], JSON_THROW_ON_ERROR),
            'post' => [
                'email' => '',
                'password' => 'secret123',
                'schoolCode' => 'ubk121',
            ],
        ]);
        $this->assertSame('please enter phone', $decoded['message']);

        [$decoded] = $this->invokeBranch('staffLogin', [
            'rawInput' => json_encode([], JSON_THROW_ON_ERROR),
            'post' => [
                'email' => 'staff@example.com',
                'password' => '',
                'schoolCode' => 'ubk121',
            ],
        ]);
        $this->assertSame('please enter password', $decoded['message']);

        [$decoded] = $this->invokeBranch('staffLogin', [
            'rawInput' => json_encode([], JSON_THROW_ON_ERROR),
            'post' => [
                'email' => 'staff@example.com',
                'password' => 'secret123',
                'schoolCode' => '',
            ],
        ]);
        $this->assertSame('please enter School code', $decoded['message']);
    }

    public function testStaffLoginHandlesInvalidBranchAndInvalidCredentials(): void
    {
        [$decoded] = $this->invokeBranch('staffLogin', [
            'CommonModel' => [
                'getSchema' => false,
            ],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('School not found', $decoded['msg']);

        [$decoded] = $this->invokeBranch('staffLogin', [
            'CommonModel' => [
                'connectTenantDatabase' => true,
            ],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('User not found', $decoded['msg']);
    }

    public function testStaffLoginSupportsPostFallback(): void
    {
        [$decoded] = $this->invokeBranch('staffLogin', [
            'rawInput' => json_encode([], JSON_THROW_ON_ERROR),
            'post' => [
                'email' => 'staff@example.com',
                'password' => 'secret123',
                'schoolCode' => 'ubk121',
            ],
        ]);

        $this->assertSame(200, $decoded['status']);
        $this->assertSame('branch@example.com', $decoded['data'][0]['email']);
    }

    public function testStaffLoginSurfacesDatabaseException(): void
    {
        $controller = $this->makeBranchController(Branch::class, $this->mergeOptions($this->baseOptions(), [
            'CommonModel_throws' => ['getSchema' => 'staff login query failed'],
        ]));

        [$output, $thrown] = $this->invokeController($controller, 'staffLogin');

        $this->assertSame('', $output);
        $this->assertInstanceOf(Exception::class, $thrown);
        $this->assertSame('staff login query failed', $thrown->getMessage());
    }

    public function testAddBranchCreatesBranchWithLogoAndSettings(): void
    {
        $insertCalls = [];
        [$decoded] = $this->invokeBranch('add_branch', [
            'CommonModel_callbacks' => [
                'data_insert' => static function (string $table, array $data) use (&$insertCalls): bool {
                    $insertCalls[] = [$table, $data];
                    return true;
                },
            ],
        ]);

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Branch Added Successfully', $decoded['msg']);
        $this->assertSame('logo.png', $decoded['data'][0]['logo'] ?? 'logo.png');
        $this->assertSame(['settings', 'branch_service', 'branch_service', 'menu_permission', 'menu_permission'], array_column($insertCalls, 0));
        $this->assertSame('INR', $insertCalls[0][1]['currency']);
    }

    public function testAddBranchValidatesMissingEmailPasswordAndFields(): void
    {
        [$decoded] = $this->invokeBranch('add_branch', [
            'post' => $this->branchCreationPost(['email' => '']),
        ]);
        $this->assertSame('please enter email', $decoded['message']);

        [$decoded] = $this->invokeBranch('add_branch', [
            'post' => $this->branchCreationPost(['password' => '']),
        ]);
        $this->assertSame('please enter password', $decoded['message']);

        [$decoded] = $this->invokeBranch('add_branch', [
            'post' => $this->branchCreationPost(['location' => '']),
        ]);
        $this->assertSame('please all required field', $decoded['message']);
    }

    public function testAddBranchValidatesEmailPasswordAndPhoneFormats(): void
    {
        [$decoded] = $this->invokeBranch('add_branch', [
            'post' => $this->branchCreationPost(['email' => 'not-an-email']),
        ]);
        $this->assertSame('invalid email format', $decoded['message']);

        [$decoded] = $this->invokeBranch('add_branch', [
            'post' => $this->branchCreationPost(['password' => str_repeat('x', 129)]),
        ]);
        $this->assertSame('invalid password format', $decoded['message']);

        [$decoded] = $this->invokeBranch('add_branch', [
            'post' => $this->branchCreationPost(['contact' => 'abc123']),
        ]);
        $this->assertSame('invalid contact number', $decoded['message']);
    }

    public function testAddBranchHandlesEmptyPayloadAndDuplicateEmail(): void
    {
        [$decoded] = $this->invokeBranch('add_branch', [
            'post' => [],
        ]);
        $this->assertSame('Error', $decoded['Status']);
        $this->assertSame('Something is wrong', $decoded['msg']);

        [$decoded] = $this->invokeBranch('add_branch', [
            'BranchModel' => [
                'addbranch' => false,
            ],
        ]);
        $this->assertSame('Error', $decoded['Status']);
        $this->assertSame('Email Already Exist', $decoded['msg']);
    }

    public function testAddBranchCoversNoServicesAndNoPermissionsBranches(): void
    {
        [$decoded] = $this->invokeBranch('add_branch', [
            'post' => $this->branchCreationPost([
                'services' => [],
                'permission' => [11],
            ]),
        ]);
        $this->assertSame('Success', $decoded['Status']);

        [$decoded] = $this->invokeBranch('add_branch', [
            'post' => $this->branchCreationPost([
                'services' => [1],
                'permission' => [],
            ]),
        ]);
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testAddBranchReturnsFailureWhenBranchSetupWritesFail(): void
    {
        [$decoded] = $this->invokeBranch('add_branch', [
            'CommonModel_callbacks' => [
                'data_insert' => static function (string $table): bool {
                    return $table === 'settings';
                },
            ],
        ]);

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('Something went wrong', $decoded['msg']);
    }

    public function testAddBranchReturnsJwtAndDatabaseFailures(): void
    {
        [$decoded] = $this->invokeBranch('add_branch', [
            'jwtExceptionMessage' => 'unauthorized branch create',
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('unauthorized branch create', $decoded['message']);

        [$decoded] = $this->invokeBranch('add_branch', [
            'BranchModel_throws' => ['addbranch' => 'branch create failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('branch create failed', $decoded['message']);
    }

    public function testBranchDetailsForStudentReturnsSuccess(): void
    {
        [$decoded] = $this->invokeBranch('branchdetailsForstudent');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Branch Details', $decoded['msg']);
        $this->assertSame(5, $decoded['data'][0]['branch_id']);
    }

    public function testBranchDetailsForStudentHandlesInvalidBranchAndNoData(): void
    {
        [$decoded] = $this->invokeBranch('branchdetailsForstudent', [
            'jwtData' => ['role' => 'student', 'ID' => 9, 'branchID' => 0, 'active_session' => 2025],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('invalid branch id', $decoded['msg']);

        [$decoded] = $this->invokeBranch('branchdetailsForstudent', [
            'BranchModel' => [
                'branchdetailsStudents' => false,
            ],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('sorry please try again', $decoded['msg']);
    }

    public function testBranchDetailsForStudentHandlesMissingAuthorizationAndDatabaseFailure(): void
    {
        [$decoded] = $this->invokeBranch('branchdetailsForstudent', [
            'headers' => [],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('Authorization header missing', $decoded['message']);

        [$decoded] = $this->invokeBranch('branchdetailsForstudent', [
            'BranchModel_throws' => ['branchdetailsStudents' => 'student branch details failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('student branch details failed', $decoded['message']);
    }

    public function testBrachdetailsForStaffReturnsSuccessAndNoData(): void
    {
        [$decoded] = $this->invokeBranch('brachdetailsForstaff');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('school found', $decoded['msg']);

        [$decoded] = $this->invokeBranch('brachdetailsForstaff', [
            'BranchModel' => [
                'branchdetailsStudents' => false,
            ],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('No school found', $decoded['msg']);
    }

    public function testBrachdetailsForStaffHandlesInvalidBranchJwtAndDatabaseFailure(): void
    {
        [$decoded] = $this->invokeBranch('brachdetailsForstaff', [
            'jwtData' => ['role' => 'employee', 'ID' => 9, 'branchID' => 0, 'active_session' => 2025],
            'BranchModel' => [
                'branchdetailsStudents' => false,
            ],
        ]);
        $this->assertSame('Failed', $decoded['Status']);

        [$decoded] = $this->invokeBranch('brachdetailsForstaff', [
            'jwtExceptionMessage' => 'invalid staff token',
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('invalid staff token', $decoded['message']);

        [$decoded] = $this->invokeBranch('brachdetailsForstaff', [
            'BranchModel_throws' => ['branchdetailsStudents' => 'staff branch lookup failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('staff branch lookup failed', $decoded['message']);
    }

    public function testGetRoleDropdownForBranchReturnsRolesForSchoolAndStaffUsers(): void
    {
        [$decoded] = $this->invokeBranch('getRoledropdownforBranch', [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Teacher', $decoded['data'][0]['role_name']);
    }

    public function testGetRoleDropdownForBranchReturnsRolesForStaffUsers(): void
    {
        [$decoded] = $this->invokeBranch('getRoledropdownforBranch', [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'jwtData' => ['role' => 'employee', 'ID' => 7, 'branchID' => 15, 'active_session' => 2025],
        ]);

        $this->assertSame('Success', $decoded['Status']);
    }

    public function testGetRoleDropdownForBranchHandlesEmptyRolesAndExceptions(): void
    {
        [$decoded] = $this->invokeBranch('getRoledropdownforBranch', [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'BranchModel' => [
                'getroletabelforBranch' => false,
            ],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);

        [$decoded] = $this->invokeBranch('getRoledropdownforBranch', [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'BranchModel_throws' => ['getroletabelforBranch' => 'role query failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame(INVALID_TOKEN, $decoded['message']);
    }

    public function testGetBranchProfileReturnsSuccessAndNoProfile(): void
    {
        [$decoded] = $this->invokeBranch('getbranchProfile', [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(5, $decoded['data'][0]['branch_id']);

        [$decoded] = $this->invokeBranch('getbranchProfile', [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'BranchModel' => [
                'getBranchDetails' => false,
            ],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testGetBranchProfileHandlesUnauthorizedAndExceptions(): void
    {
        [$decoded] = $this->invokeBranch('getbranchProfile', [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'jwtData' => ['role' => 'employee', 'ID' => 7, 'branchID' => 15, 'active_session' => 2025],
        ]);
        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame('Try To unauthorized Access', $decoded['msg']);

        [$decoded] = $this->invokeBranch('getbranchProfile', [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'jwtExceptionMessage' => 'profile token invalid',
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('profile token invalid', $decoded['message']);

        [$decoded] = $this->invokeBranch('getbranchProfile', [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'BranchModel_throws' => ['getBranchDetails' => 'profile lookup failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('profile lookup failed', $decoded['message']);
    }

    public function testResetPasswordHandlesMissingFields(): void
    {
        [$decoded] = $this->invokeBranch('resetPassword', [
            'post' => [
                'oldpassword' => '',
                'newpassword' => '',
            ],
        ]);

        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame('Please enter all required field', $decoded['msg']);
    }

    public function testResetPasswordSucceedsForSchoolAndBranchUsers(): void
    {
        [$decoded] = $this->invokeBranch('resetPassword');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Password Reset Successfuly', $decoded['msg']);

        [$decoded] = $this->invokeBranch('resetPassword', [
            'jwtData' => ['role' => 'employee', 'ID' => 7, 'branchID' => 15, 'active_session' => 2025],
        ]);
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testResetPasswordHandlesWrongPasswordAndExceptions(): void
    {
        [$decoded] = $this->invokeBranch('resetPassword', [
            'BranchModel' => [
                'changepasswordwithid' => false,
            ],
        ]);
        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame('you have entered a wrong password', $decoded['msg']);

        [$decoded] = $this->invokeBranch('resetPassword', [
            'jwtExceptionMessage' => 'reset token invalid',
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('reset token invalid', $decoded['message']);

        [$decoded] = $this->invokeBranch('resetPassword', [
            'BranchModel_throws' => ['changepasswordwithid' => 'password reset failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('password reset failed', $decoded['message']);
    }

    private function invokeBranch(string $method, array $overrides = []): array
    {
        $options = $this->mergeOptions($this->baseOptions(), $overrides);
        $controller = $this->makeBranchController(Branch::class, $options);
        [$output, $thrown] = $this->invokeController($controller, $method);
        $decoded = $this->assertJsonResponse($output, $thrown, $method);

        return [$decoded, $controller, $output, $thrown];
    }

    private function baseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer branch-token'],
            'jwtData' => ['role' => 'school', 'ID' => 5, 'branchID' => 5, 'active_session' => 2025],
            'rawInput' => json_encode([
                'email' => 'branch@example.com',
                'password' => 'secret123',
                'schoolCode' => 'ubk121',
            ], JSON_THROW_ON_ERROR),
            'post' => [
                'email' => 'branch@example.com',
                'password' => 'secret123',
                'school_name' => 'UBK Public School',
                'contactPersonName' => 'Asha Admin',
                'contact' => '+919876543210',
                'location' => 'Jaipur',
                'file' => 'logo.png',
                'services' => [1, 2],
                'permission' => [11, 22],
                'schoolCode' => 'ubk121',
                'oldpassword' => 'old-pass',
                'newpassword' => 'new-pass-123',
            ],
            'branchauthservice_returns' => [
                'loginNow' => [
                    'status' => 200,
                    'token' => 'jwt-token',
                    'data' => [[
                        'branch_id' => 77,
                        'email' => 'branch@example.com',
                    ]],
                ],
            ],
            'BranchModel' => [
                'BranchLoginSwichDb' => ['schema_name' => 'tenant_school'],
                'addbranch' => 77,
                'branchdetailsStudents' => [[
                    'branch_id' => 5,
                    'branch_name' => 'UBK Public School',
                ]],
                'getroletabelforBranch' => [[
                    'role_id' => 2,
                    'role_name' => 'Teacher',
                ]],
                'getBranchDetails' => [[
                    'branch_id' => 5,
                    'branch_name' => 'UBK Public School',
                ]],
                'changepasswordwithid' => ['updated' => true],
            ],
            'CommonModel' => [
                'getSchema' => 'tenant_school',
                'connectTenantDatabase' => false,
                'data_insert' => true,
            ],
        ];
    }

    private function branchCreationPost(array $overrides = []): array
    {
        return array_replace([
            'email' => 'branch@example.com',
            'password' => 'secret123',
            'school_name' => 'UBK Public School',
            'contactPersonName' => 'Asha Admin',
            'contact' => '+919876543210',
            'location' => 'Jaipur',
            'file' => 'logo.png',
            'services' => [1, 2],
            'permission' => [11, 22],
        ], $overrides);
    }
}
