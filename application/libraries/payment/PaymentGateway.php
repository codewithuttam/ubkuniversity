<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Contract every payment gateway adapter (HdfcSmartGateway today; future
 * JuspayGateway/PaytmGateway/SabPaisaGateway) implements. Deliberately
 * gateway-agnostic - no HDFC/Juspay-specific fields - so PaymentService can
 * resolve and call any gateway the same way.
 */
interface PaymentGatewayInterface
{
    /**
     * @param array<string,mixed> $paymentData
     * @return array<string,mixed>
     */
    public function createPayment(array $paymentData): array;

    /**
     * @return array<string,mixed>
     */
    public function getPaymentStatus(string $transactionId): array;

    /**
     * @param array<string,mixed> $response
     * @return array<string,mixed>
     */
    public function verifyPayment(array $response): array;

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function processWebhook(array $payload): array;

    /**
     * @param array<string,mixed> $refundData
     * @return array<string,mixed>
     */
    public function refund(array $refundData): array;

    /**
     * @return array<string,mixed>
     */
    public function validateConfiguration(): array;
}
