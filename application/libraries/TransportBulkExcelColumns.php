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

    /**
     * @param array<string,string> $labels display labels for the Class /
     *   Section columns (the institution's own words, see institutionLabels())
     * @return string[] the Excel header row, in column order
     */
    public static function headers(array $labels = array()): array
    {
        return array_values(self::labelled($labels));
    }

    /**
     * The institution's words for the two display-only columns ("Class" /
     * "Section" for a school, "Branch" / "Year" for a college).
     *
     * @return array<string,string>
     */
    public static function institutionLabels(int $branchId): array
    {
        $ci =& get_instance();
        $ci->load->helper('institution');

        return array(
            self::STUDENT_CLASS => institution_term($branchId, 'class'),
            self::SECTION => institution_term($branchId, 'section'),
        );
    }

    /** HEADERS with the display-only labels replaced; required labels never change. */
    private static function labelled(array $labels): array
    {
        $headers = self::HEADERS;
        foreach (array(self::STUDENT_CLASS, self::SECTION) as $key) {
            if (isset($labels[$key]) && is_string($labels[$key]) && $labels[$key] !== '') {
                $headers[$key] = $labels[$key];
            }
        }

        return $headers;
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
     * Accepts the default label too, so a file exported before the
     * institution's words changed still maps.
     *
     * @param array<string,mixed> $excelRow
     * @param array<string,string> $labels same labels the export used
     * @return array<string,mixed>
     */
    public static function mapRow(array $excelRow, array $labels = array()): array
    {
        $mapped = array();
        foreach (self::labelled($labels) as $key => $label) {
            $mapped[$key] = $excelRow[$label] ?? $excelRow[self::HEADERS[$key]] ?? '';
        }
        return $mapped;
    }
}
