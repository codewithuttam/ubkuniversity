<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * An error the student panel shows as-is: HTTP code + the message for the
 * student (see StudentPanelController::run()).
 */
class StudentPanelException extends RuntimeException
{
    private int $httpCode;

    public function __construct(int $httpCode, string $message)
    {
        parent::__construct($message);
        $this->httpCode = $httpCode;
    }

    public function getHttpCode(): int
    {
        return $this->httpCode;
    }

    public static function notFound(): self
    {
        return new self(200, NO_DATA_FOUND);
    }

    public static function invalid(string $message): self
    {
        return new self(400, $message);
    }
}
