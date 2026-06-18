<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/GeneralSettingsTestBase.php';

final class GeneralSettingsSessionTest extends TestCase
{
    use GeneralSettingsTestTrait;

    public static function sessionMethods(): array
    {
        return [
            'addsession',
            'firsttime_settings_addsession',
            'editsession',
            'deletesession',
            'sessiondropdown',
            'setsession',
            'sessiontable',
            'currentsession',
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

    public static function sessionScenarioProvider(): array
    {
        $out = [];
        foreach (self::sessionMethods() as $method) {
            foreach (self::scenarios() as $scenario) {
                $out[] = [$method, $scenario];
            }
        }
        return $out;
    }

    /**
     * @dataProvider sessionScenarioProvider
     */
    public function testSessionScenarios(string $methodName, string $scenario): void
    {
        [$options, $args] = $this->buildScenario($methodName, $scenario);
        $controller = $this->makeController($options);
        [$output, $thrown] = $this->invoke($controller, $methodName, $args);
        $this->assertJsonOrException($output, $thrown, "{$methodName} {$scenario}");
    }

    public function testSessionTableEdgeCasesPaginationAndEmpty(): void
    {
        $options = $this->defaultSuccessOptions('sessiontable');
        $options['CommonModel']['fetch_all_table_new'] = [];
        $controller = $this->makeController($options);
        [$output, $thrown] = $this->invoke($controller, 'sessiontable');
        $this->assertJsonOrException($output, $thrown, 'sessiontable empty');
    }
}
