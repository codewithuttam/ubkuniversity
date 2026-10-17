<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/PaymentGateway.php';
require_once __DIR__ . '/PaymentGatewayException.php';

use Juspay\JuspayEnvironment;
use Juspay\JuspayLogLevel;
use Juspay\RequestOptions;
use Juspay\Model\JuspayJWT;
use Juspay\Model\OrderSession;
use Juspay\Model\Order;
use Juspay\Exception\JuspayException;

/**
 * HDFC SmartGateway adapter, ported from the working Core-PHP reference at
 * E:\xampp\htdocs\HDFC_pay (initiateJuspayPayment.php / handleJuspayResponse.php
 * / Program.php) onto the juspay/expresscheckout-php-sdk v2.0.4 Composer
 * package. Only the gateway-communication logic was ported - the reference
 * project's DB writes (fee_receipt/hdfc_trans/etc, inside Program.php::PHPKit)
 * are school-fee business logic and are intentionally NOT here; that's
 * PaymentService's job, reusing the existing FeesCollectionModel/
 * FeesAccountingService pipeline.
 *
 * Two SDK quirks this class works around (verified against the actually
 * installed v2.0.4 source, not assumed from the reference project):
 *
 * 1. Juspay\Model\JuspayResponse holds decoded response data in a *static*
 *    property shared by every Order/OrderSession/Refund instance in the
 *    process (`JuspayResponse::$result`, and separately `JuspayEntity::$result`
 *    for property lookups that miss on the subclass). So every needed field
 *    is read out into a plain array immediately after each SDK call, before
 *    this class ever makes a second SDK call - never hold two SDK response
 *    objects "alive" across calls and compare their properties later.
 * 2. JuspayResponse::__get() does a raw array lookup with no __isset guard
 *    (`return self::$result[$name];`), so both `isset($obj->prop)` (always
 *    false - PHP never calls __get for isset()/?? checks when __isset isn't
 *    defined, so it can't help here) and a bare `$obj->prop ?? $default`
 *    (PHP still ends up calling __get(), and the "Undefined array key"
 *    warning from inside it is NOT suppressed by the caller's ??, since that
 *    only covers the fetch itself, not warnings raised inside a function it
 *    calls) will surface a warning for a field the response didn't include.
 *    Every optional/uncertain field is therefore read through self::prop(),
 *    which uses @ (which DOES suppress warnings raised inside the call) to
 *    read it safely - confirmed against this SDK's actual runtime behaviour,
 *    not assumed.
 */
class HdfcSmartGateway implements PaymentGatewayInterface
{
    /** @var array<string,mixed> */
    private array $config;

    private bool $environmentReady = false;

    /**
     * @param array<string,mixed> $config Decrypted config for one tenant:
     *   merchant_id, key_uuid, payment_page_client_id, private_key (PEM),
     *   public_key (PEM), environment ('sandbox'|'production'), base_url (optional override).
     */
    public function __construct(array $config)
    {
        $this->config = $config;
        get_instance()->load->helper('logs_helper');
    }

