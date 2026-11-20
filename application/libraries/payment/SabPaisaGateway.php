<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/PaymentGateway.php';
require_once __DIR__ . '/PaymentGatewayException.php';

/**
 * SabPaisa adapter.
 *
 * Two ways a result reaches PaymentService::finalize():
 *  - processWebhook(): browser return (PaymentWebhook::sabReturn()) or S2S
 *    webhook. The controller verifies SabPaisa's HMAC signature before
 *    calling this class, so the payload is already authenticated and is
 *    just normalized here.
 *  - getPaymentStatus(): server-side Transaction Enquiry API
 *    (POST {base}/api/v2/payments/enquiry), used by the admin "update missed
 *    transaction" button (PaymentReconcile) for orders whose return/webhook
 *    never arrived. Same trust role as HDFC's live status query.
 *
 * createPayment()/refund() are intentionally not implemented: order
 * creation for SabPaisa lives in api/payment_gateway/PaymentProcess.php.
 */
class SabPaisaGateway implements PaymentGatewayInterface
{
    private const BASE_URLS = [
        'staging' => 'https://staging-sb-merchant-api.sabpaisa.in',
        'production' => 'https://merchant-api.sabpaisa.in',
    ];

    /** @var array<string,mixed> */
    private array $config;

    /**
     * @param array<string,mixed> $config Decrypted config for one tenant:
     *   secretKey (return/webhook signatures), apiKey + merchantId (enquiry),
     *   env ('staging'|'production'), optional clientCode (defaults to
     *   merchantId) and enquiryBaseUrl (overrides the env base URL).
     */
    public function __construct(array $config)
    {
        $this->config = $config;
    }

    public function createPayment(array $paymentData): array
    {
        throw new PaymentGatewayException('SabPaisaGateway does not support createPayment().', 'NOT_IMPLEMENTED');
    }

