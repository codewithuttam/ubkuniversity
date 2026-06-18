<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseStaffControllerTest.php';
require_once APPPATH . 'controllers/api/staff/Login.php';

final class LoginTest extends StaffControllerBase
{
    public static function invalidMethodProvider(): array
    {
        return [
            ['staffLogin'],
            ['checkstaffwithemail'],
            ['forgotPassword'],
            ['resetPassword'],
        ];
    }

    /**
     * @dataProvider invalidMethodProvider
     */
    public function testPublicMethodsRejectInvalidRequestMethod(string $method): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), $method);
        $decoded = $this->assertJsonResponse($output, $thrown, $method . ' invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeStaffController(Login::class, $this->baseOptions());

        $this->assertInstanceOf(Login::class, $controller);
        $this->assertNotNull($controller->StaffModel);
        $this->assertNotNull($controller->CommonModel);
    }

    public function testStaffLoginValidatesMissingPhonePasswordAndSchoolCode(): void
    {
        $options = $this->baseOptions();
        $options['rawInput'] = json_encode(['password' => 'secret123', 'schoolCode' => 'alpha'], JSON_THROW_ON_ERROR);

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), 'staffLogin');
        $decoded = $this->assertJsonResponse($output, $thrown, 'staffLogin missing phone');
        $this->assertSame('please enter phone', $decoded['message']);

        $options['rawInput'] = json_encode(['phone' => '9876543210', 'schoolCode' => 'alpha'], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), 'staffLogin');
        $decoded = $this->assertJsonResponse($output, $thrown, 'staffLogin missing password');
        $this->assertSame('please enter password', $decoded['message']);

        $options['rawInput'] = json_encode(['phone' => '9876543210', 'password' => 'secret123'], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), 'staffLogin');
        $decoded = $this->assertJsonResponse($output, $thrown, 'staffLogin missing school code');
        $this->assertSame('please enter School code', $decoded['message']);
    }

    public function testStaffLoginSupportsMalformedPayloadFallbackToPost(): void
    {
        $options = $this->baseOptions();
        $options['rawInput'] = '{bad-json';
        $options['post'] = [
            'phone' => '9876543210',
            'password' => 'secret123',
            'schoolCode' => 'alpha',
        ];

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), 'staffLogin');
        $decoded = $this->assertJsonResponse($output, $thrown, 'staffLogin malformed payload');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('staff-generated-token', $decoded['authToken']);
    }

    public function testStaffLoginSupportsValidUsernameAndEmailCredentials(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $this->baseOptions()), 'staffLogin');
        $decoded = $this->assertJsonResponse($output, $thrown, 'staffLogin username success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertArrayHasKey('authToken', $decoded);
        $this->assertArrayHasKey('data', $decoded);
        $this->assertArrayNotHasKey('password', $decoded['data'][0]);
        $this->assertSame('Login Successful', $decoded['msg']);
        $this->assertSame(55, $GLOBALS['staff_generated_tokens'][0]['ID']);

        $capturedPhone = null;
        $options = $this->baseOptions();
        $options['rawInput'] = json_encode([
            'phone' => 'staff@example.com',
            'password' => 'secret123',
            'schoolCode' => 'alpha',
        ], JSON_THROW_ON_ERROR);
        $options['StaffModel_callbacks']['staffLoginApi'] = static function (string $phone) use (&$capturedPhone): array {
            $capturedPhone = $phone;

            return [[
                'id' => 55,
                'fk_branchID' => 7,
                'fk_roleid' => 3,
                'session_id' => 2025,
                'password' => password_hash('secret123', PASSWORD_DEFAULT),
                'status' => 'Active',
            ]];
        };

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), 'staffLogin');
        $decoded = $this->assertJsonResponse($output, $thrown, 'staffLogin email success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('staff@example.com', $capturedPhone);
    }

    public function testStaffLoginReturnsSchoolTenantUserAndPasswordFailures(): void
    {
        $options = $this->baseOptions();
        $options['CommonModel']['getSchema'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), 'staffLogin');
        $decoded = $this->assertJsonResponse($output, $thrown, 'staffLogin school not found');
        $this->assertSame('School not found', $decoded['msg']);

        $options = $this->baseOptions();
        $options['CommonModel']['connectTenantDatabase'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), 'staffLogin');
        $decoded = $this->assertJsonResponse($output, $thrown, 'staffLogin tenant failure');
        $this->assertSame('Unable to connect school database', $decoded['msg']);

        $options = $this->baseOptions();
        $options['StaffModel']['staffLoginApi'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), 'staffLogin');
        $decoded = $this->assertJsonResponse($output, $thrown, 'staffLogin user not found');
        $this->assertSame('User not found', $decoded['msg']);

        $options = $this->baseOptions();
        $options['rawInput'] = json_encode([
            'phone' => '9876543210',
            'password' => 'wrong-password',
            'schoolCode' => 'alpha',
        ], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), 'staffLogin');
        $decoded = $this->assertJsonResponse($output, $thrown, 'staffLogin wrong password');
        $this->assertSame('Incorrect password', $decoded['msg']);
    }

    public function testStaffLoginReturnsJwtGenerationAndDatabaseExceptions(): void
    {
        $options = $this->baseOptions();
        $options['jwtGenerateExceptionMessage'] = 'token generation failed';

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), 'staffLogin');
        $decoded = $this->assertJsonResponse($output, $thrown, 'staffLogin token exception');
        $this->assertSame('token generation failed', $decoded['message']);

        $options = $this->baseOptions();
        $options['CommonModel_throws'] = ['getSchema' => 'schema query failed'];
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), 'staffLogin');
        $decoded = $this->assertJsonResponse($output, $thrown, 'staffLogin schema exception');
        $this->assertSame('schema query failed', $decoded['message']);
    }

    public function testCheckStaffWithEmailReturnsSuccessFailureAndFallbackCases(): void
    {
        $options = $this->baseOptions();
        $options['rawInput'] = json_encode(['email' => 'staff@example.com'], JSON_THROW_ON_ERROR);

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), 'checkstaffwithemail');
        $decoded = $this->assertJsonResponse($output, $thrown, 'checkstaffwithemail success');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('All Data Here', $decoded['msg']);

        $options['rawInput'] = json_encode(['email' => 'invalid-format'], JSON_THROW_ON_ERROR);
        $options['StaffModel']['usernumbercheck'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), 'checkstaffwithemail');
        $decoded = $this->assertJsonResponse($output, $thrown, 'checkstaffwithemail invalid format');
        $this->assertSame('No user present', $decoded['msg']);

        $options['rawInput'] = json_encode([], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), 'checkstaffwithemail');
        $decoded = $this->assertJsonResponse($output, $thrown, 'checkstaffwithemail empty email');
        $this->assertSame('No user present', $decoded['msg']);

        $options = $this->baseOptions();
        $options['rawInput'] = '{bad-json';
        $options['post'] = ['email' => 'staff@example.com'];
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), 'checkstaffwithemail');
        $decoded = $this->assertJsonResponse($output, $thrown, 'checkstaffwithemail post fallback');
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testCheckStaffWithEmailReturnsDatabaseException(): void
    {
        $options = $this->baseOptions();
        $options['StaffModel_throws'] = ['usernumbercheck' => 'email lookup failed'];

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), 'checkstaffwithemail');
        $decoded = $this->assertJsonResponse($output, $thrown, 'checkstaffwithemail exception');

        $this->assertSame('email lookup failed', $decoded['message']);
    }

    public function testForgotPasswordValidatesRequiredFieldsAndMismatch(): void
    {
        $options = $this->baseOptions();
        $options['rawInput'] = json_encode([], JSON_THROW_ON_ERROR);
        $options['post'] = [];

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), 'forgotPassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'forgotPassword required');
        $this->assertSame('Please enter all required field', $decoded['msg']);

        $options['rawInput'] = json_encode([
            'email' => 'staff@example.com',
            'newpassword' => 'secret123',
            'confirmpassword' => 'secret124',
        ], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), 'forgotPassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'forgotPassword mismatch');
        $this->assertSame('Password not matched', $decoded['msg']);
    }

    public function testForgotPasswordReturnsSuccessFailureAndPostFallback(): void
    {
        $capturedPassword = null;
        $options = $this->baseOptions();
        $options['StaffModel_callbacks']['changepassword'] = static function (string $email, array $payload) use (&$capturedPassword): array {
            $capturedPassword = $payload['password'] ?? null;
            return ['updated' => true, 'email' => $email];
        };

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), 'forgotPassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'forgotPassword success');
        $this->assertSame('Password Reset Successfuly', $decoded['msg']);
        $this->assertNotSame('secret123', $capturedPassword);

        $options = $this->baseOptions();
        $options['StaffModel']['changepassword'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), 'forgotPassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'forgotPassword failure');
        $this->assertSame('sorry please try again', $decoded['msg']);

        $options = $this->baseOptions();
        $options['rawInput'] = '{bad-json';
        $options['post'] = [
            'email' => 'staff@example.com',
            'newpassword' => 'secret123',
            'confirmpassword' => 'secret123',
        ];
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), 'forgotPassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'forgotPassword post fallback');
        $this->assertSame('Password Reset Successfuly', $decoded['msg']);
    }

    public function testForgotPasswordReturnsDatabaseException(): void
    {
        $options = $this->baseOptions();
        $options['StaffModel_throws'] = ['changepassword' => 'mail service failed'];

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), 'forgotPassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'forgotPassword exception');

        $this->assertSame('mail service failed', $decoded['message']);
    }

    public function testResetPasswordValidatesRequiredFieldsAndMismatch(): void
    {
        $options = $this->baseOptions();
        $options['rawInput'] = json_encode([], JSON_THROW_ON_ERROR);
        $options['post'] = [];

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), 'resetPassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'resetPassword required');
        $this->assertSame('Please enter all required field', $decoded['msg']);

        $options['rawInput'] = json_encode([
            'oldpassword' => 'old-secret',
            'newpassword' => 'secret123',
            'confirmpassword' => 'secret124',
        ], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), 'resetPassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'resetPassword mismatch');
        $this->assertSame('New password and confrim password should be same', $decoded['msg']);
    }

    public function testResetPasswordReturnsSuccessWrongPasswordAndPostFallback(): void
    {
        $capturedId = null;
        $capturedPassword = null;
        $options = $this->baseOptions();
        $options['StaffModel_callbacks']['changepasswordwithid'] = static function (int $staffID, array $payload, string $oldPassword) use (&$capturedId, &$capturedPassword): array {
            $capturedId = $staffID;
            $capturedPassword = $payload['password'] ?? null;
            return ['updated' => true, 'oldpassword' => $oldPassword];
        };

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), 'resetPassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'resetPassword success');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(55, $capturedId);
        $this->assertNotSame('secret123', $capturedPassword);

        $options = $this->baseOptions();
        $options['StaffModel']['changepasswordwithid'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), 'resetPassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'resetPassword wrong old password');
        $this->assertSame('you have entered a wrong password', $decoded['msg']);

        $options = $this->baseOptions();
        $options['rawInput'] = '{bad-json';
        $options['post'] = [
            'oldpassword' => 'old-secret',
            'newpassword' => 'secret123',
            'confirmpassword' => 'secret123',
        ];
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), 'resetPassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'resetPassword post fallback');
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testResetPasswordReturnsJwtAndDatabaseExceptions(): void
    {
        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'invalid reset token';

        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), 'resetPassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'resetPassword jwt failure');
        $this->assertSame('invalid reset token', $decoded['message']);

        $options = $this->baseOptions();
        $options['StaffModel_throws'] = ['changepasswordwithid' => 'password update failed'];
        [$output, $thrown] = $this->invokeController($this->makeStaffController(Login::class, $options), 'resetPassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'resetPassword db exception');
        $this->assertSame('password update failed', $decoded['message']);
    }

    private function baseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer staff-token'],
            'jwtData' => ['role' => 'staff', 'ID' => 55, 'branchID' => 7, 'active_session' => 2025],
            'generatedToken' => 'staff-generated-token',
            'rawInput' => json_encode([
                'phone' => '9876543210',
                'password' => 'secret123',
                'schoolCode' => 'alpha',
                'email' => 'staff@example.com',
                'newpassword' => 'secret123',
                'confirmpassword' => 'secret123',
                'oldpassword' => 'old-secret',
            ], JSON_THROW_ON_ERROR),
            'post' => [
                'phone' => '9876543210',
                'password' => 'secret123',
                'schoolCode' => 'alpha',
                'email' => 'staff@example.com',
                'newpassword' => 'secret123',
                'confirmpassword' => 'secret123',
                'oldpassword' => 'old-secret',
            ],
            'CommonModel' => [
                'getSchema' => 'tenant_alpha',
                'connectTenantDatabase' => true,
            ],
            'StaffModel' => [
                'staffLoginApi' => [[
                    'id' => 55,
                    'fk_branchID' => 7,
                    'fk_roleid' => 3,
                    'session_id' => 2025,
                    'password' => password_hash('secret123', PASSWORD_DEFAULT),
                    'status' => 'Active',
                ]],
                'usernumbercheck' => [['id' => 55, 'email' => 'staff@example.com']],
                'changepassword' => ['updated' => true],
                'changepasswordwithid' => ['updated' => true],
            ],
        ];
    }
}
