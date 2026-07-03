<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if (!defined('BASEPATH')) {
    define('BASEPATH', __DIR__ . DIRECTORY_SEPARATOR);
}
if (!defined('APPPATH')) {
    define('APPPATH', dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR);
}

final class AlertHelperLoaderDouble
{
    public array $models = [];

    public function model(string $name): void
    {
        $this->models[] = $name;
    }
}

final class AlertHelperModelDouble
{
    public array $insertCalls = [];

    public function data_insert(string $table, array $data): bool
    {
        $this->insertCalls[] = [$table, $data];
        return true;
    }
}

final class AlertHelperNotificationDouble
{
    public function getpushNotificationStudentAndNameById(int $branchID, int $studentId): array
    {
        return [[
            'full_name' => 'Student One',
            'branch_name' => 'Test Branch',
            'guardian_phone' => '9999999999',
            'device_token' => $GLOBALS['alert_helper_device_token'] ?? 'device-token',
        ]];
    }
}

if (!function_exists('sendSms')) {
    function sendSms(string $message, string $guardianPhone, string $studentName, string $dateTime): void
    {
        $GLOBALS['alert_helper_sms_calls'][] = compact('message', 'guardianPhone', 'studentName', 'dateTime');
    }
}

if (!function_exists('sendWhatsapp')) {
    function sendWhatsapp(int $branchID, string $message, string $guardianPhone): void
    {
        $GLOBALS['alert_helper_wp_calls'][] = compact('branchID', 'message', 'guardianPhone');
    }
}

if (!function_exists('pushnotificationCommunicationNew')) {
    function pushnotificationCommunicationNew(string $title, string $message, string $token, string $type, int $branchID): void
    {
        $GLOBALS['alert_helper_push_calls'][] = compact('title', 'message', 'token', 'type', 'branchID');
    }
}

if (!function_exists('get_instance')) {
    function get_instance()
    {
        return $GLOBALS['alert_helper_ci'];
    }
}

require_once APPPATH . 'helpers/alert_helper.php';

/**
 * @runInSeparateProcess
 * @preserveGlobalState disabled
 */
final class AlertHelperTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $ci = new stdClass();
        $ci->load = new AlertHelperLoaderDouble();
        $ci->CommonModel = new AlertHelperModelDouble();
        $ci->NotificationModel = new AlertHelperNotificationDouble();

        $GLOBALS['alert_helper_ci'] = $ci;
        $GLOBALS['core_controller_instance'] = $ci;
        $GLOBALS['alert_helper_sms_calls'] = [];
        $GLOBALS['alert_helper_wp_calls'] = [];
        $GLOBALS['alert_helper_push_calls'] = [];
        $GLOBALS['alert_helper_device_token'] = 'device-token';
    }

    protected function tearDown(): void
    {
        unset(
            $GLOBALS['alert_helper_ci'],
            $GLOBALS['core_controller_instance'],
            $GLOBALS['alert_helper_sms_calls'],
            $GLOBALS['alert_helper_wp_calls'],
            $GLOBALS['alert_helper_push_calls'],
            $GLOBALS['alert_helper_device_token']
        );

        parent::tearDown();
    }

    public static function alertTypeProvider(): array
    {
        return [
            ['all', 1, 1, 1],
            ['sms', 1, 0, 1],
            ['wp', 0, 1, 1],
            ['notification', 0, 0, 1],
            ['unknown', 0, 0, 0],
        ];
    }

    /**
     * @dataProvider alertTypeProvider
     */
    public function testFeesReceiptAlertHandlesAllSwitchBranches(string $type, int $smsCalls, int $wpCalls, int $pushCalls): void
    {
        feesReciptalert($type, 'Success', 10, '500', 'RCT-1', 5);

        $this->assertCount(1, $GLOBALS['alert_helper_ci']->CommonModel->insertCalls);
        $this->assertSame($smsCalls, count($GLOBALS['alert_helper_sms_calls']));
        $this->assertSame($wpCalls, count($GLOBALS['alert_helper_wp_calls']));
        $this->assertSame($pushCalls, count($GLOBALS['alert_helper_push_calls']));
    }

    public function testFeesReceiptAlertBuildsFailureMessageWithoutPushWhenTokenIsEmpty(): void
    {
        $GLOBALS['alert_helper_device_token'] = '';

        feesReciptalert('notification', 'Failed', 10, '500', 'RCT-1', 5);

        $inserted = $GLOBALS['alert_helper_ci']->CommonModel->insertCalls[0][1];
        $this->assertStringContainsString('payment of 500 has been failed', $inserted['message']);
        $this->assertSame([], $GLOBALS['alert_helper_push_calls']);
    }
}
