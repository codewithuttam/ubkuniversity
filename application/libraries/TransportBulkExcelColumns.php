<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Single source of truth for the Transport bulk Export/Import Excel column
 * layout, so TransportBulkTemplateWriter (export), TransportBulkUpload and
 * TransportBulkAssignService (import) can never drift apart on column
 * names or order.
 *
 * student_id (students.id) is the only student identifier the import ever
 * trusts. first_name, last_name, Class and Section are display-only
 * reference columns filled in from the student database at export time and
 * are never used for matching, validation or duplicate detection on import.
 */
class TransportBulkExcelColumns
{
    public const STUDENT_ID = 'student_id';
    public const FIRST_NAME = 'first_name';
    public const LAST_NAME = 'last_name';
    public const ROUTE = 'route';
    public const VEHICLE = 'vehicle';
    public const STOP = 'stop';
    public const START_DATE = 'start_date';
    public const TRANSPORT_FEE = 'transport_fee';
    public const STUDENT_CLASS = 'class';
    public const SECTION = 'section';

    /** @var array<string,string> internal field key => Excel header label, in column order */
    private const HEADERS = array(
        self::STUDENT_ID => 'student_id',
        self::FIRST_NAME => 'first_name',
        self::LAST_NAME => 'last_name',
        self::ROUTE => 'Route',
        self::VEHICLE => 'Vehicle',
        self::STOP => 'Stop',
        self::START_DATE => 'Start Date',
        self::TRANSPORT_FEE => 'Transport Fee',
        self::STUDENT_CLASS => 'Class',
        self::SECTION => 'Section',
    );

    /**
     * Columns the import actually needs to identify and process a row.
     * first_name/last_name/Class/Section are labels only, so their absence
     * doesn't block an otherwise-valid upload.
     */
    private const REQUIRED_KEYS = array(self::STUDENT_ID, self::ROUTE, self::VEHICLE, self::STOP, self::START_DATE, self::TRANSPORT_FEE);

    /** @return string[] the Excel header row, in column order */
    public static function headers(): array
    {
        return array_values(self::HEADERS);
    }

    /** @return string[] the header labels the import treats as required */
    public static function requiredHeaders(): array
    {
        return array_values(array_intersect_key(self::HEADERS, array_flip(self::REQUIRED_KEYS)));
    }

    /**
     * Maps one parsed Excel row (header label => value, as returned by
     * TransportBulkUpload::parseUploadedBulkXlsx()) to internal field keys,
     * using the exact header labels export writes - so a row read back from
     * an unmodified exported file always maps cleanly.
     *
     * @param array<string,mixed> $excelRow
     * @return array<string,mixed>
     */
    public static function mapRow(array $excelRow): array
    {
        $mapped = array();
        foreach (self::HEADERS as $key => $label) {
            $mapped[$key] = $excelRow[$label] ?? '';
        }
        return $mapped;
    }
}
