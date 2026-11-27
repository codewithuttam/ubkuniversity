<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Generic background job lifecycle: create (with duplicate protection),
 * publish one message per item, and record progress/errors as workers
 * report back. Knows nothing about attendance (or any other job_type)
 * specifically - callers supply job_type/queue/routing key/payload shape.
 *
 * MySQL (BackgroundJobModel/BackgroundJobErrorModel) is always the
 * permanent record; JobStatusService (Redis) is only a fast-read mirror.
 */
class BackgroundJobService
{
    /** @var CI_Controller */
    private $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('BackgroundJobModel');
        $this->ci->load->model('BackgroundJobErrorModel');
        $this->ci->load->library('JobStatusService');
        $this->ci->load->library('RabbitMQLib');
    }

    public function generateJobId(): string
    {
        return sprintf('JOB-%s-%s', date('Ymd'), strtoupper(bin2hex(random_bytes(3))));
    }

    /**
     * Deterministic key for "this is the same logical bulk request" -
     * e.g. ['month'=>8,'year'=>2026,'department_id'=>5] for attendance.report.
     *
     * @param array<string,mixed> $context
     */
    public function buildDedupeKey(array $context): string
    {
        ksort($context);

        return md5((string) json_encode($context));
    }

    /**
     * Creates the job row, or - if an identical request is already
     * queued/processing for this fk_admin_id+branch_id+job_type+dedupe
     * combination - returns that existing job instead (created=false).
     * The uk_active_job generated-column unique index on background_jobs
     * is what actually prevents a duplicate under concurrent requests;
     * this method's own SELECT-then-insert is just the friendly path that
     * turns the race into "here's the existing job_id" instead of a 500.
     *
     * @param array<string,mixed> $dedupeContext
     * @param array<string,mixed> $payload stored for audit/replay, not re-parsed by this class
     * @return array{created:bool, job: array<string,mixed>}
     */
    public function createJob(
        int $fkAdminId,
        int $branchId,
        string $jobType,
        string $queueName,
        array $dedupeContext,
        array $payload,
        int $totalItems,
        ?string $createdBy = null,
        ?int $maxAttempts = null
    ): array {
        $dedupeKey = $this->buildDedupeKey($dedupeContext);

        $existing = $this->ci->BackgroundJobModel->findActiveJob($fkAdminId, $branchId, $jobType, $dedupeKey);
        if ($existing !== null && !$this->releaseIfStale($existing)) {
            return ['created' => false, 'job' => $existing];
        }

        $jobId = $this->generateJobId();

        $inserted = $this->ci->BackgroundJobModel->insertJob([
            'job_id'       => $jobId,
            'job_type'     => $jobType,
            'queue_name'   => $queueName,
            'fk_admin_id'  => $fkAdminId,
            'branch_id'    => $branchId,
            'dedupe_key'   => $dedupeKey,
            'status'       => 'queued',
            'total_items'  => $totalItems,
            'max_attempts' => $maxAttempts ?? (int) config_item('background_job_max_attempts'),
            'payload'      => json_encode($payload),
            'created_by'   => $createdBy,
            'created_at'   => date('Y-m-d H:i:s')
        ]);

        if (!$inserted) {
            $existing = $this->ci->BackgroundJobModel->findActiveJob($fkAdminId, $branchId, $jobType, $dedupeKey);
            if ($existing !== null) {
                return ['created' => false, 'job' => $existing];
            }

            throw new RuntimeException('Unable to create background job.');
        }

        $this->ci->jobstatusservice->initialize($fkAdminId, $branchId, $jobId, $jobType, $totalItems);

        return ['created' => true, 'job' => $this->getJob($jobId)];
    }

    /**
     * Publishes one RabbitMQ message per item - never a batch payload, so
     * 5,000 staff means 5,000 independent messages multiple workers can
     * pull from concurrently.
     *
     * @param array<string,mixed> $job a row from createJob()/getJob()
     * @param array<int,array{item_type:string,item_id:string,payload:array<string,mixed>}> $items
     */
    public function publishItems(array $job, string $routingKey, array $items): void
    {
        $jobId = (string) $job['job_id'];
        $fkAdminId = (int) $job['fk_admin_id'];
        $branchId = (int) $job['branch_id'];

        try {
            $this->ci->rabbitmqlib->declareQueue((string) $job['queue_name'], $routingKey);

            foreach ($items as $item) {
                $this->ci->rabbitmqlib->publish($routingKey, [
                    'job_id'       => $jobId,
                    'job_type'     => $job['job_type'],
                    'queue'        => $job['queue_name'],
                    'tenant'       => ['fk_admin_id' => $fkAdminId, 'branch_id' => $branchId],
                    'item_type'    => $item['item_type'],
                    'item_id'      => $item['item_id'],
                    'payload'      => $item['payload'],
                    'attempt'      => 1,
                    'max_attempts' => (int) $job['max_attempts'],
                    'created_at'   => date('Y-m-d H:i:s')
                ]);
            }
        } catch (Throwable $throwable) {
            $message = 'Failed to dispatch job messages: ' . $throwable->getMessage();
            $this->ci->BackgroundJobModel->markFailed($jobId, $message);
            $this->ci->jobstatusservice->fail($fkAdminId, $branchId, $jobId, $message);

            throw new RuntimeException($message, 0, $throwable);
        } finally {
            $this->ci->rabbitmqlib->close();
        }
    }

    public function recordSuccess(string $jobId): void
    {
        $job = $this->getJob($jobId);
        if ($job === null) {
            return;
        }

        $this->ci->BackgroundJobModel->markStarted($jobId);
        $this->ci->BackgroundJobModel->incrementProcessed($jobId);
        $this->ci->jobstatusservice->incrementProcessed((int) $job['fk_admin_id'], (int) $job['branch_id'], $jobId);

        $this->finalizeIfComplete($jobId);
    }

    public function recordFailure(
        string $jobId,
        string $itemType,
        string $itemId,
        int $attempt,
        ?string $errorCode,
        string $errorMessage
    ): void {
        $job = $this->getJob($jobId);
        if ($job === null) {
            return;
        }

        $this->ci->BackgroundJobErrorModel->insertError([
            'job_id'        => $jobId,
            'fk_admin_id'   => (int) $job['fk_admin_id'],
            'branch_id'     => (int) $job['branch_id'],
            'item_type'     => $itemType,
            'item_id'       => $itemId,
            'attempt'       => $attempt,
            'error_code'    => $errorCode,
            'error_message' => $errorMessage,
            'created_at'    => date('Y-m-d H:i:s')
        ]);

        $this->ci->BackgroundJobModel->markStarted($jobId);
        $this->ci->BackgroundJobModel->incrementFailed($jobId);
        $this->ci->jobstatusservice->incrementFailed((int) $job['fk_admin_id'], (int) $job['branch_id'], $jobId);

        $this->finalizeIfComplete($jobId);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function getJob(string $jobId): ?array
    {
        return $this->ci->BackgroundJobModel->findByJobId($jobId);
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function getErrors(string $jobId, int $limit = 100, int $offset = 0): array
    {
        return $this->ci->BackgroundJobErrorModel->getByJobId($jobId, $limit, $offset);
    }

    /**
     * Whether a job's messages may still be delivered. A failed job (stale
     * or failed to dispatch) has been replaced or abandoned, so the worker
     * acks its leftover messages without running them.
     */
    public function isJobRunnable(string $jobId): bool
    {
        $job = $this->getJob($jobId);

        return $job === null || $job['status'] !== 'failed';
    }

    /**
     * Marks an active job failed when it is older than
     * background_job_stale_minutes, so a job whose messages were lost
     * stops blocking a fresh request with the same parameters.
     *
     * @param array<string,mixed> $job
     * @return bool true when the job was released
     */
    private function releaseIfStale(array $job): bool
    {
        $staleMinutes = (int) config_item('background_job_stale_minutes');
        if ($staleMinutes <= 0) {
            return false;
        }

        $cutoff = date('Y-m-d H:i:s', time() - ($staleMinutes * 60));
        $released = $this->ci->BackgroundJobModel->markStaleFailed(
            (string) $job['job_id'],
            $cutoff,
            sprintf('Abandoned: not finished within %d minutes; replaced by a new request.', $staleMinutes)
        );

        if ($released) {
            $this->ci->jobstatusservice->fail(
                (int) $job['fk_admin_id'],
                (int) $job['branch_id'],
                (string) $job['job_id'],
                'Abandoned: not finished in time.'
            );
        }

        return $released;
    }

    private function finalizeIfComplete(string $jobId): void
    {
        $this->ci->BackgroundJobModel->completeIfFinished($jobId);

        $job = $this->getJob($jobId);
        if ($job !== null && in_array($job['status'], ['completed', 'completed_with_errors'], true)) {
            $this->ci->jobstatusservice->complete((int) $job['fk_admin_id'], (int) $job['branch_id'], $jobId, $job['status']);
        }
    }
}
