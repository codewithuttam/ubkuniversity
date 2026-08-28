<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * The vendored PHPExcel library (application/libraries/PHPExcel) predates
 * PHP 8.1 return-type-hint enforcement and null-to-scalar deprecations.
 * Building/writing any workbook with the Excel2007 writer exercises code
 * paths (chart handling, cell style/reference resolution) that raise
 * E_DEPRECATED notices on PHP 8.2 for essentially every cell. This app
 * runs with display_errors=1 in its development environment
 * (see index.php), so without suppression those notices are echoed as
 * HTML straight into the binary .xlsx response and corrupt it.
 *
 * Used by every .xlsx-streaming writer in the transport bulk-upload
 * feature (TransportBulkTemplateWriter, TransportBulkErrorReportWriter) so
 * the suppression logic - and the reasoning above - lives in one place.
 * Scoped to E_DEPRECATED only, and only for the duration of the callback,
 * so a genuine error in application code still surfaces normally.
 */
class PhpExcelOutputGuard
{
    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public static function run(callable $callback)
    {
        $previousHandler = set_error_handler(static function (int $severity): bool {
            return $severity === E_DEPRECATED;
        });

        try {
            return $callback();
        } finally {
            if ($previousHandler !== null) {
                set_error_handler($previousHandler);
            } else {
                restore_error_handler();
            }
        }
    }
}
