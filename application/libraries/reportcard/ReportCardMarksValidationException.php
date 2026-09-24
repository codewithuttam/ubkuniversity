<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Field-level marks validation failures for bulk/individual marks-entry
 * saves - mirrors the {field, message}[] shape ReportCardExamValidationService
 * already returns for other endpoints, carried as an exception so
 * ReportCardMarksEntryService's save methods can fail fast without every
 * caller re-checking a separate errors array.
 */
class ReportCardMarksValidationException extends InvalidArgumentException
{
    /** @var array<int,array{field:?string,message:string}> */
    private array $errors;

    /**
     * @param array<int,array{field:?string,message:string}> $errors
     */
    public function __construct(array $errors)
    {
        $this->errors = $errors;
        parent::__construct($errors[0]['message'] ?? 'Marks validation failed.');
    }

    /**
     * @return array<int,array{field:?string,message:string}>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
