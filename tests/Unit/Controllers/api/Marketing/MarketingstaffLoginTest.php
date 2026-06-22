<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseMarketingControllerTest.php';
require_once APPPATH . 'controllers/api/marketing/MarketingstaffLogin.php';

final class MarketingstaffLoginTest extends BaseMarketingControllerTest
{
    public function testConstructorLoadsJwtAndModels(): void
    {
        $controller = $this->makeController(MarketingstaffLogin::class);

        $this->assertInstanceOf(MarketingstaffLogin::class, $controller);
        $this->assertInstanceOf(MarketingFakeJwt::class, $controller->objOfJwt);
        $this->assertInstanceOf(MarketingFakeModel::class, $controller->StaffModel);
        $this->assertInstanceOf(MarketingFakeModel::class, $controller->MarketingModel);
    }

    public function testIndexReturnsBadRequestForWrongHttpMethod(): void
    {
        $controller = $this->makeController(MarketingstaffLogin::class, [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        [$output, $thrown] = $this->invokeController($controller, 'index');

        $this->assertNull($thrown);
        $decoded = $this->decodeOutput($output);
        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testIndexHandlesMissingEmailAndMissingPassword(): void
    {
        $controller = $this->makeController(MarketingstaffLogin::class, [
            'post' => ['email' => '', 'password' => 'Secret@123'],
        ]);
        [$output] = $this->invokeController($controller, 'index');
        $decoded = $this->decodeOutput($output);
        $this->assertSame(400, $decoded['status']);
        $this->assertSame('please enter email', $decoded['message']);

        $controller = $this->makeController(MarketingstaffLogin::class, [
            'post' => ['email' => 'marketer@example.com', 'password' => ''],
        ]);
        [$output] = $this->invokeController($controller, 'index');
        $decoded = $this->decodeOutput($output);
        $this->assertSame(400, $decoded['status']);
        $this->assertSame('please enter password', $decoded['message']);
    }

    public function testIndexReturnsUserNotFoundAndIncorrectPassword(): void
    {
        $controller = $this->makeController(MarketingstaffLogin::class, [
            'StaffModel' => ['staffLoginApi' => false],
        ]);
        [$output] = $this->invokeController($controller, 'index');
        $decoded = $this->decodeOutput($output);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('User not found', $decoded['msg']);
        $this->assertSame([], $decoded['data']);

        $controller = $this->makeController(MarketingstaffLogin::class, [
            'post' => ['email' => 'marketer@example.com', 'password' => 'Wrong@123'],
            'StaffModel' => [
                'staffLoginApi' => [[
                    'id' => 7,
                    'fk_branchID' => 10,
                    'fk_roleid' => 4,
                    'password' => password_hash('Secret@123', PASSWORD_DEFAULT),
                    'name' => 'John Marketer',
                ]],
            ],
        ]);
        [$output] = $this->invokeController($controller, 'index');
        $decoded = $this->decodeOutput($output);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('Incorrect password', $decoded['msg']);
        $this->assertSame([], $decoded['data']);
    }

    public function testIndexReturnsSuccessfulLoginWithTokenAndUserData(): void
    {
        $controller = $this->makeController(MarketingstaffLogin::class, [
            'jwtToken' => 'marketing-token-123',
            'StaffModel_callbacks' => [
                'staffLoginApi' => static function (string $email) {
                    \PHPUnit\Framework\Assert::assertSame('marketer@example.com', $email);

                    return [[
                        'id' => 7,
                        'fk_branchID' => 10,
                        'fk_roleid' => 4,
                        'password' => password_hash('Secret@123', PASSWORD_DEFAULT),
                        'name' => 'John Marketer',
                    ]];
                },
            ],
        ]);

        [$output, $thrown] = $this->invokeController($controller, 'index');

        $this->assertNull($thrown);
        $decoded = $this->decodeOutput($output);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Login Successful', $decoded['msg']);
        $this->assertSame('marketing-token-123', $decoded['authToken']);
        $this->assertSame(7, $decoded['data'][0]['id']);

        /** @var MarketingFakeJwt $jwt */
        $jwt = $controller->objOfJwt;
        $this->assertSame(7, $jwt->generatedPayloads[0]['ID']);
        $this->assertSame('marketing_person', $jwt->generatedPayloads[0]['role_type']);
    }

    public function testIndexPropagatesJwtGenerationFailureAndDatabaseException(): void
    {
        $controller = $this->makeController(MarketingstaffLogin::class, [
            'jwtGenerateExceptionMessage' => 'token failed',
            'StaffModel' => [
                'staffLoginApi' => [[
                    'id' => 7,
                    'fk_branchID' => 10,
                    'fk_roleid' => 4,
                    'password' => password_hash('Secret@123', PASSWORD_DEFAULT),
                ]],
            ],
        ]);
        [, $thrown] = $this->invokeController($controller, 'index');
        $this->assertInstanceOf(Exception::class, $thrown);
        $this->assertSame('token failed', $thrown->getMessage());

        $controller = $this->makeController(MarketingstaffLogin::class, [
            'StaffModel_throws' => ['staffLoginApi' => 'database failed'],
        ]);
        [, $thrown] = $this->invokeController($controller, 'index');
        $this->assertInstanceOf(Exception::class, $thrown);
        $this->assertSame('database failed', $thrown->getMessage());
    }

    public function testIndexRaisesErrorForMalformedRequestPayload(): void
    {
        $controller = $this->makeController(MarketingstaffLogin::class, [
            'post_raw' => 'invalid-payload',
        ]);

        [, $thrown] = $this->invokeController($controller, 'index');

        $this->assertInstanceOf(Throwable::class, $thrown);
    }
}
