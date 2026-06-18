<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if (!defined('BAD_REQUEST')) {
    define('BAD_REQUEST', 'BAD REQUEST');
}
if (!defined('REQUIRED_FIELD')) {
    define('REQUIRED_FIELD', 'REQUIRED FIELD');
}
if (!defined('NO_DATA_FOUND')) {
    define('NO_DATA_FOUND', 'NO DATA FOUND');
}
if (!defined('INVALID_PAGE_NUMBER')) {
    define('INVALID_PAGE_NUMBER', 'INVALID PAGE NUMBER');
}
if (!defined('INVALID_TOKEN')) {
    define('INVALID_TOKEN', 'INVALID TOKEN');
}
if (!defined('PLEASE_TRY_AGAIN')) {
    define('PLEASE_TRY_AGAIN', 'PLEASE TRY AGAIN');
}

require_once APPPATH . 'controllers/api/branchapi/GeneralSettings.php';

trait GeneralSettingsTestTrait
{
    protected function makeController(array $options = []): GeneralSettings
    {
        $options = array_merge([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => [],
            'post' => [],
            'json' => [],
            'rawInput' => null,
            'noJsonOverride' => false,
            'jwtData' => ['role' => 'school', 'ID' => 1, 'branchID' => 1],
            'jwtThrows' => false,
            'GeneralSettingModel' => [],
            'BranchModel' => [],
            'CommonModel' => [],
            'uploadDoUpload' => true,
        ], $options);

        if (!empty($options['noJsonOverride'])) {
            $controller = new class($options) extends GeneralSettings {
                private array $options;

                public function __construct(array $options)
                {
                    $this->options = $options;
                    if (array_key_exists('rawInput', $options)) {
                        $this->rawInput = $options['rawInput'];
                    }
                    parent::__construct();
                }
            };
        } else {
            $controller = new class($options) extends GeneralSettings {
                private array $options;

                public function __construct(array $options)
                {
                    $this->options = $options;
                    if (array_key_exists('rawInput', $options)) {
                        $this->rawInput = $options['rawInput'];
                    }
                    parent::__construct();
                }

                public function getJsonInput(): array
                {
                    return $this->options['json'] ?? [];
                }
            };
        }

        $controller->input = new GeneralSettingsFakeInput($options);
        $controller->objOfJwt = new GeneralSettingsFakeJwt($options);
        $controller->GeneralSettingModel = new GeneralSettingsFakeGeneralSettingModel($options);
        $controller->BranchModel = new GeneralSettingsFakeBranchModel($options);
        $controller->CommonModel = new GeneralSettingsFakeCommonModel($options);
        $controller->upload = new GeneralSettingsFakeUpload($options);
        $controller->load = new GeneralSettingsFakeLoader($controller, $options);

        return $controller;
    }

    protected function buildScenario(string $methodName, string $scenario): array
    {
        $options = $this->defaultSuccessOptions($methodName);
        $args = $this->defaultArgs($methodName);

        switch ($scenario) {
            case 'success':
            case 'json_response_validation':
                break;

            case 'invalid_request':
                $expected = $this->expectedHttpMethod($methodName);
                $options['server']['REQUEST_METHOD'] = $expected === 'GET' ? 'POST' : 'GET';
                break;

            case 'empty_request':
                $options = $this->applyEmptyRequest($methodName, $options);
                break;

            case 'validation_failure':
                $options = $this->applyValidationFailure($methodName, $options, false);
                break;

            case 'missing_field':
                $options = $this->applyValidationFailure($methodName, $options, true);
                break;

            case 'invalid_id':
                $options = $this->applyInvalidId($methodName, $options);
                $args = $this->applyInvalidIdArgs($methodName, $args);
                break;

            case 'authentication_failure':
                $options['headers'] = ['Authorization' => ''];
                $options['jwtThrows'] = true;
                break;

            case 'database_exception':
                $options['throwModel'] = true;
                $options['throwCommon'] = true;
                break;

            case 'edge_cases':
                $options = $this->withEmployeeRole($options);
                $options = $this->withModelFailure($methodName, $options);
                break;

            default:
                throw new InvalidArgumentException("Unknown scenario: {$scenario}");
        }

        return [$options, $args];
    }

