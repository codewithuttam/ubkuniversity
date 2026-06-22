<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../bootstrap.php';

if (!class_exists('CI_Model', false)) {
    class CI_Model
    {
        private array $dynamic = [];

        public function __construct()
        {
        }

        public function __get(string $name)
        {
            return $this->dynamic[$name] ?? ($GLOBALS['ci_model_services'][$name] ?? null);
        }

        public function __set(string $name, $value): void
        {
            $this->dynamic[$name] = $value;
        }

        public function __isset(string $name): bool
        {
            return array_key_exists($name, $this->dynamic) || array_key_exists($name, $GLOBALS['ci_model_services'] ?? []);
        }
    }
}

final class ModelLoaderDouble
{
    public int $databaseCalls = 0;
    public int $helperCalls = 0;

    public function __construct(private $dbFactory)
    {
    }

    public function database(string $name = '', bool $return = false)
    {
        $this->databaseCalls++;
        $db = is_callable($this->dbFactory) ? ($this->dbFactory)($name, $return) : $this->dbFactory;
        $GLOBALS['ci_model_services']['db'] = $db;

        return $db;
    }

    public function helper($name)
    {
        $this->helperCalls++;
        return null;
    }
}

abstract class BaseModelTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['ci_model_services'] = [];
        $GLOBALS['ci_model_db_factory'] = null;
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['ci_model_services'], $GLOBALS['ci_model_db_factory']);
        restore_error_handler();
        parent::tearDown();
    }

    protected function instantiateModel(string $className, object $db): array
    {
        $loader = new ModelLoaderDouble(static fn (): object => $db);
        $GLOBALS['ci_model_services']['load'] = $loader;
        $GLOBALS['ci_model_db_factory'] = static fn (): object => $db;

        $model = new $className();

        return [$model, $db, $loader];
    }

    protected function expectPhpWarning(callable $callback): void
    {
        set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
            throw new ErrorException($message, 0, $severity, $file, $line);
        });

        try {
            $callback();
        } finally {
            restore_error_handler();
        }
    }
}
