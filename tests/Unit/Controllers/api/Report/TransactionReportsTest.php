<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../Support/BaseReportControllerTest.php';
require_once APPPATH . 'controllers/api/report/TransactionReports.php';

final class TransactionReportsTest extends BaseReportControllerTest
{
    public function testIndexReturnsTransportTransactionReport(): void
    {
        [$decoded, , $status] = $this->invokeReport(TransactionReports::class, 'index', [
            'jwtData' => ['role' => 'admin', 'ID' => 10, 'branchID' => 91],
            'FeesCollectionModel_callbacks' => [
                'getFeesMasterPaidGroupTransportReports' => static function ($branchID) {
                    \PHPUnit\Framework\Assert::assertSame(91, $branchID);

                    return [['fees_receipt_id' => 9, 'receipt_no' => 'R-1']];
                },
            ],
            'FeesCollectionModel' => [
                'geTransportPaid' => [['route_name' => 'A1']],
            ],
        ]);

        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(1, $decoded['data'][0]['index']);
        $this->assertSame('A1', $decoded['data'][0]['details'][0]['route_name']);
    }

    public function testIndexHandlesEmptyInvalidMethodAndException(): void
    {
        [$decoded, , $status] = $this->invokeReport(TransactionReports::class, 'index', [
            'FeesCollectionModel' => ['getFeesMasterPaidGroupTransportReports' => []],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);

        [$decoded, , $status] = $this->invokeReport(TransactionReports::class, 'index', [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame(BAD_REQUEST, $decoded['message']);

        [$decoded, , $status] = $this->invokeReport(TransactionReports::class, 'index', [
            'jwtExceptionMessage' => 'bad token',
        ]);
        $this->assertSame(401, $status);
        $this->assertFalse($decoded['status']);
        $this->assertSame('bad token', $decoded['message']);
    }

    public function testGetTransRepoortReturnsDataAndException(): void
    {
        [$decoded, , $status] = $this->invokeReport(TransactionReports::class, 'getTransRepoort', [
            'jwtData' => ['role' => 'admin', 'ID' => 10, 'branchID' => 88],
            'FeesCollectionModel_callbacks' => [
                'getTransRepoort' => static function ($branchID) {
                    \PHPUnit\Framework\Assert::assertSame(88, $branchID);

                    return [['mode' => 'bank', 'amount' => 500]];
                },
            ],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame('bank', $decoded[0]['mode']);

        [$decoded, , $status] = $this->invokeReport(TransactionReports::class, 'getTransRepoort', [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame(BAD_REQUEST, $decoded['message']);

        [$decoded, , $status] = $this->invokeReport(TransactionReports::class, 'getTransRepoort', [
            'FeesCollectionModel_throws' => ['getTransRepoort' => 'transaction db failed'],
        ]);
        $this->assertSame(401, $status);
        $this->assertFalse($decoded['status']);
        $this->assertSame('transaction db failed', $decoded['message']);
    }
}
