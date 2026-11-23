<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/*
    Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
    © CODE COPY RIGHT: UBK INFOTCH PVT LTD
    ® ALL RIGHT RESERVED
*/
require_once APPPATH . 'services/PaymentService.php';
require_once APPPATH . 'services/PaymentGatewayConfigService.php';

/**
 * Server-to-server webhook receiver - intentionally NOT JWT-authenticated
 * (Db_switcher's post_controller_constructor hook no-ops when there's no
 * Authorization header at all, so this reaches here with the default DB
 * connection still active). Tenant resolution has to happen inside the
 * action itself, the same way the CLI BackgroundJobWorker does it
 * (application/workers/BackgroundJobWorker.php::activateTenantDatabase()),
 * since there's no JWT to read a schema_name out of.
 *
 * The webhook body's own fields are never trusted for payment status -
 * PaymentService::handleWebhook() -> HdfcSmartGateway::processWebhook()
 * re-fetches authoritative status from HDFC itself before anything is
 * written. udf1 (branch id, embedded at order-creation time - see
 * HdfcSmartGateway::createPayment()) is used only to pick which tenant's
 * credentials to query with; if it's wrong/forged, that tenant's merchant
 * keys simply won't match the real order at HDFC, and
 * PaymentService::finalize()'s branch_id/amount checks against the staged
 * before_paymentgateway row reject anything that still slips through.
 */
class PaymentWebhook extends My_Controller
{
    private const INVALID_SIGNATURE = 'Invalid signature';
    private const LOG_ERROR = 'ERROR=>';

    public function __construct()
    {
        parent::__construct();
        $this->load->helper('logs_helper');
    }
    public function hdfc()
    {
        $payload = json_decode($this->getRawRequestBody(), true);
        if (!is_array($payload)) {
            $payload = [];
        }

        $branchID = (int) ($payload['udf1'] ?? 0);
        writeLogFile('hdfc', ['payload' => $payload], 'INFO=>' . $branchID);

        if ($branchID <= 0) {
            error_log('[PaymentWebhook::hdfc] Missing/invalid udf1 (branch id) in webhook payload.');
            writeLogFile('hdfc', ['error' => 'Missing/invalid udf1 (branch id)'], self::LOG_ERROR . $branchID);
            $this->ackWebhook();
            return;
        }

        try {
            $this->load->library('TenantDbSwitcher');
            $schemaName = $this->tenantdbswitcher->resolveSchemaNameByBranchId($this, $branchID);
            if ($schemaName === null) {
                error_log(sprintf('[PaymentWebhook::hdfc] Unable to resolve tenant schema for branch %d.', $branchID));
                writeLogFile('hdfc', ['error' => 'Unable to resolve tenant schema'], self::LOG_ERROR . $branchID);
                $this->ackWebhook();
                return;
            }

            $this->tenantdbswitcher->activate($this, $schemaName);
            writeLogFile('hdfc', ['schema' => $schemaName], 'INFO=>' . $branchID);

            $paymentService = new PaymentService();
            $result = $paymentService->handleWebhook($branchID, 'hdfc_smartgateway', $payload);
            writeLogFile('hdfc', $result, 'RESULT=>' . $branchID);

            $this->ackWebhook();
        } catch (PaymentGatewayException | InvalidArgumentException | UnexpectedValueException $exception) {
            // Structurally/business invalid - retrying won't help, so still
            // acknowledge (200) to stop the gateway from resending.
            error_log('[PaymentWebhook::hdfc] ' . get_class($exception) . ': ' . $exception->getMessage());
            writeLogFile('hdfc', ['error' => $exception->getMessage(), 'type' => get_class($exception)], self::LOG_ERROR . $branchID);
            $this->ackWebhook();
        } catch (Throwable $throwable) {
            // Likely transient infrastructure failure (DB down, etc.) - a
            // non-200 lets the gateway's own retry mechanism try again later.
            error_log('[PaymentWebhook::hdfc] ' . $throwable->getMessage());
            writeLogFile('hdfc', ['error' => $throwable->getMessage()], self::LOG_ERROR . $branchID);
            http_response_code(500);
            echo json_encode(['status' => 'error']);
        }
    }

