<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/SecurityLog.php';

/**
 * @property CI_Form_validation $form_validation
 * @property CI_DB_query_builder|CI_DB_driver|CI_DB_mysqli_driver $db
 * @property CI_Config $config
 * @property CI_Loader $load
 */
class MY_Controller extends CI_Controller
{
    protected CreatorJwt $objOfJwt;

    private const API_ERROR_LOG_FILE = 'api_errors.log';

    public function __construct()
    {
        parent::__construct();
        $this->load->helper('security');
        require_once APPPATH . 'libraries/CreatorJwt.php';
        $this->objOfJwt = new CreatorJwt();
        $this->enforceTwoFactorForProtectedAction();
    }

    /**
     * Google Authenticator gate for the controller/method pairs listed in
     * application/config/two_factor.php ('protected_actions' - every fees
     * modify/delete endpoint). Runs before the action; the code travels in
     * the X-OTP-Code header. See docs/api/two-factor-authentication.md.
     */
    private function enforceTwoFactorForProtectedAction(): void
    {
        if (
            !isset($this->router, $this->config)
            || !$this->router instanceof CI_Router
            || !$this->config instanceof CI_Config
        ) {
            return;
        }

        $this->config->load('two_factor', true);
        $protected = (array) $this->config->item('protected_actions', 'two_factor');
        $method = strtolower((string) $this->router->fetch_method());
        $httpVerb = strtoupper((string) $this->input->server('REQUEST_METHOD'));
        $isProtected = false;
        foreach ($protected as $controller => $methods) {
            if (strcasecmp($controller, get_class($this)) !== 0) {
                continue;
            }
            // Entry is "method" (any HTTP verb) or "method:VERB" (that verb only).
            foreach ((array) $methods as $entry) {
                $parts = explode(':', (string) $entry, 2);
                if (
                    strtolower($parts[0]) === $method
                    && (!isset($parts[1]) || strtoupper($parts[1]) === $httpVerb)
                ) {
                    $isProtected = true;
                    break;
                }
            }
            break;
        }
        if (!$isProtected) {
            return;
        }

        try {
            $jwtData = (array) $this->getJwtData();
        } catch (Throwable $throwable) {
            $this->response(401, 'Unauthorized');
            return;
        }

        $this->load->library('TwoFactorService');
        $header = (string) $this->twofactorservice->config('otp_header', 'X-OTP-Code');
        $otp = (string) $this->input->get_request_header($header, true);

        $result = $this->twofactorservice->authorizeProtectedAction($jwtData, $otp);
        if (!$result['allowed']) {
            $this->response($result['code'], $result['message'], array(
                'two_factor_required' => true,
                'error_code'          => $result['error_code'],
            ));
        }
    }

    /**
     * Validate request method.
     *
     * @param string $method
     * @return array<string,mixed>
     */
    protected function validateRequest(string $method): array
    {
        if ($this->input->server('REQUEST_METHOD') !== $method) {
            $this->response(400, BAD_REQUEST);
        }

        return $this->getJsonBody();
    }

    /**
     * Recursively sanitize input.
     *
     * @param mixed $data
     * @return mixed
     */
    protected function xssClean($data)
    {
        if (is_array($data)) {
            foreach ($data as $key => $value) {
                $data[$key] = $this->xssClean($value);
            }

            return $data;
        }

        if (is_string($data)) {
            return function_exists('xss_clean')
                ? xss_clean($data)
                : $data;
        }

        return $data;
    }

    /**
     * Normalize and sanitize request data.
     *
     * @param mixed $data
     * @return array<string,mixed>
     */
    protected function normalizeRequestData($data): array
    {
        if (!is_array($data)) {
            return [];
        }

        $cleaned = $this->xssClean($data);

        return is_array($cleaned) ? $cleaned : [];
    }

    /**
     * Decode JWT.
     *
     * @return mixed
     */
    protected function getJwtData()
    {
        $headers = $this->input->request_headers();

        $authorizationHeader = $headers['authorization']
            ?? $headers['Authorization']
            ?? null;

        return $this->objOfJwt->DecodeToken($authorizationHeader);
    }

    /**
     * Require JWT.
     *
     * @return array<string,mixed>
     */
    protected function requireJwtData(): array
    {
        try {
            return (array) $this->getJwtData();
        } catch (Throwable $throwable) {
            $this->response(401, 'Unauthorized');
        }

        return [];
    }

