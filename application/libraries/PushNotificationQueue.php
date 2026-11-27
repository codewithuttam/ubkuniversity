<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Hands push notifications to the existing background job system
 * (BackgroundJobService -> RabbitMQ -> BackgroundJobWorker ->
 * PushNotificationHandler) so API requests never wait for FCM.
 *
 * Call it only after the business write that the notification announces has
 * succeeded. CommonModel inserts/updates autocommit, so by the time
 * dispatch() runs the row is already visible to the worker. Never call it
 * inside an open transaction.
 *
 * If the tenant has no background job tables yet, the branch has no tenant
 * admin, or RabbitMQ is unreachable, the notification is delivered
 * synchronously instead (config push_notification_fallback = 'sync', the
 * default), which is exactly what the call sites did before. Set it to
 * 'none' to drop the notification (logged) rather than block the request.
 * Delivery or dispatch problems never throw out of dispatch() - a created
 * record is never turned into an API error by a notification.
 */
class PushNotificationQueue
{
    public const JOB_TYPE = 'notification.push';
    public const QUEUE_NAME = 'notification.push';

    /** @var CI_Controller */
    private $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->library('PushNotificationService');
    }

    /**
     * Queues one notification for an audience (see
     * PushNotificationService::resolveTokens() for the audience types).
     *
     * $source ties the notification to the record it announces, e.g.
     * ['module' => 'syllabus', 'id' => 15]. A dispatch with the same source,
     * title, path and audience while an earlier one is still queued is
     * collapsed into that job (duplicate prevention). Without a source id
     * every dispatch is independent.
     *
     * @param array<string,mixed> $audience
     * @param array{module?:string, id?:int|string} $source
     * @return array{mode:string, job_id:?string, results:array<int,array<string,mixed>>}
     *         mode: queued | duplicate | sync | skipped
     */
    public function dispatch(
        int $branchId,
        string $title,
        string $message,
        string $path,
        array $audience,
        array $source = [],
        ?string $createdBy = null
    ): array {
        return $this->dispatchMany($branchId, [[
            'title' => $title,
            'message' => $message,
            'path' => $path,
            'audience' => $audience,
        ]], $source, $createdBy);
    }

    /**
     * Queues several notifications as one background job with one queue
     * message per notification (e.g. one personalised attendance message per
     * student), so workers process them independently.
     *
     * @param array<int,array{title:string, message:string, path:string, audience:array<string,mixed>}> $notifications
     * @param array{module?:string, id?:int|string} $source
     * @return array{mode:string, job_id:?string, results:array<int,array<string,mixed>>}
     */
    public function dispatchMany(int $branchId, array $notifications, array $source = [], ?string $createdBy = null): array
    {
        $items = $this->buildItems($notifications, $source);
        if ($items === [] || $branchId <= 0) {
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
            $this->ci->pushnotificationservice->log('error', 'Queue dispatch failed', [
                'branch_id' => $branchId,
                'job_id' => $job['job_id'] ?? null,
                'source' => $source,
                'error' => $throwable->getMessage(),
            ]);
        }

        return $this->fallback($branchId, $items, $source, $job['job_id'] ?? null);
    }

    /**
     * The value the legacy helper returned to callers that echo it in their
     * API response (student_notify, staff_notify, notification_data): tokens
     * FCM rejected with HTTP 400. Only known when the notification was
     * delivered synchronously; a queued notification has not been sent yet,
     * so this is [] - the same value those responses carried when nothing
     * was rejected.
     *
     * @param array{mode:string, results:array<int,array<string,mixed>>} $dispatch
     * @return array<int,string>
     */
    public function rejectedTokens(array $dispatch): array
    {
        $tokens = [];
        foreach ($dispatch['results'] as $result) {
            foreach ((array) ($result['invalid_400'] ?? []) as $token) {
                $tokens[] = $token;
            }
        }

        return $tokens;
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
        if ((string) config_item('push_notification_fallback') === 'none') {
            $this->ci->pushnotificationservice->log('warning', 'Queue unavailable, notification dropped (fallback=none)', [
                'branch_id' => $branchId,
                'source' => $source,
                'notifications' => count($items),
            ]);

            return ['mode' => 'skipped', 'job_id' => $jobId, 'results' => []];
        }

        $results = [];
        foreach ($items as $item) {
            $payload = $item['payload'];
            try {
                $tokens = $this->ci->pushnotificationservice->resolveTokens($branchId, $payload['audience']);
                $results[] = $this->ci->pushnotificationservice->sendToTokens(
                    $branchId,
                    $payload['title'],
                    $payload['message'],
                    $payload['path'],
                    $tokens
                );
            } catch (Throwable $throwable) {
                $this->ci->pushnotificationservice->log('error', 'Synchronous push delivery failed', [
                    'branch_id' => $branchId,
                    'source' => $source,
                    'error' => $throwable->getMessage(),
                ]);
                $results[] = ['recipients' => 0, 'sent' => 0, 'invalid' => [], 'invalid_400' => [], 'failed' => [], 'errors' => []];
            }
        }

        $this->ci->pushnotificationservice->log('info', 'Delivered synchronously (queue unavailable)', [
            'branch_id' => $branchId,
            'source' => $source,
            'job_id' => $jobId,
            'sent' => array_sum(array_column($results, 'sent')),
        ]);

        return ['mode' => 'sync', 'job_id' => $jobId, 'results' => $results];
    }

    /**
     * @param array<int,array<string,mixed>> $notifications
     * @param array<string,mixed> $source
     * @return array<int,array{item_type:string, item_id:string, payload:array<string,mixed>}>
     */
    private function buildItems(array $notifications, array $source): array
    {
        $items = [];
        foreach ($notifications as $notification) {
            $audience = (array) ($notification['audience'] ?? []);
            if (($audience['type'] ?? '') === 'tokens') {
                $audience['tokens'] = array_values(array_unique(array_filter((array) ($audience['tokens'] ?? []), static function ($token): bool {
                    return is_string($token) && trim($token) !== '';
                })));
                if ($audience['tokens'] === []) {
                    continue;
                }
            }

            $items[] = [
                'item_type' => 'notification',
                'item_id' => (string) (count($items) + 1),
                'payload' => [
                    'title' => (string) ($notification['title'] ?? ''),
                    'message' => (string) ($notification['message'] ?? ''),
                    'path' => (string) ($notification['path'] ?? ''),
                    'audience' => $audience,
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
            'notifications' => md5((string) json_encode(array_column($items, 'payload'))),
        ];
        if (isset($source['id']) && (string) $source['id'] !== '') {
            $context['id'] = (string) $source['id'];
        } else {
            $context['nonce'] = bin2hex(random_bytes(8));
        }

        return $context;
    }

    /**
     * What background_jobs.payload keeps for audit: titles, paths, audience
     * descriptors and the source - never device tokens or message bodies.
     *
     * @param array<int,array<string,mixed>> $items
     * @param array<string,mixed> $source
     * @return array<string,mixed>
     */
    private function auditPayload(array $items, array $source): array
    {
        $notifications = [];
        foreach ($items as $item) {
            $audience = $item['payload']['audience'];
            if (isset($audience['tokens'])) {
                $audience['tokens'] = count($audience['tokens']);
            }
            $notifications[] = [
                'title' => $item['payload']['title'],
                'path' => $item['payload']['path'],
                'audience' => $audience,
            ];
        }

        return ['source' => $source, 'notifications' => array_slice($notifications, 0, 20), 'count' => count($items)];
    }
}
