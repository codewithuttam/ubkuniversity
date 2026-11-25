<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Maps a job_type routing key to its handler. This is the one place new
 * job types get registered (notification.sms -> SmsHandler,
 * notification.push -> PushHandler, ...) - BackgroundJobWorker never
 * knows about individual handlers directly.
 */
class JobRouter
{
    /** @var array<string,class-string<JobHandlerInterface>> */
    private array $handlers = [
        'attendance.report'   => AttendanceReportHandler::class,
        'report_card.generate' => ReportCardGenerationHandler::class,
        'exammgmt.report' => ExamReportGenerationHandler::class,
        'notification.push' => PushNotificationHandler::class,
        'notification.whatsapp' => WhatsAppNotificationHandler::class,
    ];

    public function resolve(string $jobType): JobHandlerInterface
    {
        if (!isset($this->handlers[$jobType])) {
            throw new NonRetryableJobException(sprintf('No handler registered for job_type "%s".', $jobType));
        }

        $handlerClass = $this->handlers[$jobType];

        return new $handlerClass();
    }
}
