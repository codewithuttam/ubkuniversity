<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if (!defined('BAD_REQUEST')) {
    define('BAD_REQUEST', 'BAD REQUEST');
}
if (!defined('INVALID_TOKEN')) {
    define('INVALID_TOKEN', 'INVALID TOKEN');
}

require_once APPPATH . 'helpers/main_helper.php';
require_once APPPATH . 'controllers/api/branchapi/ReportGraph.php';

final class ReportGraphTest extends TestCase
{
    public function testConstructorSmoke(): void
    {
        $controller = $this->makeController();
        $this->assertInstanceOf(ReportGraph::class, $controller);
        $this->assertNotNull($controller->objOfJwt);
        $this->assertNotNull($controller->ReportGraphModel);
        $this->assertNotNull($controller->db);
        $this->assertNotNull($controller->session);
        $this->assertNotNull($controller->form_validation);
    }

    public static function methodProvider(): array
    {
        return array_map(static fn(string $method): array => [$method], array_keys(self::methodConfig()));
    }

    /**
     * @dataProvider methodProvider
     */
    public function testSuccessScenarioForEachMethod(string $methodName): void
    {
        [$output, $thrown] = $this->invoke($methodName, $this->buildOptions($methodName, 'success'));
        $decoded = $this->assertChartResponse($output, $thrown, $methodName . ' success');
        $this->assertChartSchema($decoded, $methodName . ' success schema');
        $this->assertNotEmpty($decoded['labels'], $methodName . ' should have labels');
    }

    /**
     * @dataProvider methodProvider
     */
    public function testEmptyDatasetScenarioForEachMethod(string $methodName): void
    {
        [$output, $thrown] = $this->invoke($methodName, $this->buildOptions($methodName, 'empty'));
        $decoded = $this->assertChartResponse($output, $thrown, $methodName . ' empty');
        $this->assertSame([], $decoded['labels']);
        $this->assertSame([], $decoded['datasets']);
    }

    /**
     * @dataProvider methodProvider
     */
    public function testInvalidBranchIdScenarioForEachMethod(string $methodName): void
    {
        [$output, $thrown] = $this->invoke($methodName, $this->buildOptions($methodName, 'invalidBranch'));
        $decoded = $this->assertChartResponse($output, $thrown, $methodName . ' invalid branch');
        $this->assertSame([], $decoded['labels']);
        $this->assertSame([], $decoded['datasets']);
    }

    /**
     * @dataProvider methodProvider
     */
    public function testInvalidDateRangeScenarioForEachMethod(string $methodName): void
    {
        $options = $this->buildOptions($methodName, 'success');
        $options['get'] = ['from_date' => 'bad-date', 'to_date' => 'not-a-date'];
        [$output, $thrown] = $this->invoke($methodName, $options);
        $decoded = $this->assertChartResponse($output, $thrown, $methodName . ' invalid date range');
        $this->assertArrayHasKey('labels', $decoded);
        $this->assertArrayHasKey('datasets', $decoded);
    }

    /**
     * @dataProvider methodProvider
     */
    public function testMissingRequestParametersScenarioForEachMethod(string $methodName): void
    {
        $options = $this->buildOptions($methodName, 'success');
        $options['get'] = [];
        [$output, $thrown] = $this->invoke($methodName, $options);
        $decoded = $this->assertChartResponse($output, $thrown, $methodName . ' missing params');
        $this->assertArrayHasKey('labels', $decoded);
        $this->assertArrayHasKey('datasets', $decoded);
    }

    /**
     * @dataProvider methodProvider
     */
    public function testAuthenticationFailureForEachMethod(string $methodName): void
    {
        $options = $this->buildOptions($methodName, 'success');
        $options['jwtThrows'] = true;
        [$output, $thrown] = $this->invoke($methodName, $options);
        $decoded = $this->assertErrorResponse($output, $thrown, $methodName . ' auth failure');
        $this->assertFalse($decoded['status']);
    }

    /**
     * @dataProvider methodProvider
     */
    public function testDatabaseExceptionForEachMethod(string $methodName): void
    {
        $options = $this->buildOptions($methodName, 'success');
        $options['throwModel'] = true;
        [$output, $thrown] = $this->invoke($methodName, $options);
        $decoded = $this->assertErrorResponse($output, $thrown, $methodName . ' db exception');
        $this->assertFalse($decoded['status']);
    }

