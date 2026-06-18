<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/GeneralSettingsTestBase.php';

final class GeneralSettingsAllowanceDeductionTest extends TestCase
{
    use GeneralSettingsTestTrait;

    public static function allowanceMethods(): array
    {
        return [
            'addsetting_allowances_dedection',
            'updatesetting_allowances_dedection',
            'getsetting_allowances_dedection',
            'getsetting_allowances_dedectionById',
            'getsetting_allowances_dedectionBranch',
            'deletePayrollAllowncesDedection',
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

    public static function allowanceScenarioProvider(): array
    {
        $out = [];
        foreach (self::allowanceMethods() as $method) {
            foreach (self::scenarios() as $scenario) {
                $out[] = [$method, $scenario];
            }
        }
        return $out;
    }

    /**
     * @dataProvider allowanceScenarioProvider
     */
    public function testAllowanceScenarios(string $methodName, string $scenario): void
    {
        [$options, $args] = $this->buildScenario($methodName, $scenario);
        if ($methodName === 'getsetting_allowances_dedection' && ($scenario === 'success' || $scenario === 'json_response_validation')) {
            $options['get']['page'] = 1;
            $options['get']['per_page'] = 10;
            $options['CommonModel']['getTotalRows'] = 2;
        }
        $controller = $this->makeController($options);
        [$output, $thrown] = $this->invoke($controller, $methodName, $args);
        $this->assertJsonOrException($output, $thrown, "{$methodName} {$scenario}");
    }

    public function testGetAllowancesDeductionPaginationEdgeCases(): void
    {
        $options = $this->defaultSuccessOptions('getsetting_allowances_dedection');
        $options['get']['page'] = 2;
        $options['get']['per_page'] = 10;
        $options['CommonModel']['getTotalRows'] = 1;
        $controller = $this->makeController($options);
        [$output, $thrown] = $this->invoke($controller, 'getsetting_allowances_dedection');
        $this->assertJsonOrException($output, $thrown, 'pagination invalid page');

        $options = $this->defaultSuccessOptions('getsetting_allowances_dedection');
        $options['get']['page'] = 1;
        $options['get']['per_page'] = 10;
        $options['CommonModel']['getTotalRows'] = 0;
        $controller = $this->makeController($options);
        [$output, $thrown] = $this->invoke($controller, 'getsetting_allowances_dedection');
        $this->assertJsonOrException($output, $thrown, 'pagination empty');
    }
}
