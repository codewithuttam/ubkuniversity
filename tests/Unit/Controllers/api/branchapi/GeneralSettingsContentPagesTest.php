<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/GeneralSettingsTestBase.php';

final class GeneralSettingsContentPagesTest extends TestCase
{
    use GeneralSettingsTestTrait;

    public static function pagesMethods(): array
    {
        return [
            'about_us',
            'terms',
            'privacy',
            'getlegalpage',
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

    public static function pagesScenarioProvider(): array
    {
        $out = [];
        foreach (self::pagesMethods() as $method) {
            foreach (self::scenarios() as $scenario) {
                $out[] = [$method, $scenario];
            }
        }
        return $out;
    }

    /**
     * @dataProvider pagesScenarioProvider
     */
    public function testPagesScenarios(string $methodName, string $scenario): void
    {
        [$options, $args] = $this->buildScenario($methodName, $scenario);
        if ($methodName === 'getlegalpage' && ($scenario === 'success' || $scenario === 'json_response_validation')) {
            $options['get']['page_name'] = 'about_us';
            $options['CommonModel']['fetch_all_table_new'] = [['about_data' => 'About']];
        }
        $controller = $this->makeController($options);
        [$output, $thrown] = $this->invoke($controller, $methodName, $args);
        $this->assertJsonOrException($output, $thrown, "{$methodName} {$scenario}");
    }

    public function testGetLegalPageHandlesMissingPageName(): void
    {
        $options = $this->defaultSuccessOptions('getlegalpage');
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['get'] = ['page_name' => ''];
        $options['CommonModel']['fetch_all_table_new'] = false;
        $controller = $this->makeController($options);
        [$output, $thrown] = $this->invoke($controller, 'getlegalpage');
        $this->assertJsonOrException($output, $thrown, 'getlegalpage missing page');
    }
}
