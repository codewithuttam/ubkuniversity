<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thrown by DepartmentPayrollReportService when the branch has no active
 * academy_years session configured - Payrole_helper needs a session id for
 * its holiday-count lookup, and the report only takes month/year, so the
 * "current" session is resolved automatically rather than required as a
 * request param.
 */
class DepartmentPayrollSessionMissingException extends RuntimeException
{
}
