<?php
defined('BASEPATH') || exit('No direct script access allowed');

use PhpAmqpLib\Message\AMQPMessage;

/**
 * Generic consumer loop shared by every queue (attendance.report today;
 * notification.*, report.*, payroll.process, library.report later). Knows
 * nothing about any single job_type's business rules - it only decodes the
 * standard job envelope, hands it to JobRouter, and turns the result into
 * ack/nack + retry + permanent-failure bookkeeping via BackgroundJobService.
 *
 * The CLI process has no JWT to read a schema name from, so - mirroring the
 * post_controller_constructor Db_switcher hook that activates a tenant's
 * database for every HTTP request before the controller runs - this worker
 * activates the envelope's tenant database (via TenantDbSwitcher) before
 * doing anything else with the message: before resolving a handler, before
 * calling it, and before any BackgroundJobService bookkeeping. That way a
 * failure at any stage (unknown job_type, bad payload, business error) is
 * always recorded in the correct tenant's background_jobs, never in
 * whichever database happened to be active from a previous message.
 */
class BackgroundJobWorker
{
    /** @var CI_Controller */
    private $ci;
    private JobRouter $router;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->library('RabbitMQLib');
        $this->ci->load->library('BackgroundJobService');
        $this->ci->load->library('TenantDbSwitcher');
        $this->router = new JobRouter();
    }

    public function run(string $queueName, string $routingKey): void
    {
        $this->ci->rabbitmqlib->declareQueue($queueName, $routingKey);

        $this->ci->rabbitmqlib->consume($queueName, function (AMQPMessage $message): void {
            $this->handleMessage($message);
        });
    }

    private function handleMessage(AMQPMessage $message): void
    {
        $envelope = json_decode($message->getBody(), true);

        if (!is_array($envelope) || !$this->isValidEnvelope($envelope)) {
            log_message('error', 'BackgroundJobWorker: malformed job message - ' . $message->getBody());
            $this->ci->rabbitmqlib->nack($message, false);

            return;
        }

        $jobId = (string) $envelope['job_id'];
        $tenant = (array) $envelope['tenant'];
        $payload = (array) $envelope['payload'];
        $attempt = (int) $envelope['attempt'];

        try {
            $this->activateTenantDatabase($tenant);
        } catch (Throwable $throwable) {
            // No valid tenant connection exists yet to record bookkeeping
            // against - writing to whatever database happened to be active
            // would corrupt a different tenant's ledger, so log and drop
            // instead. This mirrors an unresolvable schema_name in the HTTP
            // Db_switcher hook, which also fails the request rather than
            // silently falling back to some other tenant.
            log_message('error', sprintf(
                'BackgroundJobWorker: tenant DB switch failed for job %s (admin %s / branch %s) - %s',
                $jobId,
                (string) ($tenant['fk_admin_id'] ?? ''),
                (string) ($tenant['branch_id'] ?? ''),
                $throwable->getMessage()
            ));
            $this->ci->rabbitmqlib->nack($message, false);

            return;
        }

        if (!$this->ci->backgroundjobservice->isJobRunnable($jobId)) {
            // Leftover message of a job that was marked failed (stale or
            // dispatch error) - a newer job already covers this request.
            $this->ci->rabbitmqlib->ack($message);

            return;
        }

        try {
            $handler = $this->router->resolve((string) $envelope['job_type']);
            $handler->handle($tenant, $payload, $attempt);

            $this->ci->backgroundjobservice->recordSuccess($jobId);
            $this->ci->rabbitmqlib->ack($message);
        } catch (NonRetryableJobException $exception) {
            $this->recordPermanentFailure($envelope, 'invalid_data', $exception->getMessage());
            $this->ci->rabbitmqlib->ack($message);
        } catch (Throwable $throwable) {
            $this->handleRetryableFailure($message, $envelope, $throwable);
        }
    }

    /**
     * Activates the envelope's tenant database on the worker's existing
     * connection - the CLI equivalent of the JWT-driven Db_switcher hook
     * used for HTTP requests. Must run before the job_type is even resolved,
     * since "no handler registered" and every other failure still needs to
     * be recorded in the right tenant's background_jobs.
     *
     * @param array<string,mixed> $tenant
     */
    private function activateTenantDatabase(array $tenant): void
    {
        $fkAdminId = (int) ($tenant['fk_admin_id'] ?? 0);
        $branchId = (int) ($tenant['branch_id'] ?? 0);

        if ($fkAdminId <= 0 || $branchId <= 0) {
            throw new RuntimeException('Invalid tenant identity (fk_admin_id/branch_id).');
        }

        $schemaName = $this->ci->tenantdbswitcher->resolveSchemaName($this->ci, $fkAdminId, $branchId);
        if ($schemaName === null) {
            throw new RuntimeException(
                sprintf('Unable to resolve tenant schema for admin %d / branch %d.', $fkAdminId, $branchId)
            );
        }

        $this->ci->tenantdbswitcher->activate($this->ci, $schemaName);
    }

    private function handleRetryableFailure(AMQPMessage $message, array $envelope, Throwable $throwable): void
    {
        $attempt = (int) $envelope['attempt'];
        $maxAttempts = (int) $envelope['max_attempts'];

        if ($attempt < $maxAttempts) {
            $retryEnvelope = $envelope;
            $retryEnvelope['attempt'] = $attempt + 1;

            $this->ci->rabbitmqlib->publish((string) $envelope['queue'], $retryEnvelope);
            $this->ci->rabbitmqlib->ack($message);

            return;
        }

        $this->recordPermanentFailure($envelope, 'max_attempts_exceeded', $throwable->getMessage());
        $this->ci->rabbitmqlib->ack($message);
    }

    private function recordPermanentFailure(array $envelope, string $errorCode, string $errorMessage): void
    {
        $this->ci->backgroundjobservice->recordFailure(
            (string) $envelope['job_id'],
            (string) $envelope['item_type'],
            (string) $envelope['item_id'],
            (int) $envelope['attempt'],
            $errorCode,
            $errorMessage
        );
    }

    /**
     * @param array<string,mixed> $envelope
     */
    private function isValidEnvelope(array $envelope): bool
    {
        foreach (['job_id', 'job_type', 'queue', 'tenant', 'item_type', 'item_id', 'payload', 'attempt', 'max_attempts'] as $field) {
            if (!array_key_exists($field, $envelope)) {
                return false;
            }
        }

        return is_array($envelope['tenant'])
            && isset($envelope['tenant']['fk_admin_id'], $envelope['tenant']['branch_id'])
            && is_array($envelope['payload']);
    }
}
