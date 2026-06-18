<?php
declare(strict_types=1);

require_once __DIR__ . '/PermissionMockFactory.php';

if (!defined('TRY_TO_UNAUTHORIZED_ACCESS')) {
    define('TRY_TO_UNAUTHORIZED_ACCESS', 'Try To unauthorized Access');
}

abstract class PermissionControllerBase extends AccountsControllerTestBase
{
    protected function makePermissionController(string $className, array $options = []): object
    {
        $input = new AccountsFakeInput($options);
        $db = new AccountsFakeDb($options);
        $output = new AccountsFakeOutput();
        $upload = new AccountsFakeUpload($options);
        $formValidation = new AccountsFakeFormValidation($options);

        PermissionMockFactory::register($options, $formValidation, $upload);

        $controller = new $className();
        $controller->input = $input;
        $controller->db = $db;
        $controller->output = $output;
        $controller->form_validation = $controller->form_validation ?? $formValidation;
        $controller->upload = $controller->upload ?? $upload;
        $controller->objOfJwt = new PermissionFakeJwt($options);
        $controller->rawInput = $options['rawInput'] ?? '';

        return $controller;
    }
}
