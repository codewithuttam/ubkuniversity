<?php
declare(strict_types=1);

require_once __DIR__ . '/AttendanceReportMockFactory.php';

abstract class BaseAttendanceReportTest extends AccountsControllerTestBase
{
    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['attendance_report_helper_results'] = [
            'weekDayOff' => [],
            'student_attendance_monthly_value' => 0,
            'student_attendance_monthly_in_outData' => [],
            'get_timeDiffrence' => ['badge' => 'Good', 'Totallate' => 0],
            'time_difference' => 0,
            'no_late_halfdays' => 'PRESENT',
            'late_halfdayAttendance' => '',
            'weekdaysoff' => false,
        ];
        $GLOBALS['attendance_report_helper_callbacks'] = [];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['attendance_report_helper_results'], $GLOBALS['attendance_report_helper_callbacks']);
        parent::tearDown();
    }

    protected function makeAttendanceReportController(string $className, array $options = []): object
    {
        $input = new AccountsFakeInput($options);
        $db = new AccountsFakeDb($options);
        $output = new AccountsFakeOutput();
        $upload = new AccountsFakeUpload($options);
        $formValidation = new AccountsFakeFormValidation($options);

        AttendanceReportMockFactory::register($options, $formValidation, $upload);

        $controller = new $className();
        $controller->input = $input;
        $controller->db = $db;
        $controller->output = $output;
        $controller->form_validation = $controller->form_validation ?? $formValidation;
        $controller->upload = $controller->upload ?? $upload;
        $controller->objOfJwt = new AttendanceReportFakeJwt($options);
        $controller->rawInput = $options['rawInput'] ?? '';

        return $controller;
    }
}
