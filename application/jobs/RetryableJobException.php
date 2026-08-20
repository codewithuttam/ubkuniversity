<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Transient failure (DB hiccup, network blip, RabbitMQ/broker issue,
 * external provider timeout). The worker nacks with requeue=true and
 * retries the message up to max_attempts before recording a permanent
 * failure.
 */
class RetryableJobException extends RuntimeException
{
}
