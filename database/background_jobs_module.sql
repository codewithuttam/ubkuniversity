-- ===========================================================
-- Generic Background Job Processing module (RabbitMQ + Redis).
-- Run once per tenant school_* database (and against the
-- new-school provisioning template). Not auto-applied by this
-- codebase - no CI migrations system exists here.
--
-- background_jobs is the permanent, generic job ledger shared by
-- every job_type (attendance.report today; notification.sms,
-- notification.push, notification.whatsapp, notification.email,
-- payroll.process, library.report, ... later). Redis
-- (JobStatusService) only mirrors fast-moving progress counters -
-- this table is always the source of truth.
-- ===========================================================

-- ---------------------------------------------------------
-- 1. background_jobs
-- ---------------------------------------------------------

CREATE TABLE IF NOT EXISTS background_jobs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    job_id VARCHAR(64) NOT NULL,
    job_type VARCHAR(64) NOT NULL,
    queue_name VARCHAR(64) NOT NULL,

    fk_admin_id INT NOT NULL,
    branch_id INT NOT NULL,

    -- Deterministic hash of the request parameters that make a job
    -- "the same request" (e.g. month+year+department_id for
    -- attendance.report). Combined with fk_admin_id/branch_id/job_type
    -- this identifies one logical bulk request.
    dedupe_key VARCHAR(64) NOT NULL,

    status ENUM('queued', 'processing', 'completed', 'completed_with_errors', 'failed')
        NOT NULL DEFAULT 'queued',

    total_items INT UNSIGNED NOT NULL DEFAULT 0,
    processed_items INT UNSIGNED NOT NULL DEFAULT 0,
    failed_items INT UNSIGNED NOT NULL DEFAULT 0,
    progress DECIMAL(5, 2) NOT NULL DEFAULT 0.00,

    max_attempts TINYINT UNSIGNED NOT NULL DEFAULT 3,

    payload JSON NULL,

    created_by VARCHAR(64) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    started_at DATETIME NULL,
    completed_at DATETIME NULL,

    error_message TEXT NULL,

    -- NULL for every row except one that is currently queued/processing
    -- for a given admin+branch+job_type+dedupe_key combo. MySQL's unique
    -- index treats NULLs as distinct, so this is what actually enforces
    -- "no duplicate active bulk job" at the database level - the
    -- application-level SELECT-then-insert check in
    -- BackgroundJobService::createJob() is just the friendly path that
    -- returns the existing job_id instead of surfacing a 500 on the race.
    active_lock_key VARCHAR(191) GENERATED ALWAYS AS (
        CASE
            WHEN status IN ('queued', 'processing')
                THEN CONCAT(fk_admin_id, ':', branch_id, ':', job_type, ':', dedupe_key)
            ELSE NULL
        END
    ) STORED,

    PRIMARY KEY (id),

    UNIQUE KEY uk_job_id (job_id),
    UNIQUE KEY uk_active_job (active_lock_key),

    KEY idx_admin_branch (fk_admin_id, branch_id),
    KEY idx_job_type (job_type),
    KEY idx_status (status),
    KEY idx_created_at (created_at)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- 2. background_job_errors
-- ---------------------------------------------------------

CREATE TABLE IF NOT EXISTS background_job_errors (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    job_id VARCHAR(64) NOT NULL,
    fk_admin_id INT NOT NULL,
    branch_id INT NOT NULL,

    -- e.g. item_type='staff', item_id=<staff_id> for attendance.report
    item_type VARCHAR(32) NOT NULL,
    item_id VARCHAR(64) NOT NULL,

    attempt TINYINT UNSIGNED NOT NULL DEFAULT 1,
    error_code VARCHAR(64) NULL,
    error_message TEXT NOT NULL,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    KEY idx_job_id (job_id),
    KEY idx_admin_branch (fk_admin_id, branch_id),
    KEY idx_item (item_type, item_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
