<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Fast-moving job progress in Redis. MySQL (BackgroundJobModel /
 * background_jobs) remains the permanent source of truth - this class only
 * mirrors it for cheap polling. Status is stored as a Redis HASH (not a
 * JSON blob) so processed_items/failed_items can be incremented atomically
 * with HINCRBY across concurrent workers, never a PHP read-modify-write.
 *
 * Generic across every job_type - nothing attendance-specific lives here.
 */
class JobStatusService
{
    /** @var CI_Controller */
    protected $ci;

    private int $ttl;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->library('RedisLib');
        $this->ci->load->library('RedisKeyBuilder');
        $this->ttl = (int) config_item('background_job_redis_ttl');
    }

    public function initialize(int $fkAdminId, int $branchId, string $jobId, string $jobType, int $totalItems): void
    {
        $client = $this->client();
        if ($client === null) {
            return;
        }

        $key = $this->key($fkAdminId, $branchId, $jobId);
        $client->hmset($key, [
            'job_id'          => $jobId,
            'job_type'        => $jobType,
            'status'          => 'queued',
            'total_items'     => $totalItems,
            'processed_items' => 0,
            'failed_items'    => 0,
            'progress'        => '0.00',
            'created_at'      => date('Y-m-d H:i:s')
        ]);
        $client->expire($key, $this->ttl);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function get(int $fkAdminId, int $branchId, string $jobId): ?array
    {
        $client = $this->client();
        if ($client === null) {
            return null;
        }

        $data = $client->hgetall($this->key($fkAdminId, $branchId, $jobId));

        return $data !== [] ? $data : null;
    }

    /**
     * @param array<string,mixed> $fields
     */
    public function update(int $fkAdminId, int $branchId, string $jobId, array $fields): void
    {
        $client = $this->client();
        if ($client === null) {
            return;
        }

        $key = $this->key($fkAdminId, $branchId, $jobId);
        $client->hmset($key, $fields);
        $client->expire($key, $this->ttl);
    }

    public function incrementProcessed(int $fkAdminId, int $branchId, string $jobId): void
    {
        $this->incrementAndRecalculateProgress($fkAdminId, $branchId, $jobId, 'processed_items');
    }

    public function incrementFailed(int $fkAdminId, int $branchId, string $jobId): void
    {
        $this->incrementAndRecalculateProgress($fkAdminId, $branchId, $jobId, 'failed_items');
    }

    public function complete(int $fkAdminId, int $branchId, string $jobId, string $status): void
    {
        $this->update($fkAdminId, $branchId, $jobId, [
            'status'       => $status,
            'completed_at' => date('Y-m-d H:i:s')
        ]);
    }

    public function fail(int $fkAdminId, int $branchId, string $jobId, string $errorMessage): void
    {
        $this->update($fkAdminId, $branchId, $jobId, [
            'status'        => 'failed',
            'error_message' => $errorMessage,
            'completed_at'  => date('Y-m-d H:i:s')
        ]);
    }

    public function expire(int $fkAdminId, int $branchId, string $jobId, ?int $ttl = null): void
    {
        $client = $this->client();
        if ($client === null) {
            return;
        }

        $client->expire($this->key($fkAdminId, $branchId, $jobId), $ttl ?? $this->ttl);
    }

    private function incrementAndRecalculateProgress(int $fkAdminId, int $branchId, string $jobId, string $field): void
    {
        $client = $this->client();
        if ($client === null) {
            return;
        }

        $key = $this->key($fkAdminId, $branchId, $jobId);
        $client->hset($key, 'status', 'processing');
        $client->hincrby($key, $field, 1);

        [$processed, $failed, $total] = array_map(
            'intval',
            $client->hmget($key, ['processed_items', 'failed_items', 'total_items'])
        );

        $progress = $total > 0 ? round((($processed + $failed) / $total) * 100, 2) : 0.0;
        $client->hset($key, 'progress', (string) $progress);
        $client->expire($key, $this->ttl);
    }

    private function key(int $fkAdminId, int $branchId, string $jobId): string
    {
        return $this->ci->rediskeybuilder->jobStatus($fkAdminId, $branchId, $jobId);
    }

    /**
     * @return \Predis\Client|null
     */
    private function client()
    {
        return $this->ci->redislib->getClient();
    }
}
