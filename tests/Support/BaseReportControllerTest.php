<?php
declare(strict_types=1);

require_once __DIR__ . '/MockFactories/ReportModuleMockFactory.php';

abstract class BaseReportControllerTest extends AccountsControllerTestBase
{
    protected function setUp(): void
    {
        parent::setUp();

        $GLOBALS['report_module_helper_results'] = [
            'withpagination' => ['Status' => 'Success', 'data' => [], 'page' => 1],
            'calculateLibaryFine' => 0,
            'getStudentStudentPaidUpcomingFeesFeesReport' => [],
            'getTransportFeesDue' => [],
            'getstudentLedgerUpcomingReport' => [],
            'getTransportFeesstudentLedger' => [],
            'checkfine' => 0,
        ];
        $GLOBALS['report_module_helper_callbacks'] = [];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['report_module_helper_results'], $GLOBALS['report_module_helper_callbacks']);
        parent::tearDown();
    }

    protected function baseOptions(string $method = 'GET'): array
    {
        return [
            'server' => ['REQUEST_METHOD' => $method],
            'headers' => ['Authorization' => 'Bearer report-token'],
            'get' => [],
            'post' => [],
            'jwtData' => ['role' => 'school', 'ID' => 10, 'branchID' => 15, 'active_session' => 2026],
        ];
    }

    protected function makeReportController(string $className, array $options = []): object
    {
        $options = $this->mergeOptions($this->baseOptions(), $options);
        $input = new AccountsFakeInput($options);
        $db = new AccountsFakeDb($options);
        $output = new AccountsFakeOutput();
        $upload = new AccountsFakeUpload($options);
        $formValidation = new AccountsFakeFormValidation($options);

        ReportModuleMockFactory::register($options, $formValidation, $upload);

        $controller = new $className();
        $controller->input = $input;
        $controller->db = $db;
        $controller->output = $output;
        $controller->form_validation = $controller->form_validation ?? $formValidation;
        $controller->upload = $controller->upload ?? $upload;
        $controller->objOfJwt = new ReportModuleFakeJwt($options);
        $controller->rawInput = $options['rawInput'] ?? '';

        // Some legacy controllers use ReportModel without loading it in __construct().
        if (!isset($controller->ReportModel)) {
            $controller->ReportModel = new ReportModuleFakeModel($options, 'ReportModel');
        }

        return $controller;
    }

    protected function invokeReport(string $className, string $method, array $options = [], array $args = []): array
    {
        $controller = $this->makeReportController($className, $options);
        http_response_code(200);
        [$output, $thrown] = $this->invokeController($controller, $method, $args);
        $decoded = $this->assertJsonResponse($output, $thrown, $className . '::' . $method);

        return [$decoded, $controller, http_response_code(), $thrown, $output];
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
