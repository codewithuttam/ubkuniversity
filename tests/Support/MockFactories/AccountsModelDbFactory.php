<?php
declare(strict_types=1);

final class AccountsModelResultDouble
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

    public function row_array()
    {
        if (array_key_exists('row_array', $this->config)) {
            return $this->config['row_array'];
        }

        return [];
    }

    public function num_rows(): int
    {
        $resultArray = $this->result_array();
        return (int) ($this->config['num_rows'] ?? (is_array($resultArray) ? count($resultArray) : 0));
    }
}

final class AccountsModelQueryBuilderDouble
{
    public array $calls = [];
    private array $counters = [];

    public function __construct(private array $config = [])
    {
    }

    public function select($value)
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function from($value)
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function where($key, $value = null)
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function where_in($key, array $values)
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function where_not_in($key, array $values)
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function like($field, $value)
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function or_like($field, $value)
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

    public function set($field, $value, $escape = null)
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function join($table, $condition, $type = '')
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function order_by($field, $direction = '')
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function group_by($field)
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function distinct()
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

    public function insert(string $table, array $data)
    {
        $this->record(__FUNCTION__, func_get_args(), false);

        return (bool) $this->nextValue('insert', true);
    }

    public function insert_batch(string $table, array $data)
    {
        $this->record(__FUNCTION__, func_get_args(), false);

        return $this->nextValue('insert_batch', count($data));
    }

    public function insert_id(): int
    {
        $this->record(__FUNCTION__, func_get_args(), false);

        return (int) $this->nextValue('insert_id', 1);
    }

    public function update(string $table, array $data, $where = null)
    {
        $this->record(__FUNCTION__, func_get_args(), false);

        return (bool) $this->nextValue('update', true);
    }

    public function delete(string $table, $where = null)
    {
        $this->record(__FUNCTION__, func_get_args(), false);

        return (bool) $this->nextValue('delete', true);
    }

    public function affected_rows(): int
    {
        $this->record(__FUNCTION__, func_get_args(), false);

        return (int) $this->nextValue('affected_rows', 1);
    }

    public function count_all_results(string $table): int
    {
        $this->record(__FUNCTION__, func_get_args(), false);

        return (int) $this->nextValue('count_all_results', 0);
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

    private function makeResult($resultConfig): AccountsModelResultDouble
    {
        if ($resultConfig instanceof AccountsModelResultDouble) {
            return $resultConfig;
        }

        if (is_array($resultConfig)) {
            return new AccountsModelResultDouble($resultConfig);
        }

        return new AccountsModelResultDouble();
    }
}

final class AccountsModelDbFactory
{
    public static function make(array $config = []): AccountsModelQueryBuilderDouble
    {
        return new AccountsModelQueryBuilderDouble($config);
    }
}
