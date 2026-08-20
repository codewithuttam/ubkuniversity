<?php
defined('BASEPATH') || exit('No direct script access allowed');

use PhpAmqpLib\Message\AMQPMessage;

/**
 * Generic consumer loop shared by every queue (attendance.report today;
 * notification.*, report.*, payroll.process, library.report later). Knows
 * nothing about any single job_type's business rules - it only decodes the
 * standard job envelope, hands it to JobRouter, and turns the result into
 * ack/nack + retry + permanent-failure bookkeeping via BackgroundJobService.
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
