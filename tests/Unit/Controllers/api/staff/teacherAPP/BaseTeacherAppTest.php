<?php
declare(strict_types=1);

require_once __DIR__ . '/TeacherMockFactory.php';

abstract class TeacherAppControllerBase extends AccountsControllerTestBase
{
    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['teacher_payrole_helper_result'] = [];
        unset($GLOBALS['teacher_payrole_helper_callback']);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['teacher_payrole_helper_result'], $GLOBALS['teacher_payrole_helper_callback']);
        parent::tearDown();
    }

    protected function makeTeacherController(string $className, array $options = []): object
    {
        $input = new AccountsFakeInput($options);
        $db = new AccountsFakeDb($options);
        $output = new AccountsFakeOutput();
        $upload = new AccountsFakeUpload($options);
        $formValidation = new AccountsFakeFormValidation($options);

        TeacherMockFactory::register($options, $formValidation, $upload);

        $controller = new $className();
        $controller->input = $input;
        $controller->db = $db;
        $controller->output = $output;
        $controller->form_validation = $controller->form_validation ?? $formValidation;
        $controller->upload = $controller->upload ?? $upload;
        $controller->objOfJwt = new TeacherAppFakeJwt($options);
        $controller->rawInput = $options['rawInput'] ?? '';

        return $controller;
    }
}