    /**
     * @dataProvider methodProvider
     */
    public function testNullResponseForEachMethod(string $methodName): void
    {
        [$output, $thrown] = $this->invoke($methodName, $this->buildOptions($methodName, 'null'));
        $decoded = $this->assertChartResponse($output, $thrown, $methodName . ' null');
        $this->assertSame([], $decoded['labels']);
        $this->assertSame([], $decoded['datasets']);
    }

    /**
     * @dataProvider methodProvider
     */
    public function testJsonResponseValidationForEachMethod(string $methodName): void
    {
        [$output, $thrown] = $this->invoke($methodName, $this->buildOptions($methodName, 'success'));
        $decoded = $this->assertChartResponse($output, $thrown, $methodName . ' json');
        $this->assertIsArray($decoded);
    }

    /**
     * @dataProvider methodProvider
     */
    public function testResponseSchemaValidationForEachMethod(string $methodName): void
    {
        [$output, $thrown] = $this->invoke($methodName, $this->buildOptions($methodName, 'success'));
        $decoded = $this->assertChartResponse($output, $thrown, $methodName . ' schema');
        $this->assertChartSchema($decoded, $methodName . ' schema');
    }

    /**
     * @dataProvider methodProvider
     */
    public function testInvalidRequestForEachMethod(string $methodName): void
    {
        $options = $this->buildOptions($methodName, 'success');
        $options['server']['REQUEST_METHOD'] = 'POST';
        [$output, $thrown] = $this->invoke($methodName, $options);
        $decoded = $this->assertErrorResponse($output, $thrown, $methodName . ' invalid request');
        $this->assertSame(400, $decoded['status']);
    }

    public function testStaffPresentVsAbsentMonthlyMergesPermanentAndNonPermanentData(): void
    {
        $options = $this->buildOptions('staffPresentvsAbsentmonthlyReportgraph', 'success');
        $options['modelReturns']['getpermanentstaffPresentAbsentData'] = [
            ['month' => 1, 'issue_books' => 10, 'return_books' => 2],
            ['month' => 2, 'issue_books' => 5, 'return_books' => 1],
        ];
        $options['modelReturns']['getnonpermanentstaffPresentAbsentData'] = [
            ['month' => 1, 'issue_books' => 4, 'return_books' => 3],
        ];

        [$output, $thrown] = $this->invoke('staffPresentvsAbsentmonthlyReportgraph', $options);
        $decoded = $this->assertChartResponse($output, $thrown, 'staff merge');
        $this->assertSame(['Jan', 'Feb'], $decoded['labels']);
        $this->assertSame([14, 5], $decoded['datasets'][0]['data']);
        $this->assertSame([5, 1], $decoded['datasets'][1]['data']);
    }

    public function testHomeworkMonthlyIncludesSubmittedOnlyMonths(): void
    {
        $options = $this->buildOptions('homeworkGivenvsSubmittedmonthlyReportgraph', 'success');
        $options['modelReturns']['homeworkgivenMonthlyReportGraph'] = [
            ['month' => 1, 'issue_books' => 4],
        ];
        $options['modelReturns']['homeworksubmittedMonthlyReportGraph'] = [
            ['month' => 2, 'return_books' => 3],
        ];

        [$output, $thrown] = $this->invoke('homeworkGivenvsSubmittedmonthlyReportgraph', $options);
        $decoded = $this->assertChartResponse($output, $thrown, 'homework monthly extra month');
        $this->assertSame(['Jan', 'Feb'], $decoded['labels']);
        $this->assertSame([4, 0], $decoded['datasets'][0]['data']);
        $this->assertSame([0, 3], $decoded['datasets'][1]['data']);
    }

    public function testHomeworkWeeklyHandlesMissingSubmittedData(): void
    {
        $options = $this->buildOptions('homeworkGivenvsSubmittedWeeklyReportgraph', 'success');
        $options['modelReturns']['homeworksubmittedWeeklyReportGraph'] = false;

        [$output, $thrown] = $this->invoke('homeworkGivenvsSubmittedWeeklyReportgraph', $options);
        $decoded = $this->assertChartResponse($output, $thrown, 'homework weekly missing submitted');
        $this->assertSame(['Mon'], $decoded['labels']);
        $this->assertSame([4], $decoded['datasets'][0]['data']);
        $this->assertSame([0], $decoded['datasets'][1]['data']);
    }

