<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/GeneralSettingsTestBase.php';

final class GeneralSettingsShiftTest extends TestCase
{
    use GeneralSettingsTestTrait;

    public static function shiftMethods(): array
    {
        return [
            'addshift',
            'editshift',
            'shiftShowdata',
            'deleteshift',
            'shiftDropdown',
            'shiftTable',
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

    public static function shiftScenarioProvider(): array
    {
        $out = [];
        foreach (self::shiftMethods() as $method) {
            foreach (self::scenarios() as $scenario) {
                $out[] = [$method, $scenario];
            }
        }
        return $out;
    }

    /**
     * @dataProvider shiftScenarioProvider
     */
    public function testShiftScenarios(string $methodName, string $scenario): void
    {
        [$options, $args] = $this->buildScenario($methodName, $scenario);
        $controller = $this->makeController($options);
        [$output, $thrown] = $this->invoke($controller, $methodName, $args);
        $this->assertJsonOrException($output, $thrown, "{$methodName} {$scenario}");
    }

    public function testShiftTableEdgeCasesInvalidPageAndEmpty(): void
    {
        $options = $this->defaultSuccessOptions('shiftTable');
        $options['get']['page'] = 2;
        $options['get']['per_page'] = 1;
        $options['CommonModel']['getTotalRows'] = 1;
        $controller = $this->makeController($options);
        [$output, $thrown] = $this->invoke($controller, 'shiftTable');
        $this->assertJsonOrException($output, $thrown, 'shiftTable invalid page');

        $options = $this->defaultSuccessOptions('shiftTable');
        $options['CommonModel']['getTotalRows'] = 0;
        $controller = $this->makeController($options);
        [$output, $thrown] = $this->invoke($controller, 'shiftTable');
        $this->assertJsonOrException($output, $thrown, 'shiftTable empty');
    }
}
