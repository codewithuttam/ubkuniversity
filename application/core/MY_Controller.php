<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * @property CI_Form_validation $form_validation
 * @property CI_DB_query_builder|CI_DB_driver $db
 */
class MY_Controller extends CI_Controller
{
    public $objOfJwt;
    private const API_ERROR_LOG_FILE = 'api_errors.log';

    public function __construct()
    {
        parent::__construct();
        $this->load->helper('security');
        require_once APPPATH . '/libraries/CreatorJwt.php';
        $this->objOfJwt = new CreatorJwt();
    }

    /**
     * Validates the HTTP request method, reads request data using getJsonBody(),
     * sanitizes it recursively via xssClean(), and returns the sanitized array.
     *
     * Backward compatible: existing controllers that ignore the return value will
     * continue to work (they still get method validation and standard responses).
     *
     * @param string $method
     * @return array<string, mixed>
     */
    protected function validateRequest(string $method): array
    {
        if ($this->input->server('REQUEST_METHOD') != $method) {
            $this->response(400, BAD_REQUEST);
        }
        return $this->getJsonBody();
    }

    /**
     * Recursively sanitizes strings and nested arrays using CodeIgniter's xss_clean().
     * Non-string scalars (int, float, bool) and null are returned as-is.
     *
     * @param mixed $data
     * @return mixed
     */
    protected function xssClean($data)
    {
        $cleaned = $data;

        if (is_array($data)) {
            $result = [];
            foreach ($data as $key => $value) {
                $result[$key] = $this->xssClean($value);
            }
            $cleaned = $result;
        } elseif (is_string($data)) {
            $cleaned = function_exists('xss_clean') ? xss_clean($data) : $data;
        }

        return $cleaned;
    }

    protected function getJwtData()
    {
        $header = $this->input->request_headers();
        $authorizationHeader = $header['authorization'] ?? ($header['Authorization'] ?? null);
        return $this->objOfJwt->DecodeToken($authorizationHeader);
    }

    /**
     * @return array<string, mixed>
     */
    protected function requireJwtData()
    {
        try {
            return (array) $this->getJwtData();
        } catch (Throwable $throwable) {
            $this->response(401, 'Unauthorized');
        }
    }

    protected function response(int $code, string $message, array $data = []): void
    {
        http_response_code($code);
        echo json_encode([
            'Status' => $code == 200 ? 'Success' : 'Failed',
            'data' => $data,
            'msg' => $message
        ]);
        if (defined('ENVIRONMENT') && ENVIRONMENT === 'testing') {
            return;
        }
        exit;
    }

    /**
     * @param string $context
     * @param string $errorId
     * @param Throwable $throwable
     * @return void
     */
    protected function logApiError(string $context, string $errorId, Throwable $throwable): void
    {
        $logPath = APPPATH . 'logs/' . self::API_ERROR_LOG_FILE;
        $method = isset($_SERVER['REQUEST_METHOD']) ? (string) $_SERVER['REQUEST_METHOD'] : '';
        $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
        $time = date('Y-m-d H:i:s');

        $line = '[' . $time . '][' . $context . '][' . $errorId . '][' . $method . ' ' . $uri . '] ' .
            $throwable->getMessage() . PHP_EOL . $throwable->getTraceAsString() . PHP_EOL . PHP_EOL;

        @file_put_contents($logPath, $line, FILE_APPEND | LOCK_EX);
    }

    /**
     * @return string
     */
    protected function getRawRequestBody(): string
    {
        $injected = $this->rawInput ?? null;
        if (is_string($injected)) {
            return $injected;
        }

        $raw = file_get_contents('php://input');
        return is_string($raw) ? $raw : '';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getJsonBody(): array
    {
        $data = $this->getJsonInputData();

        if ($data === []) {
            $data = $this->getDecodedRawBody();
        }

        if ($data === []) {
            $data = $this->getPostData();
        }

        if ($data === []) {
            $data = $this->getGetData();
        }

        return $data;
    }

    protected function getJsonInputData(): array
    {
        if (!method_exists($this, 'getJsonInput')) {
            return [];
        }

        $jsonInput = $this->getJsonInput();
        $data = is_array($jsonInput) ? $jsonInput : [];
        $cleaned = $this->xssClean($data);
        return is_array($cleaned) ? $cleaned : [];
    }

    protected function getDecodedRawBody(): array
    {
        $raw = (string) $this->getRawRequestBody();
        if ($raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        $data = is_array($decoded) ? $decoded : [];
        $cleaned = $this->xssClean($data);
        return is_array($cleaned) ? $cleaned : [];
    }

    protected function getPostData(): array
    {
        $postData = $this->input->post(null, true);
        return is_array($postData) ? $postData : [];
    }

    protected function getGetData(): array
    {
        $getData = $this->input->get(null, true);
        return is_array($getData) ? $getData : [];
    }
}
