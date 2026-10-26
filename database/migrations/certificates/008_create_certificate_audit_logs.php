<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Certificate Management - 008
 *
 * certificate_audit_logs: append-only trail of every create/edit/publish/
 * submit/approve/reject/return/issue/download/reprint/revoke/settings change.
 * The application never updates or deletes rows in this table.
 */
return [
    'version'        => '008',
    'name'           => 'create_certificate_audit_logs',
    'description'    => 'Append-only audit trail of certificate actions.',
    'transactional'  => false,
    'creates_tables' => ['certificate_audit_logs'],
    'up'             => [
        "CREATE TABLE IF NOT EXISTS `certificate_audit_logs` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `fk_branchID` INT NOT NULL,
            `object_type` ENUM('type','template','request','issued','settings','asset') NOT NULL,
            `object_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
            `request_id` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'Set for request/issued events so one query returns a certificate history',
            `action` VARCHAR(40) NOT NULL,
            `actor_id` INT NULL DEFAULT NULL,
            `actor_type` VARCHAR(10) NULL DEFAULT NULL,
            `ip_address` VARCHAR(45) NULL DEFAULT NULL,
            `user_agent` VARCHAR(255) NULL DEFAULT NULL,
            `details` JSON NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_cert_audit_branch_created` (`fk_branchID`, `created_at`),
            KEY `idx_cert_audit_object` (`fk_branchID`, `object_type`, `object_id`),
            KEY `idx_cert_audit_request` (`request_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    'verify'         => [
        'tables'  => ['certificate_audit_logs'],
        'indexes' => ['certificate_audit_logs' => ['idx_cert_audit_branch_created', 'idx_cert_audit_object', 'idx_cert_audit_request']],
    ],
    'down'           => ['DROP TABLE IF EXISTS `certificate_audit_logs`'],
];
