<?php
declare(strict_types=1);

require_once __DIR__ . '/BasePublicDataControllerTest.php';
require_once APPPATH . 'controllers/api/Public_data.php';

final class PublicDataUtilityTest extends BasePublicDataControllerTest
{
    public function testSendWhatsappApiRejectsInvalidMethod(): void
    {
        [$decoded] = $this->invokePublicData('sendwhatsappapi', [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        $this->assertSame(400, $decoded['status']);
    }

    public function testSendWhatsappApiBuildsRequestUrl(): void
    {
        [$decoded] = $this->invokePublicData('sendwhatsappapi');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertNotEmpty($GLOBALS['public_data_whatsapp_requests']);
        $this->assertStringContainsString('number=9999999999', $decoded['url']);
    }

    public function testGetSabPaisaCallbackRejectsInvalidMethod(): void
    {
        [$decoded] = $this->invokePublicData('getSabPaisaCallBack', [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        $this->assertSame(400, $decoded['status']);
    }

    public function testGetSabPaisaCallbackWritesLogFile(): void
    {
        [$decoded] = $this->invokePublicData('getSabPaisaCallBack', [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => [
                'transaction_id' => 'TXN-1',
                'amount' => '1000',
            ],
        ]);

        $this->assertSame('Success', $decoded['Status']);
        $contents = file_get_contents($GLOBALS['public_data_sabpaisa_log_file']);
        $this->assertIsString($contents);
        $this->assertStringContainsString('TXN-1', $contents);
    }

    public function testGetSabPaisaCallbackFallsBackToPostSuperglobal(): void
    {
        $_POST = ['transaction_id' => 'TXN-SUPER', 'amount' => '2500'];
        try {
            [$decoded] = $this->invokePublicData('getSabPaisaCallBack', [
                'server' => ['REQUEST_METHOD' => 'POST'],
                'post' => [],
            ]);
        } finally {
            $_POST = [];
        }

        $this->assertSame('Success', $decoded['Status']);
        $contents = file_get_contents($GLOBALS['public_data_sabpaisa_log_file']);
        $this->assertIsString($contents);
        $this->assertStringContainsString('TXN-SUPER', $contents);
    }

    public function testSabPaisaLogFilePathFallsBackToControllerDirectoryWhenOverrideMissing(): void
    {
        $controller = $this->makePublicDataController(Public_data::class, $this->baseOptions());
        $GLOBALS['public_data_sabpaisa_log_file'] = '';
        $method = new ReflectionMethod($controller, 'getSabPaisaLogFilePath');
        $method->setAccessible(true);

        $path = $method->invoke($controller);

        $this->assertStringEndsWith('post-data.log', $path);
    }
}
