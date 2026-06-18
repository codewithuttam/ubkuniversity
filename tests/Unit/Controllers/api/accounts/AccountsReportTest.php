<?php
declare(strict_types=1);

require_once __DIR__ . '/AccountsControllerTestBase.php';
require_once APPPATH . 'controllers/api/accounts/AccountsReport.php';

final class AccountsReportTest extends AccountsControllerTestBase
{
    public static function methodProvider(): array
    {
        return [
            ['trialBalance'],
            ['ledgerStatement'],
            ['profitLoss'],
            ['balanceSheet'],
            ['dayBook'],
            ['cashBook'],
            ['bankBook'],
        ];
    }

    public function testConstructorLoadsService(): void
    {
        $controller = $this->makeController(AccountsReport::class, $this->options());
        $this->assertInstanceOf(AccountsReport::class, $controller);
        $this->assertNotNull($controller->AccountsReportModel);
        $this->assertNotNull($controller->accountsreportservice);
    }

    /**
     * @dataProvider methodProvider
     */
    public function testSuccessForEachReportMethod(string $method): void
    {
        [$output, $thrown] = $this->invokeController($this->makeController(AccountsReport::class, $this->options()), $method);
        $decoded = $this->assertJsonResponse($output, $thrown, $method . ' success');
        $this->assertTrue($decoded['status']);
    }

    /**
     * @dataProvider methodProvider
     */
    public function testInvalidRequestForEachReportMethod(string $method): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        [$output, $thrown] = $this->invokeController($this->makeController(AccountsReport::class, $options), $method);
        $decoded = $this->assertJsonResponse($output, $thrown, $method . ' invalid request');
        $this->assertSame(400, $decoded['status']);
    }

    /**
     * @dataProvider methodProvider
     */
    public function testUnauthorizedForEachReportMethod(string $method): void
    {
        $options = $this->options();
        $options['jwtExceptionMessage'] = 'Unauthorized';
        [$output, $thrown] = $this->invokeController($this->makeController(AccountsReport::class, $options), $method);
        $decoded = $this->assertJsonResponse($output, $thrown, $method . ' unauthorized');
        $this->assertFalse($decoded['status']);
    }

    public function testLedgerStatementRequiresLedgerId(): void
    {
        $options = $this->options();
        unset($options['get']['ledger_id']);
        [$output, $thrown] = $this->invokeController($this->makeController(AccountsReport::class, $options), 'ledgerStatement');
        $decoded = $this->assertJsonResponse($output, $thrown, 'ledgerStatement missing ledger');
        $this->assertFalse($decoded['status']);
    }

    public function testBalanceSheetRequiresValidDate(): void
    {
        $options = $this->options();
        $options['get'] = ['as_on_date' => '2026/01/01'];
        [$output, $thrown] = $this->invokeController($this->makeController(AccountsReport::class, $options), 'balanceSheet');
        $decoded = $this->assertJsonResponse($output, $thrown, 'balanceSheet invalid date');
        $this->assertFalse($decoded['status']);
    }

    public function testDayBookUsesDefaultsForInvalidPageInputs(): void
    {
        $options = $this->options();
        $options['get']['page'] = 'abc';
        $options['get']['per_page'] = 0;
        [$output, $thrown] = $this->invokeController($this->makeController(AccountsReport::class, $options), 'dayBook');
        $decoded = $this->assertJsonResponse($output, $thrown, 'dayBook default pagination');
        $this->assertTrue($decoded['status']);
    }

    public function testDayBookRejectsInvalidVoucherType(): void
    {
        $options = $this->options();
        $options['get']['voucher_type'] = 'Bad';
        [$output, $thrown] = $this->invokeController($this->makeController(AccountsReport::class, $options), 'dayBook');
        $decoded = $this->assertJsonResponse($output, $thrown, 'dayBook invalid voucher');
        $this->assertFalse($decoded['status']);
    }

    public function testServiceExceptionsBecomeFailedJson(): void
    {
        $options = $this->options();
        $options['accountsreportservice_throws'] = ['getProfitAndLoss' => 'db failed'];
        [$output, $thrown] = $this->invokeController($this->makeController(AccountsReport::class, $options), 'profitLoss');
        $decoded = $this->assertJsonResponse($output, $thrown, 'profitLoss exception');
        $this->assertFalse($decoded['status']);
        $this->assertSame('db failed', $decoded['message']);
    }

    private function options(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => [
                'from_date' => '2026-01-01',
                'to_date' => '2026-01-31',
                'as_on_date' => '2026-01-31',
                'ledger_id' => '5',
                'page' => '2',
                'per_page' => '25',
                'voucher_type' => 'Receipt',
                'search' => 'cash',
            ],
            'jwtData' => ['role' => 'school', 'ID' => 4, 'branchID' => 4],
            'AccountsReportModel' => [],
            'accountsreportservice_returns' => [
                'getTrialBalance' => ['rows' => [['ledger' => 'Cash']]],
                'getLedgerStatement' => ['rows' => [['voucher' => 'R-1']]],
                'getProfitAndLoss' => ['income' => 1000, 'expense' => 700],
                'getBalanceSheet' => ['assets' => 5000],
                'getDayBook' => ['rows' => [['voucher_type' => 'Receipt']]],
                'getCashBook' => ['rows' => [['amount' => 100]]],
                'getBankBook' => ['rows' => [['amount' => 200]]],
            ],
        ];
    }
}
