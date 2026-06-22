<?php
declare(strict_types=1);

require_once __DIR__ . '/../../Support/BaseModelTestCase.php';
require_once __DIR__ . '/../../Support/MockFactories/AccountGroupModelDbFactory.php';
require_once APPPATH . 'models/AccountGroupModel.php';

final class AccountGroupModelTest extends BaseModelTestCase
{
    public function testConstructLoadsDatabaseConnection(): void
    {
        [$model, $db, $loader] = $this->makeModel();

        $this->assertInstanceOf(AccountGroupModel::class, $model);
        $this->assertSame($db, $model->db);
        $this->assertSame(1, $loader->databaseCalls);
    }

    public function testGetAccountGroupsReturnsPaginatedRows(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'result_array' => [
                    ['id' => 1, 'name' => 'Assets', 'parent_name' => null],
                    ['id' => 2, 'name' => 'Cash', 'parent_name' => 'Assets'],
                ],
            ],
        ]);

        $result = $model->get_account_groups(3, true, 25, 50);

        $this->assertSame([
            ['id' => 1, 'name' => 'Assets', 'parent_name' => null],
            ['id' => 2, 'name' => 'Cash', 'parent_name' => 'Assets'],
        ], $result);
        $this->assertCallSequence($db, ['select', 'from', 'join', 'order_by', 'limit', 'get']);
        $this->assertSame(['limit', [25, 50]], [$db->calls[4]['method'], $db->calls[4]['args']]);
    }

    public function testGetAccountGroupsReturnsEmptyArrayWithoutPagination(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => ['result_array' => []],
        ]);

        $result = $model->get_account_groups(null, false);

        $this->assertSame([], $result);
        $this->assertCallSequence($db, ['select', 'from', 'join', 'order_by', 'get']);
    }

    public function testGetAccountGroupsPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'get failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('get failed');

        $model->get_account_groups();
    }

    public function testGetAccountGroupByIdReturnsRowArray(): void
    {
        [$model, $db] = $this->makeModel([
            'get_where' => ['row_array' => ['id' => 8, 'name' => 'Bank', 'is_system' => false]],
        ]);

        $result = $model->get_account_group_by_id(8);

        $this->assertSame(['id' => 8, 'name' => 'Bank', 'is_system' => false], $result);
        $this->assertSame([['method' => 'get_where', 'args' => ['account_groups', ['id' => 8]]]], $db->calls);
    }

    public function testGetAccountGroupByIdReturnsEmptyArrayWhenNotFound(): void
    {
        [$model] = $this->makeModel([
            'get_where' => ['row_array' => []],
        ]);

        $this->assertSame([], $model->get_account_group_by_id(999));
    }

    public function testGetAccountGroupByIdPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get_where',
            'throw_message' => 'group lookup failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('group lookup failed');

        $model->get_account_group_by_id(2);
    }

    public function testInsertAccountGroupReturnsInsertId(): void
    {
        [$model, $db] = $this->makeModel([
            'insert' => true,
            'insert_id' => 55,
        ]);

        $data = ['name' => 'Receivables', 'parent_id' => 1];
        $result = $model->insert_account_group($data);

        $this->assertSame(55, $result);
        $this->assertSame([
            ['method' => 'insert', 'args' => ['account_groups', $data]],
            ['method' => 'insert_id', 'args' => []],
        ], $db->calls);
    }

    public function testInsertAccountGroupReturnsZeroWhenInsertFails(): void
    {
        [$model] = $this->makeModel([
            'insert' => false,
            'insert_id' => 0,
        ]);

        $this->assertSame(0, $model->insert_account_group([]));
    }

    public function testInsertAccountGroupPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'insert',
            'throw_message' => 'group insert failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('group insert failed');

        $model->insert_account_group(['name' => 'Bad']);
    }

    /**
     * @dataProvider updateGroupProvider
     */
    public function testUpdateAccountGroupReturnsDatabaseStatus(bool $updateResult): void
    {
        [$model, $db] = $this->makeModel([
            'update' => $updateResult,
        ]);

        $data = ['name' => 'Updated Group'];
        $result = $model->update_account_group(4, $data);

        $this->assertSame($updateResult, $result);
        $this->assertSame([
            ['method' => 'where', 'args' => ['id', 4]],
            ['method' => 'update', 'args' => ['account_groups', $data]],
        ], $db->calls);
    }

    public function testUpdateAccountGroupPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'update',
            'throw_message' => 'group update failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('group update failed');

        $model->update_account_group(0, ['name' => 'Nope']);
    }

    public function testDeleteAccountGroupReturnsFalseForSystemGroup(): void
    {
        [$model, $db] = $this->makeModel([
            'get_where' => ['row_array' => ['id' => 1, 'is_system' => true]],
        ]);

        $this->assertFalse($model->delete_account_group(1));
        $this->assertSame([['method' => 'get_where', 'args' => ['account_groups', ['id' => 1]]]], $db->calls);
    }

    public function testDeleteAccountGroupReturnsDeleteStatusForNonSystemGroup(): void
    {
        [$model, $db] = $this->makeModel([
            'get_where' => ['row_array' => ['id' => 9, 'is_system' => false]],
            'delete' => false,
        ]);

        $result = $model->delete_account_group(9);

        $this->assertFalse($result);
        $this->assertSame([
            ['method' => 'get_where', 'args' => ['account_groups', ['id' => 9]]],
            ['method' => 'where', 'args' => ['id', 9]],
            ['method' => 'delete', 'args' => ['account_groups']],
        ], $db->calls);
    }

    public function testDeleteAccountGroupPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'get_where' => ['row_array' => ['id' => 3, 'is_system' => false]],
            'throw_on' => 'delete',
            'throw_message' => 'group delete failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('group delete failed');

        $model->delete_account_group(3);
    }

    public function testGetPaymentModesReturnsActiveRows(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => ['result_array' => [['id' => 1, 'name' => 'Cash', 'status' => 'active']]],
        ]);

        $result = $model->get_payment_modes(true);

        $this->assertSame([['id' => 1, 'name' => 'Cash', 'status' => 'active']], $result);
        $this->assertCallSequence($db, ['from', 'where', 'order_by', 'get']);
    }

    public function testGetPaymentModesReturnsEmptyArrayWhenAllRowsFilteredOut(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => ['result_array' => []],
        ]);

        $result = $model->get_payment_modes(false);

        $this->assertSame([], $result);
        $this->assertCallSequence($db, ['from', 'order_by', 'get']);
    }

    public function testGetPaymentModesPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'payment mode lookup failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('payment mode lookup failed');

        $model->get_payment_modes();
    }

    public function testGetPaymentModeByIdReturnsRowArray(): void
    {
        [$model, $db] = $this->makeModel([
            'get_where' => ['row_array' => ['id' => 5, 'name' => 'Card']],
        ]);

        $result = $model->get_payment_mode_by_id(5);

        $this->assertSame(['id' => 5, 'name' => 'Card'], $result);
        $this->assertSame([['method' => 'get_where', 'args' => ['payment_modes', ['id' => 5]]]], $db->calls);
    }

    public function testGetPaymentModeByIdReturnsEmptyArrayWhenNotFound(): void
    {
        [$model] = $this->makeModel([
            'get_where' => ['row_array' => []],
        ]);

        $this->assertSame([], $model->get_payment_mode_by_id(0));
    }

    public function testInsertPaymentModeReturnsInsertId(): void
    {
        [$model] = $this->makeModel([
            'insert' => true,
            'insert_id' => 88,
        ]);

        $this->assertSame(88, $model->insert_payment_mode(['name' => 'Cheque']));
    }

    public function testInsertPaymentModeReturnsZeroWhenInsertFails(): void
    {
        [$model] = $this->makeModel([
            'insert' => false,
            'insert_id' => 0,
        ]);

        $this->assertSame(0, $model->insert_payment_mode(['name' => 'Cheque']));
    }

    /**
     * @dataProvider updatePaymentModeProvider
     */
    public function testUpdatePaymentModeReturnsDatabaseStatus(bool $updateResult): void
    {
        [$model] = $this->makeModel([
            'update' => $updateResult,
        ]);

        $this->assertSame($updateResult, $model->update_payment_mode(7, ['name' => 'Online']));
    }

    /**
     * @dataProvider deletePaymentModeProvider
     */
    public function testDeletePaymentModeReturnsDatabaseStatus(bool $deleteResult): void
    {
        [$model] = $this->makeModel([
            'delete' => $deleteResult,
        ]);

        $this->assertSame($deleteResult, $model->delete_payment_mode(7));
    }

    public function testGetAccountLedgersReturnsJoinedRowsWithFilters(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'result_array' => [
                    ['id' => 11, 'group_name' => 'Assets', 'group_nature' => 'Dr'],
                    ['id' => 12, 'group_name' => 'Assets', 'group_nature' => 'Dr'],
                ],
            ],
        ]);

        $result = $model->get_account_ledgers(1, true, 10, 20, [
            'group_id' => 4,
            'nature' => 'Dr',
            'status' => 'active',
        ]);

        $this->assertCount(2, $result);
        $this->assertCallSequence($db, ['select', 'from', 'join', 'where', 'where', 'where', 'order_by', 'limit', 'get']);
    }

    public function testGetAccountLedgersReturnsEmptyArrayWithoutFiltersOrPagination(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => ['result_array' => []],
        ]);

        $result = $model->get_account_ledgers(1, false, 10, 0, []);

        $this->assertSame([], $result);
        $this->assertCallSequence($db, ['select', 'from', 'join', 'order_by', 'get']);
    }

    public function testGetAccountLedgersPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'ledger lookup failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('ledger lookup failed');

        $model->get_account_ledgers();
    }

    public function testGetAccountLedgerByIdReturnsJoinedRow(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'row_array' => ['id' => 13, 'group_name' => 'Liability', 'group_nature' => 'Cr', 'is_system' => false],
            ],
        ]);

        $result = $model->get_account_ledger_by_id(13);

        $this->assertSame(['id' => 13, 'group_name' => 'Liability', 'group_nature' => 'Cr', 'is_system' => false], $result);
        $this->assertCallSequence($db, ['select', 'from', 'join', 'where', 'get']);
    }

    public function testGetAccountLedgerByIdReturnsEmptyArrayWhenNotFound(): void
    {
        [$model] = $this->makeModel([
            'get' => ['row_array' => []],
        ]);

        $this->assertSame([], $model->get_account_ledger_by_id(404));
    }

    public function testInsertAccountLedgerReturnsInsertId(): void
    {
        [$model] = $this->makeModel([
            'insert' => true,
            'insert_id' => 109,
        ]);

        $this->assertSame(109, $model->insert_account_ledger(['name' => 'Main Cash']));
    }

    public function testInsertAccountLedgerReturnsZeroWhenInsertFails(): void
    {
        [$model] = $this->makeModel([
            'insert' => false,
            'insert_id' => 0,
        ]);

        $this->assertSame(0, $model->insert_account_ledger(['name' => 'Main Cash']));
    }

    /**
     * @dataProvider updateLedgerProvider
     */
    public function testUpdateAccountLedgerReturnsDatabaseStatus(bool $updateResult): void
    {
        [$model] = $this->makeModel([
            'update' => $updateResult,
        ]);

        $this->assertSame($updateResult, $model->update_account_ledger(17, ['name' => 'Petty Cash']));
    }

    public function testDeleteAccountLedgerReturnsFalseForSystemLedger(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => ['row_array' => ['id' => 1, 'is_system' => true]],
        ]);

        $this->assertFalse($model->delete_account_ledger(1));
        $this->assertCallSequence($db, ['select', 'from', 'join', 'where', 'get']);
    }

    /**
     * @dataProvider deleteLedgerProvider
     */
    public function testDeleteAccountLedgerReturnsDatabaseStatusForNonSystemLedger(bool $deleteResult): void
    {
        [$model] = $this->makeModel([
            'get' => ['row_array' => ['id' => 22, 'is_system' => false]],
            'delete' => $deleteResult,
        ]);

        $this->assertSame($deleteResult, $model->delete_account_ledger(22));
    }

    public function testGetTotalRowsReturnsCount(): void
    {
        [$model, $db] = $this->makeModel([
            'count_all_results' => 34,
        ]);

        $result = $model->get_total_rows('account_groups');

        $this->assertSame(34, $result);
        $this->assertSame([['method' => 'count_all_results', 'args' => ['account_groups']]], $db->calls);
    }

    public function testGetTotalRowsReturnsZero(): void
    {
        [$model] = $this->makeModel([
            'count_all_results' => 0,
        ]);

        $this->assertSame(0, $model->get_total_rows('payment_modes'));
    }

    public function testGetTotalRowsPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'count_all_results',
            'throw_message' => 'count failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('count failed');

        $model->get_total_rows('account_ledgers');
    }

    public static function updateGroupProvider(): array
    {
        return [
            'success' => [true],
            'failure' => [false],
        ];
    }

    public static function updatePaymentModeProvider(): array
    {
        return [
            'success' => [true],
            'failure' => [false],
        ];
    }

    public static function deletePaymentModeProvider(): array
    {
        return [
            'success' => [true],
            'failure' => [false],
        ];
    }

    public static function updateLedgerProvider(): array
    {
        return [
            'success' => [true],
            'failure' => [false],
        ];
    }

    public static function deleteLedgerProvider(): array
    {
        return [
            'success' => [true],
            'failure' => [false],
        ];
    }

    private function makeModel(array $dbConfig = []): array
    {
        return $this->instantiateModel(AccountGroupModel::class, AccountGroupModelDbFactory::make($dbConfig));
    }

    private function assertCallSequence(AccountGroupModelQueryBuilderDouble $db, array $expectedMethods): void
    {
        $actualMethods = array_map(static fn (array $call): string => $call['method'], $db->calls);
        $this->assertSame($expectedMethods, $actualMethods);
    }
}
