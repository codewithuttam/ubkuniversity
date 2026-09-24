<?php
declare(strict_types=1);

if (!defined('BASEPATH')) {
    define('BASEPATH', __DIR__ . DIRECTORY_SEPARATOR);
}

if (!defined('ENVIRONMENT')) {
    define('ENVIRONMENT', 'testing');
}

if (!defined('FCPATH')) {
    define('FCPATH', dirname(__DIR__, 2) . DIRECTORY_SEPARATOR);
}

if (!defined('APPPATH')) {
    define('APPPATH', FCPATH . 'application' . DIRECTORY_SEPARATOR);
}

if (!defined('VIEWPATH')) {
    define('VIEWPATH', APPPATH . 'views' . DIRECTORY_SEPARATOR);
}

if (!defined('BAD_REQUEST')) {
    define('BAD_REQUEST', 'BAD REQUEST');
}

$_SERVER['SERVER_PORT'] = $_SERVER['SERVER_PORT'] ?? 80;
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';

final class CoreControllerMockFactory
{
    public static function boot(): void
    {
        $GLOBALS['core_controller_instance'] = null;
        unset(
            $GLOBALS['ci_test_model_factory'],
            $GLOBALS['ci_test_library_factory'],
            $GLOBALS['ci_test_database_factory'],
            $GLOBALS['ci_test_helper_calls']
        );
    }

    public static function setInstance(object $instance): void
    {
        $GLOBALS['core_controller_instance'] = $instance;
    }
}

if (!function_exists('get_instance')) {
    // Declared by reference, matching real CodeIgniter's `function &get_instance()`,
    // so library code using the standard `$ci = &get_instance();` idiom (not just
    // `$ci = get_instance();`) doesn't fatal under PHP 8's "only variables should
    // be assigned by reference" check when run against this test double.
    function &get_instance()
    {
        return $GLOBALS['core_controller_instance'];
    }
}

final class CoreControllerFakeConfig
{
    public function item(string $key)
    {
        return match ($key) {
            'jwt_key' => 'unit-test-secret',
            'jwt_token_ttl' => 86400,
            default => null,
        };
    }
}

final class CoreControllerFakeLoader
{
    public array $libraries = [];
    public array $helpers = [];
    public array $models = [];

    public function __construct(private CI_Controller $owner)
    {
    }

    public function library(string $name, array $params = []): void
    {
        $this->libraries[] = $name;
        $factory = $GLOBALS['ci_test_library_factory'] ?? null;
        $instance = is_callable($factory) ? $factory($name, $params, $this->owner) : new stdClass();
        $this->owner->{$name} = $instance;
        $this->owner->{strtolower($name)} = $instance;
    }

    public function helper(string $name): void
    {
        $this->helpers[] = $name;
        $GLOBALS['ci_test_helper_calls'][] = $name;
    }

    public function model(string $name): void
    {
        $this->models[] = $name;
        $factory = $GLOBALS['ci_test_model_factory'] ?? null;
        $this->owner->{$name} = is_callable($factory) ? $factory($name, $this->owner) : new stdClass();
    }

    public function database(string $name = '', bool $return = false)
    {
        $factory = $GLOBALS['ci_test_database_factory'] ?? null;
        $database = is_callable($factory) ? $factory($name, $return, $this->owner) : new stdClass();
        if (!$return) {
            $this->owner->db = $database;
        }

        return $database;
    }
}

if (!class_exists('CI_Controller', false)) {
    class CI_Controller
    {
        public $load;
        public $session;
        public $config;
        public $uri;
        public $router;
        public $security;
        public $form_validation;
        public $db;
        private array $dynamic = [];

        public function __construct()
        {
            $this->config = new CoreControllerFakeConfig();
            $this->session = new stdClass();
            $this->uri = new stdClass();
            $this->router = new stdClass();
            $this->security = new stdClass();
            $this->form_validation = new stdClass();
            $this->db = new stdClass();
            $this->load = new CoreControllerFakeLoader($this);
            CoreControllerMockFactory::setInstance($this);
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

final class CoreControllerFakeInput
{
    public function __construct(private array $server = [], private array $headers = [], private array $get = [], private array $post = [])
    {
    }

    public function server(string $key)
    {
        return $this->server[$key] ?? null;
    }

    public function request_headers(): array
    {
        return $this->headers;
    }

    public function get(?string $key = null)
    {
        return $key === null ? $this->get : ($this->get[$key] ?? null);
    }

    public function post(?string $key = null)
    {
        return $key === null ? $this->post : ($this->post[$key] ?? null);
    }
}

require_once APPPATH . 'libraries/CreatorJwt.php';

final class CoreControllerFakeJwt extends CreatorJwt
{
    public function __construct(private ?array $data = null, private ?Throwable $throwable = null)
    {
    }

    public function DecodeToken($token): array
    {
        if ($this->throwable !== null) {
            throw $this->throwable;
        }

        return $this->data ?? ['branchID' => 7];
    }
}