    public function createPayment(array $paymentData): array
    {
        $this->bootstrapEnvironment();

        $orderId = (string) ($paymentData['order_id'] ?? '');
        $amount = $paymentData['amount'] ?? null;
        $customerId = (string) ($paymentData['customer_id'] ?? '');
        $branchId = (string) ($paymentData['branch_id'] ?? '');
        $returnUrl = (string) ($paymentData['return_url'] ?? '');

        if ($orderId === '' || $amount === null || $customerId === '' || $returnUrl === '') {
            throw new PaymentGatewayException('order_id, amount, customer_id and return_url are required.', 'INVALID_PAYMENT_DATA');
        }

        $params = [
            'amount' => number_format((float) $amount, 2, '.', ''),
            'currency' => 'INR',
            'order_id' => $orderId,
            'customer_id' => $customerId,
            'merchant_id' => (string) $this->config['merchant_id'],
            'payment_page_client_id' => (string) $this->config['payment_page_client_id'],
            'action' => 'paymentPage',
            // HDFC is handed our own backend return endpoint, not
            // $returnUrl directly, so the payment can be verified and
            // finalized server-side before the browser continues on to the
            // frontend - see buildGatewayReturnUrl().
            // App (HyperSdkReact) flow gets no ?redirect= query: the SDK
            // closes only on an exact return_url match, and HDFC drops the
            // query string on the way back, so it would never match.
            'return_url' => $this->buildGatewayReturnUrl(
                $orderId,
                $branchId,
                !empty($paymentData['app_client']) ? '' : $returnUrl
            ),
            // udf1 carries the tenant branch id so the (unauthenticated,
            // no-JWT) webhook endpoint can resolve which schema to switch
            // to - see application/controllers/api/payment/PaymentWebhook.php.
            'udf1' => $branchId,
        ];

        if (!empty($paymentData['udf3'])) {
            $params['udf3'] = (string) $paymentData['udf3'];
        }

        $requestOptions = new RequestOptions();
        $requestOptions->withCustomerId($customerId);

        $logParams = $params;
        unset($logParams['merchant_id'], $logParams['payment_page_client_id']);
        writeLogFile('hdfcgateway', ['step' => 'createOrderSession:request', 'params' => $logParams], 'INFO=>' . $branchId);

        try {
            $session = $this->callCreateOrderSession($params, $requestOptions);
        } catch (JuspayException $exception) {
            throw $this->wrapException($exception, 'ORDER_SESSION_CREATE_FAILED', $branchId);
        }

        $status = self::prop($session, 'status');
        $sessionOrderId = self::prop($session, 'orderId');
        $sessionId = self::prop($session, 'id');
        $paymentLinks = self::prop($session, 'paymentLinks');
        $sdkPayload = self::prop($session, 'sdkPayload');

        // sdk_payload carries the client auth token - never logged.
        writeLogFile('hdfcgateway', [
            'step' => 'createOrderSession:response',
            'status' => $status,
            'order_id' => $sessionOrderId,
            'session_id' => $sessionId,
            'payment_links' => $paymentLinks,
        ], 'RESULT=>' . $branchId);

        if ($status !== 'NEW') {
            writeLogFile('hdfcgateway', ['step' => 'createOrderSession', 'error' => 'ORDER_SESSION_NOT_NEW', 'status' => $status], 'ERROR=>' . $branchId);
            throw new PaymentGatewayException('Unable to create payment session (status: ' . (string) $status . ').', 'ORDER_SESSION_NOT_NEW');
        }

        $checkoutUrl = is_array($paymentLinks) ? ($paymentLinks['web'] ?? null) : null;

        return [
            'status' => $status,
            'order_id' => $sessionOrderId,
            'session_id' => $sessionId,
            'checkout_url' => $checkoutUrl,
            'sdk_payload' => $sdkPayload,
        ];
    }

    public function getPaymentStatus(string $transactionId): array
    {
        $this->bootstrapEnvironment();

        if ($transactionId === '') {
            throw new PaymentGatewayException('transactionId is required.', 'INVALID_TRANSACTION_ID');
        }

        $params = ['order_id' => $transactionId];
        $requestOptions = new RequestOptions();
        writeLogFile('hdfcgateway', ['step' => 'orderStatus:request', 'order_id' => $transactionId], 'INFO');

        try {
            $order = $this->callOrderStatus($params, $requestOptions);
        } catch (JuspayException $exception) {
            throw $this->wrapException($exception, 'ORDER_STATUS_FAILED');
        }

        $amount = self::prop($order, 'amount');
        $returnedOrderId = (string) (self::prop($order, 'orderId') ?? '');

        // The status we act on must be for the exact order we asked about -
        // never fall back to the requested id, or a response for some other
        // order could be booked against this one.
        if ($returnedOrderId !== $transactionId) {
            writeLogFile('hdfcgateway', [
                'step' => 'orderStatus',
                'error' => 'ORDER_ID_MISMATCH',
                'requested' => $transactionId,
                'returned' => $returnedOrderId,
            ], 'ERROR');
            throw new PaymentGatewayException('Gateway status does not belong to the requested order.', 'ORDER_ID_MISMATCH');
        }

        $result = [
            'order_id' => $returnedOrderId,
            'status' => self::prop($order, 'status'),
            'amount' => $amount !== null ? (float) $amount : null,
            'txn_id' => self::prop($order, 'txnId'),
            'branch_id' => self::prop($order, 'udf1'),
            'student_ref' => self::prop($order, 'udf3'),
        ];
        writeLogFile('hdfcgateway', ['step' => 'orderStatus:response', 'result' => $result], 'RESULT=>' . ($result['branch_id'] ?? ''));

        return $result;
    }

