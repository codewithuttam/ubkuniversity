<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../Support/MockFactory.php';
require_once APPPATH . 'libraries/AttendanceService.php';

/**
 * Covers AttendanceService's time-boundary classification against the
 * exact table from the spec: 09:55->Present, 10:00->Present,
 * 10:01/10:15/10:30->Late, 13:00/13:15->Half Day, an early checkout
 * before 15:00 (with no lateness)->Early Leave. Half Day takes priority
 * over Late (a very late arrival is worse than a merely-late one), and
 * Early Leave only applies when the arrival itself wasn't already late.
 */
final class AttendanceServiceClassificationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        CoreControllerMockFactory::boot();
        new CI_Controller();
    }

    protected function tearDown(): void
    {
        CoreControllerMockFactory::boot();
        parent::tearDown();
    }

    /**
     * @dataProvider punchProvider
     */
    public function testClassifyPunchMatchesSpecBoundaries(string $intime, ?string $outtime, string $expected): void
    {
        $service = new AttendanceService();

        $rule = [
            'office_start_time'       => '10:00:00',
            'late_from_time'          => '10:01:00',
            'late_to_time'            => '10:30:00',
            'half_day_from_time'      => '13:00:00',
            'early_leave_before_time' => '15:00:00',
        ];

        $method = new ReflectionMethod(AttendanceService::class, 'classifyPunch');
        $method->setAccessible(true);

        $this->assertSame($expected, $method->invoke($service, $intime, $outtime, $rule));
    }

    public static function punchProvider(): array
    {
        return [
            '09:55 in -> Present' => ['09:55:00', null, 'Present'],
            '10:00 in -> Present (on time)' => ['10:00:00', null, 'Present'],
            '10:01 in -> Late (start of window)' => ['10:01:00', null, 'Late'],
            '10:15 in -> Late' => ['10:15:00', null, 'Late'],
            '10:30 in -> Late (end of window)' => ['10:30:00', null, 'Late'],
            '13:00 in -> Half Day (start of window)' => ['13:00:00', null, 'Half Day'],
            '13:15 in -> Half Day' => ['13:15:00', null, 'Half Day'],
            '09:00 in, 14:30 out -> Early Leave' => ['09:00:00', '14:30:00', 'Early Leave'],
        ];
    }
}
