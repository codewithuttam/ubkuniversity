<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Contract every job_type handler implements (AttendanceReportHandler
 * today; SmsHandler/PushHandler/WhatsAppHandler/EmailHandler later).
 * A handler only orchestrates - it never contains its own domain
 * business logic, that stays in the existing service classes
 * (AttendanceService, etc) which remain the single source of truth.
 */
interface JobHandlerInterface
{
    /**
     * Processes exactly one unit of work from one job message.
     *
     * Must be idempotent: RabbitMQ can redeliver the same message, so
     * running handle() twice with the same $tenant/$payload must never
     * create duplicate side effects.
     *
     * Throw NonRetryableJobException for invalid/business-data errors
     * (bad payload, unknown tenant, missing staff, invalid month/year) -
     * the worker records a permanent failure and does not retry.
     *
     * Throw RetryableJobException (or let a generic Throwable escape) for
     * transient errors (DB/network hiccups) - the worker retries up to
     * max_attempts before giving up.
     *
     * @param array{fk_admin_id:int,branch_id:int} $tenant
     * @param array<string,mixed> $payload
     */
    public function handle(array $tenant, array $payload, int $attempt): void;
}
