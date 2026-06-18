<?php
declare(strict_types=1);

require_once __DIR__ . '/../accounts/AccountsControllerTestBase.php';

if (!function_exists('weekdaysoff')) {
    function weekdaysoff(string $date, int $branchID)
    {
        $callback = $GLOBALS['staff_helper_callbacks']['weekdaysoff'] ?? null;
        return is_callable($callback) ? $callback($date, $branchID) : ($GLOBALS['staff_helper_results']['weekdaysoff'] ?? false);
    }
}

if (!function_exists('checkHolidays')) {
    function checkHolidays(int $branchID, string $attendanceDate)
    {
        $callback = $GLOBALS['staff_helper_callbacks']['checkHolidays'] ?? null;
        return is_callable($callback) ? $callback($branchID, $attendanceDate) : ($GLOBALS['staff_helper_results']['checkHolidays'] ?? false);
    }
}

if (!function_exists('checkEmployeeLeave')) {
    function checkEmployeeLeave(int $branchID, string $attendanceDate, int $staffID)
    {
        $callback = $GLOBALS['staff_helper_callbacks']['checkEmployeeLeave'] ?? null;
        return is_callable($callback) ? $callback($branchID, $attendanceDate, $staffID) : ($GLOBALS['staff_helper_results']['checkEmployeeLeave'] ?? false);
    }
}

if (!function_exists('get_timeHour')) {
    function get_timeHour(?string $time): string
    {
        $callback = $GLOBALS['staff_helper_callbacks']['get_timeHour'] ?? null;
        if (is_callable($callback)) {
            return (string) $callback($time);
        }

        if ($time === null || $time === '') {
            return '';
        }

        $timestamp = strtotime($time);
        return $timestamp === false ? (string) $time : date('H:i', $timestamp);
    }
}

if (!function_exists('change_time_format')) {
    function change_time_format(?string $time): string
    {
        $callback = $GLOBALS['staff_helper_callbacks']['change_time_format'] ?? null;
        if (is_callable($callback)) {
            return (string) $callback($time);
        }

        return (string) ($time ?? '');
    }
}

if (!function_exists('get_timeDiffrence')) {
    function get_timeDiffrence(string $actual, string $expected, int $mode): array
    {
        $callback = $GLOBALS['staff_helper_callbacks']['get_timeDiffrence'] ?? null;
        if (is_callable($callback)) {
            return (array) $callback($actual, $expected, $mode);
        }

        return $GLOBALS['staff_helper_results']['get_timeDiffrence'] ?? ['badge' => 'Good'];
    }
}

final class StaffAppFakeJwt
{
    public function __construct(private array $options) {}

    public function DecodeToken($token)
    {
        if (!empty($this->options['jwtExceptionMessage'])) {
            throw new Exception((string) $this->options['jwtExceptionMessage']);
        }

        return $this->options['jwtData'] ?? ['role' => 'school', 'ID' => 1, 'branchID' => 1, 'active_session' => 1];
    }

    public function GenerateToken(array $payload): string
    {
        if (!empty($this->options['jwtGenerateExceptionMessage'])) {
            throw new Exception((string) $this->options['jwtGenerateExceptionMessage']);
        }

        $callback = $this->options['jwtGenerateCallback'] ?? null;
        if (is_callable($callback)) {
            return (string) $callback($payload);
        }

        $GLOBALS['staff_generated_tokens'][] = $payload;

        return (string) ($this->options['generatedToken'] ?? 'staff-generated-token');
    }
}

final class StaffAppFakeModel
{
    public array $calls = [];

    public function __construct(private array $options, private string $name) {}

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

final class StaffMockFactory
{
    public static function register(array $options, AccountsFakeFormValidation $formValidation, AccountsFakeUpload $upload): void
    {
        $GLOBALS['ci_test_model_factory'] = function (string $name) use ($options) {
            return new StaffAppFakeModel($options, $name);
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
