<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Certificate Management - 009
 *
 * certificate_settings: one JSON settings document per branch (numbering,
 * approval levels, permissions, PDF and verification options, per-type
 * overrides). Missing keys fall back to CertificateSettingsService defaults,
 * so a branch without a row works with the documented defaults.
 */
return [
    'version'        => '009',
    'name'           => 'create_certificate_settings',
    'description'    => 'Branch-specific certificate settings.',
    'transactional'  => false,
    'creates_tables' => ['certificate_settings'],
    'up'             => [
        "CREATE TABLE IF NOT EXISTS `certificate_settings` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `fk_branchID` INT NOT NULL,
            `settings` JSON NOT NULL,
            `updated_by` INT NULL DEFAULT NULL,
            `updated_by_type` VARCHAR(10) NULL DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_cert_settings_branch` (`fk_branchID`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    'verify'         => [
        'tables'  => ['certificate_settings'],
        'indexes' => ['certificate_settings' => ['uk_cert_settings_branch']],
    ],
    'down'           => ['DROP TABLE IF EXISTS `certificate_settings`'],
];