    protected function applyInvalidId(string $methodName, array $options): array
    {
        switch ($methodName) {
            case 'shiftShowdata':
            case 'gettemplateDetailsByClassId':
                $options['get']['id'] = 0;
                $options['get']['class_id'] = 0;
                break;
            case 'sessiontable':
            case 'shiftTable':
            case 'getsetting_allowances_dedection':
                $options['get']['page'] = 0;
                $options['get']['per_page'] = 10;
                break;
            default:
                $options['post']['id'] = 0;
                $options['get']['id'] = 0;
                break;
        }
        return $options;
    }

    protected function applyEmptyRequest(string $methodName, array $options): array
    {
        $options['post'] = [];
        $options['json'] = [];
        $options['get'] = [];

        switch ($methodName) {
            case 'addFeesInfo':
                $options['json'] = ['arg' => []];
                break;
            case 'editshift':
                $options['post'] = ['id' => 1];
                break;
            case 'sessiontable':
            case 'shiftTable':
            case 'getsetting_allowances_dedection':
                $options['get'] = ['page' => 1, 'per_page' => 10];
                break;
        }

        return $options;
    }

    protected function applyInvalidIdArgs(string $methodName, array $args): array
    {
        return match ($methodName) {
            'deletesession', 'deleteshift', 'deleteTemplate', 'deletePayrollAllowncesDedection' => [0],
            default => $args,
        };
    }

    protected function applyValidationFailure(string $methodName, array $options, bool $missingOnlyOne): array
    {
        switch ($methodName) {
            case 'addorganizationSetting':
                $options['post'] = array_merge($options['post'], [
                    'name' => $missingOnlyOne ? ($options['post']['name'] ?? 'Org') : '',
                    'currency' => '',
                    'code' => '',
                    'time_zone' => '',
                ]);
                break;

            case 'addfeesreceipt':
                $options['json'] = array_merge($options['json'], [
                    'businessName' => $missingOnlyOne ? 'Business' : '',
                    'businessAddress' => '',
                ]);
                break;

            case 'addFeesInfo':
                $arg = $options['json']['arg'] ?? [];
                if (!is_array($arg)) {
                    $arg = [];
                }
                $arg = array_merge($arg, [
                    'Bussiness_name' => $missingOnlyOne ? 'Business' : '',
                    'receipt_prefix' => '',
                    'Bussiness_address' => '',
                    'recipt_start_number' => '',
                    'offical_number' => '',
                ]);
                $options['json'] = ['arg' => $arg];
                break;

            case 'addsession':
            case 'firsttime_settings_addsession':
            case 'editsession':
                $options['post'] = array_merge($options['post'], [
                    'name' => $missingOnlyOne ? '2025-2026' : '',
                    'start_date' => '',
                    'end_date' => '',
                ]);
                break;

            case 'addshift':
            case 'editshift':
                $options['post'] = array_merge($options['post'], [
                    'id' => $options['post']['id'] ?? 1,
                    'name' => $missingOnlyOne ? 'Morning' : '',
                    'start_time' => '',
                    'end_time' => '',
                ]);
                break;

            case 'updatelatefine':
                $options['post'] = array_merge($options['post'], [
                    'late_fine' => '',
                ]);
                break;

            case 'shiftTable':
            case 'getsetting_allowances_dedection':
                $options['get'] = array_merge($options['get'], [
                    'page' => 0,
                    'per_page' => 10,
                ]);
                break;

            case 'getlegalpage':
                $options['get'] = array_merge($options['get'], [
                    'page_name' => '',
                ]);
                break;

            default:
                $options['post'] = [];
                $options['get'] = $methodName === 'getlegalpage' ? ['page_name' => ''] : [];
                $options['json'] = [];
                break;
        }
        return $options;
    }

