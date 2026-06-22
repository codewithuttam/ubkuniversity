<?php
declare(strict_types=1);

require_once __DIR__ . '/../../Support/BaseModelTestCase.php';
require_once __DIR__ . '/../../Support/MockFactories/ExamModelDbFactory.php';
require_once APPPATH . 'models/ExamModel.php';

final class ExamModelTest extends BaseModelTestCase
{
    public function testConstructLoadsDatabaseConnection(): void
    {
        [$model, $db, $loader] = $this->makeModel();

        $this->assertInstanceOf(ExamModel::class, $model);
        $this->assertSame($db, $model->db);
        $this->assertSame(1, $loader->databaseCalls);
    }

    public function testCheckExistingExamCoversFoundEmptyAndException(): void
    {
        [$model] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 1, 'result_array' => [['id' => 15]]],
                ['num_rows' => 0, 'result_array' => []],
            ],
        ]);

        $this->assertTrue($model->checkExistingExam(3, 2, 8, 4));
        $this->assertFalse($model->checkExistingExam(3, 2, 8, 99));

        [$exceptionModel] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'existing exam lookup failed',
        ]);

        try {
            $exceptionModel->checkExistingExam(3, 2, 8, 4);
            $this->fail('Expected exception was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('existing exam lookup failed', $e->getMessage());
        }
    }

    /**
     * @dataProvider directResultMethodProvider
     */
    public function testDirectResultMethodsReturnRowsEmptyNullAndExceptions(string $method, array $args): void
    {
        $rows = [['id' => 1, 'label' => 'Midterm']];

        [$foundModel] = $this->makeModel([
            'get' => ['result_array' => $rows],
        ]);
        $this->assertSame($rows, $foundModel->{$method}(...$args));

        [$emptyModel] = $this->makeModel([
            'get' => ['result_array' => []],
        ]);
        $this->assertSame([], $emptyModel->{$method}(...$args));

        [$nullModel] = $this->makeModel([
            'get' => ['result_array' => null],
        ]);
        $this->assertNull($nullModel->{$method}(...$args));

        [$exceptionModel] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => $method . ' failed',
        ]);

        try {
            $exceptionModel->{$method}(...$args);
            $this->fail('Expected exception was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame($method . ' failed', $e->getMessage());
        }
    }

    /**
     * @dataProvider falseableLookupMethodProvider
     */
    public function testFalseableLookupMethodsCoverFoundEmptyNullAndExceptions(
        string $method,
        array $args,
        $foundPayload,
        $foundExpected,
        $emptyExpected,
        $nullExpected
    ): void {
        [$foundModel] = $this->makeModel([
            'get' => $foundPayload,
        ]);
        $this->assertSame($foundExpected, $foundModel->{$method}(...$args));

        [$emptyModel] = $this->makeModel([
            'get' => ['num_rows' => 0, 'result_array' => [], 'row_array' => []],
        ]);
        $this->assertSame($emptyExpected, $emptyModel->{$method}(...$args));

        [$nullModel] = $this->makeModel([
            'get' => ['num_rows' => 1, 'result_array' => null, 'row_array' => null],
        ]);
        $this->assertSame($nullExpected, $nullModel->{$method}(...$args));

        [$exceptionModel] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => $method . ' failed',
        ]);

        try {
            $exceptionModel->{$method}(...$args);
            $this->fail('Expected exception was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame($method . ' failed', $e->getMessage());
        }
    }

    public function testGetclassReturnsValueOrZeroAndCanThrowException(): void
    {
        [$model] = $this->makeModel([
            'get_sequence' => [
                ['row_array' => ['class' => 'Class 10']],
                ['row_array' => []],
                ['row_array' => null],
            ],
        ]);

        $this->assertSame('Class 10', $model->getclass(5));
        $this->assertSame(0, $model->getclass(404));
        $this->assertSame(0, $model->getclass(-1));

        [$exceptionModel] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'getclass failed',
        ]);

        try {
            $exceptionModel->getclass(5);
            $this->fail('Expected exception was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('getclass failed', $e->getMessage());
        }
    }

    public function testGetstudentReturnsIdsFalseAndExceptions(): void
    {
        [$model] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 2, 'result_array' => [['id' => 7], ['id' => 9]]],
                ['num_rows' => 0, 'result_array' => []],
                ['num_rows' => 0, 'result_array' => null],
            ],
        ]);

        $this->assertSame([7, 9], $model->getstudent(4, 6, 2, 8));
        $this->assertFalse($model->getstudent(4, 6, 2, 8));
        $this->assertFalse($model->getstudent(4, 6, 2, ''));

        [$exceptionModel] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'getstudent failed',
        ]);

        try {
            $exceptionModel->getstudent(4, 6, 2, 8);
            $this->fail('Expected exception was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('getstudent failed', $e->getMessage());
        }
    }

    public function testStudentListByClassSectionAddsSchedulesAndFiltersNotAssignedSubjects(): void
    {
        [$model, $db] = $this->makeModel([
            'get_sequence' => [
                ['result_array' => [
                    ['student_id' => 10, 'firstname' => 'Alice', 'class_room' => 'A-1'],
                    ['student_id' => 11, 'firstname' => 'Bob', 'class_room' => 'A-2'],
                ]],
                ['result_array' => [
                    ['fk_student_id' => 10, 'subject_id' => 5],
                ]],
                ['result_array' => [
                    ['subjects_id' => 4, 'subject' => 'English'],
                    ['subjects_id' => 5, 'subject' => 'Math'],
                ]],
            ],
        ]);

        $result = $model->getstudentlistbyclasssection(6, 4, 12, 'Yes', 8, 1);

        $this->assertCount(2, $result);
        $this->assertSame([['subjects_id' => 4, 'subject' => 'English']], $result[0]['exam_schedules']);
        $this->assertCount(2, $result[1]['exam_schedules']);
        $this->assertContains('where_in', $this->callNames($db));

        [$plainModel] = $this->makeModel([
            'get' => ['result_array' => [['student_id' => 99, 'firstname' => 'Plain']]],
        ]);
        $plain = $plainModel->getstudentlistbyclasssection(6, 4, 12, 'No', 8, 0);
        $this->assertSame([['student_id' => 99, 'firstname' => 'Plain']], $plain);

        [$exceptionModel] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'student list failed',
        ]);

        try {
            $exceptionModel->getstudentlistbyclasssection(6, 4, 12, 'No', 8, 0);
            $this->fail('Expected exception was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('student list failed', $e->getMessage());
        }
    }

    public function testStudentListByClassSectionExamResultAggregatesMarksAndAssessmentTotals(): void
    {
        [$model, $db] = $this->makeModel([
            'get_sequence' => [
                ['result_array' => [[
                    'student_id' => 10,
                    'full_name' => 'Alice Smith',
                    'class_id' => 6,
                    'section_id' => 4,
                    'student_session_id' => 33,
                    'class_db_id' => 6,
                    'class' => 'Class 6',
                ]]],
                ['result_array' => [[
                    'id' => 22,
                    'exam_id' => 12,
                    'subjects_id' => 5,
                    'sl_no' => 1,
                    'is_main_additional' => 'main',
                    'subject' => 'Math',
                    'subject_type' => 'Core',
                    'is_practical' => 'yes',
                    'is_theory' => 'yes',
                    'subject_code' => 'MTH',
                    'assessment_id' => 77,
                ]]],
                ['result_array' => [[
                    'etm_id' => 111,
                    'exam_marks' => '45',
                    'practical_marks' => '20',
                    'subject_id' => 5,
                    'status' => 'Present',
                    'practical_attendance' => 'Present',
                ]]],
                ['result_array' => [[
                    'etm_id' => 111,
                    'total_marks' => '14.5',
                    'total_fullmarks' => '20',
                ]]],
            ],
        ]);

        $result = $model->getstudentlistbyclasssectionExamResult(2, 10, 6, 4, 12, 8);

        $this->assertSame('Alice Smith', $result['student_Data']['full_name']);
        $this->assertSame(45.0, $result['data'][0]['theory_subject_marks']);
        $this->assertSame(20.0, $result['data'][0]['practical_subject_marks']);
        $this->assertSame(14.5, $result['data'][0]['total_assessment_marks']);
        $this->assertSame(20.0, $result['data'][0]['total_assessment_fullmarks']);
        $this->assertContains('where_in', $this->callNames($db));

        [$emptyScheduleModel] = $this->makeModel([
            'get_sequence' => [
                ['result_array' => [[
                    'student_id' => 10,
                    'full_name' => 'Alice Smith',
                    'class_id' => 6,
                    'section_id' => 4,
                    'student_session_id' => 33,
                    'class_db_id' => 6,
                    'class' => 'Class 6',
                ]]],
                ['result_array' => []],
            ],
        ]);

        $emptyResult = $emptyScheduleModel->getstudentlistbyclasssectionExamResult(2, 10, 6, 4, 12, 8);
        $this->assertSame([], $emptyResult['data']);

        [$exceptionModel] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'student exam result failed',
        ]);

        try {
            $exceptionModel->getstudentlistbyclasssectionExamResult(2, 10, 6, 4, 12, 8);
            $this->fail('Expected exception was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('student exam result failed', $e->getMessage());
        }
    }

    public function testScheduleUpdateAndDeleteMethodsHandleTransactions(): void
    {
        $schedule = $this->buildSchedulePayload();

        [$scheduleModel, $scheduleDb] = $this->makeModel([
            'insert_id' => 55,
            'trans_status' => true,
        ]);
        $this->assertTrue($scheduleModel->scheduleExam(6, ['name' => 'Half Yearly'], $schedule, 2, 8, [4, 5]));
        $this->assertSame(3, $scheduleDb->insertCalls);
        $this->assertSame(1, $scheduleDb->transCommitCalls);

        [$scheduleFailModel, $scheduleFailDb] = $this->makeModel([
            'insert_id' => 55,
            'trans_status' => false,
        ]);
        $this->assertFalse($scheduleFailModel->scheduleExam(6, ['name' => 'Half Yearly'], $schedule, 2, 8, [4, 5]));
        $this->assertSame(1, $scheduleFailDb->transRollbackCalls);

        [$updateModel, $updateDb] = $this->makeModel([
            'trans_status' => true,
        ]);
        $this->assertTrue($updateModel->updatescheduleExam(12, 6, ['name' => 'Updated'], $schedule, 2, 8, [4, 5]));
        $this->assertSame(1, $updateDb->deleteCalls);
        $this->assertGreaterThanOrEqual(2, $updateDb->insertCalls);
        $this->assertSame(1, $updateDb->updateCalls);

        [$updateFailModel, $updateFailDb] = $this->makeModel([
            'trans_status' => false,
        ]);
        $this->assertFalse($updateFailModel->updatescheduleExam(12, 6, ['name' => 'Updated'], $schedule, 2, 8, [4, 5]));
        $this->assertSame(1, $updateFailDb->transRollbackCalls);

        [$deleteModel, $deleteDb] = $this->makeModel([
            'trans_status' => true,
        ]);
        $this->assertTrue($deleteModel->deleteexamdata(12));
        $this->assertSame(2, $deleteDb->deleteCalls);

        [$deleteFailModel, $deleteFailDb] = $this->makeModel([
            'trans_status' => false,
        ]);
        $this->assertFalse($deleteFailModel->deleteexamdata(12));
        $this->assertSame(1, $deleteFailDb->transRollbackCalls);
    }

    public function testAssessmentCrudAndCloneMethodsHandleSuccessFallbackAndRollback(): void
    {
        [$addModel, $addDb] = $this->makeModel([
            'insert_id' => 91,
            'trans_status' => true,
        ]);
        $this->assertTrue($addModel->addAssesment(
            ['fk_exam_id' => 12, 'name' => 'Rubric'],
            [['type' => 'Quiz', 'marks' => 10], ['type' => 'Project', 'marks' => 20]]
        ));
        $this->assertSame(3, $addDb->insertCalls);

        [$subjectWiseModel, $subjectWiseDb] = $this->makeModel([
            'insert_id_sequence' => [70, 701, 702],
            'trans_status' => true,
        ]);
        $this->assertTrue($subjectWiseModel->addAssesmentSubjectWise(
            ['fk_exam_id' => 12, 'name' => 'Language Skills'],
            [5 => 'English', 6 => 'Hindi'],
            json_encode([
                ['sub_id' => 5, 'skill' => 'Speaking', 'marks' => 15, 'type' => 'Oral'],
                ['sub_id' => 6, 'skill' => 'Writing', 'marks' => 20, 'type' => 'Written'],
            ], JSON_THROW_ON_ERROR)
        ));
        $this->assertGreaterThanOrEqual(5, $subjectWiseDb->insertCalls);

        [$cloneExamWiseModel, $cloneExamWiseDb] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 1, 'result_array' => [['previous_assement_id' => 14]]],
                ['num_rows' => 2, 'result_array' => [
                    ['title' => 'Quiz', 'max_marks' => 10],
                    ['title' => 'Project', 'max_marks' => 20],
                ]],
            ],
            'insert_id' => 95,
            'trans_status' => true,
        ]);
        $this->assertTrue($cloneExamWiseModel->cloneAssesmentExamWise(12, ['fk_exam_id' => 13, 'name' => 'Cloned']));
        $this->assertSame(3, $cloneExamWiseDb->insertCalls);

        [$cloneSubjectWiseModel, $cloneSubjectWiseDb] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 1, 'result_array' => [['previous_assement_id' => 14]]],
                ['num_rows' => 1, 'result_array' => [['id' => 31, 'subject_id' => 5, 'language_title' => 'English']]],
                ['num_rows' => 1, 'result_array' => [['skill' => 'Reading', 'fk_subject_id' => 5, 'full_marks' => 20, 'type' => 'Written']]],
            ],
            'insert_id_sequence' => [101, 202],
            'trans_status' => true,
        ]);
        $this->assertTrue($cloneSubjectWiseModel->cloneAssesmentSubjectWise(12, ['fk_exam_id' => 13, 'name' => 'Clone Subject']));
        $this->assertGreaterThanOrEqual(3, $cloneSubjectWiseDb->insertCalls);

        [$cloneMissingModel] = $this->makeModel([
            'get' => ['num_rows' => 0, 'result_array' => []],
            'trans_status' => true,
        ]);
        $this->assertTrue($cloneMissingModel->cloneAssesmentSubjectWise(99, ['fk_exam_id' => 13, 'name' => 'Clone Subject']));

        [$rollbackModel, $rollbackDb] = $this->makeModel([
            'insert_id' => 91,
            'trans_status' => false,
        ]);
        $this->assertFalse($rollbackModel->addAssesment(
            ['fk_exam_id' => 12, 'name' => 'Rubric'],
            [['type' => 'Quiz', 'marks' => 10]]
        ));
        $this->assertSame(1, $rollbackDb->transRollbackCalls);
    }

    public function testAddmarkHandlesUpdateInsertInvalidDataAndExceptions(): void
    {
        $payload = [
            'exam_schedule_id' => 12,
            'student_id' => 10,
            'subject_id' => 5,
            'fk_exam_type_id' => 7,
            'exam_marks' => 45,
        ];

        [$updateModel, $updateDb] = $this->makeModel([
            'get' => ['num_rows' => 1, 'row' => (object) ['id' => 44], 'result_array' => [['id' => 44]]],
            'update_return' => true,
        ]);
        $this->assertTrue($updateModel->addmark($payload, 2));
        $this->assertSame(1, $updateDb->updateCalls);

        [$updateFailModel] = $this->makeModel([
            'get' => ['num_rows' => 1, 'row' => (object) ['id' => 44], 'result_array' => [['id' => 44]]],
            'update_return' => false,
        ]);
        $this->assertFalse($updateFailModel->addmark($payload, 2));

        [$insertModel, $insertDb] = $this->makeModel([
            'get' => ['num_rows' => 0, 'result_array' => []],
        ]);
        $this->assertTrue($insertModel->addmark($payload, 2));
        $this->assertSame(1, $insertDb->insertCalls);

        [$warningModel] = $this->makeModel();
        try {
            $this->expectPhpWarning(static fn() => $warningModel->addmark([], 2));
            $this->fail('Expected warning was not raised.');
        } catch (ErrorException $e) {
            $this->assertStringContainsString('Undefined array key "exam_schedule_id"', $e->getMessage());
        }

        [$exceptionModel] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'addmark failed',
        ]);

        try {
            $exceptionModel->addmark($payload, 2);
            $this->fail('Expected exception was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('addmark failed', $e->getMessage());
        }
    }

    public function testAssessmentLookupMethodsCoverRowsFallbacksAndDeleteObservation(): void
    {
        [$lookupModel] = $this->makeModel([
            'get_sequence' => [
                ['result_array' => [['id' => 1, 'class' => 'Class 6']], 'row_array' => ['id' => 1]],
                ['result_array' => []],
                ['result_array' => [['value' => 4, 'label' => 'Quiz']]],
                ['result_array' => [['value' => 7, 'label' => 'Observation']]],
                ['result_array' => [['id' => 3, 'title' => 'Punctuality']]],
                ['result_array' => [['observation_name' => 'Behavior']], 'row_array' => ['observation_name' => 'Behavior']],
                ['result_array' => []],
                ['result_array' => [['title' => 'Excellent']], 'row_array' => ['title' => 'Excellent']],
                ['result_array' => []],
            ],
        ]);

        $this->assertSame([['id' => 1, 'class' => 'Class 6']], $lookupModel->getAssesmentlist(2, 8));
        $this->assertSame(0, $lookupModel->getAssesmentlist(2, 8));
        $this->assertSame([['value' => 4, 'label' => 'Quiz']], $lookupModel->getAssesmentDropDown(91));
        $this->assertSame([['value' => 7, 'label' => 'Observation']], $lookupModel->assesmentDropdown(2));
        $this->assertSame([['id' => 3, 'title' => 'Punctuality']], $lookupModel->getAssignedObservation(7, 2));
        $this->assertSame([['observation_name' => 'Behavior']], $lookupModel->getExamObservation(12));
        $this->assertFalse($lookupModel->getExamObservation(99));
        $this->assertSame([['title' => 'Excellent']], $lookupModel->getExamObservationtype(7));
        $this->assertFalse($lookupModel->getExamObservationtype(99));

        [$deleteModel, $deleteDb] = $this->makeModel([
            'trans_status' => true,
        ]);
        $this->assertTrue($deleteModel->deleteObservation(7));
        $this->assertSame(2, $deleteDb->deleteCalls);

        [$deleteFailModel, $deleteFailDb] = $this->makeModel([
            'trans_status' => false,
        ]);
        $this->assertFalse($deleteFailModel->deleteObservation(7));
        $this->assertSame(1, $deleteFailDb->transRollbackCalls);
    }

    public function testAddexamMarksAndAssignCoscholasticMarksHandleUpdateInsertAndRollback(): void
    {
        [$marksModel, $marksDb] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 1, 'result_array' => [['id' => 11]]],
                ['num_rows' => 0, 'result_array' => []],
            ],
            'trans_status' => true,
        ]);
        $this->assertTrue($marksModel->addexamMarks($this->buildAssessmentMarksPayload(), 2));
        $this->assertSame(1, $marksDb->updateCalls);
        $this->assertSame(1, $marksDb->insertCalls);
        $this->assertSame(1, $marksDb->transCommitCalls);
        $this->assertSame(0, $marksDb->updatedRows[0][1]['exam_marks']);

        [$marksFailModel, $marksFailDb] = $this->makeModel([
            'get' => ['num_rows' => 0, 'result_array' => []],
            'insert_id' => 33,
            'trans_status' => false,
        ]);
        $this->assertFalse($marksFailModel->addexamMarks($this->buildAssessmentMarksPayload(), 2));
        $this->assertSame(1, $marksFailDb->transRollbackCalls);

        [$coModel, $coDb] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 1, 'result_array' => [['id' => 51]]],
                ['num_rows' => 0, 'result_array' => []],
            ],
            'trans_status' => true,
        ]);
        $this->assertTrue($coModel->assignCoscholasticMarks(
            [['studentid' => 10, '1' => 4, '2' => 5]],
            ['exam_id' => 12, 'class_id' => 6, 'section_id' => 4],
            2
        ));
        $this->assertSame(1, $coDb->updateCalls);
        $this->assertSame(1, $coDb->insertCalls);

        [$coFailModel] = $this->makeModel([
            'get' => ['num_rows' => 0, 'result_array' => []],
            'trans_status' => false,
        ]);
        $this->assertFalse($coFailModel->assignCoscholasticMarks(
            [['studentid' => 10, '1' => 4]],
            ['exam_id' => 12, 'class_id' => 6, 'section_id' => 4],
            2
        ));
    }

    public function testSubjectwiseAndV2MarksMethodsCoverUpdateInsertAndAbsentBranches(): void
    {
        [$subjectWiseModel, $subjectWiseDb] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 1, 'result_array' => [['id' => 81]]],
                ['num_rows' => 0, 'result_array' => []],
            ],
            'trans_status' => true,
        ]);
        $this->assertTrue($subjectWiseModel->addexamMarkssubjectwiseAssement($this->buildSubjectAssessmentPayload(), 2));
        $this->assertSame(1, $subjectWiseDb->updateCalls);
        $this->assertSame(1, $subjectWiseDb->insertCalls);

        [$subjectWiseV2Model, $subjectWiseV2Db] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 0, 'result_array' => []],
            ],
            'insert_id' => 91,
            'trans_status' => true,
        ]);
        $this->assertTrue($subjectWiseV2Model->addexamMarkssubjectwiseAssementV2($this->buildSubjectAssessmentV2Payload(), 2));
        $this->assertGreaterThanOrEqual(2, $subjectWiseV2Db->insertCalls);
        $this->assertSame(0, $subjectWiseV2Db->insertedRows[0][1]['exam_marks']);
        $this->assertSame('Absent', $subjectWiseV2Db->insertedRows[0][1]['status']);
    }

    public function testMarksV2MainSubjectAndFinalMarksCoverUpdateInsertAndRollback(): void
    {
        [$v2Model, $v2Db] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 1, 'result_array' => [['id' => 101]]],
                ['num_rows' => 0, 'result_array' => []],
            ],
            'trans_status' => true,
        ]);
        $this->assertTrue($v2Model->addexamMarksV2($this->buildMarksV2Payload(), 2));
        $this->assertSame(1, $v2Db->updateCalls);
        $this->assertSame(1, $v2Db->insertCalls);
        $this->assertSame('Absent', $v2Db->updatedRows[0][1]['status']);

        [$mainSubjectModel, $mainSubjectDb] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 0, 'result_array' => []],
            ],
            'insert_id' => 121,
            'trans_status' => true,
        ]);
        $this->assertTrue($mainSubjectModel->addexamMarksMainSubject($this->buildMainSubjectPayload(), 2));
        $this->assertSame(1, $mainSubjectDb->insertCalls);

        [$finalModel, $finalDb] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 1, 'result_array' => [['id' => 141]]],
            ],
            'trans_status' => false,
        ]);
        $this->assertFalse($finalModel->addfinalexamMarks($this->buildFinalMarksPayload(), 2));
        $this->assertSame(1, $finalDb->updateCalls);
        $this->assertSame(1, $finalDb->transRollbackCalls);
    }

    /**
     * @dataProvider directResultOnlyMethodProvider
     */
    public function testDirectResultOnlyMethodsCoverRowsEmptyNullAndExceptions(string $method, array $args): void
    {
        $rows = [['id' => 1, 'label' => 'Alpha']];

        [$foundModel] = $this->makeModel([
            'get' => ['result_array' => $rows],
        ]);
        $this->assertSame($rows, $foundModel->{$method}(...$args));

        [$emptyModel] = $this->makeModel([
            'get' => ['result_array' => []],
        ]);
        $this->assertSame([], $emptyModel->{$method}(...$args));

        [$nullModel] = $this->makeModel([
            'get' => ['result_array' => null],
        ]);
        $this->assertNull($nullModel->{$method}(...$args));

        [$exceptionModel] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => $method . ' failed',
        ]);

        try {
            $exceptionModel->{$method}(...$args);
            $this->fail('Expected exception was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame($method . ' failed', $e->getMessage());
        }
    }

    /**
     * @dataProvider numRowsLookupMethodProvider
     */
    public function testNumRowsLookupMethodsCoverFoundEmptyNullAndExceptions(
        string $method,
        array $args,
        array $foundPayload,
        $foundExpected,
        $emptyExpected,
        $nullExpected
    ): void {
        [$foundModel] = $this->makeModel([
            'get' => $foundPayload,
        ]);
        $this->assertSame($foundExpected, $foundModel->{$method}(...$args));

        [$emptyModel] = $this->makeModel([
            'get' => ['num_rows' => 0, 'result_array' => [], 'row_array' => []],
        ]);
        $this->assertSame($emptyExpected, $emptyModel->{$method}(...$args));

        [$nullModel] = $this->makeModel([
            'get' => ['num_rows' => 1, 'result_array' => null, 'row_array' => null],
        ]);
        $this->assertSame($nullExpected, $nullModel->{$method}(...$args));

        [$exceptionModel] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => $method . ' failed',
        ]);

        try {
            $exceptionModel->{$method}(...$args);
            $this->fail('Expected exception was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame($method . ' failed', $e->getMessage());
        }
    }

    public function testSectionAndScheduleHelpersCoverMergingFallbacksAndArrayColumns(): void
    {
        [$sectionModel] = $this->makeModel([
            'get_sequence' => [
                ['result_array' => [['section' => 'A'], ['section' => 'B']]],
                ['result_array' => [['section' => 'X'], ['section' => 'Y']]],
            ],
        ]);
        $this->assertSame(['A', 'B'], $sectionModel->getSectionByExamId(12));
        $this->assertSame(['X', 'Y'], $sectionModel->getSectionByExamIdNew(12, 2));

        [$scheduleModel] = $this->makeModel([
            'get_sequence' => [
                ['result_array' => [[
                    'subjects_id' => 5,
                    'full_marks' => 80,
                    'passing_marks' => 28,
                    'practical_full_marks' => 0,
                    'practical_pass_marks' => 0,
                    'date_of_exam' => '2026-07-01',
                    'room_no' => 'A-1',
                    'start_to' => '09:00',
                    'end_from' => '10:00',
                    'is_practical' => 'yes',
                    'is_theory' => 'yes',
                ], [
                    'subjects_id' => 5,
                    'full_marks' => 0,
                    'passing_marks' => 0,
                    'practical_full_marks' => 20,
                    'practical_pass_marks' => 8,
                    'date_of_exam' => '2026-07-02',
                    'room_no' => 'Lab-1',
                    'start_to' => '10:00',
                    'end_from' => '11:00',
                    'is_practical' => 'yes',
                    'is_theory' => 'yes',
                ]]],
                ['result_array' => [[
                    'subjects_id' => 5,
                    'full_marks' => 80,
                    'passing_marks' => 28,
                    'practical_full_marks' => 0,
                    'practical_pass_marks' => 0,
                    'date_of_exam' => '2026-07-01',
                    'room_no' => 'A-1',
                    'start_to' => '09:00',
                    'end_from' => '10:00',
                    'is_practical' => 'yes',
                    'is_theory' => 'yes',
                ], [
                    'subjects_id' => 5,
                    'full_marks' => 0,
                    'passing_marks' => 0,
                    'practical_full_marks' => 20,
                    'practical_pass_marks' => 8,
                    'date_of_exam' => '2026-07-02',
                    'room_no' => 'Lab-1',
                    'start_to' => '10:00',
                    'end_from' => '11:00',
                    'is_practical' => 'yes',
                    'is_theory' => 'yes',
                ]]],
                ['result_array' => []],
            ],
        ]);

        $merged = array_values($scheduleModel->getExamScheduleNew(12));
        $this->assertSame(100, $merged[0]['full_marks']);
        $this->assertSame(36, $merged[0]['passing_marks']);

        $nested = array_values($scheduleModel->getExamScheduleNew(12, 1));
        $this->assertSame(20, $nested[0]['practical']['practical_full_marks']);
        $this->assertFalse($scheduleModel->getExamScheduleNew(12, 1));

        [$scheduleDirectModel] = $this->makeModel([
            'get_sequence' => [
                ['result_array' => [['id' => 1, 'subject' => 'Math']], 'row_array' => ['id' => 1]],
                ['result_array' => [], 'row_array' => []],
                ['result_array' => [['value' => 4, 'label' => 'A']], 'row_array' => ['value' => 4]],
                ['result_array' => [], 'row_array' => []],
                ['result_array' => [['value' => 4, 'label' => 'A']], 'row_array' => ['value' => 4]],
                ['result_array' => [], 'row_array' => []],
            ],
        ]);
        $this->assertSame([['id' => 1, 'subject' => 'Math']], $scheduleDirectModel->getExamSchedule(12));
        $this->assertFalse($scheduleDirectModel->getExamSchedule(12));
        $this->assertSame([['value' => 4, 'label' => 'A']], $scheduleDirectModel->getExamSchedulesection(12));
        $this->assertFalse($scheduleDirectModel->getExamSchedulesection(12));
        $this->assertSame([['value' => 4, 'label' => 'A']], $scheduleDirectModel->getExamSchedulesectionNew(12, 2));
        $this->assertFalse($scheduleDirectModel->getExamSchedulesectionNew(12, 2));
    }

    public function testTeacherSubjectAndExamMetaMethodsCoverNestedLookups(): void
    {
        [$teacherModel, $db] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 0, 'result_array' => []],
                ['num_rows' => 1, 'result_array' => [['value' => 5, 'label' => 'Math']]],
            ],
        ]);

        $teacherSpecific = $teacherModel->getTeacherSubjectsAccordingtoExamid(12, 6, 9, 4);
        $this->assertSame('Subjects', $teacherSpecific['key']);
        $this->assertContains('where', $this->callNames($db));

        [$assessmentModel] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 1, 'row_array' => ['assesment_name' => 'Rubric'], 'result_array' => [['assesment_id' => 7, 'assesment_name' => 'Rubric']]],
                ['row_array' => ['value' => 1], 'result_array' => [['value' => 1, 'label' => 'Quiz']]],
            ],
        ]);
        $assessment = $assessmentModel->getAssesmentAccordingtoExamid(12);
        $this->assertSame('Assesment(Rubric)', $assessment['key']);
        $this->assertSame([['value' => 1, 'label' => 'Quiz']], $assessment['data']);

        [$observationModel] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 1, 'row_array' => ['observation_name' => 'Behavior'], 'result_array' => [['observation_id' => 3, 'observation_name' => 'Behavior']]],
                ['row_array' => ['value' => 4], 'result_array' => [['value' => 4, 'label' => 'Excellent']]],
            ],
        ]);
        $observation = $observationModel->getObservationAccordingtoExamid(12);
        $this->assertSame('Observation(Behavior)', $observation['key']);
        $this->assertSame([['value' => 4, 'label' => 'Excellent']], $observation['data']);

        [$teacherFallbackModel] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 1, 'result_array' => [['id' => 1]]],
                ['num_rows' => 0, 'result_array' => []],
            ],
        ]);
        $this->assertFalse($teacherFallbackModel->getTeacherSubjectsAccordingtoExamid(12, 6, 9, 4));

        [$assessmentFallbackModel] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 1, 'row_array' => ['assesment_name' => 'Rubric'], 'result_array' => [['assesment_id' => 7, 'assesment_name' => 'Rubric']]],
                ['row_array' => [], 'result_array' => []],
            ],
        ]);
        $this->assertFalse($assessmentFallbackModel->getAssesmentAccordingtoExamid(12));

        [$observationFallbackModel] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 0, 'row_array' => [], 'result_array' => []],
            ],
        ]);
        $this->assertFalse($observationFallbackModel->getObservationAccordingtoExamid(12));
    }

    public function testExamStudentMarksAndTotalsHelpersCoverAggregationBranches(): void
    {
        [$model] = $this->makeModel([
            'get_sequence' => [
                ['result_array' => [[
                    'exam_marks' => 42,
                    'practical_marks' => 13,
                    'student_id' => 10,
                    'id' => 111,
                    'status' => 'Present',
                    'practical_attendance' => 'Present',
                ]]],
                ['row_array' => ['highest_exam_marks' => 84, 'highest_practical_marks' => 19]],
                ['num_rows' => 1, 'result_array' => [
                    ['exam_type_marks_id' => 501, 'totaltheory' => 40],
                ]],
                ['num_rows' => 1, 'result_array' => [['assessment_total' => 8.5]]],
                ['num_rows' => 0, 'result_array' => []],
            ],
        ]);

        $marks = $model->getexamStudentMarks(2, 12, 6, 5, 4, 10);
        $this->assertSame(84, $marks[0]['highest_exam_marks']);
        $this->assertSame(19, $marks[0]['highest_practical_marks']);

        $totals = $model->getExamTotalsByType(2, 12, 10, 'Core');
        $this->assertSame(40.0, $totals['theory']);
        $this->assertSame(8.5, $totals['assessment']);
        $this->assertSame(48.5, $totals['total']);

        $fallbackTotals = $model->getTotalsForSubjectType(2, 12, 10, 'Additional');
        $this->assertSame(['theory' => 0.0, 'assessment' => 0.0, 'total' => 0.0], $fallbackTotals);
    }

    public function testTotalMarkMethodsCoverValueAndZeroBranches(): void
    {
        [$model] = $this->makeModel([
            'get_sequence' => [
                ['row_array' => ['full_marks' => 100]],
                ['row_array' => ['full_marks' => 80]],
                ['row_array' => ['full_marks' => 120]],
                ['row_array' => ['full_marks' => 90]],
                ['row_array' => []],
                ['row_array' => null],
                ['row_array' => []],
                ['row_array' => null],
            ],
        ]);

        $this->assertSame(100, $model->gettotalmark(12, 2));
        $this->assertSame(80, $model->gettotalmarkNew(12, 4, 2));
        $this->assertSame(120, $model->gettotalmarkNewNepal(12, 4, 2));
        $this->assertSame(90, $model->gettotalmarkFinal(12, 4, 2));
        $this->assertSame(0, $model->gettotalmark(12, 2));
        $this->assertSame(0, $model->gettotalmarkNew(12, 4, 2));
        $this->assertSame(0, $model->gettotalmarkNewNepal(12, 4, 2));
        $this->assertSame(0, $model->gettotalmarkFinal(12, 4, 2));
    }

    public function testRemarksGroupingRoomAssignmentAndSkillUpdatesHandleTransactions(): void
    {
        [$remarksModel, $remarksDb] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 1, 'result_array' => [['id' => 41]]],
            ],
            'trans_status' => true,
        ]);
        $this->assertTrue($remarksModel->studentExamRemarks([
            'fk_student_id' => 10,
            'fk_exam_id' => 12,
            'remarks' => 'Promoted',
        ]));
        $this->assertSame(1, $remarksDb->updateCalls);

        [$remarksInsertModel, $remarksInsertDb] = $this->makeModel([
            'get' => ['num_rows' => 0, 'result_array' => []],
            'trans_status' => true,
        ]);
        $this->assertTrue($remarksInsertModel->studentExamRemarks([
            'fk_student_id' => 10,
            'fk_exam_id' => 12,
            'remarks' => 'Promoted',
        ]));
        $this->assertSame(1, $remarksInsertDb->insertCalls);

        [$groupModel, $groupDb] = $this->makeModel([
            'trans_status' => true,
        ]);
        $this->assertTrue($groupModel->addExamgroup(12, '13,14', 6));
        $this->assertSame(2, $groupDb->insertCalls);

        [$presentModel, $presentDb] = $this->makeModel([
            'get' => ['num_rows' => 2, 'result_array' => [['id' => 3], ['id' => 4]]],
            'trans_status' => true,
        ]);
        $this->assertTrue($presentModel->UpdateStudentExamParesent(111));
        $this->assertSame(2, $presentDb->updateCalls);

        [$roomModel, $roomDb] = $this->makeModel([
            'trans_status' => true,
        ]);
        $this->assertTrue($roomModel->assignClassRoom([
            ['room_no' => 3, 'start_no' => 1, 'end_no' => 20, 'section_id' => 4],
            ['room_no' => 4, 'start_no' => 21, 'end_no' => 40, 'section_id' => 5],
        ], 6, 12, 2));
        $this->assertSame(2, $roomDb->deleteCalls);
        $this->assertSame(2, $roomDb->insertCalls);

        [$skillModel, $skillDb] = $this->makeModel([
            'trans_status' => true,
        ]);
        $this->assertTrue($skillModel->updatesubjectWiseSkill(
            [['id' => 7, 'sub_id' => 5, 'skill' => 'Listening', 'type' => 'Oral', 'full_marks' => 10]],
            [['fk_subject_assessment_id' => 9, 'sub_id' => 5, 'skill' => 'Speaking', 'type' => 'Oral', 'full_marks' => 10]],
            [['id' => 11]]
        ));
        $this->assertSame(1, $skillDb->updateCalls);
        $this->assertSame(1, $skillDb->insertCalls);
        $this->assertSame(1, $skillDb->deleteCalls);
    }

    public function testClassRoomSubjectAssessmentAndEditScheduleCoverNestedResultShapes(): void
    {
        [$model, $db] = $this->makeModel([
            'get_sequence' => [
                ['result_array' => [[
                    'class_id' => 6,
                    'section_id' => 4,
                    'class' => 'Class 6',
                    'section' => 'A',
                    'exam_id' => 12,
                ]]],
                ['result_array' => [[
                    'class_room_id' => 3,
                    'class_room' => 'Room 3',
                    'rollno_from' => 1,
                    'rollno_to' => 20,
                ]]],
                ['num_rows' => 1, 'result_array' => [[
                    'fk_subject_assessment_id' => 7,
                    'subject_name' => 'Math',
                    'subject_id' => 5,
                ]]],
                ['result_array' => [['skill' => 'Reading', 'full_marks' => 20, 'type' => 'Written', 'id' => 91]]],
                ['num_rows' => 0, 'result_array' => []],
                ['num_rows' => 1, 'result_array' => [['id' => 501]]],
                ['num_rows' => 0, 'result_array' => []],
            ],
            'trans_status' => true,
        ]);

        $roomData = $model->getClassRoomdata(2, 6, 12);
        $this->assertSame('Room 3', $roomData[0]['class_room'][0]['class_room']);

        $subjectAssessment = $model->getSubjectAssement(77);
        $this->assertSame('Reading', $subjectAssessment[0]['subject_assessment_skill'][0]['skill']);
        $this->assertSame([], $model->getSubjectAssement(77));

        $this->assertTrue($model->editExamSchedule([
            'id' => 12,
            'exam_name' => 'Half Yearly',
            'start_date' => '2026-07-01',
            'end_date' => '2026-07-10',
            'schedule' => [
                [
                    'subjects_id' => 5,
                    'paper_type' => 'Theory',
                    'date_of_exam' => '2026-07-01',
                    'start_to' => '09:00',
                    'end_from' => '10:00',
                    'full_marks' => 80,
                    'passing_marks' => 28,
                ],
                [
                    'subjects_id' => 5,
                    'paper_type' => 'Practical',
                    'date_of_exam' => '2026-07-02',
                    'start_to' => '10:00',
                    'end_from' => '11:00',
                    'full_marks' => 20,
                    'passing_marks' => 8,
                ],
            ],
            'session_id' => 8,
            'classes_id' => 6,
            'section_id' => 4,
            'deleted_subjects' => [9],
        ]));
        $this->assertContains('where_in', $this->callNames($db));
    }

    public static function directResultMethodProvider(): array
    {
        return [
            'getExamSettingTableData' => ['getExamSettingTableData', [['fk_branchID' => 2]]],
            'getExamdropdown' => ['getExamdropdown', [2, 6, '', 8]],
            'examGroupdropdown' => ['examGroupdropdown', [2, 12, 4, 6]],
            'getExamdropdownsuperadmin' => ['getExamdropdownsuperadmin', [2]],
            'examdropdownInstraction' => ['examdropdownInstraction', [2, 4]],
            'examdropdownexam_type' => ['examdropdownexam_type', [2]],
            'getstudentlist' => ['getstudentlist', [2, 4, 6, 5, 12, 99, 8]],
            'getstudentlist_new' => ['getstudentlist_new', [2, 4, 6, 5, 12, 99]],
            'genratemarkExam' => ['genratemarkExam', [2, 12, 6, 4, 10, 'Core']],
            'exam_schedules' => ['exam_schedules', [2, 4, 6, 5, 12, 99]],
            'exam_schedulesNew' => ['exam_schedulesNew', [2, 4, 6, 5, 12, 99]],
            'getStudentMarksdetails' => ['getStudentMarksdetails', [2, 12, 10]],
            'getExamType' => ['getExamType', []],
            'getExamTypeExamgroup' => ['getExamTypeExamgroup', [12, 2]],
            'getStudentExam' => ['getStudentExam', [10, 8, 2]],
            'getAssesmentDropDown' => ['getAssesmentDropDown', [91]],
            'assesmentDropdown' => ['assesmentDropdown', [2]],
            'getAssignedObservation' => ['getAssignedObservation', [7, 2]],
        ];
    }

    public static function directResultOnlyMethodProvider(): array
    {
        return [
            'getExamTypeBYExamId' => ['getExamTypeBYExamId', [12]],
            'getPastStudentExam' => ['getPastStudentExam', [10, 8, 2]],
            'getMarksStatusByExamStudent' => ['getMarksStatusByExamStudent', [12, 10]],
            'getexamSceduleDetailsdetails' => ['getexamSceduleDetailsdetails', [2, 12, 10, 6, 4]],
            'getexamSceduleDetailsdetailsNew' => ['getexamSceduleDetailsdetailsNew', [2, 12, 10, 6, 4, [9]]],
            'getstudentdatabyID' => ['getstudentdatabyID', [2, 10]],
            'getstudentdatabyIDs' => ['getstudentdatabyIDs', [2, 10]],
            'getstudentdatabyExams' => ['getstudentdatabyExams', [2, 10]],
            'getExamSubjectskillsmarks' => ['getExamSubjectskillsmarks', [111]],
            'getbranchData' => ['getbranchData', [2, 8]],
            'getassement_hedings' => ['getassement_hedings', [12, 6, 5]],
            'getcoscholasticListByCategoryId' => ['getcoscholasticListByCategoryId', [7, 6, 2]],
            'assement_heading' => ['assement_heading', [77]],
            'subject_assement_heading' => ['subject_assement_heading', [77]],
            'getpractical_marks' => ['getpractical_marks', [111]],
            'getsubject_assessment_marks' => ['getsubject_assessment_marks', [111]],
            'getExamGroup' => ['getExamGroup', [12]],
            'getClassTeacherClassList' => ['getClassTeacherClassList', [9, 2]],
            'getstudentListRemarks' => ['getstudentListRemarks', [4, 6, 12, 2]],
            'getStudentListExamMarks' => ['getStudentListExamMarks', [12, 5, '2026-07-01']],
            'getExamlist' => ['getExamlist', [12]],
            'exam_settings' => ['exam_settings', [2, 12, 6, 4]],
        ];
    }

    public static function numRowsLookupMethodProvider(): array
    {
        return [
            'getExamAssesment' => [
                'getExamAssesment',
                [12],
                ['row_array' => ['assesment_name' => 'Rubric'], 'result_array' => [['assesment_name' => 'Rubric']]],
                [['assesment_name' => 'Rubric']],
                false,
                false,
            ],
            'getExamDetails' => [
                'getExamDetails',
                [2, 12],
                ['num_rows' => 1, 'result_array' => [['assessment_id' => 7, 'name' => 'Midterm']]],
                [['assessment_id' => 7, 'name' => 'Midterm']],
                false,
                null,
            ],
            'getExamAssesmenttype' => [
                'getExamAssesmenttype',
                [77],
                ['row_array' => ['assesment_type_id' => 1], 'result_array' => [['assesment_type_id' => 1]]],
                [['assesment_type_id' => 1]],
                false,
                false,
            ],
            'getsubjectAssesmenttype' => [
                'getsubjectAssesmenttype',
                [77, 5],
                ['row_array' => ['title' => 'Reading'], 'result_array' => [['title' => 'Reading']]],
                [['title' => 'Reading']],
                false,
                false,
            ],
            'getPractical_full_marks' => [
                'getPractical_full_marks',
                [['exam_id' => 12, 'classes_id' => 6, 'subjects_id' => 5]],
                ['num_rows' => 1, 'row_array' => ['practical_full_marks' => 20]],
                ['practical_full_marks' => 20],
                false,
                null,
            ],
            'getSubjectsAccordingtoExamid' => [
                'getSubjectsAccordingtoExamid',
                [2, 12, 6],
                ['num_rows' => 1, 'result_array' => [['value' => 5, 'label' => 'Math']]],
                ['key' => 'Subjects', 'data' => [['value' => 5, 'label' => 'Math']]],
                false,
                ['key' => 'Subjects', 'data' => null],
            ],
            'getSubjectsAccordingtoExamidNEW' => [
                'getSubjectsAccordingtoExamidNEW',
                [2, 12, 6],
                ['num_rows' => 1, 'result_array' => [['value' => 5, 'label' => 'Math', 'subject_type' => 'Core']]],
                ['key' => 'Subjects', 'data' => [['value' => 5, 'label' => 'Math', 'subject_type' => 'Core']]],
                false,
                ['key' => 'Subjects', 'data' => null],
            ],
            'getExamSubject' => [
                'getExamSubject',
                [2, 12, 6],
                ['num_rows' => 1, 'result_array' => [['subject_id' => 5, 'subject_name' => 'Math']]],
                [['subject_id' => 5, 'subject_name' => 'Math']],
                false,
                null,
            ],
            'getStudentExamschedule' => [
                'getStudentExamschedule',
                [12, 10],
                ['num_rows' => 1, 'result_array' => [['subject' => 'Math']]],
                [['subject' => 'Math']],
                false,
                null,
            ],
            'getexamAllStudentList' => [
                'getexamAllStudentList',
                [2, 12, 6, 4],
                ['num_rows' => 1, 'result_array' => [['student_id' => 10]]],
                [['student_id' => 10]],
                false,
                null,
            ],
            'getmainadinationmarks' => [
                'getmainadinationmarks',
                [2, 12, 10, 'Core'],
                ['num_rows' => 1, 'result_array' => [['totaltheory' => 40, 'exam_type_marks_id' => 9]]],
                [['totaltheory' => 40, 'exam_type_marks_id' => 9]],
                false,
                null,
            ],
            'getExamAssesmentmarks' => [
                'getExamAssesmentmarks',
                [111, 77],
                ['num_rows' => 1, 'result_array' => [['marks' => 8, 'status' => 'Present']]],
                [['marks' => 8, 'status' => 'Present']],
                false,
                null,
            ],
            'getSubjectAssessment' => [
                'getSubjectAssessment',
                [10, 5, 12],
                ['num_rows' => 1, 'result_array' => [['marks' => 8, 'subject_name' => 'Math']]],
                [['marks' => 8, 'subject_name' => 'Math']],
                false,
                null,
            ],
            'getpreviousExamid' => [
                'getpreviousExamid',
                [12, 8, 2, 10],
                ['num_rows' => 1, 'result_array' => [['exam_id' => 11, 'name' => 'Term 1']]],
                [['exam_id' => 11, 'name' => 'Term 1']],
                false,
                null,
            ],
            'getcoscholasticListByCategoryIdResult' => [
                'getcoscholasticListByCategoryIdResult',
                [7, 2, 10],
                ['num_rows' => 1, 'row_array' => ['id' => 9, 'skill' => 'Discipline']],
                ['id' => 9, 'skill' => 'Discipline'],
                false,
                null,
            ],
            'templeteDetails' => [
                'templeteDetails',
                [10],
                ['num_rows' => 1, 'row_array' => ['title' => 'Default Template']],
                ['title' => 'Default Template'],
                false,
                null,
            ],
            'templeteDetailsby_classid' => [
                'templeteDetailsby_classid',
                [6],
                ['num_rows' => 1, 'row_array' => ['title' => 'Class Template']],
                ['title' => 'Class Template'],
                false,
                null,
            ],
            'templeteDetails_branch' => [
                'templeteDetails_branch',
                [6],
                ['num_rows' => 1, 'row_array' => ['title' => 'Branch Template']],
                ['title' => 'Branch Template'],
                false,
                null,
            ],
            'getExamGrouplist' => [
                'getExamGrouplist',
                [2],
                ['num_rows' => 1, 'result_array' => [['parent_exam_title' => 'Term']]],
                [['parent_exam_title' => 'Term']],
                false,
                null,
            ],
            'ClassforAssignMarksSheetType' => [
                'ClassforAssignMarksSheetType',
                [2],
                ['num_rows' => 1, 'result_array' => [['classes' => 'Class 6']]],
                [['classes' => 'Class 6']],
                false,
                null,
            ],
            'checkpresent' => [
                'checkpresent',
                [33, '2026-07-01'],
                ['num_rows' => 1, 'result_array' => [['attendence_type_id' => 1]]],
                [['attendence_type_id' => 1]],
                false,
                null,
            ],
            'getgrade' => [
                'getgrade',
                [2],
                ['num_rows' => 1, 'result_array' => [['grade' => 'A']]],
                [['grade' => 'A']],
                false,
                null,
            ],
            'getpractical_marksforResult' => [
                'getpractical_marksforResult',
                [111],
                ['num_rows' => 1, 'result_array' => [['marks' => 12]]],
                [['marks' => 12]],
                false,
                null,
            ],
        ];
    }

    public static function falseableLookupMethodProvider(): array
    {
        return [
            'getexamDetailByID' => [
                'getexamDetailByID',
                [12],
                ['num_rows' => 1, 'result_array' => [['id' => 12, 'exam' => 'Midterm']]],
                [['id' => 12, 'exam' => 'Midterm']],
                false,
                null,
            ],
            'getexambyIDsubjectforApp' => [
                'getexambyIDsubjectforApp',
                [5, 12, 6],
                ['num_rows' => 1, 'result_array' => [['id' => 12, 'subject' => 'Math']]],
                [['id' => 12, 'subject' => 'Math']],
                false,
                null,
            ],
            'getexamDetail' => [
                'getexamDetail',
                [12],
                ['num_rows' => 1, 'result_array' => [['id' => 12, 'name' => 'Midterm']]],
                [['id' => 12, 'name' => 'Midterm']],
                false,
                null,
            ],
            'getExam' => [
                'getExam',
                [12, 2],
                ['num_rows' => 1, 'result_array' => [['id' => 12, 'name' => 'Midterm']], 'row_array' => ['id' => 12, 'name' => 'Midterm']],
                [['id' => 12, 'name' => 'Midterm']],
                false,
                false,
            ],
            'getAssesmentlist' => [
                'getAssesmentlist',
                [2, 8],
                ['result_array' => [['id' => 91, 'name' => 'Rubric']]],
                [['id' => 91, 'name' => 'Rubric']],
                0,
                0,
            ],
            'getExamObservation' => [
                'getExamObservation',
                [12],
                ['row_array' => ['observation_name' => 'Behavior'], 'result_array' => [['observation_name' => 'Behavior']]],
                [['observation_name' => 'Behavior']],
                false,
                false,
            ],
            'getExamObservationtype' => [
                'getExamObservationtype',
                [7],
                ['row_array' => ['title' => 'Excellent'], 'result_array' => [['title' => 'Excellent']]],
                [['title' => 'Excellent']],
                false,
                false,
            ],
        ];
    }

    private function makeModel(array $dbConfig = []): array
    {
        return $this->instantiateModel(ExamModel::class, ExamModelDbFactory::make($dbConfig));
    }

    private function callNames(ExamModelQueryBuilderDouble $db): array
    {
        return array_map(static fn(array $call): string => $call['method'], $db->calls);
    }

    private function buildSchedulePayload(): array
    {
        return [[
            'theory' => [
                'subject_id' => 5,
                'date' => '2026-07-01',
                'start_time' => '09:00',
                'end_time' => '10:00',
                'room_no' => 'A-1',
                'full_marks' => 80,
                'passing_marks' => 28,
            ],
            'practical' => [
                'subject_id' => 5,
                'date' => '2026-07-02',
                'start_time' => '10:00',
                'end_time' => '11:00',
                'room_no' => 'Lab-1',
                'full_marks' => 20,
                'passing_marks' => 8,
            ],
        ]];
    }

    private function buildAssessmentMarksPayload(): array
    {
        return [
            'assesment_type_id' => 77,
            'assesment_coloum' => json_encode([['id' => 7]], JSON_THROW_ON_ERROR),
            'data' => [[
                'exam_schedule_id' => 12,
                'student_id' => 10,
                'subject_id' => 5,
                'exam_id' => 14,
                'main_marks' => 'AB',
                'practical_marks' => 5,
                'assismentMarks_7' => 6,
            ]],
        ];
    }

    private function buildSubjectAssessmentPayload(): array
    {
        return [
            'assesment_type_id' => 77,
            'assesment_coloum' => json_encode([['id' => 7]], JSON_THROW_ON_ERROR),
            'data' => [[
                'exam_schedule_id' => 12,
                'student_id' => 10,
                'subject_id' => 5,
                'exam_id' => 14,
                'main_marks' => 32,
                'practical_marks' => 5,
                'assismentMarks_7' => 6,
            ]],
        ];
    }

    private function buildSubjectAssessmentV2Payload(): array
    {
        return [
            'assesment_type_id' => 77,
            'exam_schedule_id' => 12,
            'subject_id' => 5,
            'exam_id' => 14,
            'data' => [[
                'student_id' => 10,
                'main_marks' => 'AB',
                'practical_marks' => 'AB',
                'assesment_coloum' => [[
                    'assement_id' => 7,
                    'marks' => 'AB',
                ]],
            ]],
        ];
    }

    private function buildMarksV2Payload(): array
    {
        return [
            'assesment_type_id' => 77,
            'exam_schedule_id' => 12,
            'subject_id' => 5,
            'exam_id' => 14,
            'data' => [[
                'student_id' => 10,
                'main_marks' => 'AB',
                'practical_marks' => 12,
                'assesment_coloum' => [[
                    'assement_id' => 7,
                    'marks' => 8,
                ]],
            ]],
        ];
    }

    private function buildMainSubjectPayload(): array
    {
        return [
            'exam_schedule_id' => 12,
            'subject_id' => 5,
            'exam_id' => 14,
            'data' => [[
                'student_id' => 10,
                'main_marks' => 40,
                'practical_marks' => 12,
            ]],
        ];
    }

    private function buildFinalMarksPayload(): array
    {
        return [
            'data' => [[
                'exam_schedule_id' => 12,
                'student_id' => 10,
                'subject_id' => 5,
                'exam_id' => 14,
                'main_marks' => 52,
                'practical_marks' => 11,
            ]],
        ];
    }
}
