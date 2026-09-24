<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Orchestrates one staff member's monthly attendance report generation.
 * Contains zero attendance business logic itself - it validates the staff
 * belongs to the tenant then delegates entirely to the existing
 * AttendanceService (rebuildAttendanceSummary + calculatePenalties), the
 * same single source of truth POST /attendance/rebuild-summary already
 * uses. BackgroundJobWorker has already activated the tenant's database
 * (from the envelope) before calling handle(), so this never switches
 * databases itself. Both AttendanceService calls are full-overwrite/upsert
 * operations, so redelivering the same message is always safe (idempotent).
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
        $branchId = (int) ($tenant['branch_id'] ?? 0);
        $staffId = (int) ($payload['staff_id'] ?? 0);
        $month = (int) ($payload['month'] ?? 0);
        $year = (int) ($payload['year'] ?? 0);

        $this->validate($staffId, $month, $year);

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

    private function validate(int $staffId, int $month, int $year): void
    {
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