    protected function expectedHttpMethod(string $methodName): string
    {
        return match ($methodName) {
            'addfeesreceipt',
            'feereceiptdata',
            'addorganizationSetting',
            'firebaseJsonUpload',
            'addFeesInfo',
            'organizationsettingsData',
            'addsession',
            'firsttime_settings_addsession',
            'editsession',
            'setsession',
            'addWhatsappAlertSetting',
            'addsmsdetails',
            'alertdropdown',
            'addsmsalertsetting',
            'smsdetailsData',
            'feesReceiptSetting',
            'addshift',
            'editshift',
            'updatelatefine',
            'updateinoutsettings',
            'about_us',
            'terms',
            'privacy',
            'addsetting_allowances_dedection',
            'updatesetting_allowances_dedection',
            'upload_signature',
            'assign_templete' => 'POST',

            'deletesession',
            'deleteshift',
            'deleteTemplate',
            'deletePayrollAllowncesDedection' => 'DELETE',

            default => 'GET',
        };
    }

    protected function assertMethodExists(GeneralSettings $controller, string $methodName): void
    {
        TestCase::assertTrue(
            method_exists($controller, $methodName),
            "Controller method does not exist: {$methodName}"
        );
    }

    protected function invoke(GeneralSettings $controller, string $methodName, array $args = []): array
    {
        $this->assertMethodExists($controller, $methodName);
        ob_start();
        $thrown = null;
        try {
            $controller->{$methodName}(...$args);
        } catch (Throwable $t) {
            $thrown = $t;
        }
        $output = (string) ob_get_clean();
        return [$output, $thrown];
    }

    protected function withEmployeeRole(array $options): array
    {
        $options['jwtData'] = ['role' => 'employee', 'ID' => 10, 'branchID' => 1];
        return $options;
    }

    protected function withModelFailure(string $methodName, array $options): array
    {
        switch ($methodName) {
            case 'addfeesreceipt':
            case 'addWhatsappAlertSetting':
            case 'addsmsalertsetting':
            case 'feesReceiptSetting':
            case 'updatelatefine':
                $options['GeneralSettingModel']['addgeneralsettingsdata'] = false;
                break;
            case 'addFeesInfo':
                $options['GeneralSettingModel']['addFeesInfo'] = false;
                break;
            case 'addorganizationSetting':
                $options['GeneralSettingModel']['addgeneralsettingsdata'] = false;
                $options['GeneralSettingModel']['inoutSetting'] = false;
                break;
            case 'feereceiptdata':
            case 'organizationsettingsData':
            case 'smsalertsettingData':
            case 'smsdetailsData':
            case 'feesReceiptSettingData':
                $options['GeneralSettingModel']['generalsettingsData'] = false;
                break;
            case 'getorganizationsettingsData':
                $options['GeneralSettingModel']['organizationsettingsDatas'] = false;
                break;
            case 'currencyDropdown':
                $options['GeneralSettingModel']['currencyDropdown'] = false;
                break;
            case 'contrycodeDropdown':
                $options['GeneralSettingModel']['contrycodeDropdown'] = false;
                break;
            case 'timezoneDropdown':
                $options['GeneralSettingModel']['timezoneDropdown'] = false;
                break;
            case 'getAffliatedBoardsDropDown':
                $options['GeneralSettingModel']['boardsDropdown'] = false;
                break;
            case 'getFeesInfo':
                $options['CommonModel']['fetch_all_table_new'] = false;
                break;
            case 'addsession':
            case 'firsttime_settings_addsession':
            case 'addshift':
                $options['CommonModel']['data_insert'] = false;
                break;
            case 'editsession':
            case 'editshift':
            case 'updatesetting_allowances_dedection':
                $options['CommonModel']['data_update'] = false;
                break;
            case 'deletesession':
            case 'deleteshift':
            case 'deleteTemplate':
            case 'deletePayrollAllowncesDedection':
                $options['CommonModel']['data_remove'] = false;
                break;
            case 'sessiondropdown':
                $options['CommonModel']['getdropdown'] = false;
                break;
            case 'setsession':
                $options['GeneralSettingModel']['updateSession'] = false;
                break;
            case 'currentsession':
                $options['GeneralSettingModel']['currentsessionModel'] = false;
                break;
            case 'shiftShowdata':
                $options['GeneralSettingModel']['getshiftData'] = false;
                break;
            case 'shiftDropdown':
                $options['GeneralSettingModel']['fetchshiftdropdown'] = false;
                break;
            case 'shiftTable':
                $options['CommonModel']['getTotalRows'] = 0;
                break;
            case 'getlatefine':
                $options['GeneralSettingModel']['getlatefine'] = false;
                break;
            case 'updateinoutsettings':
                $options['GeneralSettingModel']['inpoutSettings'] = false;
                break;
            case 'about_us':
            case 'terms':
            case 'privacy':
                $options['GeneralSettingModel']['legal_page'] = false;
                break;
            case 'getlegalpage':
                $options['CommonModel']['fetch_all_table_new'] = false;
                break;
            case 'addsetting_allowances_dedection':
                $options['CommonModel']['data_insert'] = false;
                break;
            case 'getsetting_allowances_dedection':
                $options['CommonModel']['getTotalRows'] = 0;
                break;
            case 'getsetting_allowances_dedectionById':
            case 'getsetting_allowances_dedectionBranch':
                $options['CommonModel']['fetch_all_table_new'] = false;
                break;
            case 'getIDcardHeaderFooter':
                $options['GeneralSettingModel']['getSchoolAlldetailsForIDcard'] = false;
                break;
            case 'getmarkssheetTemplate':
                $options['GeneralSettingModel']['getmarkssheetTemplate'] = false;
                break;
            case 'assign_templete':
                $options['GeneralSettingModel']['assign_templete'] = false;
                break;
            case 'getassign_templete':
                $options['GeneralSettingModel']['getassign_templete'] = false;
                break;
            case 'gettemplateDetailsByClassId':
                $options['GeneralSettingModel']['gettemplateDetailsByClassId'] = false;
                break;
        }
        return $options;
    }

