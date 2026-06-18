<?php
declare(strict_types=1);

require_once __DIR__ . '/StaffMockFactory.php';

abstract class StaffControllerBase extends AccountsControllerTestBase
{
    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['staff_helper_results'] = [
            'weekdaysoff' => false,
            'checkHolidays' => false,
            'checkEmployeeLeave' => false,
            'get_timeDiffrence' => ['badge' => 'Good'],
        ];
        $GLOBALS['staff_helper_callbacks'] = [];
        $GLOBALS['staff_generated_tokens'] = [];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['staff_helper_results'], $GLOBALS['staff_helper_callbacks'], $GLOBALS['staff_generated_tokens']);
        parent::tearDown();
    }

    protected function makeStaffController(string $className, array $options = []): object
    {
        $input = new AccountsFakeInput($options);
        $db = new AccountsFakeDb($options);
        $output = new AccountsFakeOutput();
        $upload = new AccountsFakeUpload($options);
        $formValidation = new AccountsFakeFormValidation($options);

        StaffMockFactory::register($options, $formValidation, $upload);

        $controller = new $className();
        $controller->input = $input;
        $controller->db = $db;
        $controller->output = $output;
        $controller->form_validation = $controller->form_validation ?? $formValidation;
        $controller->upload = $controller->upload ?? $upload;
        $controller->objOfJwt = new StaffAppFakeJwt($options);
        $controller->rawInput = $options['rawInput'] ?? '';

        return $controller;
    }
}
