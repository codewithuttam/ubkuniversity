<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Carries an HTTP status, a user facing message, a stable machine readable
 * error code and field level errors from the certificate services to the
 * controllers, which turn it into the standard
 * {Status, message, data, errors} response.
 */
class CertificateException extends RuntimeException
{
    private int $httpCode;
    private string $errorCode;
    /** @var list<array{field:?string,message:string}> */
    private array $errors;

    /**
     * @param list<array{field:?string,message:string}> $errors
     */
    public function __construct(int $httpCode, string $message, string $errorCode = 'CERTIFICATE_ERROR', array $errors = [])
    {
        parent::__construct($message, $httpCode);
        $this->httpCode = $httpCode;
        $this->errorCode = $errorCode;
        $this->errors = $errors !== [] ? $errors : [['field' => null, 'message' => $message]];
    }

    public static function validation(array $errors, string $message = 'Validation failed.'): self
    {
        return new self(422, $message, 'VALIDATION_FAILED', $errors);
    }

    public static function notFound(string $what): self
    {
        return new self(404, $what . ' not found.', 'NOT_FOUND');
    }

    public static function forbidden(string $message = 'You do not have permission to perform this action.'): self
    {
        return new self(403, $message, 'FORBIDDEN');
    }

    public static function conflict(string $message, string $errorCode = 'CONFLICT'): self
    {
        return new self(409, $message, $errorCode);
    }

    public function getHttpCode(): int
    {
        return $this->httpCode;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    /**
     * @return list<array{field:?string,message:string,code?:string}>
     */
    public function getErrors(): array
    {
        return array_map(fn (array $error): array => $error + ['code' => $this->errorCode], $this->errors);
    }
}
