<?php
declare(strict_types=1);

final class AccountGroupModelResultDouble
{
    public function __construct(private array $config = [])
    {
    }

    public function row()
    {
        if (array_key_exists('row', $this->config)) {
            return $this->config['row'];
        }

        return (object) ($this->config['row_array'] ?? []);
    }

    public function result(): array
    {
        if (array_key_exists('result', $this->config)) {
            return $this->config['result'];
        }

        return array_map(static fn (array $row): object => (object) $row, $this->result_array());
    }

    public function result_array(): array
    {
        return $this->config['result_array'] ?? [];
    }

    public function row_array(): array
    {
        return $this->config['row_array'] ?? [];
    }

    public function num_rows(): int
    {
        return (int) ($this->config['num_rows'] ?? count($this->result_array()));
    }
}

final class AccountGroupModelQueryBuilderDouble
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

    public function join($table, $condition, $type = '')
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

    public function order_by($field, $direction = '')
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function group_by($field)
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function limit($limit, $offset = 0)
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function get()
    {
        $this->record(__FUNCTION__, func_get_args(), false);

        return $this->makeResult($this->nextValue('get', []));
    }

    public function get_where($table, array $where)
    {
        $this->record(__FUNCTION__, func_get_args(), false);

        return $this->makeResult($this->nextValue('get_where', []));
    }

    public function insert(string $table, array $data)
    {
        $this->record(__FUNCTION__, func_get_args(), false);

        return (bool) $this->nextValue('insert', true);
    }

    public function insert_id(): int
    {
        $this->record(__FUNCTION__, func_get_args(), false);

        return (int) $this->nextValue('insert_id', 1);
    }

    public function update(string $table, array $data)
    {
        $this->record(__FUNCTION__, func_get_args(), false);

        return (bool) $this->nextValue('update', true);
    }

    public function delete(string $table)
    {
        $this->record(__FUNCTION__, func_get_args(), false);

        return (bool) $this->nextValue('delete', true);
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

    private function makeResult($resultConfig): AccountGroupModelResultDouble
    {
        if ($resultConfig instanceof AccountGroupModelResultDouble) {
            return $resultConfig;
        }

        if (is_array($resultConfig)) {
            return new AccountGroupModelResultDouble($resultConfig);
        }

        return new AccountGroupModelResultDouble();
    }
}

final class AccountGroupModelDbFactory
{
    public static function make(array $config = []): AccountGroupModelQueryBuilderDouble
    {
        return new AccountGroupModelQueryBuilderDouble($config);
    }
}
