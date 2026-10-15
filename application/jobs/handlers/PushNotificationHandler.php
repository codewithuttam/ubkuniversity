<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Delivers one queued push notification (job_type notification.push).
 * Contains no FCM logic itself - recipients are resolved and messages sent by
 * PushNotificationService, the same code the synchronous paths use.
 * BackgroundJobWorker has already activated the tenant database.
 *
 * Retry policy (no duplicate deliveries):
 *  - bad payload / unknown audience / branch without Firebase credentials
 *    -> NonRetryableJobException (permanent failure, recorded once);
 *  - announced record not visible yet, OAuth/network failure before the first
 *    send, or every recipient failing transiently -> RetryableJobException.
 *    In all of these nothing has been delivered, so a retry cannot duplicate;
 *  - once at least one device has received the message the job is never
 *    retried; remaining per-device failures are only logged.
 * A message redelivered after its job already completed is skipped.
 */
class PushNotificationHandler implements JobHandlerInterface
{
    /**
     * Records a notification may announce; the worker waits (retries) until
     * the row is visible so it never notifies about an uncommitted record.
     */
    private const SOURCE_TABLES = [
        'syllabus' => 'syllabus',
        'notes' => 'notes',
        'homework' => 'homework',
        'notices' => 'notices',
        'messages' => 'messages',
    ];

    /** @var CI_Controller */
    private $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->library('PushNotificationService');
    }

    public function handle(array $tenant, array $payload, int $attempt): void
    {
        $branchId = (int) ($tenant['branch_id'] ?? 0);
        $jobId = (string) ($payload['job_id'] ?? '');
        $source = is_array($payload['source'] ?? null) ? $payload['source'] : [];
        $service = $this->ci->pushnotificationservice;

        $this->validate($branchId, $payload);

        if ($jobId !== '' && $this->alreadyCompleted($jobId)) {
            $service->log('info', 'Skipped redelivered notification of a completed job', ['job_id' => $jobId]);
            return;
        }

        $this->assertSourceVisible($source);

        try {
            $tokens = $service->resolveTokens($branchId, $payload['audience']);
        } catch (InvalidArgumentException $exception) {
            throw new NonRetryableJobException($exception->getMessage(), 0, $exception);
        }

        try {
            $result = $service->sendToTokens($branchId, (string) $payload['title'], (string) $payload['message'], (string) $payload['path'], $tokens);
        } catch (PushNotificationConfigException $exception) {
            throw new NonRetryableJobException($exception->getMessage(), 0, $exception);
        } catch (PushNotificationTransientException $exception) {
            throw new RetryableJobException($exception->getMessage(), 0, $exception);
        }

        $summary = [
            'job_id' => $jobId,
            'branch_id' => $branchId,
            'attempt' => $attempt,
            'source' => $source,
            'title' => (string) $payload['title'],
            'recipients' => $result['recipients'],
            'sent' => $result['sent'],
            'invalid' => count($result['invalid']),
            'failed' => count($result['failed']),
            'errors' => $result['errors'],
        ];

        if ($result['sent'] === 0 && $result['failed'] !== []) {
            $service->log('warning', 'Nothing delivered, will retry', $summary);
            throw new RetryableJobException(sprintf(
                'No device accepted the notification (%s).',
                (string) json_encode($result['errors'])
            ));
        }

        $service->log($result['failed'] === [] ? 'info' : 'warning', 'Notification processed', $summary);
    }

    /**
     * @param array<string,mixed> $payload
     */
    private function validate(int $branchId, array $payload): void
    {
        if ($branchId <= 0) {
            throw new NonRetryableJobException('Invalid branch_id.');
        }
        foreach (['title', 'message', 'path'] as $field) {
            if (!isset($payload[$field]) || !is_string($payload[$field])) {
                throw new NonRetryableJobException(sprintf('Invalid %s.', $field));
            }
        }
        if (trim($payload['path']) === '') {
            throw new NonRetryableJobException('Invalid path.');
        }
        if (!is_array($payload['audience'] ?? null) || empty($payload['audience']['type'])) {
            throw new NonRetryableJobException('Invalid audience.');
        }
    }

    private function alreadyCompleted(string $jobId): bool
    {
        $row = $this->ci->db->select('status')->from('background_jobs')->where('job_id', $jobId)->get()->row_array();

        return isset($row['status']) && in_array($row['status'], ['completed', 'completed_with_errors'], true);
    }

    /**
     * @param array<string,mixed> $source
     */
    private function assertSourceVisible(array $source): void
    {
        $table = self::SOURCE_TABLES[(string) ($source['module'] ?? '')] ?? null;
        $id = (int) ($source['id'] ?? 0);
        if ($table === null || $id <= 0) {
            return;
        }

        $exists = $this->ci->db->select('id')->from($table)->where('id', $id)->limit(1)->get()->num_rows() > 0;
        if (!$exists) {
            throw new RetryableJobException(sprintf('%s %d is not visible yet.', $table, $id));
        }
    }
}
