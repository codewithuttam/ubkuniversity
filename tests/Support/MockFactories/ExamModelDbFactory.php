<?php
declare(strict_types=1);

if (!class_exists('CI_DB_query_builder', false)) {
    class CI_DB_query_builder
    {
    }
}

final class ExamModelResultDouble
{
    public function __construct(private array $config = [])
    {
    }

    public function row()
    {
        if (array_key_exists('row', $this->config)) {
            return $this->config['row'];
        }

        $rowArray = $this->row_array();
        if ($rowArray === null) {
            return null;
        }

        return (object) $rowArray;
    }

    public function row_array()
    {
        if (array_key_exists('row_array', $this->config)) {
            return $this->config['row_array'];
        }

        if (array_key_exists('result_array', $this->config) && is_array($this->config['result_array'])) {
            return $this->config['result_array'][0] ?? [];
        }

        return [];
    }

    public function result(): array
    {
        if (array_key_exists('result', $this->config)) {
            return $this->config['result'];
        }

        $resultArray = $this->result_array();
        if (!is_array($resultArray)) {
            return [];
        }

        return array_map(
            static fn(array $row): object => (object) $row,
            $resultArray
        );
    }

    public function result_array()
    {
        if (array_key_exists('result_array', $this->config)) {
            return $this->config['result_array'];
        }

        return [];
    }

    public function num_rows(): int
    {
        $resultArray = $this->result_array();

        return (int) ($this->config['num_rows'] ?? (is_array($resultArray) ? count($resultArray) : 0));
    }
}

final class ExamModelQueryBuilderDouble extends CI_DB_query_builder
{
    public array $calls = [];
    public array $queryStrings = [];
    public array $insertedRows = [];
    public array $updatedRows = [];
    public array $deletedRows = [];
    public int $insertCalls = 0;
    public int $updateCalls = 0;
    public int $deleteCalls = 0;
    public int $transStartCalls = 0;
    public int $transStrictCalls = 0;
    public int $transCompleteCalls = 0;
    public int $transStatusCalls = 0;
    public int $transCommitCalls = 0;
    public int $transRollbackCalls = 0;

    private array $counters = [];

    public function __construct(private array $config = [])
    {
    }

    public function distinct()
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function select($value = null, $escape = null)
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function select_sum($select = '', $alias = '')
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function from($value)
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function join($table, $condition, $type = '')
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function where($key, $value = null, $escape = null)
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function or_where($key, $value = null, $escape = null)
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function where_in($key, $values)
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function where_not_in($key, $values)
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function group_start()
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function group_end()
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function group_by($field)
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function order_by($field, $direction = '')
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function having($key, $value = null, $escape = null)
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function limit($limit, $offset = 0)
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function get($table = null)
    {
        $this->record(__FUNCTION__, func_get_args(), false);

        return $this->makeResult($this->nextValue('get', []));
    }

    public function query($sql, $binds = false)
    {
        $this->queryStrings[] = (string) $sql;
        $this->record(__FUNCTION__, func_get_args(), false);

        return $this->makeResult($this->nextValue('query', []));
    }

    public function insert($table, $data = null)
    {
        $this->insertCalls++;
        $this->insertedRows[] = [$table, $data];
        $this->record(__FUNCTION__, func_get_args(), false);

        return (bool) $this->nextValue('insert_return', true);
    }

    public function insert_batch($table, $data)
    {
        $this->insertedRows[] = [$table, $data];
        $this->record(__FUNCTION__, func_get_args(), false);

        return $this->nextValue('insert_batch_return', count((array) $data));
    }

    public function update($table, $data = null, $where = null)
    {
        $this->updateCalls++;
        $this->updatedRows[] = [$table, $data, $where];
        $this->record(__FUNCTION__, func_get_args(), false);

        return (bool) $this->nextValue('update_return', true);
    }

    public function update_batch($table, $data, $index)
    {
        $this->updatedRows[] = [$table, $data, $index];
        $this->record(__FUNCTION__, func_get_args(), false);

        return $this->nextValue('update_batch_return', count((array) $data));
    }

    public function delete($table, $where = '', $limit = null, $reset_data = true)
    {
        $this->deleteCalls++;
        $this->deletedRows[] = [$table, $where, $limit, $reset_data];
        $this->record(__FUNCTION__, func_get_args(), false);

        return (bool) $this->nextValue('delete_return', true);
    }

    public function count_all_results($table = '')
    {
        $this->record(__FUNCTION__, func_get_args(), false);

        return (int) $this->nextValue('count_all_results', 0);
    }

    public function affected_rows()
    {
        $this->record(__FUNCTION__, func_get_args(), false);

        return (int) $this->nextValue('affected_rows', 0);
    }

    public function insert_id()
    {
        $this->record(__FUNCTION__, func_get_args(), false);

        return $this->nextValue('insert_id', 1);
    }

    public function last_query(): string
    {
        $this->record(__FUNCTION__, func_get_args(), false);

        return (string) $this->nextValue('last_query', 'SELECT 1');
    }

    public function trans_start(): void
    {
        $this->transStartCalls++;
        $this->record(__FUNCTION__, func_get_args(), false);
    }

    public function trans_strict($mode): void
    {
        $this->transStrictCalls++;
        $this->record(__FUNCTION__, func_get_args(), false);
    }

    public function trans_complete(): void
    {
        $this->transCompleteCalls++;
        $this->record(__FUNCTION__, func_get_args(), false);
    }

    public function trans_status(): bool
    {
        $this->transStatusCalls++;
        $this->record(__FUNCTION__, func_get_args(), false);

        return (bool) $this->nextValue('trans_status', true);
    }

    public function trans_commit(): void
    {
        $this->transCommitCalls++;
        $this->record(__FUNCTION__, func_get_args(), false);
    }

    public function trans_rollback(): void
    {
        $this->transRollbackCalls++;
        $this->record(__FUNCTION__, func_get_args(), false);
    }

    private function record(string $method, array $args, bool $fluent = true)
    {
        $this->throwIfConfigured($method);
        $this->calls[] = ['method' => $method, 'args' => $args];

        return $fluent ? $this : null;
    }

    private function throwIfConfigured(string $method): void
    {
        $throwOn = $this->config['throw_on'] ?? [];
        if (is_string($throwOn)) {
            $throwOn = [$throwOn];
        }

        if (in_array($method, $throwOn, true)) {
            throw new RuntimeException(
                (string) ($this->config['throw_message'] ?? ('Database exception during ' . $method))
            );
        }
    }

    private function nextValue(string $method, $default)
    {
        $sequenceKey = $method . '_sequence';
        if (array_key_exists($sequenceKey, $this->config)) {
            $index = $this->counters[$sequenceKey] ?? 0;
            $sequence = $this->config[$sequenceKey];
            if ($sequence === []) {
                return $default;
            }

            $this->counters[$sequenceKey] = $index + 1;

            return $sequence[min($index, count($sequence) - 1)];
        }

        return $this->config[$method] ?? $default;
    }

    private function makeResult($resultConfig): ExamModelResultDouble
    {
        if ($resultConfig instanceof ExamModelResultDouble) {
            return $resultConfig;
        }

        if (is_array($resultConfig)) {
            return new ExamModelResultDouble($resultConfig);
        }

        return new ExamModelResultDouble();
    }
}

final class ExamModelDbFactory
{
    public static function make(array $config = []): ExamModelQueryBuilderDouble
    {
        return new ExamModelQueryBuilderDouble($config);
    }
}