    public function testHomeworkWeeklyIncludesSubmittedOnlyDates(): void
    {
        $options = $this->buildOptions('homeworkGivenvsSubmittedWeeklyReportgraph', 'success');
        $options['modelReturns']['homeworkgivenWeeklyReportGraph'] = [
            ['date' => '2026-06-15', 'issue_books' => 4],
        ];
        $options['modelReturns']['homeworksubmittedWeeklyReportGraph'] = [
            ['date' => '2026-06-16', 'return_books' => 3],
        ];

        [$output, $thrown] = $this->invoke('homeworkGivenvsSubmittedWeeklyReportgraph', $options);
        $decoded = $this->assertChartResponse($output, $thrown, 'homework weekly extra date');
        $this->assertSame(['Mon', 'Tue'], $decoded['labels']);
        $this->assertSame([4, 0], $decoded['datasets'][0]['data']);
        $this->assertSame([0, 3], $decoded['datasets'][1]['data']);
    }

    public function testHomeworkMonthlyHandlesTruthyButEmptyIterable(): void
    {
        $options = $this->buildOptions('homeworkGivenvsSubmittedmonthlyReportgraph', 'success');
        $options['modelReturns']['homeworkgivenMonthlyReportGraph'] = new ArrayObject([]);
        $options['modelReturns']['homeworksubmittedMonthlyReportGraph'] = new ArrayObject([]);

        [$output, $thrown] = $this->invoke('homeworkGivenvsSubmittedmonthlyReportgraph', $options);
        $decoded = $this->assertChartResponse($output, $thrown, 'homework monthly truthy empty iterable');
        $this->assertSame([], $decoded['labels']);
        $this->assertSame([], $decoded['datasets']);
    }

    public function testHomeworkWeeklyHandlesTruthyButEmptyIterable(): void
    {
        $options = $this->buildOptions('homeworkGivenvsSubmittedWeeklyReportgraph', 'success');
        $options['modelReturns']['homeworkgivenWeeklyReportGraph'] = new ArrayObject([]);
        $options['modelReturns']['homeworksubmittedWeeklyReportGraph'] = false;

        [$output, $thrown] = $this->invoke('homeworkGivenvsSubmittedWeeklyReportgraph', $options);
        $decoded = $this->assertChartResponse($output, $thrown, 'homework weekly truthy empty iterable');
        $this->assertSame([], $decoded['labels']);
        $this->assertSame([], $decoded['datasets']);
    }

    public function testProductSellVsBuyMonthlyHandlesExpenseOnlyMonths(): void
    {
        $options = $this->buildOptions('productsellVSbuyBarChartforBranch', 'success');
        $options['modelReturns']['getproductsellMonthlyreport'] = [
            ['month' => 1, 'issue_books' => 8],
        ];
        $options['modelReturns']['getproductbuyMonthlyreport'] = [
            ['month' => 2, 'return_books' => 5],
        ];

        [$output, $thrown] = $this->invoke('productsellVSbuyBarChartforBranch', $options);
        $decoded = $this->assertChartResponse($output, $thrown, 'product monthly expense only');
        $this->assertSame(['Jan', 'Feb'], $decoded['labels']);
        $this->assertEquals([8, 0], $decoded['datasets'][0]['data']);
        $this->assertEquals([0, 5], $decoded['datasets'][1]['data']);
    }

    public function testProductSellVsBuyWeeklyHandlesExpenseOnlyDates(): void
    {
        $options = $this->buildOptions('productsellVSbuyBarChartforweek', 'success');
        $options['modelReturns']['getproductsellWeeklyreport'] = [
            ['date' => '2026-06-15', 'issue_books' => 8],
        ];
        $options['modelReturns']['getproductbuyWeeklyreport'] = [
            ['date' => '2026-06-16', 'return_books' => 5],
        ];

        [$output, $thrown] = $this->invoke('productsellVSbuyBarChartforweek', $options);
        $decoded = $this->assertChartResponse($output, $thrown, 'product weekly expense only');
        $this->assertSame(['Mon', 'Tue'], $decoded['labels']);
        $this->assertEquals([8, 0], $decoded['datasets'][0]['data']);
        $this->assertEquals([0, 5], $decoded['datasets'][1]['data']);
    }

    private function makeController(array $options = []): ReportGraph
    {
        $controller = new ReportGraph();
        $controller->input = new ReportGraphFakeInput($options);
        $controller->objOfJwt = new ReportGraphFakeJwt($options);
        $controller->ReportGraphModel = new ReportGraphFakeModel($options);
        $controller->load = new ReportGraphFakeLoader();
        $controller->db = new ReportGraphFakeDb();
        $controller->session = new ReportGraphFakeSession();
        $controller->form_validation = new ReportGraphFakeFormValidation();
        return $controller;
    }