    protected function assertJsonOrException(string $output, ?Throwable $thrown, string $context): void
    {
        TestCase::assertNull($thrown, $context . ($thrown ? (' threw: ' . $thrown::class . ': ' . $thrown->getMessage()) : ''));
        TestCase::assertNotSame('', trim($output), $context . ' produced empty output');
        TestCase::assertJson($output, $context . " produced non-JSON: {$output}");
        $decoded = json_decode($output, true);
        TestCase::assertIsArray($decoded, $context . ' decoded JSON was not an array');
        $isStatusWrapper = array_key_exists('Status', $decoded);
        $isStatusMessage = array_key_exists('status', $decoded) && array_key_exists('message', $decoded);
        $isFailedWrapper = array_key_exists('failed', $decoded) || array_key_exists('Failed', $decoded);
        $isList = function_exists('array_is_list')
            ? array_is_list($decoded)
            : (array_keys($decoded) === range(0, max(0, count($decoded) - 1)));
        TestCase::assertTrue($isStatusWrapper || $isStatusMessage || $isFailedWrapper || $isList || $decoded === [], $context . ' JSON shape not recognized');
    }

    protected function defaultSuccessOptions(string $methodName): array
    {
        $http = $this->expectedHttpMethod($methodName);
        $get = ['id' => 1, 'page' => 1, 'per_page' => 10, 'page_name' => 'about_us', 'class_id' => 1];
        $post = [
            'name' => '2025-2026',
            'currency' => 'INR',
            'code' => '+91',
            'time_zone' => 'Asia/Kolkata',
            'logo' => 'logo.png',
            'address' => 'Address',
            'json_file' => 'firebase.json',
            'start_date' => '2025-04-01',
            'end_date' => '2026-03-31',
            'id' => 1,
            'session' => 1,
            'title' => 'Setting',
            'api_key' => 'key',
            'url' => 'https://example.test',
            'sender_name' => 'SENDER',
            'token' => 'token',
            'automatic' => 'YES',
            'fees' => 1,
            'notice' => 1,
            'promotion' => 1,
            'rollnumber' => 'YES',
            'address' => 'YES',
            'gardianname' => 'YES',
            'authorizedsignatory' => 'YES',
            'parentsignatory' => 'YES',
            'number_of_receipt' => 1,
            'upfront_payment_months' => 0,
            'previois_fees' => 0,
            'late_fine' => 10,
            'fine_start_after_nodays' => 0,
            'in_from' => '09:00',
            'lunch_from' => '13:00',
            'lunch_to' => '13:30',
            'tea_break_from' => '16:00',
            'tea_break_to' => '16:15',
            'out_from' => '17:00',
            'out_to' => '18:00',
            'class_id' => [1],
            'temp_id' => 1,
            'ui_id' => 1,
            'shift_start_from' => '08:00',
            'shift_start_to' => '09:00',
            'shift_end_from' => '16:00',
            'shift_end_to' => '17:00',
            'start_time' => '09:00',
            'end_time' => '17:00',
            'late_fine' => 10,
            'Amount' => 100,
            'amount_type' => 'Fixed',
            'type' => 'Allowances',
        ];

        $json = match ($methodName) {
            'addfeesreceipt' => ['businessName' => 'My Business', 'businessAddress' => 'Address', 'cin' => '', 'email' => 'a@b.c', 'note' => ''],
            'addFeesInfo' => ['arg' => ['Bussiness_name' => 'My Business', 'receipt_prefix' => 'RC', 'Bussiness_address' => 'Address', 'recipt_start_number' => 1, 'offical_number' => '999', 'cin' => '', 'fees_receipt_logo' => 'x.png', 'school_Code' => '', 'school_no' => '', 'affiliation_no' => '', 'affiliation_desc' => '', 'udise_code' => '', 'stamp' => 's.png', 'principal_signature' => 'p.png', 'manager_signature' => 'm.png', 'email_id' => 'a@b.c', 'color_code' => '#000', 'fontcolor_code' => '#fff', 'note' => '', 'state_id' => 1]],
            'addWhatsappAlertSetting' => ['title' => 'whatsapp', 'api_key' => 'key', 'url' => 'https://x', 'sender_name' => 'x', 'token' => 't', 'automatic' => 'YES'],
            'addsmsdetails' => ['title' => 'sms', 'type' => 'sms', 'api_key' => 'key', 'url' => 'https://x', 'sender_name' => 'x', 'token' => 't', 'automatic' => 'YES', 'instance_id' => ''],
            'addsmsalertsetting' => ['fees' => 1, 'notice' => 1, 'promotion' => 1],
            'about_us' => ['about_data' => 'About'],
            'terms' => ['terms_data' => 'Terms'],
            'privacy' => ['privacy_data' => 'Privacy'],
            default => [],
        };

        $commonOverrides = [
            'CommonModel' => [
                'data_update' => true,
                'data_insert' => 1,
                'data_remove' => true,
                'fetch_all_table_new' => [['id' => 1]],
                'getimagebyID' => [],
                'getdropdown' => [['value' => 1, 'label' => '2025-2026']],
                'fetchalldropdown' => [['id' => 1, 'name' => 'daily']],
                'getTotalRows' => 2,
            ],
            'GeneralSettingModel' => [
                'addgeneralsettingsdata' => 1,
                'generalsettingsData' => [['id' => 1]],
                'addFeesInfo' => true,
                'fees_recipt_settings' => true,
                'organizationsettingsDatas' => [['affliated_board_id' => 1]],
                'currencyDropdown' => [['id' => 1, 'name' => 'INR']],
                'contrycodeDropdown' => [['id' => 1, 'name' => '+91']],
                'timezoneDropdown' => [['id' => 1, 'name' => 'Asia/Kolkata']],
                'boardsDropdown' => [['id' => 1, 'name' => 'CBSE']],
                'updateSession' => true,
                'currentsessionModel' => [['id' => 1, 'name' => '2025-2026']],
                'getshiftData' => [['office_shift_id' => 1]],
                'fetchshiftdropdown' => [['value' => 1, 'label' => 'Morning']],
                'fetchShifttable' => [['office_shift_id' => 1]],
                'getlatefine' => [['fine_amount' => 10]],
                'inpoutSettings' => true,
                'legal_page' => true,
                'getSchoolAlldetailsForIDcard' => [['name' => 'School']],
                'getmarkssheetTemplate' => [['id' => 1]],
                'assign_templete' => true,
                'getassign_templete' => [['id' => 1]],
                'gettemplateDetailsByClassId' => [['id' => 1]],
            ],
            'BranchModel' => [
                'getbranchDataFirstTimemulti' => [['branch_id' => 1]],
                'genral_settings' => [['genrall_settings' => 'Complete']],
            ],
        ];

        $server = ['REQUEST_METHOD' => $http];

        return array_merge([
            'server' => $server,
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => $get,
            'post' => $post,
            'json' => $json,
        ], $commonOverrides);
    }

