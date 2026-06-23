<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'bootstrap.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'Unit' . DIRECTORY_SEPARATOR . 'Controllers' . DIRECTORY_SEPARATOR . 'api' . DIRECTORY_SEPARATOR . 'exam' . DIRECTORY_SEPARATOR . 'ExamMockFactory.php';
require_once APPPATH . 'controllers/api/exam/Exam.php';

if (!defined('NO_DATA_FOUND')) {
    define('NO_DATA_FOUND', 'NO DATA FOUND');
}
if (!defined('INVALID_PAGE_NUMBER')) {
    define('INVALID_PAGE_NUMBER', 'INVALID PAGE NUMBER');
}
if (!defined('INVALID_TOKEN')) {
    define('INVALID_TOKEN', 'INVALID TOKEN');
}
if (!defined('PLEASE_TRY_AGAIN')) {
    define('PLEASE_TRY_AGAIN', 'PLEASE TRY AGAIN');
}
if (!defined('DELETE_SUCCESSFULL')) {
    define('DELETE_SUCCESSFULL', 'Data deleted Successfully');
}
if (!defined('EXAM_NOT_FOUND')) {
    define('EXAM_NOT_FOUND', 'No Exam found');
}

final class RunnerTestableExam extends Exam
{
    public function setJwtDecoder($decoder): void
    {
        $this->objOfJwt = $decoder;
    }
}

$payload = isset($argv[1]) ? json_decode(base64_decode((string) $argv[1]), true) : [];
$payload = is_array($payload) ? $payload : [];

$input = new AccountsFakeInput($payload);
$db = new AccountsFakeDb($payload);
$output = new AccountsFakeOutput();
$upload = new AccountsFakeUpload($payload);
$formValidation = new AccountsFakeFormValidation($payload);

ExamMockFactory::register($payload, $formValidation, $upload);

$controller = new RunnerTestableExam();
$controller->input = $input;
$controller->db = $db;
$controller->output = $output;
$controller->form_validation = $controller->form_validation ?? $formValidation;
$controller->upload = $controller->upload ?? $upload;
$controller->setJwtDecoder(new ExamFakeJwt($payload));
$controller->rawInput = $payload['rawInput'] ?? '';

$method = (string) ($payload['method'] ?? '');
$args = $payload['args'] ?? [];
$args = is_array($args) ? $args : [$args];

$controller->{$method}(...$args);
