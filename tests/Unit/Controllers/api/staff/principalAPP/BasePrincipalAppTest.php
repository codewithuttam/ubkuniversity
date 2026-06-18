<?php
declare(strict_types=1);

require_once __DIR__ . '/PrincipalMockFactory.php';

abstract class PrincipalAppControllerBase extends AccountsControllerTestBase
{
    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['principal_notifications'] = [];
        $GLOBALS['principal_generated_tokens'] = [];
        unset($GLOBALS['principal_graph_callback']);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['principal_notifications'], $GLOBALS['principal_generated_tokens'], $GLOBALS['principal_graph_callback']);
        parent::tearDown();
    }

    protected function makePrincipalController(string $className, array $options = []): object
    {
        $input = new AccountsFakeInput($options);
        $db = new AccountsFakeDb($options);
        $output = new AccountsFakeOutput();
        $upload = new AccountsFakeUpload($options);
        $formValidation = new AccountsFakeFormValidation($options);

        PrincipalMockFactory::register($options, $formValidation, $upload);

        $controller = new $className();
        $controller->input = $input;
        $controller->db = $db;
        $controller->output = $output;
        $controller->form_validation = $controller->form_validation ?? $formValidation;
        $controller->upload = $controller->upload ?? $upload;
        $controller->objOfJwt = new PrincipalAppFakeJwt($options);
        $controller->rawInput = $options['rawInput'] ?? '';

        return $controller;
    }
}
