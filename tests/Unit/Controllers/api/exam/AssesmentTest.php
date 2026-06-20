<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseExamControllerTest.php';
require_once APPPATH . 'controllers/api/exam/Assesment.php';

final class AssesmentTest extends BaseExamControllerTest
{
    public static function invalidMethodProvider(): array
    {
        return [
            ['addAssesment', 'GET', []],
            ['cloneAssesment', 'GET', []],
            ['editAssesment', 'GET', []],
            ['getAssesmentTable', 'POST', []],
            ['getAssesmentDatabyID', 'POST', []],
            ['getAssesmentDropDown', 'POST', []],
            ['deleteAssesment', 'GET', [77]],
            ['assesmentDropdown', 'POST', []],
        ];
    }

    /**
     * @dataProvider invalidMethodProvider
     */
    public function testInvalidRequestMethodsReturnBadRequest(string $method, string $requestMethod, array $args): void
    {
        [$decoded] = $this->invokeAssesment($method, [
            'server' => ['REQUEST_METHOD' => $requestMethod],
        ], $args);

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeExamController(Assesment::class, $this->baseOptions());

        $this->assertInstanceOf(Assesment::class, $controller);
        $this->assertNotNull($controller->ExamModel);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->objOfJwt);
    }

    public function testAddAssesmentCreatesExamWiseAssessment(): void
    {
        [$decoded] = $this->invokeAssesment('addAssesment');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(ASSESMENT_ADD_SUCCESSFULL, $decoded['msg']);
        $this->assertSame('Mid Term Assessment', $decoded['data']['name']);
    }

    public function testAddAssesmentCreatesSubjectWiseAssessment(): void
    {
        [$decoded] = $this->invokeAssesment('addAssesment', [
            'post' => [
                'assessment_type' => 'Subject_wise',
                'skill_title' => ['Knowledge', 'Presentation'],
                'skills' => ['Draws diagrams', 'Explains concepts'],
                'full_marks' => 50,
                'name' => 'Subject Assessment',
                'exam_id' => 13,
            ],
        ]);

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Assesment Added Succesfully', $decoded['msg']);
    }

    public function testAddAssesmentHandlesDuplicateUnauthorizedAndException(): void
    {
        [$decoded] = $this->invokeAssesment('addAssesment', [
            'ExamModel' => ['addAssesment' => false],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(PLEASE_TRY_AGAIN, $decoded['msg']);

        [$decoded] = $this->invokeAssesment('addAssesment', [
            'jwtExceptionMessage' => 'assessment token failed',
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('assessment token failed', $decoded['message']);

        [$decoded] = $this->invokeAssesment('addAssesment', [
            'ExamModel_throws' => ['addAssesment' => 'assessment insert failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('assessment insert failed', $decoded['message']);
    }

    public function testAddAssesmentCoversEmployeeRoleAndSubjectWiseFailure(): void
    {
        [$decoded] = $this->invokeAssesment('addAssesment', [
            'jwtData' => ['role' => 'employee', 'ID' => 8, 'branchID' => 15, 'active_session' => 2025],
            'post' => [
                'assessment_type' => 'Subject_wise',
                'skill_title' => ['Knowledge'],
                'skills' => ['Explains concepts'],
                'full_marks' => 25,
                'name' => 'Subject Assessment',
                'exam_id' => 13,
            ],
            'ExamModel' => ['addAssesmentSubjectWise' => false],
        ]);

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(PLEASE_TRY_AGAIN, $decoded['msg']);
    }

    public function testCloneAssesmentCreatesExamWiseAndSubjectWiseCopies(): void
    {
        [$decoded] = $this->invokeAssesment('cloneAssesment');
        $this->assertSame('Success', $decoded['Status']);

        [$decoded] = $this->invokeAssesment('cloneAssesment', [
            'post' => [
                'previous_exam_id' => 9,
                'assessment_type' => 'Subject_wise',
                'exam_id' => 13,
                'full_marks' => 100,
                'name' => 'Cloned Subject Assessment',
            ],
        ]);
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testCloneAssesmentHandlesFailureAndException(): void
    {
        [$decoded] = $this->invokeAssesment('cloneAssesment', [
            'ExamModel' => ['cloneAssesmentExamWise' => false],
        ]);
        $this->assertSame('Failed', $decoded['Status']);

        [$decoded] = $this->invokeAssesment('cloneAssesment', [
            'ExamModel_throws' => ['cloneAssesmentExamWise' => 'assessment clone failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('assessment clone failed', $decoded['message']);
    }

    public function testCloneAssesmentCoversEmployeeRoleAndSubjectWiseFailure(): void
    {
        [$decoded] = $this->invokeAssesment('cloneAssesment', [
            'jwtData' => ['role' => 'employee', 'ID' => 8, 'branchID' => 15, 'active_session' => 2025],
            'post' => [
                'previous_exam_id' => 9,
                'assessment_type' => 'Subject_wise',
                'exam_id' => 13,
                'full_marks' => 100,
                'name' => 'Cloned Subject Assessment',
            ],
            'ExamModel' => ['cloneAssesmentSubjectWise' => false],
        ]);

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(PLEASE_TRY_AGAIN, $decoded['msg']);
    }

    public function testEditAssesmentValidatesRequiredFieldsAndEmptyPayload(): void
    {
        [$decoded] = $this->invokeAssesment('editAssesment', [
            'post' => [],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);

        [$decoded] = $this->invokeAssesment('editAssesment', [
            'post' => [
                'id' => '',
                'name' => '',
                'assessment_type' => 'Exam_wise',
            ],
        ]);
        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);
    }

    public function testEditAssesmentUpdatesExamWiseRecords(): void
    {
        [$decoded, $controller] = $this->invokeAssesment('editAssesment', [
            'post' => [
                'id' => 77,
                'name' => 'Updated Assessment',
                'assessment_type' => 'Exam_wise',
                'delete_id' => '31,32',
                'assessment' => [
                    ['id' => 21, 'type' => 'Written', 'marks' => 30],
                    ['id' => null, 'type' => 'Project', 'marks' => 20],
                ],
            ],
        ]);

        $this->assertSame('Success', $decoded['Status']);
        $commonCalls = $controller->CommonModel->calls;
        $this->assertSame('data_remove_where_in', $commonCalls[1][0]);
        $this->assertSame('31,32', implode(',', $commonCalls[1][1][2]));
    }

    public function testEditAssesmentUpdatesSubjectWiseSkillsAndHandlesFailure(): void
    {
        [$decoded] = $this->invokeAssesment('editAssesment', [
            'post' => [
                'id' => 77,
                'name' => 'Updated Subject Assessment',
                'assessment_type' => 'Subject_wise',
                'skills_updated' => json_encode([['id' => 1, 'title' => 'Knowledge']], JSON_THROW_ON_ERROR),
                'skills_addnew' => json_encode([['title' => 'Presentation']], JSON_THROW_ON_ERROR),
                'skills_deleted' => json_encode([5], JSON_THROW_ON_ERROR),
            ],
        ]);
        $this->assertSame('Success', $decoded['Status']);

        [$decoded] = $this->invokeAssesment('editAssesment', [
            'post' => [
                'id' => 77,
                'name' => 'Updated Subject Assessment',
                'assessment_type' => 'Subject_wise',
                'skills_updated' => json_encode([], JSON_THROW_ON_ERROR),
                'skills_addnew' => json_encode([], JSON_THROW_ON_ERROR),
                'skills_deleted' => json_encode([], JSON_THROW_ON_ERROR),
            ],
            'ExamModel' => ['updatesubjectWiseSkill' => false],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
    }

    public function testEditAssesmentCoversEmployeeRoleWithoutAssessmentPayload(): void
    {
        [$decoded] = $this->invokeAssesment('editAssesment', [
            'jwtData' => ['role' => 'employee', 'ID' => 8, 'branchID' => 15, 'active_session' => 2025],
            'post' => [
                'id' => 77,
                'name' => 'Updated Assessment',
                'assessment_type' => 'Exam_wise',
                'assessment' => null,
                'delete_id' => '',
            ],
        ]);

        $this->assertSame('Success', $decoded['Status']);
    }

    public function testEditAssesmentHandlesJwtFailureAndDatabaseException(): void
    {
        [$decoded] = $this->invokeAssesment('editAssesment', [
            'jwtExceptionMessage' => 'edit token failed',
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('edit token failed', $decoded['message']);

        [$decoded] = $this->invokeAssesment('editAssesment', [
            'CommonModel_throws' => ['data_update' => 'assessment update failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('assessment update failed', $decoded['message']);
    }

    public function testGetAssesmentTableReturnsNestedAssessmentList(): void
    {
        [$decoded] = $this->invokeAssesment('getAssesmentTable', [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);
        $this->assertSame(1, $decoded['data'][0]['children'][0]['id']);
        $this->assertSame('Communication', $decoded['data'][1]['children'][0]['skill']);
    }

    public function testGetAssesmentTableHandlesNoDataAndInvalidToken(): void
    {
        [$decoded] = $this->invokeAssesment('getAssesmentTable', [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'ExamModel' => ['getAssesmentlist' => false],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('No data found', $decoded['msg']);

        [$decoded] = $this->invokeAssesment('getAssesmentTable', [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'ExamModel_throws' => ['getAssesmentlist' => 'assessment list failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame(INVALID_TOKEN, $decoded['message']);
    }

    public function testGetAssesmentTableCoversEmployeeRole(): void
    {
        [$decoded] = $this->invokeAssesment('getAssesmentTable', [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'jwtData' => ['role' => 'employee', 'ID' => 8, 'branchID' => 15, 'active_session' => 2025],
        ]);

        $this->assertSame('Success', $decoded['Status']);
    }

    public function testGetAssesmentDataByIdReturnsExamWiseAndSubjectWiseDetails(): void
    {
        [$decoded] = $this->invokeAssesment('getAssesmentDatabyID', [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);
        $this->assertCount(1, $decoded['data'][0]['assessment']);
        $this->assertCount(1, $decoded['data'][1]['assessment']);
    }

    public function testGetAssesmentDataByIdHandlesInvalidIdAndException(): void
    {
        [$decoded] = $this->invokeAssesment('getAssesmentDatabyID', [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'ExamModel' => ['getAssesmentbyID' => false],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);

        [$decoded] = $this->invokeAssesment('getAssesmentDatabyID', [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'ExamModel_throws' => ['getAssesmentbyID' => 'assessment details failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('assessment details failed', $decoded['message']);
    }

    public function testGetAssesmentDataByIdCoversEmployeeRole(): void
    {
        [$decoded] = $this->invokeAssesment('getAssesmentDatabyID', [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'jwtData' => ['role' => 'employee', 'ID' => 8, 'branchID' => 15, 'active_session' => 2025],
        ]);

        $this->assertSame('Success', $decoded['Status']);
    }

    public function testGetAssesmentDropDownReturnsDataAndNoData(): void
    {
        [$decoded] = $this->invokeAssesment('getAssesmentDropDown', [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);
        $this->assertSame('MCQ', $decoded[0]['label']);

        [$decoded] = $this->invokeAssesment('getAssesmentDropDown', [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'ExamModel' => ['getAssesmentbyID' => false],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testGetAssesmentDropDownHandlesEmptyDropdownAndException(): void
    {
        [$decoded] = $this->invokeAssesment('getAssesmentDropDown', [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'ExamModel' => [
                'getAssesmentbyID' => [[
                    'id' => 77,
                    'assessment_type' => 'Exam_wise',
                ]],
                'getAssesmentDropDown' => false,
            ],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);

        [$decoded] = $this->invokeAssesment('getAssesmentDropDown', [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'ExamModel_throws' => ['getAssesmentbyID' => 'assessment dropdown failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('assessment dropdown failed', $decoded['message']);
    }

    public function testGetAssesmentDropDownCoversEmployeeRole(): void
    {
        [$decoded] = $this->invokeAssesment('getAssesmentDropDown', [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'jwtData' => ['role' => 'employee', 'ID' => 8, 'branchID' => 15, 'active_session' => 2025],
        ]);

        $this->assertSame('MCQ', $decoded[0]['label']);
    }

    public function testDeleteAssesmentRemovesAssessmentAndChildren(): void
    {
        [$decoded] = $this->invokeAssesment('deleteAssesment', [
            'server' => ['REQUEST_METHOD' => 'DELETE'],
        ], [77]);

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Data deleted Successfully', $decoded['msg']);
    }

    public function testDeleteAssesmentHandlesInvalidIdAndException(): void
    {
        [$decoded] = $this->invokeAssesment('deleteAssesment', [
            'server' => ['REQUEST_METHOD' => 'DELETE'],
            'CommonModel_callbacks' => [
                'data_remove' => static function (string $table) {
                    return $table === 'assesment' ? false : true;
                },
            ],
        ], [77]);
        $this->assertSame('Failed', $decoded['Status']);

        [$decoded] = $this->invokeAssesment('deleteAssesment', [
            'server' => ['REQUEST_METHOD' => 'DELETE'],
            'jwtExceptionMessage' => 'delete token failed',
        ], [77]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('delete token failed', $decoded['message']);
    }

    public function testDeleteAssesmentHandlesChildDeleteFailure(): void
    {
        [$decoded] = $this->invokeAssesment('deleteAssesment', [
            'server' => ['REQUEST_METHOD' => 'DELETE'],
            'CommonModel_callbacks' => [
                'data_remove' => static function (string $table) {
                    return $table === 'assesment';
                },
            ],
        ], [77]);

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('sorry please try again', $decoded['msg']);
    }

    public function testAssesmentDropdownReturnsListAndJwtFailure(): void
    {
        [$decoded] = $this->invokeAssesment('assesmentDropdown', [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);
        $this->assertSame('Final Assessment', $decoded[0]['name']);

        [$decoded] = $this->invokeAssesment('assesmentDropdown', [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'jwtExceptionMessage' => 'dropdown token failed',
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('dropdown token failed', $decoded['message']);
    }

    public function testAssesmentDropdownCoversEmployeeRole(): void
    {
        [$decoded] = $this->invokeAssesment('assesmentDropdown', [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'jwtData' => ['role' => 'employee', 'ID' => 8, 'branchID' => 15, 'active_session' => 2025],
        ]);

        $this->assertSame('Final Assessment', $decoded[0]['name']);
    }

    private function invokeAssesment(string $method, array $overrides = [], array $args = []): array
    {
        $options = $this->mergeOptions($this->baseOptions(), $overrides);
        $controller = $this->makeExamController(Assesment::class, $options);
        [$output, $thrown] = $this->invokeController($controller, $method, $args);
        $decoded = $this->assertJsonResponse($output, $thrown, $method);

        return [$decoded, $controller, $output, $thrown];
    }

    private function baseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer exam-token'],
            'get' => [
                'id' => 77,
            ],
            'post' => [
                'id' => 77,
                'name' => 'Mid Term Assessment',
                'assessment' => [
                    ['id' => 21, 'type' => 'Written', 'marks' => 30],
                    ['id' => null, 'type' => 'Practical', 'marks' => 20],
                ],
                'assessment_type' => 'Exam_wise',
                'skills' => ['Reads fluently'],
                'skill_title' => ['Reading'],
                'exam_id' => 13,
                'previous_exam_id' => 9,
                'full_marks' => 100,
                'delete_id' => '',
                'skills_updated' => json_encode([], JSON_THROW_ON_ERROR),
                'skills_addnew' => json_encode([], JSON_THROW_ON_ERROR),
                'skills_deleted' => json_encode([], JSON_THROW_ON_ERROR),
            ],
            'jwtData' => ['role' => 'school', 'ID' => 5, 'branchID' => 5, 'active_session' => 2025],
            'ExamModel' => [
                'addAssesment' => true,
                'addAssesmentSubjectWise' => true,
                'cloneAssesmentExamWise' => true,
                'cloneAssesmentSubjectWise' => true,
                'updatesubjectWiseSkill' => true,
                'getAssesmentlist' => [
                    ['id' => 77, 'assessment_type' => 'Exam_wise', 'name' => 'Mid Term Assessment'],
                    ['id' => 88, 'assessment_type' => 'Subject_wise', 'name' => 'Subject Assessment'],
                ],
                'getAssesmenttypelist' => [
                    ['id' => 1, 'title' => 'Written', 'max_marks' => 30],
                ],
                'getSubjectAssement' => [
                    ['id' => 2, 'skill' => 'Communication', 'max_marks' => 20],
                ],
                'getAssesmentbyID' => [
                    ['id' => 77, 'assessment_type' => 'Exam_wise', 'name' => 'Mid Term Assessment'],
                    ['id' => 88, 'assessment_type' => 'Subject_wise', 'name' => 'Subject Assessment'],
                ],
                'getAssesmentDropDown' => [
                    ['value' => 1, 'label' => 'MCQ'],
                ],
                'assesmentDropdown' => [
                    ['id' => 77, 'name' => 'Final Assessment'],
                ],
            ],
            'CommonModel' => [
                'data_update' => true,
                'data_insert' => 301,
                'data_remove' => true,
                'data_remove_where_in' => true,
            ],
        ];
    }
}
