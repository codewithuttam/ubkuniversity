<?php
declare(strict_types=1);

require_once __DIR__ . '/MockFactory.php';
require_once APPPATH . 'controllers/api/SuperadminAPI/BranchMarksheet.php';

final class RunnerBranchMarksheetFakeJwt extends CreatorJwt
{
    public function __construct(private array $options = [])
    {
    }

    public function DecodeToken($token): array
    {
        if (!empty($this->options['jwtExceptionMessage'])) {
            throw new Exception((string) $this->options['jwtExceptionMessage']);
        }

        return $this->options['jwtData'] ?? [
            'role' => 'superadmin',
            'ID' => 1,
            'branchID' => 99,
            'active_session' => 2025,
        ];
    }
}

final class RunnerBranchMarksheetFakeModel
{
    public function __construct(private array $options, private string $name)
    {
    }

    public function __call(string $method, array $arguments)
    {
        $throwMap = $this->options[$this->name . '_throws'] ?? [];
        if (isset($throwMap[$method])) {
            throw new Exception((string) $throwMap[$method]);
        }

        $callbacks = $this->options[$this->name . '_callbacks'] ?? [];
        if (isset($callbacks[$method]) && is_callable($callbacks[$method])) {
            return $callbacks[$method](...$arguments);
        }

        $returns = $this->options[$this->name] ?? [];
        if (array_key_exists($method, $returns)) {
            return $returns[$method];
        }

        return null;
    }
}

class RunnerTestableBranchMarksheet extends BranchMarksheet
{
    public function setJwtDecoder(CreatorJwt $decoder): void
    {
        $this->objOfJwt = $decoder;
    }
}

if (!defined('NO_DATA_FOUND')) {
    define('NO_DATA_FOUND', 'NO DATA FOUND');
}

$payload = isset($argv[1]) ? json_decode(base64_decode((string) $argv[1]), true) : [];
$payload = is_array($payload) ? $payload : [];

$GLOBALS['ci_test_model_factory'] = static function (string $name) use ($payload) {
    return new RunnerBranchMarksheetFakeModel($payload, $name);
};

$controller = new RunnerTestableBranchMarksheet();
$controller->input = new CoreControllerFakeInput(
    $payload['server'] ?? ['REQUEST_METHOD' => 'GET'],
    $payload['headers'] ?? ['Authorization' => 'Bearer branch-token'],
    $payload['get'] ?? ['branchID' => 44],
    $payload['post'] ?? []
);
$controller->setJwtDecoder(new RunnerBranchMarksheetFakeJwt($payload));

$method = (string) ($payload['method'] ?? '');
$controller->{$method}();