    private function invoke(string $methodName, array $options): array
    {
        $controller = $this->makeController($options);
        ob_start();
        $thrown = null;
        try {
            $controller->{$methodName}();
        } catch (Throwable $t) {
            $thrown = $t;
        }
        $output = (string) ob_get_clean();
        return [$output, $thrown];
    }

    private function assertChartResponse(string $output, ?Throwable $thrown, string $context): array
    {
        $this->assertNull($thrown, $context . ($thrown ? ': ' . $thrown->getMessage() : ''));
        $this->assertNotSame('', trim($output), $context . ' produced empty output');
        $this->assertJson($output, $context . ' produced invalid JSON');
        $decoded = json_decode($output, true);
        $this->assertIsArray($decoded, $context . ' decoded payload is not array');
        $this->assertArrayHasKey('labels', $decoded);
        $this->assertArrayHasKey('datasets', $decoded);
        return $decoded;
    }

    private function assertErrorResponse(string $output, ?Throwable $thrown, string $context): array
    {
        $this->assertNull($thrown, $context . ($thrown ? ': ' . $thrown->getMessage() : ''));
        $this->assertNotSame('', trim($output), $context . ' produced empty output');
        $this->assertJson($output, $context . ' produced invalid JSON');
        $decoded = json_decode($output, true);
        $this->assertIsArray($decoded, $context . ' decoded payload is not array');
        if (!array_key_exists('status', $decoded) && array_key_exists('Status', $decoded)) {
            $decoded['status'] = $decoded['Status'];
        }
        return $decoded;
    }

    private function assertChartSchema(array $decoded, string $context): void
    {
        $this->assertIsArray($decoded['labels'], $context . ' labels must be array');
        $this->assertIsArray($decoded['datasets'], $context . ' datasets must be array');
        foreach ($decoded['datasets'] as $dataset) {
            $this->assertIsArray($dataset, $context . ' dataset must be array');
            $this->assertArrayHasKey('data', $dataset);
            $this->assertIsArray($dataset['data'], $context . ' dataset data must be array');
            foreach ($dataset['data'] as $value) {
                $this->assertTrue(is_numeric($value), $context . ' values must be numeric');
            }
        }
    }

