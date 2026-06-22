<?php
declare(strict_types=1);

require_once __DIR__ . '/AttendanceModelTestSupport.php';

final class AttendanceStaffTest extends BaseModelTestCase
{
    use AttendanceModelTestSupport;

    public function testSearchStaffAttendencebyRoleReturnsRowsFromRawQuery(): void
    {
        [$model, $db] = $this->makeAttendanceModel([
            'query' => $this->resultConfig(1, [['staff_id' => 5, 'full_name' => 'John Doe']]),
        ]);

        $result = $model->searchStaffAttendencebyRole(2, '2026-04-01', 3);

        $this->assertSame([['staff_id' => 5, 'full_name' => 'John Doe']], $result);
        $this->assertSame(1, $db->queryCalls);
        $this->assertStringContainsString('staff_attendance', $db->queryStrings[0]);
    }

    public function testSearchStaffAttendencebyRoleForMultiShiftReturnsRows(): void
    {
        [$model, $db] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['staff_id' => 5, 'role_name' => 'Teacher']]),
        ]);

        $result = $model->searchStaffAttendencebyRoleForMultiShift(2, '2026-04-01', 3, 1);

        $this->assertSame([['staff_id' => 5, 'role_name' => 'Teacher']], $result);
        $this->assertContains('join', $this->callNames($db));
    }

    public function testSearchStaffByMonthReturnsRowsOrFalse(): void
    {
        [$modelRows] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['attendence_type_id' => 1, 'attendance_date' => '2026-04-01']]),
        ]);
        $this->assertSame([['attendence_type_id' => 1, 'attendance_date' => '2026-04-01']], $modelRows->searchStaffByMonth(5, 2, '2026-04-01'));

        [$modelFalse] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(0, []),
        ]);
        $this->assertFalse($modelFalse->searchStaffByMonth(5, 2, '2026-04-01'));
    }

    public function testStaffAttendenceStatusupdateUpdatesExistingRecord(): void
    {
        [$model, $db] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [], (object) ['id' => 8]),
            'update_return' => true,
        ]);

        $data = ['staff_id' => 5, 'date' => '2026-04-01', 'staff_attendance_type_id' => 1];
        $result = $model->staffAttendenceStatusupdate($data, 2);

        $this->assertTrue($result);
        $this->assertSame(1, $db->updateCalls);
    }

    public function testStaffAttendenceStatusupdateInsertsWhenNoExistingRecord(): void
    {
        [$model, $db] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(0, []),
        ]);

        $data = ['staff_id' => 5, 'date' => '2026-04-01', 'staff_attendance_type_id' => 1];
        $result = $model->staffAttendenceStatusupdate($data, 2);

        $this->assertTrue($result);
        $this->assertSame(1, $db->insertCalls);
    }

    public function testStaffAttendenceStatusupdateForMultiShiftCoversUpdateAndInsertBranches(): void
    {
        [$updateModel, $updateDb] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [], (object) ['id' => 9]),
        ]);
        $data = ['staff_id' => 5, 'shift_id' => 2, 'date' => '2026-04-01', 'staff_attendance_type_id' => 1];
        $this->assertTrue($updateModel->staffAttendenceStatusupdateForMultiShift($data, 2));
        $this->assertSame(1, $updateDb->updateCalls);

        [$insertModel, $insertDb] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(0, []),
        ]);
        $this->assertTrue($insertModel->staffAttendenceStatusupdateForMultiShift($data, 2));
        $this->assertSame(1, $insertDb->insertCalls);
    }

    public function testGetstaffAttendenceReturnsResultArray(): void
    {
        [$model] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['id' => 1, 'attendence_type_id' => 1]]),
        ]);

        $this->assertSame([['id' => 1, 'attendence_type_id' => 1]], $model->getstaffAttendence('2026-04-01', 11, 2));
    }

    public function testStaffAttendenceReturnsRows(): void
    {
        [$model] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['staff_attendance_type_id' => 1, 'intime' => '09:00']]),
        ]);

        $this->assertSame([['staff_attendance_type_id' => 1, 'intime' => '09:00']], $model->staffAttendence(2, '2026-04-01', 5));
    }

    public function testStaffAttendanceMultipleShiftReturnsRows(): void
    {
        [$model] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['office_shift_id' => 2, 'attendance_type' => 'P']]),
        ]);

        $this->assertSame([['office_shift_id' => 2, 'attendance_type' => 'P']], $model->staffAttendanceMultipleShift(2, '2026-04-01', 5));
    }

    public function testStaffMenualAttendanceUpdatesOrInserts(): void
    {
        [$updateModel, $updateDb] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, []),
            'update_return' => true,
        ]);
        $data = ['staff_id' => 5, 'date' => '2026-04-01', 'staff_attendance_type_id' => 1];
        $this->assertTrue($updateModel->staffMenualAttendance($data));
        $this->assertSame(1, $updateDb->updateCalls);

        [$insertModel, $insertDb] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(0, []),
            'insert_return' => true,
        ]);
        $this->assertTrue($insertModel->staffMenualAttendance($data));
        $this->assertSame(1, $insertDb->insertCalls);
    }

    public function testCheckEmployeeLeaveReturnsTrueOrFalse(): void
    {
        [$trueModel] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, []),
        ]);
        $this->assertTrue($trueModel->checkEmployeeLeave(2, '2026-04-01', 5));

        [$falseModel] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(0, []),
        ]);
        $this->assertFalse($falseModel->checkEmployeeLeave(2, '2026-04-01', 5));
    }

    public function testDatabaseExceptionsBubbleForStaffQueries(): void
    {
        [$queryModel] = $this->makeAttendanceModel([
            'throw_on' => 'query',
            'throw_message' => 'staff query failed',
        ]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('staff query failed');
        $queryModel->searchStaffAttendencebyRole(2, '2026-04-01', 3);
    }
}