    /**
     * Browser-return landing target for HDFC's hosted checkout page -
     * intentionally NOT JWT-authenticated for the same reason hdfc() above
     * isn't: the browser lands here straight from HDFC with no
     * Authorization header. Reached via
     * HdfcSmartGateway::buildGatewayReturnUrl(), which rewrites whatever
     * return_url the frontend passed to Payment::create() into this
     * endpoint - embedding branch_id/order_id/redirect - so the payment
     * gets verified and finalized here before the browser continues on to
     * the frontend's own confirmation page. The RN app's HyperSdkReact flow
     * calls Payment::verify() itself and won't normally reach this at all;
     * this exists for webview/ACS/3DS-style redirect fallbacks.
     *
     * branch_id/order_id are read from the URI path segments
     * HdfcSmartGateway::buildGatewayReturnUrl() now embeds them as - HDFC's
     * bank/ACS redirect back here drops the query string entirely (confirmed
     * via the webserver access log). The $_GET fallback only covers an order
     * created before this change, whose return_url still points at the old
     * query-string-only route.
     */
    public function hdfcReturn($branchIDParam = null, $orderIdParam = null)
    {
        if ($branchIDParam !== null) {
            $branchID = (int) $branchIDParam;
        } else {
            $branchID = (int) ($this->input->get('branch_id') ?: 0);
        }

        if ($orderIdParam !== null) {
            $orderId = (string) $orderIdParam;
        } else {
            $orderId = (string) ($this->input->get('order_id') ?: '');
        }

        $redirect = (string) ($this->input->get('redirect') ?: '');
        writeLogFile('hdfcReturn', [
            'order_id' => $orderId,
            'redirect' => $redirect,
            'query' => $this->input->get(),
            'post' => $this->input->post(),
        ], 'INFO=>' . $branchID);

        if ($branchID <= 0 || $orderId === '') {
            writeLogFile('hdfcReturn', ['error' => 'Missing branch_id or order_id'], self::LOG_ERROR . $branchID);
            http_response_code(400);
            echo 'Missing branch_id or order_id.';
            return;
        }

        $status = 'FAILED';

        try {
            $this->load->library('TenantDbSwitcher');
            $schemaName = $this->tenantdbswitcher->resolveSchemaNameByBranchId($this, $branchID);
            if ($schemaName === null) {
                error_log(sprintf('[PaymentWebhook::hdfcReturn] Unable to resolve tenant schema for branch %d.', $branchID));
                writeLogFile('hdfcReturn', ['error' => 'Unable to resolve tenant schema', 'order_id' => $orderId], self::LOG_ERROR . $branchID);
            } else {
                $this->tenantdbswitcher->activate($this, $schemaName);

                $paymentService = new PaymentService();

                // The callback body (order_id/status/signature, signed by
                // HDFC) must belong to the order in the URL path - rejects a
                // CHARGED callback for one order replayed onto another
                // order's return URL. Throws, so nothing is finalized.
                $gateway = $paymentService->getGateway($branchID, 'hdfc_smartgateway');
                if (!$gateway instanceof HdfcSmartGateway) {
                    throw new RuntimeException('hdfc_smartgateway is not an HdfcSmartGateway instance.');
                }
                $gateway->assertReturnParamsValid($orderId, $this->getHdfcCallbackParams());

                // No staff/role available on an anonymous browser return -
                // same "System" attribution the webhook uses. Idempotent:
                // if the webhook already finalized this order, finalize()
                // just returns the existing receipt instead of double-booking.
                $result = $paymentService->verifyAndFinalize($branchID, 0, 'System', 'hdfc_smartgateway', $orderId);
                $status = (string) ($result['status'] ?? 'FAILED');
                writeLogFile('hdfcReturn', $result, 'RESULT=>' . $branchID);
            }
        } catch (Throwable $throwable) {
            error_log('[PaymentWebhook::hdfcReturn] ' . $throwable->getMessage());
            writeLogFile('hdfcReturn', [
                'order_id' => $orderId,
                'error' => $throwable->getMessage(),
                'type' => get_class($throwable),
            ], self::LOG_ERROR . $branchID);
        }

        writeLogFile('hdfcReturn', ['order_id' => $orderId, 'status' => $status, 'redirect' => $redirect], 'REDIRECT=>' . $branchID);

        $this->redirectToFrontend($redirect, $orderId, $status);
    }

