<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Certificate Management - 007
 *
 * certificate_verification_tokens: only the SHA-256 hash of the random part
 * of a verification token is stored. The plain token exists only inside the
 * QR code / verification URL printed on the certificate, so a database leak
 * does not reveal working verification links.
 */
return [
    'version'        => '007',
    'name'           => 'create_certificate_verification_tokens',
    'description'    => 'Hashed QR verification tokens with expiry and revocation details.',
    'transactional'  => false,
    'creates_tables' => ['certificate_verification_tokens'],
    'up'             => [
        "CREATE TABLE IF NOT EXISTS `certificate_verification_tokens` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `fk_branchID` INT NOT NULL,
            `issued_id` BIGINT UNSIGNED NOT NULL,
            `token_hash` CHAR(64) NOT NULL,
            `status` ENUM('active','revoked') NOT NULL DEFAULT 'active',
            `expires_at` DATETIME NULL DEFAULT NULL COMMENT 'NULL = never expires',
            `verify_count` INT UNSIGNED NOT NULL DEFAULT 0,
            `last_verified_at` DATETIME NULL DEFAULT NULL,
            `revoked_at` DATETIME NULL DEFAULT NULL,
            `revoke_reason` VARCHAR(500) NULL DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_cert_vtoken_hash` (`token_hash`),
            KEY `idx_cert_vtoken_issued` (`issued_id`),
            CONSTRAINT `fk_cert_vtoken_issued` FOREIGN KEY (`issued_id`) REFERENCES `certificate_issued` (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    'verify'         => [
        'tables'  => ['certificate_verification_tokens'],
        'indexes' => ['certificate_verification_tokens' => ['uk_cert_vtoken_hash', 'idx_cert_vtoken_issued']],
    ],
    'down'           => ['DROP TABLE IF EXISTS `certificate_verification_tokens`'],
];
