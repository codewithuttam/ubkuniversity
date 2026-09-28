<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/PaymentGateway.php';
require_once __DIR__ . '/PaymentGatewayException.php';

/**
 * SabPaisa adapter for the browser-return flow only
 * (PaymentWebhook::sabReturn()). Unlike HdfcSmartGateway, there is no
 * SabPaisa server-to-server "query transaction" status API integrated in
 * this codebase - SabPaisa instead redirects the browser back with the
 * result already in the query string, HMAC-SHA256 signed (over the
 * alphabetically-sorted "key=value" pairs, keyed with the tenant's
 * secretKey). The controller verifies that signature before ever calling
 * this class, so by the time processWebhook() runs, $payload is already
 * authenticated as SabPaisa's own - the same trust role a live status query
 * plays for HDFC. processWebhook() therefore just normalizes the payload
 * instead of re-fetching anything.
 *
 * createPayment()/getPaymentStatus()/refund() are intentionally not
 * implemented: order creation (and any future status polling) for SabPaisa
 * lives in api/payment_gateway/PaymentProcess.php's separate flow - this
 * class exists solely so PaymentService::finalize() can run for
 * signature-verified SabPaisa returns.
 */
class SabPaisaGateway implements PaymentGatewayInterface
{
    /** @var array<string,mixed> */
    private array $config;

    /**
     * @param array<string,mixed> $config Decrypted config for one tenant: secretKey.
     */
    public function __construct(array $config)
    {
        $this->config = $config;
    }

    public function createPayment(array $paymentData): array
    {
        throw new PaymentGatewayException('SabPaisaGateway does not support createPayment().', 'NOT_IMPLEMENTED');
    }

    public function getPaymentStatus(string $transactionId): array
    {
        throw new PaymentGatewayException(
            'SabPaisaGateway has no live status query API; use processWebhook() with the signature-verified return payload instead.',
            'NOT_IMPLEMENTED'
        );
    }

    public function verifyPayment(array $response): array
    {
        $status = strtoupper((string) ($response['status'] ?? ''));

        return [
            'status' => $status === 'SUCCESS' ? 'SUCCESS' : 'FAILED',
            'raw_status' => $response['status'] ?? null,
            'order_id' => $response['merchant_txn_id'] ?? null,
            'amount' => isset($response['paid_amount']) ? (float) $response['paid_amount'] : null,
            // Browser return sends transaction_id; the S2S webhook sends txn_id.
            'txn_id' => $response['transaction_id'] ?? $response['txn_id'] ?? null,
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
}
