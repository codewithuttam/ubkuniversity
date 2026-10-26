<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Certificate Management - 004
 *
 * certificate_issued: the legal record of an issued certificate. The final
 * data snapshot and template version are copied here so the document can be
 * reproduced byte-for-byte in content even if the student/staff record or
 * the template changes later.
 *
 * Database-level safeguards:
 *  - uk_cert_issued_number: a certificate number can never repeat in a branch.
 *  - uk_cert_issued_request: a request can be issued only once.
 *  - uk_cert_issued_single: for types flagged single-instance (e.g. TC) only
 *    one non-revoked certificate may exist per student - single_scope is
 *    NULL for revoked rows and multi-instance types, so they never collide.
 */
return [
    'version'        => '004',
    'name'           => 'create_certificate_issued',
    'description'    => 'Issued certificates with numbers, final data snapshots and secure PDF references.',
    'transactional'  => false,
    'creates_tables' => ['certificate_issued'],
    'up'             => [
        "CREATE TABLE IF NOT EXISTS `certificate_issued` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `fk_branchID` INT NOT NULL,
            `request_id` BIGINT UNSIGNED NOT NULL,
            `certificate_type_id` INT UNSIGNED NOT NULL,
            `certificate_no` VARCHAR(80) NOT NULL,
            `entity_type` ENUM('student','staff') NOT NULL,
            `entity_id` INT NOT NULL,
            `entity_name` VARCHAR(200) NULL DEFAULT NULL,
            `academic_session_id` INT NOT NULL DEFAULT 0,
            `template_id` INT UNSIGNED NOT NULL,
            `template_version_id` INT UNSIGNED NOT NULL,
            `data_snapshot` JSON NOT NULL COMMENT 'Final data rendered on the certificate',
            `snapshot_hash` CHAR(64) NOT NULL COMMENT 'SHA-256 of snapshot + template version checksum',
            `pdf_path` VARCHAR(255) NULL DEFAULT NULL COMMENT 'Relative to the secure certificate storage root',
            `pdf_sha256` CHAR(64) NULL DEFAULT NULL,
            `issue_date` DATE NOT NULL,
            `status` ENUM('issued','revoked') NOT NULL DEFAULT 'issued',
            `is_single_instance` TINYINT(1) NOT NULL DEFAULT 0,
            `single_scope` VARCHAR(80) GENERATED ALWAYS AS (IF(`status` = 'issued' AND `is_single_instance` = 1, CONCAT(`fk_branchID`, ':', `certificate_type_id`, ':', `entity_type`, ':', `entity_id`), NULL)) STORED,
            `issued_by` INT NULL DEFAULT NULL,
            `issued_by_type` VARCHAR(10) NULL DEFAULT NULL,
            `download_count` INT UNSIGNED NOT NULL DEFAULT 0,
            `print_count` INT UNSIGNED NOT NULL DEFAULT 0,
            `last_printed_at` DATETIME NULL DEFAULT NULL,
            `revoked_at` DATETIME NULL DEFAULT NULL,
            `revoked_by` INT NULL DEFAULT NULL,
            `revoked_by_type` VARCHAR(10) NULL DEFAULT NULL,
            `revoke_reason` VARCHAR(500) NULL DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_cert_issued_number` (`fk_branchID`, `certificate_no`),
            UNIQUE KEY `uk_cert_issued_request` (`request_id`),
            UNIQUE KEY `uk_cert_issued_single` (`single_scope`),
            KEY `idx_cert_issued_branch_status` (`fk_branchID`, `status`, `issue_date`),
            KEY `idx_cert_issued_branch_type` (`fk_branchID`, `certificate_type_id`, `issue_date`),
            KEY `idx_cert_issued_entity` (`fk_branchID`, `entity_type`, `entity_id`),
            CONSTRAINT `fk_cert_issued_request` FOREIGN KEY (`request_id`) REFERENCES `certificate_requests` (`id`),
            CONSTRAINT `fk_cert_issued_type` FOREIGN KEY (`certificate_type_id`) REFERENCES `certificate_types` (`id`),
            CONSTRAINT `fk_cert_issued_tplver` FOREIGN KEY (`template_version_id`) REFERENCES `certificate_template_versions` (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    'verify'         => [
        'tables'  => ['certificate_issued'],
        'indexes' => ['certificate_issued' => ['uk_cert_issued_number', 'uk_cert_issued_request', 'uk_cert_issued_single', 'idx_cert_issued_entity']],
    ],
    'down'           => ['DROP TABLE IF EXISTS `certificate_issued`'],
];
