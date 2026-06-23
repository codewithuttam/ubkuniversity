<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'bootstrap.php';
require_once APPPATH . 'controllers/api/exam/Observation.php';
require_once APPPATH . 'controllers/api/student/studentAPP/FeesDetails.php';
require_once APPPATH . 'controllers/api/student/studentAPP/PayOnline.php';
require_once APPPATH . 'controllers/api/staff/teacherAPP/StaffHomework.php';
require_once APPPATH . 'controllers/api/branchapi/Student.php';

if (!defined('REQUIRED_FIELD')) {
    define('REQUIRED_FIELD', 'REQUIRED FIELD');
}
if (!defined('NO_DATA_FOUND')) {
    define('NO_DATA_FOUND', 'NO DATA FOUND');
}
if (!defined('PLEASE_TRY_AGAIN')) {
    define('PLEASE_TRY_AGAIN', 'PLEASE TRY AGAIN');
}
if (!function_exists('getnew_Admission_Number')) {
    function getnew_Admission_Number($branchID)
    {
        return $GLOBALS['student_staff_admission_number'] ?? ('ADM/' . $branchID . '/0001');
    }
}

final class CoverageZeroControllersSmokeModel
{
    public function __construct(private array $map = [], private bool $throws = false)
    {
    }

    public function __call(string $name, array $arguments)
    {
        if ($this->throws) {
            throw new Exception('DB exception');
        }

        return $this->map[$name] ?? [];
    }
}

final class CoverageZeroControllersSmokeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        CoreControllerMockFactory::boot();
    }

    protected function tearDown(): void
    {
        unset(
            $GLOBALS['ci_test_model_factory'],
            $GLOBALS['ci_test_library_factory'],
            $GLOBALS['ci_test_database_factory'],
            $GLOBALS['student_staff_admission_number']
        );
        parent::tearDown();
    }

    public function testObservationAddObservationTypeReturnsSuccess(): void
    {
        $controller = $this->makeController(
            Observation::class,
            ['REQUEST_METHOD' => 'POST'],
            ['Authorization' => 'Bearer token'],
            [],
            [],
            ['branchID' => 2, 'title' => 'Discipline', 'remarks' => 'ok'],
            [
                'CommonModel' => ['data_insert' => 7],
                'ExamModel' => [],
                'BranchModel' => [],
                'AttendaceModel' => [],
            ]
        );

        [$output, $thrown] = $this->invokeController($controller, 'addObservationType');
        $decoded = $this->assertJsonResponse($output, $thrown, 'Observation addObservationType');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(7, $decoded['data']['id']);
    }

    public function testConstructorSmokeForFeesDetailsPayOnlineAndStaffHomework(): void
    {
        $feesDetails = $this->makeController(
            FeesDetails::class,
            ['REQUEST_METHOD' => 'POST'],
            ['Authorization' => 'Bearer token'],
            [],
            [],
            ['role' => 'student', 'ID' => 10, 'branchID' => 2, 'active_session' => 1],
            ['FeesCollectionModel' => [], 'CommonModel' => []]
        );
        $payOnline = $this->makeController(
            PayOnline::class,
            ['REQUEST_METHOD' => 'POST'],
            ['Authorization' => 'Bearer token'],
            [],
            [],
            ['role' => 'student', 'ID' => 10, 'branchID' => 2, 'active_session' => 1],
            [
                'FeesCollectionModel' => [],
                'StudentModel' => [],
                'CommonModel' => [],
                'GeneralSettingModel' => [],
                'BranchModel' => [],
                'NotificationModel' => [],
            ]
        );
        $staffHomework = $this->makeController(
            StaffHomework::class,
            ['REQUEST_METHOD' => 'POST'],
            ['Authorization' => 'Bearer token', 'authorization' => 'Bearer token'],
            [],
            [],
            ['role' => 'employee', 'ID' => 10, 'branchID' => 2, 'active_session' => 1],
            ['HomeworkModel' => [], 'CommonModel' => [], 'NotificationModel' => []]
        );

        $this->assertInstanceOf(FeesDetails::class, $feesDetails);
        $this->assertInstanceOf(PayOnline::class, $payOnline);
        $this->assertInstanceOf(StaffHomework::class, $staffHomework);
        $this->assertNotNull($feesDetails->FeesCollectionModel);
        $this->assertNotNull($payOnline->FeesCollectionModel);
        $this->assertNotNull($staffHomework->HomeworkModel);
    }

    public function testStudentSafeGetEndpointsReturnJsonResponses(): void
    {
        $options = [
            'StudentModel' => [
                'getlastrollByclassSection' => ['roll_no' => 14],
                'studentDropdown' => [['id' => 1, 'name' => 'John']],
                'getLaststudentRollnumber' => ['roll_no' => 14],
            ],
            'CommonModel' => [],
            'FeesCollectionModel' => [],
            'Account_model' => [],
        ];

        $controller = $this->makeController(
            Student::class,
            ['REQUEST_METHOD' => 'GET'],
            ['Authorization' => 'Bearer token'],
            ['class_id' => 1, 'section_id' => 2, 'class' => 1, 'section' => 2],
            [],
            ['role' => 'school', 'ID' => 1, 'branchID' => 1, 'active_session' => 2025],
            $options
        );

        $GLOBALS['student_staff_admission_number'] = 'ADM/1/0001';

        foreach (['getLastRollNumber', 'studentDropdown', 'getLaststudentRollnumber', 'getAdmissionNumber'] as $method) {
            [$output, $thrown] = $this->invokeController($controller, $method);
            $decoded = $this->assertJsonResponse($output, $thrown, 'Student ' . $method);
            $this->assertNotEmpty($decoded);
        }
    }

    private function makeController(
        string $className,
        array $server,
        array $headers,
        array $get,
        array $post,
        array $jwtData,
        array $modelMap
    ): object {
        $GLOBALS['ci_test_model_factory'] = static function (string $name) use ($modelMap) {
            return new CoverageZeroControllersSmokeModel($modelMap[$name] ?? []);
        };
        $GLOBALS['ci_test_library_factory'] = static function (string $name) {
            return new stdClass();
        };
        $GLOBALS['ci_test_database_factory'] = static fn () => new stdClass();

        $controller = new $className();
        $controller->input = new CoreControllerFakeInput($server, $headers, $get, $post);
        $controller->objOfJwt = new CoreControllerFakeJwt($jwtData);

        return $controller;
    }

    private function invokeController(object $controller, string $methodName): array
    {
        ob_start();
        $thrown = null;
        try {
            $controller->{$methodName}();
        } catch (Throwable $throwable) {
            $thrown = $throwable;
        }
        $output = (string) ob_get_clean();

        return [$output, $thrown];
    }

    private function assertJsonResponse(string $output, ?Throwable $thrown, string $context): array
    {
        if ($thrown !== null) {
            $this->fail($context . ' threw unexpected exception: ' . $thrown->getMessage());
        }

        $decoded = json_decode($output, true);
        $this->assertIsArray($decoded, $context . ' should return JSON. Output: ' . $output);

        return $decoded;
    }
}
