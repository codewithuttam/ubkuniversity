<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Certificate Management - 003
 *
 * certificate_requests: one row per certificate to be produced for one
 * student/staff member. Bulk generation creates one row per entity sharing a
 * batch_ref. data_snapshot holds the fully resolved placeholder data taken at
 * generation time - approvers review and the issued PDF is rendered from the
 * same snapshot, never from live ERP rows.
 */
return [
    'version'        => '003',
    'name'           => 'create_certificate_requests',
    'description'    => 'Individual and bulk certificate requests with their data snapshots.',
    'transactional'  => false,
    'creates_tables' => ['certificate_requests'],
    'up'             => [
        "CREATE TABLE IF NOT EXISTS `certificate_requests` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `fk_branchID` INT NOT NULL,
            `certificate_type_id` INT UNSIGNED NOT NULL,
            `template_id` INT UNSIGNED NOT NULL,
            `template_version_id` INT UNSIGNED NOT NULL,
            `entity_type` ENUM('student','staff') NOT NULL,
            `entity_id` INT NOT NULL,
            `entity_name` VARCHAR(200) NULL DEFAULT NULL COMMENT 'Denormalised for list screens/search',
            `academic_session_id` INT NOT NULL DEFAULT 0,
            `batch_ref` CHAR(32) NULL DEFAULT NULL COMMENT 'Shared by requests created by one bulk-generate call',
            `request_data` JSON NOT NULL COMMENT 'Values entered for the type field definitions',
            `data_snapshot` JSON NOT NULL COMMENT 'Resolved placeholder data used for preview and issue',
            `status` ENUM('draft','pending_approval','returned','approved','rejected','issued','cancelled','revoked') NOT NULL DEFAULT 'draft',
            `approval_cycle` SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Incremented on every submit',
            `current_level` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Next approval level awaiting a decision',
            `required_levels` TINYINT UNSIGNED NOT NULL DEFAULT 0,
            `remarks` VARCHAR(500) NULL DEFAULT NULL,
            `requested_by` INT NULL DEFAULT NULL,
            `requested_by_type` VARCHAR(10) NULL DEFAULT NULL,
            `submitted_at` DATETIME NULL DEFAULT NULL,
            `decided_at` DATETIME NULL DEFAULT NULL,
            `issued_at` DATETIME NULL DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_cert_req_branch_status` (`fk_branchID`, `status`, `created_at`),
            KEY `idx_cert_req_branch_type` (`fk_branchID`, `certificate_type_id`, `status`),
            KEY `idx_cert_req_entity` (`fk_branchID`, `entity_type`, `entity_id`),
            KEY `idx_cert_req_batch` (`fk_branchID`, `batch_ref`),
            CONSTRAINT `fk_cert_req_type` FOREIGN KEY (`certificate_type_id`) REFERENCES `certificate_types` (`id`),
            CONSTRAINT `fk_cert_req_template` FOREIGN KEY (`template_id`) REFERENCES `certificate_templates` (`id`),
            CONSTRAINT `fk_cert_req_tplver` FOREIGN KEY (`template_version_id`) REFERENCES `certificate_template_versions` (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    'verify'         => [
        'tables'  => ['certificate_requests'],
        'indexes' => ['certificate_requests' => ['idx_cert_req_branch_status', 'idx_cert_req_entity', 'idx_cert_req_batch']],
    ],
    'down'           => ['DROP TABLE IF EXISTS `certificate_requests`'],
];
