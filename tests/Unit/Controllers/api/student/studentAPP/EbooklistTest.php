<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseStudentAppTest.php';
require_once APPPATH . 'controllers/api/student/studentAPP/Ebooklist.php';

final class EbooklistTest extends StudentAppControllerBase
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeStudentController(Ebooklist::class, $this->baseOptions());

        $this->assertInstanceOf(Ebooklist::class, $controller);
        $this->assertNotNull($controller->StudentModel);
        $this->assertNotNull($controller->CommonModel);
    }

    public function testIndexRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Ebooklist::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'ebook index invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testIndexReturnsPaginatedEbooks(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeStudentController(Ebooklist::class, $this->baseOptions()), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'ebook index success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);
        $this->assertSame(3, $decoded['pagination']['total_pages']);
    }

    public function testIndexReturnsNoDataFound(): void
    {
        $options = $this->baseOptions();
        unset($options['StudentModel_sequence_getstudentEbooklist']);
        $options['StudentModel']['getstudentEbooklist'] = 0;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Ebooklist::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'ebook index empty');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testIndexRejectsInvalidPageNumber(): void
    {
        $options = $this->baseOptions();
        $options['get']['page'] = 9;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Ebooklist::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'ebook index invalid page');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg']);
    }

    public function testIndexRejectsUnauthorizedRole(): void
    {
        $options = $this->baseOptions();
        $options['jwtData']['role'] = 'teacher';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Ebooklist::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'ebook index unauthorized');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('Try To unauthorized Access', $decoded['msg']);
    }

    public function testIndexReturnsJwtAndDatabaseExceptions(): void
    {
        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'ebook token failed';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Ebooklist::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'ebook index jwt');
        $this->assertSame('ebook token failed', $decoded['message']);

        $options = $this->baseOptions();
        $options['StudentModel_throws'] = ['getstudentEbooklist' => 'ebook query failed'];
        [$output, $thrown] = $this->invokeController($this->makeStudentController(Ebooklist::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'ebook index exception');
        $this->assertSame('ebook query failed', $decoded['message']);
    }

    public function testIndexReturnsNoDataWhenPagedFetchIsEmpty(): void
    {
        $options = $this->baseOptions();
        $options['StudentModel_sequence_getstudentEbooklist'] = [25, false];

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Ebooklist::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'ebook index paged empty');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testGetNotebookListRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Ebooklist::class, $options), 'getNotebookList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'notebook invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testGetNotebookListReturnsPaginatedData(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeStudentController(Ebooklist::class, $this->baseOptions()), 'getNotebookList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'notebook success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);
        $this->assertSame(2, $decoded['pagination']['total_pages']);
    }

    public function testGetNotebookListReturnsNoDataFound(): void
    {
        $options = $this->baseOptions();
        unset($options['StudentModel_sequence_getNoteBookListRows'], $options['StudentModel_sequence_getNotebookList']);
        $options['StudentModel']['getNoteBookListRows'] = 0;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Ebooklist::class, $options), 'getNotebookList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'notebook empty');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testGetNotebookListRejectsInvalidPageAndUnauthorizedRole(): void
    {
        $options = $this->baseOptions();
        $options['get']['page'] = 7;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Ebooklist::class, $options), 'getNotebookList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'notebook invalid page');
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg']);

        $options = $this->baseOptions();
        $options['jwtData']['role'] = 'admin';
        [$output, $thrown] = $this->invokeController($this->makeStudentController(Ebooklist::class, $options), 'getNotebookList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'notebook unauthorized');
        $this->assertSame(TRY_TO_UNAUTHORIZED_ACCESS, $decoded['msg']);
    }

    public function testGetNotebookListReturnsJwtAndDatabaseExceptions(): void
    {
        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'notebook token failed';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Ebooklist::class, $options), 'getNotebookList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'notebook jwt');
        $this->assertSame('notebook token failed', $decoded['message']);

        $options = $this->baseOptions();
        $options['StudentModel_throws'] = ['getNoteBookListRows' => 'notebook query failed'];
        [$output, $thrown] = $this->invokeController($this->makeStudentController(Ebooklist::class, $options), 'getNotebookList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'notebook exception');
        $this->assertSame('notebook query failed', $decoded['message']);
    }

    public function testGetNotebookListReturnsNoDataWhenPagedFetchIsEmpty(): void
    {
        $options = $this->baseOptions();
        $options['StudentModel_sequence_getNoteBookListRows'] = [12];
        $options['StudentModel_sequence_getNotebookList'] = [false];

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Ebooklist::class, $options), 'getNotebookList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'notebook paged empty');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    private function baseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer student-token'],
            'jwtData' => ['role' => 'student', 'ID' => 21, 'branchID' => 7, 'active_session' => 2025],
            'get' => ['page' => 1, 'per_page' => 10],
            'StudentModel_sequence_getstudentEbooklist' => [
                25,
                [
                    ['id' => 1, 'title' => 'Physics Ebook'],
                    ['id' => 2, 'title' => 'Chemistry Ebook'],
                ],
            ],
            'StudentModel_sequence_getNoteBookListRows' => [
                12,
            ],
            'StudentModel_sequence_getNotebookList' => [
                [
                    ['id' => 11, 'title' => 'Biology Notes'],
                    ['id' => 12, 'title' => 'Math Notes'],
                ],
            ],
        ];
    }
}
