<?php
declare(strict_types=1);

require_once __DIR__ . '/../../Support/BaseModelTestCase.php';
require_once __DIR__ . '/../../Support/MockFactories/AdminDashboardModelDbFactory.php';
require_once APPPATH . 'models/AdminDashboardModel.php';

final class AdminDashboardModelTest extends BaseModelTestCase
{
    public function testConstructLoadsDatabaseConnection(): void
    {
        [$model, $db, $loader] = $this->makeModel();

        $this->assertInstanceOf(AdminDashboardModel::class, $model);
        $this->assertSame($db, $model->db);
        $this->assertSame(1, $loader->databaseCalls);
    }

    public function testGetincomePiechartReturnsMergedIncomeAndFeeCollectionRows(): void
    {
        [$model, $db] = $this->makeModel([
            'get_sequence' => [
                [
                    'result_array' => [
                        ['total_amount' => '1000', 'income_category' => 'Admission'],
                        ['total_amount' => '500', 'income_category' => 'Transport'],
                    ],
                ],
                [
                    'result_array' => [
                        ['total_amount' => '2500'],
                    ],
                ],
            ],
        ]);

        $result = $model->getincomePiechart(9);

        $this->assertSame([
            ['total_amount' => '1000', 'income_category' => 'Admission'],
            ['total_amount' => '500', 'income_category' => 'Transport'],
            ['total_amount' => '2500', 'income_category' => 'Fees Collection'],
        ], $result);
        $this->assertSame([
            'select', 'from', 'join', 'join', 'join', 'join', 'where', 'where', 'where', 'group_by', 'get',
            'select', 'from', 'join', 'join', 'join', 'where', 'where', 'where', 'get',
        ], array_map(static fn (array $call): string => $call['method'], $db->calls));
    }

    public function testGetincomePiechartReturnsSingleIncomeHeadAndFeeCollection(): void
    {
        [$model] = $this->makeModel([
            'get_sequence' => [
                [
                    'result_array' => [
                        ['total_amount' => '1500', 'income_category' => 'Tuition'],
                    ],
                ],
                [
                    'result_array' => [
                        ['total_amount' => '400'],
                    ],
                ],
            ],
        ]);

        $result = $model->getincomePiechart(5);

        $this->assertCount(2, $result);
        $this->assertSame('Tuition', $result[0]['income_category']);
        $this->assertSame('Fees Collection', $result[1]['income_category']);
    }

    public function testGetincomePiechartReturnsOnlyFeeCollectionWhenIncomeDatasetIsEmpty(): void
    {
        [$model] = $this->makeModel([
            'get_sequence' => [
                [
                    'result_array' => [],
                ],
                [
                    'result_array' => [
                        ['total_amount' => '0'],
                    ],
                ],
            ],
        ]);

        $result = $model->getincomePiechart(3);

        $this->assertSame([
            ['total_amount' => '0', 'income_category' => 'Fees Collection'],
        ], $result);
    }

    public function testGetincomePiechartThrowsWhenFeeCollectionDatasetIsEmpty(): void
    {
        [$model] = $this->makeModel([
            'get_sequence' => [
                [
                    'result_array' => [
                        ['total_amount' => '100', 'income_category' => 'Admission'],
                    ],
                ],
                [
                    'result_array' => [],
                ],
            ],
        ]);

        $this->expectException(ErrorException::class);

        $this->expectPhpWarning(function () use ($model): void {
            $model->getincomePiechart(3);
        });
    }

    public function testGetincomePiechartThrowsTypeErrorWhenIncomeDatasetIsNull(): void
    {
        [$model] = $this->makeModel([
            'get_sequence' => [
                [
                    'result_array' => null,
                ],
                [
                    'result_array' => [
                        ['total_amount' => '100'],
                    ],
                ],
            ],
        ]);

        $this->expectException(TypeError::class);

        $model->getincomePiechart(3);
    }

    public function testGetincomePiechartPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'income chart failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('income chart failed');

