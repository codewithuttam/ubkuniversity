<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/GeneralSettingsTestBase.php';

final class GeneralSettingsOrganizationTest extends TestCase
{
    use GeneralSettingsTestTrait;

    public static function organizationMethods(): array
    {
        return [
            'addorganizationSetting',
            'organizationsettingsData',
            'getorganizationsettingsData',
            'currencyDropdown',
            'contrycodeDropdown',
            'timezoneDropdown',
            'getAffliatedBoardsDropDown',
            'addFeesInfo',
            'getFeesInfo',
            'addfeesreceipt',
            'feereceiptdata',
            'feesReceiptSetting',
            'feesReceiptSettingData',
            'updateinoutsettings',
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

    public static function organizationScenarioProvider(): array
    {
        $out = [];
        foreach (self::organizationMethods() as $method) {
            foreach (self::scenarios() as $scenario) {
                $out[] = [$method, $scenario];
            }
        }
        return $out;
    }

    /**
     * @dataProvider organizationScenarioProvider
     */
    public function testOrganizationScenarios(string $methodName, string $scenario): void
    {
        [$options, $args] = $this->buildScenario($methodName, $scenario);
        $controller = $this->makeController($options);
        [$output, $thrown] = $this->invoke($controller, $methodName, $args);
        $this->assertJsonOrException($output, $thrown, "{$methodName} {$scenario}");
    }

    public function testJsonBodyFallbackUsesRawRequestBody(): void
    {
        $options = $this->defaultSuccessOptions('addfeesreceipt');
        $options['noJsonOverride'] = true;
        $options['rawInput'] = json_encode(['businessName' => 'Business', 'businessAddress' => 'Address', 'cin' => '', 'email' => 'a@b.c', 'note' => '']);
        $controller = $this->makeController($options);
        [$output, $thrown] = $this->invoke($controller, 'addfeesreceipt');
        $this->assertJsonOrException($output, $thrown, 'addfeesreceipt raw body fallback');
    }

    public function testAddOrganizationSettingDeletesOldFilesWhenDifferent(): void
    {
        $cwd = getcwd();
        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gs_org_' . bin2hex(random_bytes(4));
        mkdir($tmp, 0777, true);
        chdir($tmp);

        mkdir('uploads/firebase-token', 0777, true);
        mkdir('uploads/branch/logo', 0777, true);
        file_put_contents('uploads/firebase-token/old.json', '{}');
        file_put_contents('uploads/branch/logo/old.png', 'x');

        $options = $this->defaultSuccessOptions('addorganizationSetting');
        $options['post']['json_file'] = 'new.json';
        $options['post']['logo'] = 'new.png';
        $options['CommonModel']['getimagebyID'] = [
            ['json_file' => 'old.json', 'logo' => 'old.png'],
        ];
        $controller = $this->makeController($options);
        [$output, $thrown] = $this->invoke($controller, 'addorganizationSetting');
        $this->assertJsonOrException($output, $thrown, 'addorganizationSetting delete old files');
        $this->assertFileDoesNotExist('uploads/firebase-token/old.json');
        $this->assertFileDoesNotExist('uploads/branch/logo/old.png');

        chdir($cwd ?: 'e:\\');
    }

    public function testAddFeesInfoDeletesOldFilesWhenDifferent(): void
    {
        $cwd = getcwd();
        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gs_fees_' . bin2hex(random_bytes(4));
        mkdir($tmp, 0777, true);
        chdir($tmp);

        mkdir('uploads/branch/logo', 0777, true);
        file_put_contents('uploads/branch/logo/old_logo.png', 'x');
        file_put_contents('uploads/branch/logo/old_principal.png', 'x');
        file_put_contents('uploads/branch/logo/old_manager.png', 'x');
        file_put_contents('uploads/branch/logo/old_stamp.png', 'x');

        $options = $this->defaultSuccessOptions('addFeesInfo');
        $options['json'] = [
            'arg' => [
                'Bussiness_name' => 'My Business',
                'receipt_prefix' => 'RC',
                'Bussiness_address' => 'Address',
                'recipt_start_number' => 1,
                'offical_number' => '999',
                'cin' => '',
                'fees_receipt_logo' => 'new_logo.png',
                'school_Code' => '',
                'school_no' => '',
                'affiliation_no' => '',
                'affiliation_desc' => '',
                'udise_code' => '',
                'stamp' => 'new_stamp.png',
                'principal_signature' => 'new_principal.png',
                'manager_signature' => 'new_manager.png',
                'email_id' => 'a@b.c',
                'color_code' => '#000',
                'fontcolor_code' => '#fff',
                'note' => '',
                'state_id' => 1,
            ],
        ];
        $options['CommonModel']['getimagebyID'] = [
            [
                'fees_receipt_logo' => 'old_logo.png',
                'principal_signature' => 'old_principal.png',
                'manager_signature' => 'old_manager.png',
                'stamp' => 'old_stamp.png',
            ],
        ];

        $controller = $this->makeController($options);
        [$output, $thrown] = $this->invoke($controller, 'addFeesInfo');
        $this->assertJsonOrException($output, $thrown, 'addFeesInfo delete old files');
        $this->assertFileDoesNotExist('uploads/branch/logo/old_logo.png');
        $this->assertFileDoesNotExist('uploads/branch/logo/old_principal.png');
        $this->assertFileDoesNotExist('uploads/branch/logo/old_manager.png');
        $this->assertFileDoesNotExist('uploads/branch/logo/old_stamp.png');

        chdir($cwd ?: 'e:\\');
    }
}