    /**
     * Only follows $redirect if it's same-origin with our own base_url or
     * uses a non-http(s) custom scheme (a mobile deep link, e.g.
     * myapp://payment-result) - anything else falls back to a plain status
     * page instead of acting as an open redirect for arbitrary
     * attacker-supplied URLs.
     */
    private function redirectToFrontend(string $redirect, string $orderId, string $status): void
    {
        if ($redirect !== '' && $this->isSafeRedirectTarget($redirect)) {
            $separator = str_contains($redirect, '?') ? '&' : '?';
            header('Location: ' . $redirect . $separator . http_build_query([
                'order_id' => $orderId,
                'status' => $status,
            ]));
            return;
        }

        header('Content-Type: text/html; charset=utf-8');
        echo '<html><body>Payment ' . htmlspecialchars($status, ENT_QUOTES)
            . '. Order: ' . htmlspecialchars($orderId, ENT_QUOTES)
            . '. You may close this window.</body></html>';
    }

    /**
     * HDFC posts the result fields to return_url as a form body; a GET
     * fallback is kept for redirect-style returns. Our own "redirect" (and
     * legacy "branch_id") query params are not part of HDFC's signed
     * payload, so they're excluded.
     *
     * @return array<string,mixed>
     */
    private function getHdfcCallbackParams(): array
    {
        $params = $this->input->post();
        if (!is_array($params) || $params === []) {
            $params = (array) $this->input->get();
            unset($params['redirect'], $params['branch_id']);
        }

        return $params;
    }

    private function isSafeRedirectTarget(string $url): bool
    {
        $parts = parse_url($url);
        if ($parts === false || empty($parts['scheme'])) {
            return false;
        }

        if (!in_array($parts['scheme'], ['http', 'https'], true)) {
            return true;
        }

        $allowedHost = parse_url(base_url(), PHP_URL_HOST);

        return isset($parts['host']) && strcasecmp($parts['host'], (string) $allowedHost) === 0;
    }

