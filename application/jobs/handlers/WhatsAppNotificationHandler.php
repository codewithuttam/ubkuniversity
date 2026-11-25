<?php

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Delivers one queued WhatsApp message (job_type notification.whatsapp).
 * Recipients are resolved and messages sent by WhatsAppService, the same
 * code the synchronous fallback uses. BackgroundJobWorker has already
 * activated the tenant database.
 *
 * Retry policy (no duplicate deliveries):
 *  - bad payload / unknown audience / gateway not configured
 *    -> NonRetryableJobException;
 *  - add-on switched off by superadmin after queueing -> skipped quietly;
 *  - announced record not visible yet, or every recipient failing
 *    transiently -> RetryableJobException (nothing was delivered);
 *  - once at least one phone has received the message the job is never
 *    retried; remaining per-phone failures are only logged.
 */
class WhatsAppNotificationHandler implements JobHandlerInterface
{
    /** Same records PushNotificationHandler waits for. */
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
        $this->ci->load->library('WhatsAppService');
    }

    public function handle(array $tenant, array $payload, int $attempt): void
    {
        $branchId = (int) ($tenant['branch_id'] ?? 0);
        $jobId = (string) ($payload['job_id'] ?? '');
        $source = is_array($payload['source'] ?? null) ? $payload['source'] : [];
        $service = $this->ci->whatsappservice;

        $this->validate($branchId, $payload);

        if ($jobId !== '' && $this->alreadyCompleted($jobId)) {
            $service->log('info', 'Skipped redelivered message of a completed job', ['job_id' => $jobId]);
            return;
        }

        if (!$service->isEnabled($branchId)) {
            $service->log('info', 'Skipped, WhatsApp add-on no longer enabled', ['job_id' => $jobId, 'branch_id' => $branchId]);
            return;
        }

        $this->assertSourceVisible($source);

        try {
            $phones = $service->resolvePhones($branchId, $payload['audience']);
        } catch (InvalidArgumentException $exception) {
            throw new NonRetryableJobException($exception->getMessage(), 0, $exception);
        }

        $media = is_array($payload['media'] ?? null) ? $payload['media'] : null;
        try {
            $result = $service->sendToPhones($branchId, $service->formatText((string) $payload['title'], (string) $payload['message']), $phones, $media);
        } catch (WhatsAppConfigException $exception) {
            throw new NonRetryableJobException($exception->getMessage(), 0, $exception);
        }

        $summary = [
            'job_id' => $jobId,
            'branch_id' => $branchId,
            'attempt' => $attempt,
            'source' => $source,
            'title' => (string) $payload['title'],
            'recipients' => $result['recipients'],
            'sent' => $result['sent'],
            'rejected' => count($result['rejected']),
            'failed' => count($result['failed']),
            'errors' => $result['errors'],
        ];

        if ($result['sent'] === 0 && $result['failed'] !== []) {
            $service->log('warning', 'Nothing delivered, will retry', $summary);
            throw new RetryableJobException(sprintf(
                'No WhatsApp message accepted (%s).',
                (string) json_encode($result['errors'])
            ));
        }

        $service->log($result['failed'] === [] && $result['rejected'] === [] ? 'info' : 'warning', 'Message processed', $summary);
    }

    /**
     * @param array<string,mixed> $payload
     */
    private function validate(int $branchId, array $payload): void
    {
        if ($branchId <= 0) {
            throw new NonRetryableJobException('Invalid branch_id.');
        }
        foreach (['title', 'message'] as $field) {
            if (!isset($payload[$field]) || !is_string($payload[$field])) {
                throw new NonRetryableJobException(sprintf('Invalid %s.', $field));
            }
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
