<?php
declare(strict_types=1);

require_once __DIR__ . '/../../Support/BaseModelTestCase.php';
require_once APPPATH . 'models/BatchModel.php';

final class BatchModelQueryResult
{
    public function __construct(private int $numRows, private array $resultArray)
    {
    }

    public function num_rows(): int
    {
        return $this->numRows;
    }

    public function result_array(): array
    {
        return $this->resultArray;
    }
}

final class BatchModelDbDouble
{
    public array $calls = [];

    public function __construct(private BatchModelQueryResult $result)
    {
    }

    public function distinct(): self
    {
        $this->calls[] = ['distinct'];
        return $this;
    }

    public function select(string $fields): self
    {
        $this->calls[] = ['select', $fields];
        return $this;
    }

    public function from(string $table): self
    {
        $this->calls[] = ['from', $table];
        return $this;
    }

    public function join(string $table, string $condition, string $type): self
    {
        $this->calls[] = ['join', $table, $condition, $type];
        return $this;
    }

    public function where(string $field, $value): self
    {
        $this->calls[] = ['where', $field, $value];
        return $this;
    }

    public function group_by(string $field): self
    {
        $this->calls[] = ['group_by', $field];
        return $this;
    }

    public function get(): BatchModelQueryResult
    {
        $this->calls[] = ['get'];
        return $this->result;
    }
}

final class BatchModelTest extends BaseModelTestCase
{
    public function testFetchBatchByClassReturnsResultArray(): void
    {
        $rows = [['id' => 1, 'label' => 'Morning']];
        $db = new BatchModelDbDouble(new BatchModelQueryResult(1, $rows));
        [$model, , $loader] = $this->instantiateModel(BatchModel::class, $db);

        $result = $model->fetchbatchbyClass(7, 5);

        $this->assertSame($rows, $result);
        $this->assertSame(1, $loader->databaseCalls);
    }

    public function testFetchBatchByClassReturnsFalseWhenNoRowsExist(): void
    {
        $db = new BatchModelDbDouble(new BatchModelQueryResult(0, []));
        [$model] = $this->instantiateModel(BatchModel::class, $db);

        $result = $model->fetchbatchbyClass(7, 5);

        $this->assertFalse($result);
    }
}