    private function ackWebhook(): void
    {
        http_response_code(200);
        echo json_encode(['status' => 'ok']);
    }
    /**
     * Browser-return landing target for SabPaisa, mirroring hdfcReturn()'s
     * "no JWT here, resolve the tenant from the branch id in the URL" shape.
     * SabPaisa's secretKey lives per-tenant in the (just-activated) tenant
     * database's own payment_gateway table, not in master - so the tenant
     * DB has to be switched to *before* it can be fetched, same as every
     * other tenant-scoped query in this class.
     */
    public function sabReturn(int $branchID)
    {
        $params =  $this->validateRequest('GET');
        try {
            writeLogFile('sabReturn', $params, 'INFO=>' . $branchID);
            /*
           Reusable branch_id -> schema_name -> active connection switch
            (TenantDbSwitcher::switchByBranchId()) - looks up
            ubk_admin_db.schools.schema_name for this branch id and USEs
            it on $this->db, the same helper any other branch_id-only
            context in the project can reuse.
            */
            $this->load->library('TenantDbSwitcher');
            $this->tenantdbswitcher->switchByBranchId($this, $branchID);
            /*
            Now on the tenant DB - payment_gateway.data (gateway =
            'SabPaisa') holds secretKey, decrypted the same way every
            other gateway's config is (PaymentGatewayConfigService, used
            by PaymentService::getGateway() for HDFC).
            */
            $gatewayConfigService = new PaymentGatewayConfigService();
            $gatewayConfig = $gatewayConfigService->getConfig($branchID, 'sabpaisa');

            $secretKey = (string) ($gatewayConfig['secretKey'] ?? '');
            if ($secretKey === '') {
                throw new RuntimeException('SabPaisa secretKey is not configured for this branch.');
            }

            $receivedSignature = $params['signature'];
            unset($params['signature']);

            // Sort keys alphabetically
            ksort($params);

            // Build data string
            $dataString = implode('|', array_map(
                fn($k, $v) => "$k=$v",
                array_keys($params),
                array_values($params)
            ));

            // Compute HMAC-SHA256
            $expectedSignature = hash_hmac('sha256', $dataString, $secretKey);

            if ($expectedSignature !== $receivedSignature) {
                http_response_code(400);
                writeLogFile('sabReturn', array('status' => self::INVALID_SIGNATURE), 'INFO=>' . $branchID);
                die(self::INVALID_SIGNATURE);
            }

            // Signature valid - finalize the payment. merchant_txn_id is the
            // same order_id staged in before_paymentgateway at order-creation
            // time (see storebeforepaymentGateway()), so it's what
            // PaymentService::finalize() looks the staged row up by.
            writeLogFile('sabReturn', array('status' => strtolower($params['status'])), 'INFO=>' . $branchID);
            if (strtolower($params['status']) === 'success') {
                $paymentService = new PaymentService();
                // No staff/role on an anonymous browser return - same
                // "System" attribution hdfcReturn()/the HDFC webhook use.
                // handleWebhook() is used (not verifyAndFinalize()) because
                // $params is already a signature-verified result payload,
                // not just an order_id to re-query the gateway with - see
                // SabPaisaGateway::processWebhook().
                $result = $paymentService->handleWebhook($branchID, 'sabpaisa', $params);
                writeLogFile('sabReturn', $result, 'RESULT=>' . $branchID);

                if (($result['status'] ?? null) === 'SUCCESS') {
                    echo json_encode(array(
                        'status' => true,
                        'message' => 'Payment verified successfully.',
                        'fees_recipt_id' => $result['fees_recipt_id'] ?? null,
                        'amount'=>$result['order_amount'],
                        'receipt_no'=>$result['receipt_no'] ?? null,
                    ));
                } else {
                    http_response_code(400);
                    echo json_encode(array('status' => false, 'message' => 'Payment could not be verified.'));
                }
            }
        } catch (PaymentGatewayException $e) {
            writeLogFile('sabReturn', array('error' => $e->getMessage(), 'code' => $e->getErrorCode()), self::LOG_ERROR . $branchID);
            http_response_code(400);
            echo json_encode(array('status' => false, 'message' => $e->getMessage()));
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
        }
    }
    /**
     * SabPaisa server-to-server webhook (https://devdocs.sabpaisa.in/webhooks).
     * JSON POST, not encrypted - authenticity comes from the
     * X-SabPaisa-Signature header ("{timestamp}.{base64 HMAC-SHA256}"),
     * computed over "{timestamp}.{raw body}" with the tenant's webhook secret.
     * The raw bytes are used for verification (never re-serialized JSON),
     * so the body is read via getRawRequestBody() rather than validateRequest().
     *
     * Delivery is at-least-once with retries on any non-2xx, so:
     *  - bad signature / stale timestamp -> 401 (not SabPaisa's own call)
     *  - business-invalid payload -> 200, retrying won't help
     *  - transient failure (DB etc.) -> 500, let SabPaisa retry
     * Duplicates are safe: PaymentService::finalize() returns the existing
     * receipt when before_paymentgateway.recipt_genrated is already YES.
     */
    public function sabwebhook(int $branchID)
    {
        $statusCode = 200;
        $response = ['status' => 'ok'];

        try {
            if ($this->input->server('REQUEST_METHOD') !== 'POST') {
                throw new DomainException('Method not allowed', 405);
            }

            $rawBody = $this->getRawRequestBody();
            $signatureHeader = (string) ($this->input->get_request_header('X-SabPaisa-Signature', false) ?? '');
            writeLogFile('sabwebhook', ['body' => $rawBody, 'signature' => $signatureHeader], 'INFO=>' . $branchID);

            $payload = json_decode($rawBody, true);
            if (!is_array($payload)) {
                throw new UnexpectedValueException('Invalid JSON body');
            }

            $this->load->library('TenantDbSwitcher');
            $schemaName = $this->tenantdbswitcher->resolveSchemaNameByBranchId($this, $branchID);
            if ($schemaName === null) {
                throw new UnexpectedValueException('Unable to resolve tenant schema');
            }
            $this->tenantdbswitcher->activate($this, $schemaName);

            // Secret lives per-tenant in payment_gateway (gateway = 'SabPaisa'),
            // same as sabReturn(). A dedicated webhookSecret is preferred if
            // configured, falling back to the merchant secretKey.
            $gatewayConfigService = new PaymentGatewayConfigService();
            $gatewayConfig = $gatewayConfigService->getConfig($branchID, 'sabpaisa');
            $secret = (string) ($gatewayConfig['webhookSecret'] ?? $gatewayConfig['secretKey'] ?? '');
            if ($secret === '') {
                throw new RuntimeException('SabPaisa webhook secret is not configured for this branch.');
            }

            if (!$this->isValidSabPaisaSignature($signatureHeader, $rawBody, $secret)) {
                throw new DomainException(self::INVALID_SIGNATURE, 401);
            }

            // SabPaisa fires this hook for every outcome (payment.failed,
            // payment.expired, payment.timeout). Only a captured payment may
            // produce a receipt; everything else is acknowledged and ignored.
            $eventName = (string) ($payload['event'] ?? '');
            $paymentStatus = strtoupper((string) ($payload['status'] ?? ''));
            if ($eventName !== 'payment.success' || $paymentStatus !== 'SUCCESS') {
                writeLogFile('sabwebhook', [
                    'skipped' => $eventName,
                    'status' => $paymentStatus,
                    'merchant_txn_id' => $payload['merchant_txn_id'] ?? null,
                ], 'INFO=>' . $branchID);
            } else {
                $paymentService = new PaymentService();
                $result = $paymentService->handleWebhook($branchID, 'sabpaisa', $payload);
                writeLogFile('sabwebhook', ['event' => $eventName, 'result' => $result], 'RESULT=>' . $branchID);
            }
        } catch (DomainException $exception) {
            // Request rejected outright (wrong method / bad signature).
            writeLogFile('sabwebhook', ['error' => $exception->getMessage()], self::LOG_ERROR . $branchID);
            $statusCode = $exception->getCode();
            $response = ['status' => 'error', 'message' => $exception->getMessage()];
        } catch (PaymentGatewayException | InvalidArgumentException | UnexpectedValueException $exception) {
            // Structurally/business invalid - acknowledge (200) so SabPaisa stops resending.
            writeLogFile('sabwebhook', ['error' => $exception->getMessage(), 'type' => get_class($exception)], self::LOG_ERROR . $branchID);
        } catch (Throwable $throwable) {
            // Likely transient - a non-2xx triggers SabPaisa's retry/backoff.
            writeLogFile('sabwebhook', ['error' => $throwable->getMessage()], self::LOG_ERROR . $branchID);
            $statusCode = 500;
            $response = ['status' => 'error'];
        }

        http_response_code($statusCode);
        echo json_encode($response);
    }

