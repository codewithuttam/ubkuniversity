<?php
declare(strict_types=1);

if (!class_exists('CI_DB_query_builder', false)) {
    class CI_DB_query_builder
    {
    }
}

final class AttendaceModelResultDouble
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

        return array_map(static fn (array $row): object => (object) $row, $resultArray);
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

final class AttendaceModelQueryBuilderDouble extends CI_DB_query_builder
{
    public array $calls = [];
    public array $queryStrings = [];
    public array $insertedRows = [];
    public array $updatedRows = [];
    public array $deletedRows = [];
    public int $insertCalls = 0;
    public int $updateCalls = 0;
    public int $deleteCalls = 0;
    public int $queryCalls = 0;
    public int $transStartCalls = 0;
    public int $transStrictCalls = 0;
    public int $transCompleteCalls = 0;
    public int $transStatusCalls = 0;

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

    public function from($value)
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

    public function like($field, $match = '', $side = 'both', $escape = null)
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function join($table, $condition, $type = '')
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

    public function limit($limit, $offset = 0)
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

    public function escape($value)
    {
        $this->record(__FUNCTION__, func_get_args(), false);
        return "'" . str_replace("'", "\\'", (string) $value) . "'";
    }

    public function get_compiled_select($table = '', $reset = true): string
    {
        $this->record(__FUNCTION__, func_get_args(), false);
        return (string) $this->nextValue('get_compiled_select', 'SELECT 1');
    }

    public function get($table = null)
    {
        $this->record(__FUNCTION__, func_get_args(), false);
        return $this->makeResult($this->nextValue('get', []));
    }

    public function query($sql)
    {
        $this->queryCalls++;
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

    public function update($table, $data = null, $where = null)
    {
        $this->updateCalls++;
        $this->updatedRows[] = [$table, $data, $where];
        $this->record(__FUNCTION__, func_get_args(), false);
        return (bool) $this->nextValue('update_return', true);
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
            throw new RuntimeException((string) ($this->config['throw_message'] ?? ('Database exception during ' . $method)));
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

    private function makeResult($resultConfig): AttendaceModelResultDouble
    {
        if ($resultConfig instanceof AttendaceModelResultDouble) {
            return $resultConfig;
        }

        if (is_array($resultConfig)) {
            return new AttendaceModelResultDouble($resultConfig);
        }

        return new AttendaceModelResultDouble();
    }
}

final class AttendaceModelDbFactory
{
    public static function make(array $config = []): AttendaceModelQueryBuilderDouble
    {
        return new AttendaceModelQueryBuilderDouble($config);
    }
}