    /**
     * Standard API response.
     *
     * Passing $errors (even an empty array) switches the payload to the
     * {status, message, data, errors} envelope used by newer API modules
     * (e.g. api/staff_attendance/*). Omitting it keeps the legacy
     * {Status, data, msg} envelope every existing controller relies on.
     */
    protected function response(
        int $code,
        string $message,
        mixed $data = [],
        ?array $errors = null
    ): void {
        http_response_code($code);

        $payload = $errors === null
            ? [
                'Status' => $code === 200 ? 'Success' : 'Failed',
                'data'   => $data,
                'msg'    => $message
            ]
            : [
                'Status'  => $code === 200 ? 'Success' : 'Failed',
                'message' => $message,
                'data'    => $data,
                'errors'  => $errors
            ];

        echo json_encode($payload);

        if (defined('ENVIRONMENT') && ENVIRONMENT === 'testing') {
            return;
        }
        exit;
    }

    /**
     * The current institution's word for a term (see
     * config/institution_profiles.php), for API messages: "Section" for a
     * school, "Year" for a college. Falls back to the school word when the
     * request has no valid token.
     */
    protected function institutionWord(string $key, bool $plural = false): string
    {
        if (!class_exists('InstitutionProfileService', false)) {
            require_once APPPATH . 'libraries/InstitutionProfileService.php';
        }
        try {
            $jwtData = (array) $this->getJwtData();
            if (!function_exists('institution_term')) {
                require_once APPPATH . 'helpers/institution_helper.php';
            }

            return institution_term((int) ($jwtData['branchID'] ?? 0), $key, $plural);
        } catch (Throwable $throwable) {
            return InstitutionProfileService::schoolTerm($key, $plural);
        }
    }

    /**
     * Build a pagination metadata block for list endpoints.
     *
     * @return array<string,int>
     */
    protected function paginationMeta(int $total, int $page, int $limit): array
    {
        $page = max(1, $page);
        $limit = max(1, $limit);

        return [
            'page'         => $page,
            'limit'        => $limit,
            'total'        => $total,
            'total_pages'  => (int) ceil($total / $limit)
        ];
    }

    /**
     * Log API exception.
     */
    protected function logApiError(
        string $context,
        string $errorId,
        Throwable $throwable
    ): void {
        $logDirectory = (string) $this->config->item('log_path');
        if (!is_dir($logDirectory)) {
            @mkdir($logDirectory, 0755, true);
        }
        $logPath = $logDirectory . self::API_ERROR_LOG_FILE;

        $method = $_SERVER['REQUEST_METHOD'] ?? '';
        $uri = $_SERVER['REQUEST_URI'] ?? '';

        $line =
            '[' . date('Y-m-d H:i:s') . ']' .
            '[' . $context . ']' .
            '[' . $errorId . ']' .
            '[' . $method . ' ' . $uri . '] ' .
            $throwable->getMessage() .
            PHP_EOL .
            $throwable->getTraceAsString() .
            PHP_EOL .
            PHP_EOL;

        @file_put_contents(
            $logPath,
            $line,
            FILE_APPEND | LOCK_EX
        );
    }

    /**
     * Raw request body.
     */
    protected function getRawRequestBody(): string
    {
        if (isset($this->rawInput) && is_string($this->rawInput)) {
            return $this->rawInput;
        }

        $raw = file_get_contents('php://input');

        return is_string($raw) ? $raw : '';
    }

    /**
     * Get request body from available sources.
     *
     * @return array<string,mixed>
     */
    protected function getJsonBody(): array
    {
        foreach (
            [
                'getJsonInputData',
                'getDecodedRawBody',
                'getPostData',
                'getGetData'
            ] as $method
        ) {

            $data = $this->{$method}();

            if ($data !== []) {
                return $data;
            }
        }

        return [];
    }

    /**
     * Get CI JSON input.
     *
     * @return array<string,mixed>
     */
    protected function getJsonInputData(): array
    {
        if (!method_exists($this, 'getJsonInput')) {
            return [];
        }

        return $this->normalizeRequestData(
            $this->getJsonInput()
        );
    }

    /**
     * Decode raw JSON request.
     *
     * @return array<string,mixed>
     */
    protected function getDecodedRawBody(): array
    {
        $raw = $this->getRawRequestBody();

        if ($raw === '') {
            return [];
        }

        return $this->normalizeRequestData(
            json_decode($raw, true)
        );
    }

    /**
     * Get POST data.
     *
     * @return array<string,mixed>
     */
    protected function getPostData(): array
    {
        return $this->normalizeRequestData(
            $this->input->post(null, true)
        );
    }

    /**
     * Get GET data.
     *
     * @return array<string,mixed>
     */
    protected function getGetData(): array
    {
        return $this->normalizeRequestData(
            $this->input->get(null, true)
        );
    }
}
