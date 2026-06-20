<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/Unit/Controllers/api/accounts/AccountsControllerTestBase.php';

if (!function_exists('weekdaysoff')) {
    function weekdaysoff(string $date, int $branchID)
    {
        $callback = $GLOBALS['student_attendance_helper_callbacks']['weekdaysoff'] ?? null;
        if (is_callable($callback)) {
            return $callback($date, $branchID);
        }

        return $GLOBALS['student_attendance_helper_results']['weekdaysoff'] ?? false;
    }
}

if (!function_exists('pushnotification')) {
    function pushnotification(string $title, string $message, string $token, string $path, int $branchID)
    {
        $GLOBALS['student_attendance_push_calls'][] = compact('title', 'message', 'token', 'path', 'branchID');

        $callback = $GLOBALS['student_attendance_helper_callbacks']['pushnotification'] ?? null;
        if (is_callable($callback)) {
            return $callback($title, $message, $token, $path, $branchID);
        }

        return $GLOBALS['student_attendance_helper_results']['pushnotification'] ?? true;
    }
}

if (!function_exists('pushnotificationCommunicationNew')) {
    function pushnotificationCommunicationNew(string $title, string $message, string $token, string $path, int $branchID)
    {
        $GLOBALS['student_attendance_push_calls'][] = compact('title', 'message', 'token', 'path', 'branchID');

        $callback = $GLOBALS['student_attendance_helper_callbacks']['pushnotificationCommunicationNew'] ?? null;
        if (is_callable($callback)) {
            return $callback($title, $message, $token, $path, $branchID);
        }

        return $GLOBALS['student_attendance_helper_results']['pushnotificationCommunicationNew'] ?? true;
    }
}

final class StudentAttendanceFakeJwt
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

final class StudentAttendanceFakeModel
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

final class StudentAttendanceMockFactory
{
    public static function register(array $options, AccountsFakeFormValidation $formValidation, AccountsFakeUpload $upload): void
    {
        $GLOBALS['ci_test_model_factory'] = function (string $name) use ($options) {
            return new StudentAttendanceFakeModel($options, $name);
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
