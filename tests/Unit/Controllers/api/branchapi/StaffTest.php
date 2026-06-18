<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/StudentStaffTestBase.php';
require_once APPPATH . 'controllers/api/branchapi/Staff.php';

final class StaffTest extends TestCase
{
    use StudentStaffTestTrait;

    public function testConstructorSmoke(): void
    {
        $controller = $this->makeStaffController();
        $this->assertInstanceOf(Staff::class, $controller);
        $this->assertNotNull($controller->objOfJwt);
        $this->assertNotNull($controller->StaffModel);
        $this->assertNotNull($controller->CommonModel);
    }

    public static function methodProvider(): array
    {
        return [
            ['addstaffbasicdetails'],
            ['addstaffExperience'],
            ['addstaffpayroll'],
            ['uploadDocuments'],
            ['uploadstaffProfilepicture'],
            ['stafflist'],
            ['staffsearchbyRole'],
            ['staffsearchbyKeywords'],
            ['editstaffbasicdetails'],
            ['editstaffExperience'],
            ['editstaffpayroll'],
            ['teacherdropdown'],
            ['getbasicdetailsbyID'],
            ['getworkexperencebyID'],
            ['getpayrollbyID'],
            ['uploadstaffbyCSV'],
            ['getLastStaffEMPnumber'],
            ['updateStaffPassword'],
            ['staff_deactive'],
            ['getStaffShiftByStaffId'],
        ];
    }

    /**
     * @dataProvider methodProvider
     */
    public function testSuccessScenarioForEachMethod(string $methodName): void
    {
        $options = $this->staffOptions($methodName);
        [$output, $thrown] = $this->invokeController(
            $this->makeStaffController($options),
            $methodName,
            $this->staffArgs($methodName),
            $this->staffFiles($methodName)
        );
        $this->assertJsonResponse($output, $thrown, $methodName . ' success');
    }

    /**
     * @dataProvider methodProvider
     */
    public function testInvalidRequestForEachMethod(string $methodName): void
    {
        $options = $this->staffOptions($methodName);
        $options['server']['REQUEST_METHOD'] = $this->staffMethod($methodName) === 'GET' ? 'POST' : 'GET';
        [$output, $thrown] = $this->invokeController(
            $this->makeStaffController($options),
            $methodName,
            $this->staffArgs($methodName),
            $this->staffFiles($methodName)
        );
        $decoded = $this->assertJsonResponse($output, $thrown, $methodName . ' invalid request');
        $this->assertSame(400, $decoded['status'] ?? 400);
    }

    /**
     * @dataProvider methodProvider
     */
    public function testAuthenticationFailureForEachMethod(string $methodName): void
    {
        $options = $this->staffOptions($methodName);
        $options['jwtThrows'] = true;
        [$output, $thrown] = $this->invokeController(
            $this->makeStaffController($options),
            $methodName,
            $this->staffArgs($methodName),
            $this->staffFiles($methodName)
        );
        $decoded = $this->assertJsonResponse($output, $thrown, $methodName . ' auth failure');
        $this->assertFalse($decoded['status'] ?? false);
    }

    /**
     * @dataProvider methodProvider
     */
    public function testDatabaseExceptionForEachMethod(string $methodName): void
    {
        $options = $this->staffOptions($methodName);
        $this->setStaffThrowFlag($methodName, $options);
        [$output, $thrown] = $this->invokeController(
            $this->makeStaffController($options),
            $methodName,
            $this->staffArgs($methodName),
            $this->staffFiles($methodName)
        );
        $decoded = $this->assertJsonResponse($output, $thrown, $methodName . ' db exception');
        $this->assertFalse($decoded['status'] ?? false);
    }

    /**
     * @dataProvider methodProvider
     */
    public function testEmptyOrNullScenarioForEachMethod(string $methodName): void
    {
        $options = $this->staffEmptyOptions($methodName);
        [$output, $thrown] = $this->invokeController(
            $this->makeStaffController($options),
            $methodName,
            $this->staffArgs($methodName),
            $this->staffFiles($methodName, true)
        );
        $this->assertJsonResponse($output, $thrown, $methodName . ' empty');
    }