    private function buildOptions(string $methodName, string $scenario): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['from_date' => '2026-06-01', 'to_date' => '2026-06-30'],
            'jwtData' => $scenario === 'invalidBranch'
                ? ['role' => 'employee', 'ID' => 99, 'branchID' => 0]
                : ['role' => 'school', 'ID' => 1, 'branchID' => 1],
            'modelReturns' => $this->modelReturnsFor($methodName, $scenario),
        ];
    }

    private function modelReturnsFor(string $methodName, string $scenario): array
    {
        return match ($methodName) {
            'frontOfficeEnquiryReport' => ['frontOfficeEnquiryReport' => $this->graphDataForScenario('daily', $scenario)],
            'frontOfficeVisitorReport' => ['frontOfficeVisitorReport' => $this->graphDataForScenario('daily', $scenario)],
            'feesCollectionReport' => ['feesCollectionReport' => $this->graphDataForScenario('monthlyTotal', $scenario)],
            'feesCollectionReportWeeklyReport' => ['feesCollectionReportWeeklyReport' => $this->graphDataForScenario('daily', $scenario)],
            'IncomeReportgraph' => ['incomeexpensemonthlyReport' => $this->graphDataForScenario('monthlyTotal', $scenario)],
            'IncomeweeklyReportgraph' => ['incomeexpenseweeklyReport' => $this->graphDataForScenario('daily', $scenario)],
            'ExpenseReportgraph' => ['incomeexpensemonthlyReport' => $this->graphDataForScenario('monthlyTotal', $scenario)],
            'expenseweeklyReportgraph' => ['incomeexpenseweeklyReport' => $this->graphDataForScenario('daily', $scenario)],
            'studentcompletedReportgraph' => ['studentadmissionReport' => $this->graphDataForScenario('monthlyTotal', $scenario)],
            'studentpendingReportgraph' => ['studentadmissionReport' => $this->graphDataForScenario('monthlyTotal', $scenario)],
            'monthlyPayroleReportgraph' => ['staffmonthlypayroleReport' => $this->graphDataForScenario('monthlyTotal', $scenario)],
            'staffPresentvsAbsentmonthlyReportgraph' => [
                'getpermanentstaffPresentAbsentData' => $this->graphDataForScenario('staffPermanent', $scenario),
                'getnonpermanentstaffPresentAbsentData' => $this->graphDataForScenario('staffNonPermanent', $scenario),
            ],
            'libraryIssuevsReturnmonthlyReportgraph' => ['issuebookmonthlyReport' => $this->graphDataForScenario('monthlyVs', $scenario)],
            'libraryIssuevsReturnWeeklyReportgraph' => ['issuebookweeklyReport' => $this->graphDataForScenario('weeklyVs', $scenario)],
            'homeworkGivenvsSubmittedmonthlyReportgraph' => [
                'homeworkgivenMonthlyReportGraph' => $this->graphDataForScenario('homeworkMonthlyGiven', $scenario),
                'homeworksubmittedMonthlyReportGraph' => $this->graphDataForScenario('homeworkMonthlySubmitted', $scenario),
            ],
            'homeworkGivenvsSubmittedWeeklyReportgraph' => [
                'homeworkgivenWeeklyReportGraph' => $this->graphDataForScenario('homeworkWeeklyGiven', $scenario),
                'homeworksubmittedWeeklyReportGraph' => $this->graphDataForScenario('homeworkWeeklySubmitted', $scenario),
            ],
            'studentPresentvsAbsentmonthlyReportgraph' => ['studentpresentabsentMonthlyGraph' => $this->graphDataForScenario('monthlyVs', $scenario)],
            'studentPresentvsAbsentweeklyReportgraph' => ['studentpresentabsentWeeklyGraph' => $this->graphDataForScenario('weeklyVs', $scenario)],
            'noticeStaffvsStudentmonthlyReportgraph' => ['getnoticeMonthlyReport' => $this->graphDataForScenario('monthlyVs', $scenario)],
            'noticeStaffvsStudentweeklyReportgraph' => ['getnoticeWeeklyReport' => $this->graphDataForScenario('weeklyVs', $scenario)],
            'transportMonthlyReportgraph' => ['transportmonthlyreport' => $this->graphDataForScenario('monthlyTotal', $scenario)],
            'transportweeklyReportgraph' => ['transportweeklyReport' => $this->graphDataForScenario('daily', $scenario)],
            'storesellvsbuymonthlyReportgraph' => ['studentadmissionReport' => $this->graphDataForScenario('monthlyTotal', $scenario)],
            'examMonthlyReportgraph' => ['exammonthlyreport' => $this->graphDataForScenario('monthlyTotal', $scenario)],
            'examweeklyReportgraph' => ['examweeklyReport' => $this->graphDataForScenario('daily', $scenario)],
            'productsellVSbuyBarChartforBranch' => [
                'getproductsellMonthlyreport' => $this->graphDataForScenario('productMonthlySell', $scenario),
                'getproductbuyMonthlyreport' => $this->graphDataForScenario('productMonthlyBuy', $scenario),
            ],
            'productsellVSbuyBarChartforweek' => [
                'getproductsellWeeklyreport' => $this->graphDataForScenario('productWeeklySell', $scenario),
                'getproductbuyWeeklyreport' => $this->graphDataForScenario('productWeeklyBuy', $scenario),
            ],
            default => [],
        };
    }

    private function graphDataForScenario(string $type, string $scenario)
    {
        if ($scenario === 'empty' || $scenario === 'invalidBranch') {
            return match ($type) {
                'staffPermanent', 'staffNonPermanent' => [],
                'productMonthlySell', 'productMonthlyBuy', 'productWeeklySell', 'productWeeklyBuy' => [],
                default => false,
            };
        }

        if ($scenario === 'null') {
            return match ($type) {
                'staffPermanent', 'staffNonPermanent' => [],
                default => null,
            };
        }

        return match ($type) {
            'daily' => [['date' => '2026-06-15', 'admission_enquiry' => 5]],
            'monthlyTotal' => [['month' => 1, 'total_amnount' => 1500]],
            'monthlyVs' => [['month' => 1, 'issue_books' => 6, 'return_books' => 2]],
            'weeklyVs' => [['date' => '2026-06-15', 'issue_books' => 6, 'return_books' => 2]],
            'staffPermanent' => [['month' => 1, 'issue_books' => 7, 'return_books' => 1]],
            'staffNonPermanent' => [['month' => 1, 'issue_books' => 3, 'return_books' => 2]],
            'homeworkMonthlyGiven' => [['month' => 1, 'issue_books' => 4]],
            'homeworkMonthlySubmitted' => [['month' => 1, 'return_books' => 2]],
            'homeworkWeeklyGiven' => [['date' => '2026-06-15', 'issue_books' => 4]],
            'homeworkWeeklySubmitted' => [['date' => '2026-06-15', 'return_books' => 2]],
            'productMonthlySell' => [['month' => 1, 'issue_books' => 8]],
            'productMonthlyBuy' => [['month' => 1, 'return_books' => 5]],
            'productWeeklySell' => [['date' => '2026-06-15', 'issue_books' => 8]],
            'productWeeklyBuy' => [['date' => '2026-06-15', 'return_books' => 5]],
            default => false,
        };
    }

    private static function methodConfig(): array
    {
        return [
            'frontOfficeEnquiryReport' => true,
            'frontOfficeVisitorReport' => true,
            'feesCollectionReport' => true,
            'feesCollectionReportWeeklyReport' => true,
            'IncomeReportgraph' => true,
            'IncomeweeklyReportgraph' => true,
            'ExpenseReportgraph' => true,
            'expenseweeklyReportgraph' => true,
            'studentcompletedReportgraph' => true,
            'studentpendingReportgraph' => true,
            'monthlyPayroleReportgraph' => true,
            'staffPresentvsAbsentmonthlyReportgraph' => true,
            'libraryIssuevsReturnmonthlyReportgraph' => true,
            'libraryIssuevsReturnWeeklyReportgraph' => true,
            'homeworkGivenvsSubmittedmonthlyReportgraph' => true,
            'homeworkGivenvsSubmittedWeeklyReportgraph' => true,
            'studentPresentvsAbsentmonthlyReportgraph' => true,
            'studentPresentvsAbsentweeklyReportgraph' => true,
            'noticeStaffvsStudentmonthlyReportgraph' => true,
            'noticeStaffvsStudentweeklyReportgraph' => true,
            'transportMonthlyReportgraph' => true,
            'transportweeklyReportgraph' => true,
            'storesellvsbuymonthlyReportgraph' => true,
            'examMonthlyReportgraph' => true,
            'examweeklyReportgraph' => true,
            'productsellVSbuyBarChartforBranch' => true,
            'productsellVSbuyBarChartforweek' => true,
        ];
    }
}

