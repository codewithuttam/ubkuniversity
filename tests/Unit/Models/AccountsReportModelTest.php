<?php
declare(strict_types=1);

require_once __DIR__ . '/../../Support/BaseModelTestCase.php';
require_once __DIR__ . '/../../Support/MockFactories/AccountsReportModelDbFactory.php';
require_once APPPATH . 'models/AccountsReportModel.php';

final class AccountsReportModelTest extends BaseModelTestCase
{
    public function testConstructLoadsDatabaseConnection(): void
    {
        [$model, $db, $loader] = $this->makeModel();

        $this->assertInstanceOf(AccountsReportModel::class, $model);
        $this->assertSame($db, $model->db);
        $this->assertSame(1, $loader->databaseCalls);
    }

    public function testGetActiveAcademicYearReturnsArrayWhenFound(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => ['row_array' => ['id' => 1, 'title' => '2026-27', 'status' => 'Active']],
        ]);

        $result = $model->getActiveAcademicYear();

        $this->assertSame(['id' => 1, 'title' => '2026-27', 'status' => 'Active'], $result);
        $this->assertCallSequence($db, ['select', 'from', 'where', 'order_by', 'get']);
    }

    public function testGetActiveAcademicYearReturnsEmptyArrayWhenNoRowFound(): void
    {
        [$model] = $this->makeModel([
            'get' => ['row_array' => []],
        ]);

        $this->assertSame([], $model->getActiveAcademicYear());
    }

    public function testGetActiveAcademicYearReturnsNullForNullResponse(): void
    {
        [$model] = $this->makeModel([
            'get' => ['row_array' => null],
        ]);

        $this->assertNull($model->getActiveAcademicYear());
    }

    public function testGetActiveAcademicYearPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'academic year failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('academic year failed');

        $model->getActiveAcademicYear();
    }

    public function testGetLedgerByIdReturnsLedgerData(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => ['row_array' => ['id' => 10, 'name' => 'Cash', 'group_name' => 'Assets', 'group_nature' => 'Dr']],
        ]);

        $result = $model->getLedgerById(1, 10);

        $this->assertSame(['id' => 10, 'name' => 'Cash', 'group_name' => 'Assets', 'group_nature' => 'Dr'], $result);
        $this->assertCallSequence($db, ['select', 'from', 'join', 'where', 'get']);
    }

    public function testGetLedgerByIdReturnsEmptyArrayWhenLedgerNotFound(): void
    {
        [$model] = $this->makeModel([
            'get' => ['row_array' => []],
        ]);

        $this->assertSame([], $model->getLedgerById(1, 999));
    }

    public function testGetLedgerByIdReturnsNullForNullResponse(): void
    {
        [$model] = $this->makeModel([
            'get' => ['row_array' => null],
        ]);

        $this->assertNull($model->getLedgerById(1, 0));
    }

    public function testGetLedgerByIdPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'ledger lookup failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('ledger lookup failed');

        $model->getLedgerById(1, 5);
    }

    public function testGetLedgerOpeningNetBalanceReturnsDebitNetBalance(): void
    {
        [$model, $db] = $this->makeModel([
            'get_sequence' => [
                ['row_array' => ['opening_balance' => 100, 'opening_balance_type' => 'Dr']],
                ['row_array' => ['debit_total' => 70, 'credit_total' => 30]],
            ],
        ]);

        $result = $model->getLedgerOpeningNetBalance(1, 9, '2026-04-01');

        $this->assertSame(140.0, $result);
        $this->assertCallSequence($db, [
            'select', 'from', 'where', 'get',
            'select', 'select', 'from', 'join', 'where', 'where', 'get',
        ]);
    }

    public function testGetLedgerOpeningNetBalanceReturnsCreditNetBalance(): void
    {
        [$model] = $this->makeModel([
            'get_sequence' => [
                ['row_array' => ['opening_balance' => 250, 'opening_balance_type' => 'Cr']],
                ['row_array' => ['debit_total' => 40, 'credit_total' => 60]],
            ],
        ]);

        $this->assertSame(-270.0, $model->getLedgerOpeningNetBalance(1, 9, '2026-04-01'));
    }

    public function testGetLedgerOpeningNetBalanceReturnsZeroWhenNoOpeningOrEntriesExist(): void
    {
        [$model] = $this->makeModel([
            'get_sequence' => [
                ['row_array' => []],
                ['row_array' => []],
            ],
        ]);

        $this->assertSame(0.0, $model->getLedgerOpeningNetBalance(1, 0, '2026-04-01'));
    }

    public function testGetLedgerOpeningNetBalanceHandlesNullDatabaseRows(): void
    {
        [$model] = $this->makeModel([
            'get_sequence' => [
                ['row_array' => null],
                ['row_array' => null],
            ],
        ]);

        $this->assertSame(0.0, $model->getLedgerOpeningNetBalance(1, 7, '2026-04-01'));
    }

    public function testGetLedgerOpeningNetBalancePropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'opening balance failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('opening balance failed');

        $model->getLedgerOpeningNetBalance(1, 2, '2026-04-01');
    }

    public function testGetLedgerEntriesReturnsMultipleEntries(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'result_array' => [
                    ['voucher_id' => 1, 'entry_id' => 10],
                    ['voucher_id' => 2, 'entry_id' => 11],
                ],
            ],
        ]);

        $result = $model->getLedgerEntries(1, 5, '2026-04-01', '2026-04-30');

        $this->assertCount(2, $result);
        $this->assertCallSequence($db, ['select', 'from', 'join', 'where', 'where', 'where', 'order_by', 'order_by', 'order_by', 'get']);
    }

    public function testGetLedgerEntriesReturnsEmptyArrayWhenNoEntriesFound(): void
    {
        [$model] = $this->makeModel([
            'get' => ['result_array' => []],
        ]);

        $this->assertSame([], $model->getLedgerEntries(1, 0, '2026-04-01', '2026-04-30'));
    }

    public function testGetLedgerEntriesPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'ledger entries failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('ledger entries failed');

        $model->getLedgerEntries(1, 5, '2026-04-01', '2026-04-30');
    }

    public function testGetTrialBalanceTotalsReturnsDebitAndCreditTotals(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'result_array' => [
                    ['ledger_id' => 1, 'debit_total' => 120, 'credit_total' => 20],
                    ['ledger_id' => 2, 'debit_total' => 0, 'credit_total' => 100],
                ],
            ],
        ]);

        $result = $model->getTrialBalanceTotals(1, '2026-04-01', '2026-04-30');

        $this->assertCount(2, $result);
        $this->assertCallSequence($db, [
            'select', 'select', 'select', 'from', 'join', 'join', 'join',
            'group_start', 'where', 'or_group_start', 'where', 'where', 'group_end', 'group_end',
            'group_by', 'order_by', 'get',
        ]);
    }

    public function testGetTrialBalanceTotalsReturnsEmptyArrayWhenNoRecordsFound(): void
    {
        [$model] = $this->makeModel([
            'get' => ['result_array' => []],
        ]);

        $this->assertSame([], $model->getTrialBalanceTotals(1, '2026-04-01', '2026-04-30'));
    }

    public function testGetTrialBalanceTotalsPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'trial balance failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('trial balance failed');

        $model->getTrialBalanceTotals(1, '2026-04-01', '2026-04-30');
    }

    public function testCountVouchersReturnsCount(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => ['row_array' => ['total_rows' => 7]],
        ]);

        $result = $model->countVouchers(1, '2026-04-01', '2026-04-30', 'Journal', 'ABC');

        $this->assertSame(7, $result);
        $this->assertCallSequence($db, [
            'from', 'where', 'where', 'where', 'group_start', 'like', 'or_like', 'group_end', 'select', 'get',
        ]);
    }

    public function testCountVouchersReturnsZeroForEmptyAndNullRows(): void
    {
        [$model1] = $this->makeModel([
            'get' => ['row_array' => []],
        ]);
        $this->assertSame(0, $model1->countVouchers(1, '2026-04-01', '2026-04-30', null, null));

        [$model2] = $this->makeModel([
            'get' => ['row_array' => null],
        ]);
        $this->assertSame(0, $model2->countVouchers(1, '2026-04-01', '2026-04-30', null, null));
    }

    public function testCountVouchersPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'count vouchers failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('count vouchers failed');

        $model->countVouchers(1, '2026-04-01', '2026-04-30', null, null);
    }

    public function testGetVouchersReturnsPaginatedVoucherList(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'result_array' => [
                    ['id' => 1, 'voucher_no' => 'JV-1'],
                    ['id' => 2, 'voucher_no' => 'JV-2'],
                ],
            ],
        ]);

        $result = $model->getVouchers(1, '2026-04-01', '2026-04-30', 'Payment', 'cash', 20, 40);

        $this->assertCount(2, $result);
        $this->assertCallSequence($db, [
            'from', 'where', 'where', 'where', 'group_start', 'like', 'or_like', 'group_end',
            'select', 'order_by', 'order_by', 'limit', 'get',
        ]);
    }

    public function testGetVouchersReturnsEmptyArrayWhenNoVouchersFound(): void
    {
        [$model] = $this->makeModel([
            'get' => ['result_array' => []],
        ]);

        $this->assertSame([], $model->getVouchers(1, '2026-04-01', '2026-04-30', null, null, 10, 0));
    }

    public function testGetVouchersPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'get vouchers failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('get vouchers failed');

        $model->getVouchers(1, '2026-04-01', '2026-04-30', null, null, 10, 0);
    }

    public function testGetVoucherEntriesByVoucherIdsReturnsEntriesForFilteredIds(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'result_array' => [
                    ['voucher_id' => 2, 'ledger_name' => 'Cash'],
                    ['voucher_id' => 5, 'ledger_name' => 'Bank'],
                ],
            ],
        ]);

        $result = $model->getVoucherEntriesByVoucherIds(1, [0, 2, -1, 5]);

        $this->assertCount(2, $result);
        $this->assertSame(['where_in', ['ve.voucher_id', [2, 5]]], [$db->calls[3]['method'], $db->calls[3]['args']]);
    }

    public function testGetVoucherEntriesByVoucherIdsReturnsEmptyArrayWithoutQueryForEmptyIds(): void
    {
        [$model, $db] = $this->makeModel();

        $this->assertSame([], $model->getVoucherEntriesByVoucherIds(1, [0, -1, '']));
        $this->assertSame([], $db->calls);
    }

    public function testGetVoucherEntriesByVoucherIdsReturnsEmptyArrayWhenNoEntriesFound(): void
    {
        [$model] = $this->makeModel([
            'get' => ['result_array' => []],
        ]);

        $this->assertSame([], $model->getVoucherEntriesByVoucherIds(1, [3, 4]));
    }

    public function testGetVoucherEntriesByVoucherIdsPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'voucher entries failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('voucher entries failed');

        $model->getVoucherEntriesByVoucherIds(1, [7]);
    }

    public function testGetLedgerIdByNamesReturnsLedgerIdWithNatureFilter(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => ['row_array' => ['id' => 88]],
        ]);

        $result = $model->getLedgerIdByNames(1, ['Cash', 'Bank'], 'income');

        $this->assertSame(88, $result);
        $this->assertCallSequence($db, ['select', 'from', 'where_in', 'limit', 'join', 'where', 'get']);
    }

    public function testGetLedgerIdByNamesReturnsZeroForEmptyNamesOrMissingLedger(): void
    {
        [$model1, $db1] = $this->makeModel();
        $this->assertSame(0, $model1->getLedgerIdByNames(1, ['', '   '], null));
        $this->assertSame([], $db1->calls);

        [$model2] = $this->makeModel([
            'get' => ['row_array' => []],
        ]);
        $this->assertSame(0, $model2->getLedgerIdByNames(1, ['Missing'], null));
    }

    public function testGetLedgerIdByNamesReturnsZeroForNullResponse(): void
    {
        [$model] = $this->makeModel([
            'get' => ['row_array' => null],
        ]);

        $this->assertSame(0, $model->getLedgerIdByNames(1, ['Cash'], ''));
    }

    public function testGetLedgerIdByNamesPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'ledger id failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('ledger id failed');

        $model->getLedgerIdByNames(1, ['Cash'], null);
    }

    public function testBuildVouchersQueryWithNoOptionalFiltersBuildsDateOnlyQuery(): void
    {
        [$model, $db] = $this->makeModel();

        $builder = $this->invokeBuildVouchersQuery($model, '2026-04-01', '2026-04-30', null, null);

        $this->assertSame($db, $builder);
        $this->assertCallSequence($db, ['from', 'where', 'where']);
    }

    public function testBuildVouchersQueryAddsVoucherTypeFilter(): void
    {
        [$model, $db] = $this->makeModel();

        $this->invokeBuildVouchersQuery($model, '2026-04-01', '2026-04-30', 'Payment', null);

        $this->assertCallSequence($db, ['from', 'where', 'where', 'where']);
    }

    public function testBuildVouchersQueryAddsSearchFilterGroup(): void
    {
        [$model, $db] = $this->makeModel();

        $this->invokeBuildVouchersQuery($model, '2026-04-01', '2026-04-30', null, 'cash');

        $this->assertCallSequence($db, ['from', 'where', 'where', 'group_start', 'like', 'or_like', 'group_end']);
    }

    public function testBuildVouchersQueryAddsMultipleFilters(): void
    {
        [$model, $db] = $this->makeModel();

        $this->invokeBuildVouchersQuery($model, '2026-04-01', '2026-04-30', 'Receipt', 'fees');

        $this->assertCallSequence($db, ['from', 'where', 'where', 'where', 'group_start', 'like', 'or_like', 'group_end']);
    }

    public function testBuildVouchersQueryIgnoresEmptyOptionalFilters(): void
    {
        [$model, $db] = $this->makeModel();

        $this->invokeBuildVouchersQuery($model, '2026-04-01', '2026-04-30', '', '   ');

        $this->assertCallSequence($db, ['from', 'where', 'where']);
    }

    private function makeModel(array $dbConfig = []): array
    {
        return $this->instantiateModel(AccountsReportModel::class, AccountsReportModelDbFactory::make($dbConfig));
    }

    private function invokeBuildVouchersQuery(
        AccountsReportModel $model,
        string $fromDate,
        string $toDate,
        ?string $voucherType,
        ?string $search
    ): CI_DB_query_builder {
        $method = new ReflectionMethod(AccountsReportModel::class, 'buildVouchersQuery');
        $method->setAccessible(true);

        /** @var CI_DB_query_builder $builder */
        $builder = $method->invoke($model, $fromDate, $toDate, $voucherType, $search);

        return $builder;
    }

    private function assertCallSequence(AccountsReportModelQueryBuilderDouble $db, array $expectedMethods): void
    {
        $actualMethods = array_map(static fn (array $call): string => $call['method'], $db->calls);
        $this->assertSame($expectedMethods, $actualMethods);
    }
}
