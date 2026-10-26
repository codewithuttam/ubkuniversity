<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Certificate Management - controlled rollback policy.
 *
 * Read by CertificateMigrationRunner::rollback(). The actual DROP/DELETE
 * statements are the 'down' entries of each numbered migration and are run
 * in reverse version order (011 -> 001), which respects the foreign keys
 * between certificate tables. Existing ERP tables are never touched.
 *
 * Guard rails:
 *  - Every certificate table about to be dropped is counted first. If ANY of
 *    them holds rows, nothing is changed unless the operator passes the
 *    allow-data-loss flag (see README "Controlled rollback").
 *  - The tenant schema name must be typed as a confirmation argument and
 *    must match the schema resolved from the branch id.
 *  - Issued certificate PDFs in secure storage are NOT deleted by a
 *    rollback; they are listed in the log so the administrator can archive
 *    them deliberately.
 *
 * Cannot be undone automatically: dropped issued certificates, numbering
 * sequences and audit logs are only recoverable from the database backup
 * taken before the rollback.
 */
return [
    'data_loss_flag'   => 'allow-data-loss',
    'protected_tables' => [
        'certificate_issued',
        'certificate_requests',
        'certificate_approvals',
        'certificate_verification_tokens',
        'certificate_number_sequences',
        'certificate_audit_logs',
        'certificate_templates',
        'certificate_template_versions',
        'certificate_settings',
        'certificate_assets',
    ],
    // Rows that are package seed data, not school data: they do not block a
    // rollback (a freshly migrated, unused tenant rolls back without the flag).
    'seed_row_conditions' => [
        'certificate_types' => '`fk_branchID` = 0 AND `is_system` = 1',
    ],
    // Seed rows are removed implicitly when 001 drops certificate_types, so
    // 010's DELETE is skipped whenever the rollback goes below 001.
    'superseded_downs' => [
        '010' => '001',
    ],
];
