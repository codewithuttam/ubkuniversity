<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Single, centralized place that knows how Redis keys are shaped for this
 * ERP. Every key is scoped by fk_admin_id + branch_id (never branch_id
 * alone - the same branch_id can exist under different admins) so callers
 * cannot accidentally invent an inconsistent/collision-prone key by hand.
 */
class RedisKeyBuilder
{
    public function jobStatus(int $fkAdminId, int $branchId, string $jobId): string
    {
        return sprintf('job:%d:%d:%s:status', $fkAdminId, $branchId, $jobId);
    }

    public function attendanceJob(int $fkAdminId, int $branchId, int $year, int $month): string
    {
        return sprintf('attendance:job:%d:%d:%d:%02d', $fkAdminId, $branchId, $year, $month);
    }

    /**
     * Branch dashboard snapshot. Scoped by tenant schema_name (unique per
     * tenant, and always present in the JWT) since the dashboard request has
     * no fk_admin_id; the date makes "today" figures roll over at midnight.
     */
    public function dashboardOverview(string $schemaName, int $branchId, int $sessionId, string $date): string
    {
        return sprintf('dashboard:overview:%s:%d:%d:%s', $schemaName, $branchId, $sessionId, $date);
    }

    public function attendanceSummary(int $fkAdminId, int $branchId, int $staffId, int $year, int $month): string
    {
        return sprintf('attendance:summary:%d:%d:%d:%d:%02d', $fkAdminId, $branchId, $staffId, $year, $month);
    }
}
