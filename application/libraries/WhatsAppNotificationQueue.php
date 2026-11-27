<?php

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Hands WhatsApp messages to the background job system
 * (BackgroundJobService -> RabbitMQ -> BackgroundJobWorker ->
 * WhatsAppNotificationHandler), alongside the push notification of the same
 * event, so API requests never wait for the WhatsApp gateway.
 *
 * Every dispatch first checks the branch's WhatsApp add-on (superadmin,
 * branch_service) and the event switch (config whatsapp_disabled_events);
 * when either is off nothing is written or sent - the call costs one cached
 * query. Like PushNotificationQueue it falls back to synchronous delivery
 * when the tenant has no background job tables or RabbitMQ is unreachable
 * (config whatsapp_fallback), and never throws: a created record is never
 * turned into an API error by a WhatsApp message.
 *
 * Call it only after the business write has succeeded, outside any open
 * transaction.
 */
class WhatsAppNotificationQueue
{
    public const JOB_TYPE = 'notification.whatsapp';
    public const QUEUE_NAME = 'notification.whatsapp';

    /** @var CI_Controller */
    private $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->library('WhatsAppService');
    }

    /**
     * Queues one WhatsApp message for an audience (see
     * WhatsAppService::resolvePhones() for the audience types).
     *
     * $event names the ERP event (notice, fees_payment, homework, ...) and is
     * what whatsapp_disabled_events switches off. $source ties the message
     * to the record it announces for duplicate prevention, as in
     * PushNotificationQueue.
     *
     * @param array<string,mixed> $audience
     * @param array{module?:string, id?:int|string} $source
     * @param array{type:string, url:string, mimetype:string, fileName:string}|null $media
     * @return array{mode:string, job_id:?string, results:array<int,array<string,mixed>>}
     *         mode: queued | duplicate | sync | skipped | disabled
     */
    public function dispatch(
        int $branchId,
        string $event,
        string $title,
        string $message,
        array $audience,
        array $source = [],
        ?string $createdBy = null,
        ?array $media = null
    ): array {
        return $this->dispatchMany($branchId, $event, [[
            'title' => $title,
            'message' => $message,
            'audience' => $audience,
            'media' => $media,
        ]], $source, $createdBy);
    }

    /**
     * Queues several messages (e.g. one personalised attendance message per
     * student) as one background job, one queue message each.
     *
     * @param array<int,array{title:string, message:string, audience:array<string,mixed>, media?:array<string,string>|null}> $messages
     * @param array{module?:string, id?:int|string} $source
     * @return array{mode:string, job_id:?string, results:array<int,array<string,mixed>>}
     */
    public function dispatchMany(int $branchId, string $event, array $messages, array $source = [], ?string $createdBy = null): array
    {
        $service = $this->ci->whatsappservice;
        try {
            if (!$service->isEnabled($branchId) || !$service->isEventEnabled($event)) {
                return ['mode' => 'disabled', 'job_id' => null, 'results' => []];
            }
        } catch (Throwable $throwable) {
            return ['mode' => 'disabled', 'job_id' => null, 'results' => []];
        }

        $source['event'] = $event;
        $items = $this->buildItems($messages, $source);
        if ($items === []) {
            return ['mode' => 'skipped', 'job_id' => null, 'results' => []];
        }

        $job = null;
        try {
            $fkAdminId = $this->queueAvailableFor($branchId);
            if ($fkAdminId !== null) {
                $created = $this->ci->backgroundjobservice->createJob(
                    $fkAdminId,
                    $branchId,
                    self::JOB_TYPE,
                    self::QUEUE_NAME,
                    $this->dedupeContext($items, $source),
                    $this->auditPayload($items, $source),
                    count($items),
                    $createdBy
                );
                $job = $created['job'];

                if (!$created['created']) {
                    return ['mode' => 'duplicate', 'job_id' => (string) $job['job_id'], 'results' => []];
                }

                foreach ($items as &$item) {
                    $item['payload']['job_id'] = (string) $job['job_id'];
                }
                unset($item);

                $this->ci->backgroundjobservice->publishItems($job, self::JOB_TYPE, $items);

                return ['mode' => 'queued', 'job_id' => (string) $job['job_id'], 'results' => []];
            }
        } catch (Throwable $throwable) {
            // publishItems() has already marked the job failed in the ledger.
            $service->log('error', 'Queue dispatch failed', [
                'branch_id' => $branchId,
                'job_id' => $job['job_id'] ?? null,
                'source' => $source,
                'error' => $throwable->getMessage(),
            ]);
        }

        return $this->fallback($branchId, $items, $source, $job['job_id'] ?? null);
    }

    /**
     * @return int|null the tenant fk_admin_id when queueing is possible
     */
    private function queueAvailableFor(int $branchId): ?int
    {
        /** @var CI_DB_query_builder $db */
        $db = $this->ci->db;
        if (!$db->table_exists('background_jobs') || !$db->table_exists('background_job_errors')) {
            return null;
        }

        $this->ci->load->model('BranchModel');
        $fkAdminId = $this->ci->BranchModel->getFkAdminIdFromMaster($branchId);
        if ($fkAdminId === null) {
            return null;
        }

        $this->ci->load->library('BackgroundJobService');

        return $fkAdminId;
    }

    /**
     * @param array<int,array<string,mixed>> $items
     * @param array<string,mixed> $source
     * @return array{mode:string, job_id:?string, results:array<int,array<string,mixed>>}
     */
    private function fallback(int $branchId, array $items, array $source, ?string $jobId): array
    {
        $service = $this->ci->whatsappservice;
        if ((string) config_item('whatsapp_fallback') === 'none') {
            $service->log('warning', 'Queue unavailable, message dropped (fallback=none)', [
                'branch_id' => $branchId,
                'source' => $source,
                'messages' => count($items),
            ]);

            return ['mode' => 'skipped', 'job_id' => $jobId, 'results' => []];
        }

        $results = [];
        foreach ($items as $item) {
            $payload = $item['payload'];
            try {
                $phones = $service->resolvePhones($branchId, $payload['audience']);
                $results[] = $service->sendToPhones(
                    $branchId,
                    $service->formatText($payload['title'], $payload['message']),
                    $phones,
                    $payload['media']
                );
            } catch (Throwable $throwable) {
                $service->log('error', 'Synchronous WhatsApp delivery failed', [
                    'branch_id' => $branchId,
                    'source' => $source,
                    'error' => $throwable->getMessage(),
                ]);
                $results[] = ['recipients' => 0, 'sent' => 0, 'failed' => [], 'rejected' => [], 'errors' => []];
            }
        }

        $service->log('info', 'Delivered synchronously (queue unavailable)', [
            'branch_id' => $branchId,
            'source' => $source,
            'job_id' => $jobId,
            'recipients' => array_sum(array_column($results, 'recipients')),
            'sent' => array_sum(array_column($results, 'sent')),
        ]);

        return ['mode' => 'sync', 'job_id' => $jobId, 'results' => $results];
    }

    /**
     * @param array<int,array<string,mixed>> $messages
     * @param array<string,mixed> $source
     * @return array<int,array{item_type:string, item_id:string, payload:array<string,mixed>}>
     */
    private function buildItems(array $messages, array $source): array
    {
        $items = [];
        foreach ($messages as $message) {
            $audience = (array) ($message['audience'] ?? []);
            if (($audience['type'] ?? '') === 'phones') {
                $audience['phones'] = array_values(array_unique(array_filter((array) ($audience['phones'] ?? []), static function ($phone): bool {
                    return is_scalar($phone) && trim((string) $phone) !== '';
                })));
                if ($audience['phones'] === []) {
                    continue;
                }
            }
            if (trim((string) ($message['message'] ?? '')) === '' && empty($message['media'])) {
                continue;
            }

            $items[] = [
                'item_type' => 'whatsapp',
                'item_id' => (string) (count($items) + 1),
                'payload' => [
                    'title' => (string) ($message['title'] ?? ''),
                    'message' => (string) ($message['message'] ?? ''),
                    'audience' => $audience,
                    'media' => is_array($message['media'] ?? null) ? $message['media'] : null,
                    'source' => $source,
                ],
            ];
        }

        return $items;
    }

    /**
     * @param array<int,array<string,mixed>> $items
     * @param array<string,mixed> $source
     * @return array<string,mixed>
     */
    private function dedupeContext(array $items, array $source): array
    {
        $context = [
            'module' => (string) ($source['module'] ?? ''),
            'messages' => md5((string) json_encode(array_column($items, 'payload'))),
        ];
        if (isset($source['id']) && (string) $source['id'] !== '') {
            $context['id'] = (string) $source['id'];
        } else {
            $context['nonce'] = bin2hex(random_bytes(8));
        }

        return $context;
    }

    /**
     * What background_jobs.payload keeps for audit: titles, audience
     * descriptors and the source - never phone numbers or message bodies.
     *
     * @param array<int,array<string,mixed>> $items
     * @param array<string,mixed> $source
     * @return array<string,mixed>
     */
    private function auditPayload(array $items, array $source): array
    {
        $messages = [];
        foreach ($items as $item) {
            $audience = $item['payload']['audience'];
            if (isset($audience['phones'])) {
                $audience['phones'] = count($audience['phones']);
            }
            $messages[] = [
                'title' => $item['payload']['title'],
                'audience' => $audience,
                'media' => $item['payload']['media'] !== null,
            ];
        }

        return ['source' => $source, 'messages' => array_slice($messages, 0, 20), 'count' => count($items)];
    }
}
