<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Orchestrates one staff member's monthly attendance report generation.
 * Contains zero attendance business logic itself - it switches to the
 * correct tenant database, validates the staff belongs to that tenant,
 * then delegates entirely to the existing AttendanceService
 * (rebuildAttendanceSummary + calculatePenalties), the same single source
 * of truth POST /attendance/rebuild-summary already uses. Both of those
 * calls are full-overwrite/upsert operations, so redelivering the same
 * message is always safe (idempotent).
 */
class AttendanceReportHandler implements JobHandlerInterface
{
    /** @var CI_Controller */
    private $ci;

    public function __construct()
    {
        $this->ci = get_instance();
    }

    public function handle(array $tenant, array $payload, int $attempt): void
    {
        $fkAdminId = (int) ($tenant['fk_admin_id'] ?? 0);
        $branchId = (int) ($tenant['branch_id'] ?? 0);
        $staffId = (int) ($payload['staff_id'] ?? 0);
        $month = (int) ($payload['month'] ?? 0);
        $year = (int) ($payload['year'] ?? 0);

        $this->validate($fkAdminId, $branchId, $staffId, $month, $year);
        $this->switchToTenantDatabase($fkAdminId, $branchId);

        if (!$this->staffBelongsToBranch($staffId, $branchId)) {
            throw new NonRetryableJobException(
                sprintf('Staff %d not found for branch %d.', $staffId, $branchId)
            );
        }

        $this->ci->load->library('AttendanceService');

        try {
            $this->ci->attendanceservice->rebuildAttendanceSummary($staffId, $branchId, $month, $year);
            $this->ci->attendanceservice->calculatePenalties($staffId, $branchId, $month, $year);
        } catch (InvalidArgumentException $exception) {
            throw new NonRetryableJobException($exception->getMessage(), 0, $exception);
        } catch (Throwable $throwable) {
            throw new RetryableJobException($throwable->getMessage(), 0, $throwable);
        }
    }

    private function validate(int $fkAdminId, int $branchId, int $staffId, int $month, int $year): void
    {
        if ($fkAdminId <= 0 || $branchId <= 0) {
            throw new NonRetryableJobException('Invalid tenant identity (fk_admin_id/branch_id).');
        }

        if ($staffId <= 0) {
            throw new NonRetryableJobException('Invalid staff_id.');
        }

        if ($month < 1 || $month > 12) {
            throw new NonRetryableJobException('Invalid month.');
        }

        if ($year < 2000 || $year > 2100) {
            throw new NonRetryableJobException('Invalid year.');
        }
    }

    private function switchToTenantDatabase(int $fkAdminId, int $branchId): void
    {
        $this->ci->load->library('TenantDbSwitcher');

        try {
            $schemaName = $this->ci->tenantdbswitcher->resolveSchemaName($this->ci, $fkAdminId, $branchId);
        } catch (Throwable $throwable) {
            throw new RetryableJobException('Tenant lookup failed: ' . $throwable->getMessage(), 0, $throwable);
        }

        if ($schemaName === null) {
            throw new NonRetryableJobException(
                sprintf('Unable to resolve tenant schema for admin %d / branch %d.', $fkAdminId, $branchId)
            );
        }

        try {
            $this->ci->tenantdbswitcher->activate($this->ci, $schemaName);
        } catch (Throwable $throwable) {
            throw new RetryableJobException('Tenant DB switch failed: ' . $throwable->getMessage(), 0, $throwable);
        }
    }

    private function staffBelongsToBranch(int $staffId, int $branchId): bool
    {
        $row = $this->ci->db
            ->select('id')
            ->from('staff')
            ->where('id', $staffId)
            ->where('fk_branchID', $branchId)
            ->get()
            ->row_array();

        return $row !== null && $row !== [];
    }
}
