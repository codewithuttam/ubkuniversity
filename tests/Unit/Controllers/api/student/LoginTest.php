<?php
declare(strict_types=1);

require_once dirname(__DIR__, 4) . "/Support/SecurityTestKit.php";

require_once __DIR__ . '/BaseStudentControllerTest.php';
require_once APPPATH . 'controllers/api/student/Login.php';

final class LoginTest extends ApiStudentControllerBase
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeStudentController(Login::class, $this->baseOptions());

        $this->assertInstanceOf(Login::class, $controller);
        $this->assertNotNull($controller->StudentAppModel);
        $this->assertNotNull($controller->CommonModel);
    }

    public function testStudentLoginRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Login::class, $options), 'StudentLogin');
        $decoded = $this->assertJsonResponse($output, $thrown, 'student login invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testStudentLoginValidatesMissingFields(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([], JSON_THROW_ON_ERROR);
        $options['post'] = [];

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Login::class, $options), 'StudentLogin');
        $decoded = $this->assertJsonResponse($output, $thrown, 'student login missing user');
        $this->assertSame('please enter user id', $decoded['message']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['user_id' => 'ADM-001', 'school_code' => 'school-one'], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeStudentController(Login::class, $options), 'StudentLogin');
        $decoded = $this->assertJsonResponse($output, $thrown, 'student login missing password');
        $this->assertSame('please enter password', $decoded['message']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['user_id' => 'ADM-001', 'password' => 'secret123'], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeStudentController(Login::class, $options), 'StudentLogin');
        $decoded = $this->assertJsonResponse($output, $thrown, 'student login missing school');
        $this->assertSame('please enter School code', $decoded['message']);
    }

    public function testStudentLoginSupportsPostFallbackAndAdmissionNumberLogin(): void
    {
        $capturedPayload = [];
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = '{bad-json';
        $options['post'] = [
            'user_id' => 'ADM-1001',
            'password' => 'secret123',
            'school_code' => 'school-one',
        ];
        $options['jwtGenerateCallback'] = static function (array $payload) use (&$capturedPayload): string {
            $capturedPayload = $payload;
            return 'generated-admission-token';
        };

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Login::class, $options), 'StudentLogin');
        $decoded = $this->assertJsonResponse($output, $thrown, 'student login post fallback');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('generated-admission-token', $decoded['authToken']);
        $this->assertSame('ADM-1001', $capturedPayload['uniqueId']);
        $this->assertSame('student', $capturedPayload['role']);
    }

    public function testStudentLoginSupportsUsernameLoginAndReturnsStudentDetails(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([
            'user_id' => 'student.user',
            'password' => 'secret123',
            'school_code' => 'school-one',
        ], JSON_THROW_ON_ERROR);
        $options['StudentAppModel']['studentLogin'] = [[
            'student_id' => 33,
            'fk_createdby' => 7,
            'student_name' => 'John Doe',
            'status' => 'Active',
        ]];
        $options['jwtToken'] = 'generated-username-token';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Login::class, $options), 'StudentLogin');
        $decoded = $this->assertJsonResponse($output, $thrown, 'student login username');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('generated-username-token', $decoded['authToken']);
        $this->assertSame(33, $decoded['data'][0]['student_id']);
        $this->assertSame('John Doe', $decoded['data'][0]['student_name']);
    }

    public function testStudentLoginHandlesSchoolLookupAndTenantFailures(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([
            'user_id' => 'ADM-001',
            'password' => 'secret123',
            'school_code' => 'missing-school',
        ], JSON_THROW_ON_ERROR);
        $options['StudentAppModel']['getSchema'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Login::class, $options), 'StudentLogin');
        $decoded = $this->assertJsonResponse($output, $thrown, 'student login school missing');
        $this->assertSame('School not found', $decoded['msg']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([
            'user_id' => 'ADM-001',
            'password' => 'secret123',
            'school_code' => 'school-one',
        ], JSON_THROW_ON_ERROR);
        $options['StudentAppModel']['connectTenantDatabase'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStudentController(Login::class, $options), 'StudentLogin');
        $decoded = $this->assertJsonResponse($output, $thrown, 'student login db connect');
        $this->assertSame('Unable to connect school database', $decoded['msg']);
    }

    public function testStudentLoginHandlesNoUserAndWrongPassword(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([
            'user_id' => 'ADM-001',
            'password' => 'secret123',
            'school_code' => 'school-one',
        ], JSON_THROW_ON_ERROR);
        $options['StudentAppModel']['studentLogin'] = 'nouser';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Login::class, $options), 'StudentLogin');
        $decoded = $this->assertJsonResponse($output, $thrown, 'student login no user');
        $this->assertSame('User not found', $decoded['msg']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([
            'user_id' => 'ADM-001',
            'password' => 'wrong-pass',
            'school_code' => 'school-one',
        ], JSON_THROW_ON_ERROR);
        $options['StudentAppModel']['studentLogin'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStudentController(Login::class, $options), 'StudentLogin');
        $decoded = $this->assertJsonResponse($output, $thrown, 'student login wrong password');
        $this->assertSame('Password is incorrect', $decoded['msg']);
    }

    public function testStudentLoginHandlesTokenAndDatabaseExceptions(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([
            'user_id' => 'ADM-001',
            'password' => 'secret123',
            'school_code' => 'school-one',
        ], JSON_THROW_ON_ERROR);
        $options['jwtGenerateExceptionMessage'] = 'jwt generation failed';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Login::class, $options), 'StudentLogin');
        $this->assertNotNull($thrown);
        $this->assertSame('jwt generation failed', $thrown->getMessage());

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([
            'user_id' => 'ADM-001',
            'password' => 'secret123',
            'school_code' => 'school-one',
        ], JSON_THROW_ON_ERROR);
        $options['StudentAppModel_throws'] = ['getSchema' => 'student login query failed'];
        [$output, $thrown] = $this->invokeController($this->makeStudentController(Login::class, $options), 'StudentLogin');
        $this->assertNotNull($thrown);
        $this->assertSame('student login query failed', $thrown->getMessage());
    }

    public function testStudentExistenceRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Login::class, $options), 'studentexistence');
        $decoded = $this->assertJsonResponse($output, $thrown, 'student existence invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testStudentExistenceValidatesEmptyUserName(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([], JSON_THROW_ON_ERROR);
        $options['post'] = [];

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Login::class, $options), 'studentexistence');
        $decoded = $this->assertJsonResponse($output, $thrown, 'student existence empty');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Please enter your username', $decoded['msg']);
    }

    public function testStudentExistenceReturnsStudentDataAndSupportsPostFallback(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = '{bad-json';
        $options['post'] = ['user_name' => 'ADM-001'];

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Login::class, $options), 'studentexistence');
        $decoded = $this->assertJsonResponse($output, $thrown, 'student existence success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('All Data Here', $decoded['msg']);
        $this->assertCount(1, $decoded['data']);
    }

    public function testStudentExistenceHandlesInvalidOrUnknownUser(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['user_name' => 'not-found@example.com'], JSON_THROW_ON_ERROR);
        $options['StudentAppModel']['usernumbercheck'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Login::class, $options), 'studentexistence');
        $decoded = $this->assertJsonResponse($output, $thrown, 'student existence fail');

        $this->assertSame('fail', $decoded['Status']);
        $this->assertSame('No user present', $decoded['msg']);
    }

    public function testStudentExistenceHandlesDatabaseException(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['user_name' => 'ADM-001'], JSON_THROW_ON_ERROR);
        $options['StudentAppModel_throws'] = ['usernumbercheck' => 'student existence failed'];

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Login::class, $options), 'studentexistence');

        $this->assertNotNull($thrown);
        $this->assertSame('student existence failed', $thrown->getMessage());
    }

    public function testForgotPasswordRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Login::class, $options), 'forgotpassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'forgot password invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    /**
     * forgotpassword is unauthenticated, so it must prove control of the
     * student's registered phone with a Firebase phone-auth ID token.
     */
    private function forgotPasswordController(array $options, array $body, bool $asPostFallback = false, array $tokenOverrides = []): object
    {
        $pair = SecurityTestKit::rsaKeyPair();
        if ($pair === null) {
            $this->markTestSkipped('OpenSSL cannot generate RSA keys here (no openssl.cnf).');
        }
        [$privateKey, $publicKey] = $pair;

        $body += [
            'school_code' => 'school-one',
            'firebase_id_token' => SecurityTestKit::firebaseIdToken($privateKey, $tokenOverrides),
        ];
        $options['server']['REQUEST_METHOD'] = 'POST';
        if ($asPostFallback) {
            $options['rawInput'] = '{bad-json';
            $options['post'] = $body;
        } else {
            $options['rawInput'] = json_encode($body, JSON_THROW_ON_ERROR);
        }
        $options['StudentAppModel']['studentContactPhones'] = $options['StudentAppModel']['studentContactPhones'] ?? ['9876543210', ''];

        $controller = $this->makeStudentController(Login::class, $options);
        $controller->firebaseVerifier = new FirebaseIdTokenVerifier([
            'project_ids' => ['test-project'],
            'cert_fetcher' => static fn (): array => ['kid-1' => $publicKey],
        ]);

        return $controller;
    }

    public function testForgotPasswordRequiresSchoolCodeAndOtpToken(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([
            'id' => 21,
            'newpassword' => 'secret123',
            'confirmpassword' => 'secret123',
        ], JSON_THROW_ON_ERROR);

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Login::class, $options), 'forgotpassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'forgot password without otp');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('id, school_code and firebase_id_token are required', $decoded['msg']);
    }

    public function testForgotPasswordRejectsInvalidOtpToken(): void
    {
        $controller = $this->forgotPasswordController($this->baseOptions(), [
            'id' => 21, 'newpassword' => 'secret123', 'confirmpassword' => 'secret123',
        ], false, ['aud' => 'other-project', 'iss' => 'https://securetoken.google.com/other-project']);

        [$output, $thrown] = $this->invokeController($controller, 'forgotpassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'forgot password bad otp');

        $this->assertSame('OTP verification failed', $decoded['msg']);
    }

    public function testForgotPasswordRejectsOtpForAnotherPhone(): void
    {
        $controller = $this->forgotPasswordController($this->baseOptions(), [
            'id' => 21, 'newpassword' => 'secret123', 'confirmpassword' => 'secret123',
        ], false, ['phone_number' => '+911111111111']);

        [$output, $thrown] = $this->invokeController($controller, 'forgotpassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'forgot password other phone');

        $this->assertSame('Verified phone number is not registered for this student', $decoded['msg']);
    }

    public function testForgotPasswordValidatesMissingPasswords(): void
    {
        $controller = $this->forgotPasswordController($this->baseOptions(), ['id' => 21]);

        [$output, $thrown] = $this->invokeController($controller, 'forgotpassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'forgot password missing');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Please enter all required field', $decoded['msg']);
    }

    public function testForgotPasswordRejectsPasswordMismatch(): void
    {
        $controller = $this->forgotPasswordController($this->baseOptions(), [
            'id' => 21,
            'newpassword' => 'secret123',
            'confirmpassword' => 'other456',
        ]);

        [$output, $thrown] = $this->invokeController($controller, 'forgotpassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'forgot password mismatch');

        $this->assertSame('Password not match', $decoded['msg']);
    }

    public function testForgotPasswordResetsPasswordSuccessfullyAndSupportsPostFallback(): void
    {
        $controller = $this->forgotPasswordController($this->baseOptions(), [
            'id' => 21,
            'newpassword' => 'secret123',
            'confirmpassword' => 'secret123',
        ], true);

        [$output, $thrown] = $this->invokeController($controller, 'forgotpassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'forgot password success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Password Reset Successfuly', $decoded['msg']);
    }

    public function testForgotPasswordHandlesChangeFailureAndDatabaseException(): void
    {
        $body = [
            'id' => 21,
            'newpassword' => 'secret123',
            'confirmpassword' => 'secret123',
        ];
        $options = $this->baseOptions();
        $options['StudentAppModel']['changepassword'] = false;

        [$output, $thrown] = $this->invokeController($this->forgotPasswordController($options, $body), 'forgotpassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'forgot password failure');
        $this->assertSame('sorry please try again', $decoded['msg']);

        $options = $this->baseOptions();
        $options['StudentAppModel_throws'] = ['changepassword' => 'forgot password failed'];
        [$output, $thrown] = $this->invokeController($this->forgotPasswordController($options, $body), 'forgotpassword');
        $this->assertNotNull($thrown);
        $this->assertSame('forgot password failed', $thrown->getMessage());
    }

    public function testResetPasswordRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Login::class, $options), 'resetpassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'reset password invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testResetPasswordValidatesMissingFields(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([], JSON_THROW_ON_ERROR);
        $options['post'] = [];

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Login::class, $options), 'resetpassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'reset password missing');

        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame('Please enter all required field', $decoded['msg']);
    }

    public function testResetPasswordRejectsPasswordMismatch(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([
            'oldpassword' => 'old-pass',
            'newpassword' => 'secret123',
            'confirmpassword' => 'other456',
        ], JSON_THROW_ON_ERROR);

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Login::class, $options), 'resetpassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'reset password mismatch');

        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame('New password and confrim password should be same', $decoded['msg']);
    }

    public function testResetPasswordResetsSuccessfullyAndValidatesJwtPayload(): void
    {
        $capturedArgs = [];
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([
            'oldpassword' => 'old-pass',
            'newpassword' => 'secret123',
            'confirmpassword' => 'secret123',
        ], JSON_THROW_ON_ERROR);
        $options['StudentAppModel_callbacks']['studentresetPassword'] = static function ($studentID, array $payload, $oldPassword) use (&$capturedArgs): array {
            $capturedArgs = [$studentID, $payload, $oldPassword];
            return [['updated' => true]];
        };

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Login::class, $options), 'resetpassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'reset password success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(21, $capturedArgs[0]);
        $this->assertSame(['password' => 'secret123'], $capturedArgs[1]);
        $this->assertSame('old-pass', $capturedArgs[2]);
    }

    public function testResetPasswordSupportsPostFallback(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = '{bad-json';
        $options['post'] = [
            'oldpassword' => 'old-pass',
            'newpassword' => 'secret123',
            'confirmpassword' => 'secret123',
        ];

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Login::class, $options), 'resetpassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'reset password post fallback');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Password Reset Successfuly', $decoded['msg']);
    }

    public function testResetPasswordHandlesWrongPasswordAndJwtFailure(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([
            'oldpassword' => 'wrong-old',
            'newpassword' => 'secret123',
            'confirmpassword' => 'secret123',
        ], JSON_THROW_ON_ERROR);
        $options['StudentAppModel']['studentresetPassword'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Login::class, $options), 'resetpassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'reset password wrong old');
        $this->assertSame('you have entered a wrong password', $decoded['msg']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([
            'oldpassword' => 'old-pass',
            'newpassword' => 'secret123',
            'confirmpassword' => 'secret123',
        ], JSON_THROW_ON_ERROR);
        $options['jwtExceptionMessage'] = 'reset jwt failed';
        [$output, $thrown] = $this->invokeController($this->makeStudentController(Login::class, $options), 'resetpassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'reset password jwt');
        $this->assertSame('reset jwt failed', $decoded['message']);
    }

    public function testResetPasswordHandlesDatabaseException(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([
            'oldpassword' => 'old-pass',
            'newpassword' => 'secret123',
            'confirmpassword' => 'secret123',
        ], JSON_THROW_ON_ERROR);
        $options['StudentAppModel_throws'] = ['studentresetPassword' => 'reset password failed'];

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Login::class, $options), 'resetpassword');
        $decoded = $this->assertJsonResponse($output, $thrown, 'reset password exception');

        $this->assertSame('reset password failed', $decoded['message']);
    }

    private function baseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer student-token'],
            'jwtData' => ['role' => 'student', 'ID' => 21, 'branchID' => 7, 'active_session' => 2025],
            'post' => [
                'user_id' => 'ADM-001',
                'password' => 'secret123',
                'school_code' => 'school-one',
            ],
            'StudentAppModel' => [
                'getSchema' => 'tenant_school_one',
                'connectTenantDatabase' => true,
                'studentLogin' => [[
                    'student_id' => 21,
                    'fk_createdby' => 7,
                    'student_name' => 'Student One',
                    'status' => 'Active',
                ]],
                'usernumbercheck' => [[
                    'student_id' => 21,
                    'student_name' => 'Student One',
                ]],
                'changepassword' => [['updated' => true]],
                'studentresetPassword' => [['updated' => true]],
            ],
            'CommonModel' => [
                'fetch_all_table_new' => [['id' => 2025]],
            ],
            'jwtToken' => 'student-login-token',
        ];
    }
}
