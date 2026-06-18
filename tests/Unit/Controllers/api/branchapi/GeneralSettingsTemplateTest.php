<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/GeneralSettingsTestBase.php';

final class GeneralSettingsTemplateTest extends TestCase
{
    use GeneralSettingsTestTrait;

    public static function templateMethods(): array
    {
        return [
            'getIDcardHeaderFooter',
            'getmarkssheetTemplate',
            'assign_templete',
            'getassign_templete',
            'gettemplateDetailsByClassId',
            'deleteTemplate',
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

    public static function templateScenarioProvider(): array
    {
        $out = [];
        foreach (self::templateMethods() as $method) {
            foreach (self::scenarios() as $scenario) {
                $out[] = [$method, $scenario];
            }
        }
        return $out;
    }

    /**
     * @dataProvider templateScenarioProvider
     */
    public function testTemplateScenarios(string $methodName, string $scenario): void
    {
        [$options, $args] = $this->buildScenario($methodName, $scenario);
        $controller = $this->makeController($options);
        [$output, $thrown] = $this->invoke($controller, $methodName, $args);
        $this->assertJsonOrException($output, $thrown, "{$methodName} {$scenario}");
    }

    public function testGetTemplateDetailsByClassIdInvalidId(): void
    {
        $options = $this->defaultSuccessOptions('gettemplateDetailsByClassId');
        $options['get']['class_id'] = 0;
        $options['GeneralSettingModel']['gettemplateDetailsByClassId'] = false;
        $controller = $this->makeController($options);
        [$output, $thrown] = $this->invoke($controller, 'gettemplateDetailsByClassId');
        $this->assertJsonOrException($output, $thrown, 'invalid class id');
    }
}
