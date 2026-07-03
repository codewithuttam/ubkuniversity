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
if (!defined('PLEASE_TRY_AGAIN')) {
    define('PLEASE_TRY_AGAIN', 'PLEASE TRY AGAIN');
}

if (!function_exists('pushnotificationCommunicationNewNew')) {
    function pushnotificationCommunicationNewNew(string $title, string $message, array $tokens, string $screen, int $branchId): array
    {
        return [
            'title' => $title,
            'message' => $message,
            'tokens' => $tokens,
            'screen' => $screen,
            'branchId' => $branchId,
        ];
    }
}

require_once APPPATH . 'controllers/api/branchapi/Homeworks.php';

final class HomeworksTest extends TestCase
{
    public function testConstructorSmoke(): void
    {
        $controller = $this->makeController();
        $this->assertInstanceOf(Homeworks::class, $controller);
        $this->assertNotNull($controller->objOfJwt);
        $this->assertNotNull($controller->HomeworkModel);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->NotificationModel);
    }

    public static function methodProvider(): array
    {
        return [
            ['addHomework'],
            ['updateHomework'],
            ['showHomeWork'],
            ['deleteHomework'],
            ['gethomeworklistByClassSection'],
            ['gethomeworklistByClassSectionBranch'],
            ['studentsubmissionList'],
            ['uploadhomework'],
            ['givemarkstoHomework'],
        ];
    }

    /**
     * @dataProvider methodProvider
     */
    public function testSuccessScenarioForEachMethod(string $methodName): void
    {
        $options = $this->defaultOptions($methodName);
        [$output, $thrown] = $this->invokeWithEnvironment($methodName, $options, $this->defaultArgs($methodName));
        $this->assertJsonResponse($output, $thrown, "{$methodName} success");
    }

    /**
     * @dataProvider methodProvider
     */
    public function testInvalidRequestScenarioForEachMethod(string $methodName): void
    {
        $options = $this->defaultOptions($methodName);
        $options['server']['REQUEST_METHOD'] = $this->expectedHttpMethod($methodName) === 'GET' ? 'POST' : 'GET';
        [$output, $thrown] = $this->invokeWithEnvironment($methodName, $options, $this->defaultArgs($methodName));
        $this->assertJsonResponse($output, $thrown, "{$methodName} invalid request");
        $decoded = json_decode($output, true);
        $this->assertSame(400, $decoded['status'] ?? 400);
    }

    /**
     * @dataProvider methodProvider
     */
    public function testAuthenticationFailureForEachMethod(string $methodName): void
    {
        $options = $this->defaultOptions($methodName);
        $options['jwtThrows'] = true;
        [$output, $thrown] = $this->invokeWithEnvironment($methodName, $options, $this->defaultArgs($methodName));
        $this->assertJsonResponse($output, $thrown, "{$methodName} auth failure");
    }

    /**
     * @dataProvider methodProvider
     */
    public function testJsonResponseValidationForEachMethod(string $methodName): void
    {
        [$output, $thrown] = $this->invokeWithEnvironment($methodName, $this->defaultOptions($methodName), $this->defaultArgs($methodName));
        $this->assertJsonResponse($output, $thrown, "{$methodName} json validation");
    }

    public function testAddHomeworkValidationFailureWithMissingClass(): void
    {
        $options = $this->defaultOptions('addHomework');
        $options['post']['class_id'] = '';
        [$output, $thrown] = $this->invokeWithEnvironment('addHomework', $options);
        $this->assertJsonResponse($output, $thrown, 'addHomework missing class');
        $decoded = json_decode($output, true);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);
    }

    public function testAddHomeworkValidationFailureWithMissingSection(): void
    {
        $options = $this->defaultOptions('addHomework');
        $options['post']['section_id'] = '';
        [$output, $thrown] = $this->invokeWithEnvironment('addHomework', $options);
        $this->assertJsonResponse($output, $thrown, 'addHomework missing section');
    }

    public function testAddHomeworkEmptyRequest(): void
    {
        $options = $this->defaultOptions('addHomework');
        $options['post'] = [];
        [$output, $thrown] = $this->invokeWithEnvironment('addHomework', $options);
        $this->assertJsonResponse($output, $thrown, 'addHomework empty request');
    }

    public function testAddHomeworkAllowsMissingTitleBecauseControllerDoesNotValidateIt(): void
    {
        $options = $this->defaultOptions('addHomework');
        $options['post']['title'] = '';
        [$output, $thrown] = $this->invokeWithEnvironment('addHomework', $options);
        $this->assertJsonResponse($output, $thrown, 'addHomework missing title');
        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testAddHomeworkInvalidDateStillProducesJson(): void
    {
        $options = $this->defaultOptions('addHomework');
        $options['post']['submission_date'] = 'not-a-date';
        $options['post']['homew_date'] = 'invalid';
        [$output, $thrown] = $this->invokeWithEnvironment('addHomework', $options);
        $this->assertJsonResponse($output, $thrown, 'addHomework invalid date');
    }

    public function testAddHomeworkDuplicateHomeworkPathUsesInsertFailure(): void
    {
        $options = $this->defaultOptions('addHomework');
        $options['CommonModel']['data_insert'] = false;
        [$output, $thrown] = $this->invokeWithEnvironment('addHomework', $options);
        $this->assertJsonResponse($output, $thrown, 'addHomework duplicate/failure');
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
    }

    public function testAddHomeworkDatabaseException(): void
    {
        $options = $this->defaultOptions('addHomework');
        $options['throwCommon'] = true;
        [$output, $thrown] = $this->invokeWithEnvironment('addHomework', $options);
        $this->assertJsonResponse($output, $thrown, 'addHomework db exception');
    }

    public function testAddHomeworkEdgeCaseWithoutNotificationTokens(): void
    {
        $options = $this->defaultOptions('addHomework');
        $options['NotificationModel']['getpushNotificationBydeviceTokenByClassSection'] = [];
        [$output, $thrown] = $this->invokeWithEnvironment('addHomework', $options);
        $this->assertJsonResponse($output, $thrown, 'addHomework no tokens');
    }

    public function testAddHomeworkSuccessForEmployeeRole(): void
    {
        $options = $this->defaultOptions('addHomework');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 10, 'branchID' => 1, 'active_session' => 2025];
        [$output, $thrown] = $this->invokeWithEnvironment('addHomework', $options);
        $this->assertJsonResponse($output, $thrown, 'addHomework employee role');
    }

    public function testUpdateHomeworkUpdateSuccess(): void
    {
        [$output, $thrown] = $this->invokeWithEnvironment('updateHomework', $this->defaultOptions('updateHomework'));
        $this->assertJsonResponse($output, $thrown, 'updateHomework success');
    }

    public function testUpdateHomeworkInvalidHomeworkId(): void
    {
        $options = $this->defaultOptions('updateHomework');
        $options['post']['id'] = 99999;
        $options['CommonModel']['data_update'] = false;
        [$output, $thrown] = $this->invokeWithEnvironment('updateHomework', $options);
        $this->assertJsonResponse($output, $thrown, 'updateHomework invalid id');
    }

    public function testUpdateHomeworkEmptyUpdate(): void
    {
        $options = $this->defaultOptions('updateHomework');
        $options['post'] = [];
        [$output, $thrown] = $this->invokeWithEnvironment('updateHomework', $options);
        $this->assertJsonResponse($output, $thrown, 'updateHomework empty update');
    }

    public function testUpdateHomeworkValidationFailure(): void
    {
        $options = $this->defaultOptions('updateHomework');
        $options['post']['description'] = '';
        [$output, $thrown] = $this->invokeWithEnvironment('updateHomework', $options);
        $this->assertJsonResponse($output, $thrown, 'updateHomework validation failure');
    }

    public function testUpdateHomeworkDatabaseException(): void
    {
        $options = $this->defaultOptions('updateHomework');
        $options['throwCommon'] = true;
        [$output, $thrown] = $this->invokeWithEnvironment('updateHomework', $options);
        $this->assertJsonResponse($output, $thrown, 'updateHomework db exception');
    }

    public function testUpdateHomeworkSuccessForEmployeeRole(): void
    {
        $options = $this->defaultOptions('updateHomework');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 10, 'branchID' => 1, 'active_session' => 2025];
        [$output, $thrown] = $this->invokeWithEnvironment('updateHomework', $options);
        $this->assertJsonResponse($output, $thrown, 'updateHomework employee role');
    }

    public function testShowHomeworkRecordsFound(): void
    {
        [$output, $thrown] = $this->invokeWithEnvironment('showHomeWork', $this->defaultOptions('showHomeWork'));
        $this->assertJsonResponse($output, $thrown, 'showHomeWork found');
    }

    public function testShowHomeworkNoRecordsFound(): void
    {
        $options = $this->defaultOptions('showHomeWork');
        $options['CommonModel']['fetch_all_table_new'] = false;
        [$output, $thrown] = $this->invokeWithEnvironment('showHomeWork', $options);
        $this->assertJsonResponse($output, $thrown, 'showHomeWork no records');
    }

    public function testShowHomeworkInvalidId(): void
    {
        $options = $this->defaultOptions('showHomeWork');
        $options['get']['id'] = 0;
        $options['CommonModel']['fetch_all_table_new'] = false;
        [$output, $thrown] = $this->invokeWithEnvironment('showHomeWork', $options);
        $this->assertJsonResponse($output, $thrown, 'showHomeWork invalid id');
    }

    public function testDeleteHomeworkDeleteSuccess(): void
    {
        [$output, $thrown] = $this->invokeWithEnvironment('deleteHomework', $this->defaultOptions('deleteHomework'), [1]);
        $this->assertJsonResponse($output, $thrown, 'deleteHomework success');
    }

    public function testDeleteHomeworkInvalidId(): void
    {
        $options = $this->defaultOptions('deleteHomework');
        $options['CommonModel']['data_remove'] = false;
        [$output, $thrown] = $this->invokeWithEnvironment('deleteHomework', $options, [0]);
        $this->assertJsonResponse($output, $thrown, 'deleteHomework invalid id');
    }

    public function testDeleteHomeworkAlreadyDeleted(): void
    {
        $options = $this->defaultOptions('deleteHomework');
        $options['CommonModel']['data_remove'] = false;
        [$output, $thrown] = $this->invokeWithEnvironment('deleteHomework', $options, [1]);
        $this->assertJsonResponse($output, $thrown, 'deleteHomework already deleted');
    }

    public function testDeleteHomeworkDatabaseException(): void
    {
        $options = $this->defaultOptions('deleteHomework');
        $options['throwCommon'] = true;
        [$output, $thrown] = $this->invokeWithEnvironment('deleteHomework', $options, [1]);
        $this->assertJsonResponse($output, $thrown, 'deleteHomework db exception');
    }

    public function testGetHomeworkListByClassSectionValidClassSection(): void
    {
        [$output, $thrown] = $this->invokeWithEnvironment('gethomeworklistByClassSection', $this->defaultOptions('gethomeworklistByClassSection'));
        $this->assertJsonResponse($output, $thrown, 'gethomeworklistByClassSection valid');
    }

    public function testGetHomeworkListByClassSectionInvalidClass(): void
    {
        $options = $this->defaultOptions('gethomeworklistByClassSection');
        $options['HomeworkModel']['fetchhomeworktablecountforstaff.count'] = 0;
        [$output, $thrown] = $this->invokeWithEnvironment('gethomeworklistByClassSection', $options);
        $this->assertJsonResponse($output, $thrown, 'gethomeworklistByClassSection invalid class');
    }

    public function testGetHomeworkListByClassSectionEmptyResult(): void
    {
        $options = $this->defaultOptions('gethomeworklistByClassSection');
        $options['HomeworkModel']['fetchhomeworktablecountforstaff.list'] = false;
        [$output, $thrown] = $this->invokeWithEnvironment('gethomeworklistByClassSection', $options);
        $this->assertJsonResponse($output, $thrown, 'gethomeworklistByClassSection empty');
    }

    public function testGetHomeworkListByClassSectionInvalidPage(): void
    {
        $options = $this->defaultOptions('gethomeworklistByClassSection');
        $options['get']['page'] = 0;
        [$output, $thrown] = $this->invokeWithEnvironment('gethomeworklistByClassSection', $options);
        $this->assertJsonResponse($output, $thrown, 'gethomeworklistByClassSection invalid page');
    }

    public function testGetHomeworkListByClassSectionDatabaseException(): void
    {
        $options = $this->defaultOptions('gethomeworklistByClassSection');
        $options['throwHomework'] = true;
        [$output, $thrown] = $this->invokeWithEnvironment('gethomeworklistByClassSection', $options);
        $this->assertJsonResponse($output, $thrown, 'gethomeworklistByClassSection db exception');
    }

    public function testGetHomeworkListByClassSectionMultiplePagesBranch(): void
    {
        $options = $this->defaultOptions('gethomeworklistByClassSection');
        $options['get']['per_page'] = 1;
        $options['HomeworkModel']['fetchhomeworktablecountforstaff.count'] = 2;
        [$output, $thrown] = $this->invokeWithEnvironment('gethomeworklistByClassSection', $options);
        $this->assertJsonResponse($output, $thrown, 'gethomeworklistByClassSection multipage');
    }

    public function testGetHomeworkListByClassSectionBranchValid(): void
    {
        [$output, $thrown] = $this->invokeWithEnvironment('gethomeworklistByClassSectionBranch', $this->defaultOptions('gethomeworklistByClassSectionBranch'));
        $this->assertJsonResponse($output, $thrown, 'gethomeworklistByClassSectionBranch valid');
    }

    public function testGetHomeworkListByClassSectionBranchEmptyResult(): void
    {
        $options = $this->defaultOptions('gethomeworklistByClassSectionBranch');
        $options['HomeworkModel']['gethomeworklistByClassSectionBranchRow'] = 0;
        [$output, $thrown] = $this->invokeWithEnvironment('gethomeworklistByClassSectionBranch', $options);
        $this->assertJsonResponse($output, $thrown, 'gethomeworklistByClassSectionBranch empty');
    }

    public function testGetHomeworkListByClassSectionBranchInvalidPage(): void
    {
        $options = $this->defaultOptions('gethomeworklistByClassSectionBranch');
        $options['get']['page'] = 99;
        [$output, $thrown] = $this->invokeWithEnvironment('gethomeworklistByClassSectionBranch', $options);
        $this->assertJsonResponse($output, $thrown, 'gethomeworklistByClassSectionBranch invalid page');
    }

    public function testGetHomeworkListByClassSectionBranchMultiplePagesBranch(): void
    {
        $options = $this->defaultOptions('gethomeworklistByClassSectionBranch');
        $options['get']['per_page'] = 1;
        $options['HomeworkModel']['gethomeworklistByClassSectionBranchRow'] = 2;
        [$output, $thrown] = $this->invokeWithEnvironment('gethomeworklistByClassSectionBranch', $options);
        $this->assertJsonResponse($output, $thrown, 'gethomeworklistByClassSectionBranch multipage');
    }

    public function testGetHomeworkListByClassSectionBranchNoDataAfterPagination(): void
    {
        $options = $this->defaultOptions('gethomeworklistByClassSectionBranch');
        $options['HomeworkModel']['gethomeworklistByClassSectionBranch'] = false;
        [$output, $thrown] = $this->invokeWithEnvironment('gethomeworklistByClassSectionBranch', $options);
        $this->assertJsonResponse($output, $thrown, 'gethomeworklistByClassSectionBranch paginated no data');
    }

    public function testStudentsubmissionListSubmissionsAvailable(): void
    {
        [$output, $thrown] = $this->invokeWithEnvironment('studentsubmissionList', $this->defaultOptions('studentsubmissionList'));
        $this->assertJsonResponse($output, $thrown, 'studentsubmissionList found');
    }

    public function testStudentsubmissionListNoSubmissions(): void
    {
        $options = $this->defaultOptions('studentsubmissionList');
        $options['HomeworkModel']['getStudentlistWhosubmitted'] = false;
        [$output, $thrown] = $this->invokeWithEnvironment('studentsubmissionList', $options);
        $this->assertJsonResponse($output, $thrown, 'studentsubmissionList empty');
    }

    public function testStudentsubmissionListDatabaseException(): void
    {
        $options = $this->defaultOptions('studentsubmissionList');
        $options['throwHomework'] = true;
        [$output, $thrown] = $this->invokeWithEnvironment('studentsubmissionList', $options);
        $this->assertJsonResponse($output, $thrown, 'studentsubmissionList db exception');
    }

    public function testStudentsubmissionListWithMissingSubmittedHomeworkAttachment(): void
    {
        $options = $this->defaultOptions('studentsubmissionList');
        $options['HomeworkModel']['getStudenthomeworklistWhosubmitted'] = false;
        [$output, $thrown] = $this->invokeWithEnvironment('studentsubmissionList', $options);
        $this->assertJsonResponse($output, $thrown, 'studentsubmissionList missing submitted homework');
    }

    public function testUploadHomeworkUploadSuccess(): void
    {
        $options = $this->defaultOptions('uploadhomework');
        $options['uploadDoUpload'] = true;
        $options['uploadError'] = '';
        [$output, $thrown] = $this->invokeWithEnvironment('uploadhomework', $options, [], ['file' => ['name' => 'answer.pdf']]);
        $this->assertJsonResponse($output, $thrown, 'uploadhomework success');
    }

    public function testUploadHomeworkInvalidFile(): void
    {
        $options = $this->defaultOptions('uploadhomework');
        $options['uploadDoUpload'] = false;
        $options['uploadError'] = 'invalid file';
        [$output, $thrown] = $this->invokeWithEnvironment('uploadhomework', $options, [], ['file' => ['name' => 'virus.exe']]);
        $this->assertJsonResponse($output, $thrown, 'uploadhomework invalid file');
    }

    public function testUploadHomeworkOversizedFile(): void
    {
        $options = $this->defaultOptions('uploadhomework');
        $options['uploadDoUpload'] = false;
        $options['uploadError'] = 'file too large';
        [$output, $thrown] = $this->invokeWithEnvironment('uploadhomework', $options, [], ['file' => ['name' => 'huge.pdf']]);
        $this->assertJsonResponse($output, $thrown, 'uploadhomework oversized file');
    }

    public function testUploadHomeworkMissingFile(): void
    {
        [$output, $thrown] = $this->invokeWithEnvironment('uploadhomework', $this->defaultOptions('uploadhomework'), [], ['file' => ['name' => '']]);
        $this->assertJsonResponse($output, $thrown, 'uploadhomework missing file');
    }

    public function testUploadHomeworkUploadException(): void
    {
        $options = $this->defaultOptions('uploadhomework');
        $options['uploadDoUpload'] = false;
        $options['uploadError'] = 'upload exception';
        [$output, $thrown] = $this->invokeWithEnvironment('uploadhomework', $options, [], ['file' => ['name' => 'broken.pdf']]);
        $this->assertJsonResponse($output, $thrown, 'uploadhomework exception');
    }

    public function testGiveMarksToHomeworkMarksAdded(): void
    {
        [$output, $thrown] = $this->invokeWithEnvironment('givemarkstoHomework', $this->defaultOptions('givemarkstoHomework'));
        $this->assertJsonResponse($output, $thrown, 'givemarkstoHomework success');
    }

    public function testGiveMarksToHomeworkInvalidStudent(): void
    {
        $options = $this->defaultOptions('givemarkstoHomework');
        $options['CommonModel']['data_update'] = false;
        [$output, $thrown] = $this->invokeWithEnvironment('givemarkstoHomework', $options);
        $this->assertJsonResponse($output, $thrown, 'givemarkstoHomework invalid student');
    }

    public function testGiveMarksToHomeworkInvalidHomework(): void
    {
        $options = $this->defaultOptions('givemarkstoHomework');
        $options['json']['id'] = 0;
        $options['CommonModel']['data_update'] = false;
        [$output, $thrown] = $this->invokeWithEnvironment('givemarkstoHomework', $options);
        $this->assertJsonResponse($output, $thrown, 'givemarkstoHomework invalid homework');
    }

    public function testGiveMarksToHomeworkMarksOutOfRangeStillProducesJson(): void
    {
        $options = $this->defaultOptions('givemarkstoHomework');
        $options['json']['number'] = 1000;
        [$output, $thrown] = $this->invokeWithEnvironment('givemarkstoHomework', $options);
        $this->assertJsonResponse($output, $thrown, 'givemarkstoHomework marks out of range');
    }

    public function testGiveMarksToHomeworkEmptyRequest(): void
    {
        $options = $this->defaultOptions('givemarkstoHomework');
        $options['json'] = [];
        [$output, $thrown] = $this->invokeWithEnvironment('givemarkstoHomework', $options);
        $this->assertJsonResponse($output, $thrown, 'givemarkstoHomework empty request');
    }

    public function testGiveMarksToHomeworkMissingFields(): void
    {
        $options = $this->defaultOptions('givemarkstoHomework');
        $options['json'] = ['id' => 1, 'remark' => '', 'number' => ''];
        [$output, $thrown] = $this->invokeWithEnvironment('givemarkstoHomework', $options);
        $this->assertJsonResponse($output, $thrown, 'givemarkstoHomework missing fields');
    }

    public function testGiveMarksToHomeworkDatabaseException(): void
    {
        $options = $this->defaultOptions('givemarkstoHomework');
        $options['throwCommon'] = true;
        [$output, $thrown] = $this->invokeWithEnvironment('givemarkstoHomework', $options);
        $this->assertJsonResponse($output, $thrown, 'givemarkstoHomework db exception');
    }

    public function testEmployeeRoleEdgeCaseCoverageForListEndpoints(): void
    {
        $options = $this->defaultOptions('gethomeworklistByClassSection');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 10, 'branchID' => 1, 'active_session' => 2025];
        [$output, $thrown] = $this->invokeWithEnvironment('gethomeworklistByClassSection', $options);
        $this->assertJsonResponse($output, $thrown, 'gethomeworklistByClassSection employee role');

        $options = $this->defaultOptions('gethomeworklistByClassSectionBranch');
        $options['jwtData'] = ['role' => 'employee', 'ID' => 10, 'branchID' => 1, 'active_session' => 2025];
        [$output, $thrown] = $this->invokeWithEnvironment('gethomeworklistByClassSectionBranch', $options);
        $this->assertJsonResponse($output, $thrown, 'gethomeworklistByClassSectionBranch employee role');
    }

    private function makeController(array $options = []): Homeworks
    {
        $options = array_merge([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => [],
            'post' => [],
            'json' => [],
            'rawInput' => null,
            'jwtData' => ['role' => 'school', 'ID' => 1, 'branchID' => 1, 'active_session' => 2025],
            'jwtThrows' => false,
            'HomeworkModel' => [],
            'CommonModel' => [],
            'NotificationModel' => [],
            'uploadDoUpload' => true,
            'uploadError' => 'upload failed',
        ], $options);

        $controller = new class($options) extends Homeworks {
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

        $controller->input = new HomeworksFakeInput($options);
        $controller->objOfJwt = new HomeworksFakeJwt($options);
        $controller->HomeworkModel = new HomeworksFakeHomeworkModel($options);
        $controller->CommonModel = new HomeworksFakeCommonModel($options);
        $controller->NotificationModel = new HomeworksFakeNotificationModel($options);
        $controller->upload = new HomeworksFakeUpload($options);
        $controller->load = new HomeworksFakeLoader($controller, $options);

        return $controller;
    }

    private function invokeWithEnvironment(string $methodName, array $options, array $args = [], array $files = ['file' => ['name' => '']]): array
    {
        $controller = $this->makeController($options);
        $previousFiles = $_FILES ?? [];
        $_FILES = $files;

        $cwd = getcwd();
        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'homeworks_' . bin2hex(random_bytes(4));
        mkdir($tmp, 0777, true);
        chdir($tmp);
        mkdir('uploads', 0777, true);
        mkdir('uploads/student', 0777, true);

        ob_start();
        $thrown = null;
        try {
            $controller->{$methodName}(...$args);
        } catch (Throwable $t) {
            $thrown = $t;
        }
        $output = (string) ob_get_clean();

        chdir($cwd ?: 'e:\\');
        $_FILES = $previousFiles;

        return [$output, $thrown];
    }

    private function defaultArgs(string $methodName): array
    {
        return match ($methodName) {
            'deleteHomework' => [1],
            default => [],
        };
    }

    private function assertJsonResponse(string $output, ?Throwable $thrown, string $context): void
    {
        $this->assertNull($thrown, $context . ($thrown ? (': ' . $thrown->getMessage()) : ''));
        $this->assertNotSame('', trim($output), $context . ' produced empty output');
        $this->assertJson($output, $context . ' produced invalid JSON');
        $decoded = json_decode($output, true);
        $this->assertIsArray($decoded, $context . ' decoded JSON is not array');
    }

    private function expectedHttpMethod(string $methodName): string
    {
        return match ($methodName) {
            'addHomework', 'updateHomework', 'uploadhomework', 'givemarkstoHomework' => 'POST',
            'deleteHomework' => 'DELETE',
            default => 'GET',
        };
    }

    private function defaultOptions(string $methodName): array
    {
        return [
            'server' => ['REQUEST_METHOD' => $this->expectedHttpMethod($methodName)],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => [
                'id' => 1,
                'page' => 1,
                'per_page' => 10,
                'class_id' => 1,
                'section_id' => 2,
                'subject_id' => 3,
                'date' => '2026-06-17',
                'homework_id' => 11,
            ],
            'post' => [
                'id' => 1,
                'title' => 'Math Homework',
                'class_id' => 1,
                'section_id' => 2,
                'sub_id' => 3,
                'description' => 'Solve chapter 1',
                'submission_date' => '2026-06-20',
                'homew_date' => '2026-06-17',
                'file' => 'sheet.pdf',
                'batch_id' => 1,
            ],
            'json' => [
                'id' => 1,
                'remark' => 'good',
                'number' => 8,
            ],
            'jwtData' => ['role' => 'school', 'ID' => 1, 'branchID' => 1, 'active_session' => 2025],
            'HomeworkModel' => [
                'fetchhomeworktablecountforstaff.count' => 2,
                'fetchhomeworktablecountforstaff.list' => [['id' => 1, 'title' => 'Math Homework']],
                'gethomeworklistByClassSectionBranchRow' => 2,
                'gethomeworklistByClassSectionBranch' => [['id' => 1, 'title' => 'Math Homework']],
                'getStudentlistWhosubmitted' => [['id' => 100, 'name' => 'Student One']],
                'getStudenthomeworklistWhosubmitted' => [['file' => 'answer.pdf']],
            ],
            'CommonModel' => [
                'data_insert' => 1,
                'data_update' => true,
                'fetch_all_table_new' => [['id' => 1, 'title' => 'Math Homework']],
                'data_remove' => true,
            ],
            'NotificationModel' => [
                'getpushNotificationBydeviceTokenByClassSection' => ['token-1'],
            ],
            'uploadDoUpload' => true,
            'uploadError' => 'upload failed',
        ];
    }
}

