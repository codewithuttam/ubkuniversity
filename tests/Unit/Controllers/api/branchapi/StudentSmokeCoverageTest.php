<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/StudentStaffTestBase.php';
require_once APPPATH . 'controllers/api/branchapi/Student.php';

final class StudentSmokeCoverageTest extends TestCase
{
    use StudentStaffTestTrait;

    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeStudentController();

        $this->assertInstanceOf(Student::class, $controller);
        $this->assertNotNull($controller->objOfJwt);
        $this->assertNotNull($controller->StudentModel);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->FeesCollectionModel);
    }

    public function testSafeGetEndpointsReturnJsonResponses(): void
    {
        foreach (['getLastRollNumber', 'studentDropdown', 'getLaststudentRollnumber', 'getAdmissionNumber'] as $method) {
            [$output, $thrown] = $this->invokeController($this->makeStudentController($this->studentOptions($method)), $method);
            $decoded = $this->assertJsonResponse($output, $thrown, $method . ' success');
            $this->assertNotEmpty($decoded);
        }
    }

    private function makeStudentController(array $options = []): Student
    {
        $options = array_replace_recursive($this->studentBaseOptions(), $options);

        $controller = new class($options) extends Student {
            public function __construct(private array $options)
            {
                parent::__construct();
            }

            public function getJsonInput(): array
            {
                return $this->options['json'] ?? [];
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

    private function studentBaseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => [
                'class_id' => 1,
                'section_id' => 2,
                'class' => 1,
                'section' => 2,
            ],
            'jwtData' => ['role' => 'school', 'ID' => 1, 'branchID' => 1, 'active_session' => 2025],
            'StudentModel' => [],
            'CommonModel' => [],
            'FeesCollectionModel' => [],
            'Account_model' => [],
        ];
    }

    private function studentOptions(string $methodName): array
    {
        $options = $this->studentBaseOptions();
        $options['StudentModel'] = [
            'getlastrollByclassSection' => ['roll_no' => 14],
            'studentDropdown' => [['id' => 1, 'name' => 'John']],
            'getLaststudentRollnumber' => ['roll_no' => 14],
        ];

        if ($methodName === 'getAdmissionNumber') {
            $GLOBALS['student_staff_admission_number'] = 'ADM/1/0001';
        }

        return $options;
    }
}
