<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseStudentAppTest.php';
require_once APPPATH . 'controllers/api/student/studentAPP/Syllabus.php';

final class SyllabusTest extends StudentAppControllerBase
{
    public function testConstructorLoadsAcademyModel(): void
    {
        $controller = $this->makeStudentController(Syllabus::class, $this->baseOptions());

        $this->assertInstanceOf(Syllabus::class, $controller);
        $this->assertNotNull($controller->AcademyModel);
    }

    public function testIndexRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Syllabus::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'syllabus invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testIndexReturnsSyllabusList(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeStudentController(Syllabus::class, $this->baseOptions()), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'syllabus success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);
        $this->assertSame('Mathematics', $decoded['data'][0]['subject']);
    }

    public function testIndexReturnsNoSyllabusAssignedForEmptyDataset(): void
    {
        $options = $this->baseOptions();
        $options['AcademyModel']['getsyllabusTable'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Syllabus::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'syllabus empty');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
        $this->assertSame('No Syllabus Assigned', $decoded['msg']);
    }

    public function testIndexRejectsUnauthorizedRole(): void
    {
        $options = $this->baseOptions();
        $options['jwtData']['role'] = 'admin';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Syllabus::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'syllabus unauthorized');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
        $this->assertSame('Unauthorized Access', $decoded['msg']);
    }

    public function testIndexSupportsMissingClassIdParameter(): void
    {
        $capturedClassId = 'initial';
        $options = $this->baseOptions();
        unset($options['get']['class_id']);
        $options['AcademyModel_callbacks']['getsyllabusTable'] = static function ($classId, $offset, $limit) use (&$capturedClassId): array {
            $capturedClassId = $classId;
            return [['id' => 5, 'subject' => 'Science']];
        };

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Syllabus::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'syllabus missing class id');

        $this->assertNull($capturedClassId);
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testIndexReturnsJwtAndDatabaseExceptions(): void
    {
        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'student token failed';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Syllabus::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'syllabus jwt');
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('student token failed', $decoded['msg']);

        $options = $this->baseOptions();
        $options['AcademyModel_throws'] = ['getsyllabusTable' => 'syllabus query failed'];
        [$output, $thrown] = $this->invokeController($this->makeStudentController(Syllabus::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'syllabus exception');
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('syllabus query failed', $decoded['msg']);
    }

    private function baseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer student-token'],
            'jwtData' => ['role' => 'student', 'ID' => 21, 'branchID' => 7, 'active_session' => 2025],
            'get' => ['class_id' => 3],
            'AcademyModel' => [
                'getsyllabusTable' => [
                    ['id' => 1, 'subject' => 'Mathematics'],
                    ['id' => 2, 'subject' => 'English'],
                ],
            ],
        ];
    }
}
