<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Certificate Management - 011
 *
 * certificate_assets: images uploaded for templates (logos, signatures,
 * seals, backgrounds). Files are stored in the secure certificate storage
 * (not web-accessible); templates reference them only by asset id, never by
 * a path, so a template can never point the PDF renderer at an arbitrary file.
 */
return [
    'version'        => '011',
    'name'           => 'create_certificate_assets',
    'description'    => 'Validated template images (logo, signature, seal, background).',
    'transactional'  => false,
    'creates_tables' => ['certificate_assets'],
    'up'             => [
        "CREATE TABLE IF NOT EXISTS `certificate_assets` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `fk_branchID` INT NOT NULL,
            `kind` ENUM('logo','signature','seal','background','image') NOT NULL DEFAULT 'image',
            `label` VARCHAR(150) NULL DEFAULT NULL,
            `original_name` VARCHAR(255) NULL DEFAULT NULL,
            `stored_path` VARCHAR(255) NOT NULL COMMENT 'Relative to the secure certificate storage root',
            `mime_type` VARCHAR(50) NOT NULL,
            `size_bytes` INT UNSIGNED NOT NULL,
            `width_px` INT UNSIGNED NOT NULL,
            `height_px` INT UNSIGNED NOT NULL,
            `sha256` CHAR(64) NOT NULL,
            `status` ENUM('active','deleted') NOT NULL DEFAULT 'active',
            `created_by` INT NULL DEFAULT NULL,
            `created_by_type` VARCHAR(10) NULL DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_cert_asset_branch_kind` (`fk_branchID`, `kind`, `status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    'verify'         => [
        'tables'  => ['certificate_assets'],
        'indexes' => ['certificate_assets' => ['idx_cert_asset_branch_kind']],
    ],
    'down'           => ['DROP TABLE IF EXISTS `certificate_assets`'],
];
