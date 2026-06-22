<?php
declare(strict_types=1);

require_once __DIR__ . '/AttendanceModelTestSupport.php';

final class AttendanceHolidayTest extends BaseModelTestCase
{
    use AttendanceModelTestSupport;

    public function testCheckWeeklyOffReturnsTrueOrFalseBasedOnConfiguredDays(): void
    {
        [$trueModel] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['weekly_off' => '["sunday","monday"]']]),
        ]);
        $this->assertTrue($trueModel->checkWeeklyOff(2, 'sunday'));

        [$falseModel] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['weekly_off' => '["sunday","monday"]']]),
        ]);
        $this->assertFalse($falseModel->checkWeeklyOff(2, 'friday'));
    }

    public function testGetHolidaysReturnsRows(): void
    {
        [$model] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['start_date' => '2026-04-10', 'end_date' => '2026-04-12']]),
        ]);

        $this->assertSame([['start_date' => '2026-04-10', 'end_date' => '2026-04-12']], $model->getHolidays(2, '2026-04-01', '2026-04-30'));
    }

    public function testGetAllHolidaysReturnsRowsForCurrentSession(): void
    {
        [$model] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['holiday_title' => 'Festival']]),
        ]);
        $model->current_session = 9;

        $this->assertSame([['holiday_title' => 'Festival']], $model->getAllHolidays(4, 2026, 2));
    }

    public function testGetSundayReturnsMatchingWeekdaysInRange(): void
    {
        [$model] = $this->makeAttendanceModel();

        $result = $model->getSunday('2026-04-01', '2026-04-30', '0');

        $this->assertContains('2026-04-05', $result);
        $this->assertContains('2026-04-26', $result);
    }

    public function testGetmonthlyHolidayonluDateExpandsHolidayDatesWithinMonth(): void
    {
        [$model] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [[
                'holiday_title' => 'Festival',
                'start_date' => '2026-04-10',
                'end_date' => '2026-04-12',
            ]]),
        ]);

        $result = $model->getmonthlyHolidayonluDate(2, 9, '2026', '04');

        $this->assertSame(['2026-04-10', '2026-04-11', '2026-04-12'], $result);
    }

    public function testGetmonthlyHolidayReturnsTitleAndDatePairs(): void
    {
        [$model] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [[
                'holiday_title' => 'Festival',
                'start_date' => '2026-04-10',
                'end_date' => '2026-04-12',
            ]]),
        ]);

        $result = $model->getmonthlyHoliday(2, 9, '2026-04-11', '2026-04-12');

        $this->assertSame([
            ['title' => 'Festival', 'date' => '2026-04-11'],
            ['title' => 'Festival', 'date' => '2026-04-12'],
        ], $result);
    }

    public function testFetchMonthlyHolidayFetchHolidayAndHolidayListReturnRows(): void
    {
        [$monthlyModel] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['holiday_title' => 'Festival']]),
        ]);
        $this->assertSame([['holiday_title' => 'Festival']], $monthlyModel->fetch_monthly_holiday(2, 9));

        [$fetchModel] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['totaldays' => '2']]),
        ]);
        $this->assertSame([['totaldays' => '2']], $fetchModel->fetchHoliday(9, 1, 'id', 'holidays', 2));

        [$listModel] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['holiday_title' => 'Festival', 'start_date' => '2026-04-10', 'end_date' => '2026-04-12']]),
        ]);
        $this->assertSame([['holiday_title' => 'Festival', 'start_date' => '2026-04-10', 'end_date' => '2026-04-12']], $listModel->getholidaylist(2));
    }

    public function testTotalholidayofMonthsBuildsMonthWiseTotals(): void
    {
        [$model] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [[
                'start_date' => '2026-04-29',
                'end_date' => '2026-05-02',
            ]]),
        ]);

        $result = $model->totalholidayofMonths(2, 9, '2026-04-01', '2026-05-31');

        $this->assertSame([
            ['month' => '2026-04', 'holiday' => 2],
            ['month' => '2026-05', 'holiday' => 2],
        ], $result);
    }

    public function testSundayReturnsYesOrNo(): void
    {
        [$model] = $this->makeAttendanceModel();

        $this->assertSame('yes', $model->sunday('2026-04-05'));
        $this->assertSame('no', $model->sunday('2026-04-06'));
    }

    public function testHolidayReturnsYesWhenDateFallsInsideRange(): void
    {
        [$model] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [[
                'start_date' => '2026-04-10',
                'end_date' => '2026-04-12',
            ]]),
        ]);

        $this->assertSame('yes', $model->holiday('2026-04-11', 9, 2));
    }

    public function testHolidayForErpReturnsHolidayMetadataOrNull(): void
    {
        [$modelHoliday] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [[
                'start_date' => '2026-04-10',
                'end_date' => '2026-04-12',
                'holiday_title' => 'Festival',
                'holiday_description' => 'Three day holiday',
            ]]),
        ]);
        $this->assertSame([
            'holiday' => true,
            'title' => 'Festival',
            'holiday_description' => 'Three day holiday',
        ], $modelHoliday->holidayForErp('2026-04-11', 9, 2));

        [$modelNull] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(0, []),
        ]);
        $this->assertNull($modelNull->holidayForErp('2026-04-11', 9, 2));
    }

    public function testWeeklyOffDaysReturnsConfiguredRow(): void
    {
        [$model] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [['weekly_off' => '["sunday"]']], (object) ['weekly_off' => '["sunday"]']),
        ]);

        $result = $model->weekly_off_days(2);

        $this->assertSame('["sunday"]', $result->weekly_off);
    }

    public function testGetmonthlyHolidaySttafAttendanceExpandsDatesInRange(): void
    {
        [$model] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [[
                'holiday_title' => 'Festival',
                'start_date' => '2026-04-10',
                'end_date' => '2026-04-12',
            ]]),
        ]);

        $result = $model->getmonthlyHolidaySttaf_attendance(2, 9, '2026-04-11', '2026-04-12');

        $this->assertSame(['2026-04-11', '2026-04-12'], $result);
    }

    public function testHolidayQueriesBubbleDatabaseExceptions(): void
    {
        [$model] = $this->makeAttendanceModel([
            'throw_on' => 'get',
            'throw_message' => 'holiday query failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('holiday query failed');
        $model->getHolidays(2, '2026-04-01', '2026-04-30');
    }
}