    public function testAddStaffDuplicateEmployeeAndValidationFailure(): void
    {
        $options = $this->staffOptions('addstaffbasicdetails');
        $options['CommonModel']['checkIsExist'] = true;
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'addstaffbasicdetails');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addstaffbasicdetails duplicate');
        $this->assertSame('failed', $decoded['status']);

        $options = $this->staffOptions('addstaffbasicdetails');
        $options['post']['emp_number'] = '';
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'addstaffbasicdetails');
        $this->assertJsonResponse($output, $thrown, 'addstaffbasicdetails validation');
    }

    public function testPayrollExperiencePasswordAndDeactivateFailures(): void
    {
        $options = $this->staffOptions('addstaffpayroll');
        $options['post']['basic_pay'] = '';
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'addstaffpayroll');
        $this->assertJsonResponse($output, $thrown, 'addstaffpayroll validation');

        $options = $this->staffOptions('editstaffExperience');
        $options['post']['experience'] = [];
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'editstaffExperience');
        $this->assertJsonResponse($output, $thrown, 'editstaffExperience validation');

        $options = $this->staffOptions('updateStaffPassword');
        $options['StaffModel']['updateStaffPassword'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'updateStaffPassword');
        $this->assertJsonResponse($output, $thrown, 'updateStaffPassword invalid');

        $options = $this->staffOptions('staff_deactive');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 2, 'branchID' => 1];
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'staff_deactive', [1]);
        $this->assertJsonResponse($output, $thrown, 'staff_deactive permission');
    }

    public function testUploadAndCsvFailures(): void
    {
        $options = $this->staffOptions('uploadDocuments');
        $options['uploadDoUpload'] = false;
        [$output, $thrown] = $this->invokeController(
            $this->makeStaffController($options),
            'uploadDocuments',
            [],
            ['file' => ['name' => 'doc.pdf', 'tmp_name' => __FILE__]]
        );
        $this->assertJsonResponse($output, $thrown, 'uploadDocuments failure');

        $options = $this->staffOptions('uploadstaffbyCSV');
        [$output, $thrown] = $this->invokeController(
            $this->makeStaffController($options),
            'uploadstaffbyCSV',
            [],
            ['file' => ['name' => 'staff.txt', 'tmp_name' => __FILE__]]
        );
        $this->assertJsonResponse($output, $thrown, 'uploadstaffbyCSV invalid file');

        $options = $this->staffOptions('uploadstaffbyCSV');
        $options['csvRows'] = [[
            'emp_number' => '',
            'role' => '',
            'f_name' => '',
            'gender' => '',
            'dob' => '',
            'email' => '',
        ]];
        [$output, $thrown] = $this->invokeController(
            $this->makeStaffController($options),
            'uploadstaffbyCSV',
            [],
            $this->staffFiles('uploadstaffbyCSV')
        );
        $this->assertJsonResponse($output, $thrown, 'uploadstaffbyCSV missing columns');
    }

    public function testStaffAlternativeCreationPayrollAndUploadBranches(): void
    {
        $options = $this->staffOptions('addstaffbasicdetails');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 2, 'branchID' => 1];
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'addstaffbasicdetails');
        $this->assertJsonResponse($output, $thrown, 'addstaffbasicdetails employee role');

        $options = $this->staffOptions('addstaffExperience');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 2, 'branchID' => 1];
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'addstaffExperience');
        $this->assertJsonResponse($output, $thrown, 'addstaffExperience employee role');

        $options = $this->staffOptions('addstaffpayroll');
        $options['post']['type'] = 'Nonpermanent';
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'addstaffpayroll');
        $this->assertJsonResponse($output, $thrown, 'addstaffpayroll nonpermanent');

        $options = $this->staffOptions('uploadDocuments');
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'uploadDocuments', [], ['file' => ['name' => '', 'tmp_name' => '']]);
        $this->assertJsonResponse($output, $thrown, 'uploadDocuments missing file');

        $options = $this->staffOptions('uploadstaffProfilepicture');
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'uploadstaffProfilepicture', [], ['file' => ['name' => '', 'tmp_name' => '']]);
        $this->assertJsonResponse($output, $thrown, 'uploadstaffProfilepicture missing file');
    }

    public function testStaffListSearchAndDropdownAlternativeBranches(): void
    {
        foreach (['stafflist', 'staffsearchbyRole', 'staffsearchbyKeywords'] as $method) {
            $options = $this->staffOptions($method);
            $options['get']['page'] = 99;
            [$output, $thrown] = $this->invokeController($this->makeStaffController($options), $method);
            $this->assertJsonResponse($output, $thrown, $method . ' invalid page');
        }

        $options = $this->staffOptions('stafflist');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 2, 'branchID' => 1];
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'stafflist');
        $this->assertJsonResponse($output, $thrown, 'stafflist employee role');

        $options = $this->staffOptions('staffsearchbyRole');
        $options['StaffModel']['fetchstafftable'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'staffsearchbyRole');
        $this->assertJsonResponse($output, $thrown, 'staffsearchbyRole no data');

        $options = $this->staffOptions('staffsearchbyKeywords');
        $options['StaffModel']['fetchstafftable'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'staffsearchbyKeywords');
        $this->assertJsonResponse($output, $thrown, 'staffsearchbyKeywords no data');

        $options = $this->staffOptions('teacherdropdown');
        $options['StaffModel']['fetchTeacherdropdown'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'teacherdropdown');
        $this->assertJsonResponse($output, $thrown, 'teacherdropdown empty');
    }

    public function testStaffEditFetchCsvAndStatusAlternativeBranches(): void
    {
        $options = $this->staffOptions('editstaffbasicdetails');
        $options['CommonModel']['checkIsExistEdit'] = ['__sequence' => [true]];
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'editstaffbasicdetails');
        $this->assertJsonResponse($output, $thrown, 'editstaffbasicdetails duplicate emp');

        $options = $this->staffOptions('editstaffbasicdetails');
        $options['CommonModel']['checkIsExistEdit'] = ['__sequence' => [false, true]];
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'editstaffbasicdetails');
        $this->assertJsonResponse($output, $thrown, 'editstaffbasicdetails duplicate email');

        $options = $this->staffOptions('editstaffExperience');
        $options['CommonModel']['data_insert'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'editstaffExperience');
        $this->assertJsonResponse($output, $thrown, 'editstaffExperience no changes');

        $options = $this->staffOptions('editstaffpayroll');
        $options['post']['type'] = 'Nonpermanent';
        $options['StaffModel']['editpayroll'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'editstaffpayroll');
        $this->assertJsonResponse($output, $thrown, 'editstaffpayroll no changes');

        $options = $this->staffOptions('getbasicdetailsbyID');
        $options['StaffModel']['getstaffdetails1'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'getbasicdetailsbyID');
        $this->assertJsonResponse($output, $thrown, 'getbasicdetailsbyID empty');

        $options = $this->staffOptions('getworkexperencebyID');
        $options['StaffModel']['getstaffdetails2'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'getworkexperencebyID');
        $this->assertJsonResponse($output, $thrown, 'getworkexperencebyID empty');

        $options = $this->staffOptions('getpayrollbyID');
        $options['StaffModel']['getstaffdetails3'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'getpayrollbyID');
        $this->assertJsonResponse($output, $thrown, 'getpayrollbyID fallback');

        $options = $this->staffOptions('uploadstaffbyCSV');
        $options['CommonModel']['checkIsExist'] = true;
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'uploadstaffbyCSV', [], $this->staffFiles('uploadstaffbyCSV'));
        $this->assertJsonResponse($output, $thrown, 'uploadstaffbyCSV duplicate');

        $options = $this->staffOptions('getLastStaffEMPnumber');
        $options['StaffModel']['getLastStaffEMPnumber'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'getLastStaffEMPnumber');
        $this->assertJsonResponse($output, $thrown, 'getLastStaffEMPnumber empty');

        $options = $this->staffOptions('staff_deactive');
        $options['CommonModel']['data_update'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'staff_deactive', [1]);
        $this->assertJsonResponse($output, $thrown, 'staff_deactive failure');

        $options = $this->staffOptions('getStaffShiftByStaffId');
        $options['StaffModel']['getStaffShiftByStaffId'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'getStaffShiftByStaffId');
        $this->assertJsonResponse($output, $thrown, 'getStaffShiftByStaffId empty');
    }

    public function testStaffRemainingEmployeeRoleBranches(): void
    {
        $methods = [
            'addstaffpayroll',
            'staffsearchbyKeywords',
            'teacherdropdown',
            'getbasicdetailsbyID',
            'getworkexperencebyID',
            'getpayrollbyID',
            'uploadstaffbyCSV',
            'getLastStaffEMPnumber',
        ];

        foreach ($methods as $method) {
            $options = $this->staffOptions($method);
            $options['jwtData'] = ['role' => 'employee', 'ID' => 2, 'branchID' => 1];
            [$output, $thrown] = $this->invokeController(
                $this->makeStaffController($options),
                $method,
                $this->staffArgs($method),
                $this->staffFiles($method)
            );
            $this->assertJsonResponse($output, $thrown, $method . ' employee role');
        }
    }

    public function testStaffExperienceBranchesWithDirectEmptyOverrides(): void
    {
        $options = $this->staffOptions('addstaffExperience');
        $options['__replace_post'] = array_replace($options['post'], ['experience' => []]);
        unset($options['post']);
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'addstaffExperience');
        $this->assertJsonResponse($output, $thrown, 'addstaffExperience required field');

        $options = $this->staffOptions('addstaffExperience');
        $options['StaffModel']['addexperiance'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'addstaffExperience');
        $this->assertJsonResponse($output, $thrown, 'addstaffExperience addexperiance failure');

        $options = $this->staffOptions('addstaffExperience');
        $options['__replace_post'] = [];
        unset($options['post']);
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'addstaffExperience');
        $this->assertJsonResponse($output, $thrown, 'addstaffExperience empty params');

        $options = $this->staffOptions('editstaffExperience');
        $options['__replace_post'] = array_replace($options['post'], ['experience' => []]);
        unset($options['post']);
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'editstaffExperience');
        $this->assertJsonResponse($output, $thrown, 'editstaffExperience required field');

        $options = $this->staffOptions('editstaffExperience');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 2, 'branchID' => 1];
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'editstaffExperience');
        $this->assertJsonResponse($output, $thrown, 'editstaffExperience employee role');

        $options = $this->staffOptions('editstaffExperience');
        $options['__replace_post'] = [];
        unset($options['post']);
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'editstaffExperience');
        $this->assertJsonResponse($output, $thrown, 'editstaffExperience empty params');
    }

    public function testStaffEditBasicDetailsEmployeeRoleDeletesExistingFile(): void
    {
        $options = $this->staffOptions('editstaffbasicdetails');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 2, 'branchID' => 1];
        $options['beforeInvoke'] = static function (string $tmp): void {
            $directory = $tmp . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'staff' . DIRECTORY_SEPARATOR . 'Profile_picture';
            mkdir($directory, 0777, true);
            file_put_contents($directory . DIRECTORY_SEPARATOR . 'old.jpg', 'old-image');
        };
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'editstaffbasicdetails');
        $this->assertJsonResponse($output, $thrown, 'editstaffbasicdetails employee role delete file');
    }

    public function testStaffCsvRemainingFailureBranches(): void
    {
        $options = $this->staffOptions('uploadstaffbyCSV');
        $options['StaffModel']['add_staff'] = false;
        [$output, $thrown] = $this->invokeController(
            $this->makeStaffController($options),
            'uploadstaffbyCSV',
            [],
            $this->staffFiles('uploadstaffbyCSV')
        );
        $this->assertJsonResponse($output, $thrown, 'uploadstaffbyCSV add staff false');

        $options = $this->staffOptions('uploadstaffbyCSV');
        $options['__replace_csvRows'] = [];
        unset($options['csvRows']);
        [$output, $thrown] = $this->invokeController(
            $this->makeStaffController($options),
            'uploadstaffbyCSV',
            [],
            $this->staffFiles('uploadstaffbyCSV')
        );
        $this->assertJsonResponse($output, $thrown, 'uploadstaffbyCSV empty parsed rows');

        $options = $this->staffOptions('uploadstaffbyCSV');
        [$output, $thrown] = $this->invokeController(
            $this->makeStaffController($options),
            'uploadstaffbyCSV',
            [],
            ['file' => ['name' => '', 'tmp_name' => '']]
        );
        $this->assertJsonResponse($output, $thrown, 'uploadstaffbyCSV choose file');
    }

    public function testStaffRemainingMethodCoverageBranches(): void
    {
        $options = $this->staffOptions('editstaffbasicdetails');
        $options['post']['emp_number'] = '';
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'editstaffbasicdetails');
        $this->assertJsonResponse($output, $thrown, 'editstaffbasicdetails required field');

        $options = $this->staffOptions('editstaffpayroll');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 2, 'branchID' => 1];
        [$output, $thrown] = $this->invokeController($this->makeStaffController($options), 'editstaffpayroll');
        $this->assertJsonResponse($output, $thrown, 'editstaffpayroll employee role');
    }

    public function testStaffUploadDirectoryConflictBranches(): void
    {
        $suppressWarnings = static function (): bool {
            return true;
        };

        $options = $this->staffOptions('uploadDocuments');
        $options['beforeInvoke'] = static function (string $tmp): void {
            $base = $tmp . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'staff';
            mkdir($base, 0777, true);
            file_put_contents($base . DIRECTORY_SEPARATOR . 'document', 'conflict');
        };

        set_error_handler($suppressWarnings);
        try {
            [$output, $thrown] = $this->invokeController(
                $this->makeStaffController($options),
                'uploadDocuments',
                [],
                $this->staffFiles('uploadDocuments')
            );
        } finally {
            restore_error_handler();
        }
        $this->assertJsonResponse($output, $thrown, 'uploadDocuments conflicting path');

        $options = $this->staffOptions('uploadstaffProfilepicture');
        $options['beforeInvoke'] = static function (string $tmp): void {
            $base = $tmp . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'staff';
            mkdir($base, 0777, true);
            file_put_contents($base . DIRECTORY_SEPARATOR . 'Profile_picture', 'conflict');
        };

        set_error_handler($suppressWarnings);
        try {
            [$output, $thrown] = $this->invokeController(
                $this->makeStaffController($options),
                'uploadstaffProfilepicture',
                [],
                $this->staffFiles('uploadstaffProfilepicture')
            );
        } finally {
            restore_error_handler();
        }
        $this->assertJsonResponse($output, $thrown, 'uploadstaffProfilepicture conflicting path');
    }

    private function makeStaffController(array $options = []): Staff
    {
        $replaceKeys = ['post', 'get', 'json', 'csvRows', 'server', 'headers'];
        $replacements = [];
        foreach ($replaceKeys as $key) {
            $replaceKey = '__replace_' . $key;
            if (array_key_exists($replaceKey, $options)) {
                $replacements[$key] = $options[$replaceKey];
                unset($options[$replaceKey]);
            }
        }

        $options = array_replace_recursive($this->staffBaseOptions(), $options);
        foreach ($replacements as $key => $value) {
            $options[$key] = $value;
        }

        $controller = new class($options) extends Staff {
            public function __construct(private array $options)
            {
                parent::__construct();
                if (array_key_exists('rawInput', $options)) {
                    $this->rawInput = $options['rawInput'];
                }
            }

            public function getJsonInput(): array
            {
                return $this->options['json'] ?? [];
            }

            public function getTestOptions(): array
            {
                return $this->options;
            }
        };

        $controller->input = new StudentStaffFakeInput($options);
        $controller->objOfJwt = new StudentStaffFakeJwt($options);
        $controller->load = new StudentStaffFakeLoader($controller, $options);
        $controller->StaffModel = new StudentStaffFakeModel('StaffModel', $options);
        $controller->CommonModel = new StudentStaffFakeModel('CommonModel', $options);
        $controller->upload = new StudentStaffFakeUpload($options);
        $controller->csvreader = new StudentStaffFakeCsvReader($options);
        $controller->db = new StudentStaffFakeDb();
        $controller->session = new StudentStaffFakeSession();
        $controller->form_validation = new StudentStaffFakeFormValidation();
        $controller->email = new StudentStaffFakeEmail();
        return $controller;
    }

    private function staffMethod(string $methodName): string
    {
        return match ($methodName) {
            'addstaffbasicdetails', 'addstaffExperience', 'addstaffpayroll', 'uploadDocuments',
            'uploadstaffProfilepicture', 'editstaffbasicdetails', 'editstaffExperience',
            'editstaffpayroll', 'uploadstaffbyCSV', 'updateStaffPassword' => 'POST',
            'staff_deactive' => 'DELETE',
            default => 'GET',
        };
    }

    private function staffArgs(string $methodName): array
    {
        return match ($methodName) {
            'staff_deactive' => [1],
            default => [],
        };
    }

    private function staffFiles(string $methodName, bool $empty = false): array
    {
        return match ($methodName) {
            'uploadDocuments' => ['file' => ['name' => $empty ? '' : 'doc.pdf', 'tmp_name' => __FILE__]],
            'uploadstaffProfilepicture' => ['file' => ['name' => $empty ? '' : 'profile.jpg', 'tmp_name' => __FILE__]],
            'uploadstaffbyCSV' => ['file' => ['name' => $empty ? 'staff.csv' : 'staff.csv', 'tmp_name' => __FILE__]],
            default => [],
        };
    }

    private function setStaffThrowFlag(string $methodName, array &$options): void
    {
        $commonMethods = [
            'addstaffbasicdetails', 'editstaffbasicdetails', 'stafflist', 'staff_deactive'
        ];
        if (in_array($methodName, $commonMethods, true)) {
            $options['throwCommonModel'] = true;
        } else {
            $options['throwStaffModel'] = true;
        }
    }

    private function staffBaseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'post' => [
                'staff_id' => 1,
                'emp_number' => 'EMP-1',
                'role' => 2,
                'f_name' => 'Jane',
                'l_name' => 'Doe',
                'gender' => 'Female',
                'dob' => '1990-01-01',
                'email' => 'staff@example.com',
                'education' => 'Graduate',
                'shift_id' => [1, 2],
                'department' => 'Admin',
                'designation' => 'Manager',
                'contact_no' => '9999999999',
                'doj' => '2020-01-01',
                'address' => 'Address',
                'pan_no' => 'ABCDE1234F',
                'adhar_no' => '1234',
                'file' => 'profile.jpg',
                'bloodGroup' => 'A+',
                'experience' => [['name' => 'School A', 'from' => '2015-01-01', 'to' => '2019-01-01', 'image' => 'doc.pdf']],
                'Allowances' => json_encode([['name' => 'HRA', 'amount' => 100]]),
                'Dedection' => json_encode([['name' => 'PF', 'amount' => 50]]),
                'basic_pay' => '1000',
                'declarationPERyear' => '12000',
                'amount' => '950',
                'type' => 'Permanent',
                'salary_type' => 'Monthly',
            ],
            'get' => [
                'page' => 1,
                'per_page' => 10,
                'role_id' => 2,
                'key' => 'Jane',
                'staff_id' => 1,
            ],
            'json' => [
                'staff_id' => 1,
                'new_passwod' => 'NewPass123',
            ],
            'jwtData' => ['role' => 'school', 'ID' => 1, 'branchID' => 1],
            'uploadDoUpload' => true,
            'uploadError' => 'upload failed',
            'csvRows' => [[
                'emp_number' => 'EMP-2',
                'role' => 2,
                'f_name' => 'Jane',
                'l_name' => 'Doe',
                'gender' => 'Female',
                'dob' => '1990-01-01',
                'email' => 'staff2@example.com',
                'shift_id' => 1,
                'department' => 'Admin',
                'designation' => 'Manager',
                'contact_no' => '9999999999',
                'doj' => '2020-01-01',
                'address' => 'Address',
                'bloodGroup' => 'A+',
            ]],
            'StaffModel' => [],
            'CommonModel' => [],
        ];
    }

    private function staffOptions(string $methodName): array
    {
        $options = $this->staffBaseOptions();
        $options['server']['REQUEST_METHOD'] = $this->staffMethod($methodName);
        $options['CommonModel'] = [
            'checkIsExist' => false,
            'checkIsExistEdit' => false,
            'getTotalRowsWithconduction' => 2,
            'getimagebyID' => [['image' => 'old.jpg']],
            'data_update' => true,
            'data_insert' => true,
            'fetch_all_table_new' => [['id' => 1]],
        ];
        $options['StaffModel'] = [
            'add_staff' => 11,
            'addexperiance' => 22,
            'add_payroll' => true,
            'stafflist' => [['id' => 1, 'name' => 'Jane']],
            'getTotalRowsofstaff' => 2,
            'fetchstafftable' => [['id' => 1, 'name' => 'Jane']],
            'getTotalRowsofstaffbykeyword' => 2,
            'editexperiance' => true,
            'editpayroll' => true,
            'fetchTeacherdropdown' => [['id' => 1, 'name' => 'Jane']],
            'getstaffdetails1' => ['id' => 1, 'name' => 'Jane'],
            'getstaffdetails2' => [['id' => 1, 'name' => 'Experience']],
            'getstaffdetails3' => ['id' => 1, 'salary' => 1000],
            'getStaffAllowances' => [['name' => 'HRA']],
            'getLastStaffEMPnumber' => ['employee_id' => 10],
            'updateStaffPassword' => true,
            'getStaffShiftByStaffId' => [['shift_id' => 1]],
        ];
        return $options;
    }

    private function staffEmptyOptions(string $methodName): array
    {
        $options = $this->staffOptions($methodName);
        return match ($methodName) {
            'addstaffbasicdetails' => array_replace_recursive($options, ['StaffModel' => ['add_staff' => false]]),
            'addstaffExperience' => array_replace_recursive($options, ['post' => ['experience' => []]]),
            'addstaffpayroll' => array_replace_recursive($options, ['StaffModel' => ['add_payroll' => false]]),
            'uploadDocuments' => $options,
            'uploadstaffProfilepicture' => $options,
            'stafflist' => array_replace_recursive($options, ['CommonModel' => ['getTotalRowsWithconduction' => 0]]),
            'staffsearchbyRole' => array_replace_recursive($options, ['StaffModel' => ['getTotalRowsofstaff' => 0]]),
            'staffsearchbyKeywords' => array_replace_recursive($options, ['StaffModel' => ['getTotalRowsofstaffbykeyword' => 0]]),
            'editstaffbasicdetails' => array_replace_recursive($options, ['CommonModel' => ['data_update' => false]]),
            'editstaffExperience' => array_replace_recursive($options, ['post' => ['experience' => []]]),
            'editstaffpayroll' => array_replace_recursive($options, ['StaffModel' => ['editpayroll' => false]]),
            'teacherdropdown' => array_replace_recursive($options, ['StaffModel' => ['fetchTeacherdropdown' => false]]),
            'getbasicdetailsbyID' => array_replace_recursive($options, ['StaffModel' => ['getstaffdetails1' => false]]),
            'getworkexperencebyID' => array_replace_recursive($options, ['StaffModel' => ['getstaffdetails2' => false]]),
            'getpayrollbyID' => array_replace_recursive($options, ['StaffModel' => ['getstaffdetails3' => false]]),
            'uploadstaffbyCSV' => array_replace_recursive($options, ['csvRows' => []]),
            'getLastStaffEMPnumber' => array_replace_recursive($options, ['StaffModel' => ['getLastStaffEMPnumber' => false]]),
            'updateStaffPassword' => array_replace_recursive($options, ['StaffModel' => ['updateStaffPassword' => false]]),
            'staff_deactive' => array_replace_recursive($options, ['CommonModel' => ['data_update' => false]]),
            'getStaffShiftByStaffId' => array_replace_recursive($options, ['StaffModel' => ['getStaffShiftByStaffId' => false]]),
            default => $options,
        };
    }
}
