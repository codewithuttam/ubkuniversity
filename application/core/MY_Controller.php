<?php
defined('BASEPATH') || exit('No direct script access allowed');

class MY_Controller extends CI_Controller
{
    public $objOfJwt;
    private const API_ERROR_LOG_FILE = 'api_errors.log';

    public function __construct()
    {
        parent::__construct();
        require_once APPPATH . '/libraries/CreatorJwt.php';
        $this->objOfJwt = new CreatorJwt();
    }

    protected function validateRequest(string $method): void
    {
        if ($this->input->server('REQUEST_METHOD') != $method) {
            $this->response(400, BAD_REQUEST);
        }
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
        if (method_exists($this, 'getJsonInput')) {
            $jsonInput = $this->getJsonInput();
            if (is_array($jsonInput) && $jsonInput !== []) {
                return $jsonInput;
            }
        }
        $raw = $this->getRawRequestBody();
        if (trim($raw) !== '') {
            $decoded = json_decode($raw, true);

            if (is_array($decoded) && $decoded !== []) {
                return $decoded;
            }
        }
        $postData = $this->input->post();

        return is_array($postData) ? $postData : [];
    }
}