    protected function defaultArgs(string $methodName): array
    {
        return match ($methodName) {
            'deletesession', 'deleteshift', 'deleteTemplate', 'deletePayrollAllowncesDedection' => [1],
            default => [],
        };
    }
}

final class GeneralSettingsFakeInput
{
    private array $options;

    public function __construct(array $options)
    {
        $this->options = $options;
    }

    public function server(string $key)
    {
        return $this->options['server'][$key] ?? null;
    }

    public function request_headers(): array
    {
        return $this->options['headers'] ?? [];
    }

    public function post(?string $key = null)
    {
        $post = $this->options['post'] ?? [];
        if ($key === null) {
            return $post;
        }
        return $post[$key] ?? null;
    }

    public function get(?string $key = null)
    {
        $get = $this->options['get'] ?? [];
        if ($key === null) {
            return $get;
        }
        return $get[$key] ?? null;
    }
}

final class GeneralSettingsFakeJwt
{
    private array $options;

    public function __construct(array $options)
    {
        $this->options = $options;
    }

    public function DecodeToken($token): array
    {
        if (!empty($this->options['jwtThrows'])) {
            throw new Exception('Invalid token');
        }
        return $this->options['jwtData'] ?? [];
    }
}

final class GeneralSettingsFakeLoader
{
    private GeneralSettings $controller;
    private array $options;