    /**
     * X-SabPaisa-Signature: "{timestamp}.{base64(HMAC-SHA256("{timestamp}.{rawBody}", secret))}".
     * Rejects timestamps more than 5 minutes off (replay protection).
     */
    private function isValidSabPaisaSignature(string $header, string $rawBody, string $secret): bool
    {
        [$timestamp, $receivedSignature] = array_pad(explode('.', $header, 2), 2, '');
        if ($receivedSignature === '' || !ctype_digit($timestamp)) {
            return false;
        }

        // Accept either epoch seconds or milliseconds.
        $timestampSeconds = strlen($timestamp) > 10 ? intdiv((int) $timestamp, 1000) : (int) $timestamp;
        $isFresh = abs(time() - $timestampSeconds) <= 300;

        $expectedSignature = base64_encode(hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret, true));

        return $isFresh && hash_equals($expectedSignature, $receivedSignature);
    }
    /**
     * HDFC SmartGateway (Juspay) server-to-server webhook
     * (https://smartgateway.hdfcbank.com/docs/hdfc-resources/docs/common-resources/webhooks).
     * Configure this URL per tenant on the HDFC dashboard as
     * api/payment/hdfcwebhook/{branchID}, with Basic auth username/password
     * matching webhookUsername/webhookPassword in that branch's
     * hdfc_smartgateway payment_gateway config.
     *
     * Body: {"id", "event_name", "date_created", "content": {"order": {...}}}.
     * Only order events carry content.order - refund/mandate/etc. events
     * are simply acknowledged. The order's own status is never trusted:
     * HdfcSmartGateway::processWebhook() re-fetches it from HDFC.
     *
     * HDFC re-sends until it gets a 200, and may deliver duplicates, so:
     *  - wrong method / bad Basic auth -> 401/405
     *  - business-invalid payload -> 200, retrying won't help
     *  - transient failure (DB etc.) -> 500, let HDFC retry
     * Duplicates are safe: PaymentService::finalize() is idempotent.
     */
    public function hdfcwebhook(int $branchID)
    {
        $statusCode = 200;
        $response = ['status' => 'ok'];

        try {
            if ($this->input->server('REQUEST_METHOD') !== 'POST') {
                throw new DomainException('Method not allowed', 405);
            }

            $rawBody = $this->getRawRequestBody();
            writeLogFile('hdfcwebhook', ['body' => $rawBody], 'INFO=>' . $branchID);

            $payload = json_decode($rawBody, true);
            if (!is_array($payload)) {
                throw new UnexpectedValueException('Invalid JSON body');
            }

            $this->load->library('TenantDbSwitcher');
            $schemaName = $this->tenantdbswitcher->resolveSchemaNameByBranchId($this, $branchID);
            if ($schemaName === null) {
                throw new UnexpectedValueException('Unable to resolve tenant schema');
            }
            $this->tenantdbswitcher->activate($this, $schemaName);
            writeLogFile('hdfcwebhook', ['schema' => $schemaName], 'INFO=>' . $branchID);

            $gatewayConfigService = new PaymentGatewayConfigService();
            $gatewayConfig = $gatewayConfigService->getConfig($branchID, 'hdfc_smartgateway');
            $username = (string) ($gatewayConfig['webhookUsername'] ?? '');
            $password = (string) ($gatewayConfig['webhookPassword'] ?? '');
            if ($username === '') {
                throw new RuntimeException('HDFC webhook credentials are not configured for this branch.');
            }

            if (!$this->isValidBasicAuth($username, $password)) {
                throw new DomainException(self::INVALID_SIGNATURE, 401);
            }
            writeLogFile('hdfcwebhook', ['auth' => 'Basic auth verified'], 'INFO=>' . $branchID);

            $eventName = (string) ($payload['event_name'] ?? '');
            $order = $payload['content']['order'] ?? null;
            // HDFC fires this hook for every order event (ORDER_FAILED,
            // ORDER_REFUNDED, TXN_CREATED, ...). Only a successful charge may
            // produce a receipt; everything else is acknowledged and ignored.
            $orderStatus = is_array($order)
                ? (string) ($order['status'] ?? $order['txn_detail']['status'] ?? '')
                : '';
            if (!is_array($order) || empty($order['order_id'])) {
                writeLogFile('hdfcwebhook', ['skipped' => $eventName], 'INFO=>' . $branchID);
            } elseif ($eventName !== 'ORDER_SUCCEEDED' || $orderStatus !== 'CHARGED') {
                writeLogFile('hdfcwebhook', [
                    'skipped' => $eventName,
                    'status' => $orderStatus,
                    'order_id' => $order['order_id'],
                ], 'INFO=>' . $branchID);
            } else {
                if ((int) ($order['udf1'] ?? $branchID) !== $branchID) {
                    throw new UnexpectedValueException('Order udf1 does not match webhook branch');
                }
                writeLogFile('hdfcwebhook', [
                    'event' => $eventName,
                    'status' => $orderStatus,
                    'order_id' => $order['order_id'],
                    'amount' => $order['amount'] ?? null,
                ], 'PROCESSING=>' . $branchID);

                $paymentService = new PaymentService();
                $result = $paymentService->handleWebhook($branchID, 'hdfc_smartgateway', $order);
                writeLogFile('hdfcwebhook', ['event' => $eventName, 'result' => $result], 'RESULT=>' . $branchID);
            }
        } catch (DomainException $exception) {
            writeLogFile('hdfcwebhook', ['error' => $exception->getMessage()], self::LOG_ERROR . $branchID);
            $statusCode = $exception->getCode();
            $response = ['status' => 'error', 'message' => $exception->getMessage()];
        } catch (PaymentGatewayException | InvalidArgumentException | UnexpectedValueException $exception) {
            // Structurally/business invalid - acknowledge (200) so HDFC stops resending.
            writeLogFile('hdfcwebhook', ['error' => $exception->getMessage(), 'type' => get_class($exception)], self::LOG_ERROR . $branchID);
        } catch (Throwable $throwable) {
            // Likely transient - a non-200 makes HDFC re-send.
            writeLogFile('hdfcwebhook', ['error' => $throwable->getMessage()], self::LOG_ERROR . $branchID);
            $statusCode = 500;
            $response = ['status' => 'error'];
        }

        http_response_code($statusCode);
        echo json_encode($response);
    }

    /**
     * Razorpay / Axis Bank Checkout callback_url (web "redirect: true" mode) -
     * see RazorpayGateway::buildGatewayReturnUrl(). Checkout POSTs
     * razorpay_payment_id / razorpay_order_id / razorpay_signature on
     * success, or error[...] fields on failure. A present but wrong
     * signature finalizes nothing. Otherwise the status is re-fetched from
     * Razorpay by the ERP order_id in the path (the Razorpay receipt), so a
     * callback replayed from another order cannot settle this one. The app
     * flow (react-native-razorpay) never lands here - it calls
     * api/payment/verify.
     */
    public function razorpayReturn($branchIDParam = null, $orderIdParam = null)
    {
        $branchID = (int) $branchIDParam;
        $orderId = (string) $orderIdParam;
        $redirect = (string) ($this->input->get('redirect') ?: '');
        $post = (array) $this->input->post();
        writeLogFile('razorpayReturn', ['order_id' => $orderId, 'redirect' => $redirect, 'post' => $post], 'INFO=>' . $branchID);

        if ($branchID <= 0 || $orderId === '') {
            http_response_code(400);
            echo 'Missing branch_id or order_id.';
            return;
        }

        $status = 'FAILED';

        try {
            $this->load->library('TenantDbSwitcher');
            $schemaName = $this->tenantdbswitcher->resolveSchemaNameByBranchId($this, $branchID);
            if ($schemaName === null) {
                throw new UnexpectedValueException('Unable to resolve tenant schema');
            }
            $this->tenantdbswitcher->activate($this, $schemaName);

            $paymentService = new PaymentService();
            $gateway = $paymentService->getGateway($branchID, 'razorpay');
            if (!$gateway instanceof RazorpayGateway) {
                throw new RuntimeException('razorpay is not a RazorpayGateway instance.');
            }

            $signature = (string) ($post['razorpay_signature'] ?? '');
            if (
                $signature !== '' && !$gateway->isValidCheckoutSignature(
                    (string) ($post['razorpay_order_id'] ?? ''),
                    (string) ($post['razorpay_payment_id'] ?? ''),
                    $signature
                )
            ) {
                throw new PaymentGatewayException('Return callback signature is invalid.', 'INVALID_RETURN_SIGNATURE');
            }

            $result = $paymentService->verifyAndFinalize($branchID, 0, 'System', 'razorpay', $orderId);
            $status = (string) ($result['status'] ?? 'FAILED');
            writeLogFile('razorpayReturn', $result, 'RESULT=>' . $branchID);
        } catch (Throwable $throwable) {
            error_log('[PaymentWebhook::razorpayReturn] ' . $throwable->getMessage());
            writeLogFile('razorpayReturn', [
                'order_id' => $orderId,
                'error' => $throwable->getMessage(),
                'type' => get_class($throwable),
            ], self::LOG_ERROR . $branchID);
        }

        $this->redirectToFrontend($redirect, $orderId, $status);
    }

    /**
     * Razorpay / Axis Bank webhook. Add it on the Razorpay dashboard
     * (Account & Settings -> Webhooks) as api/payment/razorpaywebhook/{branchID}
     * with events payment.captured + order.paid, and save the same secret as
     * webhook_secret in that branch's razorpay payment_gateway config.
     *
     * X-Razorpay-Signature = hex(HMAC-SHA256(raw body, webhook_secret)).
     * Razorpay retries non-2xx responses, so:
     *  - wrong method / bad signature -> 401/405
     *  - business-invalid payload -> 200, retrying won't help
     *  - transient failure (DB etc.) -> 500, let Razorpay retry
     * payment.captured and order.paid both arrive for one payment; that's
     * safe, PaymentService::finalize() is idempotent.
     */
    public function razorpaywebhook(int $branchID)
    {
        $statusCode = 200;
        $response = ['status' => 'ok'];

        try {
            if ($this->input->server('REQUEST_METHOD') !== 'POST') {
                throw new DomainException('Method not allowed', 405);
            }

            $rawBody = $this->getRawRequestBody();
            $signature = (string) ($this->input->get_request_header('X-Razorpay-Signature', false) ?? '');
            writeLogFile('razorpaywebhook', ['body' => $rawBody], 'INFO=>' . $branchID);

            $payload = json_decode($rawBody, true);
            if (!is_array($payload)) {
                throw new UnexpectedValueException('Invalid JSON body');
            }

            $this->load->library('TenantDbSwitcher');
            $schemaName = $this->tenantdbswitcher->resolveSchemaNameByBranchId($this, $branchID);
            if ($schemaName === null) {
                throw new UnexpectedValueException('Unable to resolve tenant schema');
            }
            $this->tenantdbswitcher->activate($this, $schemaName);

            $paymentService = new PaymentService();
            $gateway = $paymentService->getGateway($branchID, 'razorpay');
            if (!$gateway instanceof RazorpayGateway) {
                throw new RuntimeException('razorpay is not a RazorpayGateway instance.');
            }

            if (!$gateway->isValidWebhookSignature($rawBody, $signature)) {
                throw new DomainException(self::INVALID_SIGNATURE, 401);
            }

            $eventName = (string) ($payload['event'] ?? '');
            if (!in_array($eventName, ['payment.captured', 'order.paid'], true)) {
                writeLogFile('razorpaywebhook', ['skipped' => $eventName], 'INFO=>' . $branchID);
            } else {
                $notes = $payload['payload']['order']['entity']['notes']
                    ?? $payload['payload']['payment']['entity']['notes']
                    ?? [];
                if (is_array($notes) && isset($notes['branch_id']) && (int) $notes['branch_id'] !== $branchID) {
                    throw new UnexpectedValueException('Order notes.branch_id does not match webhook branch');
                }

                $result = $paymentService->handleWebhook($branchID, 'razorpay', $payload);
                writeLogFile('razorpaywebhook', ['event' => $eventName, 'result' => $result], 'RESULT=>' . $branchID);
            }
        } catch (DomainException $exception) {
            writeLogFile('razorpaywebhook', ['error' => $exception->getMessage()], self::LOG_ERROR . $branchID);
            $statusCode = $exception->getCode();
            $response = ['status' => 'error', 'message' => $exception->getMessage()];
        } catch (PaymentGatewayException | InvalidArgumentException | UnexpectedValueException $exception) {
            writeLogFile('razorpaywebhook', ['error' => $exception->getMessage(), 'type' => get_class($exception)], self::LOG_ERROR . $branchID);
        } catch (Throwable $throwable) {
            writeLogFile('razorpaywebhook', ['error' => $throwable->getMessage()], self::LOG_ERROR . $branchID);
            $statusCode = 500;
            $response = ['status' => 'error'];
        }

        http_response_code($statusCode);
        echo json_encode($response);
    }

    /**
     * HDFC sends "Authorization: Basic base64(username:password)" as set on
     * its dashboard. Falls back to REDIRECT_HTTP_AUTHORIZATION for Apache
     * setups that strip the header before PHP sees it.
     */
    private function isValidBasicAuth(string $username, string $password): bool
    {
        $header = (string) ($this->input->get_request_header('Authorization', false)
            ?? $this->input->server('REDIRECT_HTTP_AUTHORIZATION')
            ?? '');

        if (stripos($header, 'Basic ') !== 0) {
            return false;
        }

        $decoded = base64_decode(trim(substr($header, 6)), true);
        if ($decoded === false) {
            return false;
        }

        [$receivedUser, $receivedPass] = array_pad(explode(':', $decoded, 2), 2, '');

        return hash_equals($username, $receivedUser) && hash_equals($password, $receivedPass);
    }

}