final class ReportGraphFakeInput
{
    private array $options;

    public function __construct(array $options)
    {
        $this->options = $options;
    }

    public function server(string $key)
    {
        return $this->options['server'][$key] ?? null;
    }

    public function request_headers(): array
    {
        return $this->options['headers'] ?? [];
    }

    public function get(?string $key = null)
    {
        $get = $this->options['get'] ?? [];
        return $key === null ? $get : ($get[$key] ?? null);
    }
}

final class ReportGraphFakeJwt
{
    private array $options;

    public function __construct(array $options)
    {
        $this->options = $options;
    }

    public function DecodeToken($token): array
    {
        if (!empty($this->options['jwtThrows'])) {
            throw new Exception('Invalid token');
        }
        return $this->options['jwtData'] ?? ['role' => 'school', 'ID' => 1, 'branchID' => 1];
    }
}

final class ReportGraphFakeModel
{
    private array $options;

    public function __construct(array $options)
    {
        $this->options = $options;
    }

    public function __call(string $name, array $args)
    {
        if (!empty($this->options['throwModel'])) {
            throw new Exception('DB exception');
        }

        return $this->options['modelReturns'][$name] ?? false;
    }
}

final class ReportGraphFakeLoader
{
    public function model(string $name): void {}
    public function helper(string $name): void {}
    public function library(string $name, array $params = []): void {}
}

final class ReportGraphFakeDb
{
    public function select(...$args): self { return $this; }
    public function where(...$args): self { return $this; }
    public function join(...$args): self { return $this; }
    public function group_by(...$args): self { return $this; }
    public function order_by(...$args): self { return $this; }
    public function get(...$args): self { return $this; }
    public function row(): object { return (object) []; }
    public function result(): array { return []; }
    public function num_rows(): int { return 0; }
}

final class ReportGraphFakeSession
{
}

final class ReportGraphFakeFormValidation
{
}