    public function verifyPayment(array $response): array
    {
        $status = $response['status'] ?? null;

        $normalized = 'FAILED';
        if ($status === 'CHARGED') {
            $normalized = 'SUCCESS';
        } elseif (in_array($status, ['PENDING', 'PENDING_VBV'], true)) {
            $normalized = 'PENDING';
        }

        return [
            'status' => $normalized,
            'raw_status' => $status,
            'order_id' => $response['order_id'] ?? null,
            'amount' => $response['amount'] ?? null,
            'txn_id' => $response['txn_id'] ?? null,
            'branch_id' => $response['branch_id'] ?? null,
            'student_ref' => $response['student_ref'] ?? null,
        ];
    }

    /**
     * Validates the parameters HDFC posts to return_url (order_id, status,
     * status_id, signature, signature_algorithm) against the URL the order
     * was created with. The tester's exploit (CyRAACS report, "Parameter
     * Manipulation - Response Order ID") replayed a CHARGED callback for a
     * cheap order onto the return URL of an expensive failed one, so:
     *
     *  - the order_id inside the callback body must equal the order_id in
     *    the URL path; HDFC signs the body, so a swapped path no longer
     *    matches it;
     *  - when the tenant has HDFC's "Response Key" configured
     *    (config.response_key), the HMAC-SHA256 signature over the body is
     *    verified as well and an unsigned/forged callback is rejected.
     *
     * This never marks anything paid on its own - the caller still
     * re-fetches authoritative status via getPaymentStatus().
     *
     * @param array<string,mixed> $params Callback params (POST, or GET fallback).
     */
    public function assertReturnParamsValid(string $expectedOrderId, array $params): void
    {
        $callbackOrderId = (string) ($params['order_id'] ?? '');
        if ($callbackOrderId === '' || !hash_equals($expectedOrderId, $callbackOrderId)) {
            writeLogFile('hdfcgateway', [
                'step' => 'returnParams',
                'error' => 'RETURN_ORDER_ID_MISMATCH',
                'expected' => $expectedOrderId,
                'callback' => $callbackOrderId,
            ], 'ERROR');
            throw new PaymentGatewayException('Return callback does not belong to this order.', 'RETURN_ORDER_ID_MISMATCH');
        }

        $responseKey = (string) ($this->config['response_key'] ?? '');
        if ($responseKey === '') {
            return;
        }

        if (!self::isValidReturnSignature($params, $responseKey)) {
            writeLogFile('hdfcgateway', [
                'step' => 'returnParams',
                'error' => 'INVALID_RETURN_SIGNATURE',
                'order_id' => $expectedOrderId,
            ], 'ERROR');
            throw new PaymentGatewayException('Return callback signature is invalid.', 'INVALID_RETURN_SIGNATURE');
        }
    }

    /**
     * Juspay/HDFC return_url signature: drop signature + signature_algorithm,
     * urlencode each key/value, sort by key, join as k=v&k=v, urlencode the
     * whole string, then base64(HMAC-SHA256(string, response_key)).
     *
     * @param array<string,mixed> $params
     */
    private static function isValidReturnSignature(array $params, string $responseKey): bool
    {
        $received = (string) ($params['signature'] ?? '');
        $algorithm = strtoupper((string) ($params['signature_algorithm'] ?? ''));
        if ($received === '' || $algorithm !== 'HMAC-SHA256') {
            return false;
        }

        unset($params['signature'], $params['signature_algorithm']);

        $encoded = [];
        foreach ($params as $key => $value) {
            if (is_array($value)) {
                return false;
            }
            $encoded[urlencode((string) $key)] = urlencode((string) $value);
        }
        ksort($encoded);

        $pairs = [];
        foreach ($encoded as $key => $value) {
            $pairs[] = $key . '=' . $value;
        }

        $expected = base64_encode(hash_hmac('sha256', urlencode(implode('&', $pairs)), $responseKey, true));

        // Form decoding may already have turned the base64 '+' into a space.
        return hash_equals($expected, $received)
            || hash_equals($expected, str_replace(' ', '+', $received));
    }

