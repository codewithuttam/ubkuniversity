<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseMarkControllerTest.php';
require_once APPPATH . 'controllers/api/exam/Mark.php';

final class StudentExamMarksTest extends BaseMarkControllerTest
{
    public function testPrivateGetstudentExammarksReturnsDetailedSuccessForMixedSubjects(): void
    {
        $GLOBALS['exam_helper_results']['calculateTotalsForSubjectType'] = [
            'Main' => ['theory' => 300, 'assessment' => 50, 'total' => 350],
            'Additional' => ['theory' => 50, 'assessment' => 10, 'total' => 60],
        ];
        $GLOBALS['exam_helper_results']['coscholastic_category'] = [
            ['title' => 'Behaviour', 'data' => [['grade' => 'A']]],
        ];

        [$result] = $this->invokePrivateStudentExamMarks($this->complexPrivateSuccessOptions());

        $this->assertSame('Success', $result['Status']);
        $this->assertCount(4, $result['data']);
        $this->assertSame(80, $result['data'][0]['theory_subject_marks']);
        $this->assertSame(15, $result['data'][1]['practical_subject_marks']);
        $this->assertSame(10, $result['data'][2]['practical_subject_marks']);
        $this->assertSame(0, $result['data'][3]['theory_subject_marks']);
        $this->assertNotEmpty($result['data'][0]['grade']);
        $this->assertSame(350, $result['marks_details']['total_main_exam_marks']);
        $this->assertSame(60, $result['marks_details']['total_minior_exam_marks']);
        $this->assertSame('Pass', $result['marks_details']['verdict']);
        $this->assertSame('Parent meeting scheduled', $result['remarks']);
        $this->assertNotEmpty($result['subjectAssessmentMarks']);
        $this->assertSame('UBK Public School', $result['branch_data'][0]['school_name']);
    }

    public function testPrivateGetstudentExammarksHandlesExamNotFound(): void
    {
        [$result] = $this->invokePrivateStudentExamMarks([
            'ExamModel' => [
                'getstudentdatabyExams' => [[
                    'id' => 101,
                    'student_session_id' => 501,
                    'class_id' => 11,
                    'section_id' => 3,
                ]],
                'getExamDetails' => false,
            ],
            'AcademyModel' => ['removeAssignStudentSubject' => []],
            'CommonModel_callbacks' => [
                'fetch_all_table_new' => static fn() => [],
            ],
        ]);

        $this->assertSame('Failed', $result['Status']);
        $this->assertSame('No exam found or Exam not finished yet', $result['msg']);
    }

    public function testPrivateGetstudentExammarksReturnsNullWhenStudentIsMissing(): void
    {
        [$result] = $this->invokePrivateStudentExamMarks([
            'ExamModel' => ['getstudentdatabyExams' => false],
            'AcademyModel' => ['removeAssignStudentSubject' => []],
            'CommonModel_callbacks' => [
                'fetch_all_table_new' => static fn() => [],
            ],
        ]);

        $this->assertNull($result);
    }

    private function complexPrivateSuccessOptions(): array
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
                'getexamSceduleDetailsdetailsNew' => static fn($branchID, $examId, $studentID, $classId, $sectionId, $notAssigned) => [
                    [
                        'classes_id' => $classId,
                        'subjects_id' => 61,
                        'fk_section_id' => $sectionId,
                        'full_marks' => 100,
                        'subject_type' => 'Main',
                        'is_main_additional' => 'False',
                        'is_theory' => 'yes',
                        'is_practical' => 'no',
                    ],
                    [
                        'classes_id' => $classId,
                        'subjects_id' => 62,
                        'fk_section_id' => $sectionId,
                        'full_marks' => 0,
                        'subject_type' => 'Main',
                        'is_main_additional' => 'False',
                        'is_theory' => 'no',
                        'is_practical' => 'yes',
                    ],
                    [
                        'classes_id' => $classId,
                        'subjects_id' => 63,
                        'fk_section_id' => $sectionId,
                        'full_marks' => 50,
                        'subject_type' => 'Additional',
                        'is_main_additional' => 'True',
                        'is_theory' => 'yes',
                        'is_practical' => 'yes',
                    ],
                    [
                        'classes_id' => $classId,
                        'subjects_id' => 64,
                        'fk_section_id' => $sectionId,
                        'full_marks' => 100,
                        'subject_type' => 'Main',
                        'is_main_additional' => 'False',
                        'is_theory' => 'yes',
                        'is_practical' => 'no',
                    ],
                ],
                'getgrade' => static fn() => [
                    ['mark_from' => 80, 'mark_to' => 100, 'grade_title' => 'A'],
                    ['mark_from' => 60, 'mark_to' => 79, 'grade_title' => 'B'],
                    ['mark_from' => 33, 'mark_to' => 59, 'grade_title' => 'C'],
                    ['mark_from' => 0, 'mark_to' => 32, 'grade_title' => 'F'],
                ],
                'getPractical_full_marks' => static function () {
                    static $callCount = 0;
                    $callCount++;

                    return match ($callCount) {
                        2 => ['practical_full_marks' => 40],
                        3 => ['practical_full_marks' => 25],
                        default => false,
                    };
                },
                'getexamStudentMarks' => static function () {
                    static $callCount = 0;
                    $callCount++;

                    return match ($callCount) {
                        1 => [[
                            'id' => 1,
                            'status' => 'Present',
                            'practical_attendance' => 'Present',
                            'exam_marks' => 80,
                            'highest_exam_marks' => 95,
                            'practical_marks' => 0,
                            'highest_practical_marks' => 0,
                            'fk_assement_type_id' => 2,
                        ]],
                        2 => [[
                            'id' => 2,
                            'status' => 'Absent',
                            'practical_attendance' => 'Present',
                            'exam_marks' => 0,
                            'highest_exam_marks' => 0,
                            'practical_marks' => 15,
                            'highest_practical_marks' => 20,
                            'fk_assement_type_id' => 2,
                        ]],
                        3 => [[
                            'id' => 3,
                            'status' => 'Present',
                            'practical_attendance' => 'Present',
                            'exam_marks' => 20,
                            'highest_exam_marks' => 25,
                            'practical_marks' => 10,
                            'highest_practical_marks' => 15,
                            'fk_assement_type_id' => 2,
                        ]],
                        default => [],
                    };
                },
                'getExamAssesmentmarks' => static function () {
                    static $callCount = 0;
                    $callCount++;

                    return match ($callCount) {
                        1 => [['marks' => 10, 'max_marks' => 20]],
                        2 => [['marks' => 5, 'max_marks' => 10]],
                        3 => [['marks' => 4, 'max_marks' => 5]],
                        default => false,
                    };
                },
                'getSubjectAssessment' => static fn($studentID, $subjectId, $examId) => [[
                    'fk_subject_id' => $subjectId,
                    'skill_type' => 'Regular',
                    'marks' => 10,
                    'assessment_full_marks' => 20,
                ]],
                'getassement_hedings' => static fn() => [
                    ['title' => 'Project', 'max_marks' => 20],
                    ['title' => 'Viva', 'max_marks' => 10],
                ],
                'exam_settings' => static fn() => [['show_grade' => 'yes']],
                'getbranchData' => static fn() => [['school_name' => 'UBK Public School']],
                'assement_heading' => static fn() => [['title' => 'Project', 'max_marks' => 20]],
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
                'getdatabyID' => static fn() => [['exam_remarks' => 'Parent meeting scheduled']],
            ],
            'AcademyModel' => [
                'removeAssignStudentSubject' => [],
            ],
        ];
    }
}
