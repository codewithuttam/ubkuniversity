<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseSettingsControllerTest.php';
require_once APPPATH . 'controllers/api/Settings.php';

final class SettingsTest extends BaseSettingsControllerTest
{
    public static function invalidMethodProvider(): array
    {
        return [
            ['getTargetExamList', 'GET'],
            ['update_settings', 'GET'],
            ['updateSalaryPeriod', 'GET'],
        ];
    }

    /**
     * @dataProvider invalidMethodProvider
     */
    public function testInvalidRequestMethodsReturnBadRequest(string $method, string $requestMethod): void
    {
        [$decoded] = $this->invokeSettings($method, [
            'server' => ['REQUEST_METHOD' => $requestMethod],
        ]);

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeSettingsController(Settings::class, $this->baseOptions());

        $this->assertInstanceOf(Settings::class, $controller);
        $this->assertNotNull($controller->SettingsModel);
        $this->assertNotNull($controller->objOfJwt);
    }

    public function testGetTargetExamListReturnsDataForValidBranch(): void
    {
        [$decoded, $controller] = $this->invokeSettings('getTargetExamList');

        $this->assertSame('success', $decoded['status']);
        $this->assertSame('Final Exam', $decoded['data'][0]['name']);
        $this->assertSame('fetch_all_table_new', $controller->SettingsModel->calls[0][0]);
        $this->assertSame(['target_exam', ['branch_id' => 5]], $controller->SettingsModel->calls[0][1]);
    }

    public function testGetTargetExamListHandlesNoDataNullResponseAndInvalidBranch(): void
    {
        [$decoded] = $this->invokeSettings('getTargetExamList', [
            'SettingsModel' => ['fetch_all_table_new' => false],
        ]);
        $this->assertSame('failed', $decoded['status']);
        $this->assertSame('No data Found', $decoded['msg']);

        [$decoded] = $this->invokeSettings('getTargetExamList', [
            'SettingsModel' => ['fetch_all_table_new' => null],
        ]);
        $this->assertSame('failed', $decoded['status']);

        [$decoded] = $this->invokeSettings('getTargetExamList', [
            'jwtData' => ['role' => 'school', 'ID' => 5, 'branchID' => 0],
            'SettingsModel' => ['fetch_all_table_new' => false],
        ]);
        $this->assertSame('failed', $decoded['status']);
    }

