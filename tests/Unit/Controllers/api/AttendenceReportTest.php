<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseAttendanceReportTest.php';
require_once APPPATH . 'controllers/api/AttendenceReport.php';

final class AttendenceReportTest extends BaseAttendanceReportTest
{
    public static function invalidMethodProvider(): array
    {
        return [
            ['studentmonthlyAttendencebyclass'],
            ['getStududentMonthlyById'],
            ['studentyearlyAttendenceReport'],
            ['yearlyAttendenceReportbyStuID'],
            ['getStaffMonthlyById'],
            ['getStudentfullmonthReport'],
            ['staffAttendanceList'],
            ['staffmonthlyAttendenceReport_new'],
        ];
    }

    /**
     * @dataProvider invalidMethodProvider
     */
    public function testInvalidRequestMethodsReturnBadRequest(string $method): void
    {
        [$decoded] = $this->invokeAttendenceReport($method, [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeAttendanceReportController(AttendenceReport::class, $this->baseOptions());

        $this->assertInstanceOf(AttendenceReport::class, $controller);
        $this->assertNotNull($controller->AttendaceModel);
        $this->assertNotNull($controller->StudentModel);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->StaffModel);
        $this->assertNotNull($controller->objOfJwt);
    }

    public function testStudentMonthlyAttendenceByClassReturnsSuccessForClassAndSection(): void
    {
        [$decoded] = $this->invokeAttendenceReport('studentmonthlyAttendencebyclass', [
            'jwtData' => ['role' => 'employee', 'ID' => 99, 'branchID' => 5, 'active_session' => 2025],
            'AttendaceModel' => [
                'getStudentByClassSection' => [
                    ['student_id' => 301, 'full_name' => 'Student A', 'roll_no' => '7'],
                    ['student_id' => 302, 'full_name' => 'Student B', 'roll_no' => '8'],
                ],
                'searchAttendanceByMonthOptimized' => [
                    [
                        'student_id' => 301,
                        'attendance_date' => '2099-2-01',
                        'attendence_type_id' => 1,
                        'intime' => '09:00:00',
                        'outtime' => '15:00:00',
                    ],
                ],
            ],
        ]);

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Feb', $decoded['data']['monthName']);
        $this->assertSame(2099, $decoded['data']['yearValue']);
        $this->assertSame(10, $decoded['data']['class_id']);
        $this->assertSame(20, $decoded['data']['section_id']);
        $this->assertSame(11, $decoded['data']['totalPresent']);
        $this->assertSame(2, $decoded['data']['totalAbsent']);
        $this->assertSame(1, $decoded['data']['totalLate']);
        $this->assertCount(2, $decoded['data']['resultlist']);
        $this->assertSame('Student A', $decoded['data']['resultlist'][0]['student_name']);
        $this->assertCount(28, $decoded['data']['resultlist'][0]['301_0']);
        $this->assertContains('', array_column($decoded['data']['resultlist'][0]['301_0'], 'attendence_type_id'));
    }

    public function testStudentMonthlyAttendenceByClassReturnsNoDataForMissingClassSectionOrMonth(): void
    {
        [$decoded] = $this->invokeAttendenceReport('studentmonthlyAttendencebyclass', [
            'get' => [
                'class_id' => 999,
                'section_id' => 404,
                'session' => 2025,
                'year' => 2099,
                'month' => 13,
            ],
            'AttendaceModel' => [
                'getStudentByClassSection' => [],
            ],
        ]);

        $this->assertSame(NO_DATA_FOUND, $decoded['Status']);
        $this->assertSame([], $decoded['data']);
    }

    public function testStudentMonthlyAttendenceByClassReturnsJwtAndDatabaseFailures(): void
    {
        [$decoded] = $this->invokeAttendenceReport('studentmonthlyAttendencebyclass', [
            'jwtExceptionMessage' => 'unauthorized access',
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('unauthorized access', $decoded['message']);

        [$decoded] = $this->invokeAttendenceReport('studentmonthlyAttendencebyclass', [
            'AttendaceModel_throws' => ['getStudentByClassSection' => 'student monthly query failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('student monthly query failed', $decoded['message']);
    }

    public function testGetStududentMonthlyByIdReturnsMonthlyReport(): void
    {
        [$decoded] = $this->invokeAttendenceReport('getStududentMonthlyById', [
            'jwtData' => ['role' => 'employee', 'ID' => 88, 'branchID' => 5, 'active_session' => 2025],
            'AttendaceModel_callbacks' => [
                'searchAttendanceByMonth' => static function ($class, $section, $date, $branchID = null, $studentSessionId = null) {
                    if ($date === '2099-2-01') {
                        return [[
                            'attendence_type_id' => 1,
                            'attendance_date' => $date,
                            'Student_id' => 301,
                            'intime' => '09:00:00',
                            'outtime' => '15:00:00',
                        ]];
                    }

                    return false;
                },
                'getTotalPresentAbsent' => static function ($month, $year, $branchID, $sessionId, $type) {
                    return match ($type) {
                        1 => 20,
                        4 => 3,
                        3 => 2,
                        default => 0,
                    };
                },
            ],
        ]);

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Feb', $decoded['data']['monthName']);
        $this->assertSame(20, $decoded['data']['info']['totalPresent']);
        $this->assertSame(3, $decoded['data']['info']['totalAbsent']);
        $this->assertSame(2, $decoded['data']['info']['totalLate']);
        $this->assertSame('Student A', $decoded['data']['info']['full_name']);
        $this->assertCount(28, $decoded['data']['resultlist']);
        $this->assertContains('', array_column($decoded['data']['resultlist'], 'attendence_type_id'));
    }

    public function testGetStududentMonthlyByIdReturnsFailureForInvalidStudentOrNoAttendance(): void
    {
        [$decoded] = $this->invokeAttendenceReport('getStududentMonthlyById', [
            'get' => [
                'session' => 2025,
                'year' => 2099,
                'month' => 13,
                'id' => 9999,
            ],
            'AttendaceModel' => [
                'studentData' => [],
                'getmonthlyHoliday' => [],
            ],
        ]);

        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
        $this->assertSame('No Data Found', $decoded['message']);
    }

    public function testGetStududentMonthlyByIdReturnsJwtAndDatabaseFailures(): void
    {
        [$decoded] = $this->invokeAttendenceReport('getStududentMonthlyById', [
            'jwtExceptionMessage' => 'invalid token',
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('invalid token', $decoded['message']);

        [$decoded] = $this->invokeAttendenceReport('getStududentMonthlyById', [
            'AttendaceModel_throws' => ['studentData' => 'student monthly lookup failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('student monthly lookup failed', $decoded['message']);
    }

    public function testStudentYearlyAttendenceReportReturnsYearlyReport(): void
    {
        [$decoded] = $this->invokeAttendenceReport('studentyearlyAttendenceReport', [
            'jwtData' => ['role' => 'employee', 'ID' => 77, 'branchID' => 5, 'active_session' => 2025],
            'AttendaceModel_callbacks' => [
                'fetchHoliday' => static function ($sessionId, $holidayId) {
                    return [['totaldays' => $holidayId === 1 ? 0 : 2]];
                },
                'totalPresentData' => static fn($studentId) => $studentId === 301 ? 18 : 21,
                'totalAbsentData' => static fn($studentId) => $studentId === 301 ? 2 : 1,
            ],
            'AttendaceModel' => [
                'fetch_all_table' => [
                    ['id' => 1],
                    ['id' => 2],
                ],
                'allStudentData' => [
                    ['studentId' => 301, 'roll_no' => '7', 'full_name' => 'Student A'],
                    ['studentId' => 302, 'roll_no' => '8', 'full_name' => 'Student B'],
                ],
            ],
        ]);

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(3, $decoded['data']['totalSchoolHoliday']);
        $this->assertCount(2, $decoded['data']['resultlist']);
        $this->assertSame(18, $decoded['data']['resultlist'][0]['singleStudentPresentData']);
        $this->assertSame(1, $decoded['data']['resultlist'][1]['singleStudentAbsentData']);
    }

    public function testStudentYearlyAttendenceReportReturnsNoSessionOrNoStudentFailures(): void
    {
        [$decoded] = $this->invokeAttendenceReport('studentyearlyAttendenceReport', [
            'CommonModel' => [
                'showalldata' => [],
            ],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('No data found', $decoded['msg']);

        [$decoded] = $this->invokeAttendenceReport('studentyearlyAttendenceReport', [
            'AttendaceModel' => [
                'allStudentData' => [],
            ],
        ]);
        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame('No student found', $decoded['msg']);
    }

    public function testStudentYearlyAttendenceReportReturnsJwtAndDatabaseFailures(): void
    {
        [$decoded] = $this->invokeAttendenceReport('studentyearlyAttendenceReport', [
            'jwtExceptionMessage' => 'forbidden',
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('forbidden', $decoded['message']);

        [$decoded] = $this->invokeAttendenceReport('studentyearlyAttendenceReport', [
            'AttendaceModel_throws' => ['fetch_all_table' => 'yearly attendance query failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('yearly attendance query failed', $decoded['message']);
    }

    public function testYearlyAttendenceReportByStuIdReturnsMergedYearlyReport(): void
    {
        [$decoded] = $this->invokeAttendenceReport('yearlyAttendenceReportbyStuID', [
            'jwtData' => ['role' => 'employee', 'ID' => 66, 'branchID' => 5, 'active_session' => 2025],
            'AttendaceModel' => [
                'totalAttendenceByMonth' => [
                    ['month' => 'January', 'present' => 20],
                    ['month' => 'February', 'present' => 18],
                ],
                'totalholidayofMonths' => [
                    ['month' => 'January', 'holiday' => 2],
                ],
                'totalPresentDataofstudent' => ['present' => 38, 'absent' => 4],
            ],
        ]);

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']['details']);
        $this->assertSame(2, $decoded['data']['details'][0]['holiday']);
        $this->assertSame('February', $decoded['data']['details'][1]['month']);
        $this->assertSame(38, $decoded['data']['total']['present']);
    }

    public function testYearlyAttendenceReportByStuIdHandlesMissingSessionAndEmptyAttendance(): void
    {
        [$decoded] = $this->invokeAttendenceReport('yearlyAttendenceReportbyStuID', [
            'CommonModel' => [
                'showalldata' => [],
            ],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('No data found', $decoded['msg']);

        [$decoded] = $this->invokeAttendenceReport('yearlyAttendenceReportbyStuID', [
            'AttendaceModel' => [
                'totalAttendenceByMonth' => [],
                'totalholidayofMonths' => [],
                'totalPresentDataofstudent' => [],
            ],
        ]);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame([], $decoded['data']['details']);
        $this->assertSame([], $decoded['data']['total']);
    }

    public function testYearlyAttendenceReportByStuIdReturnsJwtAndDatabaseFailures(): void
    {
        [$decoded] = $this->invokeAttendenceReport('yearlyAttendenceReportbyStuID', [
            'jwtExceptionMessage' => 'jwt failed',
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('jwt failed', $decoded['message']);

        [$decoded] = $this->invokeAttendenceReport('yearlyAttendenceReportbyStuID', [
            'AttendaceModel_throws' => ['totalAttendenceByMonth' => 'student yearly query failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('student yearly query failed', $decoded['message']);
    }

    public function testGetStaffMonthlyByIdReturnsMonthlyReport(): void
    {
        [$decoded] = $this->invokeAttendenceReport('getStaffMonthlyById', [
            'jwtData' => ['role' => 'employee', 'ID' => 55, 'branchID' => 5, 'active_session' => 2025],
            'AttendaceModel_callbacks' => [
                'searchStaffByMonth' => static function ($staffId, $branchID, $date) {
                    if ($date === '2099-2-01') {
                        return [[
                            'attendence_type_id' => 1,
                            'attendance_date' => $date,
                            'staff_id' => $staffId,
                            'intime' => '09:00:00',
                            'outtime' => '17:00:00',
                        ]];
                    }

                    return false;
                },
                'getTotalStaffPresentAbsent' => static function ($month, $year, $branchID, $staffId, $type) {
                    return match ($type) {
                        1 => 21,
                        4 => 2,
                        3 => 1,
                        default => 0,
                    };
                },
            ],
        ]);

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Staff A', $decoded['data']['info']['full_name']);
        $this->assertSame(21, $decoded['data']['info']['totalPresent']);
        $this->assertSame(2, $decoded['data']['info']['totalAbsent']);
        $this->assertSame(1, $decoded['data']['info']['totalLate']);
        $this->assertSame('Staff A', $decoded['data']['resultlist'][0]['staff_name']);
        $this->assertCount(29, $decoded['data']['resultlist']);
    }

    public function testGetStaffMonthlyByIdReturnsFailureForInvalidStaffOrNoAttendance(): void
    {
        [$decoded] = $this->invokeAttendenceReport('getStaffMonthlyById', [
            'get' => [
                'session' => 2025,
                'year' => 2099,
                'month' => 13,
                'id' => 9999,
            ],
            'StaffModel' => [
                'getStaffDataById' => [],
            ],
        ]);

        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
        $this->assertSame('No Data Found', $decoded['message']);
    }

    public function testGetStaffMonthlyByIdReturnsJwtAndDatabaseFailures(): void
    {
        [$decoded] = $this->invokeAttendenceReport('getStaffMonthlyById', [
            'jwtExceptionMessage' => 'staff token invalid',
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('staff token invalid', $decoded['message']);

        [$decoded] = $this->invokeAttendenceReport('getStaffMonthlyById', [
            'StaffModel_throws' => ['getStaffDataById' => 'staff monthly query failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('staff monthly query failed', $decoded['message']);
    }

    public function testGetStudentFullMonthReportReturnsRequiredFieldFailure(): void
    {
        [$decoded] = $this->invokeAttendenceReport('getStudentfullmonthReport', [
            'get' => [
                'month' => '',
                'year' => '',
                'student_id' => '',
                'session_id' => '',
            ],
        ]);

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('Please enter all required field', $decoded['msg']);
    }

    public function testGetStudentFullMonthReportReturnsStudentAndSettingFailures(): void
    {
        [$decoded] = $this->invokeAttendenceReport('getStudentfullmonthReport', [
            'StudentModel' => [
                'getstudentDetails' => [],
            ],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('no data found', $decoded['msg']);

        [$decoded] = $this->invokeAttendenceReport('getStudentfullmonthReport', [
            'StudentModel' => [
                'getInoutsetting' => [],
            ],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('Please try again later', $decoded['msg']);
    }

    public function testGetStudentFullMonthReportReturnsJwtFailure(): void
    {
        [$decoded] = $this->invokeAttendenceReport('getStudentfullmonthReport', [
            'jwtExceptionMessage' => 'full month unauthorized',
        ]);

        $this->assertFalse($decoded['status']);
        $this->assertSame('full month unauthorized', $decoded['message']);
    }

    public function testGetStudentFullMonthReportBuildsMixedAttendanceMatrix(): void
    {
        [$year, $month] = ['2099', '02'];
        $dates = $this->monthDates($year, $month);
        $sundayDate = $this->firstDateByDay($dates, 'Sunday');
        $weekdayDates = array_values(array_filter($dates, static fn(string $date): bool => date('l', strtotime($date)) !== 'Sunday'));
        [$lateDate, $halfDate, $goodDate, $holidayDate, $markedAbsentDate, $plainAbsentDate] = array_slice($weekdayDates, 0, 6);

        $GLOBALS['attendance_report_helper_callbacks']['student_attendance_monthly_value'] = static function (string $attendanceDate, $studentSessionId = null, $branchID = null) use ($sundayDate, $holidayDate, $markedAbsentDate, $plainAbsentDate): int {
            return in_array($attendanceDate, [$sundayDate, $holidayDate, $markedAbsentDate, $plainAbsentDate], true) ? 0 : 1;
        };
        $GLOBALS['attendance_report_helper_callbacks']['student_attendance_monthly_in_outData'] = static function (string $attendanceDate, $studentSessionId = null, $branchID = null): array {
            return [[
                'intime' => $attendanceDate . ' 09:05:00',
                'outtime' => $attendanceDate . ' 17:00:00',
            ]];
        };
        $GLOBALS['attendance_report_helper_callbacks']['get_timeDiffrence'] = static function () {
            static $call = 0;
            $call++;

            return match ($call) {
                1 => ['badge' => '00:15', 'Totallate' => 15],
                2 => ['badge' => '00:45', 'Totallate' => 45],
                default => ['badge' => 'Good', 'Totallate' => 0],
            };
        };
        $GLOBALS['attendance_report_helper_callbacks']['time_difference'] = static fn() => 30;
        $GLOBALS['attendance_report_helper_callbacks']['no_late_halfdays'] = static function (int $lateMinutes): string {
            return match (true) {
                $lateMinutes >= 45 => 'HALF',
                $lateMinutes >= 15 => 'LATE',
                default => 'PRESENT',
            };
        };
        $GLOBALS['attendance_report_helper_callbacks']['late_halfdayAttendance'] = static function (int $lateMinutes): string {
            return match (true) {
                $lateMinutes >= 45 => 'HALF',
                $lateMinutes >= 15 => 'LATE',
                default => '',
            };
        };

        [$decoded] = $this->invokeAttendenceReport('getStudentfullmonthReport', [
            'jwtData' => ['role' => 'employee', 'ID' => 44, 'branchID' => 5, 'active_session' => 2025],
            'get' => [
                'month' => (int) $month,
                'year' => (int) $year,
                'student_id' => 301,
                'session_id' => 2025,
            ],
            'StudentModel' => [
                'getstudentDetails' => [[
                    'student_session_id' => 901,
                    'studentId' => 301,
                    'admission_date' => '2100-01-01',
                    'full_name' => 'Student A',
                ]],
            ],
            'StaffModel_callbacks' => [
                'holiday_date_check' => static function ($branchID, string $attendanceDate, $sessionId = null) use ($holidayDate) {
                    return $attendanceDate === $holidayDate ? [['holiday_title' => 'Festival Day']] : false;
                },
            ],
            'AttendaceModel_callbacks' => [
                'getstudentAbsentDate' => static function ($branchID, $studentSessionId, string $attendanceDate) use ($markedAbsentDate) {
                    return $attendanceDate === $markedAbsentDate;
                },
            ],
        ]);

        $reportByDate = $this->indexReportByDate($decoded['data']['report']);

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('February', $decoded['data']['month']);
        $this->assertSame('2099', $decoded['data']['year']);
        $this->assertSame(1, $decoded['data']['total_late_day']);
        $this->assertSame(1, $decoded['data']['total_half_day']);
        $this->assertGreaterThan(0, $decoded['data']['total_present']);
        $this->assertArrayHasKey($lateDate, $reportByDate);
        $this->assertSame('LATE', $reportByDate[$lateDate]['status']);
        $this->assertSame('HALF', $reportByDate[$halfDate]['status']);
        $this->assertSame('PRESENT', $reportByDate[$goodDate]['status']);
        $this->assertSame('Holiday', $reportByDate[$holidayDate]['status']);
        $this->assertSame('Festival Day', $reportByDate[$holidayDate]['holiday_name']);
        $this->assertSame('', $reportByDate[$sundayDate]['status']);
        $this->assertSame('', $reportByDate[$markedAbsentDate]['status']);
        $this->assertSame('', $reportByDate[$plainAbsentDate]['status']);
    }

    public function testGetStudentFullMonthReportSkipsPastAbsenceDates(): void
    {
        $year = (string) ((int) date('Y') - 1);
        $month = '02';
        $dates = $this->monthDates($year, $month);
        $weekdayDates = array_values(array_filter($dates, static fn(string $date): bool => date('l', strtotime($date)) !== 'Sunday'));
        [$markedAbsentDate, $plainAbsentDate] = array_slice($weekdayDates, 0, 2);

        $GLOBALS['attendance_report_helper_callbacks']['student_attendance_monthly_value'] = static function (string $attendanceDate, $studentSessionId = null, $branchID = null) use ($markedAbsentDate, $plainAbsentDate): int {
            return in_array($attendanceDate, [$markedAbsentDate, $plainAbsentDate], true) ? 0 : 1;
        };
        $GLOBALS['attendance_report_helper_callbacks']['student_attendance_monthly_in_outData'] = static function (string $attendanceDate, $studentSessionId = null, $branchID = null): array {
            return [[
                'intime' => $attendanceDate . ' 09:00:00',
                'outtime' => $attendanceDate . ' 17:00:00',
            ]];
        };

        [$decoded] = $this->invokeAttendenceReport('getStudentfullmonthReport', [
            'get' => [
                'month' => (int) $month,
                'year' => (int) $year,
                'student_id' => 301,
                'session_id' => 2025,
            ],
            'StudentModel' => [
                'getstudentDetails' => [[
                    'student_session_id' => 901,
                    'studentId' => 301,
                    'admission_date' => '2010-01-01',
                ]],
            ],
            'AttendaceModel_callbacks' => [
                'getstudentAbsentDate' => static function ($branchID, $studentSessionId, string $attendanceDate) use ($markedAbsentDate) {
                    return $attendanceDate === $markedAbsentDate;
                },
            ],
        ]);

        $reportByDate = $this->indexReportByDate($decoded['data']['report']);

        $this->assertSame('Success', $decoded['Status']);
        $this->assertArrayNotHasKey($markedAbsentDate, $reportByDate);
        $this->assertArrayNotHasKey($plainAbsentDate, $reportByDate);
    }

    public function testGetStudentFullMonthReportSkipsFutureDatesBeforeAdmission(): void
    {
        [$year, $month] = ['2099', '03'];
        $dates = $this->monthDates($year, $month);
        $weekdayDates = array_values(array_filter($dates, static fn(string $date): bool => date('l', strtotime($date)) !== 'Sunday'));
        [$markedAbsentDate, $plainAbsentDate] = array_slice($weekdayDates, 0, 2);

        $GLOBALS['attendance_report_helper_callbacks']['student_attendance_monthly_value'] = static function (string $attendanceDate, $studentSessionId = null, $branchID = null) use ($markedAbsentDate, $plainAbsentDate): int {
            return in_array($attendanceDate, [$markedAbsentDate, $plainAbsentDate], true) ? 0 : 1;
        };
        $GLOBALS['attendance_report_helper_callbacks']['student_attendance_monthly_in_outData'] = static function (string $attendanceDate, $studentSessionId = null, $branchID = null): array {
            return [[
                'intime' => $attendanceDate . ' 09:00:00',
                'outtime' => $attendanceDate . ' 17:00:00',
            ]];
        };

        [$decoded] = $this->invokeAttendenceReport('getStudentfullmonthReport', [
            'get' => [
                'month' => (int) $month,
                'year' => (int) $year,
                'student_id' => 301,
                'session_id' => 2025,
            ],
            'StudentModel' => [
                'getstudentDetails' => [[
                    'student_session_id' => 901,
                    'studentId' => 301,
                    'admission_date' => '2000-01-01',
                ]],
            ],
            'AttendaceModel_callbacks' => [
                'getstudentAbsentDate' => static function ($branchID, $studentSessionId, string $attendanceDate) use ($markedAbsentDate) {
                    return $attendanceDate === $markedAbsentDate;
                },
            ],
        ]);

        $reportByDate = $this->indexReportByDate($decoded['data']['report']);

        $this->assertSame('Success', $decoded['Status']);
        $this->assertArrayNotHasKey($markedAbsentDate, $reportByDate);
        $this->assertArrayNotHasKey($plainAbsentDate, $reportByDate);
    }

    public function testStaffAttendanceListReturnsRecordsAndEmptyDataset(): void
    {
        [$decoded] = $this->invokeAttendenceReport('staffAttendanceList', [
            'jwtData' => ['role' => 'employee', 'ID' => 33, 'branchID' => 5, 'active_session' => 2025],
        ]);
        $this->assertCount(2, $decoded);
        $this->assertSame('Staff A', $decoded[0]['full_name']);

        [$decoded] = $this->invokeAttendenceReport('staffAttendanceList', [
            'get' => [
                'role' => 999,
            ],
            'StaffModel' => [
                'staffListBYRoleId' => [],
            ],
        ]);
        $this->assertSame([], $decoded);
    }

    public function testStaffAttendanceListReturnsJwtAndDatabaseFailures(): void
    {
        [$decoded] = $this->invokeAttendenceReport('staffAttendanceList', [
            'jwtExceptionMessage' => 'role unauthorized',
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('role unauthorized', $decoded['message']);

        [$decoded] = $this->invokeAttendenceReport('staffAttendanceList', [
            'StaffModel_throws' => ['staffListBYRoleId' => 'staff list failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('staff list failed', $decoded['message']);
    }

    public function testStaffMonthlyAttendenceReportNewReturnsNoDataForEmptyPagination(): void
    {
        [$decoded] = $this->invokeAttendenceReport('staffmonthlyAttendenceReport_new', [
            'CommonModel' => [
                'getTotalRowsWithconduction' => 0,
            ],
        ]);

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
        $this->assertSame([], $decoded['data']);
    }

    public function testStaffMonthlyAttendenceReportNewBuildsMonthlyAttendanceGrid(): void
    {
        [$year, $month] = ['2099', '02'];
        $dates = $this->monthDates($year, $month);
        $weekdayDates = array_values(array_filter($dates, static fn(string $date): bool => date('l', strtotime($date)) !== 'Sunday'));
        $presentDate = $weekdayDates[0];
        $leaveDate = $weekdayDates[1];
        $weekOffDate = $this->firstDateByDay($dates, 'Sunday');
        $holidayDate = $weekdayDates[2];

        $GLOBALS['attendance_report_helper_callbacks']['weekdaysoff'] = static function (string $attendanceDate, $branchID = null) use ($weekOffDate): bool {
            return $attendanceDate === $weekOffDate;
        };

        [$decoded] = $this->invokeAttendenceReport('staffmonthlyAttendenceReport_new', [
            'jwtData' => ['role' => 'employee', 'ID' => 77, 'branchID' => 5, 'active_session' => 2025],
            'get' => [
                'role' => 3,
                'year' => (int) $year,
                'month' => (int) $month,
                'page' => 1,
                'per_page' => 1,
                'session_id' => 2025,
            ],
            'StaffModel' => [
                'staffListBYRoleIdwithpagignation' => [
                    ['staff_id' => 11, 'full_name' => 'Staff A'],
                ],
            ],
            'AttendaceModel_callbacks' => [
                'staffAttendanceMultipleShift' => static function ($branchID, string $attendanceDate, int $staffId) use ($presentDate): array|false {
                    return $attendanceDate === $presentDate ? [['attendance_type' => 'P']] : false;
                },
                'checkEmployeeLeave' => static function ($branchID, string $attendanceDate, int $staffId) use ($leaveDate): bool {
                    return $attendanceDate === $leaveDate;
                },
            ],
            'StaffModel_callbacks' => [
                'holiday_date_check' => static function ($branchID, string $attendanceDate, $sessionId = null) use ($holidayDate) {
                    return $attendanceDate === $holidayDate ? [['holiday_title' => 'Founders Day']] : false;
                },
            ],
        ]);

        $attendanceTypes = $this->flattenStaffMonthlyTypes($decoded[0]['monthly_data']);

        $this->assertSame('Staff A', $decoded[0]['full_name']);
        $this->assertContains('P', $attendanceTypes);
        $this->assertContains('L', $attendanceTypes);
        $this->assertContains('W', $attendanceTypes);
        $this->assertContains('H', $attendanceTypes);
        $this->assertContains('A', $attendanceTypes);
    }

    public function testStaffMonthlyAttendenceReportNewReturnsJwtAndDatabaseFailures(): void
    {
        [$decoded] = $this->invokeAttendenceReport('staffmonthlyAttendenceReport_new', [
            'jwtExceptionMessage' => 'staff monthly unauthorized',
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('staff monthly unauthorized', $decoded['message']);

        [$decoded] = $this->invokeAttendenceReport('staffmonthlyAttendenceReport_new', [
            'CommonModel_throws' => ['getTotalRowsWithconduction' => 'staff monthly query failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('staff monthly query failed', $decoded['message']);
    }

    private function invokeAttendenceReport(string $method, array $overrides = []): array
    {
        $options = $this->mergeOptions($this->baseOptions(), $overrides);
        [$output, $thrown] = $this->invokeController(
            $this->makeAttendanceReportController(AttendenceReport::class, $options),
            $method
        );

        return [$this->assertJsonResponse($output, $thrown, $method), $output, $thrown];
    }

    private function baseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer attendance-token'],
            'jwtData' => ['role' => 'school', 'ID' => 5, 'branchID' => 5, 'active_session' => 2025],
            'get' => [
                'class_id' => 10,
                'section_id' => 20,
                'session' => 2025,
                'session_id' => 2025,
                'year' => 2099,
                'month' => 2,
                'id' => 301,
                'student_id' => 301,
                'role' => 3,
                'page' => 1,
                'per_page' => 2,
            ],
            'AttendaceModel' => [
                'getStudentByClassSection' => [
                    ['student_id' => 301, 'full_name' => 'Student A', 'roll_no' => '7'],
                ],
                'getmonthlyHoliday' => [
                    ['holiday_title' => 'Annual Day'],
                ],
                'searchAttendanceByMonthOptimized' => [],
                'get' => [
                    ['id' => 1, 'attendance_type' => 'P'],
                ],
                'studentData' => [[
                    'student_session_id' => 901,
                    'studentId' => 301,
                    'full_name' => 'Student A',
                ]],
                'fetch_by_id' => ['id' => 10, 'name' => 'Class A'],
                'fetch_all_table' => [
                    ['id' => 1],
                    ['id' => 2],
                ],
                'allStudentData' => [
                    ['studentId' => 301, 'roll_no' => '7', 'full_name' => 'Student A'],
                ],
                'totalAttendenceByMonth' => [
                    ['month' => 'January', 'present' => 20],
                ],
                'totalholidayofMonths' => [
                    ['month' => 'January', 'holiday' => 1],
                ],
                'totalPresentDataofstudent' => ['present' => 20, 'absent' => 1],
                'getSunday' => ['2099-02-01'],
            ],
            'AttendaceModel_callbacks' => [
                'getTotalPresentAbsentforMonthlyreport' => static function ($startDate, $endDate, $branchID, $studentSessionId, $type) {
                    return match ($type) {
                        1 => 11,
                        4 => 2,
                        3 => 1,
                        default => 0,
                    };
                },
                'searchAttendanceByMonth' => static fn(...$args) => false,
                'getTotalPresentAbsent' => static function ($month, $year, $branchID, $studentSessionId, $type) {
                    return match ($type) {
                        1 => 19,
                        4 => 4,
                        3 => 1,
                        default => 0,
                    };
                },
                'fetchHoliday' => static fn(...$args) => [['totaldays' => 1]],
                'totalPresentData' => static fn(...$args) => 12,
                'totalAbsentData' => static fn(...$args) => 3,
                'searchStaffByMonth' => static fn(...$args) => false,
                'getTotalStaffPresentAbsent' => static function ($month, $year, $branchID, $staffId, $type) {
                    return match ($type) {
                        1 => 20,
                        4 => 3,
                        3 => 2,
                        default => 0,
                    };
                },
                'getstudentAbsentDate' => static fn(...$args) => false,
                'staffAttendanceMultipleShift' => static fn(...$args) => false,
                'checkEmployeeLeave' => static fn(...$args) => false,
            ],
            'StudentModel' => [
                'getstudentDetails' => [[
                    'student_session_id' => 901,
                    'studentId' => 301,
                    'admission_date' => '2100-01-01',
                    'full_name' => 'Student A',
                ]],
                'getInoutsetting' => [[
                    'in_from' => '09:00:00',
                    'in_to' => '09:30:00',
                ]],
            ],
            'CommonModel' => [
                'showalldata' => [[
                    'start_date' => '2099-01-01',
                    'end_date' => '2099-12-31',
                ]],
                'getTotalRowsWithconduction' => 1,
            ],
            'StaffModel' => [
                'getStaffDataById' => [[
                    'full_name' => 'Staff A',
                    'employee_id' => 'EMP-1',
                ]],
                'staffListBYRoleId' => [
                    ['staff_id' => 11, 'full_name' => 'Staff A'],
                    ['staff_id' => 12, 'full_name' => 'Staff B'],
                ],
                'staffListBYRoleIdwithpagignation' => [
                    ['staff_id' => 11, 'full_name' => 'Staff A'],
                    ['staff_id' => 12, 'full_name' => 'Staff B'],
                ],
                'holiday_date_check' => false,
            ],
        ];
    }

    /**
     * @return list<string>
     */
    private function monthDates(string $year, string $month): array
    {
        $base = sprintf('%s-%02d-01', $year, (int) $month);
        $days = (int) date('t', strtotime($base));
        $dates = [];

        for ($day = 1; $day <= $days; $day++) {
            $dates[] = sprintf('%s-%02d-%02d', $year, (int) $month, $day);
        }

        return $dates;
    }

    private function firstDateByDay(array $dates, string $dayName): string
    {
        foreach ($dates as $date) {
            if (date('l', strtotime($date)) === $dayName) {
                return $date;
            }
        }

        $this->fail('Expected to find ' . $dayName . ' in provided dates');
    }

    private function mergeOptions(array $base, array $overrides): array
    {
        foreach ($overrides as $key => $value) {
            if (
                is_array($value)
                && array_key_exists($key, $base)
                && is_array($base[$key])
                && $this->isAssociativeArray($value)
                && $this->isAssociativeArray($base[$key])
            ) {
                $base[$key] = $this->mergeOptions($base[$key], $value);
                continue;
            }

            $base[$key] = $value;
        }

        return $base;
    }

    private function isAssociativeArray(array $value): bool
    {
        if ($value === []) {
            return false;
        }

        return array_keys($value) !== range(0, count($value) - 1);
    }

    private function indexReportByDate(array $report): array
    {
        $indexed = [];
        foreach ($report as $row) {
            $indexed[$row['date']] = $row;
        }

        return $indexed;
    }

    private function flattenStaffMonthlyTypes(array $monthlyData): array
    {
        $types = [];
        foreach ($monthlyData as $dayEntries) {
            foreach ($dayEntries as $entry) {
                if (!isset($entry['data'][0]['attendance_type'])) {
                    continue;
                }
                $types[] = $entry['data'][0]['attendance_type'];
            }
        }

        return $types;
    }
}
