<?php
declare(strict_types=1);

require_once __DIR__ . '/accounts/AccountsControllerTestBase.php';
require_once APPPATH . 'libraries/CreatorJwt.php';

final class TimetableFakeJwt extends CreatorJwt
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

final class TimetableFakeSession
{
    public function __construct(private array $options)
    {
    }

    public function userdata(?string $key = null)
    {
        $data = $this->options['session_userdata'] ?? [];
        if ($key === null) {
            return $data;
        }

        return $data[$key] ?? null;
    }
}

final class TimetableFakeService
{
    public array $calls = [];

    public function __construct(private array $options, private ?object $owner = null)
    {
    }

    public function save(array $payload): array
    {
        return $this->handle(__FUNCTION__, [$payload]);
    }

    public function getClassTimetable(int $classId, int $sectionId): array
    {
        return $this->handle(__FUNCTION__, [$classId, $sectionId]);
    }

    public function getTeacherTimetable(int $teacherId): array
    {
        return $this->handle(__FUNCTION__, [$teacherId]);
    }

    public function deleteTimetable(int $classId, int $sectionId): array
    {
        return $this->handle(__FUNCTION__, [$classId, $sectionId]);
    }

    private function handle(string $method, array $arguments): array
    {
        if (
            is_object($this->owner)
            && method_exists($this->owner, 'hasResponded')
            && $this->owner->hasResponded()
        ) {
            return [];
        }

        $this->calls[] = [$method, $arguments];

        $throwMap = $this->options['timetableservice_throws'] ?? [];
        if (array_key_exists($method, $throwMap)) {
            $throwable = $throwMap[$method];
            if ($throwable instanceof Throwable) {
                throw $throwable;
            }

            throw new Exception((string) $throwable);
        }

        $callbacks = $this->options['timetableservice_callbacks'] ?? [];
        if (isset($callbacks[$method]) && is_callable($callbacks[$method])) {
            return (array) $callbacks[$method](...$arguments);
        }

        $sequenceKey = 'timetableservice_sequence_' . $method;
        if (isset($this->options[$sequenceKey]) && is_array($this->options[$sequenceKey]) && $this->options[$sequenceKey] !== []) {
            $value = array_shift($this->options[$sequenceKey]);
            return (array) $value;
        }

        $returnMap = $this->options['timetableservice_returns'] ?? [];
        if (array_key_exists($method, $returnMap)) {
            return (array) $returnMap[$method];
        }

        return [];
    }
}

final class TimetableMockFactory
{
    public static function register(array $options, AccountsFakeFormValidation $formValidation, TimetableFakeSession $session): void
    {
        $GLOBALS['ci_test_model_factory'] = function (string $name) use ($options) {
            return new AccountsFakeModel($options, $name);
        };

        $GLOBALS['ci_test_library_factory'] = function (string $name, array $params = [], ?object $owner = null) use ($options, $formValidation, $session) {
            $lower = strtolower($name);

            return match ($lower) {
                'form_validation' => $formValidation,
                'session' => $session,
                'timetableservice' => $GLOBALS['ci_test_timetable_service'] = new TimetableFakeService($options, $owner),
                default => new AccountsFakeService($options, $lower),
            };
        };

        $GLOBALS['ci_test_database_factory'] = function () use ($options) {
            return new AccountsFakeDb($options);
        };
    }
}
