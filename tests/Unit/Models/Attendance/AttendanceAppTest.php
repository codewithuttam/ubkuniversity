<?php
declare(strict_types=1);

require_once __DIR__ . '/AttendanceModelTestSupport.php';

final class AttendanceAppTest extends BaseModelTestCase
{
    use AttendanceModelTestSupport;

    public function testGetstudentAttendanceAppBuildsHolidayPresentAbsentAndPastMissingStates(): void
    {
        $previousMonth = (new DateTimeImmutable('first day of last month'));
        $year = (int) $previousMonth->format('Y');
        $month = (int) $previousMonth->format('m');
        $daysInMonth = (int) $previousMonth->format('t');

        $holidayDate = $previousMonth->format('Y-m-01');
        $presentDate = $previousMonth->modify('+1 day')->format('Y-m-d');
        $markedAbsentDate = $previousMonth->modify('+2 day')->format('Y-m-d');

        $sequence = [];
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
            if ($date === $holidayDate) {
                $sequence[] = ['row' => (object) ['holiday_title' => 'Festival']];
                continue;
            }

            $sequence[] = ['row' => null];
            if ($date === $presentDate) {
                $sequence[] = ['row' => (object) ['attendence_type_id' => 1]];
            } elseif ($date === $markedAbsentDate) {
                $sequence[] = ['row' => (object) ['attendence_type_id' => 4]];
            } else {
                $sequence[] = ['row' => null];
            }
        }

        [$model] = $this->makeAttendanceModel([
            'get_sequence' => $sequence,
        ]);

        $result = $model->getstudentAttendanceApp(10, $month, $year, 2, 11, 9);

        $this->assertSame('Festival', $result['attendance_data'][$holidayDate]['description']);
        $this->assertSame('#39AC00', $result['attendance_data'][$presentDate]['selectedColor']);
        $this->assertSame('#DE0000', $result['attendance_data'][$markedAbsentDate]['selectedColor']);
        $this->assertSame(1, $result['attendance_counts']['presents']);
        $this->assertSame(1, $result['attendance_counts']['holidays']);
        $this->assertGreaterThanOrEqual(1, $result['attendance_counts']['absents']);
    }

    public function testGetstudentAttendanceAppBuildsUpcomingStateForFutureMonth(): void
    {
        $nextMonth = (new DateTimeImmutable('first day of next month'));
        $year = (int) $nextMonth->format('Y');
        $month = (int) $nextMonth->format('m');
        $daysInMonth = (int) $nextMonth->format('t');

        $sequence = [];
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $sequence[] = ['row' => null];
            $sequence[] = ['row' => null];
        }

        [$model] = $this->makeAttendanceModel([
            'get_sequence' => $sequence,
        ]);

        $result = $model->getstudentAttendanceApp(10, $month, $year, 2, 11, 9);
        $firstDate = sprintf('%04d-%02d-01', $year, $month);

        $this->assertFalse($result['attendance_data'][$firstDate]['selected']);
        $this->assertFalse($result['attendance_data'][$firstDate]['marked']);
    }

    public function testGetStudentAttendanceStatusReturnsHolidayPresentAndAbsentStates(): void
    {
        [$holidayModel] = $this->makeAttendanceModel([
            'get_sequence' => [
                ['row' => (object) ['holiday_title' => 'Festival']],
            ],
        ]);
        $this->assertSame([
            'status' => 'holiday',
            'holiday_title' => 'Festival',
        ], $holidayModel->getStudentAttendanceStatus(11, 2, '2026-04-01'));

        [$presentModel] = $this->makeAttendanceModel([
            'get_sequence' => [
                ['row' => null],
                ['row' => (object) ['attendence_type_id' => 1, 'intime' => '09:00', 'outtime' => '15:00']],
            ],
        ]);
        $this->assertSame([
            'status' => 'present',
            'intime' => '09:00',
            'outtime' => '15:00',
        ], $presentModel->getStudentAttendanceStatus(11, 2, '2026-04-01'));

        [$absentModel] = $this->makeAttendanceModel([
            'get_sequence' => [
                ['row' => null],
                ['row' => null],
            ],
        ]);
        $this->assertSame([
            'status' => 'absent',
            'intime' => '',
            'outtime' => '',
        ], $absentModel->getStudentAttendanceStatus(11, 2, '2026-04-01'));

        [$markedAbsentModel] = $this->makeAttendanceModel([
            'get_sequence' => [
                ['row' => null],
                ['row' => (object) ['attendence_type_id' => 4, 'intime' => '09:30', 'outtime' => '14:00']],
            ],
        ]);
        $this->assertSame([
            'status' => 'absent',
            'intime' => '',
            'outtime' => '',
        ], $markedAbsentModel->getStudentAttendanceStatus(11, 2, '2026-04-01'));
    }

    public function testStudentpresentabsentdataReturnsAggregatedRows(): void
    {
        [$model, $db] = $this->makeAttendanceModel([
            'get' => $this->resultConfig(1, [[
                'month' => '4',
                'present' => '20',
                'absent' => '2',
                'date' => '2026-04-01',
            ]]),
        ]);

        $result = $model->studentpresentabsentdata('2026-04-01', 2, 3, 4);

        $this->assertSame([[
            'month' => '4',
            'present' => '20',
            'absent' => '2',
            'date' => '2026-04-01',
        ]], $result);
        $this->assertSame(['select', 'from', 'where', 'where', 'where', 'where', 'group_by', 'get'], $this->callNames($db));
    }

    public function testAppMethodsBubbleDatabaseExceptions(): void
    {
        [$model] = $this->makeAttendanceModel([
            'throw_on' => 'get',
            'throw_message' => 'app query failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('app query failed');
        $model->getStudentAttendanceStatus(11, 2, '2026-04-01');
    }
}
