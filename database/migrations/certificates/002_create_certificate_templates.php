<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Certificate Management - 002
 *
 * certificate_templates: the editable (draft) layout of a template.
 * certificate_template_versions: immutable copy of the config taken on every
 * publish. Requests and issued certificates point at a version row, so later
 * template edits never change an already generated/issued certificate.
 *
 * default_scope is a generated column that is non-NULL only for the default
 * template of a branch + type, so the unique key allows exactly one default
 * per branch and certificate type at the database level.
 */
return [
    'version'        => '002',
    'name'           => 'create_certificate_templates',
    'description'    => 'Certificate templates and immutable published template versions.',
    'transactional'  => false,
    'creates_tables' => ['certificate_templates', 'certificate_template_versions'],
    'up'             => [
        "CREATE TABLE IF NOT EXISTS `certificate_templates` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `fk_branchID` INT NOT NULL,
            `certificate_type_id` INT UNSIGNED NOT NULL,
            `name` VARCHAR(150) NOT NULL,
            `description` VARCHAR(500) NULL DEFAULT NULL,
            `config` JSON NOT NULL COMMENT 'Draft template configuration (validated by CertificateTemplateValidator)',
            `page_size` VARCHAR(10) NOT NULL DEFAULT 'A4',
            `orientation` ENUM('portrait','landscape') NOT NULL DEFAULT 'portrait',
            `status` ENUM('draft','published','archived') NOT NULL DEFAULT 'draft',
            `has_unpublished_changes` TINYINT(1) NOT NULL DEFAULT 1,
            `current_version_no` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 = never published',
            `is_default` TINYINT(1) NOT NULL DEFAULT 0,
            `default_scope` VARCHAR(40) GENERATED ALWAYS AS (IF(`is_default` = 1, CONCAT(`fk_branchID`, ':', `certificate_type_id`), NULL)) STORED,
            `created_by` INT NULL DEFAULT NULL,
            `created_by_type` VARCHAR(10) NULL DEFAULT NULL,
            `updated_by` INT NULL DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_cert_tpl_default_scope` (`default_scope`),
            UNIQUE KEY `uk_cert_tpl_branch_name` (`fk_branchID`, `certificate_type_id`, `name`),
            KEY `idx_cert_tpl_branch_type_status` (`fk_branchID`, `certificate_type_id`, `status`),
            CONSTRAINT `fk_cert_tpl_type` FOREIGN KEY (`certificate_type_id`) REFERENCES `certificate_types` (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `certificate_template_versions` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `template_id` INT UNSIGNED NOT NULL,
            `fk_branchID` INT NOT NULL,
            `version_no` INT UNSIGNED NOT NULL,
            `config` JSON NOT NULL,
            `page_size` VARCHAR(10) NOT NULL,
            `orientation` ENUM('portrait','landscape') NOT NULL,
            `checksum` CHAR(64) NOT NULL COMMENT 'SHA-256 of the canonical config JSON',
            `change_note` VARCHAR(255) NULL DEFAULT NULL,
            `published_by` INT NULL DEFAULT NULL,
            `published_by_type` VARCHAR(10) NULL DEFAULT NULL,
            `published_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_cert_tplver_template_version` (`template_id`, `version_no`),
            KEY `idx_cert_tplver_branch` (`fk_branchID`),
            CONSTRAINT `fk_cert_tplver_template` FOREIGN KEY (`template_id`) REFERENCES `certificate_templates` (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    'verify'         => [
        'tables'  => ['certificate_templates', 'certificate_template_versions'],
        'indexes' => [
            'certificate_templates'         => ['uk_cert_tpl_default_scope', 'uk_cert_tpl_branch_name', 'idx_cert_tpl_branch_type_status'],
            'certificate_template_versions' => ['uk_cert_tplver_template_version'],
        ],
    ],
    'down'           => [
        'DROP TABLE IF EXISTS `certificate_template_versions`',
        'DROP TABLE IF EXISTS `certificate_templates`',
    ],
];
