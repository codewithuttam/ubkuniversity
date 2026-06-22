<?php
declare(strict_types=1);

require_once __DIR__ . '/AttendanceModelTestSupport.php';

final class AttendancePayrollTest extends BaseModelTestCase
{
    use AttendanceModelTestSupport;

    public function testGetAttendenceReportofstaffAppBuildsHolidayLeavePresentLateAndAbsentRows(): void
    {
        $monthDate = new DateTimeImmutable('first day of last month');
        $year = (int) $monthDate->format('Y');
        $month = (int) $monthDate->format('m');

        $start = $monthDate->format('Y-m-01');
        $holidayDate = $monthDate->format('Y-m-01');
        $leaveDate = $monthDate->modify('+1 day')->format('Y-m-d');
        $presentDate = $monthDate->modify('+2 day')->format('Y-m-d');
        $lateDate = $monthDate->modify('+3 day')->format('Y-m-d');
        $absentDate = $monthDate->modify('+4 day')->format('Y-m-d');

        [$model] = $this->makeAttendanceModel([
            'get_sequence' => [
                $this->resultConfig(3, [
                    ['id' => 1, 'date' => $presentDate, 'staff_attendance_type_id' => 1, 'intime' => '09:00', 'outtime' => '15:00'],
                    ['id' => 2, 'date' => $lateDate, 'staff_attendance_type_id' => 3, 'intime' => '09:15', 'outtime' => '15:00'],
                    ['id' => 3, 'date' => $absentDate, 'staff_attendance_type_id' => 4, 'intime' => '', 'outtime' => ''],
                ]),
                $this->resultConfig(1, [[
                    'holiday_title' => 'Festival',
                    'start_date' => $holidayDate,
                    'end_date' => $holidayDate,
                ]]),
                $this->resultConfig(1, [[
                    'leave_from' => $leaveDate,
                    'leave_to' => $leaveDate,
                    'leave_type_id' => 2,
                ]]),
            ],
        ]);

        $result = $model->getAttendenceReportofstaffApp(5, 2, $month, $year, 9);

        $this->assertSame('Holiday', $result['attendance_data'][0]['attendance']);
        $this->assertSame('Leave', $result['attendance_data'][1]['attendance']);
        $this->assertSame('Present', $result['attendance_data'][2]['attendance']);
        $this->assertSame('Late', $result['attendance_data'][3]['attendance']);
        $this->assertSame('Absent', $result['attendance_data'][4]['attendance']);
        $this->assertSame(2, $result['attendance_counts']['presents']);
        $this->assertSame(1, $result['attendance_counts']['holidays']);
        $this->assertSame(1, $result['attendance_counts']['leaves']);
        $this->assertGreaterThanOrEqual(1, $result['attendance_counts']['absents']);
        $this->assertSame($start, substr($result['attendance_data'][0]['attendanceDate'], 0, 10));
    }

    public function testGetAttendenceReportofstaffAppMarksFutureMonthAsUpcoming(): void
    {
        $monthDate = new DateTimeImmutable('first day of next month');
        $year = (int) $monthDate->format('Y');
        $month = (int) $monthDate->format('m');

        [$model] = $this->makeAttendanceModel([
            'get_sequence' => [
                $this->resultConfig(0, []),
                $this->resultConfig(0, []),
                $this->resultConfig(0, []),
            ],
        ]);

        $result = $model->getAttendenceReportofstaffApp(5, 2, $month, $year, 9);

        $this->assertSame('Upcoming', $result['attendance_data'][0]['attendance']);
        $this->assertFalse($result['attendance_data'][0]['selected']);
    }

    public function testGetAttendenceReporforPayrollReturnsCountsOnly(): void
    {
        $monthDate = new DateTimeImmutable('first day of last month');
        $year = (int) $monthDate->format('Y');
        $month = (int) $monthDate->format('m');
        $holidayDate = $monthDate->format('Y-m-01');
        $leaveDate = $monthDate->modify('+1 day')->format('Y-m-d');
        $presentDate = $monthDate->modify('+2 day')->format('Y-m-d');
        $lateDate = $monthDate->modify('+3 day')->format('Y-m-d');
        $absentDate = $monthDate->modify('+4 day')->format('Y-m-d');

        [$model] = $this->makeAttendanceModel([
            'get_sequence' => [
                $this->resultConfig(3, [
                    ['id' => 1, 'date' => $presentDate, 'staff_attendance_type_id' => 1, 'intime' => '09:00', 'outtime' => '15:00'],
                    ['id' => 2, 'date' => $lateDate, 'staff_attendance_type_id' => 3, 'intime' => '09:15', 'outtime' => '15:00'],
                    ['id' => 3, 'date' => $absentDate, 'staff_attendance_type_id' => 4, 'intime' => '', 'outtime' => ''],
                ]),
                $this->resultConfig(1, [[
                    'holiday_title' => 'Festival',
                    'start_date' => $holidayDate,
                    'end_date' => $holidayDate,
                ]]),
                $this->resultConfig(1, [[
                    'leave_from' => $leaveDate,
                    'leave_to' => $leaveDate,
                    'leave_type_id' => 2,
                ]]),
            ],
        ]);

        $result = $model->getAttendenceReporforPayroll(5, 2, $month, $year, 9);

        $this->assertSame(2, $result['presents']);
        $this->assertSame(1, $result['holidays']);
        $this->assertSame(1, $result['leaves']);
        $this->assertGreaterThanOrEqual(1, $result['absents']);
    }

    public function testPayrollMethodsBubbleDatabaseExceptions(): void
    {
        [$model] = $this->makeAttendanceModel([
            'throw_on' => 'get',
            'throw_message' => 'payroll query failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('payroll query failed');
        $model->getAttendenceReporforPayroll(5, 2, 4, 2026, 9);
    }
}
