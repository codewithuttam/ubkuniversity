<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Data access for the Certificate Management tables (created by the
 * independent package in database/migrations/certificates/). Never touches
 * an existing ERP table - ERP data is read by CertificateDataProvider.
 *
 * Every read/write is scoped by fk_branchID. Queries run with db_debug off
 * so constraint violations come back as results (duplicate key => conflict)
 * instead of CI's HTML error page.
 */
class CertificateModel extends CI_Model
{
    public const DUPLICATE_KEY = 1062;

    private const REQUEST_SORTS = ['created_at', 'updated_at', 'submitted_at', 'entity_name', 'status', 'id'];
    private const ISSUED_SORTS = ['issue_date', 'certificate_no', 'entity_name', 'created_at', 'id'];

    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    // ------------------------------------------------------------------
    // Installation
    // ------------------------------------------------------------------

    /**
     * @return list<string> applied migration versions ([] when the package was never run)
     */
    public function appliedMigrationVersions(): array
    {
        $exists = $this->run('SHOW TABLES LIKE ?', ['certificate_migrations']);
        if ($exists->num_rows() === 0) {
            return [];
        }

        return array_column($this->run("SELECT `version` FROM `certificate_migrations` WHERE `status` = 'applied' ORDER BY `version`")->result_array(), 'version');
    }

    // ------------------------------------------------------------------
    // Types
    // ------------------------------------------------------------------

    /**
     * @return list<array<string,mixed>>
     */
    public function listTypes(int $branchID, array $filters = []): array
    {
        $sql = 'SELECT * FROM `certificate_types` WHERE `fk_branchID` IN (0, ?)';
        $binds = [$branchID];
        foreach (['category', 'entity_type', 'status'] as $column) {
            if (!empty($filters[$column])) {
                $sql .= ' AND `' . $column . '` = ?';
                $binds[] = $filters[$column];
            }
        }

        return $this->run($sql . ' ORDER BY `sort_order`, `id`', $binds)->result_array();
    }

    public function getType(int $branchID, int $id): ?array
    {
        return $this->run('SELECT * FROM `certificate_types` WHERE `id` = ? AND `fk_branchID` IN (0, ?)', [$id, $branchID])->row_array() ?: null;
    }

    public function typeCodeExists(int $branchID, string $code, ?int $excludeId = null): bool
    {
        $sql = 'SELECT `id` FROM `certificate_types` WHERE `code` = ? AND `fk_branchID` IN (0, ?)';
        $binds = [$code, $branchID];
        if ($excludeId !== null) {
            $sql .= ' AND `id` <> ?';
            $binds[] = $excludeId;
        }

        return $this->run($sql . ' LIMIT 1', $binds)->num_rows() > 0;
    }

    /**
     * @return int|false new id, false on duplicate code
     */
    public function insertType(array $row)
    {
        return $this->insert('certificate_types', $row);
    }

    public function updateType(int $branchID, int $id, array $row): void
    {
        $this->update('certificate_types', $row, ['id' => $id, 'fk_branchID' => $branchID]);
    }

    // ------------------------------------------------------------------
    // Templates and versions
    // ------------------------------------------------------------------

    /**
     * @return array{rows:list<array<string,mixed>>,total:int}
     */
    public function listTemplates(int $branchID, array $filters, int $offset, int $limit): array
    {
        $where = ' WHERE t.`fk_branchID` = ?';
        $binds = [$branchID];
        if (!empty($filters['certificate_type_id'])) {
            $where .= ' AND t.`certificate_type_id` = ?';
            $binds[] = (int) $filters['certificate_type_id'];
        }
        if (!empty($filters['status'])) {
            $where .= ' AND t.`status` = ?';
            $binds[] = $filters['status'];
        }
        if (isset($filters['search']) && $filters['search'] !== '') {
            $where .= ' AND t.`name` LIKE ?';
            $binds[] = '%' . $this->db->escape_like_str($filters['search']) . '%';
        }

        $total = (int) $this->run('SELECT COUNT(*) AS c FROM `certificate_templates` t' . $where, $binds)->row_array()['c'];
        $rows = $this->run(
            'SELECT t.`id`, t.`certificate_type_id`, ct.`code` AS certificate_type_code, ct.`name` AS certificate_type_name, t.`name`, t.`description`,
                    t.`page_size`, t.`orientation`, t.`status`, t.`has_unpublished_changes`, t.`current_version_no`, t.`is_default`,
                    t.`created_at`, t.`updated_at`
             FROM `certificate_templates` t JOIN `certificate_types` ct ON ct.`id` = t.`certificate_type_id`' . $where
            . ' ORDER BY t.`updated_at` DESC, t.`id` DESC LIMIT ? OFFSET ?',
            array_merge($binds, [$limit, $offset])
        )->result_array();

        return ['rows' => $rows, 'total' => $total];
    }

