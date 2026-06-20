<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/Unit/Controllers/api/accounts/AccountsControllerTestBase.php';

if (!function_exists('withpagination')) {
    function withpagination($table, $condition, $page, $perPage)
    {
        $callback = $GLOBALS['report_module_helper_callbacks']['withpagination'] ?? null;
        if (is_callable($callback)) {
            return $callback($table, $condition, $page, $perPage);
        }

        return $GLOBALS['report_module_helper_results']['withpagination'] ?? [];
    }
}

if (!class_exists('Feeshelper', false)) {
    class Feeshelper
    {
        private function resolve(string $method, array $arguments)
        {
            $callback = $GLOBALS['report_module_helper_callbacks'][$method] ?? null;
            if (is_callable($callback)) {
                return $callback(...$arguments);
            }

            return $GLOBALS['report_module_helper_results'][$method] ?? [];
        }

        public function calculateLibaryFine($fine_amount, $return_date)
        {
            return $this->resolve(__FUNCTION__, func_get_args());
        }

        public function getStudentStudentPaidUpcomingFeesFeesReport($studentId, $classId, $branchID, $sessionStart, $sessionEnd, $sessionId)
        {
            return $this->resolve(__FUNCTION__, func_get_args());
        }

        public function getTransportFeesDue($studentId, $classId, $branchID, $sessionStart, $sessionEnd, $sessionId, $offset)
        {
            return $this->resolve(__FUNCTION__, func_get_args());
        }

        public function getstudentLedgerUpcomingReport($studentId, $classId, $branchID, $searchDate, $sessionEnd, $sessionId)
        {
            return $this->resolve(__FUNCTION__, func_get_args());
        }

        public function getTransportFeesstudentLedger($studentId, $classId, $branchID, $searchDate, $sessionEnd, $sessionId, $offset)
        {
            return $this->resolve(__FUNCTION__, func_get_args());
        }

        public function checkfine($fineType, $nextDueDate, $branchID)
        {
            return $this->resolve(__FUNCTION__, func_get_args());
        }
    }
}

final class ReportModuleFakeJwt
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

        return $this->options['jwtData'] ?? ['role' => 'school', 'ID' => 1, 'branchID' => 1, 'active_session' => 2026];
    }
}

final class ReportModuleFakeModel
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

final class ReportModuleMockFactory
{
    public static function register(array $options, AccountsFakeFormValidation $formValidation, AccountsFakeUpload $upload): void
    {
        $GLOBALS['ci_test_model_factory'] = function (string $name) use ($options) {
            return new ReportModuleFakeModel($options, $name);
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
