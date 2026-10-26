<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Certificate Management - 001
 *
 * certificate_types: one row per certificate kind (TC, BONAFIDE, ...).
 * fk_branchID = 0 marks the system types seeded by 010; a branch can add
 * its own custom types (fk_branchID = branch id, is_system = 0). Per-branch
 * overrides of a system type (enable/disable, approval, number prefix) live
 * in certificate_settings, so the seeded rows are never edited per school.
 *
 * Executed only by CertificateMigrationRunner (php index.php certificates migrate up ...).
 */
return [
    'version'        => '001',
    'name'           => 'create_certificate_types',
    'description'    => 'Configurable certificate types, field definitions and validation rules.',
    'transactional'  => false,
    'creates_tables' => ['certificate_types'],
    'up'             => [
        "CREATE TABLE IF NOT EXISTS `certificate_types` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `fk_branchID` INT NOT NULL DEFAULT 0 COMMENT '0 = system type available to every branch',
            `code` VARCHAR(50) NOT NULL,
            `name` VARCHAR(150) NOT NULL,
            `category` ENUM('student','fee','academic','staff') NOT NULL,
            `entity_type` ENUM('student','staff') NOT NULL,
            `description` VARCHAR(500) NULL DEFAULT NULL,
            `data_sources` JSON NOT NULL COMMENT 'Placeholder groups this type may use, e.g. [\"student\",\"fees\"]',
            `field_definitions` JSON NOT NULL COMMENT 'Extra input fields captured per request ({{fields.*}})',
            `validation_rules` JSON NOT NULL COMMENT 'e.g. {\"dues_check\":\"fees\",\"single_active_per_entity\":true}',
            `number_prefix` VARCHAR(20) NOT NULL,
            `requires_approval` TINYINT(1) NOT NULL DEFAULT 1,
            `is_system` TINYINT(1) NOT NULL DEFAULT 0,
            `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 100,
            `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
            `created_by` INT NULL DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_cert_type_branch_code` (`fk_branchID`, `code`),
            KEY `idx_cert_type_status` (`status`, `sort_order`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    'verify'         => [
        'tables'  => ['certificate_types'],
        'indexes' => ['certificate_types' => ['uk_cert_type_branch_code', 'idx_cert_type_status']],
    ],
    'down'           => ['DROP TABLE IF EXISTS `certificate_types`'],
];
