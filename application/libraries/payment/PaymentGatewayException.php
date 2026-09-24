<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Gateway-agnostic exception every adapter (HdfcSmartGateway, etc.) throws
 * instead of letting SDK-specific exceptions (e.g. Juspay\Exception\JuspayException)
 * escape to controllers - keeps SDK internals, file paths and credentials out
 * of anything that could reach a response body or log line meant for support
 * staff rather than developers.
 */
class PaymentGatewayException extends RuntimeException
{
    private string $errorCode;

    public function __construct(string $message, string $errorCode = 'PAYMENT_GATEWAY_ERROR', ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
        $this->errorCode = $errorCode;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }
}
