<?php
declare(strict_types=1);

if (!defined('BASEPATH')) {
    define('BASEPATH', __DIR__ . DIRECTORY_SEPARATOR);
}

if (!defined('ENVIRONMENT')) {
    define('ENVIRONMENT', 'testing');
}

if (!defined('FCPATH')) {
    define('FCPATH', dirname(__DIR__) . DIRECTORY_SEPARATOR);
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
        private array $dynamic = [];

        public function __construct()
        {
            $this->load = new class($this) {
                public function __construct(private CI_Controller $owner) {}

                public function model(string $name): void
                {
                    $factory = $GLOBALS['ci_test_model_factory'] ?? null;
                    if (is_callable($factory)) {
                        $this->owner->{$name} = $factory($name, $this->owner);
                    }
                }

                public function helper(string $name): void {}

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

if (!class_exists('MY_Controller', false)) {
    class MY_Controller extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
        }

        public function validateRequest(string $expectedMethod): void
        {
            $expected = strtoupper($expectedMethod);
            $actual = '';
            $input = $this->__get('input');
            if (is_object($input) && method_exists($input, 'server')) {
                $actual = (string) $input->server('REQUEST_METHOD');
            } else {
                $actual = (string) ($_SERVER['REQUEST_METHOD'] ?? '');
            }
            $actual = strtoupper($actual);

            if ($actual !== $expected) {
                if (!defined('BAD_REQUEST')) {
                    define('BAD_REQUEST', 'BAD REQUEST');
                }
                http_response_code(400);
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
                throw new Error('__CI_BAD_REQUEST__');
            }
        }

        public function getJwtData(): array
        {
            $headers = [];
            $input = $this->__get('input');
            if (is_object($input) && method_exists($input, 'request_headers')) {
                $headers = (array) $input->request_headers();
            }
            $auth = $headers['Authorization'] ?? '';

            $objOfJwt = $this->__get('objOfJwt');
            if (!is_object($objOfJwt) || !method_exists($objOfJwt, 'DecodeToken')) {
                throw new Exception('JWT decoder not configured');
            }

            $decoded = $objOfJwt->DecodeToken($auth);
            return is_array($decoded) ? $decoded : [];
        }

        public function requireJwtData(): array
        {
            try {
                return $this->getJwtData();
            } catch (Throwable $throwable) {
                throw new Exception('Unauthorized', 401, $throwable);
            }
        }

        public function getRawRequestBody(): string
        {
            $rawInput = $this->__get('rawInput');
            if (is_string($rawInput)) {
                return $rawInput;
            }

            $raw = file_get_contents('php://input');
            return is_string($raw) ? $raw : '';
        }

        public function getJsonBody(): array
        {
            if (method_exists($this, 'getJsonInput')) {
                $jsonInput = $this->getJsonInput();
                if (is_array($jsonInput) && $jsonInput !== []) {
                    return $jsonInput;
                }
            }

            $raw = $this->getRawRequestBody();
            if (trim($raw) === '') {
                return [];
            }

            $decoded = json_decode($raw, true);
            return is_array($decoded) ? $decoded : [];
        }

        public function response(int $code, string $message, array $data = []): void
        {
            http_response_code($code);
            echo json_encode([
                'Status' => $code === 200 ? 'Success' : 'Failed',
                'data' => $data,
                'msg' => $message,
            ]);
            if (!empty($GLOBALS['ci_test_throw_on_response'])) {
                throw new Error('__CI_RESPONSE__');
            }
        }
    }
}
