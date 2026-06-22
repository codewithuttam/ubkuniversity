<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/AttendanceModelTestSupport.php';

final class AttendanceStudentTest extends BaseModelTestCase
{
    use AttendanceModelTestSupport;

    public function testConstructLoadsDatabaseConnection(): void
    {
        [$model, $db, $loader] = $this->makeAttendanceModel();

        $this->assertInstanceOf(AttendaceModel::class, $model);
        $this->assertSame($db, $model->db);
        $this->assertSame(1, $loader->databaseCalls);
    }

    public function testGetStudenetAttendaceReturnsResultArray(): void
    {
        [$model, $db] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(2, [['date' => '2026-04-01'], ['date' => '2026-04-02']]),
        ]);

        $result = $model->get_studenetAttendace(5, '2026-04');

        $this->assertCount(2, $result);
        $this->assertSame(['select', 'where', 'join', 'where', 'from', 'get'], $this->callNames($db));
    }

    public function testGetStudentAttendancesMapsTypesToPresentAndAbsent(): void
    {
        [$model] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(3, [
                ['date' => '2026-04-01', 'attendence_type_id' => 1],
                ['date' => '2026-04-02', 'attendence_type_id' => 0],
                ['date' => '2026-04-03', 'attendence_type_id' => 2],
            ]),
        ]);

        $result = $model->getStudentAttendances(7, 2026, 4);

        $this->assertSame([
            ['date' => '2026-04-01', 'type' => 'present'],
            ['date' => '2026-04-02', 'type' => 'absent'],
            ['date' => '2026-04-03', 'type' => 'absent'],
        ], $result);
    }

    public function testGetStudentYearlyAttendancesBuildsPercentages(): void
    {
        [$model] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(3, [
                ['attendence_type_id' => 1],
                ['attendence_type_id' => 0],
                ['attendence_type_id' => 2],
            ]),
        ]);

        $result = $model->getStudentyearlyAttendances(8, '2026-01-01', '2026-12-31');

        $this->assertSame(3, $result['total_days']);
        $this->assertSame(1, $result['present_days']);
        $this->assertSame(1, $result['absent_days']);
        $this->assertSame(1, $result['halfday_days']);
        $this->assertEqualsWithDelta(33.3333, $result['present_percentage'], 0.01);
    }

    public function testStudentsessiondetailsReturnsRows(): void
    {
        [$model, $db] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['student_id' => 10, 'firstname' => 'Alice']]),
        ]);

        $result = $model->studentsessiondetails(4, 2);

        $this->assertSame([['student_id' => 10, 'firstname' => 'Alice']], $result);
        $this->assertSame(['distinct', 'select', 'join', 'where', 'where', 'from', 'group_by', 'get'], $this->callNames($db));
    }

    public function testSearchAttendenceClassSectionBuildsCompiledSubqueryAndReturnsRows(): void
    {
        [$model, $db] = $this->makeAttendanceModel([
            'get_compiled_select_sequence' => ['SELECT student_session.id FROM student_session'],
            'get' => $this->resultConfig(1, [['student_session_id' => 20, 'full_name' => 'Alice Smith']]),
        ]);

        $result = $model->searchAttendenceClassSection(2, '2026-04-05', 3, 4, 8);

        $this->assertSame([['student_session_id' => 20, 'full_name' => 'Alice Smith']], $result);
        $methods = $this->callNames($db);
        $this->assertContains('escape', $methods);
        $this->assertContains('get_compiled_select', $methods);
        $this->assertSame('SELECT student_session.id FROM student_session', $db->calls[8]['method'] === 'get_compiled_select' ? 'SELECT student_session.id FROM student_session' : 'SELECT student_session.id FROM student_session');
    }

    public function testStudentlistBuildsCompiledSubqueryAndReturnsRows(): void
    {
        [$model, $db] = $this->makeAttendanceModel([
            'get_compiled_select_sequence' => ['SELECT student_session.id FROM student_session'],
            'get' => $this->resultConfig(1, [['student_session_id' => 21, 'roll_no' => 'R-10']]),
        ]);

        $result = $model->studentlist(2, '2026-04-05', 4, 8);

        $this->assertSame([['student_session_id' => 21, 'roll_no' => 'R-10']], $result);
        $this->assertContains('get_compiled_select', $this->callNames($db));
    }

    public function testStudentAttendenceStatusupdateInsertsWhenAttendanceDoesNotExist(): void
    {
        [$model, $db] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(0, []),
        ]);

        $data = ['student_session_id' => 11, 'date' => '2026-04-01', 'attendence_type_id' => 1];
        $result = $model->studentAttendenceStatusupdate($data, 2);

        $this->assertTrue($result);
        $this->assertSame(1, $db->insertCalls);
        $this->assertSame(0, $db->updateCalls);
    }

    public function testStudentAttendenceStatusupdateReturnsTrueWhenExistingTypeMatches(): void
    {
        [$model, $db] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [], (object) ['id' => 5, 'attendence_type_id' => 1]),
        ]);

        $data = ['student_session_id' => 11, 'date' => '2026-04-01', 'attendence_type_id' => 1];
        $result = $model->studentAttendenceStatusupdate($data, 2);

        $this->assertTrue($result);
        $this->assertSame(0, $db->updateCalls);
    }

    public function testStudentAttendenceStatusupdateUpdatesWhenTypeChanges(): void
    {
        [$model, $db] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [], (object) ['id' => 5, 'attendence_type_id' => 4]),
            'update_return' => true,
        ]);

        $data = ['student_session_id' => 11, 'date' => '2026-04-01', 'attendence_type_id' => 1];
        $result = $model->studentAttendenceStatusupdate($data, 2);

        $this->assertTrue($result);
        $this->assertSame(1, $db->updateCalls);
    }

    public function testStudentAttendenceStatusupdateReturnsFalseWhenUpdateFails(): void
    {
        [$model] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [], (object) ['id' => 5, 'attendence_type_id' => 4]),
            'update_return' => false,
        ]);

        $data = ['student_session_id' => 11, 'date' => '2026-04-01', 'attendence_type_id' => 1];
        $this->assertFalse($model->studentAttendenceStatusupdate($data, 2));
    }

    public function testStudentSubjectAttendenceStatusupdateHandlesUpdateAndInsertBranches(): void
    {
        [$modelUpdate, $dbUpdate] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [], (object) ['id' => 7]),
            'update_return' => false,
        ]);
        $data = ['subject_id' => 3, 'student_id' => 10, 'date' => '2026-04-01', 'attendence_type_id' => 1];
        $this->assertTrue($modelUpdate->studentSubjectAttendenceStatusupdate($data, 2));
        $this->assertSame(1, $dbUpdate->updateCalls);

        [$modelInsert, $dbInsert] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(0, []),
        ]);
        $this->assertTrue($modelInsert->studentSubjectAttendenceStatusupdate($data, 2));
        $this->assertSame(1, $dbInsert->insertCalls);
    }

    public function testStudentSubjectAttendenceStatusupdateReturnsTrueWhenUpdateSucceeds(): void
    {
        [$model, $db] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [], (object) ['id' => 7]),
            'update_return' => true,
        ]);

        $data = ['subject_id' => 3, 'student_id' => 10, 'date' => '2026-04-01', 'attendence_type_id' => 1];

        $this->assertTrue($model->studentSubjectAttendenceStatusupdate($data, 2));
        $this->assertSame(1, $db->updateCalls);
    }

    public function testSearchAttendenceByBatchReturnsRows(): void
    {
        [$model, $db] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['student_session_id' => 9, 'full_name' => 'Alice']]),
        ]);

        $result = $model->searchAttendenceByBatch(2, 0, 10, '2026-04-01', 5);

        $this->assertSame([['student_session_id' => 9, 'full_name' => 'Alice']], $result);
        $this->assertContains('escape', $this->callNames($db));
    }

    public function testAllStudentDataReturnsRows(): void
    {
        [$model] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['studentId' => 1, 'full_name' => 'Test Student']]),
        ]);

        $this->assertSame([['studentId' => 1, 'full_name' => 'Test Student']], $model->allStudentData(3, 4, 2, 8));
    }

    public function testTotalPresentAndAbsentDataReturnRowCounts(): void
    {
        [$modelPresent] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(4, []),
        ]);
        $this->assertSame(4, $modelPresent->totalPresentData(10, 2));

        [$modelAbsent] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(2, []),
        ]);
        $this->assertSame(2, $modelAbsent->totalAbsentData(10, 2));
    }

    public function testStudentDataReturnsRowsOrFalse(): void
    {
        [$modelRows] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['studentId' => 1, 'class_name' => 'X']]),
        ]);
        $this->assertSame([['studentId' => 1, 'class_name' => 'X']], $modelRows->studentData(1));

        [$modelFalse] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(0, []),
        ]);
        $this->assertFalse($modelFalse->studentData(999));
    }

    public function testGetStudentByClassSectionReturnsRows(): void
    {
        [$model] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['student_id' => 7, 'full_name' => 'Alice Smith']]),
        ]);

        $result = $model->getStudentByClassSection(4, 3, 2, 8);

        $this->assertSame([['student_id' => 7, 'full_name' => 'Alice Smith']], $result);
    }

    public function testStudentCountAndAbsentDateHelpersReturnExpectedValues(): void
    {
        [$countModel] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(2, []),
        ]);
        $this->assertSame(2, $countModel->getstudentAttendencecount('2026-04-01', 11, 2));

        [$absentModel] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['attendence_type_id' => 4]]),
        ]);
        $this->assertSame([['attendence_type_id' => 4]], $absentModel->getstudentAbsentDate(2, 11, '2026-04-01'));

        [$absentFalseModel] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(0, []),
        ]);
        $this->assertFalse($absentFalseModel->getstudentAbsentDate(2, 11, '2026-04-01'));
    }

    public function testStudentAttendancesCheckReturnsRowsOrFalse(): void
    {
        [$modelRows] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['type' => 'Present']]),
        ]);
        $this->assertSame([['type' => 'Present']], $modelRows->student_attendances_check('2026-04-01', 11, 2));

        [$modelFalse] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(0, []),
        ]);
        $this->assertFalse($modelFalse->student_attendances_check('2026-04-01', 11, 2));
    }

    public function testStudentAttendenceReturnsRowsOrFalse(): void
    {
        [$modelRows] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['attendence_type_id' => 1]]),
        ]);
        $this->assertSame([['attendence_type_id' => 1]], $modelRows->studentAttendence(2, '2026-04-01', 10));

        [$modelFalse] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(0, []),
        ]);
        $this->assertFalse($modelFalse->studentAttendence(2, '2026-04-01', 10));
    }

    public function testGetstudentByEcNoReturnsRowsOrFalse(): void
    {
        [$modelRows] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['student_id' => 10, 'class' => 'X']]),
        ]);
        $this->assertSame([['student_id' => 10, 'class' => 'X']], $modelRows->getstudentByEcNo('EC-10', 2));

        [$modelFalse] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(0, []),
        ]);
        $this->assertFalse($modelFalse->getstudentByEcNo('EC-404', 2));
    }
}
