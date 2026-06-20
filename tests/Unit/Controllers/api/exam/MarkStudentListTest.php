<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseMarkControllerTest.php';
require_once APPPATH . 'controllers/api/exam/Mark.php';

final class MarkStudentListTest extends BaseMarkControllerTest
{
    public static function invalidMethodProvider(): array
    {
        return [
            ['getstudentMarklist', 'POST'],
            ['getstudentMarklistNew', 'POST'],
            ['getstudentMarklistBulk', 'POST'],
        ];
    }

    /**
     * @dataProvider invalidMethodProvider
     */
    public function testInvalidRequestMethodsReturnBadRequest(string $method, string $requestMethod): void
    {
        [$decoded, , $status] = $this->invokeMark($method, [
            'server' => ['REQUEST_METHOD' => $requestMethod],
        ]);

        $this->assertSame(200, $status);
        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeMarkController();

        $this->assertInstanceOf(Mark::class, $controller);
        $this->assertNotNull($controller->ExamModel);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->AttendaceModel);
        $this->assertNotNull($controller->AcademyModel);
    }

    public function testGetstudentMarklistReturnsSuccessWithPaginationAndPercentages(): void
    {
        [$decoded, , $status] = $this->invokeMark('getstudentMarklist', [
            'jwtData' => ['role' => 'employee', 'ID' => 12, 'branchID' => 18, 'active_session' => 2025],
            'get' => [
                'page' => 1,
                'per_page' => 2,
                'class_id' => 11,
                'section_id' => 3,
                'exam_id' => 201,
                'session_id' => 2025,
            ],
            'AttendaceModel' => [
                'getTotalRowsofstudent' => 4,
            ],
            'ExamModel_callbacks' => [
                'getstudent' => static function ($sectionId, $classId, $branchID, $sessionId) {
                    \PHPUnit\Framework\Assert::assertSame(18, $branchID);
                    \PHPUnit\Framework\Assert::assertSame(2025, $sessionId);

                    return [
                        ['id' => 101],
                        ['id' => 102],
                    ];
                },
                'searchstudentmarks' => static function ($branchID, $offset, $perPage, $examId, $studentIds, $totalMarks) {
                    \PHPUnit\Framework\Assert::assertSame(18, $branchID);
                    \PHPUnit\Framework\Assert::assertSame(0, $offset);
                    \PHPUnit\Framework\Assert::assertSame(2, $perPage);
                    \PHPUnit\Framework\Assert::assertSame(201, $examId);
                    \PHPUnit\Framework\Assert::assertSame([101, 102], $studentIds);
                    \PHPUnit\Framework\Assert::assertSame(500, $totalMarks);

                    return [
                        ['id' => 101, 'name' => 'Alice', 'total_marks' => 400],
                        ['id' => 102, 'name' => 'Bob', 'total_marks' => 'absent'],
                    ];
                },
            ],
            'ExamModel' => [
                'gettotalmarkNew' => 500,
                'getclass' => 'Class 11',
                'getsection' => 'Section A',
            ],
        ]);

        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('80.00', $decoded['data'][0]['percentage']);
        $this->assertSame('N/A', $decoded['data'][1]['percentage']);
        $this->assertSame(500, $decoded['data'][0]['fullmarks']);
        $this->assertSame('Class 11', $decoded['data'][0]['class']);
        $this->assertSame('Section A', $decoded['data'][0]['section']);
        $this->assertSame(2, $decoded['pagination']['total_pages']);
    }

    public function testGetstudentMarklistHandlesNoRowsInvalidPageAndExceptions(): void
    {
        [$decoded] = $this->invokeMark('getstudentMarklist', [
            'get' => ['page' => 1, 'per_page' => 10, 'class_id' => 11, 'section_id' => 3, 'exam_id' => 201, 'session_id' => 2025],
            'AttendaceModel' => ['getTotalRowsofstudent' => 0],
            'ExamModel' => [
                'getstudent' => false,
                'gettotalmarkNew' => 500,
                'getclass' => 'Class 11',
                'getsection' => 'Section A',
            ],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);

        [$decoded] = $this->invokeMark('getstudentMarklist', [
            'get' => ['page' => 5, 'per_page' => 2, 'class_id' => 11, 'section_id' => 3, 'exam_id' => 201, 'session_id' => 2025],
            'AttendaceModel' => ['getTotalRowsofstudent' => 4],
            'ExamModel' => [
                'getstudent' => [['id' => 101]],
                'gettotalmarkNew' => 500,
                'getclass' => 'Class 11',
                'getsection' => 'Section A',
            ],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg']);

        [$decoded, , $status] = $this->invokeMark('getstudentMarklist', [
            'jwtExceptionMessage' => 'jwt failed',
        ]);
        $this->assertSame(401, $status);
        $this->assertFalse($decoded['status']);
        $this->assertSame(INVALID_TOKEN, $decoded['message']);

        [$decoded, , $status] = $this->invokeMark('getstudentMarklist', [
            'AttendaceModel_throws' => ['getTotalRowsofstudent' => 'db failed'],
        ]);
        $this->assertSame(401, $status);
        $this->assertFalse($decoded['status']);
        $this->assertSame(INVALID_TOKEN, $decoded['message']);
    }

    public function testGetstudentMarklistNewReturnsSuccessWithRemarksAndStatuses(): void
    {
        [$decoded, , $status] = $this->invokeMark('getstudentMarklistNew', [
            'jwtData' => ['role' => 'employee', 'ID' => 12, 'branchID' => 18, 'active_session' => 2025],
            'get' => [
                'page' => 1,
                'per_page' => 2,
                'class_id' => 11,
                'section_id' => 3,
                'session_id' => 2025,
                'exam_id' => 201,
            ],
            'AttendaceModel' => ['getTotalRowsofstudent' => 2],
            'ExamModel_sequence_getMarksStatusByExamStudent' => ['Generated', 'Pending'],
            'ExamModel' => [
                'getstudent' => [
                    ['id' => 101],
                    ['id' => 102],
                ],
                'gettotalmarkFinal' => 500,
                'getclass' => 'Class 11',
                'getsection' => 'Section A',
                'searchstudentmarksNepal' => [
                    ['id' => 101, 'name' => 'Alice', 'total_marks' => 450],
                    ['id' => 102, 'name' => 'Bob', 'total_marks' => null],
                ],
            ],
            'CommonModel_sequence_getdatabyID' => [
                [['exam_remarks' => 'Excellent progress']],
                false,
            ],
        ]);

        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('90.00', $decoded['data'][0]['percentage']);
        $this->assertSame('Report Generated', $decoded['data'][0]['report']);
        $this->assertSame('Excellent progress', $decoded['data'][0]['remarks']);
        $this->assertSame([], $decoded['data'][1]['others']);
        $this->assertSame('---', $decoded['data'][1]['percentage']);
        $this->assertSame('Pending', $decoded['data'][1]['marksStatus']);
    }

    public function testGetstudentMarklistNewHandlesNoRowsInvalidPageAndException(): void
    {
        [$decoded] = $this->invokeMark('getstudentMarklistNew', [
            'AttendaceModel' => ['getTotalRowsofstudent' => 0],
            'ExamModel' => [
                'getstudent' => [['id' => 101]],
                'gettotalmarkFinal' => 500,
                'getclass' => 'Class 11',
                'getsection' => 'Section A',
            ],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);

        [$decoded] = $this->invokeMark('getstudentMarklistNew', [
            'get' => ['page' => 3, 'per_page' => 1, 'class_id' => 11, 'section_id' => 3, 'session_id' => 2025, 'exam_id' => 201],
            'AttendaceModel' => ['getTotalRowsofstudent' => 2],
            'ExamModel' => [
                'getstudent' => [['id' => 101]],
                'gettotalmarkFinal' => 500,
                'getclass' => 'Class 11',
                'getsection' => 'Section A',
            ],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg']);

        [$decoded, , $status] = $this->invokeMark('getstudentMarklistNew', [
            'ExamModel_throws' => ['getstudent' => 'list new failed'],
        ]);
        $this->assertSame(401, $status);
        $this->assertFalse($decoded['status']);
        $this->assertSame(INVALID_TOKEN, $decoded['message']);
    }

    public function testGetstudentMarklistBulkReturnsSuccessAndHandlesEmptyResults(): void
    {
        [$decoded, , $status] = $this->invokeMark('getstudentMarklistBulk', [
            'jwtData' => ['role' => 'employee', 'ID' => 12, 'branchID' => 18, 'active_session' => 2025],
            'ExamModel_sequence_getMarksStatusByExamStudent' => ['Generated', 'Pending'],
            'ExamModel' => [
                'getstudent' => [['id' => 101], ['id' => 102]],
                'gettotalmarkFinal' => 500,
                'getclass' => 'Class 11',
                'getsection' => 'Section A',
                'getstudentMarklistBulk' => [
                    ['id' => 101, 'name' => 'Alice', 'total_marks' => 300],
                    ['id' => 102, 'name' => 'Bob', 'total_marks' => 'absent'],
                ],
            ],
            'CommonModel_sequence_getdatabyID' => [
                [['exam_remarks' => 'Promoted']],
                false,
            ],
        ]);

        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('60.00', $decoded['data'][0]['percentage']);
        $this->assertSame('Report Not Generated', $decoded['data'][1]['report']);
        $this->assertSame('Generated', $decoded['data'][0]['marksStatus']);

        [$decoded] = $this->invokeMark('getstudentMarklistBulk', [
            'ExamModel' => [
                'getstudent' => [['id' => 101]],
                'gettotalmarkFinal' => 500,
                'getclass' => 'Class 11',
                'getsection' => 'Section A',
                'getstudentMarklistBulk' => false,
            ],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);

        [$decoded, , $status] = $this->invokeMark('getstudentMarklistBulk', [
            'ExamModel' => [
                'getstudent' => [['id' => 101]],
                'gettotalmarkFinal' => 500,
                'getclass' => 'Class 11',
                'getsection' => 'Section A',
            ],
            'ExamModel_throws' => ['getstudentMarklistBulk' => 'bulk failed'],
        ]);
        $this->assertSame(401, $status);
        $this->assertFalse($decoded['status']);
        $this->assertSame(INVALID_TOKEN, $decoded['message']);
    }
}
