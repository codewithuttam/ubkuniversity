<?php
declare(strict_types=1);

if (!class_exists('CI_DB_query_builder', false)) {
    class CI_DB_query_builder
    {
    }
}

final class DashboardModelResultDouble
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

        return array_map(static fn(array $row): object => (object) $row, $resultArray);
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

final class DashboardModelQueryBuilderDouble extends CI_DB_query_builder
{
    public array $calls = [];
    private array $counters = [];

    public function __construct(private array $config = [])
    {
    }

    public function select($value, $escape = null)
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

    public function where_in($key, array $values)
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function or_where($key, $value = null, $escape = null)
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

    public function limit($limit, $offset = 0)
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function get($table = null)
    {
        $this->record(__FUNCTION__, func_get_args(), false);
        return $this->makeResult($this->nextValue('get', []));
    }

    public function count_all_results($table = '')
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

    private function makeResult($resultConfig): DashboardModelResultDouble
    {
        if ($resultConfig instanceof DashboardModelResultDouble) {
            return $resultConfig;
        }

        if (is_array($resultConfig)) {
            return new DashboardModelResultDouble($resultConfig);
        }

        return new DashboardModelResultDouble();
    }
}

final class DashboardModelDbFactory
{
    public static function make(array $config = []): DashboardModelQueryBuilderDouble
    {
        return new DashboardModelQueryBuilderDouble($config);
    }
}