    /**
     * Transaction Enquiry API. Returns SabPaisa's decoded response body
     * (status, merchantTxnId, txnId, paidAmount in rupees, amountPaise, ...).
     * A transport error, non-2xx or success=false becomes a
     * PaymentGatewayException carrying SabPaisa's own errorCode.
     */
    public function getPaymentStatus(string $transactionId): array
    {
        $apiKey = (string) ($this->config['apiKey'] ?? '');
        $merchantId = (string) ($this->config['merchantId'] ?? '');
        if ($apiKey === '' || $merchantId === '') {
            throw new PaymentGatewayException('SabPaisa apiKey/merchantId missing in gateway config.', 'GATEWAY_NOT_CONFIGURED');
        }

        $body = json_encode([
            'clientCode' => (string) ($this->config['clientCode'] ?? $merchantId),
            'merchantTxnId' => $transactionId,
        ]);

        $url = $this->resolveBaseUrl() . '/api/v2/payments/enquiry';
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => [
                'X-Api-Key: ' . $apiKey,
                // Not in SabPaisa's published sample, but the API rejects
                // the call with "X-Merchant-Id header is required" without it.
                'X-Merchant-Id: ' . $merchantId,
                'Content-Type: application/json',
                'Accept: application/json',
            ],
        ]);
        $raw = curl_exec($curl);
        $httpCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $curlError = curl_error($curl);
        curl_close($curl);

        // Response bodies carry no credentials; logged so a rejected enquiry
        // can be diagnosed from the server (which host, what SabPaisa said).
        if (function_exists('writeLogFile')) {
            writeLogFile('sabpaisaEnquiry', [
                'url' => $url,
                'merchant_txn_id' => $transactionId,
                'http_code' => $httpCode,
                'curl_error' => $curlError,
                'raw' => is_string($raw) ? substr($raw, 0, 4000) : $raw,
            ]);
        }

        if ($raw === false) {
            throw new PaymentGatewayException('SabPaisa enquiry request failed: ' . $curlError, 'GATEWAY_UNREACHABLE');
        }

        $response = json_decode((string) $raw, true);
        if (!is_array($response)) {
            throw new PaymentGatewayException('SabPaisa enquiry returned an invalid response (HTTP ' . $httpCode . ').', 'INVALID_GATEWAY_RESPONSE');
        }

        // Transaction fields may come at the top level or wrapped in "data".
        if (!isset($response['merchantTxnId']) && !isset($response['status']) && isset($response['data']) && is_array($response['data'])) {
            $response = array_merge($response, $response['data']);
        }

        // "success" may be a bool, "true"/"false" or absent on a 2xx; only an
        // explicit false is a rejection. Order id and amount are re-checked
        // in PaymentService::finalize(), so a 2xx body is safe to pass on.
        $success = array_key_exists('success', $response)
            ? filter_var($response['success'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
            : null;
        $hasTxn = isset($response['merchantTxnId']) || isset($response['status']);

        if ($httpCode < 200 || $httpCode >= 300 || $success === false || ($success === null && !$hasTxn)) {
            throw new PaymentGatewayException(
                (string) ($response['errorMessage'] ?? $response['message'] ?? ('SabPaisa enquiry failed (HTTP ' . $httpCode . ').')),
                (string) ($response['errorCode'] ?? 'ENQUIRY_FAILED')
            );
        }

        return $response;
    }

    /**
     * Normalizes all three payload shapes: browser return (amount in
     * rupees), S2S webhook (snake_case request_amount/paid_amount in rupees,
     * amount_paise in paise) and the enquiry API (camelCase
     * requestAmount/paidAmount in rupees, amountPaise in paise).
     */
    public function verifyPayment(array $response): array
    {
        $status = strtoupper((string) ($response['status'] ?? ''));

        $requestAmount = $response['requestAmount'] ?? $response['request_amount'] ?? null;
        $paidAmount = $response['paidAmount'] ?? $response['paid_amount'] ?? null;
        $amountPaise = $response['amountPaise'] ?? $response['amount_paise'] ?? null;

        $amount = null;
        if (isset($response['amount'])) {
            $amount = (float) $response['amount'];
        } elseif ($requestAmount !== null) {
            // Webhook/enquiry: paid amount = request amount + convenience/
            // platform fee charged to the payer, so the order is matched on
            // the request amount. A paid amount below it means a short
            // payment - pass that through so finalize() rejects it as
            // AMOUNT_MISMATCH.
            $amount = (float) $requestAmount;
            if ($paidAmount !== null && round((float) $paidAmount, 2) < round($amount, 2)) {
                $amount = (float) $paidAmount;
            }
        } elseif ($paidAmount !== null) {
            $amount = (float) $paidAmount;
        } elseif ($amountPaise !== null) {
            $amount = ((int) $amountPaise) / 100;
        }

        return [
            'status' => $status === 'SUCCESS' ? 'SUCCESS' : 'FAILED',
            'raw_status' => $response['status'] ?? null,
            'order_id' => $response['merchant_txn_id'] ?? $response['merchantTxnId'] ?? null,
            'amount' => $amount,
            // Browser return sends transaction_id, the S2S webhook txn_id, the enquiry txnId.
            'txn_id' => $response['transaction_id'] ?? $response['txn_id'] ?? $response['txnId'] ?? null,
        ];
    }

    public function processWebhook(array $payload): array
    {
        $orderId = (string) ($payload['merchant_txn_id'] ?? '');
        if ($orderId === '') {
            throw new PaymentGatewayException('SabPaisa return payload missing merchant_txn_id.', 'INVALID_WEBHOOK_PAYLOAD');
        }

        return $this->verifyPayment($payload);
    }

    public function refund(array $refundData): array
    {
        throw new PaymentGatewayException('SabPaisaGateway does not support refund().', 'NOT_IMPLEMENTED');
    }

    /**
     * Signed fields a browser checkout needs, for callers without a JWT
     * (e.g. the public admission page). Same checksum as
     * PaymentProcess::getChecksum(): HMAC-SHA256 of
     * "merchantId|merchantTxnId|amountPaise|currency|timestamp" with secretKey.
     * secretKey itself is never returned.
     *
     * @return array<string,mixed>
     */
    public function checkoutFields(string $merchantTxnId, int $amountPaise, string $currency = 'INR'): array
    {
        $merchantId = (string) ($this->config['merchantId'] ?? '');
        $secretKey = (string) ($this->config['secretKey'] ?? '');
        if ($merchantId === '' || $secretKey === '') {
            throw new PaymentGatewayException(
                'SabPaisa merchantId/secretKey missing in gateway config.',
                'GATEWAY_NOT_CONFIGURED'
            );
        }

        $timestamp = time();
        $message = "{$merchantId}|{$merchantTxnId}|{$amountPaise}|{$currency}|{$timestamp}";

        return [
            'env' => (string) ($this->config['env'] ?? $this->config['environment'] ?? 'staging'),
            'merchantId' => $merchantId,
            'apiKey' => (string) ($this->config['apiKey'] ?? ''),
            'merchantTxnId' => $merchantTxnId,
            'amount' => (string) $amountPaise,
            'currency' => $currency,
            'timestamp' => $timestamp,
            'checksum' => hash_hmac('sha256', $message, $secretKey),
        ];
    }

    /**
     * Browser-return signature: HMAC-SHA256 with secretKey over every
     * returned field except "signature", sorted by key, as "k=v|k=v".
     * Same rule as PaymentWebhook::sabReturn().
     *
     * @param array<string,mixed> $params
     */
    public function isValidReturnSignature(array $params): bool
    {
        $secretKey = (string) ($this->config['secretKey'] ?? '');
        $received = (string) ($params['signature'] ?? '');
        if ($secretKey === '' || $received === '') {
            return false;
        }

        unset($params['signature']);
        ksort($params);
        $pairs = [];
        foreach ($params as $key => $value) {
            $pairs[] = $key . '=' . (is_scalar($value) ? (string) $value : '');
        }

        return hash_equals(hash_hmac('sha256', implode('|', $pairs), $secretKey), $received);
    }

    public function validateConfiguration(): array
    {
        $errors = [];
        if (empty($this->config['secretKey'])) {
            $errors[] = 'Missing required field: secretKey';
        }

        return [
            'valid' => $errors === [],
            'errors' => $errors,
        ];
    }

    private function resolveBaseUrl(): string
    {
        $override = trim((string) ($this->config['enquiryBaseUrl'] ?? ''));
        if ($override !== '') {
            return rtrim($override, '/');
        }

        // Same "env" field the app reads via getPaymentConfig(); accept the
        // common spellings so a "prod"/"live"/"Production " config never
        // silently falls back to staging.
        $env = strtolower(trim((string) ($this->config['env'] ?? $this->config['environment'] ?? 'staging')));

        return self::BASE_URLS[in_array($env, ['production', 'prod', 'live'], true) ? 'production' : 'staging'];
    }
}
