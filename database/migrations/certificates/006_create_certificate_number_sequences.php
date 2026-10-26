<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Certificate Management - 006
 *
 * certificate_number_sequences: one counter per branch + numbering scope
 * (certificate type code, or "ALL" for a shared series) + academic session
 * (0 when the series never resets). Numbers are allocated inside the issue
 * transaction with
 *   UPDATE ... SET last_number = LAST_INSERT_ID(last_number + 1)
 * (after an idempotent insert of the counter row), which row-locks the
 * counter until commit, so
 * simultaneous issues are serialised and can never receive the same number.
 */
return [
    'version'        => '006',
    'name'           => 'create_certificate_number_sequences',
    'description'    => 'Concurrency-safe certificate numbering sequences.',
    'transactional'  => false,
    'creates_tables' => ['certificate_number_sequences'],
    'up'             => [
        "CREATE TABLE IF NOT EXISTS `certificate_number_sequences` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `fk_branchID` INT NOT NULL,
            `scope_key` VARCHAR(50) NOT NULL COMMENT 'Certificate type code or ALL',
            `academic_session_id` INT NOT NULL DEFAULT 0 COMMENT '0 = never resets',
            `last_number` INT UNSIGNED NOT NULL DEFAULT 0,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_cert_seq_scope` (`fk_branchID`, `scope_key`, `academic_session_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    'verify'         => [
        'tables'  => ['certificate_number_sequences'],
        'indexes' => ['certificate_number_sequences' => ['uk_cert_seq_scope']],
    ],
    'down'           => ['DROP TABLE IF EXISTS `certificate_number_sequences`'],
];
