<?php
declare(strict_types=1);

require_once __DIR__ . '/../../Support/BaseControllerTestCase.php';

final class MY_ControllerTest extends BaseControllerTestCase
{
    public function testConstructorInitializesDependenciesAndJwtLibrary(): void
    {
        $controller = $this->makeController();

        $this->assertInstanceOf(TestableRealMyController::class, $controller);
        $this->assertInstanceOf(CreatorJwt::class, $controller->getJwtDecoder());
        $this->assertInstanceOf(CoreControllerFakeLoader::class, $controller->load);
        $this->assertInstanceOf(CoreControllerFakeConfig::class, $controller->config);
        $this->assertInstanceOf(stdClass::class, $controller->session);
        $this->assertSame($controller, get_instance());
    }

    public function testValidateRequestAllowsMatchingMethod(): void
    {
        $controller = $this->makeController();
        $controller->input = new CoreControllerFakeInput(['REQUEST_METHOD' => 'POST']);

        ob_start();
        $controller->callValidateRequest('POST');
        $output = (string) ob_get_clean();

        $this->assertSame('', $output);
    }

    public function testValidateRequestReturnsBadRequestJsonForMismatch(): void
    {
        $controller = $this->makeController();
        $controller->input = new CoreControllerFakeInput(['REQUEST_METHOD' => 'GET']);

        ob_start();
        $controller->callValidateRequest('POST');
        $output = (string) ob_get_clean();
        $decoded = $this->decodeJsonOutput($output);

        $this->assertSame(400, http_response_code());
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(BAD_REQUEST, $decoded['msg']);
    }

    public function testGetJwtDataSupportsAuthorizationHeaderVariants(): void
    {
        $controller = $this->makeController();
        $controller->input = new CoreControllerFakeInput([], ['authorization' => 'Bearer token']);
        $controller->setJwtDecoder(new CoreControllerFakeJwt(['branchID' => 12, 'role' => 'school']));

        $decoded = $controller->callGetJwtData();

        $this->assertSame(12, $decoded['branchID']);
        $this->assertSame('school', $decoded['role']);

        $controller->input = new CoreControllerFakeInput([], ['Authorization' => 'Bearer token-two']);
        $controller->setJwtDecoder(new CoreControllerFakeJwt(['branchID' => 44, 'role' => 'admin']));

        $decoded = $controller->callGetJwtData();

        $this->assertSame(44, $decoded['branchID']);
        $this->assertSame('admin', $decoded['role']);
    }

    public function testGetJwtDataPropagatesDecoderException(): void
    {
        $controller = $this->makeController();
        $controller->input = new CoreControllerFakeInput([], []);
        $controller->setJwtDecoder(new CoreControllerFakeJwt(null, new RuntimeException('bad token')));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('bad token');

        $controller->callGetJwtData();
    }

    public function testRequireJwtDataReturnsDecodedPayload(): void
    {
        $controller = $this->makeController();
        $controller->input = new CoreControllerFakeInput([], ['Authorization' => 'Bearer token']);
        $controller->setJwtDecoder(new CoreControllerFakeJwt(['branchID' => 4]));

        $decoded = $controller->callRequireJwtData();

        $this->assertSame(['branchID' => 4], $decoded);
    }

    public function testRequireJwtDataReturnsUnauthorizedJsonOnFailure(): void
    {
        $controller = $this->makeController();
        $controller->input = new CoreControllerFakeInput([], ['Authorization' => 'Bearer bad']);
        $controller->setJwtDecoder(new CoreControllerFakeJwt(null, new Exception('bad token')));

        ob_start();
        $decoded = $controller->callRequireJwtData();
        $output = (string) ob_get_clean();
        $json = $this->decodeJsonOutput($output);

        $this->assertNull($decoded);
        $this->assertSame(401, http_response_code());
        $this->assertSame('Failed', $json['Status']);
        $this->assertSame('Unauthorized', $json['msg']);
    }

    public function testResponseFormatsSuccessPayload(): void
    {
        $controller = $this->makeController();

        ob_start();
        $controller->callResponse(200, 'OK', ['id' => 1]);
        $output = (string) ob_get_clean();
        $decoded = $this->decodeJsonOutput($output);

        $this->assertSame(200, http_response_code());
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(['id' => 1], $decoded['data']);
        $this->assertSame('OK', $decoded['msg']);
    }

    public function testResponseFormatsFailurePayload(): void
    {
        $controller = $this->makeController();

        ob_start();
        $controller->callResponse(500, 'Internal error');
        $output = (string) ob_get_clean();
        $decoded = $this->decodeJsonOutput($output);

        $this->assertSame(500, http_response_code());
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
        $this->assertSame('Internal error', $decoded['msg']);
    }

    public function testLogApiErrorWritesContextToLogFile(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/api/test';

        $controller = $this->makeController();
        $controller->callLogApiError('unit-test', 'ERR-1', new RuntimeException('boom'));

        $this->assertFileExists($this->apiLogFile);
        $contents = (string) file_get_contents($this->apiLogFile);
        $this->assertStringContainsString('[unit-test][ERR-1][GET /api/test] boom', $contents);
    }

    public function testGetRawRequestBodyUsesInjectedRawInput(): void
    {
        $controller = $this->makeController();
        $controller->rawInput = '{"hello":"world"}';

        $this->assertSame('{"hello":"world"}', $controller->callGetRawRequestBody());
    }

    public function testGetRawRequestBodyFallsBackToEmptyPhpInput(): void
    {
        $controller = $this->makeController();

        $this->assertSame('', $controller->callGetRawRequestBody());
    }

    public function testGetJsonBodyUsesJsonInputOverrideBeforeRawInput(): void
    {
        $controller = $this->makeController();
        $controller->jsonInputOverride = ['via' => 'override'];
        $controller->rawInput = '{"via":"raw"}';

        $this->assertSame(['via' => 'override'], $controller->callGetJsonBody());
    }

    public function testGetJsonBodyReturnsDecodedRawPayloadInvalidPayloadAndEmptyArray(): void
    {
        $controller = $this->makeController();
        $controller->rawInput = '{"branchID":9}';
        $this->assertSame(['branchID' => 9], $controller->callGetJsonBody());

        $controller->rawInput = 'not-json';
        $this->assertSame([], $controller->callGetJsonBody());

        $controller->rawInput = '';
        $this->assertSame([], $controller->callGetJsonBody());
    }
}
