<?php
declare(strict_types=1);

require_once __DIR__ . '/accounts/AccountsControllerTestBase.php';

if (!function_exists('weekDayOff')) {
    function weekDayOff($branchID, $start, $realEnd)
    {
        $callback = $GLOBALS['attendance_report_helper_callbacks']['weekDayOff'] ?? null;
        if (is_callable($callback)) {
            return $callback($branchID, $start, $realEnd);
        }

        return $GLOBALS['attendance_report_helper_results']['weekDayOff'] ?? [];
    }
}

if (!function_exists('student_attendance_monthly_value')) {
    function student_attendance_monthly_value($attendance_date, $student_session_ID, $branchID)
    {
        $callback = $GLOBALS['attendance_report_helper_callbacks']['student_attendance_monthly_value'] ?? null;
        if (is_callable($callback)) {
            return $callback($attendance_date, $student_session_ID, $branchID);
        }

        return $GLOBALS['attendance_report_helper_results']['student_attendance_monthly_value'] ?? 0;
    }
}

if (!function_exists('student_attendance_monthly_in_outData')) {
    function student_attendance_monthly_in_outData($attendance_date, $student_session_ID, $branchID)
    {
        $callback = $GLOBALS['attendance_report_helper_callbacks']['student_attendance_monthly_in_outData'] ?? null;
        if (is_callable($callback)) {
            return $callback($attendance_date, $student_session_ID, $branchID);
        }

        return $GLOBALS['attendance_report_helper_results']['student_attendance_monthly_in_outData'] ?? [];
    }
}

if (!function_exists('change_time_format')) {
    function change_time_format($time)
    {
        $callback = $GLOBALS['attendance_report_helper_callbacks']['change_time_format'] ?? null;
        if (is_callable($callback)) {
            return $callback($time);
        }

        return (string) ($time ?? '');
    }
}

if (!function_exists('get_timeDiffrence')) {
    function get_timeDiffrence($start_date_time, $end_Date_time, $interval_time)
    {
        $callback = $GLOBALS['attendance_report_helper_callbacks']['get_timeDiffrence'] ?? null;
        if (is_callable($callback)) {
            return (array) $callback($start_date_time, $end_Date_time, $interval_time);
        }

        return $GLOBALS['attendance_report_helper_results']['get_timeDiffrence'] ?? ['badge' => 'Good', 'Totallate' => 0];
    }
}

if (!function_exists('time_difference')) {
    function time_difference($startime, $endtime)
    {
        $callback = $GLOBALS['attendance_report_helper_callbacks']['time_difference'] ?? null;
        if (is_callable($callback)) {
            return $callback($startime, $endtime);
        }

        return $GLOBALS['attendance_report_helper_results']['time_difference'] ?? 0;
    }
}

if (!function_exists('no_late_halfdays')) {
    function no_late_halfdays($checkinlate_time_mins, $intimeineterval)
    {
        $callback = $GLOBALS['attendance_report_helper_callbacks']['no_late_halfdays'] ?? null;
        if (is_callable($callback)) {
            return $callback($checkinlate_time_mins, $intimeineterval);
        }

        return $GLOBALS['attendance_report_helper_results']['no_late_halfdays'] ?? 'PRESENT';
    }
}

if (!function_exists('late_halfdayAttendance')) {
    function late_halfdayAttendance($checkinlate_time_mins, $intimeineterval)
    {
        $callback = $GLOBALS['attendance_report_helper_callbacks']['late_halfdayAttendance'] ?? null;
        if (is_callable($callback)) {
            return $callback($checkinlate_time_mins, $intimeineterval);
        }

        return $GLOBALS['attendance_report_helper_results']['late_halfdayAttendance'] ?? '';
    }
}

if (!function_exists('weekdaysoff')) {
    function weekdaysoff($attendance_date, $branchID)
    {
        $callback = $GLOBALS['attendance_report_helper_callbacks']['weekdaysoff'] ?? null;
        if (is_callable($callback)) {
            return $callback($attendance_date, $branchID);
        }

        return $GLOBALS['attendance_report_helper_results']['weekdaysoff'] ?? false;
    }
}

final class AttendanceReportFakeJwt
{
    public function __construct(private array $options)
    {
    }

    public function DecodeToken($token)
    {
        if (!empty($this->options['jwtExceptionMessage'])) {
            throw new Exception((string) $this->options['jwtExceptionMessage']);
        }

        $callback = $this->options['jwtDecodeCallback'] ?? null;
        if (is_callable($callback)) {
            return $callback($token);
        }

        return $this->options['jwtData'] ?? ['role' => 'school', 'ID' => 1, 'branchID' => 1, 'active_session' => 1];
    }
}

final class AttendanceReportFakeModel
{
    public array $calls = [];

    public function __construct(private array $options, private string $name)
    {
    }

    public function __call(string $method, array $arguments)
    {
        $this->calls[] = [$method, $arguments];

        $throwMap = $this->options[$this->name . '_throws'] ?? [];
        if (!empty($throwMap[$method])) {
            throw new Exception((string) $throwMap[$method]);
        }

        $callbacks = $this->options[$this->name . '_callbacks'] ?? [];
        if (isset($callbacks[$method]) && is_callable($callbacks[$method])) {
            return $callbacks[$method](...$arguments);
        }

        $sequenceKey = $this->name . '_sequence_' . $method;
        if (isset($this->options[$sequenceKey]) && is_array($this->options[$sequenceKey]) && $this->options[$sequenceKey] !== []) {
            return array_shift($this->options[$sequenceKey]);
        }

        $returnMap = $this->options[$this->name] ?? [];
        if (array_key_exists($method, $returnMap)) {
            return $returnMap[$method];
        }

        return $this->options['default_return'] ?? [];
    }
}

final class AttendanceReportMockFactory
{
    public static function register(array $options, AccountsFakeFormValidation $formValidation, AccountsFakeUpload $upload): void
    {
        $GLOBALS['ci_test_model_factory'] = function (string $name) use ($options) {
            return new AttendanceReportFakeModel($options, $name);
        };

        $GLOBALS['ci_test_library_factory'] = function (string $name) use ($options, $formValidation, $upload) {
            $lower = strtolower($name);

            return match ($lower) {
                'form_validation' => $formValidation,
                'upload' => $upload,
                default => new AccountsFakeService($options, $lower),
            };
        };

        $GLOBALS['ci_test_database_factory'] = function () use ($options) {
            return new AccountsFakeDb($options);
        };
    }
}
