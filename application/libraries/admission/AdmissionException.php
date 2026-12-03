<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * A validation / business failure with the HTTP code and the user-safe
 * message the admission controllers return as-is.
 */
class AdmissionException extends RuntimeException
{
    private int $httpCode;
    /** @var array<string,mixed> extra response data, e.g. sms_debug */
    private array $data;

    public function __construct(int $httpCode, string $message, array $data = [])
    {
        parent::__construct($message, $httpCode);
        $this->httpCode = $httpCode;
        $this->data = $data;
    }

    public function getHttpCode(): int
    {
        return $this->httpCode;
    }

    /** @return array<string,mixed> */
    public function getData(): array
    {
        return $this->data;
    }
}
