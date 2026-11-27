<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * background_jobs is the permanent, generic job ledger - shared by every
 * job_type. Redis (JobStatusService) only mirrors fast-moving progress;
 * this model is always the source of truth. Never attendance-specific.
 */
class BackgroundJobModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * Inserts a job row. Returns false (never a fatal CI error page) if the
     * insert violates uk_active_job - that's the DB-level guard against a
     * duplicate active job winning a race against createJob()'s own
     * SELECT-then-insert check; the caller re-queries findActiveJob() to
     * hand back the winner's job_id.
     *
     * @param array<string,mixed> $data
     */
    public function insertJob(array $data): bool
    {
        $previousDebugSetting = $this->db->db_debug;
        $this->db->db_debug = false;

        $result = $this->db->insert('background_jobs', $data);

        $this->db->db_debug = $previousDebugSetting;

        return (bool) $result;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findByJobId(string $jobId): ?array
    {
        $row = $this->db
            ->where('job_id', $jobId)
            ->get('background_jobs')
            ->row_array();

        return $row !== [] ? $row : null;
    }

    /**
     * Active (queued/processing) job matching the same logical request,
     * used by BackgroundJobService::createJob() for the friendly
     * duplicate-job response path.
     *
     * @return array<string,mixed>|null
     */
    public function findActiveJob(int $fkAdminId, int $branchId, string $jobType, string $dedupeKey): ?array
    {
        $row = $this->db
            ->where('fk_admin_id', $fkAdminId)
            ->where('branch_id', $branchId)
            ->where('job_type', $jobType)
            ->where('dedupe_key', $dedupeKey)
            ->where_in('status', ['queued', 'processing'])
            ->order_by('id', 'DESC')
            ->limit(1)
            ->get('background_jobs')
            ->row_array();

        return $row !== [] ? $row : null;
    }

    /**
     * Fails an active job created before $cutoff - one whose messages were
     * lost (dropped by the worker, RabbitMQ restarted, worker never ran)
     * and that would otherwise block its dedupe key forever. The status and
     * created_at guards make it a no-op for a job that finished or is still
     * young, so only a truly abandoned row is released.
     *
     * @return bool true when the job was marked failed
     */
    public function markStaleFailed(string $jobId, string $cutoff, string $errorMessage): bool
    {
        $this->db
            ->where('job_id', $jobId)
            ->where_in('status', ['queued', 'processing'])
            ->where('created_at <', $cutoff)
            ->update('background_jobs', [
                'status'        => 'failed',
                'completed_at'  => date('Y-m-d H:i:s'),
                'error_message' => $errorMessage
            ]);

        return $this->db->affected_rows() > 0;
    }

    public function markStarted(string $jobId): void
    {
        $this->db
            ->where('job_id', $jobId)
            ->where('status', 'queued')
            ->update('background_jobs', [
                'status'     => 'processing',
                'started_at' => date('Y-m-d H:i:s')
            ]);
    }

    /**
     * Atomic per-item progress update - safe under concurrent workers
     * because processed_items/failed_items/progress are all derived from
     * the row's own current values inside one UPDATE statement (InnoDB
     * row lock), never a read-then-write from PHP.
     */
    public function incrementProcessed(string $jobId): void
    {
        $this->db->query(
            'UPDATE background_jobs
                SET processed_items = processed_items + 1,
                    progress = LEAST(100, ROUND(((processed_items + 1 + failed_items) / GREATEST(total_items, 1)) * 100, 2))
              WHERE job_id = ?',
            [$jobId]
        );
    }

    public function incrementFailed(string $jobId): void
    {
        $this->db->query(
            'UPDATE background_jobs
                SET failed_items = failed_items + 1,
                    progress = LEAST(100, ROUND(((processed_items + failed_items + 1) / GREATEST(total_items, 1)) * 100, 2))
              WHERE job_id = ?',
            [$jobId]
        );
    }

    /**
     * Flips status to completed/completed_with_errors exactly once, the
     * moment processed+failed reaches total. The WHERE status='processing'
     * guard means a second concurrent call (from another worker finishing
     * the last item at nearly the same time) is a no-op - only the first
     * one to commit actually transitions the row.
     */
    public function completeIfFinished(string $jobId): void
    {
        $this->db->query(
            "UPDATE background_jobs
                SET status = CASE WHEN failed_items = 0 THEN 'completed' ELSE 'completed_with_errors' END,
                    completed_at = ?
              WHERE job_id = ?
                AND status = 'processing'
                AND (processed_items + failed_items) >= total_items",
            [date('Y-m-d H:i:s'), $jobId]
        );
    }

    public function markFailed(string $jobId, string $errorMessage): void
    {
        $this->db
            ->where('job_id', $jobId)
            ->update('background_jobs', [
                'status'        => 'failed',
                'completed_at'  => date('Y-m-d H:i:s'),
                'error_message' => $errorMessage
            ]);
    }
}
