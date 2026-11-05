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

    public function __construct(int $httpCode, string $message)
    {
        parent::__construct($message, $httpCode);
        $this->httpCode = $httpCode;
    }

    public function getHttpCode(): int
    {
        return $this->httpCode;
    }
}
