<?php
declare(strict_types=1);

require_once __DIR__ . '/AttendanceModelTestSupport.php';

final class AttendanceMonthlyTest extends BaseModelTestCase
{
    use AttendanceModelTestSupport;

    public function testFetchyeardropdownReturnsYears(): void
    {
        [$model, $db] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(2, [['year' => '2025'], ['year' => '2026']]),
        ]);

        $result = $model->fetchyeardropdown(2);

        $this->assertSame([['year' => '2025'], ['year' => '2026']], $result);
        $this->assertSame(['select', 'where', 'from', 'group_by', 'get'], $this->callNames($db));
    }

    public function testFetchmonthdropdownMapsMonthNumbersToNames(): void
    {
        [$model] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(2, [['month_number' => 4], ['month_number' => 5]]),
        ]);

        $result = $model->fetchmonthdropdown(2026, 2);

        $this->assertSame([
            ['month_number' => 4, 'month_name' => 'April'],
            ['month_number' => 5, 'month_name' => 'May'],
        ], $result);
    }

    public function testGetTotalWorkingDaysExcludesOffDaysAndHolidayRanges(): void
    {
        [$model] = $this->makeAttendanceModel();

        $result = $model->getTotalWorkingDays(
            '2026-04-01',
            '2026-04-07',
            ['Sunday'],
            [
                ['start_date' => '2026-04-03', 'end_date' => '2026-04-04'],
                ['start_date' => '2026-04-07', 'end_date' => '2026-04-07'],
            ]
        );

        $this->assertSame(3, $result);
    }

    public function testGetTotalStudentAttendanceInAYReturnsIntegerAttendanceCount(): void
    {
        [$model] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['attendance' => '12']]),
        ]);

        $this->assertSame(12, $model->getTotalStudentAttendanceInAY('2026-04-01', '2026-04-30', 10, 2));
    }

    public function testTotalAttendenceByMonthReturnsGroupedCounts(): void
    {
        [$model] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(2, [
                ['month' => '2026-04', 'total_present' => '5', 'total_absent' => '1', 'total_late' => '1'],
                ['month' => '2026-05', 'total_present' => '4', 'total_absent' => '2', 'total_late' => '0'],
            ]),
        ]);

        $result = $model->totalAttendenceByMonth(10, 2, '2026-04-01', '2026-05-31', 9);

        $this->assertCount(2, $result);
        $this->assertSame('2026-04', $result[0]['month']);
    }

    public function testTotalPresentDataofstudentReturnsAggregatedRows(): void
    {
        [$model] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [[
                'total_present' => '5',
                'total_absent' => '2',
            ]]),
        ]);

        $result = $model->totalPresentDataofstudent(10, 2, '2026-04-01', '2026-04-30', 9);

        $this->assertSame([['total_present' => '5', 'total_absent' => '2']], $result);
    }

    public function testMonthlyAggregationQueriesBubbleDatabaseExceptions(): void
    {
        [$model] = $this->makeAttendanceModel([
            'throw_on' => 'get',
            'throw_message' => 'monthly query failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('monthly query failed');
        $model->fetchyeardropdown(2);
    }
}
