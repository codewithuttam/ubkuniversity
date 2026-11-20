<?php

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Expected workflow / validation failure of the subject-wise attendance
 * module, mapped 1:1 to the API response (HTTP status, message, machine
 * code, field errors).
 */
class SubjectAttendanceException extends RuntimeException
{
    private int $httpCode;
    private string $errorCode;
    /** @var list<array{field:?string,message:string,code:string}> */
    private array $errors;

    /**
     * @param list<array{field:?string,message:string,code:string}> $errors
     */
    public function __construct(int $httpCode, string $message, string $errorCode, array $errors = [])
    {
        parent::__construct($message);
        $this->httpCode = $httpCode;
        $this->errorCode = $errorCode;
        $this->errors = $errors !== [] ? $errors : [['field' => null, 'message' => $message, 'code' => $errorCode]];
    }

    /**
     * @param array<string,string> $fieldErrors field => message
     */
    public static function validation(array $fieldErrors): self
    {
        $errors = [];
        foreach ($fieldErrors as $field => $message) {
            $errors[] = ['field' => $field, 'message' => $message, 'code' => 'VALIDATION_ERROR'];
        }

        return new self(422, 'Validation failed.', 'VALIDATION_ERROR', $errors);
    }

    public static function notFound(string $message): self
    {
        return new self(404, $message, 'NOT_FOUND');
    }

    public static function forbidden(string $message, string $code = 'FORBIDDEN'): self
    {
        return new self(403, $message, $code);
    }

    public static function conflict(string $message, string $code = 'CONFLICT'): self
    {
        return new self(409, $message, $code);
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
     * @return list<array{field:?string,message:string,code:string}>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
