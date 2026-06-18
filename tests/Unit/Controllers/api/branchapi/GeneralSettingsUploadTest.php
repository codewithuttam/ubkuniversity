<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/GeneralSettingsTestBase.php';

final class GeneralSettingsUploadTest extends TestCase
{
    use GeneralSettingsTestTrait;

    public static function uploadMethods(): array
    {
        return [
            'firebaseJsonUpload',
            'upload_signature',
        ];
    }

    public static function scenarios(): array
    {
        return [
            'success',
            'validation_failure',
            'empty_request',
            'invalid_request',
            'missing_field',
            'invalid_id',
            'authentication_failure',
            'database_exception',
            'json_response_validation',
            'edge_cases',
        ];
    }

    public static function uploadScenarioProvider(): array
    {
        $out = [];
        foreach (self::uploadMethods() as $method) {
            foreach (self::scenarios() as $scenario) {
                $out[] = [$method, $scenario];
            }
        }
        return $out;
    }

    /**
     * @dataProvider uploadScenarioProvider
     */
    public function testUploadScenarios(string $methodName, string $scenario): void
    {
        $cwd = getcwd();
        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gs_upload_' . bin2hex(random_bytes(4));
        mkdir($tmp, 0777, true);
        chdir($tmp);
        mkdir('uploads', 0777, true);
        mkdir('uploads/branch', 0777, true);

        [$options, $args] = $this->buildScenario($methodName, $scenario);
        $options['server']['REQUEST_METHOD'] = $scenario === 'invalid_request' ? 'GET' : 'POST';

        if ($scenario === 'success' || $scenario === 'json_response_validation') {
            $options['uploadDoUpload'] = true;
            $_FILES = ['file' => ['name' => $methodName === 'upload_signature' ? 'sig.png' : 'token.json']];
        } elseif ($scenario === 'validation_failure') {
            $options['uploadDoUpload'] = true;
            $_FILES = ['file' => ['name' => '']];
        } elseif ($scenario === 'empty_request') {
            $options['uploadDoUpload'] = true;
            $_FILES = ['file' => ['name' => '']];
        } elseif ($scenario === 'missing_field') {
            $options['uploadDoUpload'] = true;
            $_FILES = ['file' => ['name' => '']];
        } elseif ($scenario === 'database_exception') {
            $options['uploadDoUpload'] = false;
            $_FILES = ['file' => ['name' => $methodName === 'upload_signature' ? 'sig.png' : 'file.json']];
        } elseif ($scenario === 'edge_cases') {
            $options['uploadDoUpload'] = false;
            $_FILES = ['file' => ['name' => $methodName === 'upload_signature' ? 'sig.png' : 'file.json']];
        } else {
            $options['uploadDoUpload'] = false;
            $_FILES = ['file' => ['name' => $methodName === 'upload_signature' ? 'sig.png' : 'file.json']];
        }

        $controller = $this->makeController($options);
        [$output, $thrown] = $this->invoke($controller, $methodName, $args);
        $this->assertJsonOrException($output, $thrown, "{$methodName} {$scenario}");

        chdir($cwd ?: 'e:\\');
    }
}
