<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseMarkControllerTest.php';
require_once APPPATH . 'controllers/api/exam/Mark.php';

final class MarksheetTest extends BaseMarkControllerTest
{
    public static function invalidMethodProvider(): array
    {
        return [
            ['getmarkssheetDetails'],
            ['getmarkssheetDetailsNew'],
            ['getmarkssheetDetailsV2'],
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

    public function testGetmarkssheetDetailsReturnsGeneratedMarksheet(): void
    {
        [$decoded, , $status] = $this->invokeMark('getmarkssheetDetails', [
            'ExamModel' => [
                'getstudentdatabyIDs' => [[
                    'id' => 101,
                    'student_session_id' => 501,
                    'class_id' => 11,
                    'section_id' => 3,
                ]],
                'getExamDetails' => [[
                    'assessment_type' => 'Exam_wise',
                    'assessment_id' => 7,
                ]],
                'getexamSceduleDetailsdetails' => [[
                    'date_of_exam' => '2025-03-10',
                    'classes_id' => 11,
                    'subjects_id' => 61,
                    'fk_section_id' => 3,
                    'full_marks' => 100,
                ]],
                'getgrade' => [
                    ['mark_from' => 80, 'mark_to' => 100, 'grade_title' => 'A'],
                    ['mark_from' => 33, 'mark_to' => 79, 'grade_title' => 'B'],
                ],
                'assement_heading' => [
                    ['title' => 'Project', 'max_marks' => 20],
                ],
                'getexamStudentMarks' => [[
                    'id' => 1,
                    'exam_marks' => 80,
                ]],
                'getExamAssesmentmarks' => [[
                    'marks' => 10,
                    'max_marks' => 20,
                ]],
                'getbranchData' => [['school_name' => 'UBK Public School']],
            ],
            'AttendaceModel' => [
                'student_attendances_check' => [['type' => 'Present']],
                'getHolidays' => [['date' => '2025-04-01']],
                'getTotalWorkingDays' => 220,
                'getTotalStudentAttendanceInAY' => 205,
            ],
            'CommonModel_callbacks' => [
                'fetch_all_table_new' => static function ($table, $where) {
                    return match ($table) {
                        'exam_settings' => [['show_grade' => 'yes']],
                        'exam_name' => [['exam_type_id' => 2]],
                        'exam_type' => [['title' => 'Annual']],
                        'academy_years' => [['start_date' => '2025-04-01', 'end_date' => '2026-03-31']],
                        'settings' => [['weekly_off' => json_encode(['Sunday'])]],
                        default => [],
                    };
                },
            ],
        ]);

        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(80, $decoded['marks_details']['total_marks']);
        $this->assertSame(100, $decoded['marks_details']['out_of']);
        $this->assertSame('A', $decoded['marks_details']['overall_grade']);
        $this->assertSame(220, $decoded['total_working']);
        $this->assertSame(205, $decoded['student_attendance']);
        $this->assertSame('UBK Public School', $decoded['branch_data'][0]['school_name']);
    }

    public function testGetmarkssheetDetailsHandlesNoStudentNoExamAndJwtFailure(): void
    {
        [$decoded, , $status] = $this->invokeMark('getmarkssheetDetails', [
            'ExamModel' => ['getstudentdatabyIDs' => false],
        ]);
        $this->assertSame(400, $status);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);

        [$decoded, , $status] = $this->invokeMark('getmarkssheetDetails', [
            'ExamModel' => [
                'getstudentdatabyIDs' => [[
                    'id' => 101,
                    'student_session_id' => 501,
                    'class_id' => 11,
                    'section_id' => 3,
                ]],
                'getExamDetails' => false,
            ],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('No exam found or Exam not finished yet', $decoded['msg']);

        [$decoded, , $status] = $this->invokeMark('getmarkssheetDetails', [
            'jwtExceptionMessage' => 'marksheet token failed',
        ]);
        $this->assertSame(401, $status);
        $this->assertFalse($decoded['status']);
        $this->assertSame(INVALID_TOKEN, $decoded['message']);
    }

    public function testGetmarkssheetDetailsCoversEmployeeRoleAbsentAttendanceAndMissingGradeTable(): void
    {
        [$decoded, , $status] = $this->invokeMark('getmarkssheetDetails', [
            'jwtData' => ['role' => 'employee', 'ID' => 12, 'branchID' => 15, 'active_session' => 2025],
            'ExamModel' => [
                'getstudentdatabyIDs' => [[
                    'id' => 101,
                    'student_session_id' => 501,
                    'class_id' => 11,
                    'section_id' => 3,
                ]],
                'getExamDetails' => [[
                    'assessment_type' => 'Exam_wise',
                    'assessment_id' => 7,
                ]],
                'getexamSceduleDetailsdetails' => [[
                    'date_of_exam' => '2025-03-10',
                    'classes_id' => 11,
                    'subjects_id' => 61,
                    'fk_section_id' => 3,
                    'full_marks' => 100,
                ]],
                'getgrade' => false,
                'assement_heading' => [['title' => 'Project', 'max_marks' => 20]],
                'getexamStudentMarks' => [[
                    'id' => 1,
                    'exam_marks' => 40,
                ]],
                'getExamAssesmentmarks' => [[
                    'marks' => 10,
                    'max_marks' => 20,
                ]],
                'getbranchData' => [['school_name' => 'UBK Public School']],
            ],
            'AttendaceModel' => [
                'student_attendances_check' => false,
                'getHolidays' => [],
                'getTotalWorkingDays' => 220,
                'getTotalStudentAttendanceInAY' => 180,
            ],
            'CommonModel_callbacks' => [
                'fetch_all_table_new' => static function ($table, $where) {
                    return match ($table) {
                        'exam_settings' => [['show_grade' => 'yes']],
                        'exam_name' => [['exam_type_id' => 2]],
                        'exam_type' => [['title' => 'Annual']],
                        'academy_years' => [['start_date' => '2025-04-01', 'end_date' => '2026-03-31']],
                        'settings' => [['weekly_off' => json_encode(['Sunday'])]],
                        default => [],
                    };
                },
            ],
        ]);

        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Absent', $decoded['data'][0]['attendance']);
        $this->assertNull($decoded['grade']);
    }

    public function testGetmarkssheetDetailsNewReturnsSuccessWithPreviousExamData(): void
    {
        [$decoded, , $status] = $this->invokeMark('getmarkssheetDetailsNew', $this->privateMarksheetOptions(true));

        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(2, $decoded['exam_type']);
        $this->assertSame('Success', $decoded['data']['Status']);
        $this->assertSame('Success', $decoded['previousExam']['Status']);
        $this->assertSame('Parent meeting scheduled', $decoded['data']['remarks']);
    }

    public function testGetmarkssheetDetailsNewHandlesEmptyDataAndJwtFailure(): void
    {
        [$decoded, , $status] = $this->invokeMark('getmarkssheetDetailsNew', [
            'ExamModel' => ['getstudentdatabyExams' => false],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertNull($decoded['data']);
        $this->assertNull($decoded['exam_type']);

        [$decoded, , $status] = $this->invokeMark('getmarkssheetDetailsNew', [
            'jwtExceptionMessage' => 'marksheet new token failed',
        ]);
        $this->assertSame(401, $status);
        $this->assertFalse($decoded['status']);
        $this->assertSame(INVALID_TOKEN, $decoded['message']);
    }

    public function testGetmarkssheetDetailsV2ReturnsSuccessEmptyAndException(): void
    {
        [$decoded, , $status] = $this->invokeMark('getmarkssheetDetailsV2', [
            'jwtData' => ['role' => 'employee', 'ID' => 12, 'branchID' => 15, 'active_session' => 2025],
            'ExamModel' => [
                'getExamGroup' => [
                    ['child_exam_id' => 201],
                    ['child_exam_id' => 202],
                ],
            ],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame([], $decoded['data']);

        [$decoded, , $status] = $this->invokeMark('getmarkssheetDetailsV2', [
            'ExamModel' => ['getExamGroup' => []],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame([], $decoded['data']);

        [$decoded, , $status] = $this->invokeMark('getmarkssheetDetailsV2', [
            'ExamModel_throws' => ['getExamGroup' => 'marksheet v2 failed'],
        ]);
        $this->assertSame(401, $status);
        $this->assertFalse($decoded['status']);
        $this->assertSame(INVALID_TOKEN, $decoded['message']);
    }

    private function privateMarksheetOptions(bool $withPreviousExam): array
    {
        return [
            'ExamModel_callbacks' => [
                'getstudentdatabyExams' => static fn($branchID, $studentID) => [[
                    'id' => $studentID,
                    'student_session_id' => 501,
                    'class_id' => 11,
                    'section_id' => 3,
                ]],
                'getExamDetails' => static fn($branchID, $examId) => [[
                    'assessment_type' => 'subject_wise',
                    'assessment_id' => 7,
                ]],
                'getexamSceduleDetailsdetailsNew' => static fn($branchID, $examId, $studentID, $classId, $sectionId, $notAssigned) => [[
                    'classes_id' => $classId,
                    'subjects_id' => 61,
                    'fk_section_id' => $sectionId,
                    'full_marks' => 100,
                    'subject_type' => 'Main',
                    'is_main_additional' => 'False',
                    'is_theory' => 'yes',
                    'is_practical' => 'no',
                ]],
                'getgrade' => static fn() => [
                    ['mark_from' => 80, 'mark_to' => 100, 'grade_title' => 'A'],
                    ['mark_from' => 33, 'mark_to' => 79, 'grade_title' => 'B'],
                ],
                'getPractical_full_marks' => static fn() => false,
                'getexamStudentMarks' => static fn() => [[
                    'id' => 1,
                    'status' => 'Present',
                    'practical_attendance' => 'Present',
                    'exam_marks' => 80,
                    'highest_exam_marks' => 95,
                    'practical_marks' => 0,
                    'highest_practical_marks' => 0,
                    'fk_assement_type_id' => 2,
                ]],
                'getExamAssesmentmarks' => static fn() => [[
                    'marks' => 10,
                    'max_marks' => 20,
                ]],
                'getSubjectAssessment' => static fn($studentID, $subjectId, $examId) => [[
                    'fk_subject_id' => $subjectId,
                    'skill_type' => 'Regular',
                    'marks' => 10,
                    'assessment_full_marks' => 20,
                ]],
                'exam_settings' => static fn() => [['show_grade' => 'yes']],
                'getbranchData' => static fn() => [['school_name' => 'UBK Public School']],
                'assement_heading' => static fn() => [['title' => 'Project', 'max_marks' => 20]],
                'getpreviousExamid' => static fn() => $withPreviousExam ? [['exam_id' => 199]] : false,
            ],
            'CommonModel_callbacks' => [
                'fetch_all_table_new' => static function ($table, $where) {
                    return match ($table) {
                        'gradecoscholastic' => [['grade_title' => 'A']],
                        'exam_name' => [['exam_type_id' => 2]],
                        'exam_type' => [['title' => 'Annual']],
                        default => [],
                    };
                },
                'getdatabyID' => static fn($table, $where) => [['exam_remarks' => 'Parent meeting scheduled']],
            ],
            'AcademyModel' => [
                'removeAssignStudentSubject' => [],
            ],
        ];
    }
}
