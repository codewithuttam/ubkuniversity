<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Certificate Management - 005
 *
 * certificate_approvals: one row per workflow decision. level_no 0 is the
 * submission itself; levels 1..n are approver decisions. The unique key on
 * (request, cycle, level) means two approvers clicking "approve" on the same
 * level at the same time cannot both succeed - the second insert fails and
 * the API answers 409.
 */
return [
    'version'        => '005',
    'name'           => 'create_certificate_approvals',
    'description'    => 'Approval levels, decisions and remarks per certificate request.',
    'transactional'  => false,
    'creates_tables' => ['certificate_approvals'],
    'up'             => [
        "CREATE TABLE IF NOT EXISTS `certificate_approvals` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `fk_branchID` INT NOT NULL,
            `request_id` BIGINT UNSIGNED NOT NULL,
            `cycle_no` SMALLINT UNSIGNED NOT NULL,
            `level_no` TINYINT UNSIGNED NOT NULL COMMENT '0 = submission, 1..n = approval levels',
            `level_name` VARCHAR(100) NULL DEFAULT NULL,
            `action` ENUM('submitted','approved','auto_approved','rejected','returned') NOT NULL,
            `actor_id` INT NULL DEFAULT NULL,
            `actor_type` VARCHAR(10) NULL DEFAULT NULL,
            `actor_role_id` INT NULL DEFAULT NULL,
            `remarks` VARCHAR(500) NULL DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_cert_appr_request_cycle_level` (`request_id`, `cycle_no`, `level_no`),
            KEY `idx_cert_appr_branch_actor` (`fk_branchID`, `actor_type`, `actor_id`),
            CONSTRAINT `fk_cert_appr_request` FOREIGN KEY (`request_id`) REFERENCES `certificate_requests` (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    'verify'         => [
        'tables'  => ['certificate_approvals'],
        'indexes' => ['certificate_approvals' => ['uk_cert_appr_request_cycle_level']],
    ],
    'down'           => ['DROP TABLE IF EXISTS `certificate_approvals`'],
];
