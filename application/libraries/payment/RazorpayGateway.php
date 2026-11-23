<?php

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/PaymentGateway.php';
require_once __DIR__ . '/PaymentGatewayException.php';

use Razorpay\Api\Api;

/**
 * Razorpay adapter - also serves Axis Bank's payment gateway, which is
 * Razorpay underneath (axisbank-docs.razorpay.com; same api.razorpay.com
 * API, rzp_live_/rzp_test_ keys). Uses the razorpay/razorpay v2.9 SDK.
 *
 * Order id mapping: Razorpay generates its own order id (order_XXXX), but
 * every ERP flow (before_paymentgateway, PaymentService::finalize(),
 * reconcile) is keyed by the ERP order_id. So the ERP order_id is sent as
 * the Razorpay order's `receipt`, and getPaymentStatus() looks the Razorpay
 * order(s) up by receipt - no extra column needed to remember the mapping.
 * notes.branch_id / notes.student_id carry the tenant + student the same way
 * HDFC's udf1/udf3 do.
 *
 * SDK quirk: Api keeps key/secret in *static* properties (Api::$key,
 * Api::$secret), so a fresh client is built for every call (see api()) and
 * signatures are computed here with hash_hmac rather than through
 * Utility::verifyPaymentSignature(), which reads the static secret.
 *
 * Capture: payments must be auto-captured (Razorpay dashboard -> Account &
 * Settings -> Payment capture -> Automatic). An authorized-but-uncaptured
 * payment is reported as PENDING and never finalized.
 */
class RazorpayGateway implements PaymentGatewayInterface
{
    /** Razorpay's limit on order `receipt`. */
    private const MAX_RECEIPT_LENGTH = 40;

    /** @var array<string,mixed> */
    private array $config;

    /**
     * @param array<string,mixed> $config Decrypted config for one tenant:
     *   key_id, key_secret, webhook_secret (optional), business_name (optional).
     */
    public function __construct(array $config)
    {
        $this->config = $config;
        get_instance()->load->helper('logs_helper');
    }

    public function createPayment(array $paymentData): array
    {
        $this->assertConfigured();

        $orderId = (string) ($paymentData['order_id'] ?? '');
        $amount = $paymentData['amount'] ?? null;
        $branchId = (string) ($paymentData['branch_id'] ?? '');
        $returnUrl = (string) ($paymentData['return_url'] ?? '');

        if ($orderId === '' || $amount === null || $returnUrl === '') {
            throw new PaymentGatewayException('order_id, amount and return_url are required.', 'INVALID_PAYMENT_DATA');
        }

        if (strlen($orderId) > self::MAX_RECEIPT_LENGTH) {
            throw new PaymentGatewayException('order_id must be at most 40 characters for Razorpay.', 'INVALID_PAYMENT_DATA');
        }

        $amountPaise = self::toPaise($amount);
        if ($amountPaise < 100) {
            throw new PaymentGatewayException('Amount must be at least 1.00 INR.', 'INVALID_PAYMENT_DATA');
        }

        $gatewayOrder = $this->findReusableOrder($orderId, $amountPaise, $branchId);

        if ($gatewayOrder === null) {
            $params = [
                'amount' => $amountPaise,
                'currency' => 'INR',
                'receipt' => $orderId,
                'notes' => [
                    'erp_order_id' => $orderId,
                    'branch_id' => $branchId,
                    'student_id' => (string) ($paymentData['udf3'] ?? ''),
                ],
            ];
            writeLogFile('razorpaygateway', ['step' => 'createOrder:request', 'params' => $params], 'INFO=>' . $branchId);

            try {
                $gatewayOrder = $this->api()->order->create($params)->toArray();
            } catch (Exception $exception) {
                throw $this->wrapException($exception, 'ORDER_CREATE_FAILED', $branchId);
            }
        }

        writeLogFile('razorpaygateway', [
            'step' => 'createOrder:response',
            'order_id' => $orderId,
            'gateway_order_id' => $gatewayOrder['id'] ?? null,
            'status' => $gatewayOrder['status'] ?? null,
        ], 'RESULT=>' . $branchId);

        // Everything Checkout.js / react-native-razorpay needs. key_id is the
        // public half of the key pair, meant for the client; key_secret never
        // leaves the server. callback_url is only for the web "redirect: true"
        // mode - the app flow gets the payment back in its JS handler and
        // calls api/payment/verify instead.
        return [
            'status' => 'NEW',
            'order_id' => $orderId,
            'gateway_order_id' => $gatewayOrder['id'] ?? null,
            'checkout_url' => null,
            'checkout' => [
                'key' => (string) $this->config['key_id'],
                'order_id' => $gatewayOrder['id'] ?? null,
                'amount' => $amountPaise,
                'currency' => 'INR',
                'name' => (string) ($this->config['business_name'] ?? ''),
                'description' => 'Fee payment ' . $orderId,
                'callback_url' => !empty($paymentData['app_client'])
                    ? null
                    : $this->buildGatewayReturnUrl($orderId, $branchId, $returnUrl),
                'notes' => ['erp_order_id' => $orderId],
            ],
        ];
    }

