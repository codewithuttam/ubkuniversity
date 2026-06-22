<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if (!defined('BASEPATH')) {
    define('BASEPATH', __DIR__ . DIRECTORY_SEPARATOR);
}

require_once dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'helpers' . DIRECTORY_SEPARATOR . 'main_helper.php';

final class MainHelperTest extends TestCase
{
    public function testGetRandomPasswordHonorsLengthAndCharacterOptions(): void
    {
        $password = '';
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $password = getRandomPassword(8, 8, true, true, true);
            if (preg_match('/[A-Z]/', $password) === 1 && preg_match('/[0-9]/', $password) === 1) {
                break;
            }
        }

        $this->assertSame(8, strlen($password));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9!@#$%^&*()\-\_=+]{8}$/', $password);
        $this->assertMatchesRegularExpression('/[A-Z]/', $password);
        $this->assertMatchesRegularExpression('/[0-9]/', $password);
    }

    public function testGetRandomPasswordRejectsInvalidLengthRange(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Minimum length cannot be greater than maximum length.');

        getRandomPassword(10, 4);
    }

    public function testGetRandomPasswordCanIncludeSpecialCharacters(): void
    {
        $password = getRandomPassword(12, 12, false, false, true);

        $this->assertSame(12, strlen($password));
        $this->assertMatchesRegularExpression('/[!@#$%^&*()\-\_=+]/', $password);
    }

    public function testGenerateBarcodeReturnsThirteenDigits(): void
    {
        $barcode = generateBarcode();

        $this->assertMatchesRegularExpression('/^\d{13}$/', $barcode);
    }

    public function testGenerateGraphHelpersBuildExpectedStructures(): void
    {
        $weekly = genrateGraphData([
            ['date' => '2026-06-15', 'admission_enquiry' => 5],
            ['date' => '2026-06-16', 'admission_enquiry' => 7],
        ], 'Admissions');

        $common = genrateGraphDataCommon([
            ['date' => '2026-06-15', 'total_amount' => 12],
        ], 'Revenue');

        $fees = genrateGraphDataforfeescollection([
            ['month' => 6, 'total_amnount' => 50],
        ], 'Fees');

        $this->assertSame(['Mon', 'Tue'], $weekly['labels']);
        $this->assertSame([5, 7], $weekly['datasets'][0]['data']);
        $this->assertSame([12], $common['datasets'][0]['data']);
        $this->assertSame(['Jun'], $fees['labels']);
    }

    public function testGenerateComparisonAndChartHelpersBuildExpectedStructures(): void
    {
        $vsGraph = genratevsgraph(
            [['month' => 6, 'issue_books' => 3, 'return_books' => 2]],
            'Issued',
            'Returned'
        );
        $vsGraphApp = genratevsgraphApp(
            [['month' => 6, 'issue_books' => 4, 'return_books' => 1]],
            'Issued',
            'Returned'
        );
        $weeklyCompare = genratevsgraphweelky(
            [['date' => '2026-06-15', 'issue_books' => 5, 'return_books' => 3]],
            'Issued',
            'Returned'
        );
        $donut = genratedonatforadmin([['Paid' => 10, 'Due' => 2]], ['#111', '#222']);
        $pie = genratePieChartforadmin(['Paid' => 10, 'Due' => 2], ['#111', '#222']);
        $pieApp = genratePieChartforadminApp(['Paid' => 10, 'Due' => 2], ['#111', '#222']);
        $bar = genrateBarChart([['month' => 6, 'amount' => 99]], 'Amount');

        $this->assertSame('Issued', $vsGraph['datasets'][0]['label']);
        $this->assertSame(4, $vsGraphApp[0][0]['value']);
        $this->assertSame(['Mon'], $weeklyCompare['labels']);
        $this->assertSame(['10.0', '2.0'], $donut['datasets'][0]['data']);
        $this->assertSame(['#111', '#222'], $pie['datasets'][0]['backgroundColor']);
        $this->assertSame('Paid', $pieApp[0]['label']);
        $this->assertSame([99], $bar['datasets'][0]['data']);
    }

    public function testTimeHelpersReturnExpectedValues(): void
    {
        $difference = get_timeDiffrence('2026-06-18 09:20:00', '2026-06-18 09:00:00', 10);
        $overtime = overtime_calculate('2026-06-18 09:00:00', '2026-06-18 10:30:00', 60);
        $lunch = get_lunchtimeDiffrence('2026-06-18 12:00:00', '2026-06-18 13:30:00', 30);

        $this->assertSame('20 m', str_replace('0 h ', '', $difference['badge']));
        $this->assertSame(20, $difference['Totallate']);
        $this->assertSame(90, $overtime['Total_overtime']);
        $this->assertSame(60, $lunch['Totallate']);
        $this->assertSame('09:15:00', change_time_format('2026-06-18 09:15 am'));
        $this->assertSame('09:15 am', get_timeHour('2026-06-18 09:15:00'));
        $this->assertSame(90, time_difference('2026-06-18 09:00:00', '2026-06-18 10:30:00'));
    }

    public function testAttendanceAndFormattingHelpersCoverBoundaryBranches(): void
    {
        $this->assertSame('PRESENT', no_late_halfdays(5, 10));
        $this->assertSame('LATE', no_late_halfdays(30, 10));
        $this->assertSame('LATE', no_late_halfdaysstudent(30, 10));
        $this->assertSame('LATE', late_halfdayAttendance(30, 10));
        $this->assertSame('LATE', late_halfdayAttendanceStudent(30, 10));
        $this->assertSame('01 h 30 m', secondtohours(90));
        $this->assertSame('01 h30 m', totalworksecondtohours(90));
        $this->assertSame('---', get_timeHour(''));
    }
}