    public function getTemplate(int $branchID, int $id, bool $forUpdate = false): ?array
    {
        return $this->run(
            'SELECT t.*, ct.`code` AS certificate_type_code, ct.`name` AS certificate_type_name
             FROM `certificate_templates` t JOIN `certificate_types` ct ON ct.`id` = t.`certificate_type_id`
             WHERE t.`id` = ? AND t.`fk_branchID` = ?' . ($forUpdate ? ' FOR UPDATE' : ''),
            [$id, $branchID]
        )->row_array() ?: null;
    }

    public function templateNameExists(int $branchID, int $typeId, string $name, ?int $excludeId = null): bool
    {
        $sql = 'SELECT `id` FROM `certificate_templates` WHERE `fk_branchID` = ? AND `certificate_type_id` = ? AND `name` = ?';
        $binds = [$branchID, $typeId, $name];
        if ($excludeId !== null) {
            $sql .= ' AND `id` <> ?';
            $binds[] = $excludeId;
        }

        return $this->run($sql . ' LIMIT 1', $binds)->num_rows() > 0;
    }

    /**
     * @return int|false
     */
    public function insertTemplate(array $row)
    {
        return $this->insert('certificate_templates', $row);
    }

    public function updateTemplate(int $branchID, int $id, array $row): void
    {
        $this->update('certificate_templates', $row, ['id' => $id, 'fk_branchID' => $branchID]);
    }

    public function clearDefaultTemplate(int $branchID, int $typeId): void
    {
        $this->run('UPDATE `certificate_templates` SET `is_default` = 0 WHERE `fk_branchID` = ? AND `certificate_type_id` = ? AND `is_default` = 1', [$branchID, $typeId]);
    }

    public function defaultPublishedTemplate(int $branchID, int $typeId): ?array
    {
        return $this->run(
            "SELECT * FROM `certificate_templates` WHERE `fk_branchID` = ? AND `certificate_type_id` = ? AND `status` = 'published'
             ORDER BY `is_default` DESC, `updated_at` DESC LIMIT 1",
            [$branchID, $typeId]
        )->row_array() ?: null;
    }

    /**
     * @return int|false
     */
    public function insertTemplateVersion(array $row)
    {
        return $this->insert('certificate_template_versions', $row);
    }

    public function getTemplateVersion(int $branchID, int $versionId): ?array
    {
        return $this->run('SELECT * FROM `certificate_template_versions` WHERE `id` = ? AND `fk_branchID` = ?', [$versionId, $branchID])->row_array() ?: null;
    }