    /**
     * $transactionId is the ERP order_id (Razorpay receipt). A paid order
     * wins over unpaid retries of the same receipt.
     */
    public function getPaymentStatus(string $transactionId): array
    {
        $this->assertConfigured();

        if ($transactionId === '') {
            throw new PaymentGatewayException('transactionId is required.', 'INVALID_TRANSACTION_ID');
        }

        $orders = $this->fetchOrdersByReceipt($transactionId);
        if ($orders === []) {
            writeLogFile(
                'razorpaygateway',
                ['step' => 'orderStatus', 'order_id' => $transactionId, 'result' => 'NOT_FOUND'],
                'INFO'
            );

            return [
                'order_id' => $transactionId,
                'status' => 'not_found',
                'payment_status' => null,
                'amount' => null,
                'txn_id' => null,
                'gateway_order_id' => null,
                'branch_id' => null,
                'student_ref' => null,
            ];
        }

        $paidOrders = array_values(array_filter($orders, static fn (array $o): bool => ($o['status'] ?? '') === 'paid'));
        if (count($paidOrders) > 1) {
            // Two Razorpay orders for one ERP order both paid - only one can
            // be finalized; the other must be refunded from the dashboard.
            writeLogFile('razorpaygateway', [
                'step' => 'orderStatus',
                'warning' => 'MULTIPLE_PAID_ORDERS',
                'order_id' => $transactionId,
                'gateway_order_ids' => array_column($paidOrders, 'id'),
            ], 'ERROR');
        }
        $order = $paidOrders[0] ?? $orders[0];

        $payment = $this->pickPayment($this->fetchOrderPayments((string) $order['id']));
        $notes = is_array($order['notes'] ?? null) ? $order['notes'] : [];

        $amount = null;
        if (($payment['status'] ?? '') === 'captured') {
            $amount = round(((int) $payment['amount']) / 100, 2);
        }

        $result = [
            'order_id' => (string) $order['receipt'],
            'status' => (string) ($order['status'] ?? ''),
            'payment_status' => $payment['status'] ?? null,
            'amount' => $amount,
            'txn_id' => $payment['id'] ?? null,
            'gateway_order_id' => (string) $order['id'],
            'branch_id' => $notes['branch_id'] ?? null,
            'student_ref' => $notes['student_id'] ?? null,
        ];
        writeLogFile(
            'razorpaygateway',
            ['step' => 'orderStatus:response', 'result' => $result],
            'RESULT=>' . ($result['branch_id'] ?? '')
        );

        return $result;
    }

    public function verifyPayment(array $response): array
    {
        $orderStatus = $response['status'] ?? null;
        $paymentStatus = $response['payment_status'] ?? null;

        // Only a paid order with a captured payment is SUCCESS. A failed
        // attempt leaves the order 'attempted' and the customer may still
        // retry on the same order, but for the ERP that attempt is FAILED.
        if ($orderStatus === 'paid' && $paymentStatus === 'captured') {
            $normalized = 'SUCCESS';
        } elseif (
            $paymentStatus === 'authorized'
            || $orderStatus === 'created'
            || ($orderStatus === 'attempted' && $paymentStatus === 'created')
        ) {
            $normalized = 'PENDING';
        } else {
            $normalized = 'FAILED';
        }

        return [
            'status' => $normalized,
            'raw_status' => trim($orderStatus . '/' . $paymentStatus, '/'),
            'order_id' => $response['order_id'] ?? null,
            'amount' => $normalized === 'SUCCESS' ? ($response['amount'] ?? null) : null,
            'txn_id' => $response['txn_id'] ?? null,
            'branch_id' => $response['branch_id'] ?? null,
            'student_ref' => $response['student_ref'] ?? null,
        ];
    }