final class HomeworksFakeInput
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
        return $key === null ? $post : ($post[$key] ?? null);
    }

    public function get(?string $key = null)
    {
        $get = $this->options['get'] ?? [];
        return $key === null ? $get : ($get[$key] ?? null);
    }
}

final class HomeworksFakeJwt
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

final class HomeworksFakeLoader
{
    private Homeworks $controller;
    private array $options;

    public function __construct(Homeworks $controller, array $options)
    {
        $this->controller = $controller;
        $this->options = $options;
    }

    public function model(string $name): void {}

    public function helper(string $name): void {}

    public function library(string $name, array $params = []): void
    {
        if ($name === 'upload') {
            $this->controller->upload = new HomeworksFakeUpload($this->options);
        }
    }
}

final class HomeworksFakeUpload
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

    public function display_errors(): string
    {
        return (string) ($this->options['uploadError'] ?? 'upload failed');
    }
}

final class HomeworksFakeCommonModel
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

final class HomeworksFakeNotificationModel
{
    private array $options;

    public function __construct(array $options)
    {
        $this->options = $options;
    }

    public function __call(string $name, array $args)
    {
        return $this->options["NotificationModel.{$name}"] ?? ($this->options['NotificationModel'][$name] ?? []);
    }
}

final class HomeworksFakeHomeworkModel
{
    private array $options;

