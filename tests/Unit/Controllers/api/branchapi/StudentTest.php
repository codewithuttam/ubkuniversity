<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/StudentStaffTestBase.php';
require_once APPPATH . 'controllers/api/branchapi/Student.php';

final class StudentTest extends TestCase
{
    use StudentStaffTestTrait;

    public function testConstructorSmoke(): void
    {
        $controller = $this->makeStudentController();
        $this->assertInstanceOf(Student::class, $controller);
        $this->assertNotNull($controller->objOfJwt);
        $this->assertNotNull($controller->StudentModel);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->FeesCollectionModel);
    }

    public static function methodProvider(): array
    {
        return [
            ['addstudent'],
            ['getLastRollNumber'],
            ['addstudentSetp2'],
            ['addstudentStep3'],
            ['editprofile'],
            ['uploadprofilepic'],
            ['studentlist'],
            ['studentsearchbyClassSection'],
            ['studentsearchbyKeywords'],
            ['studentsearchbyClass'],
            ['editstudentstep1'],
            ['updateEcNo'],
            ['editstudentstep2'],
            ['deleteStudent'],
            ['studentdataforStep1'],
            ['studentdataforStep2'],
            ['skipstep3'],
            ['studentdataforStep3'],
            ['promotestudent'],
            ['studentHistory'],
            ['uploadstudentbyCSV'],
            ['studentDropdown'],
            ['studentDataExport'],
            ['getLaststudentRollnumber'],
            ['getAdmissionNumber'],
            ['getstudenttransferCertificateList'],
            ['addSibling'],
            ['siblingList'],
            ['addStudentMedicineDetails'],
            ['StudentMedicineDetails'],
            ['allStudentMedicineDetails'],
            ['studentAuthorizedPersons'],
            ['studentAuthorizedPersonslist'],
            ['studentGatePass'],
            ['studentGatePassList'],
            ['updateStudentGatePass'],
            ['getstudentInfoDetialsByEcnoMobile'],
            ['currentSessionStudentlist'],
        ];
    }

    /**
     * @dataProvider methodProvider
     */
    public function testSuccessScenarioForEachMethod(string $methodName): void
    {
        $options = $this->studentOptions($methodName);
        if ($methodName === 'uploadstudentbyCSV') {
            StudentStaffFakeExcel::setRows($options['excelRows']);
        }
        [$output, $thrown] = $this->invokeController(
            $this->makeStudentController($options),
            $methodName,
            $this->studentArgs($methodName),
            $this->studentFiles($methodName)
        );
        $this->assertJsonResponse($output, $thrown, $methodName . ' success');
    }

    /**
     * @dataProvider methodProvider
     */
    public function testInvalidRequestForEachMethod(string $methodName): void
    {
        $options = $this->studentOptions($methodName);
        $options['server']['REQUEST_METHOD'] = $this->studentMethod($methodName) === 'GET' ? 'POST' : 'GET';
        [$output, $thrown] = $this->invokeController(
            $this->makeStudentController($options),
            $methodName,
            $this->studentArgs($methodName),
            $this->studentFiles($methodName)
        );
        $decoded = $this->assertJsonResponse($output, $thrown, $methodName . ' invalid request');
        $this->assertSame(400, $decoded['status'] ?? 400);
    }

    /**
     * @dataProvider methodProvider
     */
    public function testAuthenticationFailureForEachMethod(string $methodName): void
    {
        $options = $this->studentOptions($methodName);
        $options['jwtThrows'] = true;
        [$output, $thrown] = $this->invokeController(
            $this->makeStudentController($options),
            $methodName,
            $this->studentArgs($methodName),
            $this->studentFiles($methodName)
        );
        $decoded = $this->assertJsonResponse($output, $thrown, $methodName . ' auth failure');
        $this->assertFalse($decoded['status'] ?? false);
    }

    /**
     * @dataProvider methodProvider
     */
    public function testDatabaseExceptionForEachMethod(string $methodName): void
    {
        $options = $this->studentOptions($methodName);
        $this->setStudentThrowFlag($methodName, $options);
        [$output, $thrown] = $this->invokeController(
            $this->makeStudentController($options),
            $methodName,
            $this->studentArgs($methodName),
            $this->studentFiles($methodName)
        );
        $decoded = $this->assertJsonResponse($output, $thrown, $methodName . ' db exception');
        $this->assertFalse($decoded['status'] ?? false);
    }

    /**
     * @dataProvider methodProvider
     */
    public function testEmptyOrNullScenarioForEachMethod(string $methodName): void
    {
        $options = $this->studentEmptyOptions($methodName);
        if ($methodName === 'uploadstudentbyCSV') {
            StudentStaffFakeExcel::setRows($options['excelRows'] ?? []);
        }
        [$output, $thrown] = $this->invokeController(
            $this->makeStudentController($options),
            $methodName,
            $this->studentArgs($methodName),
            $this->studentFiles($methodName, true)
        );
        $this->assertJsonResponse($output, $thrown, $methodName . ' empty');
    }

    public function testAddstudentDuplicateAdmissionNumber(): void
    {
        $options = $this->studentOptions('addstudent');
        $options['CommonModel']['checkIsExist'] = ['__sequence' => [false, true]];
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'addstudent');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addstudent duplicate admission');
        $this->assertSame('failed', $decoded['status']);
    }

    public function testAddstudentDuplicateEcNo(): void
    {
        $options = $this->studentOptions('addstudent');
        $options['CommonModel']['checkIsExist'] = ['__sequence' => [true]];
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'addstudent');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addstudent duplicate ec');
        $this->assertSame('failed', $decoded['status']);
    }

    public function testAddstudentMissingRequiredFieldStillProducesJson(): void
    {
        $options = $this->studentOptions('addstudent');
        $options['post']['admission_no'] = '';
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'addstudent');
        $this->assertJsonResponse($output, $thrown, 'addstudent missing field');
    }

    public function testPromotionFailureAndMissingFields(): void
    {
        $options = $this->studentOptions('promotestudent');
        $options['json'] = ['session_id' => '', 'class_id' => '', 'students' => []];
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'promotestudent');
        $decoded = $this->assertJsonResponse($output, $thrown, 'promotestudent missing fields');
        $this->assertSame('failed', $decoded['Status']);

        $options = $this->studentOptions('promotestudent');
        $options['StudentModel']['promotestudent'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'promotestudent');
        $decoded = $this->assertJsonResponse($output, $thrown, 'promotestudent failure');
        $this->assertFalse($decoded['success']);
    }

    public function testUploadStudentByCsvInvalidFileAndMissingColumns(): void
    {
        $options = $this->studentOptions('uploadstudentbyCSV');
        StudentStaffFakeExcel::setRows([]);
        [$output, $thrown] = $this->invokeController(
            $this->makeStudentController($options),
            'uploadstudentbyCSV',
            [],
            ['file' => ['name' => 'students.csv', 'tmp_name' => __FILE__]]
        );
        $this->assertJsonResponse($output, $thrown, 'uploadstudentbyCSV invalid file');

        $options = $this->studentOptions('uploadstudentbyCSV');
        $options['excelRows'] = [[
            'admission_date' => '2026-06-01',
            'dob' => '2010-01-01',
            'firstname' => '',
            'roll_no' => '',
            'guardian_phone' => '',
            'category_id' => '',
        ]];
        StudentStaffFakeExcel::setRows($options['excelRows']);
        [$output, $thrown] = $this->invokeController(
            $this->makeStudentController($options),
            'uploadstudentbyCSV',
            [],
            $this->studentFiles('uploadstudentbyCSV')
        );
        $this->assertJsonResponse($output, $thrown, 'uploadstudentbyCSV missing columns');
    }

    public function testUploadStudentByCsvDuplicateRows(): void
    {
        $options = $this->studentOptions('uploadstudentbyCSV');
        $options['CommonModel']['checkIsExist'] = true;
        StudentStaffFakeExcel::setRows($options['excelRows']);
        [$output, $thrown] = $this->invokeController(
            $this->makeStudentController($options),
            'uploadstudentbyCSV',
            [],
            $this->studentFiles('uploadstudentbyCSV')
        );
        $this->assertJsonResponse($output, $thrown, 'uploadstudentbyCSV duplicate rows');
    }

    public function testMedicineAuthorizedPersonAndGatePassFlows(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeStudentController($this->studentOptions('addStudentMedicineDetails')), 'addStudentMedicineDetails');
        $this->assertJsonResponse($output, $thrown, 'addStudentMedicineDetails');

        [$output, $thrown] = $this->invokeController($this->makeStudentController($this->studentOptions('studentAuthorizedPersons')), 'studentAuthorizedPersons');
        $this->assertJsonResponse($output, $thrown, 'studentAuthorizedPersons');

        [$output, $thrown] = $this->invokeController($this->makeStudentController($this->studentOptions('studentGatePass')), 'studentGatePass');
        $this->assertJsonResponse($output, $thrown, 'studentGatePass');

        [$output, $thrown] = $this->invokeController($this->makeStudentController($this->studentOptions('updateStudentGatePass')), 'updateStudentGatePass');
        $this->assertJsonResponse($output, $thrown, 'updateStudentGatePass');
    }

    public function testStudentAlternativeAdmissionBranches(): void
    {
        $options = $this->studentOptions('addstudent');
        unset($options['post']['singleGirl'], $options['post']['Speciallyabled'], $options['post']['BelongingtotheEWS']);
        $options['jwtData'] = ['role' => 'employee', 'ID' => 4, 'branchID' => 1, 'active_session' => 2025];
        $options['CommonModel']['by_table']['data_insert']['student_session'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'addstudent');
        $this->assertJsonResponse($output, $thrown, 'addstudent employee role and insert fallback');

        $options = $this->studentOptions('editstudentstep1');
        $options['CommonModel']['checkIsExistEdit'] = ['__sequence' => [true]];
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'editstudentstep1');
        $this->assertJsonResponse($output, $thrown, 'editstudentstep1 duplicate ec');

        $options = $this->studentOptions('editstudentstep1');
        $options['CommonModel']['checkIsExistEdit'] = ['__sequence' => [false, true]];
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'editstudentstep1');
        $this->assertJsonResponse($output, $thrown, 'editstudentstep1 duplicate admission');
    }

    public function testStudentAccountingAndAdmissionStepThreeAlternativeBranches(): void
    {
        $options = $this->studentOptions('addstudentStep3');
        $options['json']['arg']['admissionFeesdetails'] = [];
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'addstudentStep3');
        $this->assertJsonResponse($output, $thrown, 'addstudentStep3 empty fees');

        $options = $this->studentOptions('addstudentStep3');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 4, 'branchID' => 1, 'active_session' => 2025];
        $options['json']['arg']['dueamount'] = 100;
        $options['json']['arg']['recived_payment'] = 900;
        $options['accountingThrows'] = true;
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'addstudentStep3');
        $this->assertJsonResponse($output, $thrown, 'addstudentStep3 partial payment');

        $options = $this->studentOptions('addstudentStep3');
        $options['FeesCollectionModel']['add_receipt_transction'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'addstudentStep3');
        $this->assertJsonResponse($output, $thrown, 'addstudentStep3 receipt failure');
    }

    public function testStudentListSearchAndHistoryAlternativeBranches(): void
    {
        foreach (['studentlist', 'studentsearchbyClassSection', 'studentsearchbyKeywords', 'studentsearchbyClass', 'studentHistory', 'currentSessionStudentlist'] as $method) {
            $options = $this->studentOptions($method);
            $options['get']['page'] = 99;
            [$output, $thrown] = $this->invokeController($this->makeStudentController($options), $method);
            $this->assertJsonResponse($output, $thrown, $method . ' invalid page');
        }

        $options = $this->studentOptions('studentlist');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 4, 'branchID' => 1, 'active_session' => 2025];
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'studentlist');
        $this->assertJsonResponse($output, $thrown, 'studentlist employee role');

        $options = $this->studentOptions('studentsearchbyKeywords');
        $options['StudentModel']['fetchstudenttableforList'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'studentsearchbyKeywords');
        $this->assertJsonResponse($output, $thrown, 'studentsearchbyKeywords no data after total rows');
    }

    public function testStudentMiscAlternativeBranches(): void
    {
        $options = $this->studentOptions('uploadprofilepic');
        $options['uploadDoUpload'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'uploadprofilepic', [], $this->studentFiles('uploadprofilepic'));
        $this->assertJsonResponse($output, $thrown, 'uploadprofilepic upload failure');

        $options = $this->studentOptions('studentdataforStep1');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 4, 'branchID' => 1, 'active_session' => 2025];
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'studentdataforStep1');
        $this->assertJsonResponse($output, $thrown, 'studentdataforStep1 employee role');

        $options = $this->studentOptions('studentdataforStep2');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 4, 'branchID' => 1, 'active_session' => 2025];
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'studentdataforStep2');
        $this->assertJsonResponse($output, $thrown, 'studentdataforStep2 employee role');

        $options = $this->studentOptions('studentDropdown');
        $options['StudentModel']['studentDropdown'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'studentDropdown');
        $this->assertJsonResponse($output, $thrown, 'studentDropdown empty');

        $options = $this->studentOptions('studentDataExport');
        $options['StudentModel']['exportStudentdata'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'studentDataExport');
        $this->assertJsonResponse($output, $thrown, 'studentDataExport empty');

        $options = $this->studentOptions('getLaststudentRollnumber');
        $options['StudentModel']['getLaststudentRollnumber'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'getLaststudentRollnumber');
        $this->assertJsonResponse($output, $thrown, 'getLaststudentRollnumber empty');
    }

    public function testStudentTransferSiblingMedicineAndGatePassAlternativeBranches(): void
    {
        $options = $this->studentOptions('getstudenttransferCertificateList');
        $options['StudentModel']['getstudentLeavelist'] = ['__sequence' => [5, false]];
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'getstudenttransferCertificateList');
        $this->assertJsonResponse($output, $thrown, 'getstudenttransferCertificateList no page data');

        $options = $this->studentOptions('addSibling');
        $options['StudentModel']['addSibling'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'addSibling');
        $this->assertJsonResponse($output, $thrown, 'addSibling failure');

        $options = $this->studentOptions('siblingList');
        $options['StudentModel']['siblingList_student_id'] = [['student_id' => 2], ['student_id' => 3]];
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'siblingList');
        $this->assertJsonResponse($output, $thrown, 'siblingList multi sibling');

        $options = $this->studentOptions('addStudentMedicineDetails');
        $options['CommonModel']['by_table']['data_insert']['student_health_report'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'addStudentMedicineDetails');
        $this->assertJsonResponse($output, $thrown, 'addStudentMedicineDetails failure');

        $options = $this->studentOptions('StudentMedicineDetails');
        $options['StudentModel']['StudentMedicineDetails'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'StudentMedicineDetails');
        $this->assertJsonResponse($output, $thrown, 'StudentMedicineDetails empty');

        $options = $this->studentOptions('allStudentMedicineDetails');
        $options['StudentModel']['allStudentMedicineDetails'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'allStudentMedicineDetails');
        $this->assertJsonResponse($output, $thrown, 'allStudentMedicineDetails empty');

        $options = $this->studentOptions('studentGatePass');
        $options['StudentModel']['studentGatePass'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'studentGatePass');
        $this->assertJsonResponse($output, $thrown, 'studentGatePass empty');

        $options = $this->studentOptions('studentGatePassList');
        $options['StudentModel']['studentGatePassCount'] = 0;
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'studentGatePassList');
        $this->assertJsonResponse($output, $thrown, 'studentGatePassList empty');

        $options = $this->studentOptions('getstudentInfoDetialsByEcnoMobile');
        $options['StudentModel']['getstudentInfoDetialsByEcnoMobile'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'getstudentInfoDetialsByEcnoMobile');
        $this->assertJsonResponse($output, $thrown, 'getstudentInfoDetialsByEcnoMobile empty');
    }

    public function testStudentRemainingEmployeeRoleBranches(): void
    {
        $methods = [
            'getLastRollNumber',
            'studentsearchbyClassSection',
            'studentsearchbyKeywords',
            'studentsearchbyClass',
            'updateEcNo',
            'studentdataforStep3',
            'promotestudent',
            'uploadstudentbyCSV',
            'studentDropdown',
            'studentDataExport',
            'getLaststudentRollnumber',
            'getAdmissionNumber',
            'addSibling',
            'siblingList',
            'addStudentMedicineDetails',
            'StudentMedicineDetails',
            'allStudentMedicineDetails',
            'studentAuthorizedPersons',
            'studentAuthorizedPersonslist',
            'studentGatePass',
            'studentGatePassList',
            'updateStudentGatePass',
            'getstudentInfoDetialsByEcnoMobile',
        ];

        foreach ($methods as $method) {
            $options = $this->studentOptions($method);
            $options['jwtData'] = ['role' => 'employee', 'ID' => 4, 'branchID' => 1, 'active_session' => 2025];
            if ($method === 'uploadstudentbyCSV') {
                StudentStaffFakeExcel::setRows($options['excelRows']);
            }

            [$output, $thrown] = $this->invokeController(
                $this->makeStudentController($options),
                $method,
                $this->studentArgs($method),
                $this->studentFiles($method)
            );
            $this->assertJsonResponse($output, $thrown, $method . ' employee role');
        }
    }

    public function testStudentDefaultFlagsAndDirectJsonEdgeCases(): void
    {
        $options = $this->studentOptions('addstudent');
        $post = $options['post'];
        unset($post['singleGirl'], $post['Speciallyabled'], $post['BelongingtotheEWS']);
        $options['__replace_post'] = $post;
        unset($options['post']);
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'addstudent');
        $this->assertJsonResponse($output, $thrown, 'addstudent default flags');

        $options = $this->studentOptions('addstudentStep3');
        $rawJson = $options['json'];
        $rawJson['arg']['admissionFeesdetails'] = [];
        $options['json'] = [];
        $options['preferRawInput'] = true;
        $options['rawInput'] = json_encode($rawJson, JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'addstudentStep3');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addstudentStep3 empty admission fees');
        $this->assertSame('failed', strtolower((string) ($decoded['status'] ?? $decoded['Status'] ?? '')));
    }

    public function testStudentUploadProfilePictureDirectoryConflictBranch(): void
    {
        $options = $this->studentOptions('uploadprofilepic');
        $options['beforeInvoke'] = static function (string $tmp): void {
            $base = $tmp . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'student';
            mkdir($base, 0777, true);
            file_put_contents($base . DIRECTORY_SEPARATOR . 'profile', 'conflict');
        };

        set_error_handler(static function (): bool {
            return true;
        });
        try {
            [$output, $thrown] = $this->invokeController(
                $this->makeStudentController($options),
                'uploadprofilepic',
                [],
                $this->studentFiles('uploadprofilepic')
            );
        } finally {
            restore_error_handler();
        }

        $this->assertJsonResponse($output, $thrown, 'uploadprofilepic conflicting path');
    }

    public function testStudentEditStepOneEmployeeRoleDeletesExistingFiles(): void
    {
        $options = $this->studentOptions('editstudentstep1');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 4, 'branchID' => 1, 'active_session' => 2025];
        $options['beforeInvoke'] = static function (string $tmp): void {
            $directory = $tmp . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'student' . DIRECTORY_SEPARATOR . 'profile';
            mkdir($directory, 0777, true);
            file_put_contents($directory . DIRECTORY_SEPARATOR . 'old.jpg', 'old-image');
            file_put_contents($directory . DIRECTORY_SEPARATOR . 'oldsign.png', 'old-signature');
        };

        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'editstudentstep1');
        $this->assertJsonResponse($output, $thrown, 'editstudentstep1 employee role delete files');
    }

    public function testStudentEditStepOneAndTwoNoChangesBranches(): void
    {
        $options = $this->studentOptions('editstudentstep1');
        $options['CommonModel']['data_update'] = ['__sequence' => [false, false]];
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'editstudentstep1');
        $this->assertJsonResponse($output, $thrown, 'editstudentstep1 no changes');

        $options = $this->studentOptions('editstudentstep2');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 4, 'branchID' => 1, 'active_session' => 2025];
        $options['CommonModel']['data_update'] = false;
        $options['CommonModel']['fetch_all_table_new'] = [['id' => 1, 'firstname' => 'Old']];
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'editstudentstep2');
        $this->assertJsonResponse($output, $thrown, 'editstudentstep2 employee role no changes');
    }

    public function testStudentHistoryAndTransferListPaginationBranches(): void
    {
        $options = $this->studentOptions('studentHistory');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 4, 'branchID' => 1, 'active_session' => 2025];
        $options['StudentModel']['getTotalstudentHistory'] = 12;
        $options['get']['per_page'] = 5;
        $options['get']['page'] = 4;
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'studentHistory');
        $this->assertJsonResponse($output, $thrown, 'studentHistory employee invalid page');

        $options = $this->studentOptions('getstudenttransferCertificateList');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 4, 'branchID' => 1, 'active_session' => 2025];
        $options['StudentModel']['getstudentLeavelist'] = ['__sequence' => [12, [['id' => 1, 'leave' => 'TC']]]];
        $options['get']['per_page'] = 5;
        $options['get']['page'] = 4;
        [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'getstudenttransferCertificateList');
        $this->assertJsonResponse($output, $thrown, 'getstudenttransferCertificateList employee invalid page');
    }

    public function testStudentAdmissionNumberFailureAndBulkUploadFailureBranches(): void
    {
        $options = $this->studentOptions('getAdmissionNumber');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 4, 'branchID' => 1, 'active_session' => 2025];
        $GLOBALS['student_staff_admission_number'] = false;
        try {
            [$output, $thrown] = $this->invokeController($this->makeStudentController($options), 'getAdmissionNumber');
        } finally {
            unset($GLOBALS['student_staff_admission_number']);
        }
        $this->assertJsonResponse($output, $thrown, 'getAdmissionNumber failure branch');

        $options = $this->studentOptions('uploadstudentbyCSV');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 4, 'branchID' => 1, 'active_session' => 2025];
        $options['StudentModel']['bulkupload'] = false;
        StudentStaffFakeExcel::setRows($options['excelRows']);
        [$output, $thrown] = $this->invokeController(
            $this->makeStudentController($options),
            'uploadstudentbyCSV',
            [],
            $this->studentFiles('uploadstudentbyCSV')
        );
        $this->assertJsonResponse($output, $thrown, 'uploadstudentbyCSV bulk upload fallback');
    }

    private function makeStudentController(array $options = []): Student
    {
        $replaceKeys = ['post', 'get', 'json', 'excelRows', 'server', 'headers'];
        $replacements = [];
        foreach ($replaceKeys as $key) {
            $replaceKey = '__replace_' . $key;
            if (array_key_exists($replaceKey, $options)) {
                $replacements[$key] = $options[$replaceKey];
                unset($options[$replaceKey]);
            }
        }

        $options = array_replace_recursive($this->studentBaseOptions(), $options);
        foreach ($replacements as $key => $value) {
            $options[$key] = $value;
        }

        $controller = new class($options) extends Student {
            public function __construct(private array $options)
            {
                parent::__construct();
                if (array_key_exists('rawInput', $options)) {
                    $this->rawInput = $options['rawInput'];
                }
            }

            public function getJsonInput(): array
            {
                if (!empty($this->options['preferRawInput'])) {
                    return [];
                }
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
        $controller->StudentModel = new StudentStaffFakeModel('StudentModel', $options);
        $controller->CommonModel = new StudentStaffFakeModel('CommonModel', $options);
        $controller->FeesCollectionModel = new StudentStaffFakeModel('FeesCollectionModel', $options);
        $controller->Account_model = new StudentStaffFakeModel('Account_model', $options);
        $controller->accountingservice = new StudentStaffFakeAccountingService($options);
        $controller->upload = new StudentStaffFakeUpload($options);
        $controller->csvreader = new StudentStaffFakeCsvReader($options);
        $controller->activitylog = new StudentStaffFakeActivityLog();
        $controller->db = new StudentStaffFakeDb();
        $controller->session = new StudentStaffFakeSession();
        $controller->form_validation = new StudentStaffFakeFormValidation();
        return $controller;
    }

    private function studentMethod(string $methodName): string
    {
        return match ($methodName) {
            'addstudent', 'addstudentSetp2', 'addstudentStep3', 'editprofile', 'uploadprofilepic',
            'editstudentstep1', 'updateEcNo', 'editstudentstep2', 'studentdataforStep1',
            'studentdataforStep2', 'skipstep3', 'studentdataforStep3', 'promotestudent',
            'uploadstudentbyCSV', 'studentDataExport', 'addSibling', 'addStudentMedicineDetails',
            'studentAuthorizedPersons', 'updateStudentGatePass' => 'POST',
            'deleteStudent' => 'DELETE',
            default => 'GET',
        };
    }

    private function studentArgs(string $methodName): array
    {
        return match ($methodName) {
            'deleteStudent' => [1],
            default => [],
        };
    }

    private function studentFiles(string $methodName, bool $empty = false): array
    {
        return match ($methodName) {
            'uploadprofilepic' => ['file' => ['name' => $empty ? '' : 'profile.jpg', 'tmp_name' => __FILE__]],
            'uploadstudentbyCSV' => ['file' => ['name' => $empty ? 'students.xlsx' : 'students.xlsx', 'tmp_name' => __FILE__]],
            default => [],
        };
    }

    private function setStudentThrowFlag(string $methodName, array &$options): void
    {
        $commonMethods = [
            'addstudent', 'addstudentSetp2', 'editprofile', 'editstudentstep1', 'updateEcNo',
            'editstudentstep2', 'deleteStudent', 'skipstep3', 'addStudentMedicineDetails', 'updateStudentGatePass'
        ];
        $feesMethods = ['addstudentStep3'];
        $studentModelMethods = [
            'getLastRollNumber', 'studentlist', 'studentsearchbyClassSection', 'studentsearchbyKeywords',
            'studentsearchbyClass', 'studentdataforStep1', 'studentdataforStep2', 'studentdataforStep3',
            'promotestudent', 'studentHistory', 'uploadstudentbyCSV', 'studentDropdown', 'studentDataExport',
            'getLaststudentRollnumber', 'getstudenttransferCertificateList', 'addSibling', 'siblingList',
            'StudentMedicineDetails', 'allStudentMedicineDetails', 'studentAuthorizedPersons',
            'studentAuthorizedPersonslist', 'studentGatePass', 'studentGatePassList',
            'getstudentInfoDetialsByEcnoMobile', 'currentSessionStudentlist'
        ];

        if (in_array($methodName, $commonMethods, true)) {
            $options['throwCommonModel'] = true;
        } elseif (in_array($methodName, $studentModelMethods, true)) {
            $options['throwStudentModel'] = true;
        } elseif (in_array($methodName, $feesMethods, true)) {
            $options['throwFeesCollectionModel'] = true;
        }
    }

    private function studentBaseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'post' => [
                'id' => 1,
                'student_id' => 1,
                'session_id' => 2025,
                'class_id' => 1,
                'section_id' => 2,
                'admission_no' => 'ADM/1/0001',
                'admission_date' => '2026-06-17',
                'firstname' => 'John',
                'lastname' => 'Doe',
                'mobileno' => '9999999999',
                'roll_no' => '15',
                'dob' => '2010-01-01',
                'religion' => 'Test',
                'category_id' => '1',
                'gender' => 'Male',
                'blood_group' => 'O+',
                'height' => '120',
                'weight' => '30',
                'ec_no' => 'EC-1',
                'image' => 'profile.jpg',
                'email' => 'student@example.com',
                'caste' => 'General',
                'udise_no' => 'UD-1',
                'signature' => 'sign.png',
                'otherDoc' => 'doc.pdf',
                'aadhaar_number' => '1234',
                'pan_no' => 'ABCDE1234F',
                'Addressoflastattendedschool' => 'Last Address',
                'Nameoflastattendedschool' => 'Last School',
                'Class_Last_attended' => '5',
                'Schoolaffiliated' => 'Board',
                'Transfer_Certificateno' => 'TC-1',
                'Date_of_Issue' => '2026-01-01',
                'singleGirl' => 'No',
                'Speciallyabled' => 'No',
                'BelongingtotheEWS' => 'No',
                'father_name' => 'Father',
                'father_phone' => '8888888888',
                'father_occupation' => 'Job',
                'mother_name' => 'Mother',
                'mother_phone' => '7777777777',
                'guardian_phone' => '6666666666',
                'guardian_name' => 'Guardian',
                'mother_occupation' => 'Teacher',
                'address' => 'Address',
                'annual_income' => '100000',
                'mother_EMail' => 'mother@example.com',
                'father_EMail' => 'father@example.com',
                'mother_Educational_Qualification' => 'Graduate',
                'father_Educational_Qualification' => 'Graduate',
                'state' => 'State',
                'city' => 'City',
                'pincode' => '123456',
                'class' => 1,
                'section' => 2,
                'sibling_student_id' => 2,
                'date_time' => '2026-06-17 10:00:00',
                'notes' => 'Note',
                'medicine' => 'Tablet',
                'full_name' => 'Authorized Person',
                'mobile_no' => '9876543210',
                'relation' => 'Uncle',
                'govt_id_no' => 'ID123',
                'govt_id_file' => 'id.pdf',
                'student_gatepass_id' => 1,
                'expected_return_date_time' => '2026-06-17 12:00:00',
                'reason' => 'Medical',
                'status' => 'Approved',
            ],
            'get' => [
                'page' => 1,
                'per_page' => 10,
                'class_id' => 1,
                'section_id' => 2,
                'session_id' => 2025,
                'class' => 1,
                'section' => 2,
                'cID' => 1,
                'sID' => 2,
                'key' => 'john',
                'id' => 1,
                'student_id' => 1,
                'keywords' => 'EC-1',
            ],
            'json' => [
                'id' => 1,
                'image' => 'profile.jpg',
                'state' => 'State',
                'city' => 'City',
                'pincode' => '123456',
                'admission_no' => 'ADM/1/0001',
                'ec_no' => 'EC-2',
                'session_id' => 2026,
                'class_id' => 3,
                'students' => [1, 2],
                'arg' => [
                    'student_id' => 1,
                    'id' => 1,
                    'admissionFeesdetails' => [['name' => 'Admission', 'amount' => 1000]],
                    'previous_due' => 0,
                    'previous_due_description' => '',
                    'course_id' => 5,
                    'total_fees' => 1000,
                    'net_fees' => 1000,
                    'discount' => 0,
                    'dueamount' => 0,
                    'due_amount_payment_date' => '2026-06-20',
                    'batch_id' => 1,
                    'no_emi' => 1,
                    'payment_type' => 'Cash',
                    'notes' => 'Admission',
                    'attchement' => 'file.pdf',
                    'emi_discount' => 0,
                    'receipt_date' => '2026-06-17',
                    'emi' => [['amount' => 1000]],
                    'recived_payment' => 1000,
                ],
            ],
            'jwtData' => ['role' => 'school', 'ID' => 1, 'branchID' => 1, 'active_session' => 2025],
            'uploadDoUpload' => true,
            'uploadError' => 'upload failed',
            'voucherId' => 12,
            'StudentModel' => [],
            'CommonModel' => [],
            'FeesCollectionModel' => [],
            'Account_model' => [],
        ];
    }

    private function studentOptions(string $methodName): array
    {
        $options = $this->studentBaseOptions();
        $options['server']['REQUEST_METHOD'] = $this->studentMethod($methodName);
        $options['CommonModel'] = [
            'checkIsExist' => false,
            'checkIsExistEdit' => false,
            'data_update' => true,
            'getimagebyID' => [['image' => 'old.jpg', 'signature' => 'oldsign.png']],
            'fetch_all_table_new' => ['__sequence' => [
                [['id' => 1, 'firstname' => 'Old']],
                [['student_id' => 1, 'ec_no' => 'EC-1']],
                [['trans_id_prefix' => 'TRX']],
                [['fk_branchID' => 1, 'header' => 'School Header']],
                [['fk_branchID' => 1, 'header' => 'School Header']],
            ]],
            'by_table' => [
                'data_insert' => [
                    'students' => 101,
                    'student_session' => true,
                    'student_history' => true,
                    'users' => true,
                    'student_health_report' => true,
                ],
            ],
        ];
        $options['StudentModel'] = [
            'getlastrollByclassSection' => ['roll_no' => 14],
            'student_Admission_emi' => ['emi_ID' => 2, 'addmissionID' => 3],
            'getstudentTotalRows' => 2,
            'fetchstudenttable' => [['id' => 1, 'firstname' => 'John']],
            'fetchstudenttableforList' => [['id' => 1, 'firstname' => 'John']],
            'studentdata' => [['id' => 1]],
            'studentdatastep2' => [['id' => 1]],
            'getCourseofStudent' => [['id' => 7, 'admission_detailsID' => 9]],
            'getCourseFeesstructure' => [['title' => 'Admission', 'amount' => 1000]],
            'getemaiStructure' => [['emi_no' => 1, 'amount' => 1000]],
            'promotestudent' => true,
            'getTotalstudentHistory' => 2,
            'studentHistory' => [['id' => 1, 'session_id' => 2025]],
            'bulkupload' => true,
            'studentDropdown' => [['id' => 1, 'name' => 'John']],
            'exportStudentdata' => [['id' => 1, 'name' => 'John']],
            'getLaststudentRollnumber' => ['roll_no' => 14],
            'getstudentLeavelist' => ['__sequence' => [2, [['id' => 1, 'leave' => 'TC']]]],
            'addSibling' => true,
            'siblingList_student_id' => [['student_id' => 2]],
            'siblingListAll' => [['id' => 2, 'name' => 'Sibling']],
            'StudentMedicineDetails' => [['medicine' => 'Tablet']],
            'allStudentMedicineDetails' => [['student_id' => 1, 'medicine' => 'Tablet']],
            'studentAuthorizedPersons' => 1,
            'studentAuthorizedPersonslist' => [['id' => 1, 'full_name' => 'Authorized Person']],
            'studentGatePass' => [['id' => 1, 'student' => 'John']],
            'studentGatePassCount' => 2,
            'studentGatePassList' => [['id' => 1, 'reason' => 'Medical']],
            'getstudentInfoDetialsByEcnoMobile' => [['id' => 1, 'ec_no' => 'EC-1']],
            'getstudentTotalActiveSession' => 2,
            'cureentSessionStudentList' => [['id' => 1, 'firstname' => 'John']],
        ];
        $options['FeesCollectionModel'] = ['add_receipt_transction' => true];
        $options['Account_model'] = [
            'get_ledger_by_name' => ['id' => 1],
            'get_payment_mode_id_by_name' => 1,
        ];
        $options['excelRows'] = [[
            'admission_date' => '2026-06-01',
            'dob' => '2010-01-01',
            'firstname' => 'John',
            'lastname' => 'Doe',
            'mobileno' => '9999999999',
            'roll_no' => '15',
            'religion' => 'Test',
            'category_id' => '1',
            'gender' => 'Male',
            'blood_group' => 'O+',
            'aadhaar_number' => '1234',
            'ec_no' => 'EC-11',
            'image' => 'profile.jpg',
            'email' => 'student@example.com',
            'father_name' => 'Father',
            'father_phone' => '8888888888',
            'father_occupation' => 'Job',
            'mother_name' => 'Mother',
            'mother_phone' => '7777777777',
            'guardian_phone' => '6666666666',
            'guardian_name' => 'Guardian',
            'mother_occupation' => 'Teacher',
            'UDISE' => 'UD-1',
            'address' => 'Address',
            'caste' => 'General',
            'admission_no' => 'ADM/1/0002',
            'password' => 'TempPass123',
        ]];
        return $options;
    }

    private function studentEmptyOptions(string $methodName): array
    {
        $options = $this->studentOptions($methodName);
        return match ($methodName) {
            'addstudent' => array_replace_recursive($options, ['CommonModel' => ['by_table' => ['data_insert' => ['students' => false]]]]),
            'getLastRollNumber' => array_replace_recursive($options, ['StudentModel' => ['getlastrollByclassSection' => false]]),
            'addstudentSetp2' => array_replace_recursive($options, ['CommonModel' => ['data_update' => false]]),
            'addstudentStep3' => array_replace_recursive($options, ['StudentModel' => ['student_Admission_emi' => false]]),
            'editprofile' => array_replace_recursive($options, ['CommonModel' => ['data_update' => false]]),
            'uploadprofilepic' => $options,
            'studentlist' => array_replace_recursive($options, ['StudentModel' => ['getstudentTotalRows' => 0]]),
            'studentsearchbyClassSection' => array_replace_recursive($options, ['StudentModel' => ['getstudentTotalRows' => 0]]),
            'studentsearchbyKeywords' => array_replace_recursive($options, ['StudentModel' => ['getstudentTotalRows' => 0]]),
            'studentsearchbyClass' => array_replace_recursive($options, ['StudentModel' => ['getstudentTotalRows' => 0]]),
            'editstudentstep1' => array_replace_recursive($options, ['CommonModel' => ['fetch_all_table_new' => ['__sequence' => [false, false]]]]),
            'updateEcNo' => array_replace_recursive($options, ['CommonModel' => ['data_update' => false]]),
            'editstudentstep2' => array_replace_recursive($options, ['CommonModel' => ['fetch_all_table_new' => false, 'data_update' => false]]),
            'deleteStudent' => array_replace_recursive($options, ['CommonModel' => ['data_update' => false]]),
            'studentdataforStep1' => array_replace_recursive($options, ['StudentModel' => ['studentdata' => false]]),
            'studentdataforStep2' => array_replace_recursive($options, ['StudentModel' => ['studentdatastep2' => false]]),
            'skipstep3' => array_replace_recursive($options, ['CommonModel' => ['data_update' => false]]),
            'studentdataforStep3' => array_replace_recursive($options, ['StudentModel' => ['getCourseofStudent' => false]]),
            'promotestudent' => array_replace_recursive($options, ['StudentModel' => ['promotestudent' => false]]),
            'studentHistory' => array_replace_recursive($options, ['StudentModel' => ['getTotalstudentHistory' => 0]]),
            'uploadstudentbyCSV' => array_replace_recursive($options, ['excelRows' => []]),
            'studentDropdown' => array_replace_recursive($options, ['StudentModel' => ['studentDropdown' => false]]),
            'studentDataExport' => array_replace_recursive($options, ['StudentModel' => ['exportStudentdata' => false]]),
            'getLaststudentRollnumber' => array_replace_recursive($options, ['StudentModel' => ['getLaststudentRollnumber' => false]]),
            'getAdmissionNumber' => $options,
            'getstudenttransferCertificateList' => array_replace_recursive($options, ['StudentModel' => ['getstudentLeavelist' => ['__sequence' => [0]]]]),
            'addSibling' => array_replace_recursive($options, ['StudentModel' => ['addSibling' => false]]),
            'siblingList' => array_replace_recursive($options, ['StudentModel' => ['siblingList_student_id' => false]]),
            'addStudentMedicineDetails' => array_replace_recursive($options, ['CommonModel' => ['by_table' => ['data_insert' => ['student_health_report' => false]]]]),
            'StudentMedicineDetails' => array_replace_recursive($options, ['StudentModel' => ['StudentMedicineDetails' => false]]),
            'allStudentMedicineDetails' => array_replace_recursive($options, ['StudentModel' => ['allStudentMedicineDetails' => false]]),
            'studentAuthorizedPersons' => array_replace_recursive($options, ['StudentModel' => ['studentAuthorizedPersons' => false]]),
            'studentAuthorizedPersonslist' => array_replace_recursive($options, ['StudentModel' => ['studentAuthorizedPersonslist' => false, 'siblingList_student_id' => false]]),
            'studentGatePass' => array_replace_recursive($options, ['StudentModel' => ['studentGatePass' => false]]),
            'studentGatePassList' => array_replace_recursive($options, ['StudentModel' => ['studentGatePassCount' => 0]]),
            'updateStudentGatePass' => array_replace_recursive($options, ['CommonModel' => ['data_update' => false]]),
            'getstudentInfoDetialsByEcnoMobile' => array_replace_recursive($options, ['StudentModel' => ['getstudentInfoDetialsByEcnoMobile' => false]]),
            'currentSessionStudentlist' => array_replace_recursive($options, ['StudentModel' => ['getstudentTotalActiveSession' => 0]]),
            default => $options,
        };
    }
}