    public function processWebhook(array $payload): array
    {
        // Never trust the inbound payload's own status field - the reference
        // project has no webhook endpoint at all, so there's no confirmed
        // signature/HMAC scheme to verify it against. Instead the payload is
        // used only to learn which order_id to ask HDFC about, then the
        // authoritative status is re-fetched server-side via Order::status()
        // (the same encrypted, key-pair-authenticated call already used for
        // browser-return verification).
        $orderId = (string) ($payload['order_id'] ?? $payload['orderId'] ?? '');
        writeLogFile('hdfcgateway', [
            'step' => 'processWebhook',
            'order_id' => $orderId,
            'payload_status' => $payload['status'] ?? null,
        ], 'INFO=>' . ($payload['udf1'] ?? ''));

        if ($orderId === '') {
            writeLogFile('hdfcgateway', ['step' => 'processWebhook', 'error' => 'INVALID_WEBHOOK_PAYLOAD'], 'ERROR=>' . ($payload['udf1'] ?? ''));
            throw new PaymentGatewayException('Webhook payload missing order_id.', 'INVALID_WEBHOOK_PAYLOAD');
        }

        $status = $this->getPaymentStatus($orderId);

        return $this->verifyPayment($status);
    }

    public function refund(array $refundData): array
    {
        $this->bootstrapEnvironment();

        $orderId = (string) ($refundData['order_id'] ?? '');
        $amount = $refundData['amount'] ?? null;

        if ($orderId === '' || $amount === null) {
            throw new PaymentGatewayException('order_id and amount are required for a refund.', 'INVALID_REFUND_DATA');
        }

        $params = [
            'order_id' => $orderId,
            'amount' => number_format((float) $amount, 2, '.', ''),
            'unique_request_id' => (string) ($refundData['unique_request_id'] ?? uniqid('rfnd_', true)),
        ];
        writeLogFile('hdfcgateway', ['step' => 'refund:request', 'params' => $params], 'INFO');

        try {
            $order = $this->callOrderRefund($params);
        } catch (JuspayException $exception) {
            throw $this->wrapException($exception, 'REFUND_FAILED');
        }

        $result = [
            'order_id' => self::prop($order, 'orderId') ?? $orderId,
            'status' => self::prop($order, 'status'),
            'refunded' => self::prop($order, 'amountRefunded'),
        ];
        writeLogFile('hdfcgateway', ['step' => 'refund:response', 'result' => $result], 'RESULT');

        return $result;
    }

    /**
     * The URL actually handed to HDFC as return_url is our own backend
     * endpoint (PaymentWebhook::hdfcReturn()), not $frontendReturnUrl
     * directly - that endpoint re-verifies and finalizes the payment
     * server-side (same idempotent PaymentService::finalize() the
     * JWT-authenticated verify() call and the webhook already use) before
     * bouncing the browser on to $frontendReturnUrl. branch_id has to
     * travel in the URL itself since this lands with no JWT/session to
     * resolve the tenant from otherwise - the same constraint the webhook
     * already has for udf1.
     *
     * branch_id/order_id are placed as URL path segments, not query params -
     * HDFC's bank/ACS redirect back to return_url drops the query string
     * (confirmed via the webserver access log: the real callback hits this
     * endpoint with no "?" at all), so anything required to resolve the
     * tenant and finalize the order has to survive in the path instead.
     * $frontendReturnUrl is comparatively best-effort (only used for the
     * final bounce-to-app UX), so it stays a query param - see
     * redirectToFrontend()'s plain-HTML fallback for when it doesn't
     * survive.
     */
    private function buildGatewayReturnUrl(string $orderId, string $branchId, string $frontendReturnUrl): string
    {
        $path = rtrim(base_url(), '/') . '/api/payment/return/hdfc/'
            . rawurlencode($branchId) . '/' . rawurlencode($orderId);

        if ($frontendReturnUrl !== '') {
            $path .= '?' . http_build_query(['redirect' => $frontendReturnUrl]);
        }

        return $path;
    }

    /**
     * Safely reads a possibly-absent property off an SDK response object
     * (Order/OrderSession/...). @ is required, not just ??  - see class
     * docblock point 2.
     *
     * @return mixed
     */
    private static function prop(object $sdkObject, string $name)
    {
        return @$sdkObject->{$name};
    }

    public function validateConfiguration(): array
    {
        $errors = [];

        foreach (['merchant_id', 'key_uuid', 'payment_page_client_id', 'private_key', 'public_key'] as $field) {
            if (empty($this->config[$field])) {
                $errors[] = "Missing required field: {$field}";
            }
        }

        if (!empty($this->config['private_key']) && @openssl_pkey_get_private($this->config['private_key']) === false) {
            $errors[] = 'private_key is not a valid PEM private key.';
        }

        if (!empty($this->config['public_key']) && @openssl_pkey_get_public($this->config['public_key']) === false) {
            $errors[] = 'public_key is not a valid PEM public key.';
        }

        return [
            'valid' => $errors === [],
            'errors' => $errors,
        ];
    }