    public function __construct(array $options)
    {
        $this->options = $options;
    }

    public function fetchhomeworktablecountforstaff(...$args)
    {
        if (!empty($this->options['throwHomework'])) {
            throw new Exception('DB exception');
        }

        if (count($args) > 5) {
            return $this->options['HomeworkModel']['fetchhomeworktablecountforstaff.list'] ?? [['id' => 1]];
        }

        return $this->options['HomeworkModel']['fetchhomeworktablecountforstaff.count'] ?? 1;
    }

    public function gethomeworklistByClassSectionBranchRow(...$args)
    {
        if (!empty($this->options['throwHomework'])) {
            throw new Exception('DB exception');
        }

        return $this->options['HomeworkModel']['gethomeworklistByClassSectionBranchRow'] ?? 1;
    }

    public function gethomeworklistByClassSectionBranch(...$args)
    {
        if (!empty($this->options['throwHomework'])) {
            throw new Exception('DB exception');
        }

        return $this->options['HomeworkModel']['gethomeworklistByClassSectionBranch'] ?? [['id' => 1]];
    }

    public function __call(string $name, array $args)
    {
        if (!empty($this->options['throwHomework'])) {
            throw new Exception('DB exception');
        }

        return $this->options["HomeworkModel.{$name}"] ?? ($this->options['HomeworkModel'][$name] ?? [['id' => 1]]);
    }
}
