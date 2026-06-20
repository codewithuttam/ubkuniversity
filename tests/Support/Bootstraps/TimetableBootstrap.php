<?php
declare(strict_types=1);

if (!defined('BASEPATH')) {
    define('BASEPATH', __DIR__ . DIRECTORY_SEPARATOR);
}

if (!defined('ENVIRONMENT')) {
    define('ENVIRONMENT', 'testing');
}

if (!defined('FCPATH')) {
    define('FCPATH', dirname(__DIR__, 3) . DIRECTORY_SEPARATOR);
}

if (!defined('APPPATH')) {
    define('APPPATH', FCPATH . 'application' . DIRECTORY_SEPARATOR);
}

if (!defined('VIEWPATH')) {
    define('VIEWPATH', APPPATH . 'views' . DIRECTORY_SEPARATOR);
}

$_SERVER['SERVER_PORT'] = $_SERVER['SERVER_PORT'] ?? 80;
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';

if (!class_exists('CI_Controller', false)) {
    class CI_Controller
    {
        public $load;
        public $config;
        private array $dynamic = [];

        public function __construct()
        {
            $GLOBALS['ci_test_instance'] = $this;
            $this->config = new class {
                public function item(string $key)
                {
                    return $GLOBALS['ci_test_config'][$key] ?? null;
                }
            };

            $this->load = new class($this) {
                public function __construct(private CI_Controller $owner)
                {
                }

                public function model(string $name): void
                {
                    $factory = $GLOBALS['ci_test_model_factory'] ?? null;
                    if (is_callable($factory)) {
                        $this->owner->{$name} = $factory($name, $this->owner);
                    }
                }

                public function helper(string $name): void
                {
                }

                public function library(string $name, array $params = []): void
                {
                    $factory = $GLOBALS['ci_test_library_factory'] ?? null;
                    if (is_callable($factory)) {
                        $instance = $factory($name, $params, $this->owner);
                        $this->owner->{$name} = $instance;
                        $this->owner->{strtolower($name)} = $instance;
                    }
                }

                public function database(string $name = '', bool $return = false)
                {
                    $factory = $GLOBALS['ci_test_database_factory'] ?? null;
                    $database = is_callable($factory) ? $factory($name, $return, $this->owner) : null;
                    if (!$return) {
                        $this->owner->db = $database;
                    }

                    return $database;
                }
            };
        }

        public function __set(string $name, $value): void
        {
            $this->dynamic[$name] = $value;
        }

        public function __get(string $name)
        {
            return $this->dynamic[$name] ?? null;
        }

        public function __isset(string $name): bool
        {
            return array_key_exists($name, $this->dynamic);
        }
    }
}

if (!function_exists('get_instance')) {
    function get_instance()
    {
        return $GLOBALS['ci_test_instance'] ?? null;
    }
}
