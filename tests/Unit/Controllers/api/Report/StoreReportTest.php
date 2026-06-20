<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../Support/BaseReportControllerTest.php';
require_once APPPATH . 'controllers/api/report/StoreReport.php';

final class StoreReportTest extends BaseReportControllerTest
{
    public function testStockReportReturnsInventoryData(): void
    {
        [$decoded, , $status] = $this->invokeReport(StoreReport::class, 'stock_report', [
            'jwtData' => ['role' => 'admin', 'ID' => 10, 'branchID' => 22],
            'get' => ['product_id' => 9, 'duration' => ['2026-06-01', '2026-06-20']],
            'StoreModel_callbacks' => [
                'getStockLedgerReport' => static function ($branchID, $productId, $duration) {
                    \PHPUnit\Framework\Assert::assertSame(22, $branchID);
                    \PHPUnit\Framework\Assert::assertSame(9, $productId);
                    \PHPUnit\Framework\Assert::assertSame(['2026-06-01', '2026-06-20'], $duration);

                    return [['product_name' => 'Notebook', 'qty' => 12]];
                },
            ],
        ]);

        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Notebook', $decoded['data'][0]['product_name']);
    }

    public function testStockReportHandlesEmptyInvalidMethodAndException(): void
    {
        [$decoded, , $status] = $this->invokeReport(StoreReport::class, 'stock_report', [
            'StoreModel' => ['getStockLedgerReport' => []],
        ]);
        $this->assertSame(200, $status);
        $this->assertFalse($decoded['Status']);
        $this->assertSame('No stock report found.', $decoded['message']);

        [$decoded, , $status] = $this->invokeReport(StoreReport::class, 'stock_report', [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame(BAD_REQUEST, $decoded['message']);

        [$decoded, , $status] = $this->invokeReport(StoreReport::class, 'stock_report', [
            'StoreModel_throws' => ['getStockLedgerReport' => 'stock db failed'],
        ]);
        $this->assertSame(401, $status);
        $this->assertFalse($decoded['Status']);
        $this->assertSame('stock db failed', $decoded['message']);
    }
}
