<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../Support/BaseReportControllerTest.php';
require_once APPPATH . 'controllers/api/report/IncomeExpenseReports.php';

final class IncomeExpenseReportsTest extends BaseReportControllerTest
{
    public function testIndexReturnsIncomeExpenseSummary(): void
    {
        [$decoded, , $status] = $this->invokeReport(IncomeExpenseReports::class, 'index', [
            'jwtData' => ['role' => 'admin', 'ID' => 10, 'branchID' => 28],
            'ReportModel_callbacks' => [
                'getTransactionReports' => static function ($branchID, $sessionId, $duration) {
                    \PHPUnit\Framework\Assert::assertSame(28, $branchID);
                    \PHPUnit\Framework\Assert::assertNull($sessionId);
                    \PHPUnit\Framework\Assert::assertNull($duration);

                    return [['voucher_no' => 'TXN-1']];
                },
            ],
            'ReportModel' => [
                'getTransactionCredit' => [['total_credit' => 1500]],
                'getTransactionDebit' => [['total_debit' => 500]],
            ],
        ]);

        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('1,500.00', $decoded['total_credit']);
        $this->assertSame('500.00', $decoded['total_debit']);
    }

    public function testIndexHandlesEmptyInvalidMethodAndException(): void
    {
        [$decoded, , $status] = $this->invokeReport(IncomeExpenseReports::class, 'index', [
            'ReportModel' => [
                'getTransactionReports' => [],
                'getTransactionCredit' => [['total_credit' => 0]],
                'getTransactionDebit' => [['total_debit' => 0]],
            ],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);

        [$decoded, , $status] = $this->invokeReport(IncomeExpenseReports::class, 'index', [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame(BAD_REQUEST, $decoded['message']);

        [$decoded, , $status] = $this->invokeReport(IncomeExpenseReports::class, 'index', [
            'ReportModel_throws' => ['getTransactionReports' => 'income expense failed'],
        ]);
        $this->assertSame(401, $status);
        $this->assertFalse($decoded['status']);
        $this->assertSame('income expense failed', $decoded['message']);
    }
}
