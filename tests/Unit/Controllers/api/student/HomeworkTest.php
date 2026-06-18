<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseStudentControllerTest.php';
require_once APPPATH . 'controllers/api/student/Homework.php';

final class HomeworkTest extends ApiStudentControllerBase
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeStudentController(Homework::class, $this->baseOptions());

        $this->assertInstanceOf(Homework::class, $controller);
        $this->assertNotNull($controller->HomeworkModel);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->SuperAdminModel);
    }

    public function testHomeworkListRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'homeworklist');
        $decoded = $this->assertJsonResponse($output, $thrown, 'homeworklist invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testHomeworkListReturnsHomeworkList(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $this->baseOptions()), 'homeworklist');
        $decoded = $this->assertJsonResponse($output, $thrown, 'homeworklist success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);
        $this->assertSame(1, $decoded['pagination']['current_page']);
    }

    public function testHomeworkListReturnsEmptyDataset(): void
    {
        $options = $this->baseOptions();
        $options['HomeworkModel']['getTotalRows'] = 0;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'homeworklist');
        $decoded = $this->assertJsonResponse($output, $thrown, 'homeworklist empty');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
        $this->assertSame([], $decoded['data']);
    }

    public function testHomeworkListRejectsInvalidPage(): void
    {
        $options = $this->baseOptions();
        $options['get']['page'] = 8;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'homeworklist');
        $decoded = $this->assertJsonResponse($output, $thrown, 'homeworklist invalid page');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg']);
    }

    public function testHomeworkListHandlesFetchFailure(): void
    {
        $options = $this->baseOptions();
        $options['HomeworkModel']['fetchhomeworklist'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'homeworklist');
        $decoded = $this->assertJsonResponse($output, $thrown, 'homeworklist fetch failure');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testHomeworkListReturnsJwtFailureAndDatabaseException(): void
    {
        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'student jwt failed';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'homeworklist');
        $decoded = $this->assertJsonResponse($output, $thrown, 'homeworklist jwt');
        $this->assertSame('student jwt failed', $decoded['message']);

        $options = $this->baseOptions();
        $options['HomeworkModel_throws'] = ['getTotalRows' => 'homework query failed'];
        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'homeworklist');
        $decoded = $this->assertJsonResponse($output, $thrown, 'homeworklist exception');
        $this->assertSame('homework query failed', $decoded['message']);
    }

    public function testGetHomeworkListByClassSectionRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'gethomeworklistByClassSection');
        $decoded = $this->assertJsonResponse($output, $thrown, 'class section invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testGetHomeworkListByClassSectionReturnsHomeworkList(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $this->baseOptions()), 'gethomeworklistByClassSection');
        $decoded = $this->assertJsonResponse($output, $thrown, 'class section success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);
        $this->assertSame(4, $decoded['pagination']['total_rows']);
    }

    public function testGetHomeworkListByClassSectionSupportsSchoolRoleBranch(): void
    {
        $options = $this->baseOptions();
        $options['jwtData']['role'] = 'school';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'gethomeworklistByClassSection');
        $decoded = $this->assertJsonResponse($output, $thrown, 'class section school branch');

        $this->assertSame('Success', $decoded['Status']);
    }

    public function testGetHomeworkListByClassSectionReturnsEmptyRows(): void
    {
        $options = $this->baseOptions();
        $options['CommonModel']['fetch_all_table_RowCount'] = 0;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'gethomeworklistByClassSection');
        $decoded = $this->assertJsonResponse($output, $thrown, 'class section empty');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testGetHomeworkListByClassSectionRejectsInvalidPage(): void
    {
        $options = $this->baseOptions();
        $options['get']['page'] = 0;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'gethomeworklistByClassSection');
        $decoded = $this->assertJsonResponse($output, $thrown, 'class section invalid page');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg']);
    }

    public function testGetHomeworkListByClassSectionHandlesFetchFailure(): void
    {
        $options = $this->baseOptions();
        $options['CommonModel']['fetch_all_table_Pagination'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'gethomeworklistByClassSection');
        $decoded = $this->assertJsonResponse($output, $thrown, 'class section fetch failure');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testGetHomeworkListByClassSectionReturnsJwtFailureAndDatabaseException(): void
    {
        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'staff jwt failed';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'gethomeworklistByClassSection');
        $decoded = $this->assertJsonResponse($output, $thrown, 'class section jwt');
        $this->assertSame('staff jwt failed', $decoded['message']);

        $options = $this->baseOptions();
        $options['CommonModel_throws'] = ['fetch_all_table_RowCount' => 'class section query failed'];
        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'gethomeworklistByClassSection');
        $decoded = $this->assertJsonResponse($output, $thrown, 'class section exception');
        $this->assertSame('class section query failed', $decoded['message']);
    }

    public function testUploadHomeworkRejectsInvalidRequestMethod(): void
    {
        $options = $this->uploadOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController(
            $this->makeStudentController(Homework::class, $options),
            'uploadhomework',
            [],
            ['file' => ['name' => 'assignment.pdf']]
        );
        $decoded = $this->assertJsonResponse($output, $thrown, 'upload invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testUploadHomeworkUploadsPdfSuccessfully(): void
    {
        $options = $this->uploadOptions();
        $options['upload_do_upload'] = true;

        [$output, $thrown] = $this->invokeController(
            $this->makeStudentController(Homework::class, $options),
            'uploadhomework',
            [],
            ['file' => ['name' => 'sheet.pdf']]
        );
        $decoded = $this->assertJsonResponse($output, $thrown, 'upload pdf success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertStringEndsWith('sheet.pdf', $decoded['data']);
    }

    public function testUploadHomeworkCreatesDirectoryWhenMissing(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['upload_do_upload'] = true;
        $options['beforeInvoke'] = function (string $tmp): void {
            $parent = $tmp . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'student';
            if (!is_dir($parent)) {
                mkdir($parent, 0777, true);
            }
        };

        [$output, $thrown] = $this->invokeController(
            $this->makeStudentController(Homework::class, $options),
            'uploadhomework',
            [],
            ['file' => ['name' => 'first.pdf']]
        );
        $decoded = $this->assertJsonResponse($output, $thrown, 'upload mkdir branch');

        $this->assertSame('Success', $decoded['Status']);
    }

    public function testUploadHomeworkUploadsImageSuccessfully(): void
    {
        $options = $this->uploadOptions();
        $options['upload_do_upload'] = true;

        [$output, $thrown] = $this->invokeController(
            $this->makeStudentController(Homework::class, $options),
            'uploadhomework',
            [],
            ['file' => ['name' => 'photo.png']]
        );
        $decoded = $this->assertJsonResponse($output, $thrown, 'upload image success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertStringEndsWith('photo.png', $decoded['data']);
    }

    public function testUploadHomeworkHandlesUploadFailure(): void
    {
        $options = $this->uploadOptions();
        $options['upload_do_upload'] = false;
        $options['upload_display_errors'] = 'unsupported file type';

        [$output, $thrown] = $this->invokeController(
            $this->makeStudentController(Homework::class, $options),
            'uploadhomework',
            [],
            ['file' => ['name' => 'sheet.exe']]
        );
        $decoded = $this->assertJsonResponse($output, $thrown, 'upload failure');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('unsupported file type', $decoded['msg']);
    }

    public function testUploadHomeworkHandlesMissingFile(): void
    {
        $options = $this->uploadOptions();

        [$output, $thrown] = $this->invokeController(
            $this->makeStudentController(Homework::class, $options),
            'uploadhomework',
            [],
            ['file' => ['name' => '']]
        );
        $decoded = $this->assertJsonResponse($output, $thrown, 'upload missing file');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('something is wrong', $decoded['msg']);
    }

    public function testSubmitHomeworkRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'submithomework');
        $decoded = $this->assertJsonResponse($output, $thrown, 'submit invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testSubmitHomeworkReturnsSuccess(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['id' => 15, 'files' => ['file-a.pdf', 'file-b.pdf']], JSON_THROW_ON_ERROR);
        $options['SuperAdminModel_sequence_common_insert'] = [123, 1, 1];

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'submithomework');
        $decoded = $this->assertJsonResponse($output, $thrown, 'submit success');

        $this->assertSame('success', $decoded['Status']);
        $this->assertSame('Homework submitted successfully', $decoded['msg']);
    }

    public function testSubmitHomeworkSupportsPostFallback(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = '{bad-json';
        $options['post'] = ['id' => 15, 'files' => ['file-a.pdf']];
        $options['SuperAdminModel_sequence_common_insert'] = [123, 1];

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'submithomework');
        $decoded = $this->assertJsonResponse($output, $thrown, 'submit post fallback');

        $this->assertSame('success', $decoded['Status']);
    }

    public function testSubmitHomeworkHandlesEmptyPayload(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([], JSON_THROW_ON_ERROR);
        $options['post'] = [];

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'submithomework');
        $decoded = $this->assertJsonResponse($output, $thrown, 'submit empty payload');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('please add a file', $decoded['msg']);
    }

    public function testSubmitHomeworkHandlesInsertFailure(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['id' => 15, 'files' => ['file-a.pdf']], JSON_THROW_ON_ERROR);
        $options['SuperAdminModel']['common_insert'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'submithomework');
        $decoded = $this->assertJsonResponse($output, $thrown, 'submit insert failure');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(PLEASE_TRY_AGAIN, $decoded['msg']);
    }

    public function testSubmitHomeworkReturnsJwtFailure(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['id' => 15, 'files' => ['file-a.pdf']], JSON_THROW_ON_ERROR);
        $options['jwtExceptionMessage'] = 'submit jwt failed';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'submithomework');
        $decoded = $this->assertJsonResponse($output, $thrown, 'submit jwt');

        $this->assertSame('submit jwt failed', $decoded['message']);
    }

    public function testAddHomeworkRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'addHomework');
        $decoded = $this->assertJsonResponse($output, $thrown, 'add homework invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testAddHomeworkValidatesRequiredFields(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['post'] = [];

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'addHomework');
        $decoded = $this->assertJsonResponse($output, $thrown, 'add homework required');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);
    }

    public function testAddHomeworkAddsHomeworkSuccessfully(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'addHomework');
        $decoded = $this->assertJsonResponse($output, $thrown, 'add homework success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Homework added Successfully', $decoded['msg']);
    }

    public function testAddHomeworkSupportsSchoolRoleBranch(): void
    {
        $capturedData = [];
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtData']['role'] = 'school';
        $options['jwtData']['ID'] = 99;
        $options['CommonModel_callbacks']['data_insert'] = static function (string $table, array $data) use (&$capturedData): int {
            $capturedData = $data;
            return 88;
        };

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'addHomework');
        $decoded = $this->assertJsonResponse($output, $thrown, 'add homework school branch');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(99, $capturedData['created_by']);
    }

    public function testAddHomeworkHandlesInsertFailure(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['CommonModel']['data_insert'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'addHomework');
        $decoded = $this->assertJsonResponse($output, $thrown, 'add homework failure');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(PLEASE_TRY_AGAIN, $decoded['msg']);
    }

    public function testAddHomeworkReturnsJwtFailureAndDatabaseException(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtExceptionMessage'] = 'add jwt failed';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'addHomework');
        $decoded = $this->assertJsonResponse($output, $thrown, 'add homework jwt');
        $this->assertSame('add jwt failed', $decoded['message']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['CommonModel_throws'] = ['data_insert' => 'homework insert failed'];
        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'addHomework');
        $decoded = $this->assertJsonResponse($output, $thrown, 'add homework exception');
        $this->assertSame('homework insert failed', $decoded['message']);
    }

    public function testUpdateHomeworkRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'updateHomework');
        $decoded = $this->assertJsonResponse($output, $thrown, 'update homework invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testUpdateHomeworkValidatesRequiredFields(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['post'] = [];

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'updateHomework');
        $decoded = $this->assertJsonResponse($output, $thrown, 'update homework required');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);
    }

    public function testUpdateHomeworkUpdatesSuccessfully(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['beforeInvoke'] = function (string $tmp): void {
            $dir = $tmp . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'student' . DIRECTORY_SEPARATOR . 'homework';
            if (!is_dir($dir)) {
                mkdir($dir, 0777, true);
            }
            file_put_contents($dir . DIRECTORY_SEPARATOR . 'old-file.pdf', 'old');
        };

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'updateHomework');
        $decoded = $this->assertJsonResponse($output, $thrown, 'update homework success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Homework added Successfully', $decoded['msg']);
    }

    public function testUpdateHomeworkSupportsSameAttachmentBranch(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['post']['file'] = 'old-file.pdf';
        $options['CommonModel']['getimagebyID'] = [['document' => 'old-file.pdf']];

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'updateHomework');
        $decoded = $this->assertJsonResponse($output, $thrown, 'update homework same attachment');

        $this->assertSame('Success', $decoded['Status']);
    }

    public function testUpdateHomeworkSupportsSchoolRoleBranch(): void
    {
        $capturedData = [];
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtData']['role'] = 'school';
        $options['jwtData']['ID'] = 77;
        $options['CommonModel_callbacks']['data_update'] = static function (string $table, array $data, array $condition) use (&$capturedData): bool {
            $capturedData = $data;
            return true;
        };

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'updateHomework');
        $decoded = $this->assertJsonResponse($output, $thrown, 'update homework school branch');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(77, $capturedData['created_by']);
    }

    public function testUpdateHomeworkHandlesUpdateFailure(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['CommonModel']['data_update'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'updateHomework');
        $decoded = $this->assertJsonResponse($output, $thrown, 'update homework failure');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(PLEASE_TRY_AGAIN, $decoded['msg']);
    }

    public function testUpdateHomeworkReturnsJwtFailureAndDatabaseException(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtExceptionMessage'] = 'update jwt failed';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'updateHomework');
        $decoded = $this->assertJsonResponse($output, $thrown, 'update homework jwt');
        $this->assertSame('update jwt failed', $decoded['message']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['CommonModel_throws'] = ['data_update' => 'homework update failed'];
        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'updateHomework');
        $decoded = $this->assertJsonResponse($output, $thrown, 'update homework exception');
        $this->assertSame('homework update failed', $decoded['message']);
    }

    public function testShowHomeworkRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'showHomeWork');
        $decoded = $this->assertJsonResponse($output, $thrown, 'show homework invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testShowHomeworkReturnsDetails(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $this->baseOptions()), 'showHomeWork');
        $decoded = $this->assertJsonResponse($output, $thrown, 'show homework success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(1, $decoded['data']);
    }

    public function testShowHomeworkHandlesNotFound(): void
    {
        $options = $this->baseOptions();
        $options['CommonModel']['fetch_all_table_new'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'showHomeWork');
        $decoded = $this->assertJsonResponse($output, $thrown, 'show homework empty');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(PLEASE_TRY_AGAIN, $decoded['msg']);
    }

    public function testShowHomeworkSupportsMissingId(): void
    {
        $capturedCondition = [];
        $options = $this->baseOptions();
        unset($options['get']['id']);
        $options['CommonModel_callbacks']['fetch_all_table_new'] = static function (string $table, array $condition) use (&$capturedCondition): array {
            $capturedCondition = $condition;
            return [['id' => 91]];
        };

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'showHomeWork');
        $decoded = $this->assertJsonResponse($output, $thrown, 'show homework missing id');

        $this->assertArrayHasKey('id', $capturedCondition);
        $this->assertNull($capturedCondition['id']);
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testShowHomeworkReturnsJwtFailureAndDatabaseException(): void
    {
        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'show jwt failed';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'showHomeWork');
        $decoded = $this->assertJsonResponse($output, $thrown, 'show homework jwt');
        $this->assertSame('show jwt failed', $decoded['message']);

        $options = $this->baseOptions();
        $options['CommonModel_throws'] = ['fetch_all_table_new' => 'show query failed'];
        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'showHomeWork');
        $decoded = $this->assertJsonResponse($output, $thrown, 'show homework exception');
        $this->assertSame('show query failed', $decoded['message']);
    }

    public function testDeleteHomeworkRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'deleteHomework', [15]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'delete homework invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testDeleteHomeworkDeletesRecordSuccessfully(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'DELETE';
        $options['beforeInvoke'] = function (string $tmp): void {
            $dir = $tmp . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'student' . DIRECTORY_SEPARATOR . 'homework';
            if (!is_dir($dir)) {
                mkdir($dir, 0777, true);
            }
            file_put_contents($dir . DIRECTORY_SEPARATOR . 'old-file.pdf', 'old');
        };

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'deleteHomework', [15]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'delete homework success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Homework Deleted Successfully', $decoded['msg']);
    }

    public function testDeleteHomeworkHandlesDeleteFailure(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'DELETE';
        $options['CommonModel']['data_remove'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'deleteHomework', [15]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'delete homework failure');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(PLEASE_TRY_AGAIN, $decoded['msg']);
    }

    public function testDeleteHomeworkSupportsMissingImageBranch(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'DELETE';
        $options['CommonModel']['getimagebyID'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'deleteHomework', [15]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'delete homework no image');

        $this->assertSame('Success', $decoded['Status']);
    }

    public function testDeleteHomeworkSupportsSchoolRoleBranch(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'DELETE';
        $options['jwtData']['role'] = 'school';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'deleteHomework', [15]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'delete homework school branch');

        $this->assertSame('Success', $decoded['Status']);
    }

    public function testDeleteHomeworkReturnsJwtFailureAndDatabaseException(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'DELETE';
        $options['jwtExceptionMessage'] = 'delete jwt failed';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'deleteHomework', [15]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'delete homework jwt');
        $this->assertSame('delete jwt failed', $decoded['message']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'DELETE';
        $options['CommonModel_throws'] = ['data_remove' => 'delete query failed'];
        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'deleteHomework', [15]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'delete homework exception');
        $this->assertSame('delete query failed', $decoded['message']);
    }

    public function testSubmissionDetailsRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'submissionDetails');
        $decoded = $this->assertJsonResponse($output, $thrown, 'submission details invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testSubmissionDetailsReturnsRecords(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $this->baseOptions()), 'submissionDetails');
        $decoded = $this->assertJsonResponse($output, $thrown, 'submission details success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);
    }

    public function testSubmissionDetailsSupportsSchoolRoleBranch(): void
    {
        $options = $this->baseOptions();
        $options['jwtData']['role'] = 'school';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'submissionDetails');
        $decoded = $this->assertJsonResponse($output, $thrown, 'submission details school branch');

        $this->assertSame('Success', $decoded['Status']);
    }

    public function testSubmissionDetailsReturnsEmptyRows(): void
    {
        $options = $this->baseOptions();
        $options['CommonModel']['fetch_all_table_RowCount'] = 0;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'submissionDetails');
        $decoded = $this->assertJsonResponse($output, $thrown, 'submission details empty');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testSubmissionDetailsRejectsInvalidPage(): void
    {
        $options = $this->baseOptions();
        $options['get']['page'] = 99;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'submissionDetails');
        $decoded = $this->assertJsonResponse($output, $thrown, 'submission details invalid page');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg']);
    }

    public function testSubmissionDetailsHandlesFetchFailure(): void
    {
        $options = $this->baseOptions();
        $options['CommonModel']['fetch_all_table_Pagination'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'submissionDetails');
        $decoded = $this->assertJsonResponse($output, $thrown, 'submission details fetch failure');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testSubmissionDetailsReturnsJwtFailureAndDatabaseException(): void
    {
        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'submission jwt failed';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'submissionDetails');
        $decoded = $this->assertJsonResponse($output, $thrown, 'submission details jwt');
        $this->assertSame('submission jwt failed', $decoded['message']);

        $options = $this->baseOptions();
        $options['CommonModel_throws'] = ['fetch_all_table_RowCount' => 'submission query failed'];
        [$output, $thrown] = $this->invokeController($this->makeStudentController(Homework::class, $options), 'submissionDetails');
        $decoded = $this->assertJsonResponse($output, $thrown, 'submission details exception');
        $this->assertSame('submission query failed', $decoded['message']);
    }

    private function uploadOptions(): array
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['beforeInvoke'] = function (string $tmp): void {
            $dir = $tmp . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'student' . DIRECTORY_SEPARATOR . 'homework';
            if (!is_dir($dir)) {
                mkdir($dir, 0777, true);
            }
        };

        return $options;
    }

    private function baseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer student-token'],
            'jwtData' => ['role' => 'student', 'ID' => 21, 'branchID' => 7, 'active_session' => 2025],
            'get' => [
                'page' => 1,
                'per_page' => 2,
                'class_id' => 3,
                'section_id' => 4,
                'subject_id' => 5,
                'id' => 15,
            ],
            'post' => [
                'id' => 15,
                'class_id' => 3,
                'section_id' => 4,
                'sub_id' => 5,
                'description' => 'Complete chapter 2',
                'submission_date' => '2026-06-30',
                'homew_date' => '2026-06-20',
                'file' => 'new-file.pdf',
                'batch_id' => 8,
            ],
            'HomeworkModel' => [
                'getTotalRows' => 4,
                'fetchhomeworklist' => [
                    ['id' => 1, 'title' => 'Math Homework'],
                    ['id' => 2, 'title' => 'Science Homework'],
                ],
            ],
            'CommonModel' => [
                'fetch_all_table_RowCount' => 4,
                'fetch_all_table_Pagination' => [
                    ['id' => 11, 'title' => 'Class Homework 1'],
                    ['id' => 12, 'title' => 'Class Homework 2'],
                ],
                'data_insert' => 55,
                'getimagebyID' => [['document' => 'old-file.pdf']],
                'data_update' => 1,
                'fetch_all_table_new' => [['id' => 15, 'description' => 'Homework detail']],
                'data_remove' => 1,
            ],
            'SuperAdminModel' => [
                'common_insert' => 123,
            ],
        ];
    }
}
