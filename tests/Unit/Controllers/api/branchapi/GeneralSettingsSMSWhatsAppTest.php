<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/GeneralSettingsTestBase.php';

final class GeneralSettingsSMSWhatsAppTest extends TestCase
{
    use GeneralSettingsTestTrait;

    public static function smsMethods(): array
    {
        return [
            'addWhatsappAlertSetting',
            'addsmsdetails',
            'alertdropdown',
            'addsmsalertsetting',
            'smsalertsettingData',
            'smsdetailsData',
        ];
    }

    public static function scenarios(): array
    {
        return [
            'success',
            'validation_failure',
            'empty_request',
            'invalid_request',
            'missing_field',
            'invalid_id',
            'authentication_failure',
            'database_exception',
            'json_response_validation',
            'edge_cases',
        ];
    }

    public static function smsScenarioProvider(): array
    {
        $out = [];
        foreach (self::smsMethods() as $method) {
            foreach (self::scenarios() as $scenario) {
                $out[] = [$method, $scenario];
            }
        }
        return $out;
    }

    /**
     * @dataProvider smsScenarioProvider
     */
    public function testSmsScenarios(string $methodName, string $scenario): void
    {
        [$options, $args] = $this->buildScenario($methodName, $scenario);
        $controller = $this->makeController($options);
        [$output, $thrown] = $this->invoke($controller, $methodName, $args);
        $this->assertJsonOrException($output, $thrown, "{$methodName} {$scenario}");
    }

    public function testAddSmsDetailsCoversWhatsappBranch(): void
    {
        $options = $this->defaultSuccessOptions('addsmsdetails');
        $options['json'] = ['title' => 'x', 'type' => 'whatsapp', 'instance_id' => 'iid', 'token' => 't', 'automatic' => 'YES', 'api_key' => '', 'url' => '', 'sender_name' => ''];
        $controller = $this->makeController($options);
        [$output, $thrown] = $this->invoke($controller, 'addsmsdetails');
        $this->assertJsonOrException($output, $thrown, 'addsmsdetails whatsapp');
    }
}
