<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/accounts/AccountsControllerTestBase.php';

if (!defined('ASSESMENT_ADD_SUCCESSFULL')) {
    define('ASSESMENT_ADD_SUCCESSFULL', 'ASSESMENT ADDED SUCCESSFULLY');
}

if (!function_exists('calculateTotalsForSubjectType')) {
    function calculateTotalsForSubjectType($branchID, $examID, $studentID, $subjectType)
    {
        $callback = $GLOBALS['exam_helper_callbacks']['calculateTotalsForSubjectType'] ?? null;
        if (is_callable($callback)) {
            return $callback($branchID, $examID, $studentID, $subjectType);
        }

        $result = $GLOBALS['exam_helper_results']['calculateTotalsForSubjectType'] ?? [];
        if (isset($result[$subjectType])) {
            return $result[$subjectType];
        }

        return ['theory' => 0, 'assessment' => 0, 'total' => 0];
    }
}

if (!function_exists('coscholastic_category')) {
    function coscholastic_category($branchID, $classId, $studentID, $examID)
    {
        $callback = $GLOBALS['exam_helper_callbacks']['coscholastic_category'] ?? null;
        if (is_callable($callback)) {
            return $callback($branchID, $classId, $studentID, $examID);
        }

        return $GLOBALS['exam_helper_results']['coscholastic_category'] ?? [];
    }
}

if (!function_exists('calculateGrade')) {
    function calculateGrade($branchID, $totalMarks)
    {
        $callback = $GLOBALS['exam_helper_callbacks']['calculateGrade'] ?? null;
        if (is_callable($callback)) {
            return $callback($branchID, $totalMarks);
        }

        $gradeMap = $GLOBALS['exam_helper_results']['calculateGrade'] ?? null;
        if (is_array($gradeMap)) {
            foreach ($gradeMap as $range) {
                if ($totalMarks >= $range['from'] && $totalMarks <= $range['to']) {
                    return $range['grade'];
                }
            }
        }

        return $GLOBALS['exam_helper_results']['default_grade'] ?? 'A';
    }
}

final class ExamFakeJwt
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

final class ExamFakeModel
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

final class ExamMockFactory
{
    public static function register(array $options, AccountsFakeFormValidation $formValidation, AccountsFakeUpload $upload): void
    {
        $GLOBALS['ci_test_model_factory'] = function (string $name) use ($options) {
            return new ExamFakeModel($options, $name);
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
