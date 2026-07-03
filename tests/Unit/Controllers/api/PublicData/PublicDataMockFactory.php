<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/accounts/AccountsControllerTestBase.php';

if (!function_exists('getnew_Admission_Number')) {
    function getnew_Admission_Number($branchID)
    {
        $callback = $GLOBALS['public_data_helper_callbacks']['getnew_Admission_Number'] ?? null;
        if (is_callable($callback)) {
            return $callback($branchID);
        }

        return $GLOBALS['public_data_helper_results']['getnew_Admission_Number'] ?? null;
    }
}

if (!function_exists('getRandomPassword')) {
    function getRandomPassword($length = 10, $available_sets = 'luds', $add_dashes = false, $options = [])
    {
        $callback = $GLOBALS['public_data_helper_callbacks']['getRandomPassword'] ?? null;
        if (is_callable($callback)) {
            return $callback($length, $available_sets, $add_dashes, $options);
        }

        return $GLOBALS['public_data_helper_results']['getRandomPassword'] ?? 'RANDOMPASS1';
    }
}

if (!function_exists('pushnotificationCommunicationNew')) {
    function pushnotificationCommunicationNew($title, $message, $tokens, $type, $branchID)
    {
        $GLOBALS['public_data_push_calls'][] = compact('title', 'message', 'tokens', 'type', 'branchID');

        $callback = $GLOBALS['public_data_helper_callbacks']['pushnotificationCommunicationNew'] ?? null;
        if (is_callable($callback)) {
            return $callback($title, $message, $tokens, $type, $branchID);
        }

        return $GLOBALS['public_data_helper_results']['pushnotificationCommunicationNew'] ?? true;
    }
}

if (!function_exists('sendSms')) {
    function sendSms($message, $guardian_phone, $student_name, $dtNow)
    {
        $GLOBALS['public_data_sms_calls'][] = compact('message', 'guardian_phone', 'student_name', 'dtNow');

        $callback = $GLOBALS['public_data_helper_callbacks']['sendSms'] ?? null;
        if (is_callable($callback)) {
            return $callback($message, $guardian_phone, $student_name, $dtNow);
        }

        return $GLOBALS['public_data_helper_results']['sendSms'] ?? true;
    }
}

if (!function_exists('sendWhatsapp')) {
    function sendWhatsapp($branchID, $message, $guardian_phone)
    {
        $GLOBALS['public_data_whatsapp_helper_calls'][] = compact('branchID', 'message', 'guardian_phone');

        $callback = $GLOBALS['public_data_helper_callbacks']['sendWhatsapp'] ?? null;
        if (is_callable($callback)) {
            return $callback($branchID, $message, $guardian_phone);
        }

        return $GLOBALS['public_data_helper_results']['sendWhatsapp'] ?? true;
    }
}

if (!class_exists('Feeshelper', false)) {
    class Feeshelper
    {
        public function getStudentStudentPaidUpcomingFees($student_id, $class, $branchID, $searchDate, $session_end, $academy_session_id)
        {
            $callback = $GLOBALS['public_data_helper_callbacks']['getStudentStudentPaidUpcomingFees'] ?? null;
            if (is_callable($callback)) {
                return $callback($student_id, $class, $branchID, $searchDate, $session_end, $academy_session_id);
            }

            return $GLOBALS['public_data_helper_results']['getStudentStudentPaidUpcomingFees'] ?? [];
        }
    }
}

final class PublicDataFakeJwt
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

final class PublicDataFakeModel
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

final class PublicDataMockFactory
{
    public static function register(array $options, AccountsFakeFormValidation $formValidation, AccountsFakeUpload $upload): void
    {
        $GLOBALS['ci_test_model_factory'] = function (string $name) use ($options) {
            return new PublicDataFakeModel($options, $name);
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
