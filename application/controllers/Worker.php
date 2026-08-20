<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * CLI entrypoint for the generic background job worker.
 *
 *   php index.php worker jobs                     # consumes the default (attendance.report) queue
 *   php index.php worker jobs attendance.report    # explicit job_type / queue / routing key
 *
 * Run one or more of these as long-lived OS processes (systemd/supervisor,
 * a Docker service, ...). RabbitMQ distributes messages across however
 * many are running - scaling out is "start another worker process", not a
 * code change. Each queue is independent, so a separate worker process is
 * started per job_type (attendance.report today; notification.sms,
 * notification.push, ... later each get their own).
 */
class Worker extends CI_Controller
{
    private const DEFAULT_JOB_TYPE = 'attendance.report';

    public function __construct()
    {
        parent::__construct();

        if (!is_cli()) {
            show_error('The background job worker can only be run from the command line.', 403);
        }
    }

    public function jobs(?string $jobType = null): void
    {
        $jobType = $jobType !== null && $jobType !== '' ? $jobType : self::DEFAULT_JOB_TYPE;

        fwrite(STDOUT, sprintf("[%s] Background job worker starting - queue: %s\n", date('Y-m-d H:i:s'), $jobType));

        $worker = new BackgroundJobWorker();
        $worker->run($jobType, $jobType);
    }
}
