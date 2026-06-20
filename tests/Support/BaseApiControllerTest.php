<?php
declare(strict_types=1);

require_once __DIR__ . '/MockFactories/StudentAttendanceMockFactory.php';

abstract class BaseApiControllerTest extends AccountsControllerTestBase
{
    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['student_attendance_helper_results'] = [
            'weekdaysoff' => false,
            'pushnotification' => true,
            'pushnotificationCommunicationNew' => true,
        ];
        $GLOBALS['student_attendance_helper_callbacks'] = [];
        $GLOBALS['student_attendance_push_calls'] = [];
    }

    protected function tearDown(): void
    {
        unset(
            $GLOBALS['student_attendance_helper_results'],
            $GLOBALS['student_attendance_helper_callbacks'],
            $GLOBALS['student_attendance_push_calls']
        );
        parent::tearDown();
    }

    protected function makeApiController(string $className, array $options = []): object
    {
        $input = new AccountsFakeInput($options);
        $db = new AccountsFakeDb($options);
        $output = new AccountsFakeOutput();
        $upload = new AccountsFakeUpload($options);
        $formValidation = new AccountsFakeFormValidation($options);

        StudentAttendanceMockFactory::register($options, $formValidation, $upload);

        $controller = new $className();
        $controller->input = $input;
        $controller->db = $db;
        $controller->output = $output;
        $controller->form_validation = $controller->form_validation ?? $formValidation;
        $controller->upload = $controller->upload ?? $upload;
        $controller->objOfJwt = new StudentAttendanceFakeJwt($options);
        $controller->rawInput = $options['rawInput'] ?? '';

        return $controller;
    }

    protected function mergeOptions(array $base, array $overrides): array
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
}
