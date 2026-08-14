<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thrown by DepartmentPayrollReportService when department_id does not
 * resolve to a department belonging to the caller's branch.
 */
class DepartmentPayrollNotFoundException extends RuntimeException
{
}