    /**
     * Re-asserts the SDK's process-wide static environment on every call
     * rather than only in the constructor - JuspayEnvironment::init() is a
     * static singleton (see class docblock), and this gateway instance may
     * not be the only thing in the request that touches it.
     */
    private function bootstrapEnvironment(): void
    {
        $validation = $this->validateConfiguration();
        if (!$validation['valid']) {
            writeLogFile('hdfcgateway', ['step' => 'bootstrapEnvironment', 'errors' => $validation['errors']], 'ERROR');
            throw new PaymentGatewayException(
                'HDFC SmartGateway is not configured correctly.',
                'INVALID_GATEWAY_CONFIGURATION'
            );
        }

        $baseUrl = $this->resolveBaseUrl();
        $logDir = rtrim((string) get_instance()->config->item('payment_secure_path'), '/\\') . DIRECTORY_SEPARATOR . 'logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0750, true);
        }

        $juspayJwt = new JuspayJWT(
            (string) $this->config['key_uuid'],
            (string) $this->config['public_key'],
            (string) $this->config['private_key']
        );

        JuspayEnvironment::init()
            ->withBaseUrl($baseUrl)
            ->withMerchantId((string) $this->config['merchant_id'])
            ->withJuspayJWT($juspayJwt)
            // Debug level logs the full decrypted request/response body for
            // every order (same output as HDFC_pay's sample) - required by
            // HDFC for approval. Written to juspay_sdk-YYYY-MM-DD.log.
            ->withLogFilePath($logDir . DIRECTORY_SEPARATOR . 'juspay_sdk.log')
            ->withLogLevel(JuspayLogLevel::Debug);

        $this->environmentReady = true;
    }

    /**
     * Thin seams around the three SDK static calls this class makes. Kept
     * as overridable protected methods (not called directly) purely so
     * tests can substitute fixture Order/OrderSession objects
     * (new Order([...]) works fine standalone - see class docblock) without
     * making a real network call - production code never overrides these.
     */
    protected function callCreateOrderSession(array $params, RequestOptions $requestOptions): OrderSession
    {
        return OrderSession::create($params, $requestOptions);
    }

    protected function callOrderStatus(array $params, RequestOptions $requestOptions): Order
    {
        return Order::status($params, $requestOptions);
    }

    protected function callOrderRefund(array $params): Order
    {
        return Order::refund($params);
    }

    private function resolveBaseUrl(): string
    {
        if (!empty($this->config['base_url'])) {
            // The SDK appends paths like "/v4/session", so a trailing slash
            // here produces "//v4/session", which HDFC answers with a 404.
            return rtrim(trim((string) $this->config['base_url']), '/');
        }

        $environment = (string) ($this->config['environment'] ?? 'production');

        // HDFC SmartGateway's production host, confirmed against the working
        // reference project. HDFC has not published a distinct sandbox host
        // in anything this migration had access to, so a sandbox tenant must
        // set base_url explicitly via the gateway config until one is
        // confirmed - this never silently sends sandbox traffic to production.
        if ($environment === 'sandbox') {
            throw new PaymentGatewayException(
                'Sandbox environment requires an explicit base_url in the gateway configuration.',
                'MISSING_SANDBOX_BASE_URL'
            );
        }

        return 'https://smartgateway.hdfcbank.com';
    }

    private function wrapException(JuspayException $exception, string $errorCode, string $branchId = ''): PaymentGatewayException
    {
        // Deliberately drop $exception->getErrorMessage()/getHttpResponseCode()
        // from anything caller-facing - those can contain HDFC-side detail
        // not meant for end users. The SDK already logs full detail itself
        // (JuspayEnvironment::$logger, wired to <payment_secure_path>/logs above).
        // The server-side log file is the one place that detail is kept.
        writeLogFile('hdfcgateway', [
            'error_code' => $errorCode,
            'message' => $exception->getMessage(),
            'status' => $exception->getStatus(),
            'sdk_error_code' => $exception->getErrorCode(),
            'error_message' => $exception->getErrorMessage(),
            'http_code' => $exception->getHttpResponseCode(),
        ], 'ERROR=>' . $branchId);

        return new PaymentGatewayException('HDFC SmartGateway request failed.', $errorCode, $exception);
    }
}