    public function testGetTargetExamListHandlesJwtFailureAndDatabaseException(): void
    {
        [$decoded] = $this->invokeSettings('getTargetExamList', [
            'jwtExceptionMessage' => 'invalid token',
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('invalid token', $decoded['message']);

        [$decoded] = $this->invokeSettings('getTargetExamList', [
            'SettingsModel_throws' => ['fetch_all_table_new' => 'target exam query failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('target exam query failed', $decoded['message']);
    }

    public function testUpdateSettingsUpdatesConfigurationUsingPostPayload(): void
    {
        [$decoded, $controller] = $this->invokeSettings('update_settings');

        $this->assertSame('success', $decoded['status']);
        $this->assertSame('General Settings Updated', $decoded['message']);
        $this->assertSame('update_settings', $controller->SettingsModel->calls[0][0]);
        $this->assertSame(5, $controller->SettingsModel->calls[0][1][1]);
    }

    public function testUpdateSettingsSupportsRawJsonPayloadFallback(): void
    {
        [$decoded, $controller] = $this->invokeSettings('update_settings', [
            'post' => [],
            'rawInput' => json_encode($this->settingsPayload(), JSON_THROW_ON_ERROR),
        ]);

        $this->assertSame('success', $decoded['status']);
        $this->assertSame('UTC', $controller->SettingsModel->calls[0][1][0]['time_zone']);
    }

    public function testUpdateSettingsHandlesMissingFieldsAndInvalidPayloadFormat(): void
    {
        [$decoded] = $this->invokeSettings('update_settings', [
            'post' => [],
            'rawInput' => '{invalid json',
        ]);
        $this->assertSame('failed', $decoded['status']);
        $this->assertSame(REQUIRED_FIELD, $decoded['message']);

        [$decoded] = $this->invokeSettings('update_settings', [
            'post' => array_merge($this->settingsPayload(), ['currency' => '']),
        ]);
        $this->assertSame('failed', $decoded['status']);
        $this->assertSame(REQUIRED_FIELD, $decoded['message']);
    }

    public function testUpdateSettingsHandlesFailureNullResponseUnauthorizedAndException(): void
    {
        [$decoded] = $this->invokeSettings('update_settings', [
            'SettingsModel' => ['update_settings' => false],
        ]);
        $this->assertSame('failed', $decoded['status']);
        $this->assertSame('Ohh Someting went Wrong Please Try Again', $decoded['message']);

        [$decoded] = $this->invokeSettings('update_settings', [
            'SettingsModel' => ['update_settings' => null],
        ]);
        $this->assertSame('failed', $decoded['status']);

        [$decoded] = $this->invokeSettings('update_settings', [
            'headers' => [],
        ]);
        $this->assertFalse($decoded['status']);

        [$decoded] = $this->invokeSettings('update_settings', [
            'SettingsModel_throws' => ['update_settings' => 'settings update failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('settings update failed', $decoded['message']);
    }

    public function testUpdateSalaryPeriodUpdatesSalaryPeriod(): void
    {
        [$decoded, $controller] = $this->invokeSettings('updateSalaryPeriod');

        $this->assertSame('success', $decoded['status']);
        $this->assertSame('monthly', $decoded['data']['salary_period']);
        $this->assertSame(5, $controller->SettingsModel->calls[0][1][1]);
    }

    public function testUpdateSalaryPeriodHandlesMissingAndInvalidValues(): void
    {
        [$decoded] = $this->invokeSettings('updateSalaryPeriod', [
            'post' => [],
        ]);
        $this->assertSame('failed', $decoded['status']);
        $this->assertSame(REQUIRED_FIELD, $decoded['message']);

        [$decoded] = $this->invokeSettings('updateSalaryPeriod', [
            'post' => ['salary_period' => ''],
        ]);
        $this->assertSame('failed', $decoded['status']);
    }

    public function testUpdateSalaryPeriodHandlesFailureJwtAndDatabaseException(): void
    {
        [$decoded] = $this->invokeSettings('updateSalaryPeriod', [
            'SettingsModel' => ['update_settings' => false],
        ]);
        $this->assertSame('failed', $decoded['status']);
        $this->assertSame('Something went wrong!', $decoded['msg']);

        [$decoded] = $this->invokeSettings('updateSalaryPeriod', [
            'jwtExceptionMessage' => 'salary token failed',
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('salary token failed', $decoded['message']);

        [$decoded] = $this->invokeSettings('updateSalaryPeriod', [
            'SettingsModel_throws' => ['update_settings' => 'salary update failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('salary update failed', $decoded['message']);
    }

    private function invokeSettings(string $method, array $overrides = []): array
    {
        $options = $this->mergeOptions($this->baseOptions(), $overrides);
        $controller = $this->makeSettingsController(Settings::class, $options);
        [$output, $thrown] = $this->invokeController($controller, $method);
        $decoded = $this->assertJsonResponse($output, $thrown, $method);

        return [$decoded, $controller, $output, $thrown];
    }

    private function baseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer settings-token'],
            'post' => array_merge($this->settingsPayload(), ['salary_period' => 'monthly']),
            'rawInput' => '',
            'jwtData' => ['role' => 'school', 'ID' => 5, 'branchID' => 5, 'active_session' => 2025],
            'SettingsModel' => [
                'fetch_all_table_new' => [
                    ['id' => 1, 'name' => 'Final Exam', 'session_id' => 2025],
                ],
                'update_settings' => true,
            ],
        ];
    }

    private function settingsPayload(): array
    {
        return [
            'fk_branchId' => 5,
            'theme_primary' => '#123456',
            'theme_secondary' => '#654321',
            'logo' => 'logo.png',
            'country_code' => 'IN',
            'session_id' => 2025,
            'time_zone' => 'UTC',
            'currency' => 'INR',
        ];
    }
}
