<?php
declare(strict_types=1);

require_once __DIR__ . '/SdkControllerTestBase.php';
require_once APPPATH . 'controllers/api/sdk/SchoolLogin.php';

final class SchoolLoginTest extends SdkControllerTestBase
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeSdkController(SchoolLogin::class, $this->options());
        $this->assertInstanceOf(SchoolLogin::class, $controller);
        $this->assertNotNull($controller->BranchModel);
        $this->assertNotNull($controller->branchauthservice);
    }

    public function testIndexValidationAndFailureBranches(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'GET';
        [$output, $thrown] = $this->invokeController($this->makeSdkController(SchoolLogin::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'schoollogin invalid method');
        $this->assertSame(400, $decoded['status']);

        $cases = [
            [['email' => '', 'password' => 'secret'], 'Please enter email'],
            [['email' => 'bad-email', 'password' => 'secret'], 'Invalid email format'],
            [['email' => 'school@example.com', 'password' => ''], 'Please enter password'],
        ];

        foreach ($cases as [$payload, $expected]) {
            $options = $this->options();
            $options['server']['REQUEST_METHOD'] = 'POST';
            $options['rawInput'] = json_encode($payload, JSON_THROW_ON_ERROR);
            [$output, $thrown] = $this->invokeController($this->makeSdkController(SchoolLogin::class, $options), 'index');
            $decoded = $this->assertJsonResponse($output, $thrown, 'schoollogin validation');
            $this->assertSame($expected, $decoded['message']);
        }

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([
            'email' => 'school@example.com',
            'password' => str_repeat('x', 129),
        ], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeSdkController(SchoolLogin::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'schoollogin invalid password format');
        $this->assertSame('Invalid password format', $decoded['message']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([], JSON_THROW_ON_ERROR);
        $options['post'] = ['email' => 'school@example.com', 'password' => 'secret'];
        [$output, $thrown] = $this->invokeController($this->makeSdkController(SchoolLogin::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'schoollogin input post fallback');
        $this->assertSame('Login success', $decoded['message']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['BranchModel']['BranchLoginSwichDb'] = false;
        [$output, $thrown] = $this->invokeController($this->makeSdkController(SchoolLogin::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'schoollogin branch not found');
        $this->assertSame('Branch not found.', $decoded['message']);
    }

    public function testIndexSuccessAndServiceException(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        [$output, $thrown] = $this->invokeController($this->makeSdkController(SchoolLogin::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'schoollogin success');
        $this->assertSame(200, $decoded['status']);
        $this->assertSame('Login success', $decoded['message']);
        $this->assertNotEmpty($GLOBALS['sdk_activity_log']);

        $options['branchauthservice_throws'] = ['loginNow' => 'inactive school'];
        [$output, $thrown] = $this->invokeController($this->makeSdkController(SchoolLogin::class, $options), 'index');
        $this->assertInstanceOf(Exception::class, $thrown);
        $this->assertSame('inactive school', $thrown->getMessage());
    }

    public function testRefreshTokenBranches(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'GET';
        [$output, $thrown] = $this->invokeController($this->makeSdkController(SchoolLogin::class, $options), 'refreshToken');
        $decoded = $this->assertJsonResponse($output, $thrown, 'refresh invalid method');
        $this->assertSame(400, $decoded['status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeSdkController(SchoolLogin::class, $options), 'refreshToken');
        $decoded = $this->assertJsonResponse($output, $thrown, 'refresh missing');
        $this->assertSame('Please enter refreshToken', $decoded['message']);

        $options['rawInput'] = json_encode(['refreshToken' => 'abc'], JSON_THROW_ON_ERROR);
        $options['refreshTokenResult'] = false;
        [$output, $thrown] = $this->invokeController($this->makeSdkController(SchoolLogin::class, $options), 'refreshToken');
        $decoded = $this->assertJsonResponse($output, $thrown, 'refresh failed');
        $this->assertSame('RefreshToken failed', $decoded['message']);

        $options['refreshTokenResult'] = ['access_token' => 'new-access-token'];
        [$output, $thrown] = $this->invokeController($this->makeSdkController(SchoolLogin::class, $options), 'refreshToken');
        $decoded = $this->assertJsonResponse($output, $thrown, 'refresh success');
        $this->assertSame('RefreshToken success', $decoded['message']);
    }

    private function options(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'rawInput' => json_encode([
                'email' => 'school@example.com',
                'password' => 'secret',
                'refreshToken' => 'refresh-token',
            ], JSON_THROW_ON_ERROR),
            'BranchModel' => [
                'BranchLoginSwichDb' => ['schema_name' => 'tenant_school'],
            ],
            'branchauthservice_returns' => [
                'loginNow' => [
                    'authToken' => 'auth-token',
                    'refreshToken' => 'refresh-token',
                    'expires_in' => 3600,
                    'data' => [['branch_id' => 25]],
                ],
            ],
            'refreshTokenResult' => ['access_token' => 'new-access-token'],
        ];
    }
}
