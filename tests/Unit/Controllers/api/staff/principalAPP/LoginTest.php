<?php
declare(strict_types=1);

require_once __DIR__ . '/BasePrincipalAppTest.php';
require_once APPPATH . 'controllers/api/staff/principalAPP/Login.php';

final class LoginTest extends PrincipalAppControllerBase
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makePrincipalController(Login::class, $this->baseOptions());

        $this->assertInstanceOf(Login::class, $controller);
        $this->assertNotNull($controller->StaffModel);
        $this->assertNotNull($controller->PrincipalModel);
        $this->assertNotNull($controller->CommonModel);
    }

    public function testIndexRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Login::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'login index invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testIndexValidatesMissingPhonePasswordAndSchoolCode(): void
    {
        $options = $this->baseOptions();
        $options['rawInput'] = json_encode(['password' => 'secret', 'schoolCode' => 'alpha'], JSON_THROW_ON_ERROR);

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Login::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'login index missing phone');
        $this->assertSame('please enter phone', $decoded['message']);

        $options['rawInput'] = json_encode(['phone' => '9876543210', 'schoolCode' => 'alpha'], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Login::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'login index missing password');
        $this->assertSame('please enter password', $decoded['message']);

        $options['rawInput'] = json_encode(['phone' => '9876543210', 'password' => 'secret'], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Login::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'login index missing school code');
        $this->assertSame('please enter School code', $decoded['message']);
    }

    public function testIndexSupportsMalformedRequestFallbackToPost(): void
    {
        $options = $this->baseOptions();
        $options['rawInput'] = '{bad-json';
        $options['post'] = [
            'phone' => '9876543210',
            'password' => 'secret123',
            'schoolCode' => 'alpha',
        ];

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Login::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'login index malformed fallback');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('principal-generated-token', $decoded['authToken']);
    }

    public function testIndexReturnsSchoolNotFoundAndTenantConnectionFailure(): void
    {
        $options = $this->baseOptions();
        $options['CommonModel']['getSchema'] = false;

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Login::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'login index school not found');
        $this->assertSame('School not found', $decoded['msg']);

        $options = $this->baseOptions();
        $options['CommonModel']['connectTenantDatabase'] = false;
        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Login::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'login index tenant failure');
        $this->assertSame('Unable to connect school database', $decoded['msg']);
    }

    public function testIndexReturnsUserNotFoundAndIncorrectPassword(): void
    {
        $options = $this->baseOptions();
        $options['PrincipalModel']['principalLoginApi'] = false;

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Login::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'login index missing user');
        $this->assertSame('User not found', $decoded['msg']);

        $options = $this->baseOptions();
        $options['rawInput'] = json_encode([
            'phone' => '9876543210',
            'password' => 'wrong-password',
            'schoolCode' => 'alpha',
        ], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Login::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'login index wrong password');
        $this->assertSame('Incorrect password', $decoded['msg']);
    }

    public function testIndexReturnsLoginSuccessAndGeneratesToken(): void
    {
        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Login::class, $this->baseOptions()), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'login index success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('principal-generated-token', $decoded['authToken']);
        $this->assertSame('Login Successful', $decoded['msg']);
        $this->assertSame('principal', $GLOBALS['principal_generated_tokens'][0]['role']);
    }

    public function testCheckStaffWithEmailRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Login::class, $options), 'checkstaffwithemail');
        $decoded = $this->assertJsonResponse($output, $thrown, 'checkstaffwithemail invalid method');

        $this->assertSame(400, $decoded['status']);
    }

    public function testCheckStaffWithEmailReturnsSuccessAndNoUserPresent(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['email' => 'principal@example.com'], JSON_THROW_ON_ERROR);

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Login::class, $options), 'checkstaffwithemail');
        $decoded = $this->assertJsonResponse($output, $thrown, 'checkstaffwithemail success');
        $this->assertSame('Success', $decoded['Status']);

        $options['StaffModel']['usernumbercheck'] = false;
        $options['rawInput'] = json_encode([], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Login::class, $options), 'checkstaffwithemail');
        $decoded = $this->assertJsonResponse($output, $thrown, 'checkstaffwithemail no user');
        $this->assertSame('No user present', $decoded['msg']);
    }

    public function testForgotPasswordRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Login::class, $options), 'forgotPassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'forgotPassword invalid method');

        $this->assertSame(400, $decoded['status']);
    }

    public function testForgotPasswordValidatesFieldsAndPasswordMismatch(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([], JSON_THROW_ON_ERROR);

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Login::class, $options), 'forgotPassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'forgotPassword required');
        $this->assertSame('Please enter all required field', $decoded['msg']);

        $options['rawInput'] = json_encode([
            'email' => 'principal@example.com',
            'newpassword' => 'secret123',
            'confirmpassword' => 'secret124',
        ], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Login::class, $options), 'forgotPassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'forgotPassword mismatch');
        $this->assertSame('Password not matched', $decoded['msg']);
    }

    public function testForgotPasswordReturnsFailureAndSuccess(): void
    {
        $capturedPassword = null;
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['StaffModel_callbacks']['changepassword'] = static function ($email, $payload) use (&$capturedPassword) {
            $capturedPassword = $payload['password'] ?? null;
            return ['updated' => true];
        };

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Login::class, $options), 'forgotPassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'forgotPassword success');
        $this->assertSame('Password Reset Successfuly', $decoded['msg']);
        $this->assertNotSame('secret123', $capturedPassword);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['StaffModel']['changepassword'] = false;
        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Login::class, $options), 'forgotPassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'forgotPassword failure');
        $this->assertSame('sorry please try again', $decoded['msg']);
    }

    public function testResetPasswordRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Login::class, $options), 'resetPassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'resetPassword invalid method');

        $this->assertSame(400, $decoded['status']);
    }

    public function testResetPasswordValidatesRequiredFieldsAndMismatch(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([], JSON_THROW_ON_ERROR);

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Login::class, $options), 'resetPassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'resetPassword required');
        $this->assertSame('Please enter all required field', $decoded['msg']);

        $options['rawInput'] = json_encode([
            'oldpassword' => 'old',
            'newpassword' => 'new1',
            'confirmpassword' => 'new2',
        ], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Login::class, $options), 'resetPassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'resetPassword mismatch');
        $this->assertSame('New password and confrim password should be same', $decoded['msg']);
    }

    public function testResetPasswordReturnsFailureSuccessAndJwtFailure(): void
    {
        $capturedId = null;
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['StaffModel_callbacks']['changepasswordwithid'] = static function ($staffID, $payload, $oldPassword) use (&$capturedId) {
            $capturedId = $staffID;
            return ['updated' => true, 'oldPassword' => $oldPassword];
        };

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Login::class, $options), 'resetPassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'resetPassword success');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(44, $capturedId);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['StaffModel']['changepasswordwithid'] = false;
        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Login::class, $options), 'resetPassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'resetPassword wrong old password');
        $this->assertSame('you have entered a wrong password', $decoded['msg']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtExceptionMessage'] = 'jwt failed';
        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Login::class, $options), 'resetPassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'resetPassword jwt failure');
        $this->assertSame('jwt failed', $decoded['message']);
    }

    private function baseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer principal-token'],
            'jwtData' => ['role' => 'principal', 'ID' => 44, 'branchID' => 7, 'active_session' => 2025],
            'generatedToken' => 'principal-generated-token',
            'rawInput' => json_encode([
                'phone' => '9876543210',
                'password' => 'secret123',
                'schoolCode' => 'alpha',
                'email' => 'principal@example.com',
                'newpassword' => 'secret123',
                'confirmpassword' => 'secret123',
                'oldpassword' => 'old-secret',
            ], JSON_THROW_ON_ERROR),
            'CommonModel' => [
                'getSchema' => 'tenant_alpha',
                'connectTenantDatabase' => true,
            ],
            'PrincipalModel' => [
                'principalLoginApi' => [[
                    'id' => 44,
                    'fk_branchID' => 7,
                    'session_id' => 2025,
                    'password' => password_hash('secret123', PASSWORD_DEFAULT),
                ]],
            ],
            'StaffModel' => [
                'usernumbercheck' => [['id' => 44, 'email' => 'principal@example.com']],
                'changepassword' => ['updated' => true],
                'changepasswordwithid' => ['updated' => true],
            ],
        ];
    }
}
