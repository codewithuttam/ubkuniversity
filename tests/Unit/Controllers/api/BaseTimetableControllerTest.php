<?php
declare(strict_types=1);

require_once __DIR__ . '/TimetableMockFactory.php';
require_once APPPATH . 'libraries/TimetableService.php';
require_once APPPATH . 'controllers/api/Timetable.php';

class TestableTimetable extends Timetable
{
    public array $responses = [];
    public array $loggedErrors = [];
    private bool $responded = false;

    public function setJwtDecoder(CreatorJwt $decoder): void
    {
        $this->objOfJwt = $decoder;
    }

    public function hasResponded(): bool
    {
        return $this->responded;
    }

    protected function response(int $code, string $message, mixed $data = [], ?array $errors = null): void
    {
        $payload = $errors === null
            ? [
                'Status' => $code === 200 ? 'Success' : 'Failed',
                'data' => $data,
                'msg' => $message,
            ]
            : [
                'status' => $code >= 200 && $code < 300,
                'message' => $message,
                'data' => $data,
                'errors' => $errors,
            ];

        $this->responses[] = [
            'code' => $code,
            'message' => $message,
            'data' => $data,
            'payload' => $payload,
        ];

        if ($this->responded) {
            return;
        }

        $this->responded = true;
        http_response_code($code);
        echo json_encode($payload);
    }

    protected function logApiError(string $context, string $errorId, Throwable $throwable): void
    {
        $this->loggedErrors[] = compact('context', 'errorId', 'throwable');
    }
}

abstract class BaseTimetableControllerTest extends AccountsControllerTestBase
{
    protected function tearDown(): void
    {
        unset(
            $GLOBALS['ci_test_timetable_service'],
            $GLOBALS['ci_test_instance'],
            $GLOBALS['ci_test_config']
        );

        parent::tearDown();
    }

    protected function baseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer valid-token'],
            'post' => [],
            'get' => [],
            'rawInput' => '',
            'jwtData' => ['role' => 'school', 'ID' => 1, 'branchID' => 1, 'active_session' => 2026],
            'timetableservice_returns' => [
                'save' => ['message' => 'Timetable saved successfully', 'data' => []],
                'getClassTimetable' => ['message' => 'Timetable fetched successfully', 'data' => []],
                'getTeacherTimetable' => ['message' => 'Timetable fetched successfully', 'data' => []],
                'deleteTimetable' => ['message' => 'Timetable deleted successfully', 'data' => []],
            ],
        ];
    }

    protected function makeTimetableController(array $options = []): TestableTimetable
    {
        $options = $this->mergeOptions($this->baseOptions(), $options);
        $input = new AccountsFakeInput($options);
        $db = new AccountsFakeDb($options);
        $output = new AccountsFakeOutput();
        $formValidation = new AccountsFakeFormValidation($options);
        $session = new TimetableFakeSession($options);

        TimetableMockFactory::register($options, $formValidation, $session);

        $controller = new TestableTimetable();
        $controller->input = $input;
        $controller->db = $db;
        $controller->output = $output;
        $controller->session = $session;
        $controller->form_validation = $formValidation;
        $controller->timetable_model = new AccountsFakeModel($options, 'timetable_model');
        $controller->setJwtDecoder(new TimetableFakeJwt($options));
        $controller->rawInput = $options['rawInput'] ?? '';

        return $controller;
    }

    protected function invokeTimetable(string $method, array $args = [], array $options = []): array
    {
        $controller = $this->makeTimetableController($options);
        http_response_code(200);
        [$output, $thrown] = $this->invokeController($controller, $method, $args);
        $decoded = $this->assertJsonResponse($output, $thrown, 'Timetable::' . $method);

        return [$decoded, $controller, http_response_code(), $thrown, $output];
    }

    protected function assertServiceCalled(TestableTimetable $controller, string $method, array $arguments): void
    {
        $service = $controller->timetableservice;
        $this->assertInstanceOf(TimetableFakeService::class, $service);
        $this->assertContains([$method, $arguments], $service->calls);
    }

    protected function assertServiceNotCalled(TestableTimetable $controller): void
    {
        $service = $controller->timetableservice;
        $this->assertInstanceOf(TimetableFakeService::class, $service);
        $this->assertSame([], $service->calls);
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
