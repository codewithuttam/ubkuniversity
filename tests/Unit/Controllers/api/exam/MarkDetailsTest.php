<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseMarkControllerTest.php';
require_once APPPATH . 'controllers/api/exam/Mark.php';

final class MarkDetailsTest extends BaseMarkControllerTest
{
    public static function invalidMethodProvider(): array
    {
        return [
            ['getmarksDetailsbyID'],
            ['getSubjectsaccordingtoExam'],
            ['getExamSubject'],
        ];
    }

    /**
     * @dataProvider invalidMethodProvider
     */
    public function testInvalidRequestMethodsReturnBadRequest(string $method): void
    {
        [$decoded] = $this->invokeMark($method, [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testGetmarksDetailsbyIDReturnsMarksAttendanceAndGradeData(): void
    {
        [$decoded, , $status] = $this->invokeMark('getmarksDetailsbyID', [
            'jwtData' => ['role' => 'employee', 'ID' => 12, 'branchID' => 15, 'active_session' => 2025],
            'ExamModel' => [
                'getStudentMarksdetails' => [
                    ['date_of_exam' => '2025-02-01', 'student_session_id' => 501],
                    ['date_of_exam' => '2025-02-03', 'student_session_id' => 501],
                ],
                'getgrade' => false,
            ],
            'ExamModel_sequence_checkpresent' => [
                [['attendence_type_id' => 1]],
                [['attendence_type_id' => 2]],
            ],
            'AttendaceModel' => [
                'studentData' => [['id' => 101, 'student_name' => 'Alice']],
            ],
            'CommonModel' => [
                'fetch_all_table_new' => [['school_name' => 'UBK Public School']],
            ],
        ]);

        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']['marks_details']);
        $this->assertSame('Alice', $decoded['data']['student_info'][0]['student_name']);
        $this->assertSame('UBK Public School', $decoded['data']['Brand_info'][0]['school_name']);
    }

    public function testGetmarksDetailsbyIDHandlesNoDataAndUnauthorizedAccess(): void
    {
        [$decoded, , $status] = $this->invokeMark('getmarksDetailsbyID', [
            'ExamModel' => ['getStudentMarksdetails' => false],
        ]);
        $this->assertSame(400, $status);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);

        [$decoded, , $status] = $this->invokeMark('getmarksDetailsbyID', [
            'jwtExceptionMessage' => 'unauthorized',
        ]);
        $this->assertSame(401, $status);
        $this->assertFalse($decoded['status']);
        $this->assertSame(INVALID_TOKEN, $decoded['message']);

        [$decoded, , $status] = $this->invokeMark('getmarksDetailsbyID', [
            'ExamModel_throws' => ['getStudentMarksdetails' => 'mark details failed'],
        ]);
        $this->assertSame(401, $status);
        $this->assertFalse($decoded['status']);
        $this->assertSame(INVALID_TOKEN, $decoded['message']);
    }

    public function testGetSubjectsaccordingtoExamReturnsGroupedSubjectsAndEmptyDataset(): void
    {
        [$decoded, , $status] = $this->invokeMark('getSubjectsaccordingtoExam', [
            'jwtData' => ['role' => 'employee', 'ID' => 12, 'branchID' => 15, 'active_session' => 2025],
            'ExamModel_callbacks' => [
                'getSubjectsAccordingtoExamidNEW' => static function ($branchID, $examId, $classId) {
                    \PHPUnit\Framework\Assert::assertSame(15, $branchID);
                    \PHPUnit\Framework\Assert::assertSame(201, $examId);
                    \PHPUnit\Framework\Assert::assertSame(11, $classId);

                    return [
                        'key' => 'Science',
                        'data' => [
                            ['value' => 1, 'label' => 'Physics'],
                            ['value' => 2, 'label' => 'Chemistry'],
                        ],
                    ];
                },
            ],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame('Science', $decoded[0]['label']);
        $this->assertCount(2, $decoded[0]['options']);

        [$decoded, , $status] = $this->invokeMark('getSubjectsaccordingtoExam', [
            'ExamModel' => ['getSubjectsAccordingtoExamidNEW' => false],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame([], $decoded);
    }

    public function testGetSubjectsaccordingtoExamHandlesExceptions(): void
    {
        [$decoded, , $status] = $this->invokeMark('getSubjectsaccordingtoExam', [
            'jwtExceptionMessage' => 'subject token failed',
        ]);
        $this->assertSame(401, $status);
        $this->assertFalse($decoded['status']);
        $this->assertSame('subject token failed', $decoded['message']);

        [$decoded, , $status] = $this->invokeMark('getSubjectsaccordingtoExam', [
            'ExamModel_throws' => ['getSubjectsAccordingtoExamidNEW' => 'subject query failed'],
        ]);
        $this->assertSame(401, $status);
        $this->assertFalse($decoded['status']);
        $this->assertSame('subject query failed', $decoded['message']);
    }

    public function testGetExamSubjectReturnsSubjectsEmptyDatasetAndException(): void
    {
        [$decoded, , $status] = $this->invokeMark('getExamSubject', [
            'jwtData' => ['role' => 'employee', 'ID' => 12, 'branchID' => 20, 'active_session' => 2025],
            'ExamModel_callbacks' => [
                'getExamSubject' => static function ($branchID, $examId, $classId) {
                    \PHPUnit\Framework\Assert::assertSame(20, $branchID);
                    \PHPUnit\Framework\Assert::assertSame(201, $examId);
                    \PHPUnit\Framework\Assert::assertSame(11, $classId);

                    return [
                        ['id' => 1, 'name' => 'Physics'],
                    ];
                },
            ],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame('Physics', $decoded[0]['name']);

        [$decoded, , $status] = $this->invokeMark('getExamSubject', [
            'ExamModel' => ['getExamSubject' => false],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame([], $decoded);

        [$decoded, , $status] = $this->invokeMark('getExamSubject', [
            'ExamModel_throws' => ['getExamSubject' => 'exam subject failed'],
        ]);
        $this->assertSame(401, $status);
        $this->assertFalse($decoded['status']);
        $this->assertSame('exam subject failed', $decoded['message']);
    }
}
