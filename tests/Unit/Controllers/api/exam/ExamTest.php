<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseExamControllerTest.php';
require_once APPPATH . 'controllers/api/exam/Exam.php';

if (!defined('DELETE_SUCCESSFULL')) {
    define('DELETE_SUCCESSFULL', 'Data deleted Successfully');
}
if (!defined('EXAM_NOT_FOUND')) {
    define('EXAM_NOT_FOUND', 'No Exam found');
}
if (!function_exists('withpagination')) {
    function withpagination($table, $condition, $page, $perPage)
    {
        $callback = $GLOBALS['exam_withpagination_callback'] ?? null;
        if (is_callable($callback)) {
            return $callback($table, $condition, $page, $perPage);
        }

        return $GLOBALS['exam_withpagination_result'] ?? [];
    }
}

final class ExamTest extends BaseExamControllerTest
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeExamController(Exam::class, $this->options());

        $this->assertInstanceOf(Exam::class, $controller);
        $this->assertNotNull($controller->ExamModel);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->BranchModel);
        $this->assertNotNull($controller->AttendaceModel);
        $this->assertNotNull($controller->StudentModel);
        $this->assertNotNull($controller->AcademyModel);
        $this->assertNotNull($controller->objOfJwt);
    }

    public function testAddExamScheduleReturnsBadRequestForInvalidMethod(): void
    {
        $controller = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]));

        [$output, $thrown] = $this->invokeController($controller, 'addExamSchedule');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addExamSchedule invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testAddExamScheduleCoversSuccessValidationFailureAndMissingFields(): void
    {
        $schedule = [[
            'theory' => [
                'subject_id' => 2,
                'date' => '2026-06-22',
                'start_time' => '09:00',
                'end_time' => '10:00',
                'full_marks' => 100,
                'passing_marks' => 33,
            ],
        ]];

        $success = $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => [
                'exam_type' => 3,
                'exam_name' => 'Mid Term',
                'start_date' => '2026-06-21',
                'end_date' => '2026-06-25',
                'class_id' => 4,
                'session_id' => 2026,
                'section_id' => [7],
                'schedule' => $schedule,
            ],
            'ExamModel' => ['scheduleExam' => ['exam_id' => 99]],
        ]);
        $controller = $this->makeExamController(Exam::class, $success);
        [$output, $thrown] = $this->invokeController($controller, 'addExamSchedule');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addExamSchedule success');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(['exam_id' => 99], $decoded['data']);

        $validationFailure = $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => [
                'exam_type' => 3,
                'exam_name' => 'Mid Term',
                'start_date' => '2026-06-21',
                'end_date' => '2026-06-25',
                'class_id' => 4,
                'session_id' => 2026,
                'section_id' => [7],
                'schedule' => [[
                    'theory' => [
                        'subject_id' => 0,
                        'date' => '',
                        'start_time' => '',
                        'end_time' => '',
                        'full_marks' => 0,
                        'passing_marks' => 0,
                    ],
                ]],
            ],
        ]);
        $controller = $this->makeExamController(Exam::class, $validationFailure);
        [$output, $thrown] = $this->invokeController($controller, 'addExamSchedule');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addExamSchedule validation failure');
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('Validation failed for schedule data', $decoded['msg']);

        $missingFields = $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => [
                'exam_type' => 3,
                'exam_name' => null,
                'class_id' => null,
                'section_id' => null,
                'schedule' => null,
            ],
        ]);
        $controller = $this->makeExamController(Exam::class, $missingFields);
        [$output, $thrown] = $this->invokeController($controller, 'addExamSchedule');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addExamSchedule missing fields');
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('Something is wrong', $decoded['msg']);
    }

    public function testEditExamScheduleReturnsBadRequestForInvalidMethod(): void
    {
        $controller = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]));

        [$output, $thrown] = $this->invokeController($controller, 'editExamSchedule');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editExamSchedule invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testEditExamScheduleSuccessAndFailure(): void
    {
        $options = $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'ExamModel' => ['editExamSchedule' => true],
        ]);
        $controller = $this->makeExamController(Exam::class, $options);

        [$output, $thrown] = $this->invokeController($controller, 'editExamSchedule');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editExamSchedule success');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'ExamModel' => ['editExamSchedule' => false],
        ]);
        $controller = $this->makeExamController(Exam::class, $options);

        [$output, $thrown] = $this->invokeController($controller, 'editExamSchedule');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editExamSchedule failure');
        $this->assertSame('Failed', $decoded['Status']);
    }

    public function testExamListReturnsBadRequestForInvalidMethod(): void
    {
        $controller = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]));

        [$output, $thrown] = $this->invokeController($controller, 'examlist');
        $decoded = $this->assertJsonResponse($output, $thrown, 'examlist invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testExamListCoversNoDataAndInvalidPage(): void
    {
        $noData = $this->mergeOptions($this->options(), [
            'get' => ['page' => 1, 'per_page' => 10],
            'CommonModel' => ['getTotalRowsWithconduction' => 0],
        ]);
        $controller = $this->makeExamController(Exam::class, $noData);
        [$output, $thrown] = $this->invokeController($controller, 'examlist');
        $decoded = $this->assertJsonResponse($output, $thrown, 'examlist no data');
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);

        $invalidPage = $this->mergeOptions($this->options(), [
            'get' => ['page' => 0, 'per_page' => 10],
            'CommonModel' => ['getTotalRowsWithconduction' => 20],
        ]);
        $controller = $this->makeExamController(Exam::class, $invalidPage);
        [$output, $thrown] = $this->invokeController($controller, 'examlist');
        $decoded = $this->assertJsonResponse($output, $thrown, 'examlist invalid page');
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg']);
    }

    public function testGetExamDataHandlesNoDataWithoutExit(): void
    {
        $options = $this->mergeOptions($this->options(), [
            'get' => ['id' => 5],
            'ExamModel' => ['getExamlist' => false],
        ]);
        $controller = $this->makeExamController(Exam::class, $options);

        [$output, $thrown] = $this->invokeController($controller, 'getExamData');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getExamData no data');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testDeleteExamCoversInvalidMethodSuccessAndFailure(): void
    {
        $controller = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]));
        [$output, $thrown] = $this->invokeController($controller, 'deleteexam', [4]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'deleteexam invalid method');
        $this->assertSame(400, $decoded['status']);

        $success = $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'DELETE'],
            'ExamModel' => ['deleteexamdata' => ['id' => 4]],
        ]);
        $controller = $this->makeExamController(Exam::class, $success);
        [$output, $thrown] = $this->invokeController($controller, 'deleteexam', [4]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'deleteexam success');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(DELETE_SUCCESSFULL, $decoded['msg']);

        $failure = $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'DELETE'],
            'ExamModel' => ['deleteexamdata' => false],
        ]);
        $controller = $this->makeExamController(Exam::class, $failure);
        [$output, $thrown] = $this->invokeController($controller, 'deleteexam', [4]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'deleteexam failure');
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(PLEASE_TRY_AGAIN, $decoded['msg']);
    }

    public function testClassDropdownCoversInvalidMethodAndNoData(): void
    {
        $controller = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]));
        [$output, $thrown] = $this->invokeController($controller, 'classdropdown');
        $decoded = $this->assertJsonResponse($output, $thrown, 'classdropdown invalid method');
        $this->assertSame(400, $decoded['status']);

        $options = $this->mergeOptions($this->options(), [
            'AcademyModel' => ['classdropdownlist' => false],
        ]);
        $controller = $this->makeExamController(Exam::class, $options);
        [$output, $thrown] = $this->invokeController($controller, 'classdropdown');
        $decoded = $this->assertJsonResponse($output, $thrown, 'classdropdown no data');
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testExamDropdownFamilyAndClassAssignmentDropdownReturnStructuredData(): void
    {
        $examDropdown = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'get' => ['class_id' => 4],
            'ExamModel_callbacks' => [
                'getExamType' => static fn () => [
                    ['type_name' => 'Final', 'exam_type_id' => 1],
                    ['type_name' => 'Unit', 'exam_type_id' => 2],
                ],
                'getExamdropdown' => static fn (int $branchID, int $classId, ?int $typeId, int $sessionId) => $typeId === 1
                    ? [['value' => 1, 'label' => 'Exam 1', 'branch' => $branchID, 'class' => $classId, 'session' => $sessionId]]
                    : [],
            ],
        ]));
        [$output, $thrown] = $this->invokeController($examDropdown, 'examdropdown');
        $decoded = $this->assertJsonResponse($output, $thrown, 'examdropdown success');
        $this->assertCount(1, $decoded);
        $this->assertSame('Final', $decoded[0]['label']);

        $examGroupDropdown = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'get' => ['exam_id' => 12, 'class_id' => 4],
            'ExamModel_callbacks' => [
                'getExamTypeExamgroup' => static fn () => [['type_name' => 'Main', 'exam_type_id' => 8]],
                'examGroupdropdown' => static fn () => [['value' => 44, 'title' => 'Grouped Exam']],
            ],
        ]));
        [$output, $thrown] = $this->invokeController($examGroupDropdown, 'examGroupdropdown');
        $decoded = $this->assertJsonResponse($output, $thrown, 'examGroupdropdown success');
        $this->assertSame('Main', $decoded[0]['title']);
        $this->assertSame(44, $decoded[0]['children'][0]['value']);

        $instructionDropdown = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'ExamModel_callbacks' => [
                'getExamType' => static fn () => [['type_name' => 'Final', 'exam_type_id' => 1]],
                'examdropdownInstraction' => static fn () => [['value' => 10, 'label' => 'Instruction Exam']],
            ],
        ]));
        [$output, $thrown] = $this->invokeController($instructionDropdown, 'examdropdownInstraction');
        $decoded = $this->assertJsonResponse($output, $thrown, 'examdropdownInstraction success');
        $this->assertSame('Final', $decoded[0]['label']);
        $this->assertSame(10, $decoded[0]['options'][0]['value']);

        $classAssignDropdown = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'AcademyModel_callbacks' => [
                'getClassforAssignMarksSheetType' => static fn () => [2, 3],
                'getClassExceptAssign' => static fn () => [['value' => 4, 'label' => 'Class 4']],
            ],
        ]));
        [$output, $thrown] = $this->invokeController($classAssignDropdown, 'getClassforAssignMarksSheetType');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getClassforAssignMarksSheetType success');
        $this->assertSame([['value' => 4, 'label' => 'Class 4']], $decoded);
    }

    /**
     * @dataProvider simpleExamUpdateMethodsProvider
     */
    public function testSimpleExamUpdateMethodsReturnSuccess(string $method, array $get): void
    {
        $options = $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => $get,
            'CommonModel' => ['data_update' => true],
        ]);
        $controller = $this->makeExamController(Exam::class, $options);

        [$output, $thrown] = $this->invokeController($controller, $method);
        $decoded = $this->assertJsonResponse($output, $thrown, $method . ' success');

        $this->assertSame('Success', $decoded['Status']);
    }

    public function testGetStudentListForExamReturnsSuccessWithAssessmentData(): void
    {
        $examDetails = [[
            'Isassessment' => 'Yes',
            'assessment_type' => 'Exam_wise',
            'practical_full_marks' => '',
            'practical_pass_marks' => '',
        ], [
            'practical_full_marks' => 30,
            'practical_pass_marks' => 10,
        ]];
        $studentRows = [[
            'id' => 1,
            'exam_type_marks_id' => 55,
        ]];

        $options = $this->mergeOptions($this->options(), [
            'get' => [
                'class_id' => 4,
                'section_id' => 7,
                'session_id' => 2026,
                'exam_id' => 12,
                'subject_id' => 9,
            ],
            'ExamModel' => [
                'getexambyIDsubject' => $examDetails,
                'getExamAssesment' => [['assesment_id' => 81]],
                'getExamAssesmenttype' => [['id' => 2, 'title' => 'Quiz']],
                'templeteDetails_branch' => [['id' => 1]],
                'getstudentlist' => $studentRows,
                'getpractical_marks' => [['id' => 8, 'marks' => 18]],
            ],
        ]);
        $controller = $this->makeExamController(Exam::class, $options);

        [$output, $thrown] = $this->invokeController($controller, 'getstudentlistforExam');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getstudentlistforExam success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(1, $decoded['data']);
        $this->assertSame([['id' => 8, 'marks' => 18]], $decoded['data'][0]['assement_marks']);
        $this->assertSame(30, $decoded['exam_details'][0]['practical_full_marks']);
        $this->assertSame([['id' => 1]], $decoded['exam_details'][0]['template_details']);
    }

    public function testGetStudentListForExamHandlesSubjectNotAssignedAndExamNotFound(): void
    {
        $notAssigned = $this->mergeOptions($this->options(), [
            'get' => [
                'class_id' => 4,
                'section_id' => 7,
                'session_id' => 2026,
                'exam_id' => 12,
                'subject_id' => 9,
            ],
            'ExamModel' => [
                'getexambyIDsubject' => [[
                    'Isassessment' => 'No',
                    'assessment_type' => '',
                ]],
                'templeteDetails_branch' => [['id' => 1]],
                'getstudentlist' => false,
            ],
        ]);
        $controller = $this->makeExamController(Exam::class, $notAssigned);
        [$output, $thrown] = $this->invokeController($controller, 'getstudentlistforExam');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getstudentlistforExam subject not assigned');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame([], $decoded['data']);

        $examNotFound = $this->mergeOptions($this->options(), [
            'get' => [
                'class_id' => 4,
                'section_id' => 7,
                'session_id' => 2026,
                'exam_id' => 12,
                'subject_id' => 9,
            ],
            'ExamModel' => [
                'getexambyIDsubject' => false,
            ],
        ]);
        $controller = $this->makeExamController(Exam::class, $examNotFound);
        [$output, $thrown] = $this->invokeController($controller, 'getstudentlistforExam');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getstudentlistforExam exam not found');
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(EXAM_NOT_FOUND, $decoded['msg']);
    }

    public function testGetStudentListForExamBackupReturnsMarksAndAttendance(): void
    {
        $options = $this->mergeOptions($this->options(), [
            'get' => [
                'class_id' => 4,
                'section_id' => 7,
                'exam_id' => 12,
                'subject_id' => 9,
            ],
            'ExamModel' => [
                'exam_schedulesNew' => [['date_of_exam' => '2026-06-22']],
                'getexambyIDsubject' => [[
                    'Isassessment' => 'Yes',
                    'assessment_type' => 'subject_wise',
                    'practical_full_marks' => '',
                    'practical_pass_marks' => '',
                ]],
                'getExamAssesment' => [['assesment_id' => 44]],
                'getsubjectAssesmenttype' => [['id' => 99, 'title' => 'Internal']],
                'getstudentlist' => [[
                    'id' => 1,
                    'student_session_id' => 300,
                ]],
                'getexamStudentMarks' => [[
                    'id' => 555,
                    'exam_marks' => 62,
                    'practical_marks' => 15,
                    'fk_assement_type_id' => 99,
                ]],
                'getsubject_assessment_marks' => [['id' => 5, 'marks' => 14]],
            ],
            'AttendaceModel' => [
                'student_attendances_check' => [['type' => 'Present']],
            ],
        ]);
        $controller = $this->makeExamController(Exam::class, $options);

        [$output, $thrown] = $this->invokeController($controller, 'getstudentlistforExam_backup');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getstudentlistforExam_backup success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Present', $decoded['data'][0]['attendance']);
        $this->assertSame(62, $decoded['data'][0]['main_subject_marks']);
        $this->assertSame(15, $decoded['data'][0]['practical_subject_marks']);
        $this->assertSame([['id' => 5, 'marks' => 14]], $decoded['data'][0]['assement_marks']);
    }

    public function testGetStudentListForCoscholasticReturnsStudentsAndMarks(): void
    {
        $options = $this->mergeOptions($this->options(), [
            'get' => [
                'class_id' => 4,
                'section_id' => 7,
                'exam_id' => 12,
                'session_id' => 2026,
                'CoScholastic_category_id' => 6,
            ],
            'ExamModel' => [
                'getstudentlistCoscholastic' => [
                    ['id' => 1, 'name' => 'Student One'],
                    ['id' => 2, 'name' => 'Student Two'],
                ],
                'getCoscholasticMarks' => [['grade' => 'A']],
                'getcoscholasticListByCategoryId' => [['id' => 6, 'title' => 'Discipline']],
            ],
        ]);
        $controller = $this->makeExamController(Exam::class, $options);

        [$output, $thrown] = $this->invokeController($controller, 'getstudentlistforCoscholastic');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getstudentlistforCoscholastic success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);
        $this->assertSame([['grade' => 'A']], $decoded['data'][0]['marks_data']);
    }

    public function testGetAdmitCardReturnsSuccessAndNoExamFound(): void
    {
        $success = $this->mergeOptions($this->options(), [
            'get' => [
                'class_id' => 4,
                'section_id' => 7,
                'exam_id' => 12,
            ],
            'ExamModel' => [
                'getexamDetail' => [['id' => 12, 'name' => 'Final Exam']],
                'getstudentlistbyclasssection' => [['student_id' => 8, 'name' => 'Student One']],
            ],
            'CommonModel' => [
                'fetch_all_table_new' => [['fk_branchID' => 1, 'room_no' => 1, 'subject_show' => 1]],
            ],
            'CommonModel_callbacks' => [
                'fetch_all_table_new' => static function (string $table, array $where) {
                    if ($table === 'fee_receipt_info') {
                        return [['fk_branchID' => $where['fk_branchID'], 'title' => 'Receipt']];
                    }
                    if ($table === 'admitcard_settings') {
                        return [['room_no' => 1, 'subject_show' => 1]];
                    }

                    return [];
                },
            ],
            'BranchModel' => [
                'genral_settings' => [['school_name' => 'ERP School']],
            ],
        ]);
        $controller = $this->makeExamController(Exam::class, $success);
        [$output, $thrown] = $this->invokeController($controller, 'getAdmitCard');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getAdmitCard success');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame([['school_name' => 'ERP School']], $decoded['general_setting']);
        $this->assertSame([['student_id' => 8, 'name' => 'Student One']], $decoded['student_details']);

        $notFound = $this->mergeOptions($this->options(), [
            'get' => [
                'class_id' => 4,
                'section_id' => 7,
                'exam_id' => 12,
            ],
            'ExamModel' => [
                'getexamDetail' => false,
            ],
        ]);
        $controller = $this->makeExamController(Exam::class, $notFound);
        [$output, $thrown] = $this->invokeController($controller, 'getAdmitCard');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getAdmitCard no exam');
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('No Exam found.', $decoded['msg']);
    }

    public function testUploadSignatureCoversInvalidMethodEmptyFileUploadFailureAndSuccess(): void
    {
        $invalidMethod = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]));
        [$output, $thrown] = $this->invokeController($invalidMethod, 'upload_signature', [], ['file' => ['name' => '']]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'upload_signature invalid method');
        $this->assertSame(400, $decoded['status']);

        $this->withTemporaryWorkingDirectory(function (): void {
            mkdir('uploads/branch', 0777, true);

            $emptyFileController = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
                'server' => ['REQUEST_METHOD' => 'POST'],
            ]));
            [$output, $thrown] = $this->invokeController($emptyFileController, 'upload_signature', [], ['file' => ['name' => '']]);
            $decoded = $this->assertJsonResponse($output, $thrown, 'upload_signature empty file');
            $this->assertSame('Success', $decoded['Status']);
            $this->assertSame([], $decoded['data']);
            $this->assertSame('something is wrong', $decoded['msg']);

            $uploadFailureController = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
                'server' => ['REQUEST_METHOD' => 'POST'],
                'upload_do_upload' => false,
            ]));
            [$output, $thrown] = $this->invokeController($uploadFailureController, 'upload_signature', [], ['file' => ['name' => 'sign.png']]);
            $this->assertNull($thrown);
            $this->assertStringStartsWith('error', $output);
            $this->assertStringContainsString('signature added successfully', $output);

            $uploadSuccessController = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
                'server' => ['REQUEST_METHOD' => 'POST'],
                'upload_do_upload' => true,
            ]));
            [$output, $thrown] = $this->invokeController($uploadSuccessController, 'upload_signature', [], ['file' => ['name' => 'sign.png']]);
            $decoded = $this->assertJsonResponse($output, $thrown, 'upload_signature success');
            $this->assertSame('Success', $decoded['Status']);
            $this->assertStringEndsWith('sign.png', $decoded['data']);
            $this->assertSame('signature added successfully', $decoded['msg']);
            $this->assertNotEmpty($uploadSuccessController->upload->initializedWith);
        });
    }

    public function testGetExamSettingTableCoversInvalidMethodNoDataAndInvalidPage(): void
    {
        $invalidMethod = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]));
        [$output, $thrown] = $this->invokeController($invalidMethod, 'getExamSettingTable');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getExamSettingTable invalid method');
        $this->assertSame(400, $decoded['status']);

        $noData = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'get' => ['page' => 1, 'per_page' => 10],
            'CommonModel' => ['getTotalRowsWithconduction' => 0],
        ]));
        [$output, $thrown] = $this->invokeController($noData, 'getExamSettingTable');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getExamSettingTable no data');
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);

        $invalidPage = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'get' => ['page' => 0, 'per_page' => 10],
            'CommonModel' => ['getTotalRowsWithconduction' => 20],
        ]));
        [$output, $thrown] = $this->invokeController($invalidPage, 'getExamSettingTable');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getExamSettingTable invalid page');
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg']);
    }

    public function testTempleteDetailsCoversInvalidMethodSuccessAndFailure(): void
    {
        $invalidMethod = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]));
        [$output, $thrown] = $this->invokeController($invalidMethod, 'templeteDetails');
        $decoded = $this->assertJsonResponse($output, $thrown, 'templeteDetails invalid method');
        $this->assertSame(400, $decoded['status']);

        $success = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'get' => ['studentId' => 88],
            'ExamModel' => ['templeteDetails' => [['id' => 1, 'title' => 'Template']]],
        ]));
        [$output, $thrown] = $this->invokeController($success, 'templeteDetails');
        $decoded = $this->assertJsonResponse($output, $thrown, 'templeteDetails success');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame([['id' => 1, 'title' => 'Template']], $decoded['data']);

        $failure = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'get' => ['studentId' => 88],
            'ExamModel' => ['templeteDetails' => false],
        ]));
        [$output, $thrown] = $this->invokeController($failure, 'templeteDetails');
        $decoded = $this->assertJsonResponse($output, $thrown, 'templeteDetails failure');
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('No Templated is Assigned', $decoded['message']);
    }

    public function testStudentExamRemarksCoversInvalidMethodSuccessAndFailure(): void
    {
        $invalidMethod = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]));
        [$output, $thrown] = $this->invokeController($invalidMethod, 'studentExamRemarks');
        $decoded = $this->assertJsonResponse($output, $thrown, 'studentExamRemarks invalid method');
        $this->assertSame(400, $decoded['status']);

        $post = [
            'studentId' => 77,
            'examId' => 12,
            'remarks' => 'Excellent',
            'date_1' => '2026-06-01',
            'attended_1' => 'Yes',
            'date_2' => '2026-06-02',
            'attended_2' => 'No',
            'date_3' => '2026-06-03',
            'attended_3' => 'Yes',
            'days_present' => 20,
            'working_days' => 22,
            'result' => 'Pass',
        ];

        $success = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => $post,
            'ExamModel' => ['studentExamRemarks' => true],
        ]));
        [$output, $thrown] = $this->invokeController($success, 'studentExamRemarks');
        $decoded = $this->assertJsonResponse($output, $thrown, 'studentExamRemarks success');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(77, $decoded['data']['fk_student_id']);
        $this->assertSame('Excellent', $decoded['data']['exam_remarks']);

        $failure = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => $post,
            'ExamModel' => ['studentExamRemarks' => false],
        ]));
        [$output, $thrown] = $this->invokeController($failure, 'studentExamRemarks');
        $decoded = $this->assertJsonResponse($output, $thrown, 'studentExamRemarks failure');
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('!ohh someting Went Wrong', $decoded['message']);
    }

    public function testAddExamgroupRejectsInvalidMethod(): void
    {
        $controller = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]));

        [$output, $thrown] = $this->invokeController($controller, 'addExamgroup');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addExamgroup invalid method');
        $this->assertSame(400, $decoded['status']);
    }

    public function testGetExamGrouplistCoversInvalidMethodSuccessAndFailure(): void
    {
        $invalidMethod = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]));
        [$output, $thrown] = $this->invokeController($invalidMethod, 'getExamGrouplist');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getExamGrouplist invalid method');
        $this->assertSame(400, $decoded['status']);

        $success = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'ExamModel' => ['getExamGrouplist' => [['id' => 1, 'title' => 'Main Group']]],
        ]));
        [$output, $thrown] = $this->invokeController($success, 'getExamGrouplist');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getExamGrouplist success');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame([['id' => 1, 'title' => 'Main Group']], $decoded['data']);

        $failure = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'ExamModel' => ['getExamGrouplist' => false],
        ]));
        [$output, $thrown] = $this->invokeController($failure, 'getExamGrouplist');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getExamGrouplist failure');
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('!ohh someting Went Wrong', $decoded['message']);
    }

    /**
     * @dataProvider simpleExamUpdateMethodsProvider
     */
    public function testSimpleExamUpdateMethodsCoverInvalidMethodAndFailure(string $method, array $get): void
    {
        $invalidMethod = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'get' => $get,
        ]));
        [$output, $thrown] = $this->invokeController($invalidMethod, $method);
        $decoded = $this->assertJsonResponse($output, $thrown, $method . ' invalid method');
        $this->assertSame(400, $decoded['status']);

        $failure = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'get' => $get,
            'CommonModel' => ['data_update' => false],
        ]));
        [$output, $thrown] = $this->invokeController($failure, $method);
        $decoded = $this->assertJsonResponse($output, $thrown, $method . ' failure');
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('!ohh someting Went Wrong', $decoded['message']);
    }

    /**
     * @dataProvider gradeAndExamTypeWriteProvider
     */
    public function testGradeAndExamTypeWriteMethodsCoverInvalidMethodValidationSuccessAndFailure(
        string $method,
        array $requiredInvalidPost,
        array $validPost,
        string $modelMethod,
        string $modelTable,
        $successReturn
    ): void {
        $invalidMethodController = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]));
        [$output, $thrown] = $this->invokeController($invalidMethodController, $method);
        $decoded = $this->assertJsonResponse($output, $thrown, $method . ' invalid method');
        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);

        $validationController = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => $requiredInvalidPost,
        ]));
        [$output, $thrown] = $this->invokeController($validationController, $method);
        $decoded = $this->assertJsonResponse($output, $thrown, $method . ' validation');
        $this->assertSame('failed', strtolower((string) $decoded['Status']));
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);
        $this->assertSame(0, count($validationController->CommonModel->calls));

        $successController = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => $validPost,
            'CommonModel' => [$modelMethod => $successReturn],
        ]));
        [$output, $thrown] = $this->invokeController($successController, $method);
        $decoded = $this->assertJsonResponse($output, $thrown, $method . ' success');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(1, count($successController->CommonModel->calls));
        $this->assertSame($modelMethod, $successController->CommonModel->calls[0][0]);
        $this->assertSame($modelTable, $successController->CommonModel->calls[0][1][0]);

        $failureController = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => $validPost,
            'CommonModel' => [$modelMethod => false],
        ]));
        [$output, $thrown] = $this->invokeController($failureController, $method);
        $decoded = $this->assertJsonResponse($output, $thrown, $method . ' failure');
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(PLEASE_TRY_AGAIN, $decoded['msg']);
    }

    /**
     * @dataProvider deleteMethodsProvider
     */
    public function testDeleteGradeFamilyMethodsCoverInvalidMethodSuccessAndFailure(
        string $method,
        int $id,
        string $expectedSuccessMessage,
        string $expectedFailureMessage
    ): void {
        $invalidMethodController = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]));
        [$output, $thrown] = $this->invokeController($invalidMethodController, $method, [$id]);
        $decoded = $this->assertJsonResponse($output, $thrown, $method . ' invalid method');
        $this->assertSame(400, $decoded['status']);

        $successController = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'DELETE'],
            'CommonModel' => ['data_remove' => ['deleted' => true]],
        ]));
        [$output, $thrown] = $this->invokeController($successController, $method, [$id]);
        $decoded = $this->assertJsonResponse($output, $thrown, $method . ' success');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame($expectedSuccessMessage, $decoded['msg']);
        $this->assertSame('data_remove', $successController->CommonModel->calls[0][0]);

        $failureController = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'DELETE'],
            'CommonModel' => ['data_remove' => false],
        ]));
        [$output, $thrown] = $this->invokeController($failureController, $method, [$id]);
        $decoded = $this->assertJsonResponse($output, $thrown, $method . ' failure');
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame($expectedFailureMessage, $decoded['msg']);
    }

    public function testGetGradeTableMethodsReturnPaginationPayloads(): void
    {
        $GLOBALS['exam_withpagination_callback'] = static function ($table, $condition, $page, $perPage) {
            return [
                'table' => $table,
                'condition' => $condition,
                'page' => $page,
                'per_page' => $perPage,
            ];
        };

        try {
            $gradeTable = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
                'get' => ['page' => 2, 'per_page' => 15],
            ]));
            [$output, $thrown] = $this->invokeController($gradeTable, 'getgradeTable');
            $decoded = $this->assertJsonResponse($output, $thrown, 'getgradeTable success');
            $this->assertSame('exam_grade', $decoded['table']);
            $this->assertSame(['fk_branchID' => 1], $decoded['condition']);
            $this->assertSame(2, $decoded['page']);

            $coscholasticTable = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
                'get' => ['page' => 1, 'per_page' => 20],
            ]));
            [$output, $thrown] = $this->invokeController($coscholasticTable, 'getgradeTableCoScholastic');
            $decoded = $this->assertJsonResponse($output, $thrown, 'getgradeTableCoScholastic success');
            $this->assertSame('gradecoscholastic', $decoded['table']);
            $this->assertSame(20, $decoded['per_page']);
        } finally {
            unset($GLOBALS['exam_withpagination_callback'], $GLOBALS['exam_withpagination_result']);
        }
    }

    public function testGetExamtypeTableReturnsPaginationPayload(): void
    {
        $GLOBALS['exam_withpagination_result'] = [
            'Status' => 'Success',
            'data' => [['id' => 1, 'type_name' => 'Final']],
        ];

        try {
            $controller = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
                'get' => ['page' => 3, 'per_page' => 25],
            ]));
            [$output, $thrown] = $this->invokeController($controller, 'getExamtypeTable');
            $decoded = $this->assertJsonResponse($output, $thrown, 'getExamtypeTable success');
            $this->assertSame('Success', $decoded['Status']);
            $this->assertSame('Final', $decoded['data'][0]['type_name']);
        } finally {
            unset($GLOBALS['exam_withpagination_callback'], $GLOBALS['exam_withpagination_result']);
        }
    }

    public function testGradeAndExamTypeReadMethodsHandleNoDataWithoutExit(): void
    {
        $gradeById = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'get' => ['id' => 9],
            'CommonModel' => ['showalldata' => false],
        ]));
        [$output, $thrown] = $this->invokeController($gradeById, 'getGradeDatabyID');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getGradeDatabyID no data');
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);

        $coGradeById = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'get' => ['id' => 11],
            'CommonModel' => ['showalldata' => false],
        ]));
        [$output, $thrown] = $this->invokeController($coGradeById, 'getCoScholasticGradeDatabyID');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getCoScholasticGradeDatabyID no data');
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('No data found', $decoded['msg']);

        $examTypeById = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'get' => ['id' => 5],
            'CommonModel' => ['getdatabyID' => false],
        ]));
        [$output, $thrown] = $this->invokeController($examTypeById, 'getExamtypebyID');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getExamtypebyID no data');
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('No data found', $decoded['msg']);
    }

    public function testDropdownMethodsReturnEmptyArraysWithoutExit(): void
    {
        $gradeDropdown = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'CommonModel' => ['getdropdown' => false],
        ]));
        [$output, $thrown] = $this->invokeController($gradeDropdown, 'gradeDropdown');
        $decoded = $this->assertJsonResponse($output, $thrown, 'gradeDropdown empty');
        $this->assertSame([], $decoded);

        $coDropdown = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'CommonModel' => ['getdropdown' => false],
        ]));
        [$output, $thrown] = $this->invokeController($coDropdown, 'gradeDropdownCoScholastic');
        $decoded = $this->assertJsonResponse($output, $thrown, 'gradeDropdownCoScholastic empty');
        $this->assertSame([], $decoded);

        $examTypeDropdown = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'ExamModel' => ['examdropdownexam_type' => false],
        ]));
        [$output, $thrown] = $this->invokeController($examTypeDropdown, 'getExamTypeDropdown');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getExamTypeDropdown empty');
        $this->assertSame([], $decoded);
    }

    public function testGenrateMarksheetInvokesExpectedModelCalls(): void
    {
        $options = $this->mergeOptions($this->options(), [
            'get' => ['exam_id' => 12, 'class_id' => 4, 'section_id' => 7],
            'ExamModel_callbacks' => [
                'getexamAllStudentList' => static fn () => [
                    ['student_id' => 101],
                    ['student_id' => 102],
                ],
                'genratemarkExam' => static fn (int $branchID, int $examId, int $classId, int $sectionId, int $studentId, string $type) => [
                    'student_id' => $studentId,
                    'type' => $type,
                ],
            ],
            'StudentModel_callbacks' => [
                'studentDetailsMarksheet' => static fn (int $studentId) => ['student_id' => $studentId],
            ],
        ]);
        $controller = $this->makeExamController(Exam::class, $options);

        [$output, $thrown] = $this->invokeController($controller, 'genratemarksheet');

        $this->assertNull($thrown);
        $this->assertSame('', $output);
        $examCalls = array_column($controller->ExamModel->calls, 0);
        $studentCalls = array_column($controller->StudentModel->calls, 0);
        $this->assertSame(['getexamAllStudentList', 'genratemarkExam', 'genratemarkExam', 'genratemarkExam', 'genratemarkExam'], $examCalls);
        $this->assertSame(['studentDetailsMarksheet', 'studentDetailsMarksheet'], $studentCalls);
    }

    public function testClassRoomWriteMethodsCoverInvalidMethodSuccessAndFailure(): void
    {
        $addInvalid = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]));
        [$output, $thrown] = $this->invokeController($addInvalid, 'addClassRoom');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addClassRoom invalid method');
        $this->assertSame(400, $decoded['status']);

        $addSuccess = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => ['class_room' => 'Room A'],
            'CommonModel' => ['data_insert' => 1],
        ]));
        [$output, $thrown] = $this->invokeController($addSuccess, 'addClassRoom');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addClassRoom success');
        $this->assertSame('Success', $decoded['Status']);

        $addFailure = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => ['class_room' => 'Room A'],
            'CommonModel' => ['data_insert' => false],
        ]));
        [$output, $thrown] = $this->invokeController($addFailure, 'addClassRoom');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addClassRoom failure');
        $this->assertSame('Failed', $decoded['Status']);

        $editInvalid = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]));
        [$output, $thrown] = $this->invokeController($editInvalid, 'editClassRoom');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editClassRoom invalid method');
        $this->assertSame(400, $decoded['status']);

        $editSuccess = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => ['class_room' => 'Room B', 'id' => 4],
            'CommonModel' => ['data_update' => true],
        ]));
        [$output, $thrown] = $this->invokeController($editSuccess, 'editClassRoom');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editClassRoom success');
        $this->assertSame('Success', $decoded['Status']);

        $editFailure = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => ['class_room' => 'Room B', 'id' => 4],
            'CommonModel' => ['data_update' => false],
        ]));
        [$output, $thrown] = $this->invokeController($editFailure, 'editClassRoom');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editClassRoom failure');
        $this->assertSame('Failed', $decoded['Status']);
    }

    public function testClassRoomListLookupDropdownAndExamDropdownNewCoverCoreBranches(): void
    {
        $GLOBALS['exam_withpagination_result'] = ['Status' => 'Success', 'data' => [['id' => 1, 'class_room' => 'A']]];

        try {
            $list = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
                'get' => ['page' => 1, 'per_page' => 10],
            ]));
            [$output, $thrown] = $this->invokeController($list, 'listClassRoom');
            $decoded = $this->assertJsonResponse($output, $thrown, 'listClassRoom success');
            $this->assertSame('Success', $decoded['Status']);

            $listInvalid = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
                'server' => ['REQUEST_METHOD' => 'POST'],
            ]));
            [$output, $thrown] = $this->invokeController($listInvalid, 'listClassRoom');
            $decoded = $this->assertJsonResponse($output, $thrown, 'listClassRoom invalid method');
            $this->assertSame(400, $decoded['status']);
        } finally {
            unset($GLOBALS['exam_withpagination_result']);
        }

        $byId = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'get' => ['id' => 5],
            'CommonModel' => ['fetch_all_table_new' => [['id' => 5, 'class_room' => 'Lab']]],
        ]));
        [$output, $thrown] = $this->invokeController($byId, 'listClassRoomById');
        $decoded = $this->assertJsonResponse($output, $thrown, 'listClassRoomById success');
        $this->assertSame('Success', $decoded['Status']);

        $byIdFailure = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'get' => ['id' => 5],
            'CommonModel' => ['fetch_all_table_new' => false],
        ]));
        [$output, $thrown] = $this->invokeController($byIdFailure, 'listClassRoomById');
        $decoded = $this->assertJsonResponse($output, $thrown, 'listClassRoomById failure');
        $this->assertSame('Failed', $decoded['Status']);

        $roomDropdown = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'CommonModel' => ['commonDropdown' => [['value' => 1, 'label' => 'Room A']]],
        ]));
        [$output, $thrown] = $this->invokeController($roomDropdown, 'roomDropdown');
        $decoded = $this->assertJsonResponse($output, $thrown, 'roomDropdown success');
        $this->assertSame([['value' => 1, 'label' => 'Room A']], $decoded);

        $roomDropdownEmpty = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'CommonModel' => ['commonDropdown' => false],
        ]));
        [$output, $thrown] = $this->invokeController($roomDropdownEmpty, 'roomDropdown');
        $decoded = $this->assertJsonResponse($output, $thrown, 'roomDropdown empty');
        $this->assertSame([], $decoded);

        $examDropdown = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'get' => ['class_id' => 4],
            'ExamModel' => ['getExamdropdown' => [['value' => 11, 'label' => 'Exam A']]],
        ]));
        [$output, $thrown] = $this->invokeController($examDropdown, 'examDropdown_new');
        $decoded = $this->assertJsonResponse($output, $thrown, 'examDropdown_new success');
        $this->assertSame([['value' => 11, 'label' => 'Exam A']], $decoded);

        $examDropdownEmpty = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'get' => ['class_id' => 4],
            'ExamModel' => ['getExamdropdown' => false],
        ]));
        [$output, $thrown] = $this->invokeController($examDropdownEmpty, 'examDropdown_new');
        $decoded = $this->assertJsonResponse($output, $thrown, 'examDropdown_new empty');
        $this->assertSame([], $decoded);
    }

    public function testRemoveClassRoomMethodsCoverInvalidMethodSuccessAndFailure(): void
    {
        $removeInvalid = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]));
        [$output, $thrown] = $this->invokeController($removeInvalid, 'removeClassRoom', [5]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'removeClassRoom invalid method');
        $this->assertSame(400, $decoded['status']);

        $removeSuccess = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'DELETE'],
            'CommonModel' => ['data_remove' => ['deleted' => true]],
        ]));
        [$output, $thrown] = $this->invokeController($removeSuccess, 'removeClassRoom', [5]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'removeClassRoom success');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Product removed Successfully', $decoded['msg']);

        $removeFailure = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'DELETE'],
            'CommonModel' => ['data_remove' => false],
        ]));
        [$output, $thrown] = $this->invokeController($removeFailure, 'removeClassRoom', [5]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'removeClassRoom failure');
        $this->assertSame('Failed', $decoded['Status']);

        $removeExamInvalid = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]));
        [$output, $thrown] = $this->invokeController($removeExamInvalid, 'remove_exam_class_room', [7]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'remove_exam_class_room invalid method');
        $this->assertSame(400, $decoded['status']);

        $removeExamSuccess = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'DELETE'],
            'CommonModel' => ['data_remove' => ['deleted' => true]],
        ]));
        [$output, $thrown] = $this->invokeController($removeExamSuccess, 'remove_exam_class_room', [7]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'remove_exam_class_room success');
        $this->assertSame('Success', $decoded['Status']);

        $removeExamFailure = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'DELETE'],
            'CommonModel' => ['data_remove' => false],
        ]));
        [$output, $thrown] = $this->invokeController($removeExamFailure, 'remove_exam_class_room', [7]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'remove_exam_class_room failure');
        $this->assertSame('Failed', $decoded['Status']);
    }

    public function testAssignClassRoomGetClassRoomDataAndAdmitCardSettingsCoverCoreBranches(): void
    {
        $assignInvalid = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]));
        [$output, $thrown] = $this->invokeController($assignInvalid, 'assignClassRoom');
        $decoded = $this->assertJsonResponse($output, $thrown, 'assignClassRoom invalid method');
        $this->assertSame(400, $decoded['status']);

        $assignRequired = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => ['class_id' => '', 'exam_id' => '', 'data' => '[]'],
        ]));
        [$output, $thrown] = $this->invokeController($assignRequired, 'assignClassRoom');
        $decoded = $this->assertJsonResponse($output, $thrown, 'assignClassRoom required fields');
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('!ohh Required Fields', $decoded['message']);

        $assignSuccess = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => [
                'class_id' => 4,
                'exam_id' => 12,
                'data' => json_encode([['section_id' => 2, 'room_id' => 9]], JSON_THROW_ON_ERROR),
            ],
            'ExamModel' => ['assignClassRoom' => true],
        ]));
        [$output, $thrown] = $this->invokeController($assignSuccess, 'assignClassRoom');
        $decoded = $this->assertJsonResponse($output, $thrown, 'assignClassRoom success');
        $this->assertSame('Success', $decoded['Status']);

        $assignFailure = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => [
                'class_id' => 4,
                'exam_id' => 12,
                'data' => json_encode([['section_id' => 2, 'room_id' => 9]], JSON_THROW_ON_ERROR),
            ],
            'ExamModel' => ['assignClassRoom' => false],
        ]));
        [$output, $thrown] = $this->invokeController($assignFailure, 'assignClassRoom');
        $decoded = $this->assertJsonResponse($output, $thrown, 'assignClassRoom failure');
        $this->assertSame('Failed', $decoded['Status']);

        $classRoomDataInvalid = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]));
        [$output, $thrown] = $this->invokeController($classRoomDataInvalid, 'getClassRoomdata');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getClassRoomdata invalid method');
        $this->assertSame(400, $decoded['status']);

        $classRoomDataSuccess = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'get' => ['class_id' => 4, 'exam_id' => 12],
            'ExamModel' => ['getClassRoomdata' => [['section_id' => 2, 'room_id' => 9]]],
        ]));
        [$output, $thrown] = $this->invokeController($classRoomDataSuccess, 'getClassRoomdata');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getClassRoomdata success');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame([['section_id' => 2, 'room_id' => 9]], $decoded['data']);

        $updateInvalid = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]));
        [$output, $thrown] = $this->invokeController($updateInvalid, 'updateAdmitCardSettings');
        $decoded = $this->assertJsonResponse($output, $thrown, 'updateAdmitCardSettings invalid method');
        $this->assertSame(400, $decoded['status']);

        $post = [
            'subject_show' => 1,
            'room_no' => 1,
            'roll_no_convert' => 0,
            'ic_signature' => 1,
            'invigilator_signature' => 1,
            'student_photo' => 1,
            'student_address' => 1,
        ];
        $updateSuccess = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => $post,
            'CommonModel' => ['dataupdateInsert' => true],
        ]));
        [$output, $thrown] = $this->invokeController($updateSuccess, 'updateAdmitCardSettings');
        $decoded = $this->assertJsonResponse($output, $thrown, 'updateAdmitCardSettings success');
        $this->assertSame('Success', $decoded['Status']);

        $updateFailure = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => $post,
            'CommonModel' => ['dataupdateInsert' => false],
        ]));
        [$output, $thrown] = $this->invokeController($updateFailure, 'updateAdmitCardSettings');
        $decoded = $this->assertJsonResponse($output, $thrown, 'updateAdmitCardSettings failure');
        $this->assertSame('Failed', $decoded['Status']);

        $getSuccess = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'CommonModel' => ['fetch_all_table_new' => [['subject_show' => 1, 'room_no' => 1]]],
        ]));
        [$output, $thrown] = $this->invokeController($getSuccess, 'getAdmitCardSettings');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getAdmitCardSettings success');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(1, $decoded['data']);

        $getEmpty = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'CommonModel' => ['fetch_all_table_new' => false],
        ]));
        [$output, $thrown] = $this->invokeController($getEmpty, 'getAdmitCardSettings');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getAdmitCardSettings empty');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
    }

    public function testReportCardSettingCoversInvalidMethodAndSilentSuccess(): void
    {
        $reportCardInvalid = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]));
        [$output, $thrown] = $this->invokeController($reportCardInvalid, 'reportCardSetting');
        $decoded = $this->assertJsonResponse($output, $thrown, 'reportCardSetting invalid method');
        $this->assertSame(400, $decoded['status']);

        $reportCardSuccess = $this->makeExamController(Exam::class, $this->mergeOptions($this->options(), [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => [
                'fk_template_id' => 1,
                'assessment_type' => 'Exam_wise',
                'student_pic' => 1,
                'class_teacher_sign' => 1,
                'Exam_ic' => 1,
                'principal' => 1,
                'principal_stamp' => 1,
                'attendance' => 1,
                'parent_meeting' => 1,
                'remakrs' => 1,
                'exam_instruction' => 1,
                'unit_test' => 1,
                'pass_fail' => 1,
                'co_scholastic_area' => 1,
                'minor_sub_marks_type' => 1,
                'water_marks' => 1,
            ],
        ]));
        [$output, $thrown] = $this->invokeController($reportCardSuccess, 'reportCardSetting');
        $this->assertNull($thrown);
        $this->assertSame('', $output);
    }

    /**
     * @dataProvider subprocessProvider
     */
    public function testExitHeavyMethodsViaSubprocess(
        string $method,
        array $options,
        array $expected,
        array $args = []
    ): void {
        $output = $this->runExamSubprocess(array_merge($options, [
            'method' => $method,
            'args' => $args,
        ]));
        $decoded = json_decode($output, true);

        $this->assertIsArray($decoded, $method . ' should return JSON. Output: ' . $output);
        if ($this->isListArray($expected)) {
            $this->assertSame($expected, $decoded);
            return;
        }
        foreach ($expected as $key => $value) {
            $this->assertSame($value, $decoded[$key]);
        }
    }

    public static function simpleExamUpdateMethodsProvider(): array
    {
        return [
            'examSlUpdate' => ['examSlUpdate', ['id' => 10, 'slno' => 3]],
            'examSubjectGroup' => ['examSubjectGroup', ['id' => 10, 'group_id' => 7]],
            'examisMainadditional' => ['examisMainadditional', ['id' => 10, 'main_additional' => 'Main']],
        ];
    }

    public static function gradeAndExamTypeWriteProvider(): array
    {
        return [
            'addGrade' => [
                'addGrade',
                ['grade' => '', 'marktoo' => '', 'markfrom' => '', 'remark' => 'x'],
                ['grade' => 'A', 'marktoo' => 100, 'markfrom' => 90, 'remark' => 'Excellent'],
                'data_insert',
                'exam_grade',
                51,
            ],
            'addGradeCoScholastic' => [
                'addGradeCoScholastic',
                ['grade' => '', 'remark' => 'x'],
                ['grade' => 'A+', 'remark' => 'Excellent'],
                'data_insert',
                'gradecoscholastic',
                61,
            ],
            'editGrade' => [
                'editGrade',
                ['grade' => '', 'markfrom' => '', 'marktoo' => '', 'id' => 4, 'remark' => 'x'],
                ['grade' => 'B', 'markfrom' => 70, 'marktoo' => 79, 'id' => 4, 'remark' => 'Good'],
                'data_update',
                'exam_grade',
                true,
            ],
            'editGradeCoScholastic' => [
                'editGradeCoScholastic',
                ['grade' => '', 'id' => 8, 'remark' => 'x'],
                ['grade' => 'B+', 'id' => 8, 'remark' => 'Good'],
                'data_update',
                'gradecoscholastic',
                true,
            ],
            'addExamType' => [
                'addExamType',
                ['title' => '', 'remark' => 'x'],
                ['title' => 'Final', 'remark' => 'Important'],
                'data_insert',
                'exam_type',
                71,
            ],
            'editExamtype' => [
                'editExamtype',
                ['title' => '', 'remark' => 'x', 'id' => 3],
                ['title' => 'Mid Term', 'remark' => 'Updated', 'id' => 3],
                'data_update',
                'exam_type',
                true,
            ],
        ];
    }

    public static function deleteMethodsProvider(): array
    {
        return [
            'deleteGrade' => ['deleteGrade', 5, DELETE_SUCCESSFULL, PLEASE_TRY_AGAIN],
            'deleteGradeCoScholastic' => ['deleteGradeCoScholastic', 7, 'Data deleted Successfully', 'sorry please try again'],
        ];
    }

    public static function subprocessProvider(): array
    {
        $base = [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 1, 'branchID' => 1, 'active_session' => 2026],
            'ExamModel' => [],
            'CommonModel' => [],
            'BranchModel' => [],
            'AttendaceModel' => [],
            'StudentModel' => [],
            'AcademyModel' => [],
        ];

        return [
            'addExamSchedule jwt failure' => [
                'addExamSchedule',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                    'jwtExceptionMessage' => 'invalid token',
                    'post' => ['exam_name' => 'X', 'class_id' => 1, 'schedule' => [], 'section_id' => [1]],
                ]),
                ['status' => false, 'message' => 'invalid token'],
            ],
            'examlist success' => [
                'examlist',
                array_replace_recursive($base, [
                    'get' => ['page' => 1, 'per_page' => 10],
                    'CommonModel' => ['getTotalRowsWithconduction' => 2],
                    'ExamModel_callbacks' => [
                        'examtableList' => static fn () => [['id' => 20, 'name' => 'Final Exam']],
                        'getSectionByExamIdNew' => static fn () => [['id' => 7, 'section' => 'A']],
                        'getExamScheduleNew' => static fn () => [['subject' => 'Math']],
                    ],
                ]),
                ['Status' => 'Success'],
            ],
            'examlist jwt failure' => [
                'examlist',
                array_replace_recursive($base, [
                    'get' => ['page' => 1, 'per_page' => 10],
                    'jwtExceptionMessage' => 'bad token',
                ]),
                ['status' => false, 'message' => INVALID_TOKEN],
            ],
            'getExamData bad request' => [
                'getExamData',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                ]),
                ['status' => 400, 'message' => BAD_REQUEST],
            ],
            'getExamData success' => [
                'getExamData',
                array_replace_recursive($base, [
                    'get' => ['id' => 5],
                    'ExamModel' => ['getExamlist' => [['id' => 5, 'name' => 'Quarterly']]],
                ]),
                ['Status' => 'Success'],
            ],
            'getExamData jwt failure' => [
                'getExamData',
                array_replace_recursive($base, [
                    'get' => ['id' => 5],
                    'jwtExceptionMessage' => 'token failed',
                ]),
                ['status' => false, 'message' => 'token failed'],
            ],
            'classdropdown success' => [
                'classdropdown',
                array_replace_recursive($base, [
                    'AcademyModel' => ['classdropdownlist' => [['value' => 1, 'label' => 'Class 1']]],
                ]),
                [0 => ['value' => 1, 'label' => 'Class 1']],
            ],
            'classdropdown jwt failure' => [
                'classdropdown',
                array_replace_recursive($base, [
                    'jwtExceptionMessage' => 'invalid token',
                ]),
                ['status' => false, 'message' => 'invalid token'],
            ],
            'addexamMarks invalid method' => [
                'addexamMarks',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'GET'],
                ]),
                ['status' => 400, 'message' => BAD_REQUEST],
            ],
            'addexamMarks final exam success' => [
                'addexamMarks',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                    'get' => ['isFinalExam' => 'true'],
                    'post' => ['assessment_type' => 'Exam_wise', 'rows' => [['id' => 1]]],
                    'ExamModel' => ['addfinalexamMarks' => true],
                ]),
                ['Status' => 'Success'],
            ],
            'addexamMarks exam wise success' => [
                'addexamMarks',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                    'get' => ['isFinalExam' => 'false'],
                    'post' => ['assessment_type' => 'Exam_wise', 'rows' => [['id' => 1]]],
                    'ExamModel' => ['addexamMarks' => true],
                ]),
                ['Status' => 'Success'],
            ],
            'addexamMarks subject wise failure' => [
                'addexamMarks',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                    'get' => ['isFinalExam' => 'false'],
                    'post' => ['assessment_type' => 'subject_wise', 'rows' => [['id' => 1]]],
                    'ExamModel' => ['addexamMarkssubjectwiseAssement' => false],
                ]),
                ['Status' => 'Failed'],
            ],
            'addexamMarks jwt failure' => [
                'addexamMarks',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                    'get' => ['isFinalExam' => 'false'],
                    'post' => ['assessment_type' => 'Exam_wise'],
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => 'jwt failed'],
            ],
            'assignCoscholasticMarks invalid method' => [
                'assignCoscholasticMarks',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'GET'],
                ]),
                ['status' => 400, 'message' => BAD_REQUEST],
            ],
            'assignCoscholasticMarks missing field' => [
                'assignCoscholasticMarks',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                    'post' => [
                        'fk_co_scholasticarea_id' => [['student_id' => 1, 'grade' => 'A']],
                        'examdetails' => json_encode(['class_id' => '', 'exam_id' => ''], JSON_THROW_ON_ERROR),
                    ],
                ]),
                ['Status' => 'failed'],
            ],
            'assignCoscholasticMarks success' => [
                'assignCoscholasticMarks',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                    'post' => [
                        'fk_co_scholasticarea_id' => [['student_id' => 1, 'grade' => 'A']],
                        'examdetails' => json_encode(['class_id' => 4, 'exam_id' => 12], JSON_THROW_ON_ERROR),
                    ],
                    'ExamModel' => ['assignCoscholasticMarks' => true],
                ]),
                ['Status' => 'Success'],
            ],
            'assignCoscholasticMarks failure' => [
                'assignCoscholasticMarks',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                    'post' => [
                        'fk_co_scholasticarea_id' => [['student_id' => 1, 'grade' => 'A']],
                        'examdetails' => json_encode(['class_id' => 4, 'exam_id' => 12], JSON_THROW_ON_ERROR),
                    ],
                    'ExamModel' => ['assignCoscholasticMarks' => false],
                ]),
                ['Status' => 'Failed'],
            ],
            'assignCoscholasticMarks jwt failure' => [
                'assignCoscholasticMarks',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                    'jwtExceptionMessage' => 'jwt failed',
                    'post' => [
                        'fk_co_scholasticarea_id' => [['student_id' => 1, 'grade' => 'A']],
                        'examdetails' => json_encode(['class_id' => 4, 'exam_id' => 12], JSON_THROW_ON_ERROR),
                    ],
                ]),
                ['status' => false, 'message' => 'jwt failed'],
            ],
            'getExamTypeBYExamId invalid method' => [
                'getExamTypeBYExamId',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                ]),
                ['status' => 400, 'message' => BAD_REQUEST],
            ],
            'getExamTypeBYExamId success' => [
                'getExamTypeBYExamId',
                array_replace_recursive($base, [
                    'get' => ['exam_id' => 12],
                    'ExamModel' => ['getExamTypeBYExamId' => [['id' => 2, 'title' => 'Mid']]],
                ]),
                [0 => ['id' => 2, 'title' => 'Mid']],
            ],
            'getExamTypeBYExamId jwt failure' => [
                'getExamTypeBYExamId',
                array_replace_recursive($base, [
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => INVALID_TOKEN],
            ],
            'getstudentlistforExam invalid method' => [
                'getstudentlistforExam',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                ]),
                ['status' => 400, 'message' => BAD_REQUEST],
            ],
            'getstudentlistforExam jwt failure' => [
                'getstudentlistforExam',
                array_replace_recursive($base, [
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => INVALID_TOKEN],
            ],
            'getstudentlistforExam_backup invalid method' => [
                'getstudentlistforExam_backup',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                ]),
                ['status' => 400, 'message' => BAD_REQUEST],
            ],
            'getstudentlistforCoscholastic invalid method' => [
                'getstudentlistforCoscholastic',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                ]),
                ['status' => 400, 'message' => BAD_REQUEST],
            ],
            'getAdmitCard invalid method' => [
                'getAdmitCard',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                ]),
                ['status' => 400, 'message' => BAD_REQUEST],
            ],
            'getAdmitCard jwt failure' => [
                'getAdmitCard',
                array_replace_recursive($base, [
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => 'jwt failed'],
            ],
            'addGrade jwt failure' => [
                'addGrade',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                    'post' => ['grade' => 'A', 'markfrom' => 90, 'marktoo' => 100, 'remark' => 'x'],
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => 'jwt failed'],
            ],
            'addGradeCoScholastic jwt failure' => [
                'addGradeCoScholastic',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                    'post' => ['grade' => 'A', 'remark' => 'x'],
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => 'jwt failed'],
            ],
            'editGrade jwt failure' => [
                'editGrade',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                    'post' => ['id' => 3, 'grade' => 'A', 'markfrom' => 90, 'marktoo' => 100, 'remark' => 'x'],
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => 'jwt failed'],
            ],
            'editGradeCoScholastic jwt failure' => [
                'editGradeCoScholastic',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                    'post' => ['id' => 3, 'grade' => 'A', 'remark' => 'x'],
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => 'jwt failed'],
            ],
            'getGradeDatabyID invalid method' => [
                'getGradeDatabyID',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                ]),
                ['status' => 400, 'message' => BAD_REQUEST],
            ],
            'getGradeDatabyID success' => [
                'getGradeDatabyID',
                array_replace_recursive($base, [
                    'get' => ['id' => 9],
                    'CommonModel' => ['showalldata' => [['id' => 9, 'grade_title' => 'A']]],
                ]),
                [0 => ['id' => 9, 'grade_title' => 'A']],
            ],
            'getGradeDatabyID jwt failure' => [
                'getGradeDatabyID',
                array_replace_recursive($base, [
                    'get' => ['id' => 9],
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => 'jwt failed'],
            ],
            'getCoScholasticGradeDatabyID invalid method' => [
                'getCoScholasticGradeDatabyID',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                ]),
                ['status' => 400, 'message' => BAD_REQUEST],
            ],
            'getCoScholasticGradeDatabyID success' => [
                'getCoScholasticGradeDatabyID',
                array_replace_recursive($base, [
                    'get' => ['id' => 11],
                    'CommonModel' => ['showalldata' => [['id' => 11, 'grade_title' => 'A+']]],
                ]),
                [0 => ['id' => 11, 'grade_title' => 'A+']],
            ],
            'getCoScholasticGradeDatabyID jwt failure' => [
                'getCoScholasticGradeDatabyID',
                array_replace_recursive($base, [
                    'get' => ['id' => 11],
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => 'jwt failed'],
            ],
            'gradeDropdown invalid method' => [
                'gradeDropdown',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                ]),
                ['status' => 400, 'message' => BAD_REQUEST],
            ],
            'gradeDropdown success' => [
                'gradeDropdown',
                array_replace_recursive($base, [
                    'CommonModel' => ['getdropdown' => [['id' => 1, 'grade_title' => 'A']]],
                ]),
                [0 => ['id' => 1, 'grade_title' => 'A']],
            ],
            'gradeDropdown jwt failure' => [
                'gradeDropdown',
                array_replace_recursive($base, [
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => 'jwt failed'],
            ],
            'gradeDropdownCoScholastic invalid method' => [
                'gradeDropdownCoScholastic',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                ]),
                ['status' => 400, 'message' => BAD_REQUEST],
            ],
            'gradeDropdownCoScholastic success' => [
                'gradeDropdownCoScholastic',
                array_replace_recursive($base, [
                    'CommonModel' => ['getdropdown' => [['id' => 2, 'grade_title' => 'B']]],
                ]),
                [0 => ['id' => 2, 'grade_title' => 'B']],
            ],
            'gradeDropdownCoScholastic jwt failure' => [
                'gradeDropdownCoScholastic',
                array_replace_recursive($base, [
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => 'jwt failed'],
            ],
            'getgradeTable invalid method' => [
                'getgradeTable',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                ]),
                ['status' => 400, 'message' => BAD_REQUEST],
            ],
            'getgradeTableCoScholastic invalid method' => [
                'getgradeTableCoScholastic',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                ]),
                ['status' => 400, 'message' => BAD_REQUEST],
            ],
            'addExamType jwt failure' => [
                'addExamType',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                    'post' => ['title' => 'Final', 'remark' => 'x'],
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => 'jwt failed'],
            ],
            'getExamtypeTable invalid method' => [
                'getExamtypeTable',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                ]),
                ['status' => 400, 'message' => BAD_REQUEST],
            ],
            'getExamtypeTable jwt failure' => [
                'getExamtypeTable',
                array_replace_recursive($base, [
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => INVALID_TOKEN],
            ],
            'editExamtype jwt failure' => [
                'editExamtype',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                    'post' => ['id' => 4, 'title' => 'Final', 'remark' => 'x'],
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => 'jwt failed'],
            ],
            'deleteExamType invalid method' => [
                'deleteExamType',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'GET'],
                ]),
                ['status' => 400, 'message' => BAD_REQUEST],
                [5],
            ],
            'deleteExamType jwt failure' => [
                'deleteExamType',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'DELETE'],
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => 'jwt failed'],
                [5],
            ],
            'getExamTypeDropdown invalid method' => [
                'getExamTypeDropdown',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                ]),
                ['status' => 400, 'message' => BAD_REQUEST],
            ],
            'getExamTypeDropdown success' => [
                'getExamTypeDropdown',
                array_replace_recursive($base, [
                    'ExamModel' => ['examdropdownexam_type' => [['id' => 1, 'label' => 'Final']]],
                ]),
                [0 => ['id' => 1, 'label' => 'Final']],
            ],
            'getExamTypeDropdown jwt failure' => [
                'getExamTypeDropdown',
                array_replace_recursive($base, [
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => 'jwt failed'],
            ],
            'getExamtypebyID invalid method' => [
                'getExamtypebyID',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                ]),
                ['status' => 400, 'message' => BAD_REQUEST],
            ],
            'getExamtypebyID success' => [
                'getExamtypebyID',
                array_replace_recursive($base, [
                    'get' => ['id' => 5],
                    'CommonModel' => ['getdatabyID' => [['id' => 5, 'type_name' => 'Final']]],
                ]),
                [0 => ['id' => 5, 'type_name' => 'Final']],
            ],
            'getExamtypebyID jwt failure' => [
                'getExamtypebyID',
                array_replace_recursive($base, [
                    'get' => ['id' => 5],
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => 'jwt failed'],
            ],
            'genratemarksheet invalid method' => [
                'genratemarksheet',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                ]),
                ['status' => 400, 'message' => BAD_REQUEST],
            ],
            'genratemarksheet jwt failure' => [
                'genratemarksheet',
                array_replace_recursive($base, [
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => 'jwt failed'],
            ],
            'getClassforAssignMarksSheetType invalid method' => [
                'getClassforAssignMarksSheetType',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                ]),
                ['status' => 400, 'message' => BAD_REQUEST],
            ],
            'getClassforAssignMarksSheetType jwt failure' => [
                'getClassforAssignMarksSheetType',
                array_replace_recursive($base, [
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => 'jwt failed'],
            ],
            'assign_marksheetClass invalid method' => [
                'assign_marksheetClass',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'GET'],
                ]),
                ['status' => 400, 'message' => BAD_REQUEST],
            ],
            'assign_marksheetClass success' => [
                'assign_marksheetClass',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                    'post' => ['class_id' => [4, 5], 'marksheet_name' => 'Template 1'],
                    'CommonModel' => ['data_insert' => 1],
                ]),
                ['Status' => 'Success'],
            ],
            'assign_marksheetClass failure' => [
                'assign_marksheetClass',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                    'post' => ['class_id' => [4], 'marksheet_name' => 'Template 1'],
                    'CommonModel' => ['data_insert' => false],
                ]),
                ['Status' => 'Failed'],
            ],
            'assign_marksheetClass jwt failure' => [
                'assign_marksheetClass',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                    'post' => ['class_id' => [4], 'marksheet_name' => 'Template 1'],
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => 'jwt failed'],
            ],
            'ClassforAssignMarksSheetType invalid method' => [
                'ClassforAssignMarksSheetType',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                ]),
                ['status' => 400, 'message' => BAD_REQUEST],
            ],
            'ClassforAssignMarksSheetType success' => [
                'ClassforAssignMarksSheetType',
                array_replace_recursive($base, [
                    'ExamModel' => ['ClassforAssignMarksSheetType' => [['value' => 4, 'label' => 'Class 4']]],
                ]),
                [0 => ['value' => 4, 'label' => 'Class 4']],
            ],
            'ClassforAssignMarksSheetType jwt failure' => [
                'ClassforAssignMarksSheetType',
                array_replace_recursive($base, [
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => 'jwt failed'],
            ],
            'updateExamInstraction invalid method' => [
                'updateExamInstraction',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'GET'],
                ]),
                ['status' => 400, 'message' => BAD_REQUEST],
            ],
            'updateExamInstraction jwt failure' => [
                'updateExamInstraction',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => 'jwt failed'],
            ],
            'getExamInstraction invalid method' => [
                'getExamInstraction',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                ]),
                ['status' => 400, 'message' => BAD_REQUEST],
            ],
            'getExamInstraction success' => [
                'getExamInstraction',
                array_replace_recursive($base, [
                    'get' => ['exam_id' => 12],
                    'CommonModel' => ['fetch_all_table_new' => [['id' => 12, 'instruction' => 'Be on time']]],
                ]),
                ['Status' => 'Success'],
            ],
            'getExamInstraction jwt failure' => [
                'getExamInstraction',
                array_replace_recursive($base, [
                    'get' => ['exam_id' => 12],
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => 'jwt failed'],
            ],
        ];
    }

    /**
     * @dataProvider remainingSubprocessProvider
     */
    public function testRemainingExitHeavyMethodsViaSubprocess(
        string $method,
        array $options,
        array $expected,
        array $args = []
    ): void {
        $output = $this->runExamSubprocess(array_merge($options, [
            'method' => $method,
            'args' => $args,
        ]));
        $decoded = json_decode($output, true);

        $this->assertIsArray($decoded, $method . ' should return JSON. Output: ' . $output);
        if ($this->isListArray($expected)) {
            $this->assertSame($expected, $decoded);
            return;
        }
        foreach ($expected as $key => $value) {
            $this->assertSame($value, $decoded[$key]);
        }
    }

    public static function remainingSubprocessProvider(): array
    {
        $base = [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 1, 'branchID' => 1, 'active_session' => 2026],
            'ExamModel' => [],
            'CommonModel' => [],
            'BranchModel' => [],
            'AttendaceModel' => [],
            'StudentModel' => [],
            'AcademyModel' => [],
        ];

        return [
            'addExamSetting invalid method' => [
                'addExamSetting',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'GET'],
                ]),
                ['status' => 400, 'message' => BAD_REQUEST],
            ],
            'addExamSetting required fields' => [
                'addExamSetting',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                ]),
                ['Status' => 'failed', 'msg' => 'please enter all required field'],
            ],
            'getExamSettingTable success' => [
                'getExamSettingTable',
                array_replace_recursive($base, [
                    'get' => ['page' => 1, 'per_page' => 10],
                    'CommonModel' => ['getTotalRowsWithconduction' => 1],
                    'ExamModel_callbacks' => [
                        'examtableList' => static fn () => [['id' => 12, 'class_id' => 4]],
                        'getExamSettingTableData' => static fn () => [['section_id' => 2]],
                    ],
                    'AcademyModel' => [
                        'searchsectionoftheClass' => [['value' => 2, 'label' => 'A']],
                    ],
                ]),
                ['Status' => 'Success'],
            ],
            'getExamSettingTable jwt failure' => [
                'getExamSettingTable',
                array_replace_recursive($base, [
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => INVALID_TOKEN],
            ],
            'templeteDetails jwt failure' => [
                'templeteDetails',
                array_replace_recursive($base, [
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => INVALID_TOKEN],
            ],
            'studentExamRemarks jwt failure' => [
                'studentExamRemarks',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => INVALID_TOKEN],
            ],
            'addExamgroup jwt failure' => [
                'addExamgroup',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => INVALID_TOKEN],
            ],
            'getExamGrouplist jwt failure' => [
                'getExamGrouplist',
                array_replace_recursive($base, [
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => INVALID_TOKEN],
            ],
            'examSlUpdate jwt failure' => [
                'examSlUpdate',
                array_replace_recursive($base, [
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => INVALID_TOKEN],
            ],
            'examSubjectGroup jwt failure' => [
                'examSubjectGroup',
                array_replace_recursive($base, [
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => INVALID_TOKEN],
            ],
            'examisMainadditional jwt failure' => [
                'examisMainadditional',
                array_replace_recursive($base, [
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => INVALID_TOKEN],
            ],
            'addClassRoom jwt failure' => [
                'addClassRoom',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => INVALID_TOKEN],
            ],
            'editClassRoom jwt failure' => [
                'editClassRoom',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => INVALID_TOKEN],
            ],
            'listClassRoom jwt failure' => [
                'listClassRoom',
                array_replace_recursive($base, [
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => INVALID_TOKEN],
            ],
            'listClassRoomById jwt failure' => [
                'listClassRoomById',
                array_replace_recursive($base, [
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => INVALID_TOKEN],
            ],
            'removeClassRoom jwt failure' => [
                'removeClassRoom',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'DELETE'],
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => 'jwt failed'],
                [5],
            ],
            'assignClassRoom jwt failure' => [
                'assignClassRoom',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => 'jwt failed'],
            ],
            'getClassRoomdata jwt failure' => [
                'getClassRoomdata',
                array_replace_recursive($base, [
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => 'jwt failed'],
            ],
            'roomDropdown jwt failure' => [
                'roomDropdown',
                array_replace_recursive($base, [
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => INVALID_TOKEN],
            ],
            'examDropdown_new jwt failure' => [
                'examDropdown_new',
                array_replace_recursive($base, [
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => INVALID_TOKEN],
            ],
            'remove_exam_class_room jwt failure' => [
                'remove_exam_class_room',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'DELETE'],
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => 'jwt failed'],
                [7],
            ],
            'reportCardSetting jwt failure' => [
                'reportCardSetting',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => 'jwt failed'],
            ],
            'updateAdmitCardSettings jwt failure' => [
                'updateAdmitCardSettings',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => 'jwt failed'],
            ],
            'getAdmitCardSettings invalid method' => [
                'getAdmitCardSettings',
                array_replace_recursive($base, [
                    'server' => ['REQUEST_METHOD' => 'POST'],
                ]),
                ['status' => 400, 'message' => BAD_REQUEST],
            ],
            'getAdmitCardSettings jwt failure' => [
                'getAdmitCardSettings',
                array_replace_recursive($base, [
                    'jwtExceptionMessage' => 'jwt failed',
                ]),
                ['status' => false, 'message' => 'jwt failed'],
            ],
        ];
    }

    private function options(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 1, 'branchID' => 1, 'active_session' => 2026],
            'ExamModel' => ['editExamSchedule' => true],
            'CommonModel' => [],
            'BranchModel' => [],
            'AttendaceModel' => [],
            'StudentModel' => [],
            'AcademyModel' => [],
        ];
    }

    private function runExamSubprocess(array $options): string
    {
        $payload = base64_encode((string) json_encode($options, JSON_THROW_ON_ERROR));
        $command = escapeshellarg(PHP_BINARY)
            . ' '
            . escapeshellarg('E:\\xampp\\htdocs\\easy_erp_multi_jwt\\tests\\Support\\ExamControllerRunner.php')
            . ' '
            . escapeshellarg($payload);

        $output = shell_exec($command);
        $this->assertNotNull($output, 'Subprocess did not return output.');

        return trim((string) $output);
    }

    private function withTemporaryWorkingDirectory(callable $callback): void
    {
        $original = getcwd();
        $temp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'exam-upload-' . uniqid('', true);
        mkdir($temp, 0777, true);
        chdir($temp);

        try {
            $callback();
        } finally {
            $_FILES = [];
            if ($original !== false) {
                chdir($original);
            }
        }
    }

    private function isListArray(array $value): bool
    {
        return array_keys($value) === range(0, count($value) - 1);
    }
}
