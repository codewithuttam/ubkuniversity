<?php
defined('BASEPATH') || exit('No direct script access allowed');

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

    public function buildDedupeKey(array $context): string
    {
        ksort($context);

        return md5((string) json_encode($context));
    }

    public function createJob(
        string $jobType,
        string $queueName,
        int $fkAdminId,
        int $branchId,
        string $dedupeKey,
        array $dedupeContext,
        int $totalItems,
        ?int $createdBy = null,
        int $maxAttempts = 3
    ): array {
        return $this->ci->BackgroundJobModel->createJob(
            $this->generateJobId(),
            $jobType,
            $queueName,
            $fkAdminId,
            $branchId,
            $dedupeKey,
            $dedupeContext,
            $totalItems,
            $createdBy,
            $maxAttempts
        );
    }

    public function getJob(string $jobId): ?array
    {
        $cached = $this->ci->jobstatusservice->getJob($jobId);
        if ($cached !== null) {
            return $cached;
        }

        return $this->ci->BackgroundJobModel->findByJobId($jobId);
    }

    public function publishItems(array $job, string $routingKey, array $items): void
    {
        $jobId = (string) $job['job_id'];
        $fkAdminId = (int) $job['fk_admin_id'];
        $branchId = (int) $job['branch_id'];

        log_message(
            'info',
            'BackgroundJobService: publishItems START job=' . $jobId .
            ' queue=' . $job['queue_name'] .
            ' routing=' . $routingKey .
            ' items=' . count($items)
        );

        $this->ci->rabbitmqlib->declareQueue(
            (string) $job['queue_name'],
            $routingKey
        );

        foreach ($items as $item) {
            $this->ci->rabbitmqlib->publish($routingKey, [
                'job_id'       => $jobId,
                'job_type'     => $job['job_type'],
                'queue'        => $job['queue_name'],
                'tenant'       => [
                    'fk_admin_id' => $fkAdminId,
                    'branch_id'   => $branchId
                ],
                'item_type'    => $item['item_type'],
                'item_id'      => $item['item_id'],
                'payload'      => $item['payload'],
                'attempt'      => 1,
                'max_attempts' => (int) $job['max_attempts'],
                'created_at'   => date('Y-m-d H:i:s')
            ]);
        }

        log_message('info', 'BackgroundJobService: publishItems DONE job=' . $jobId);
    }
}