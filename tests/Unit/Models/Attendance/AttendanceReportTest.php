<?php
declare(strict_types=1);

require_once __DIR__ . '/AttendanceModelTestSupport.php';

final class AttendanceReportTest extends BaseModelTestCase
{
    use AttendanceModelTestSupport;

    /**
     * @dataProvider numericCountMethodProvider
     */
    public function testNumericCountMethodsReturnNumRows(
        string $method,
        array $args,
        int $expected
    ): void {
        [$model] = $this->makeAttendanceModel([
            'get' => $this->resultConfig($expected, []),
        ]);

        $this->assertSame($expected, $model->{$method}(...$args));
    }

    public static function numericCountMethodProvider(): array
    {
        return [
            'getTotalRowsofstudent' => ['getTotalRowsofstudent', [2, 3, 4, 9], 5],
            'getTotalRowsofstaff' => ['getTotalRowsofstaff', [2, 7], 4],
            'getTotalRowsofstudentbyBatch' => ['getTotalRowsofstudentbyBatch', [2, 10], 3],
            'getTotalPresent' => ['getTotalPresent', [10, 3, 4, 4, 2026, 2], 6],
            'getTotalAbsent' => ['getTotalAbsent', [10, 3, 4, 4, 2026, 2], 2],
            'studentAttendenceDetails' => ['studentAttendenceDetails', [11], 7],
        ];
    }

    public function testFetchstudentTableAndStudentBatchTableReturnRowsOrFalse(): void
    {
        [$tableModel] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['id' => 1, 'firstname' => 'Alice']]),
        ]);
        $this->assertSame([['id' => 1, 'firstname' => 'Alice']], $tableModel->fetchstudentTable(2, 0, 10, 3, 4));

        [$tableFalse] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(0, []),
        ]);
        $this->assertFalse($tableFalse->fetchstudentTable(2, 0, 10, 3, 4));

        [$batchModel] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['id' => 1, 'firstname' => 'Alice']]),
        ]);
        $this->assertSame([['id' => 1, 'firstname' => 'Alice']], $batchModel->getTotalRowsofstudentsforBatch(2, 0, 10, 7));

        [$batchFalse] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(0, []),
        ]);
        $this->assertFalse($batchFalse->getTotalRowsofstudentsforBatch(2, 0, 10, 7));
    }

    public function testSearchAttendanceReportReturnsRowsFromRawQuery(): void
    {
        [$model, $db] = $this->makeAttendanceModel([
            'query' => $this->resultConfig(1, [['id' => 5, 'att_type' => 'Present']]),
        ]);

        $result = $model->searchAttendanceReport(3, '2026-04-01', 2);

        $this->assertSame([['id' => 5, 'att_type' => 'Present']], $result);
        $this->assertSame(1, $db->queryCalls);
    }

    public function testSearchAttendanceByMonthReturnsRowsOrFalse(): void
    {
        [$rowsModel] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['attendance_date' => '2026-04-01', 'type' => 'Present']]),
        ]);
        $this->assertSame([['attendance_date' => '2026-04-01', 'type' => 'Present']], $rowsModel->searchAttendanceByMonth(3, 4, '2026-04-01', 2, 11));

        [$falseModel] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(0, []),
        ]);
        $this->assertFalse($falseModel->searchAttendanceByMonth(3, 4, '2026-04-01', 2, 11));
    }

    public function testSearchAttendanceByMonthOptimizedReturnsRows(): void
    {
        [$model] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['attendance_date' => '2026-04-01', 'student_id' => 11]]),
        ]);

        $this->assertSame([['attendance_date' => '2026-04-01', 'student_id' => 11]], $model->searchAttendanceByMonthOptimized(3, 4, '2026-04-01', '2026-04-30', 2));
    }

    public function testGetAndGetstaffattendencetypeReturnRowArrayOrResultArray(): void
    {
        [$getById] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [], null, ['id' => 1, 'type' => 'Present']),
        ]);
        $this->assertSame(['id' => 1, 'type' => 'Present'], $getById->get(1));

        [$getAll] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(2, [['id' => 1], ['id' => 2]]),
        ]);
        $this->assertSame([['id' => 1], ['id' => 2]], $getAll->get());

        [$staffTypeById] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [], null, ['id' => 1, 'type' => 'Present']),
        ]);
        $this->assertSame(['id' => 1, 'type' => 'Present'], $staffTypeById->getstaffattendencetype(1));

        [$staffTypeAll] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(2, [['id' => 1], ['id' => 2]]),
        ]);
        $this->assertSame([['id' => 1], ['id' => 2]], $staffTypeAll->getstaffattendencetype());
    }

    public function testFetchByIdAndFetchAllTableReturnRows(): void
    {
        [$byIdModel] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['id' => 1, 'date' => '2026-04-01']]),
        ]);
        $this->assertSame([['id' => 1, 'date' => '2026-04-01']], $byIdModel->fetch_by_id(1, 'id', 'student_attendences', 2));

        [$allTableModel] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['id' => 1, 'holiday_title' => 'Festival']]),
        ]);
        $this->assertSame([['id' => 1, 'holiday_title' => 'Festival']], $allTableModel->fetch_all_table(2, 9));
    }

    public function testAggregateTotalMethodsReturnTotalsOrZero(): void
    {
        [$presentModel] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['total' => '8']]),
        ]);
        $this->assertSame('8', $presentModel->getTotalPresentAbsent('04', '2026', 2, 11, 1));

        [$presentZero] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(0, []),
        ]);
        $this->assertSame(0, $presentZero->getTotalPresentAbsent('04', '2026', 2, 11, 1));

        [$monthlyModel] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['total' => '5']]),
        ]);
        $this->assertSame('5', $monthlyModel->getTotalPresentAbsentforMonthlyreport('2026-04-01', '2026-04-30', 2, 11, 1));

        [$monthlyZero] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(0, []),
        ]);
        $this->assertSame(0, $monthlyZero->getTotalPresentAbsentforMonthlyreport('2026-04-01', '2026-04-30', 2, 11, 1));

        [$staffModel] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['total' => '4']]),
        ]);
        $this->assertSame('4', $staffModel->getTotalStaffPresentAbsent('04', '2026', 2, 5, 1));

        [$staffZero] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(0, []),
        ]);
        $this->assertSame(0, $staffZero->getTotalStaffPresentAbsent('04', '2026', 2, 5, 1));
    }

    public function testReportMethodsBubbleDatabaseExceptions(): void
    {
        [$model] = $this->makeAttendanceModel([
            'throw_on' => 'get',
            'throw_message' => 'report query failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('report query failed');
        $model->fetchstudentTable(2, 0, 10, 3, 4);
    }
}
