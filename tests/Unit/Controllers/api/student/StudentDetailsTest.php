<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseStudentControllerTest.php';
require_once APPPATH . 'controllers/api/student/StudentDetails.php';

final class StudentDetailsTest extends ApiStudentControllerBase
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeStudentController(StudentDetails::class, $this->baseOptions());

        $this->assertInstanceOf(StudentDetails::class, $controller);
        $this->assertNotNull($controller->StudentModel);
        $this->assertNotNull($controller->CommonModel);
    }

    public function testSubjectListRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'subjectlist');
        $decoded = $this->assertJsonResponse($output, $thrown, 'subjectlist invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testSubjectListReturnsSubjectsSuccessfully(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'subjectlist');
        $decoded = $this->assertJsonResponse($output, $thrown, 'subjectlist success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);
        $this->assertSame('Mathematics', $decoded['data'][0]['subject_name']);
    }

    public function testSubjectListReturnsEmptyDataset(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['StudentModel']['studentsubjectlist'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'subjectlist');
        $decoded = $this->assertJsonResponse($output, $thrown, 'subjectlist empty');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('sorry please try again', $decoded['msg']);
    }

    public function testSubjectListSupportsMissingStudentOrBranchId(): void
    {
        $capturedArgs = [];
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtData']['ID'] = null;
        $options['jwtData']['branchID'] = null;
        $options['StudentModel_callbacks']['studentsubjectlist'] = static function ($branchID, $studentID) use (&$capturedArgs): array {
            $capturedArgs = [$branchID, $studentID];
            return [['subject_name' => 'Science']];
        };

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'subjectlist');
        $decoded = $this->assertJsonResponse($output, $thrown, 'subjectlist missing ids');

        $this->assertSame([null, null], $capturedArgs);
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testSubjectListReturnsJwtAndDatabaseExceptions(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtExceptionMessage'] = 'subject jwt failed';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'subjectlist');
        $decoded = $this->assertJsonResponse($output, $thrown, 'subjectlist jwt');
        $this->assertSame('subject jwt failed', $decoded['message']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['StudentModel_throws'] = ['studentsubjectlist' => 'subject query failed'];
        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'subjectlist');
        $decoded = $this->assertJsonResponse($output, $thrown, 'subjectlist exception');
        $this->assertSame('subject query failed', $decoded['message']);
    }

    public function testStudentLoginCredentialListRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'studentLoginCredentialList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'credential list invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testStudentLoginCredentialListReturnsCredentials(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $this->baseOptions()), 'studentLoginCredentialList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'credential list success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);
        $this->assertSame(1, $decoded['pagination']['current_page']);
    }

    public function testStudentLoginCredentialListReturnsEmptyDataset(): void
    {
        $options = $this->baseOptions();
        $options['StudentModel']['getstudentTotalRowsLoginCredentialList'] = 0;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'studentLoginCredentialList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'credential list empty');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testStudentLoginCredentialListRejectsInvalidPage(): void
    {
        $options = $this->baseOptions();
        $options['get']['page'] = 9;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'studentLoginCredentialList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'credential list invalid page');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg']);
    }

    public function testStudentLoginCredentialListHandlesFetchFailureAndSchoolRole(): void
    {
        $options = $this->baseOptions();
        $options['jwtData']['role'] = 'school';
        $options['StudentModel']['fetchstudentCredentialtable'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'studentLoginCredentialList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'credential list fetch failure');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testStudentLoginCredentialListReturnsJwtAndDatabaseExceptions(): void
    {
        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'credential jwt failed';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'studentLoginCredentialList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'credential list jwt');
        $this->assertSame(INVALID_TOKEN, $decoded['message']);

        $options = $this->baseOptions();
        $options['StudentModel_throws'] = ['getstudentTotalRowsLoginCredentialList' => 'credential query failed'];
        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'studentLoginCredentialList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'credential list exception');
        $this->assertSame(INVALID_TOKEN, $decoded['message']);
    }

    public function testEditStudentLoginCredentialRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'editStudentLogInCredential');
        $decoded = $this->assertJsonResponse($output, $thrown, 'edit credential invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testEditStudentLoginCredentialValidatesMissingUsername(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['new_passwod' => 'secret123', 'edit_id' => 10], JSON_THROW_ON_ERROR);
        $options['post'] = [];

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'editStudentLogInCredential');
        $decoded = $this->assertJsonResponse($output, $thrown, 'edit credential required');

        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);
    }

    public function testEditStudentLoginCredentialUpdatesSuccessfully(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['username' => 'student-user', 'new_passwod' => 'secret123', 'edit_id' => 10], JSON_THROW_ON_ERROR);

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'editStudentLogInCredential');
        $decoded = $this->assertJsonResponse($output, $thrown, 'edit credential success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Details Updated Successfully!', $decoded['msg']);
    }

    public function testEditStudentLoginCredentialSupportsPostFallbackAndSchoolRole(): void
    {
        $capturedWhere = [];
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = '{bad-json';
        $options['post'] = ['username' => 'fallback-user', 'new_passwod' => 'secret123', 'edit_id' => 10];
        $options['jwtData']['role'] = 'school';
        $options['CommonModel_callbacks']['data_update'] = static function (string $table, array $data, array $where) use (&$capturedWhere): int {
            $capturedWhere = $where;
            return 10;
        };

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'editStudentLogInCredential');
        $decoded = $this->assertJsonResponse($output, $thrown, 'edit credential post fallback');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(['id' => 10], $capturedWhere);
    }

    public function testEditStudentLoginCredentialRejectsDuplicateUsername(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['username' => 'duplicate-user', 'new_passwod' => 'secret123', 'edit_id' => 10], JSON_THROW_ON_ERROR);
        $options['CommonModel']['fetch_all_table_RowCount'] = 1;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'editStudentLogInCredential');
        $decoded = $this->assertJsonResponse($output, $thrown, 'edit credential duplicate');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('Username Already Exists! Try Another one!', $decoded['msg']);
    }

    public function testEditStudentLoginCredentialHandlesUpdateFailureAndJwtException(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['username' => 'student-user', 'new_passwod' => 'secret123', 'edit_id' => 10], JSON_THROW_ON_ERROR);
        $options['CommonModel']['data_update'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'editStudentLogInCredential');
        $decoded = $this->assertJsonResponse($output, $thrown, 'edit credential failure');
        $this->assertSame(PLEASE_TRY_AGAIN, $decoded['msg']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['username' => 'student-user', 'new_passwod' => 'secret123', 'edit_id' => 10], JSON_THROW_ON_ERROR);
        $options['jwtExceptionMessage'] = 'edit credential jwt failed';
        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'editStudentLogInCredential');
        $decoded = $this->assertJsonResponse($output, $thrown, 'edit credential jwt');
        $this->assertSame('edit credential jwt failed', $decoded['message']);
    }

    public function testAddStudentCategoryRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'addstudentCategory');
        $decoded = $this->assertJsonResponse($output, $thrown, 'add category invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testAddStudentCategoryValidatesMissingTitle(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['post'] = [];

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'addstudentCategory');
        $decoded = $this->assertJsonResponse($output, $thrown, 'add category required');

        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);
    }

    public function testAddStudentCategoryAddsSuccessfully(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['post'] = ['title' => 'Scholarship'];

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'addstudentCategory');
        $decoded = $this->assertJsonResponse($output, $thrown, 'add category success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('category added Successfully', $decoded['msg']);
    }

    public function testAddStudentCategorySupportsSchoolRoleBranch(): void
    {
        $capturedPayload = [];
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['post'] = ['title' => 'Merit'];
        $options['jwtData']['role'] = 'school';
        $options['jwtData']['ID'] = 99;
        $options['CommonModel_callbacks']['data_insert'] = static function (string $table, array $payload) use (&$capturedPayload): int {
            $capturedPayload = $payload;
            return 15;
        };

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'addstudentCategory');
        $decoded = $this->assertJsonResponse($output, $thrown, 'add category school');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(99, $capturedPayload['fk_branchID']);
    }

    public function testAddStudentCategoryHandlesInsertFailureAndException(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['post'] = ['title' => 'Scholarship'];
        $options['CommonModel']['data_insert'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'addstudentCategory');
        $decoded = $this->assertJsonResponse($output, $thrown, 'add category failure');
        $this->assertSame(PLEASE_TRY_AGAIN, $decoded['msg']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['post'] = ['title' => 'Scholarship'];
        $options['CommonModel_throws'] = ['data_insert' => 'category insert failed'];
        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'addstudentCategory');
        $decoded = $this->assertJsonResponse($output, $thrown, 'add category exception');
        $this->assertSame('category insert failed', $decoded['message']);
    }

    public function testEditStudentCategoryRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'editstudentCategory');
        $decoded = $this->assertJsonResponse($output, $thrown, 'edit category invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testEditStudentCategoryValidatesMissingTitle(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['post'] = [];

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'editstudentCategory');
        $decoded = $this->assertJsonResponse($output, $thrown, 'edit category required');

        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);
    }

    public function testEditStudentCategoryUpdatesSuccessfully(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['post'] = ['id' => 7, 'title' => 'Updated Category'];

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'editstudentCategory');
        $decoded = $this->assertJsonResponse($output, $thrown, 'edit category success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Category updated Successfully', $decoded['msg']);
    }

    public function testEditStudentCategorySupportsSchoolRoleBranch(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['post'] = ['id' => 7, 'title' => 'Updated Category'];
        $options['jwtData']['role'] = 'school';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'editstudentCategory');
        $decoded = $this->assertJsonResponse($output, $thrown, 'edit category school');

        $this->assertSame('Success', $decoded['Status']);
    }

    public function testEditStudentCategoryHandlesUpdateFailureAndException(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['post'] = ['id' => 7, 'title' => 'Updated Category'];
        $options['CommonModel']['data_update'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'editstudentCategory');
        $decoded = $this->assertJsonResponse($output, $thrown, 'edit category failure');
        $this->assertSame(PLEASE_TRY_AGAIN, $decoded['msg']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['post'] = ['id' => 7, 'title' => 'Updated Category'];
        $options['CommonModel_throws'] = ['data_update' => 'category update failed'];
        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'editstudentCategory');
        $decoded = $this->assertJsonResponse($output, $thrown, 'edit category exception');
        $this->assertSame('category update failed', $decoded['message']);
    }

    public function testGetStudentCategoryDataRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'getstudentCategoryData');
        $decoded = $this->assertJsonResponse($output, $thrown, 'get category invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testGetStudentCategoryDataReturnsRawCategoryData(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $this->baseOptions()), 'getstudentCategoryData');
        $decoded = $this->assertJsonResponse($output, $thrown, 'get category success');

        $this->assertCount(1, $decoded);
        $this->assertSame('Scholarship', $decoded[0]['category']);
    }

    public function testGetStudentCategoryDataSupportsSchoolRoleBranch(): void
    {
        $options = $this->baseOptions();
        $options['jwtData']['role'] = 'school';
        $options['jwtData']['ID'] = 88;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'getstudentCategoryData');
        $decoded = $this->assertJsonResponse($output, $thrown, 'get category school');

        $this->assertCount(1, $decoded);
        $this->assertSame('Scholarship', $decoded[0]['category']);
    }

    public function testGetStudentCategoryDataHandlesNotFoundAndMissingId(): void
    {
        $options = $this->baseOptions();
        $options['CommonModel']['showalldata'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'getstudentCategoryData');
        $decoded = $this->assertJsonResponse($output, $thrown, 'get category empty');
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('No data found', $decoded['msg']);

        $capturedId = 'x';
        $options = $this->baseOptions();
        unset($options['get']['id']);
        $options['CommonModel_callbacks']['showalldata'] = static function (string $table, $id, int $branchID) use (&$capturedId): array {
            $capturedId = $id;
            return [['id' => 8, 'category' => 'General']];
        };
        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'getstudentCategoryData');
        $decoded = $this->assertJsonResponse($output, $thrown, 'get category missing id');
        $this->assertNull($capturedId);
        $this->assertCount(1, $decoded);
    }

    public function testGetStudentCategoryDataReturnsJwtAndDatabaseExceptions(): void
    {
        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'category jwt failed';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'getstudentCategoryData');
        $decoded = $this->assertJsonResponse($output, $thrown, 'get category jwt');
        $this->assertSame('category jwt failed', $decoded['message']);

        $options = $this->baseOptions();
        $options['CommonModel_throws'] = ['showalldata' => 'category query failed'];
        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'getstudentCategoryData');
        $decoded = $this->assertJsonResponse($output, $thrown, 'get category exception');
        $this->assertSame('category query failed', $decoded['message']);
    }

    public function testDeleteStudentCategoryRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'deletestudentCategory', [7]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'delete category invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testDeleteStudentCategoryDeletesSuccessfully(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'DELETE';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'deletestudentCategory', [7]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'delete category success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Data deleted Successfully', $decoded['msg']);
    }

    public function testDeleteStudentCategoryHandlesFailureAndSchoolRole(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'DELETE';
        $options['jwtData']['role'] = 'school';
        $options['CommonModel']['data_remove'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'deletestudentCategory', [7]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'delete category failure');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('sorry please try again', $decoded['msg']);
    }

    public function testDeleteStudentCategoryReturnsJwtAndDatabaseExceptions(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'DELETE';
        $options['jwtExceptionMessage'] = 'delete category jwt failed';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'deletestudentCategory', [7]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'delete category jwt');
        $this->assertSame('delete category jwt failed', $decoded['message']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'DELETE';
        $options['CommonModel_throws'] = ['data_remove' => 'delete category failed'];
        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'deletestudentCategory', [7]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'delete category exception');
        $this->assertSame('delete category failed', $decoded['message']);
    }

    public function testStudentCategoryTableRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'studentCategoryTable');
        $decoded = $this->assertJsonResponse($output, $thrown, 'category table invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testStudentCategoryTableReturnsTableData(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $this->baseOptions()), 'studentCategoryTable');
        $decoded = $this->assertJsonResponse($output, $thrown, 'category table success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);
    }

    public function testStudentCategoryTableReturnsEmptyAndInvalidPage(): void
    {
        $options = $this->baseOptions();
        $options['CommonModel']['getTotalRows'] = 0;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'studentCategoryTable');
        $decoded = $this->assertJsonResponse($output, $thrown, 'category table empty');
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);

        $options = $this->baseOptions();
        $options['get']['page'] = 0;
        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'studentCategoryTable');
        $decoded = $this->assertJsonResponse($output, $thrown, 'category table invalid page');
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg']);
    }

    public function testStudentCategoryTableHandlesFetchFailureAndSchoolRole(): void
    {
        $options = $this->baseOptions();
        $options['jwtData']['role'] = 'school';
        $options['CommonModel']['fetchfrontofficetable'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'studentCategoryTable');
        $decoded = $this->assertJsonResponse($output, $thrown, 'category table failure');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testStudentCategoryTableReturnsJwtAndDatabaseExceptions(): void
    {
        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'category table jwt failed';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'studentCategoryTable');
        $decoded = $this->assertJsonResponse($output, $thrown, 'category table jwt');
        $this->assertSame(INVALID_TOKEN, $decoded['message']);

        $options = $this->baseOptions();
        $options['CommonModel_throws'] = ['getTotalRows' => 'category table failed'];
        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'studentCategoryTable');
        $decoded = $this->assertJsonResponse($output, $thrown, 'category table exception');
        $this->assertSame(INVALID_TOKEN, $decoded['message']);
    }

    public function testGetStudentDetailsByIdRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'getstudentDetailsById');
        $decoded = $this->assertJsonResponse($output, $thrown, 'student details invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testGetStudentDetailsByIdReturnsDetails(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $this->baseOptions()), 'getstudentDetailsById');
        $decoded = $this->assertJsonResponse($output, $thrown, 'student details success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(1, $decoded['data']);
    }

    public function testGetStudentDetailsByIdHandlesMissingOrUnknownStudent(): void
    {
        $capturedStudentId = 'x';
        $options = $this->baseOptions();
        unset($options['get']['student_id']);
        $options['StudentModel_callbacks']['studentDetails'] = static function ($studentID) use (&$capturedStudentId): array {
            $capturedStudentId = $studentID;
            return [['id' => 21, 'name' => 'John']];
        };

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'getstudentDetailsById');
        $decoded = $this->assertJsonResponse($output, $thrown, 'student details missing id');
        $this->assertNull($capturedStudentId);
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->baseOptions();
        $options['StudentModel']['studentDetails'] = false;
        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'getstudentDetailsById');
        $decoded = $this->assertJsonResponse($output, $thrown, 'student details not found');
        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
    }

    public function testGetStudentDetailsByIdSupportsSchoolRoleAndJwtException(): void
    {
        $options = $this->baseOptions();
        $options['jwtData']['role'] = 'school';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'getstudentDetailsById');
        $decoded = $this->assertJsonResponse($output, $thrown, 'student details school role');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'student details jwt failed';
        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'getstudentDetailsById');
        $decoded = $this->assertJsonResponse($output, $thrown, 'student details jwt');
        $this->assertSame(INVALID_TOKEN, $decoded['message']);
    }

    public function testGetStudentDetailsByIdReturnsDatabaseException(): void
    {
        $options = $this->baseOptions();
        $options['StudentModel_throws'] = ['studentDetails' => 'student detail query failed'];

        [$output, $thrown] = $this->invokeController($this->makeStudentController(StudentDetails::class, $options), 'getstudentDetailsById');
        $decoded = $this->assertJsonResponse($output, $thrown, 'student details exception');

        $this->assertSame(INVALID_TOKEN, $decoded['message']);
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
                'keyword' => 'john',
                'id' => 7,
                'student_id' => 21,
            ],
            'post' => [
                'title' => 'Scholarship',
                'id' => 7,
            ],
            'StudentModel' => [
                'studentsubjectlist' => [
                    ['subject_name' => 'Mathematics'],
                    ['subject_name' => 'Science'],
                ],
                'getstudentTotalRowsLoginCredentialList' => 4,
                'fetchstudentCredentialtable' => [
                    ['id' => 1, 'username' => 'john1'],
                    ['id' => 2, 'username' => 'john2'],
                ],
                'studentDetails' => [
                    ['id' => 21, 'name' => 'John Doe'],
                ],
            ],
            'CommonModel' => [
                'fetch_all_table_RowCount' => 0,
                'data_update' => 10,
                'data_insert' => 15,
                'showalldata' => [
                    ['id' => 7, 'category' => 'Scholarship'],
                ],
                'data_remove' => 1,
                'getTotalRows' => 4,
                'fetchfrontofficetable' => [
                    ['id' => 7, 'category' => 'Scholarship'],
                    ['id' => 8, 'category' => 'General'],
                ],
            ],
        ];
    }
}