        $model->getincomePiechart(1);
    }

    public function testGetexpensePiechartReturnsRowsWhenRecordsExist(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'num_rows' => 2,
                'result_array' => [
                    ['total_amount' => '300', 'exp_category' => 'Utilities'],
                    ['total_amount' => '700', 'exp_category' => 'Rent'],
                ],
            ],
        ]);

        $result = $model->getexpensePiechart(4);

        $this->assertCount(2, $result);
        $this->assertSame('Utilities', $result[0]['exp_category']);
        $this->assertSame([
            'select', 'from', 'join', 'join', 'join', 'join', 'where', 'where', 'where', 'group_by', 'get',
        ], array_map(static fn (array $call): string => $call['method'], $db->calls));
    }

    public function testGetexpensePiechartReturnsSingleExpenseHead(): void
    {
        [$model] = $this->makeModel([
            'get' => [
                'num_rows' => 1,
                'result_array' => [
                    ['total_amount' => '1200', 'exp_category' => 'Salary'],
                ],
            ],
        ]);

        $result = $model->getexpensePiechart(4);

        $this->assertSame([
            ['total_amount' => '1200', 'exp_category' => 'Salary'],
        ], $result);
    }

    public function testGetexpensePiechartReturnsFalseForEmptyOrNullDatasets(): void
    {
        [$model1] = $this->makeModel([
            'get' => [
                'num_rows' => 0,
                'result_array' => [],
            ],
        ]);
        $this->assertFalse($model1->getexpensePiechart(4));

        [$model2] = $this->makeModel([
            'get' => [
                'num_rows' => 0,
                'result_array' => null,
            ],
        ]);
        $this->assertFalse($model2->getexpensePiechart(4));
    }

    public function testGetexpensePiechartReturnsNullWhenRowsExistButResultArrayIsNull(): void
    {
        [$model] = $this->makeModel([
            'get' => [
                'num_rows' => 1,
                'result_array' => null,
            ],
        ]);

        $this->assertNull($model->getexpensePiechart(4));
    }

    public function testGetexpensePiechartPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'expense chart failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('expense chart failed');

        $model->getexpensePiechart(1);
    }

    public function testGetsalarybarchartReturnsMonthlySalaryRows(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'num_rows' => 3,
                'result_array' => [
                    ['month' => '1', 'amount' => '10000'],
                    ['month' => '2', 'amount' => '11000'],
                    ['month' => '3', 'amount' => '12000'],
                ],
            ],
        ]);

        $result = $model->getsalarybarchart(11);

        $this->assertCount(3, $result);
        $this->assertSame('1', $result[0]['month']);
        $this->assertSame([
            'select', 'from', 'join', 'where', 'where', 'where', 'group_by', 'order_by', 'get',
        ], array_map(static fn (array $call): string => $call['method'], $db->calls));
    }

    public function testGetsalarybarchartReturnsSingleMonth(): void
    {
        [$model] = $this->makeModel([
            'get' => [
                'num_rows' => 1,
                'result_array' => [
                    ['month' => '5', 'amount' => '15000'],
                ],
            ],
        ]);

        $result = $model->getsalarybarchart(11);

        $this->assertSame([
            ['month' => '5', 'amount' => '15000'],
        ], $result);
    }

    public function testGetsalarybarchartReturnsEmptyArrayForEmptyOrNullWhenNoRows(): void
    {
        [$model1] = $this->makeModel([
            'get' => [
                'num_rows' => 0,
                'result_array' => [],
            ],
        ]);
        $this->assertSame([], $model1->getsalarybarchart(11));

        [$model2] = $this->makeModel([
            'get' => [
                'num_rows' => 0,
                'result_array' => null,
            ],
        ]);
        $this->assertSame([], $model2->getsalarybarchart(11));
    }

    public function testGetsalarybarchartReturnsNullWhenRowsExistButResultArrayIsNull(): void
    {
        [$model] = $this->makeModel([
            'get' => [
                'num_rows' => 2,
                'result_array' => null,
            ],
        ]);

        $this->assertNull($model->getsalarybarchart(11));
    }

    public function testGetsalarybarchartPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'salary chart failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('salary chart failed');

        $model->getsalarybarchart(11);
    }

    private function makeModel(array $dbConfig = []): array
    {
        return $this->instantiateModel(AdminDashboardModel::class, AdminDashboardModelDbFactory::make($dbConfig));
    }
}
