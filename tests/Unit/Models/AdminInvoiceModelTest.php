<?php
declare(strict_types=1);

require_once __DIR__ . '/../../Support/BaseModelTestCase.php';
require_once __DIR__ . '/../../Support/MockFactories/AdminInvoiceModelDbFactory.php';
require_once APPPATH . 'models/AdminInvoiceModel.php';

final class AdminInvoiceModelTest extends BaseModelTestCase
{
    public function testConstructLoadsDatabaseConnection(): void
    {
        [$model, $db, $loader] = $this->makeModel();

        $this->assertInstanceOf(AdminInvoiceModel::class, $model);
        $this->assertSame($db, $model->db);
        $this->assertSame(1, $loader->databaseCalls);
    }

    public function testFetchPayingMonthlyPaymentsReturnsRecords(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'result_array' => [
                    ['id' => 10, 'month' => 'April', 'amount' => '5000'],
                ],
            ],
        ]);

        $result = $model->fetchPayingMonthlyPayments(1, 10);

        $this->assertSame([
            ['id' => 10, 'month' => 'April', 'amount' => '5000'],
        ], $result);
        $this->assertCallSequence($db, ['select', 'from', 'where', 'get']);
    }

    public function testFetchPayingMonthlyPaymentsReturnsEmptyArray(): void
    {
        [$model] = $this->makeModel([
            'get' => ['result_array' => []],
        ]);

        $this->assertSame([], $model->fetchPayingMonthlyPayments(1, 999));
    }

    public function testFetchPayingMonthlyPaymentsReturnsNullWhenResultArrayIsNull(): void
    {
        [$model] = $this->makeModel([
            'get' => ['result_array' => null],
        ]);

        $this->assertNull($model->fetchPayingMonthlyPayments(1, 10));
    }

    public function testFetchPayingMonthlyPaymentsPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'monthly payments failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('monthly payments failed');

        $model->fetchPayingMonthlyPayments(1, 10);
    }

    public function testFetchAdminTableReturnsRecords(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'result_array' => [
                    ['id' => 3, 'state_name' => 'Gujarat', 'state_code' => 'GJ'],
                    ['id' => 3, 'state_name' => 'Gujarat', 'state_code' => 'GJ'],
                ],
            ],
        ]);

        $result = $model->fetchAdminTable(3);

        $this->assertCount(2, $result);
        $this->assertSame('Gujarat', $result[0]['state_name']);
        $this->assertCallSequence($db, ['select', 'from', 'where', 'join', 'get']);
    }

    public function testFetchAdminTableReturnsEmptyArray(): void
    {
        [$model] = $this->makeModel([
            'get' => ['result_array' => []],
        ]);

        $this->assertSame([], $model->fetchAdminTable(0));
    }

    public function testFetchAdminTableReturnsNullWhenResultArrayIsNull(): void
    {
        [$model] = $this->makeModel([
            'get' => ['result_array' => null],
        ]);

        $this->assertNull($model->fetchAdminTable(0));
    }

    public function testFetchAdminTablePropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'admin table failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('admin table failed');

        $model->fetchAdminTable(3);
    }

    public function testGetbuyerDetailsReturnsRecords(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'result_array' => [
                    ['fk_branchID' => 8, 'state_name' => 'Maharashtra', 'state_code' => 'MH'],
                ],
            ],
        ]);

        $result = $model->getbuyerDetails(8);

        $this->assertSame([
            ['fk_branchID' => 8, 'state_name' => 'Maharashtra', 'state_code' => 'MH'],
        ], $result);
        $this->assertCallSequence($db, ['select', 'from', 'where', 'join', 'get']);
    }

    public function testGetbuyerDetailsReturnsEmptyArray(): void
    {
        [$model] = $this->makeModel([
            'get' => ['result_array' => []],
        ]);

        $this->assertSame([], $model->getbuyerDetails(0));
    }

    public function testGetbuyerDetailsReturnsNullWhenResultArrayIsNull(): void
    {
        [$model] = $this->makeModel([
            'get' => ['result_array' => null],
        ]);

        $this->assertNull($model->getbuyerDetails(0));
    }

    public function testGetbuyerDetailsPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'buyer details failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('buyer details failed');

        $model->getbuyerDetails(8);
    }

    public function testFetchMonthlyPaymentsInvoiceTableReturnsInvoices(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'result_array' => [
                    ['fk_paying_monthly_id' => 20, 'amount' => '1200'],
                    ['fk_paying_monthly_id' => 20, 'amount' => '800'],
                ],
            ],
        ]);

        $result = $model->fetchMonthlyPaymentsInvoiceTable(20);

        $this->assertCount(2, $result);
        $this->assertSame('1200', $result[0]['amount']);
        $this->assertCallSequence($db, ['select', 'from', 'where', 'get']);
    }

    public function testFetchMonthlyPaymentsInvoiceTableReturnsEmptyArray(): void
    {
        [$model] = $this->makeModel([
            'get' => ['result_array' => []],
        ]);

        $this->assertSame([], $model->fetchMonthlyPaymentsInvoiceTable(0));
    }

    public function testFetchMonthlyPaymentsInvoiceTableReturnsNullWhenResultArrayIsNull(): void
    {
        [$model] = $this->makeModel([
            'get' => ['result_array' => null],
        ]);

        $this->assertNull($model->fetchMonthlyPaymentsInvoiceTable(0));
    }

    public function testFetchMonthlyPaymentsInvoiceTablePropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'invoice table failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('invoice table failed');

        $model->fetchMonthlyPaymentsInvoiceTable(20);
    }

    private function makeModel(array $dbConfig = []): array
    {
        return $this->instantiateModel(AdminInvoiceModel::class, AdminInvoiceModelDbFactory::make($dbConfig));
    }

    private function assertCallSequence(AdminInvoiceModelQueryBuilderDouble $db, array $expectedMethods): void
    {
        $actualMethods = array_map(static fn (array $call): string => $call['method'], $db->calls);
        $this->assertSame($expectedMethods, $actualMethods);
    }
}
