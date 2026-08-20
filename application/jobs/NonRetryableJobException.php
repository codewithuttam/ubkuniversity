<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Permanent, business-data failure (invalid payload, invalid/unknown
 * tenant, missing staff, invalid month/year). The worker acks the message
 * immediately (it will never succeed on retry), records the error, and
 * never requeues it - regardless of how many attempts remain.
 */
class NonRetryableJobException extends RuntimeException
{
}
