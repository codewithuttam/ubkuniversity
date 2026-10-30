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

        $curl = curl_init($this->resolveBaseUrl() . '/api/v2/payments/enquiry');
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

        if ($raw === false) {
            throw new PaymentGatewayException('SabPaisa enquiry request failed: ' . $curlError, 'GATEWAY_UNREACHABLE');
        }

        $response = json_decode((string) $raw, true);
        if (!is_array($response)) {
            throw new PaymentGatewayException('SabPaisa enquiry returned an invalid response (HTTP ' . $httpCode . ').', 'INVALID_GATEWAY_RESPONSE');
        }

        if ($httpCode < 200 || $httpCode >= 300 || ($response['success'] ?? false) !== true) {
            throw new PaymentGatewayException(
                (string) ($response['errorMessage'] ?? ('SabPaisa enquiry failed (HTTP ' . $httpCode . ').')),
                (string) ($response['errorCode'] ?? 'ENQUIRY_FAILED')
            );
        }

        return $response;
    }

    /**
     * Normalizes all three payload shapes: browser return / S2S webhook
     * (snake_case, amount in rupees) and the enquiry API (camelCase,
     * paidAmount in rupees, amountPaise in paise).
     */
    public function verifyPayment(array $response): array
    {
        $status = strtoupper((string) ($response['status'] ?? ''));

        $amount = null;
        if (isset($response['amount'])) {
            $amount = (float) $response['amount'];
        } elseif (isset($response['paidAmount'])) {
            $amount = (float) $response['paidAmount'];
        } elseif (isset($response['amountPaise'])) {
            $amount = ((int) $response['amountPaise']) / 100;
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

        $env = strtolower((string) ($this->config['env'] ?? 'staging'));

        return self::BASE_URLS[$env === 'production' ? 'production' : 'staging'];
    }
}
