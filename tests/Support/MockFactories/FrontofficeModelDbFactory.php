<?php
declare(strict_types=1);

if (!class_exists('CI_DB_query_builder', false)) {
    class CI_DB_query_builder
    {
    }
}

final class FrontofficeModelResultDouble
{
    public function __construct(private array $config = [])
    {
    }

    public function row_array(): array
    {
        if (array_key_exists('row_array', $this->config)) {
            $rowArray = $this->config['row_array'];
            return is_array($rowArray) ? $rowArray : [];
        }

        $resultArray = $this->result_array();
        if (!is_array($resultArray)) {
            return [];
        }

        $firstRow = $resultArray[0] ?? [];
        return is_array($firstRow) ? $firstRow : [];
    }

    public function row()
    {
        if (array_key_exists('row', $this->config)) {
            return $this->config['row'];
        }

        $rowArray = $this->result_array();
        if (!is_array($rowArray)) {
            return null;
        }

        $firstRow = $rowArray[0] ?? null;
        if (!is_array($firstRow)) {
            return null;
        }

        return (object) $firstRow;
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
        if (array_key_exists('num_rows', $this->config)) {
            return (int) $this->config['num_rows'];
        }

        $resultArray = $this->result_array();
        return is_array($resultArray) ? count($resultArray) : 0;
    }
}

final class FrontofficeModelQueryBuilderDouble extends CI_DB_query_builder
{
    public array $calls = [];
    public array $insertedRows = [];
    public array $updatedRows = [];
    public array $deletedRows = [];
    public array $setCalls = [];

    private array $counters = [];

    public function __construct(private array $config = [])
    {
    }

    public function select($value, $escape = null): self
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function from($table): self
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function join($table, $condition, $type = ''): self
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function where($key, $value = null, $escape = null): self
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function where_in($key, $values): self
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function like($field, $match = '', $side = 'both', $escape = null): self
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function or_like($field, $match = '', $side = 'both', $escape = null): self
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function group_by($field): self
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function order_by($field, $direction = ''): self
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function limit($limit, $offset = 0): self
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function set($data): self
    {
        $this->setCalls[] = $data;
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function get($table = null): FrontofficeModelResultDouble
    {
        $this->record(__FUNCTION__, func_get_args(), false);
        return $this->makeResult($this->nextValue('get', []));
    }

    public function insert($table, $data = null): bool
    {
        $this->insertedRows[] = [$table, $data];
        $this->record(__FUNCTION__, func_get_args(), false);
        return (bool) $this->nextValue('insert', true);
    }

    public function update($table, $data = null, $where = null): bool
    {
        $this->updatedRows[] = [$table, $data, $where];
        $this->record(__FUNCTION__, func_get_args(), false);
        return (bool) $this->nextValue('update', true);
    }

    public function delete($table, $where = '', $limit = null, $reset_data = true): bool
    {
        $this->deletedRows[] = [$table, $where, $limit, $reset_data];
        $this->record(__FUNCTION__, func_get_args(), false);
        return (bool) $this->nextValue('delete', true);
    }

    public function count_all_results($table = ''): int
    {
        $this->record(__FUNCTION__, func_get_args(), false);
        return (int) $this->nextValue('count_all_results', 0);
    }

    public function insert_id(): int
    {
        $this->record(__FUNCTION__, func_get_args(), false);
        return (int) $this->nextValue('insert_id', 1);
    }

    public function affected_rows(): int
    {
        $this->record(__FUNCTION__, func_get_args(), false);
        return (int) $this->nextValue('affected_rows', 0);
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

    private function makeResult($config): FrontofficeModelResultDouble
    {
        if ($config instanceof FrontofficeModelResultDouble) {
            return $config;
        }

        if (is_array($config)) {
            return new FrontofficeModelResultDouble($config);
        }

        return new FrontofficeModelResultDouble();
    }
}

final class FrontofficeModelLoaderDouble
{
    public int $databaseCalls = 0;
    public array $databaseArgs = [];

    public function __construct(private FrontofficeModelQueryBuilderDouble $defaultDb)
    {
    }

    public function database($name = '', bool $return = false): FrontofficeModelQueryBuilderDouble
    {
        $this->databaseCalls++;
        $this->databaseArgs[] = [$name, $return];
        $GLOBALS['ci_model_services']['db'] = $this->defaultDb;

        return $this->defaultDb;
    }
}

final class FrontofficeModelHarness
{
    public function __construct(
        public FrontofficeModelQueryBuilderDouble $db,
        public FrontofficeModelLoaderDouble $loader
    ) {
    }
}

final class FrontofficeModelDbFactory
{
    public static function make(array $config = []): FrontofficeModelHarness
    {
        $db = new FrontofficeModelQueryBuilderDouble($config['default'] ?? []);
        $loader = new FrontofficeModelLoaderDouble($db);

        $GLOBALS['ci_model_services']['db'] = $db;
        $GLOBALS['ci_model_services']['load'] = $loader;

        return new FrontofficeModelHarness($db, $loader);
    }
}
