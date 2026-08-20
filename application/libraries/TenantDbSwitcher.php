<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * The one place that knows how to point $CI->db at a tenant's schema.
 * Extracted from Db_switcher (the post_controller_constructor hook that
 * switches DB for every HTTP request using the JWT's schema_name) so the
 * CLI background worker - which has no JWT/HTTP request to read a header
 * from - can activate the same tenant database the exact same way instead
 * of growing a second switching mechanism.
 */
class TenantDbSwitcher
{
    /**
     * Switches the active connection's schema to $schemaName. Mirrors
     * Db_switcher::activateTenantDatabase(): switches the schema on the
     * existing connection (USE <schema>) rather than closing/replacing
     * $CI->db, since callers who already captured a reference to it
     * (models/libraries loaded earlier) would otherwise be left holding a
     * dead connection.
     */
    public function activate($CI, string $schemaName): void
    {
        if (!$this->isValidSchemaName($schemaName)) {
            throw new UnexpectedValueException('Invalid tenant schema name');
        }

        if (!isset($CI->db) || !is_object($CI->db)) {
            $CI->load->database();
        }

        if (!isset($CI->db) || !is_object($CI->db) || !$CI->db->conn_id) {
            throw new RuntimeException('Unable to connect to database');
        }

        if (isset($CI->db->database) && $CI->db->database === $schemaName) {
            return;
        }

        if (!$CI->db->db_select($schemaName)) {
            throw new RuntimeException('Unable to connect to tenant database');
        }
    }

    public function isValidSchemaName($schemaName): bool
    {
        return is_string($schemaName) && $schemaName !== '' && preg_match('/^[a-zA-Z0-9_\-]+$/', $schemaName) === 1;
    }

    /**
     * Resolves schema_name for fk_admin_id + branch_id via the master
     * "schools" table - the same table CreatorJwt::resolveSchemaName()
     * reads for branchID alone. Requiring fk_admin_id to match too is what
     * stops a stale/forged fk_admin_id + someone else's branch_id from
     * resolving to the wrong tenant database.
     */
    public function resolveSchemaName($CI, int $fkAdminId, int $branchId): ?string
    {
        $masterDb = $CI->load->database('master', true);

        $row = $masterDb->select('schema_name')
            ->from('schools')
            ->where('id', $branchId)
            ->where('fk_admin_id', $fkAdminId)
            ->limit(1)
            ->get()
            ->row_array();

        if (!$row || empty($row['schema_name'])) {
            return null;
        }

        $schemaName = trim((string) $row['schema_name']);

        return $this->isValidSchemaName($schemaName) ? $schemaName : null;
    }
}
