<?php
declare(strict_types=1);

require_once __DIR__ . '/AttendanceModelTestSupport.php';

final class AttendanceTeacherTest extends BaseModelTestCase
{
    use AttendanceModelTestSupport;

    public function testAddAttendenceforTopicUpdatesExistingRecordAndTopicStatus(): void
    {
        [$model, $db] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [], (object) ['id' => 7]),
            'update_return_sequence' => [true, true],
        ]);

        $data = ['staff_id' => 5, 'topic_timetable_id' => 12, 'date' => '2026-04-01'];
        $result = $model->addAttendenceforTopic($data, 2, 'Completed');

        $this->assertTrue($result);
        $this->assertSame(2, $db->updateCalls);
        $this->assertSame('topic_timetable', $db->updatedRows[1][0]);
    }

    public function testAddAttendenceforTopicReturnsFalseWhenUpdateFailsOrInsertsWhenMissing(): void
    {
        [$falseModel] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [], (object) ['id' => 7]),
            'update_return' => false,
        ]);
        $this->assertFalse($falseModel->addAttendenceforTopic(['staff_id' => 5, 'topic_timetable_id' => 12], 2, 'Completed'));

        [$insertModel, $insertDb] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(0, []),
        ]);
        $this->assertTrue($insertModel->addAttendenceforTopic(['staff_id' => 5, 'topic_timetable_id' => 12], 2, 'Completed'));
        $this->assertSame(1, $insertDb->insertCalls);
    }

    public function testStudentAttendanceTecherAppUpdatesExistingAttendance(): void
    {
        [$model, $db] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, []),
            'update_return' => true,
        ]);

        $result = $model->student_attendance_techer_app(['attendence_type_id' => 1], '2026-04-01', 11);

        $this->assertTrue($result);
        $this->assertSame(1, $db->updateCalls);
    }

    public function testStudentAttendanceTecherAppInsertsWhenMissingAndReturnsFalseWhenWriteFails(): void
    {
        [$insertModel, $insertDb] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(0, []),
            'insert_return' => true,
        ]);
        $this->assertTrue($insertModel->student_attendance_techer_app(['attendence_type_id' => 1], '2026-04-01', 11));
        $this->assertSame(1, $insertDb->insertCalls);

        [$falseModel] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, []),
            'update_return' => false,
        ]);
        $this->assertFalse($falseModel->student_attendance_techer_app(['attendence_type_id' => 1], '2026-04-01', 11));

        [$insertFalseModel] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(0, []),
            'insert_return' => false,
        ]);
        $this->assertFalse($insertFalseModel->student_attendance_techer_app(['attendence_type_id' => 1], '2026-04-01', 11));
    }

    public function testStudentAttendanceByTeacherInsertsAndUpdatesInsideTransaction(): void
    {
        [$model, $db] = $this->makeAttendanceModel([
            'get_sequence' => [
                $this->resultConfig(0, []),
                $this->resultConfig(1, [], (object) ['id' => 9, 'attendence_type_id' => 4]),
                $this->resultConfig(1, [], (object) ['id' => 10, 'attendence_type_id' => 1]),
            ],
            'trans_status' => true,
        ]);

        $attendanceData = [
            ['student_session_id' => 11, 'attendence_type_id' => 1],
            ['student_session_id' => 12, 'attendence_type_id' => 1],
            ['student_session_id' => 13, 'attendence_type_id' => 1],
        ];

        $result = $model->studentAttendanceByTeacher('2026-04-01', $attendanceData, 5, 2, 4, 3);

        $this->assertTrue($result);
        $this->assertSame(1, $db->insertCalls);
        $this->assertSame(1, $db->updateCalls);
        $this->assertSame(1, $db->transStartCalls);
        $this->assertSame(1, $db->transCompleteCalls);
    }

    public function testStudentAttendanceByTeacherReturnsFalseWhenTransactionFails(): void
    {
        [$model] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(0, []),
            'trans_status' => false,
        ]);

        $result = $model->studentAttendanceByTeacher(
            '2026-04-01',
            [['student_session_id' => 11, 'attendence_type_id' => 1]],
            5,
            2,
            4,
            3
        );

        $this->assertFalse($result);
    }

    public function testTeacherMethodsBubbleDatabaseExceptions(): void
    {
        [$model] = $this->makeAttendanceModel([
            'throw_on' => 'get',
            'throw_message' => 'teacher query failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('teacher query failed');
        $model->student_attendance_techer_app(['attendence_type_id' => 1], '2026-04-01', 11);
    }
}
