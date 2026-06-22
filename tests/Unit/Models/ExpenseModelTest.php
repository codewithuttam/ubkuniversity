<?php
declare(strict_types=1);

require_once __DIR__ . '/../../Support/BaseModelTestCase.php';
require_once __DIR__ . '/../../Support/MockFactories/ExpenseModelDbFactory.php';
require_once APPPATH . 'models/Expense_model.php';

final class ExpenseModelTest extends BaseModelTestCase
{
    public function testConstructLoadsDatabaseConnection(): void
    {
        [$model, $db, $loader] = $this->makeModel();

        $this->assertInstanceOf(Expense_model::class, $model);
        $this->assertSame($db, $model->db);
        $this->assertSame(1, $loader->databaseCalls);
    }

    /**
     * @dataProvider expensesProvider
     */
    public function testGetExpensesCoversFoundEmptyNullAndExceptions(
        array $payload,
        $expected,
        int $branchId,
        int $limit,
        int $offset
    ): void {
        [$model, $db] = $this->makeModel([
            'get' => $payload,
        ]);

        $this->assertSame($expected, $model->get_expenses($branchId, $limit, $offset));
        $this->assertTrue($this->hasCall($db, 'select'));
        $this->assertTrue($this->hasCall($db, 'order_by'));
        $this->assertTrue($this->hasCall($db, 'get'));
        $this->assertSame([$limit, $offset], $this->findCallArgs($db, 'limit'));

        [$exceptionModel] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'get_expenses failed',
        ]);

        try {
            $exceptionModel->get_expenses($branchId, $limit, $offset);
            $this->fail('Expected exception was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('get_expenses failed', $e->getMessage());
        }
    }

    public function testGetExpenseByIdCoversValidInvalidNullAndException(): void
    {
        [$model, $db] = $this->makeModel([
            'get_sequence' => [
                ['row_array' => ['id' => 7, 'voucher_no' => 'V-1']],
                ['row_array' => []],
                ['row_array' => null],
            ],
        ]);

        $this->assertSame(['id' => 7, 'voucher_no' => 'V-1'], $model->get_expense_by_id(7, 2));
        $this->assertSame([], $model->get_expense_by_id(-1, 2));
        $this->assertNull($model->get_expense_by_id(null, 2));

        $whereCalls = $this->findCalls($db, 'where');
        $this->assertSame(['expenses.id', 7], $whereCalls[0]['args']);
        $this->assertSame(['expenses.id', -1], $whereCalls[2]['args']);
        $this->assertSame(['expenses.id', null], $whereCalls[4]['args']);

        [$exceptionModel] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'get_expense_by_id failed',
        ]);

        try {
            $exceptionModel->get_expense_by_id(7, 2);
            $this->fail('Expected exception was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('get_expense_by_id failed', $e->getMessage());
        }
    }

    /**
     * @dataProvider insertExpenseProvider
     */
    public function testInsertExpenseCoversSuccessFalseLikeEmptyInvalidAndException(array $config, array $data, int $expected): void
    {
        [$model, $db] = $this->makeModel($config);

        $this->assertSame($expected, $model->insert_expense($data));

        $insertCall = $this->findCallArgs($db, 'insert');
        $this->assertSame('expenses', $insertCall[0]);
        $this->assertSame($data, $insertCall[1]);

        [$exceptionModel] = $this->makeModel([
            'throw_on' => 'insert',
            'throw_message' => 'insert_expense failed',
        ]);

        try {
            $exceptionModel->insert_expense($data);
            $this->fail('Expected exception was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('insert_expense failed', $e->getMessage());
        }
    }

    /**
     * @dataProvider updateExpenseProvider
     */
    public function testUpdateExpenseCoversSuccessFailureEmptyAndException($id, array $data, bool $expected): void
    {
        [$model, $db] = $this->makeModel([
            'update' => $expected,
        ]);

        $this->assertSame($expected, $model->update_expense($id, $data));
        $this->assertSame(['id', $id], $this->findCallArgs($db, 'where'));
        $updateCall = $this->findCallArgs($db, 'update');
        $this->assertSame('expenses', $updateCall[0]);
        $this->assertSame($data, $updateCall[1]);

        [$exceptionModel] = $this->makeModel([
            'throw_on' => 'update',
            'throw_message' => 'update_expense failed',
        ]);

        try {
            $exceptionModel->update_expense($id, $data);
            $this->fail('Expected exception was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('update_expense failed', $e->getMessage());
        }
    }

    /**
     * @dataProvider deleteExpenseProvider
     */
    public function testDeleteExpenseCoversSuccessFailureInvalidAndException($id, bool $expected): void
    {
        [$model, $db] = $this->makeModel([
            'delete' => $expected,
        ]);

        $this->assertSame($expected, $model->delete_expense($id));
        $this->assertSame(['id', $id], $this->findCallArgs($db, 'where'));
        $this->assertSame(['expenses'], $this->findCallArgs($db, 'delete'));

        [$exceptionModel] = $this->makeModel([
            'throw_on' => 'delete',
            'throw_message' => 'delete_expense failed',
        ]);

        try {
            $exceptionModel->delete_expense($id);
            $this->fail('Expected exception was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('delete_expense failed', $e->getMessage());
        }
    }

    /**
     * @dataProvider ledgerResultProvider
     */
    public function testGetExpenseLedgersCoversFoundEmptyNullAndException(array $payload, $expected): void
    {
        [$model] = $this->makeModel([
            'get' => $payload,
        ]);

        $this->assertSame($expected, $model->get_expense_ledgers(2));

        [$exceptionModel] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'get_expense_ledgers failed',
        ]);

        try {
            $exceptionModel->get_expense_ledgers(2);
            $this->fail('Expected exception was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('get_expense_ledgers failed', $e->getMessage());
        }
    }

    /**
     * @dataProvider ledgerResultProvider
     */
    public function testGetPaymentLedgersCoversFoundJoinedEmptyNullAndException(array $payload, $expected): void
    {
        [$model, $db] = $this->makeModel([
            'get' => $payload,
        ]);

        $this->assertSame($expected, $model->get_payment_ledgers(2));
        $this->assertTrue($this->hasCall($db, 'join'));
        $this->assertTrue($this->hasCall($db, 'group_start'));
        $this->assertTrue($this->hasCall($db, 'or_where'));
        $this->assertTrue($this->hasCall($db, 'group_end'));

        [$exceptionModel] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'get_payment_ledgers failed',
        ]);

        try {
            $exceptionModel->get_payment_ledgers(2);
            $this->fail('Expected exception was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('get_payment_ledgers failed', $e->getMessage());
        }
    }

    /**
     * @dataProvider totalRowsProvider
     */
    public function testGetTotalRowsCoversZeroLargeAndException(int $count): void
    {
        [$model, $db] = $this->makeModel([
            'count_all_results' => $count,
        ]);

        $this->assertSame($count, $model->get_total_rows(2));
        $this->assertSame(['branch_id', 2], $this->findCallArgs($db, 'where'));
        $this->assertSame(['expenses'], $this->findCallArgs($db, 'count_all_results'));

        [$exceptionModel] = $this->makeModel([
            'throw_on' => 'count_all_results',
            'throw_message' => 'get_total_rows failed',
        ]);

        try {
            $exceptionModel->get_total_rows(2);
            $this->fail('Expected exception was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('get_total_rows failed', $e->getMessage());
        }
    }

    public static function expensesProvider(): array
    {
        return [
            'record found' => [
                ['result_array' => [['id' => 1, 'amount' => 100]]],
                [['id' => 1, 'amount' => 100]],
                2,
                10,
                0,
            ],
            'multiple records found' => [
                ['result_array' => [['id' => 1], ['id' => 2]]],
                [['id' => 1], ['id' => 2]],
                2,
                25,
                5,
            ],
            'empty result' => [
                ['result_array' => []],
                [],
                2,
                10,
                0,
            ],
            'no rows found' => [
                ['num_rows' => 0, 'result_array' => []],
                [],
                2,
                10,
                0,
            ],
            'null result' => [
                ['result_array' => null],
                null,
                2,
                10,
                0,
            ],
        ];
    }

    public static function insertExpenseProvider(): array
    {
        return [
            'successful insert' => [
                ['insert' => true, 'insert_id' => 9],
                ['branch_id' => 2, 'amount' => 100],
                9,
            ],
            'insert returns false-like id zero' => [
                ['insert' => false, 'insert_id' => 0],
                ['branch_id' => 2, 'amount' => 100],
                0,
            ],
            'empty data' => [
                ['insert' => true, 'insert_id' => 10],
                [],
                10,
            ],
            'invalid data' => [
                ['insert' => true, 'insert_id' => 11],
                ['amount' => null],
                11,
            ],
        ];
    }

    public static function updateExpenseProvider(): array
    {
        return [
            'successful update' => [7, ['amount' => 300], true],
            'update failure' => [7, ['amount' => 300], false],
            'invalid id' => [-1, ['amount' => 300], true],
            'empty data' => [7, [], true],
            'null id' => [null, ['amount' => 300], false],
        ];
    }

    public static function deleteExpenseProvider(): array
    {
        return [
            'successful delete' => [7, true],
            'delete failure' => [7, false],
            'invalid id' => [-1, true],
            'null id' => [null, false],
        ];
    }

    public static function ledgerResultProvider(): array
    {
        return [
            'records found' => [
                ['result_array' => [['id' => 1, 'name' => 'Cash']]],
                [['id' => 1, 'name' => 'Cash']],
            ],
            'no records found' => [
                ['num_rows' => 0, 'result_array' => []],
                [],
            ],
            'empty result' => [
                ['result_array' => []],
                [],
            ],
            'null result' => [
                ['result_array' => null],
                null,
            ],
        ];
    }

    public static function totalRowsProvider(): array
    {
        return [
            'rows found' => [5],
            'zero rows' => [0],
            'large row count' => [9999],
        ];
    }

    private function makeModel(array $dbConfig = []): array
    {
        return $this->instantiateModel(Expense_model::class, ExpenseModelDbFactory::make($dbConfig));
    }

    private function hasCall(ExpenseModelQueryBuilderDouble $db, string $method): bool
    {
        foreach ($db->calls as $call) {
            if ($call['method'] === $method) {
                return true;
            }
        }

        return false;
    }

    private function findCallArgs(ExpenseModelQueryBuilderDouble $db, string $method): array
    {
        foreach ($db->calls as $call) {
            if ($call['method'] === $method) {
                return $call['args'];
            }
        }

        $this->fail('Expected call not found: ' . $method);
    }

    private function findCalls(ExpenseModelQueryBuilderDouble $db, string $method): array
    {
        return array_values(array_filter(
            $db->calls,
            static fn(array $call): bool => $call['method'] === $method
        ));
    }
}