    public function latestTemplateVersion(int $branchID, int $templateId): ?array
    {
        return $this->run(
            'SELECT * FROM `certificate_template_versions` WHERE `template_id` = ? AND `fk_branchID` = ? ORDER BY `version_no` DESC LIMIT 1',
            [$templateId, $branchID]
        )->row_array() ?: null;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function listTemplateVersions(int $branchID, int $templateId): array
    {
        return $this->run(
            'SELECT `id`, `template_id`, `version_no`, `page_size`, `orientation`, `checksum`, `change_note`, `published_by`, `published_by_type`, `published_at`,
                    (SELECT COUNT(*) FROM `certificate_issued` i WHERE i.`template_version_id` = v.`id`) AS issued_count
             FROM `certificate_template_versions` v WHERE `template_id` = ? AND `fk_branchID` = ? ORDER BY `version_no` DESC',
            [$templateId, $branchID]
        )->result_array();
    }

    // ------------------------------------------------------------------
    // Requests and approvals
    // ------------------------------------------------------------------

    /**
     * @return int|false
     */
    public function insertRequest(array $row)
    {
        return $this->insert('certificate_requests', $row);
    }

    /**
     * Conditional update: only applies while the request is still in
     * $expectedStatus, so two people acting on the same request at once
     * cannot both succeed.
     */
    public function updateRequestIfStatus(int $branchID, int $id, string $expectedStatus, array $row): bool
    {
        $this->update('certificate_requests', $row, ['id' => $id, 'fk_branchID' => $branchID, 'status' => $expectedStatus]);

        return $this->db->affected_rows() === 1;
    }

    public function getRequest(int $branchID, int $id, bool $forUpdate = false): ?array
    {
        return $this->run(
            'SELECT r.*, ct.`code` AS certificate_type_code, ct.`name` AS certificate_type_name, t.`name` AS template_name, v.`version_no` AS template_version_no
             FROM `certificate_requests` r
             JOIN `certificate_types` ct ON ct.`id` = r.`certificate_type_id`
             JOIN `certificate_templates` t ON t.`id` = r.`template_id`
             JOIN `certificate_template_versions` v ON v.`id` = r.`template_version_id`
             WHERE r.`id` = ? AND r.`fk_branchID` = ?' . ($forUpdate ? ' FOR UPDATE' : ''),
            [$id, $branchID]
        )->row_array() ?: null;
    }

    /**
     * @return array{rows:list<array<string,mixed>>,total:int}
     */
    public function listRequests(int $branchID, array $filters, int $offset, int $limit, string $sort, string $order): array
    {
        [$where, $binds] = $this->requestFilters($branchID, $filters);
        $sort = in_array($sort, self::REQUEST_SORTS, true) ? $sort : 'created_at';
        $order = strtoupper($order) === 'ASC' ? 'ASC' : 'DESC';

        $total = (int) $this->run('SELECT COUNT(*) AS c FROM `certificate_requests` r' . $where, $binds)->row_array()['c'];
        $rows = $this->run(
            'SELECT r.`id`, r.`certificate_type_id`, ct.`code` AS certificate_type_code, ct.`name` AS certificate_type_name,
                    r.`template_id`, r.`template_version_id`, r.`entity_type`, r.`entity_id`, r.`entity_name`, r.`academic_session_id`,
                    r.`batch_ref`, r.`status`, r.`approval_cycle`, r.`current_level`, r.`required_levels`, r.`remarks`,
                    r.`requested_by`, r.`requested_by_type`, r.`submitted_at`, r.`decided_at`, r.`issued_at`, r.`created_at`, r.`updated_at`,
                    i.`id` AS issued_id, i.`certificate_no`
             FROM `certificate_requests` r
             JOIN `certificate_types` ct ON ct.`id` = r.`certificate_type_id`
             LEFT JOIN `certificate_issued` i ON i.`request_id` = r.`id`' . $where
            . ' ORDER BY r.`' . $sort . '` ' . $order . ', r.`id` ' . $order . ' LIMIT ? OFFSET ?',
            array_merge($binds, [$limit, $offset])
        )->result_array();

        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * @return array{0:string,1:list<mixed>}
     */
    private function requestFilters(int $branchID, array $filters): array
    {
        $where = ' WHERE r.`fk_branchID` = ?';
        $binds = [$branchID];
        $map = [
            'status'              => 'r.`status` = ?',
            'certificate_type_id' => 'r.`certificate_type_id` = ?',
            'entity_type'         => 'r.`entity_type` = ?',
            'entity_id'           => 'r.`entity_id` = ?',
            'batch_ref'           => 'r.`batch_ref` = ?',
            'current_level'       => 'r.`current_level` = ?',
            'academic_session_id' => 'r.`academic_session_id` = ?',
            'from_date'           => 'r.`created_at` >= ?',
            'to_date'             => 'r.`created_at` < DATE_ADD(?, INTERVAL 1 DAY)',
        ];
        foreach ($map as $key => $clause) {
            if (isset($filters[$key]) && $filters[$key] !== '' && $filters[$key] !== null) {
                if (is_array($filters[$key])) {
                    $where .= ' AND ' . str_replace('= ?', 'IN ?', $clause);
                } else {
                    $where .= ' AND ' . $clause;
                }
                $binds[] = $filters[$key];
            }
        }
        if (isset($filters['search']) && $filters['search'] !== '') {
            $where .= ' AND r.`entity_name` LIKE ?';
            $binds[] = '%' . $this->db->escape_like_str($filters['search']) . '%';
        }

        return [$where, $binds];
    }

    /**
     * Requests for one entity + type that still lead to a certificate.
     */
    public function openRequestExists(int $branchID, int $typeId, string $entityType, int $entityId, ?int $excludeId = null): bool
    {
        $sql = "SELECT `id` FROM `certificate_requests` WHERE `fk_branchID` = ? AND `certificate_type_id` = ? AND `entity_type` = ? AND `entity_id` = ?
                AND `status` IN ('draft','pending_approval','returned','approved','issued')";
        $binds = [$branchID, $typeId, $entityType, $entityId];
        if ($excludeId !== null) {
            $sql .= ' AND `id` <> ?';
            $binds[] = $excludeId;
        }

        return $this->run($sql . ' LIMIT 1', $binds)->num_rows() > 0;
    }

    /**
     * @return int|false false when that level was already decided in this cycle
     */
    public function insertApproval(array $row)
    {
        return $this->insert('certificate_approvals', $row);
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function listApprovals(int $branchID, int $requestId): array
    {
        return $this->run(
            'SELECT `id`, `cycle_no`, `level_no`, `level_name`, `action`, `actor_id`, `actor_type`, `actor_role_id`, `remarks`, `created_at`
             FROM `certificate_approvals` WHERE `request_id` = ? AND `fk_branchID` = ? ORDER BY `id`',
            [$requestId, $branchID]
        )->result_array();
    }

    // ------------------------------------------------------------------
    // Issued certificates, numbering and verification tokens
    // ------------------------------------------------------------------

    /**
     * Allocates the next number of a sequence. Must run inside the issue
     * transaction: the upsert row-locks the counter until commit.
     */
    public function nextSequence(int $branchID, string $scopeKey, int $sessionId): int
    {
        // Make sure the counter row exists (no-op when it does) ...
        $this->run(
            'INSERT INTO `certificate_number_sequences` (`fk_branchID`, `scope_key`, `academic_session_id`, `last_number`) VALUES (?, ?, ?, 0)
             ON DUPLICATE KEY UPDATE `id` = `id`',
            [$branchID, $scopeKey, $sessionId]
        );
        // ... then increment it under a row lock held until the transaction ends.
        $this->run(
            'UPDATE `certificate_number_sequences` SET `last_number` = LAST_INSERT_ID(`last_number` + 1)
             WHERE `fk_branchID` = ? AND `scope_key` = ? AND `academic_session_id` = ?',
            [$branchID, $scopeKey, $sessionId]
        );

        return (int) $this->run('SELECT LAST_INSERT_ID() AS n')->row_array()['n'];
    }

    /**
     * @return int|false false when the number / request / single-instance key already exists
     */
    public function insertIssued(array $row)
    {
        return $this->insert('certificate_issued', $row);
    }

    public function lastInsertError(): array
    {
        return $this->db->error();
    }

    public function getIssued(int $branchID, int $id, bool $forUpdate = false): ?array
    {
        return $this->run(
            'SELECT i.*, ct.`code` AS certificate_type_code, ct.`name` AS certificate_type_name, v.`version_no` AS template_version_no,
                    v.`config` AS template_config, v.`checksum` AS template_checksum, v.`page_size`, v.`orientation`
             FROM `certificate_issued` i
             JOIN `certificate_types` ct ON ct.`id` = i.`certificate_type_id`
             JOIN `certificate_template_versions` v ON v.`id` = i.`template_version_id`
             WHERE i.`id` = ? AND i.`fk_branchID` = ?' . ($forUpdate ? ' FOR UPDATE' : ''),
            [$id, $branchID]
        )->row_array() ?: null;
    }

    public function issuedForRequest(int $branchID, int $requestId): ?array
    {
        return $this->run('SELECT `id`, `certificate_no`, `issue_date`, `status` FROM `certificate_issued` WHERE `request_id` = ? AND `fk_branchID` = ?', [$requestId, $branchID])->row_array() ?: null;
    }

    public function getIssuedByIdOnly(int $id): ?array
    {
        return $this->run(
            'SELECT i.`id`, i.`fk_branchID`, i.`certificate_no`, i.`entity_type`, i.`entity_name`, i.`issue_date`, i.`status`, i.`revoked_at`,
                    ct.`name` AS certificate_type_name, ct.`code` AS certificate_type_code
             FROM `certificate_issued` i JOIN `certificate_types` ct ON ct.`id` = i.`certificate_type_id` WHERE i.`id` = ?',
            [$id]
        )->row_array() ?: null;
    }

    /**
     * @return array{rows:list<array<string,mixed>>,total:int}
     */
    public function listIssued(int $branchID, array $filters, int $offset, int $limit, string $sort, string $order): array
    {
        $where = ' WHERE i.`fk_branchID` = ?';
        $binds = [$branchID];
        $map = [
            'status'              => 'i.`status` = ?',
            'certificate_type_id' => 'i.`certificate_type_id` = ?',
            'entity_type'         => 'i.`entity_type` = ?',
            'entity_id'           => 'i.`entity_id` = ?',
            'academic_session_id' => 'i.`academic_session_id` = ?',
            'from_date'           => 'i.`issue_date` >= ?',
            'to_date'             => 'i.`issue_date` <= ?',
        ];
        foreach ($map as $key => $clause) {
            if (isset($filters[$key]) && $filters[$key] !== '' && $filters[$key] !== null) {
                $where .= ' AND ' . $clause;
                $binds[] = $filters[$key];
            }
        }
        if (!empty($filters['batch_ref'])) {
            $where .= ' AND i.`request_id` IN (SELECT `id` FROM `certificate_requests` WHERE `fk_branchID` = ? AND `batch_ref` = ?)';
            $binds[] = $branchID;
            $binds[] = $filters['batch_ref'];
        }
        if (isset($filters['search']) && $filters['search'] !== '') {
            $where .= ' AND (i.`entity_name` LIKE ? OR i.`certificate_no` LIKE ?)';
            $like = '%' . $this->db->escape_like_str($filters['search']) . '%';
            $binds[] = $like;
            $binds[] = $like;
        }
        $sort = in_array($sort, self::ISSUED_SORTS, true) ? $sort : 'issue_date';
        $order = strtoupper($order) === 'ASC' ? 'ASC' : 'DESC';

        $total = (int) $this->run('SELECT COUNT(*) AS c FROM `certificate_issued` i' . $where, $binds)->row_array()['c'];
        $rows = $this->run(
            'SELECT i.`id`, i.`request_id`, i.`certificate_type_id`, ct.`code` AS certificate_type_code, ct.`name` AS certificate_type_name,
                    i.`certificate_no`, i.`entity_type`, i.`entity_id`, i.`entity_name`, i.`academic_session_id`, i.`template_id`, i.`template_version_id`,
                    i.`issue_date`, i.`status`, i.`download_count`, i.`print_count`, i.`last_printed_at`, i.`issued_by`, i.`issued_by_type`,
                    i.`revoked_at`, i.`revoke_reason`, i.`created_at`
             FROM `certificate_issued` i JOIN `certificate_types` ct ON ct.`id` = i.`certificate_type_id`' . $where
            . ' ORDER BY i.`' . $sort . '` ' . $order . ', i.`id` ' . $order . ' LIMIT ? OFFSET ?',
            array_merge($binds, [$limit, $offset])
        )->result_array();

        return ['rows' => $rows, 'total' => $total];
    }

    public function updateIssued(int $branchID, int $id, array $row): void
    {
        $this->update('certificate_issued', $row, ['id' => $id, 'fk_branchID' => $branchID]);
    }

    public function incrementIssuedCounter(int $branchID, int $id, string $column): void
    {
        $column = $column === 'print_count' ? 'print_count' : 'download_count';
        $extra = $column === 'print_count' ? ', `last_printed_at` = NOW()' : '';
        $this->run('UPDATE `certificate_issued` SET `' . $column . '` = `' . $column . '` + 1' . $extra . ' WHERE `id` = ? AND `fk_branchID` = ?', [$id, $branchID]);
    }

    /**
     * @return int|false
     */
    public function insertToken(array $row)
    {
        return $this->insert('certificate_verification_tokens', $row);
    }

    public function findToken(string $tokenHash): ?array
    {
        return $this->run('SELECT * FROM `certificate_verification_tokens` WHERE `token_hash` = ?', [$tokenHash])->row_array() ?: null;
    }

    public function touchToken(int $id): void
    {
        $this->run('UPDATE `certificate_verification_tokens` SET `verify_count` = `verify_count` + 1, `last_verified_at` = NOW() WHERE `id` = ?', [$id]);
    }

    public function revokeTokens(int $branchID, int $issuedId, string $reason): void
    {
        $this->run(
            "UPDATE `certificate_verification_tokens` SET `status` = 'revoked', `revoked_at` = NOW(), `revoke_reason` = ? WHERE `issued_id` = ? AND `fk_branchID` = ? AND `status` = 'active'",
            [$reason, $issuedId, $branchID]
        );
    }

    // ------------------------------------------------------------------
    // Audit, settings, assets
    // ------------------------------------------------------------------

    public function audit(array $row): void
    {
        $this->insert('certificate_audit_logs', $row);
    }

    /**
     * @return array{rows:list<array<string,mixed>>,total:int}
     */
    public function listAudit(int $branchID, array $filters, int $offset, int $limit): array
    {
        $where = ' WHERE `fk_branchID` = ?';
        $binds = [$branchID];
        foreach (['object_type' => '`object_type` = ?', 'object_id' => '`object_id` = ?', 'request_id' => '`request_id` = ?', 'action' => '`action` = ?',
            'actor_id' => '`actor_id` = ?', 'from_date' => '`created_at` >= ?', 'to_date' => '`created_at` < DATE_ADD(?, INTERVAL 1 DAY)'] as $key => $clause) {
            if (isset($filters[$key]) && $filters[$key] !== '' && $filters[$key] !== null) {
                $where .= ' AND ' . $clause;
                $binds[] = $filters[$key];
            }
        }
        $total = (int) $this->run('SELECT COUNT(*) AS c FROM `certificate_audit_logs`' . $where, $binds)->row_array()['c'];
        $rows = $this->run(
            'SELECT `id`, `object_type`, `object_id`, `request_id`, `action`, `actor_id`, `actor_type`, `ip_address`, `details`, `created_at`
             FROM `certificate_audit_logs`' . $where . ' ORDER BY `id` DESC LIMIT ? OFFSET ?',
            array_merge($binds, [$limit, $offset])
        )->result_array();

        return ['rows' => $rows, 'total' => $total];
    }

    public function getSettings(int $branchID): ?array
    {
        return $this->run('SELECT * FROM `certificate_settings` WHERE `fk_branchID` = ?', [$branchID])->row_array() ?: null;
    }

    public function saveSettings(int $branchID, string $json, int $userId, string $userType): void
    {
        $this->run(
            'INSERT INTO `certificate_settings` (`fk_branchID`, `settings`, `updated_by`, `updated_by_type`) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE `settings` = VALUES(`settings`), `updated_by` = VALUES(`updated_by`), `updated_by_type` = VALUES(`updated_by_type`)',
            [$branchID, $json, $userId, $userType]
        );
    }

    /**
     * @return int|false
     */
    public function insertAsset(array $row)
    {
        return $this->insert('certificate_assets', $row);
    }

    public function getAsset(int $branchID, int $id): ?array
    {
        return $this->run("SELECT * FROM `certificate_assets` WHERE `id` = ? AND `fk_branchID` = ? AND `status` = 'active'", [$id, $branchID])->row_array() ?: null;
    }

    /**
     * @param list<int> $ids
     * @return list<array<string,mixed>>
     */
    public function getAssets(int $branchID, array $ids, bool $includeDeleted = false): array
    {
        if ($ids === []) {
            return [];
        }
        // Deleted assets are still loaded for rendering: versions published before the
        // delete (and certificates issued from them) must keep printing them.
        $status = $includeDeleted ? '' : " AND `status` = 'active'";

        return $this->run('SELECT * FROM `certificate_assets` WHERE `fk_branchID` = ?' . $status . ' AND `id` IN ?', [$branchID, array_values($ids)])->result_array();
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function listAssets(int $branchID, ?string $kind): array
    {
        $sql = "SELECT `id`, `kind`, `label`, `original_name`, `mime_type`, `size_bytes`, `width_px`, `height_px`, `created_at` FROM `certificate_assets`
                WHERE `fk_branchID` = ? AND `status` = 'active'";
        $binds = [$branchID];
        if ($kind !== null && $kind !== '') {
            $sql .= ' AND `kind` = ?';
            $binds[] = $kind;
        }

        return $this->run($sql . ' ORDER BY `id` DESC LIMIT 500', $binds)->result_array();
    }

    public function softDeleteAsset(int $branchID, int $id): bool
    {
        $this->run("UPDATE `certificate_assets` SET `status` = 'deleted' WHERE `id` = ? AND `fk_branchID` = ? AND `status` = 'active'", [$id, $branchID]);

        return $this->db->affected_rows() === 1;
    }

    // ------------------------------------------------------------------
    // Reports
    // ------------------------------------------------------------------

    /**
     * @return array<string,mixed>
     */
    public function report(int $branchID, string $from, string $to, ?int $typeId): array
    {
        $typeClause = $typeId !== null ? ' AND `certificate_type_id` = ' . $typeId : '';

        $requests = $this->run(
            'SELECT `certificate_type_id`, `status`, COUNT(*) AS c FROM `certificate_requests`
             WHERE `fk_branchID` = ? AND `created_at` >= ? AND `created_at` < DATE_ADD(?, INTERVAL 1 DAY)' . $typeClause . '
             GROUP BY `certificate_type_id`, `status`',
            [$branchID, $from, $to]
        )->result_array();

        $issued = $this->run(
            'SELECT `certificate_type_id`, `status`, COUNT(*) AS c, SUM(`print_count`) AS reprints, SUM(`download_count`) AS downloads FROM `certificate_issued`
             WHERE `fk_branchID` = ? AND `issue_date` BETWEEN ? AND ?' . $typeClause . '
             GROUP BY `certificate_type_id`, `status`',
            [$branchID, $from, $to]
        )->result_array();

        $monthly = $this->run(
            "SELECT DATE_FORMAT(`issue_date`, '%Y-%m') AS month, COUNT(*) AS issued, SUM(`status` = 'revoked') AS revoked FROM `certificate_issued`
             WHERE `fk_branchID` = ? AND `issue_date` BETWEEN ? AND ?" . $typeClause . '
             GROUP BY month ORDER BY month',
            [$branchID, $from, $to]
        )->result_array();

        $pending = $this->run(
            "SELECT `current_level`, COUNT(*) AS c FROM `certificate_requests` WHERE `fk_branchID` = ? AND `status` = 'pending_approval'" . $typeClause . ' GROUP BY `current_level`',
            [$branchID]
        )->result_array();

        return ['requests' => $requests, 'issued' => $issued, 'monthly' => $monthly, 'pending_by_level' => $pending];
    }

    // ------------------------------------------------------------------
    // Transactions + low level helpers
    // ------------------------------------------------------------------

    public function begin(): void
    {
        $this->db->trans_begin();
    }

    public function commit(): void
    {
        $this->db->trans_commit();
    }

    public function rollback(): void
    {
        $this->db->trans_rollback();
    }

    /**
     * @return int|false insert id, or false on a duplicate key
     */
    private function insert(string $table, array $row)
    {
        $debug = $this->db->db_debug;
        $this->db->db_debug = false;
        $ok = $this->db->insert($table, $row);
        $this->db->db_debug = $debug;

        if ($ok) {
            return (int) $this->db->insert_id();
        }
        $error = $this->db->error();
        if ((int) ($error['code'] ?? 0) === self::DUPLICATE_KEY) {
            return false;
        }

        throw new RuntimeException(sprintf('Database error on %s insert: [%s] %s', $table, $error['code'] ?? '?', $error['message'] ?? ''));
    }

    private function update(string $table, array $row, array $where): void
    {
        $debug = $this->db->db_debug;
        $this->db->db_debug = false;
        $ok = $this->db->where($where)->update($table, $row);
        $this->db->db_debug = $debug;

        if (!$ok) {
            $error = $this->db->error();
            if ((int) ($error['code'] ?? 0) === self::DUPLICATE_KEY) {
                throw new CertificateException(409, 'This change conflicts with an existing record.', 'DUPLICATE');
            }
            throw new RuntimeException(sprintf('Database error on %s update: [%s] %s', $table, $error['code'] ?? '?', $error['message'] ?? ''));
        }
    }

    /**
     * @param list<mixed> $binds
     * @return CI_DB_result
     */
    private function run(string $sql, array $binds = [])
    {
        $debug = $this->db->db_debug;
        $this->db->db_debug = false;
        $result = $binds === [] ? $this->db->query($sql) : $this->db->query($sql, $binds);
        $this->db->db_debug = $debug;

        if ($result === false) {
            $error = $this->db->error();
            throw new RuntimeException(sprintf('Database error: [%s] %s', $error['code'] ?? '?', $error['message'] ?? ''));
        }

        return $result;
    }
}