    /**
     * $payload is a signature-verified Razorpay webhook body (checked by
     * PaymentWebhook::razorpaywebhook()). It's only used to learn which ERP
     * order it's about; the status is re-fetched from Razorpay.
     */
    public function processWebhook(array $payload): array
    {
        $orderEntity = $payload['payload']['order']['entity'] ?? null;
        $paymentEntity = $payload['payload']['payment']['entity'] ?? null;

        $erpOrderId = is_array($orderEntity) ? (string) ($orderEntity['receipt'] ?? '') : '';
        if ($erpOrderId === '' && is_array($paymentEntity) && !empty($paymentEntity['order_id'])) {
            $this->assertConfigured();
            try {
                $gatewayOrder = $this->api()->order->fetch((string) $paymentEntity['order_id'])->toArray();
                $erpOrderId = (string) ($gatewayOrder['receipt'] ?? '');
            } catch (Exception $exception) {
                throw $this->wrapException($exception, 'ORDER_FETCH_FAILED');
            }
        }

        writeLogFile('razorpaygateway', [
            'step' => 'processWebhook',
            'event' => $payload['event'] ?? null,
            'order_id' => $erpOrderId,
        ], 'INFO');

        if ($erpOrderId === '') {
            throw new PaymentGatewayException('Webhook payload has no resolvable order.', 'INVALID_WEBHOOK_PAYLOAD');
        }

        return $this->verifyPayment($this->getPaymentStatus($erpOrderId));
    }

    public function refund(array $refundData): array
    {
        $this->assertConfigured();

        $orderId = (string) ($refundData['order_id'] ?? '');
        $amount = $refundData['amount'] ?? null;

        if ($orderId === '' || $amount === null) {
            throw new PaymentGatewayException('order_id and amount are required for a refund.', 'INVALID_REFUND_DATA');
        }

        $status = $this->getPaymentStatus($orderId);
        if (($status['payment_status'] ?? null) !== 'captured' || empty($status['txn_id'])) {
            throw new PaymentGatewayException('No captured payment found to refund for this order.', 'REFUND_NOT_ALLOWED');
        }

        $params = [
            'amount' => self::toPaise($amount),
            'notes' => [
                'erp_order_id' => $orderId,
                'unique_request_id' => (string) ($refundData['unique_request_id'] ?? uniqid('rfnd_', true)),
            ],
        ];
        writeLogFile('razorpaygateway', ['step' => 'refund:request', 'payment_id' => $status['txn_id'], 'params' => $params], 'INFO');

        try {
            $refund = $this->api()->payment->fetch((string) $status['txn_id'])->refund($params)->toArray();
        } catch (Exception $exception) {
            throw $this->wrapException($exception, 'REFUND_FAILED');
        }

        $result = [
            'order_id' => $orderId,
            'status' => $refund['status'] ?? null,
            'refund_id' => $refund['id'] ?? null,
            'refunded' => isset($refund['amount']) ? round(((int) $refund['amount']) / 100, 2) : null,
        ];
        writeLogFile('razorpaygateway', ['step' => 'refund:response', 'result' => $result], 'RESULT');

        return $result;
    }

    /**
     * Checkout's handler / callback_url signature:
     * hex(HMAC-SHA256(razorpay_order_id + "|" + razorpay_payment_id, key_secret)).
     */
    public function isValidCheckoutSignature(string $gatewayOrderId, string $paymentId, string $signature): bool
    {
        if ($gatewayOrderId === '' || $paymentId === '' || $signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $gatewayOrderId . '|' . $paymentId, (string) ($this->config['key_secret'] ?? ''));

        return hash_equals($expected, $signature);
    }

