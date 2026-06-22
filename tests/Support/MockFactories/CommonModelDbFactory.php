<?php
declare(strict_types=1);

if (!class_exists('CI_DB_query_builder', false)) {
    class CI_DB_query_builder
    {
    }
}

if (!function_exists('get_instance')) {
    function &get_instance()
    {
        $instance = $GLOBALS['common_model_ci_instance'] ?? $GLOBALS['branch_model_ci_instance'] ?? null;
        return $instance;
    }
}

final class CommonModelResultDouble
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

final class CommonModelQueryBuilderDouble extends CI_DB_query_builder
{
    public array $calls = [];
    public array $queries = [];
    public array $insertedRows = [];
    public array $updatedRows = [];
    public array $deletedRows = [];
    public array $setCalls = [];
    public int $closeCalls = 0;
    public ?string $database;

    private array $counters = [];

    public function __construct(private array $config = [], ?string $database = null)
    {
        $this->database = $database;
    }

    public function select($value, $escape = null)
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function from($table)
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

    public function set($data)
    {
        $this->setCalls[] = $data;
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function insert($table, $data = null)
    {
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
        $this->updatedRows[] = [$table, $data, $where];
        $this->record(__FUNCTION__, func_get_args(), false);
        return (bool) $this->nextValue('update_return', true);
    }

    public function delete($table, $where = '', $limit = null, $reset_data = true)
    {
        $this->deletedRows[] = [$table, $where, $limit, $reset_data];
        $this->record(__FUNCTION__, func_get_args(), false);
        return (bool) $this->nextValue('delete_return', true);
    }

    public function get($table = null)
    {
        $this->record(__FUNCTION__, func_get_args(), false);
        return $this->makeResult($this->nextValue('get', []));
    }

    public function query($sql, $binds = false)
    {
        $this->queries[] = ['sql' => $sql, 'binds' => $binds];
        $this->record(__FUNCTION__, func_get_args(), false);
        return $this->makeResult($this->nextValue('query', []));
    }

    public function count_all_results($table = '')
    {
        $this->record(__FUNCTION__, func_get_args(), false);
        return (int) $this->nextValue('count_all_results', 0);
    }

    public function insert_id()
    {
        $this->record(__FUNCTION__, func_get_args(), false);
        return $this->nextValue('insert_id', 1);
    }

    public function affected_rows()
    {
        $this->record(__FUNCTION__, func_get_args(), false);
        return $this->nextValue('affected_rows', 0);
    }

    public function last_query(): string
    {
        $this->record(__FUNCTION__, func_get_args(), false);
        return (string) $this->nextValue('last_query', 'SELECT 1');
    }

    public function close(): void
    {
        $this->closeCalls++;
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

    private function makeResult($config): CommonModelResultDouble
    {
        if ($config instanceof CommonModelResultDouble) {
            return $config;
        }
        if (is_array($config)) {
            return new CommonModelResultDouble($config);
        }
        return new CommonModelResultDouble();
    }
}

final class CommonModelLoaderDouble
{
    public int $databaseCalls = 0;
    public array $databaseArgs = [];

    public function __construct(
        private CommonModelQueryBuilderDouble $defaultDb,
        private CommonModelQueryBuilderDouble $masterDb,
        private $tenantFactory
    ) {
    }

    public function database($name = '', bool $return = false)
    {
        $this->databaseCalls++;
        $this->databaseArgs[] = [$name, $return];

        if ($name === 'master' && $return === true) {
            return $this->masterDb;
        }

        if (is_array($name) && $return === true) {
            $factory = $this->tenantFactory;
            return is_callable($factory) ? $factory($name) : null;
        }

        return $this->defaultDb;
    }
}

final class CommonModelHarness
{
    public function __construct(
        public CommonModelQueryBuilderDouble $defaultDb,
        public CommonModelQueryBuilderDouble $masterDb,
        public CommonModelLoaderDouble $loader,
        public object $ciInstance
    ) {
    }
}

final class CommonModelDbFactory
{
    public static function make(array $config = []): CommonModelHarness
    {
        $defaultDb = new CommonModelQueryBuilderDouble(
            $config['default'] ?? [],
            $config['default_database'] ?? null
        );
        $masterDb = new CommonModelQueryBuilderDouble(
            $config['master'] ?? [],
            $config['master_database'] ?? 'master'
        );

        $tenantFactory = $config['tenant_factory'] ?? static function (array $databaseConfig) use ($config) {
            if (($config['tenant_throw'] ?? false) === true) {
                throw new RuntimeException((string) ($config['tenant_throw_message'] ?? 'Tenant connection failed'));
            }

            if (array_key_exists('tenant_db', $config)) {
                $tenantDb = $config['tenant_db'];
            } else {
                $tenantDb = new CommonModelQueryBuilderDouble(
                    $config['tenant'] ?? [],
                    $databaseConfig['database'] ?? null
                );
            }

            if ($tenantDb instanceof CommonModelQueryBuilderDouble && $tenantDb->database === null) {
                $tenantDb->database = $databaseConfig['database'] ?? null;
            }

            return $tenantDb;
        };

        $loader = new CommonModelLoaderDouble($defaultDb, $masterDb, $tenantFactory);
        $ciInstance = $config['ci_instance'] ?? (object) ['db' => $defaultDb, 'load' => $loader];
        if (!isset($ciInstance->load)) {
            $ciInstance->load = $loader;
        }

        $GLOBALS['common_model_ci_instance'] = $ciInstance;
        $GLOBALS['branch_model_ci_instance'] = $ciInstance;
        $GLOBALS['ci_model_services']['db'] = $defaultDb;
        $GLOBALS['ci_model_services']['load'] = $loader;

        return new CommonModelHarness($defaultDb, $masterDb, $loader, $ciInstance);
    }
}
