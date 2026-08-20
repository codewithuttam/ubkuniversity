<?php
defined('BASEPATH') || exit('No direct script access allowed');

use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Exception\AMQPExceptionInterface;
use PhpAmqpLib\Message\AMQPMessage;

/**
 * Single, generic RabbitMQ abstraction for the whole ERP job system.
 * Every consumer (attendance.report today; SMS/push/WhatsApp/email/
 * payroll/library later) publishes to and consumes from the same durable
 * "ubkerp.jobs" exchange through this one class - connection, channel,
 * declare, publish, consume, ack/nack and cleanup all live here so no
 * controller/worker ever touches php-amqplib directly.
 *
 * Config comes from RABBITMQ_HOST/PORT/USER/PASSWORD/VHOST/PREFETCH
 * (application/config/config.php), never hard-coded.
 */
class RabbitMQLib
{
    public const EXCHANGE = 'ubkerp.jobs';
    private const EXCHANGE_TYPE = 'direct';

    private string $host;
    private int $port;
    private string $user;
    private string $password;
    private string $vhost;
    private int $prefetch;

    private ?AMQPStreamConnection $connection = null;
    private ?AMQPChannel $channel = null;
    private bool $exchangeDeclared = false;
    /** @var array<string,bool> */
    private array $declaredQueues = [];

    public function __construct()
    {
        $this->host = (string) config_item('rabbitmq_host');
        $this->port = (int) config_item('rabbitmq_port');
        $this->user = (string) config_item('rabbitmq_user');
        $this->password = (string) config_item('rabbitmq_password');
        $this->vhost = (string) config_item('rabbitmq_vhost');
        $this->prefetch = (int) config_item('rabbitmq_prefetch');
    }

    /**
     * Declares (idempotently) a durable queue and binds it to the shared
     * exchange under the given routing key. Call once before publish()/
     * consume() for a queue - repeat calls within the same request/worker
     * process are free (memoized), and repeat calls across processes are
     * cheap no-ops on the broker side since AMQP declare is idempotent.
     */
    public function declareQueue(string $queueName, string $routingKey): void
    {
        if (isset($this->declaredQueues[$queueName])) {
            return;
        }

        $channel = $this->channel();
        $channel->queue_declare($queueName, false, true, false, false);
        $channel->queue_bind($queueName, self::EXCHANGE, $routingKey);

        $this->declaredQueues[$queueName] = true;
    }

    /**
     * Publishes one generic job message. $message must already follow the
     * standard job envelope (job_id, job_type, queue, tenant, payload,
     * attempt, max_attempts, created_at) - this class does not know or
     * care about job-specific shape.
     *
     * @param array<string,mixed> $message
     */
    public function publish(string $routingKey, array $message): void
    {
        $body = json_encode($message, JSON_THROW_ON_ERROR);

        $amqpMessage = new AMQPMessage($body, [
            'content_type'  => 'application/json',
            'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT
        ]);

        $this->channel()->basic_publish($amqpMessage, self::EXCHANGE, $routingKey);
    }

    /**
     * Starts a blocking consume loop on $queueName. $onMessage receives the
     * raw AMQPMessage - it is responsible for calling ack()/nack() itself
     * once the job has actually finished processing (manual ack only,
     * never auto-ack, so a crashed worker's in-flight message is
     * redelivered instead of silently lost).
     */
    public function consume(string $queueName, callable $onMessage): void
    {
        $channel = $this->channel();
        $channel->basic_qos(0, max(1, $this->prefetch), false);
        $channel->basic_consume($queueName, '', false, false, false, false, $onMessage);

        while ($channel->is_consuming()) {
            $channel->wait();
        }
    }

    public function ack(AMQPMessage $message): void
    {
        $message->getChannel()->basic_ack($message->getDeliveryTag());
    }

    public function nack(AMQPMessage $message, bool $requeue = false): void
    {
        $message->getChannel()->basic_nack($message->getDeliveryTag(), false, $requeue);
    }

    public function close(): void
    {
        try {
            if ($this->channel !== null) {
                $this->channel->close();
            }
            if ($this->connection !== null) {
                $this->connection->close();
            }
        } catch (AMQPExceptionInterface|Exception $exception) {
            log_message('error', 'RabbitMQLib::close() - ' . $exception->getMessage());
        } finally {
            $this->channel = null;
            $this->connection = null;
            $this->exchangeDeclared = false;
            $this->declaredQueues = [];
        }
    }

    public function __destruct()
    {
        $this->close();
    }

    private function connection(): AMQPStreamConnection
    {
        if ($this->connection === null) {
            $this->connection = new AMQPStreamConnection(
                $this->host,
                $this->port,
                $this->user,
                $this->password,
                $this->vhost
            );
        }

        return $this->connection;
    }

    private function channel(): AMQPChannel
    {
        if ($this->channel === null) {
            $this->channel = $this->connection()->channel();
        }

        if (!$this->exchangeDeclared) {
            $this->channel->exchange_declare(self::EXCHANGE, self::EXCHANGE_TYPE, false, true, false);
            $this->exchangeDeclared = true;
        }

        return $this->channel;
    }
}