    /**
     * X-Razorpay-Signature: hex(HMAC-SHA256(raw body, webhook_secret)). The
     * webhook secret is the one typed in when adding the webhook on the
     * dashboard - not the API key_secret.
     */
    public function isValidWebhookSignature(string $rawBody, string $signature): bool
    {
        $secret = (string) ($this->config['webhook_secret'] ?? '');
        if ($secret === '' || $signature === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $rawBody, $secret), $signature);
    }

    public function validateConfiguration(): array
    {
        $errors = [];

        $keyId = (string) ($this->config['key_id'] ?? '');
        if ($keyId === '') {
            $errors[] = 'Missing required field: key_id';
        } elseif (!preg_match('/^rzp_(live|test)_[A-Za-z0-9]+$/', $keyId)) {
            $errors[] = 'key_id must look like rzp_live_... or rzp_test_...';
        }

        if (empty($this->config['key_secret'])) {
            $errors[] = 'Missing required field: key_secret';
        }

        return [
            'valid' => $errors === [],
            'errors' => $errors,
        ];
    }

    /**
     * An unpaid Razorpay order already created for this receipt (e.g. the
     * parent closed checkout and pressed Pay again) is reused instead of
     * piling up orders. Its amount and branch must still match.
     */
    private function findReusableOrder(string $orderId, int $amountPaise, string $branchId): ?array
    {
        $orders = $this->fetchOrdersByReceipt($orderId);

        foreach ($orders as $order) {
            if (($order['status'] ?? '') === 'paid') {
                throw new PaymentGatewayException('This order has already been paid.', 'ORDER_ALREADY_PAID');
            }
        }

        foreach ($orders as $order) {
            $notes = is_array($order['notes'] ?? null) ? $order['notes'] : [];
            if ((int) ($order['amount'] ?? 0) === $amountPaise && (string) ($notes['branch_id'] ?? '') === $branchId) {
                return $order;
            }
        }

        return null;
    }

    /**
     * Newest first (Razorpay's default order). The receipt filter is
     * re-checked here so a loose API-side match can never mix orders.
     *
     * @return list<array<string,mixed>>
     */
    private function fetchOrdersByReceipt(string $receipt): array
    {
        try {
            $collection = $this->api()->order->all(['receipt' => $receipt, 'count' => 25])->toArray();
        } catch (Exception $exception) {
            throw $this->wrapException($exception, 'ORDER_STATUS_FAILED');
        }

        return array_values(array_filter(
            (array) ($collection['items'] ?? []),
            static fn ($order): bool => is_array($order) && (string) ($order['receipt'] ?? '') === $receipt
        ));
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function fetchOrderPayments(string $gatewayOrderId): array
    {
        try {
            $collection = $this->api()->order->fetch($gatewayOrderId)->payments()->toArray();
        } catch (Exception $exception) {
            throw $this->wrapException($exception, 'ORDER_STATUS_FAILED');
        }

        return array_values(array_filter((array) ($collection['items'] ?? []), 'is_array'));
    }

    /**
     * captured > authorized > newest other attempt.
     *
     * @param list<array<string,mixed>> $payments
     * @return array<string,mixed>|null
     */
    private function pickPayment(array $payments): ?array
    {
        foreach (['captured', 'authorized'] as $wanted) {
            foreach ($payments as $payment) {
                if (($payment['status'] ?? '') === $wanted) {
                    return $payment;
                }
            }
        }

        return $payments[0] ?? null;
    }

    /**
     * Same shape as HdfcSmartGateway::buildGatewayReturnUrl(): Checkout
     * POSTs the result to our own backend endpoint
     * (PaymentWebhook::razorpayReturn()), which verifies + finalizes before
     * bouncing the browser on to the frontend's page.
     */
    private function buildGatewayReturnUrl(string $orderId, string $branchId, string $frontendReturnUrl): string
    {
        return rtrim(base_url(), '/') . '/api/payment/return/razorpay/'
            . rawurlencode($branchId) . '/' . rawurlencode($orderId)
            . '?' . http_build_query(['redirect' => $frontendReturnUrl]);
    }

    /**
     * Seam for tests to substitute a fake client - production never overrides it.
     */
    protected function api(): Api
    {
        return new Api((string) $this->config['key_id'], (string) $this->config['key_secret']);
    }

    private function assertConfigured(): void
    {
        $validation = $this->validateConfiguration();
        if (!$validation['valid']) {
            writeLogFile('razorpaygateway', ['step' => 'assertConfigured', 'errors' => $validation['errors']], 'ERROR');
            throw new PaymentGatewayException('Razorpay is not configured correctly.', 'INVALID_GATEWAY_CONFIGURATION');
        }
    }

    /**
     * @param mixed $amount Rupees.
     */
    private static function toPaise($amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    private function wrapException(Exception $exception, string $errorCode, string $branchId = ''): PaymentGatewayException
    {
        // Razorpay's own message stays in the server log only.
        writeLogFile('razorpaygateway', [
            'error_code' => $errorCode,
            'message' => $exception->getMessage(),
            'razorpay_code' => $exception->getCode(),
            'http_code' => method_exists($exception, 'getHttpStatusCode') ? $exception->getHttpStatusCode() : null,
        ], 'ERROR=>' . $branchId);

        return new PaymentGatewayException('Razorpay request failed.', $errorCode, $exception);
    }
}
