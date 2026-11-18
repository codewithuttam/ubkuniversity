<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Expected API failure for the report-card template designer endpoints.
 * Carries the HTTP status and any extra fields for the
 * {success:false, message, ...} body (e.g. "errors", "code").
 */
class ReportCardDesignerException extends RuntimeException
{
    private int $httpCode;

    /** @var array<string,mixed> */
    private array $extra;

    /**
     * @param array<string,mixed> $extra
     */
    public function __construct(int $httpCode, string $message, array $extra = [])
    {
        parent::__construct($message);
        $this->httpCode = $httpCode;
        $this->extra = $extra;
    }

    public function getHttpCode(): int
    {
        return $this->httpCode;
    }

    /**
     * @return array<string,mixed>
     */
    public function getExtra(): array
    {
        return $this->extra;
    }

    /**
     * @param array<string,string> $errors field => message
     */
    public static function validation(array $errors): self
    {
        return new self(400, 'Validation failed.', ['errors' => $errors]);
    }

    public static function notFound(): self
    {
        return new self(404, 'Template not found.');
    }

    public static function nameTaken(): self
    {
        return new self(409, 'Template name already exists.', ['code' => 'NAME_TAKEN']);
    }
}