    public function __construct(GeneralSettings $controller, array $options)
    {
        $this->controller = $controller;
        $this->options = $options;
    }

    public function model(string $name): void {}

    public function helper(string $name): void {}

    public function library(string $name, array $params = []): void
    {
        if ($name === 'upload') {
            $this->controller->upload = new GeneralSettingsFakeUpload($this->options);
        }
    }
}

final class GeneralSettingsFakeUpload
{
    private array $options;

    public function __construct(array $options)
    {
        $this->options = $options;
    }

    public function do_upload(string $field): bool
    {
        return $this->options['uploadDoUpload'] ?? true;
    }

    public function initialize(array $config): void {}
}

final class GeneralSettingsFakeBranchModel
{
    private array $options;

    public function __construct(array $options)
    {
        $this->options = $options;
    }

    public function __call(string $name, array $args)
    {
        $key = "BranchModel.{$name}";
        return $this->options[$key] ?? ($this->options['BranchModel'][$name] ?? []);
    }
}

final class GeneralSettingsFakeGeneralSettingModel
{
    private array $options;

    public function __construct(array $options)
    {
        $this->options = $options;
    }

    public function __call(string $name, array $args)
    {
        if (!empty($this->options['throwModel'])) {
            throw new Exception('DB exception');
        }
        return $this->options["GeneralSettingModel.{$name}"] ?? ($this->options['GeneralSettingModel'][$name] ?? ($name === 'addFeesInfo' ? true : [['id' => 1]]));
    }
}

final class GeneralSettingsFakeCommonModel
{
    private array $options;

    public function __construct(array $options)
    {
        $this->options = $options;
    }

    public function __call(string $name, array $args)
    {
        if (!empty($this->options['throwCommon'])) {
            throw new Exception('DB exception');
        }
        return $this->options["CommonModel.{$name}"] ?? ($this->options['CommonModel'][$name] ?? true);
    }
}
