<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseStudentAppTest.php';
require_once APPPATH . 'controllers/api/student/studentAPP/LibraryDetails.php';

final class LibraryDetailsTest extends StudentAppControllerBase
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeStudentController(LibraryDetails::class, $this->baseOptions());

        $this->assertInstanceOf(LibraryDetails::class, $controller);
        $this->assertNotNull($controller->StudentModel);
        $this->assertNotNull($controller->LibraryModel);
    }

    public function testIndexRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(LibraryDetails::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'library invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testIndexReturnsIssuedBookListWithFineCalculations(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeStudentController(LibraryDetails::class, $this->baseOptions()), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'library success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Issued book list', $decoded['msg']);
        $this->assertGreaterThan(0, $decoded['data'][0]['day_late']);
        $this->assertGreaterThan(0, $decoded['data'][0]['totalfine']);
        $this->assertSame('0', $decoded['data'][1]['day_late']);
    }

    public function testIndexReturnsNoBooksAssignedForEmptyDataset(): void
    {
        $options = $this->baseOptions();
        $options['LibraryModel']['issuedbooklist'] = false;

        [$output, $thrown] = $this->invokeController($this->makeStudentController(LibraryDetails::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'library empty');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
        $this->assertSame('No Books Assigned', $decoded['msg']);
    }

    public function testIndexRejectsUnauthorizedRole(): void
    {
        $options = $this->baseOptions();
        $options['jwtData']['role'] = 'teacher';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(LibraryDetails::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'library unauthorized');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('Try To unauthorized Access', $decoded['msg']);
    }

    public function testIndexSupportsMissingStudentIdAndBranchIdValues(): void
    {
        $capturedArgs = [];
        $options = $this->baseOptions();
        $options['jwtData']['ID'] = null;
        $options['jwtData']['branchID'] = null;
        $options['LibraryModel_callbacks']['issuedbooklist'] = static function ($studentID, $branchID) use (&$capturedArgs): array {
            $capturedArgs = [$studentID, $branchID];
            return [['return_date' => date('Y-m-d', strtotime('+1 day')), 'fine_amount' => '5']];
        };

        [$output, $thrown] = $this->invokeController($this->makeStudentController(LibraryDetails::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'library missing ids');

        $this->assertSame([null, null], $capturedArgs);
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testIndexReturnsJwtAndDatabaseExceptions(): void
    {
        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'library token failed';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(LibraryDetails::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'library jwt');
        $this->assertSame('library token failed', $decoded['message']);

        $options = $this->baseOptions();
        $options['LibraryModel_throws'] = ['issuedbooklist' => 'library query failed'];
        [$output, $thrown] = $this->invokeController($this->makeStudentController(LibraryDetails::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'library exception');
        $this->assertSame('library query failed', $decoded['message']);
    }

    private function baseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer student-token'],
            'jwtData' => ['role' => 'student', 'ID' => 21, 'branchID' => 7, 'active_session' => 2025],
            'LibraryModel' => [
                'issuedbooklist' => [
                    [
                        'return_date' => date('Y-m-d', strtotime('-3 days')),
                        'fine_amount' => '2.5',
                    ],
                    [
                        'return_date' => date('Y-m-d', strtotime('+2 days')),
                        'fine_amount' => '3',
                    ],
                ],
            ],
        ];
    }
}
