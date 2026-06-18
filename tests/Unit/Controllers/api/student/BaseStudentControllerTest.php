<?php
declare(strict_types=1);

require_once __DIR__ . '/StudentMockFactory.php';

abstract class ApiStudentControllerBase extends AccountsControllerTestBase
{
    protected function makeStudentController(string $className, array $options = []): object
    {
        $input = new AccountsFakeInput($options);
        $db = new AccountsFakeDb($options);
        $output = new AccountsFakeOutput();
        $upload = new ApiStudentFakeUpload($options);
        $formValidation = new AccountsFakeFormValidation($options);

        ApiStudentMockFactory::register($options, $formValidation, $upload);

        $controller = new $className();
        $controller->input = $input;
        $controller->db = $db;
        $controller->output = $output;
        $controller->form_validation = $controller->form_validation ?? $formValidation;
        $controller->upload = $controller->upload ?? $upload;
        $controller->objOfJwt = new ApiStudentFakeJwt($options);
        $controller->rawInput = $options['rawInput'] ?? '';

        if (isset($options['beforeInvoke']) && is_callable($options['beforeInvoke'])) {
            $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'student_' . bin2hex(random_bytes(4));
            if (!is_dir($tmp)) {
                mkdir($tmp, 0777, true);
            }
            chdir($tmp);
            $options['beforeInvoke']($tmp, $controller);
        }

        return $controller;
    }
}
